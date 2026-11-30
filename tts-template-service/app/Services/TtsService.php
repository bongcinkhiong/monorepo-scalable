<?php

namespace App\Services;

use App\Jobs\UpgradeTtsToRemoteJob;
use App\Models\AudioSynthesis;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Testing\Fakes\QueueFake;

class TtsService
{
    private const CB_STATE_KEY = 'cb:elevenlabs:state';

    private const CB_FAILURES_KEY = 'cb:elevenlabs:failures';

    private const CB_OPENED_AT_KEY = 'cb:elevenlabs:opened_at';

    private const CB_LAST_ERROR_KEY = 'cb:elevenlabs:last_error';

    /**
     * Synthesize poem text to audio with Circuit Breaker, offline local fallback,
     * and asynchronous upgrade to remote ElevenLabs when recovered.
     */
    public function generate(int $poemId, string $text, ?string $preferredVoice = null): array
    {
        $localVoice = $preferredVoice ?: (string) config('services.tts.local_voice', 'id');
        $contentHash = hash('sha256', $text.'|'.$localVoice);

        $cached = AudioSynthesis::where('poem_id', $poemId)
            ->where('content_hash', $contentHash)
            ->where('status', 'completed')
            ->latest()
            ->first();

        if ($cached && $cached->file_path && $this->audioFileExists($cached->file_path)) {
            if ($cached->needs_upgrade) {
                $this->scheduleRemoteUpgradeIfEligible($cached, $text);
            }

            return [
                'success' => true,
                'cached' => true,
                'provider' => $cached->provider,
                'is_temporary' => (bool) $cached->needs_upgrade,
                'record' => $cached,
                'file_name' => $cached->file_path,
            ];
        }

        $remoteFileName = 'audio/poem_'.$poemId.'_'.$contentHash.'.mp3';
        $remoteFullPath = storage_path('app/public/'.$remoteFileName);

        if (! file_exists(dirname($remoteFullPath))) {
            mkdir(dirname($remoteFullPath), 0755, true);
        }

        // 1. Try ElevenLabs first (External) if configured & Circuit Breaker allows
        $apiKey = (string) config('services.elevenlabs.api_key');
        $remoteFailureReason = null;

        if ($apiKey !== '') {
            if ($this->allowRemoteRequest()) {
                try {
                    $elevenLabsResult = $this->generateWithElevenLabs($text, $remoteFullPath);
                    if ($elevenLabsResult['success']) {
                        $this->recordRemoteSuccess();
                        $this->persistAudioFile($remoteFileName, $remoteFullPath);

                        $record = AudioSynthesis::create([
                            'poem_id' => $poemId,
                            'content_hash' => $contentHash,
                            'voice' => $elevenLabsResult['voice'],
                            'provider' => 'elevenlabs',
                            'file_path' => $remoteFileName,
                            'status' => 'completed',
                            'needs_upgrade' => false,
                        ]);

                        return [
                            'success' => true,
                            'cached' => false,
                            'provider' => 'elevenlabs',
                            'is_temporary' => false,
                            'record' => $record,
                            'file_name' => $remoteFileName,
                        ];
                    }

                    $remoteFailureReason = $elevenLabsResult['error'] ?? 'Unknown ElevenLabs error';
                    $this->recordRemoteFailure($remoteFailureReason);

                    Log::warning('ElevenLabs failed, falling back to offline local TTS.', [
                        'poem_id' => $poemId,
                        'reason' => $remoteFailureReason,
                        'circuit_state' => $this->getCircuitBreakerStatus()['state'],
                    ]);
                } catch (\Throwable $e) {
                    $remoteFailureReason = $e->getMessage();
                    $this->recordRemoteFailure($remoteFailureReason);

                    Log::warning('ElevenLabs exception/timeout, falling back to offline local TTS.', [
                        'poem_id' => $poemId,
                        'error' => $remoteFailureReason,
                        'circuit_state' => $this->getCircuitBreakerStatus()['state'],
                    ]);
                }
            } else {
                $cb = $this->getCircuitBreakerStatus();
                $remoteFailureReason = 'Circuit breaker open';

                Log::warning('ElevenLabs circuit breaker is OPEN, skipping remote call and using offline local TTS.', [
                    'poem_id' => $poemId,
                    'retry_after_seconds' => $cb['retry_after_seconds'],
                ]);
            }
        } else {
            Log::info('ELEVENLABS_API_KEY is not set. Using offline local TTS directly.', ['poem_id' => $poemId]);
        }

        // 2. Fallback to Local Offline TTS (does not depend on remote server/internet)
        $localBaseFileName = 'audio/poem_'.$poemId.'_'.$contentHash.'_local.mp3';
        $localFullPath = storage_path('app/public/'.$localBaseFileName);
        $localResult = $this->generateWithLocal($text, $localFullPath, $localVoice);

        if ($localResult['success']) {
            $savedRelativePath = $localResult['relative_path'] ?? $localBaseFileName;
            $this->persistAudioFile($savedRelativePath, storage_path('app/public/'.$savedRelativePath));
            $needsUpgrade = $apiKey !== '';

            $record = AudioSynthesis::create([
                'poem_id' => $poemId,
                'content_hash' => $contentHash,
                'voice' => $localResult['voice'],
                'provider' => 'local',
                'file_path' => $savedRelativePath,
                'status' => 'completed',
                'needs_upgrade' => $needsUpgrade,
            ]);

            if ($needsUpgrade) {
                $this->dispatchUpgradeJob($record->id, $text);
            }

            return [
                'success' => true,
                'cached' => false,
                'provider' => 'local',
                'is_temporary' => $needsUpgrade,
                'record' => $record,
                'file_name' => $savedRelativePath,
            ];
        }

        // If both failed
        $record = AudioSynthesis::create([
            'poem_id' => $poemId,
            'content_hash' => $contentHash,
            'voice' => $localVoice,
            'provider' => 'local',
            'status' => 'failed',
            'needs_upgrade' => false,
            'error_message' => $localResult['error'] ?? 'Synthesis failed on both providers.',
        ]);

        return [
            'success' => false,
            'provider' => 'none',
            'is_temporary' => false,
            'error' => $localResult['error'] ?? 'Synthesis failed on both providers.',
            'record' => $record,
        ];
    }

    /**
     * Upgrade a temporary local audio record to high-quality ElevenLabs audio.
     */
    public function upgradeToRemote(AudioSynthesis $record, string $text): array
    {
        $record->refresh();

        if (! $record->needs_upgrade) {
            return [
                'upgraded' => false,
                'permanent' => true,
                'reason' => 'Record no longer needs upgrade.',
            ];
        }

        $apiKey = (string) config('services.elevenlabs.api_key');
        if ($apiKey === '') {
            return [
                'upgraded' => false,
                'permanent' => true,
                'reason' => 'ELEVENLABS_API_KEY is not configured.',
            ];
        }

        if (! $this->allowRemoteRequest()) {
            $cb = $this->getCircuitBreakerStatus();

            return [
                'upgraded' => false,
                'permanent' => false,
                'reason' => 'ElevenLabs circuit breaker is open.',
                'retry_after' => max(5, $cb['retry_after_seconds']),
            ];
        }

        $contentHash = $record->content_hash ?: hash('sha256', $text.'|'.$record->voice);
        $remoteFileName = 'audio/poem_'.$record->poem_id.'_'.$contentHash.'.mp3';
        $remoteFullPath = storage_path('app/public/'.$remoteFileName);

        if (! file_exists(dirname($remoteFullPath))) {
            mkdir(dirname($remoteFullPath), 0755, true);
        }

        $record->increment('upgrade_attempts');

        try {
            $result = $this->generateWithElevenLabs($text, $remoteFullPath);

            if ($result['success']) {
                $this->recordRemoteSuccess();
                $this->persistAudioFile($remoteFileName, $remoteFullPath);

                $oldRelativePath = $record->file_path;

                $record->update([
                    'provider' => 'elevenlabs',
                    'voice' => $result['voice'],
                    'file_path' => $remoteFileName,
                    'needs_upgrade' => false,
                    'upgraded_at' => now(),
                    'error_message' => null,
                ]);

                if ($oldRelativePath && $oldRelativePath !== $remoteFileName) {
                    $this->deleteAudioFile($oldRelativePath);
                }

                Log::info('Upgraded temporary local TTS audio to ElevenLabs.', [
                    'audio_synthesis_id' => $record->id,
                    'poem_id' => $record->poem_id,
                    'file_path' => $remoteFileName,
                ]);

                return [
                    'upgraded' => true,
                    'record' => $record->fresh(),
                ];
            }

            $reason = $result['error'] ?? 'ElevenLabs API returned unsuccessful response.';
            $this->recordRemoteFailure($reason);

            return [
                'upgraded' => false,
                'permanent' => false,
                'reason' => $reason,
                'retry_after' => (int) config('services.elevenlabs.cb_cooldown_seconds', 30),
            ];
        } catch (\Throwable $e) {
            $this->recordRemoteFailure($e->getMessage());

            Log::warning('TTS remote upgrade attempt failed.', [
                'audio_synthesis_id' => $record->id,
                'poem_id' => $record->poem_id,
                'error' => $e->getMessage(),
            ]);

            return [
                'upgraded' => false,
                'permanent' => false,
                'reason' => $e->getMessage(),
                'retry_after' => (int) config('services.elevenlabs.cb_cooldown_seconds', 30),
            ];
        }
    }

    /**
     * Get current ElevenLabs Circuit Breaker state and metrics.
     */
    public function getCircuitBreakerStatus(): array
    {
        $state = (string) Cache::get(self::CB_STATE_KEY, 'closed');
        $failures = (int) Cache::get(self::CB_FAILURES_KEY, 0);
        $openedAt = Cache::get(self::CB_OPENED_AT_KEY);
        $threshold = (int) config('services.elevenlabs.cb_failure_threshold', 3);
        $cooldown = (int) config('services.elevenlabs.cb_cooldown_seconds', 30);

        $retryAfter = 0;
        if ($state === 'open' && $openedAt) {
            $elapsed = time() - (int) $openedAt;
            $retryAfter = max(0, $cooldown - $elapsed);
        }

        return [
            'state' => $state,
            'failures' => $failures,
            'threshold' => $threshold,
            'cooldown_seconds' => $cooldown,
            'opened_at' => $openedAt ? (int) $openedAt : null,
            'retry_after_seconds' => $retryAfter,
            'last_error' => Cache::get(self::CB_LAST_ERROR_KEY),
        ];
    }

    protected function allowRemoteRequest(): bool
    {
        if (Cache::get(self::CB_STATE_KEY, 'closed') === 'open') {
            $openedAt = (int) Cache::get(self::CB_OPENED_AT_KEY, 0);
            $cooldown = (int) config('services.elevenlabs.cb_cooldown_seconds', 30);

            if (time() - $openedAt >= $cooldown) {
                $this->setCircuitState('half_open');

                return true;
            }

            return false;
        }

        return true;
    }

    protected function recordRemoteSuccess(): void
    {
        Cache::put(self::CB_FAILURES_KEY, 0);
        Cache::forget(self::CB_LAST_ERROR_KEY);

        if (Cache::get(self::CB_STATE_KEY, 'closed') !== 'closed') {
            $this->setCircuitState('closed');
        }
    }

    protected function recordRemoteFailure(string $reason): void
    {
        $state = Cache::get(self::CB_STATE_KEY, 'closed');
        Cache::put(self::CB_LAST_ERROR_KEY, $reason);
        Cache::add(self::CB_FAILURES_KEY, 0);
        $failures = (int) Cache::increment(self::CB_FAILURES_KEY);
        $threshold = (int) config('services.elevenlabs.cb_failure_threshold', 3);

        if ($state === 'half_open' || $failures >= $threshold) {
            Cache::put(self::CB_OPENED_AT_KEY, time());
            $this->setCircuitState('open');
        }
    }

    protected function setCircuitState(string $state): void
    {
        Cache::put(self::CB_STATE_KEY, $state);
        Log::warning("[CircuitBreaker] elevenlabs -> {$state}");
    }

    protected function scheduleRemoteUpgradeIfEligible(AudioSynthesis $cached, string $text): void
    {
        $apiKey = (string) config('services.elevenlabs.api_key');
        if ($apiKey === '' || ! $this->allowRemoteRequest()) {
            return;
        }

        $lockKey = 'tts:upgrade_dispatched:'.$cached->id;
        if (! Cache::add($lockKey, true, 30)) {
            return;
        }

        $this->dispatchUpgradeJob($cached->id, $text, delaySeconds: 0);
    }

    protected function dispatchUpgradeJob(int $audioSynthesisId, string $text, ?int $delaySeconds = null): void
    {
        $isFakeQueue = Queue::getFacadeRoot() instanceof QueueFake;
        if (! $isFakeQueue && config('queue.default') === 'sync') {
            Log::info('Skipping async TTS upgrade dispatch because QUEUE_CONNECTION is sync.', [
                'audio_synthesis_id' => $audioSynthesisId,
            ]);

            return;
        }

        $delay = $delaySeconds ?? (int) config('services.tts.upgrade_delay_seconds', 15);
        $pending = UpgradeTtsToRemoteJob::dispatch($audioSynthesisId, $text);
        if ($delay > 0) {
            $pending->delay(now()->addSeconds($delay));
        }
    }

    /**
     * Synthesize using ElevenLabs API with strict connect & request timeout.
     */
    protected function generateWithElevenLabs(string $text, string $outputPath): array
    {
        $apiKey = (string) config('services.elevenlabs.api_key');
        $baseUrl = rtrim((string) config('services.elevenlabs.base_url', 'https://api.elevenlabs.io'), '/');
        $voiceId = (string) config('services.elevenlabs.voice_id', 'CwhRBWXzGAHq8TQ4Fs17');
        $modelId = (string) config('services.elevenlabs.model_id', 'eleven_v4_turbo');
        $timeout = (float) config('services.elevenlabs.timeout', 3.0);
        $connectTimeout = (float) config('services.elevenlabs.connect_timeout', 1.5);

        $url = "{$baseUrl}/v1/text-to-speech/{$voiceId}";

        $response = Http::withHeaders([
            'xi-api-key' => $apiKey,
            'Content-Type' => 'application/json',
        ])
            ->connectTimeout($connectTimeout)
            ->timeout($timeout)
            ->post($url, [
                'text' => $text,
                'model_id' => $modelId,
                'voice_settings' => [
                    'stability' => 0.5,
                    'similarity_boost' => 0.75,
                ],
            ]);

        if ($response->successful()) {
            file_put_contents($outputPath, $response->body());

            return [
                'success' => true,
                'voice' => $voiceId,
            ];
        }

        return [
            'success' => false,
            'error' => "ElevenLabs API responded with HTTP {$response->status()}: ".$response->body(),
        ];
    }

    /**
     * Synthesize using offline local TTS engine (no external server dependency).
     */
    protected function generateWithLocal(string $text, string $outputPath, string $voice): array
    {
        $driver = $this->resolveLocalDriver();

        return match ($driver) {
            'espeak' => $this->generateWithEspeak($text, $outputPath, $voice),
            'sapi' => $this->generateWithWindowsSapi($text, $outputPath, $voice),
            'edge' => $this->generateWithEdgeTts($text, $outputPath, $voice),
            default => $this->generateWithEspeak($text, $outputPath, $voice),
        };
    }

    protected function resolveLocalDriver(): string
    {
        $configured = (string) config('services.tts.local_driver', 'auto');
        if ($configured !== 'auto') {
            return $configured;
        }

        if (PHP_OS_FAMILY === 'Windows') {
            $check = Process::run(['where', 'espeak-ng']);

            return $check->successful() ? 'espeak' : 'sapi';
        }

        return 'espeak';
    }

    protected function generateWithEspeak(string $text, string $outputMp3Path, string $voice): array
    {
        $espeakVoice = $this->mapEspeakVoice($voice);
        $wavPath = preg_replace('/\.mp3$/i', '.wav', $outputMp3Path) ?: ($outputMp3Path.'.wav');

        $espeak = Process::input($text)->timeout(10)->run([
            'espeak-ng',
            '-v', $espeakVoice,
            '-s', '150',
            '-w', $wavPath,
            '--stdin',
        ]);

        if (! $espeak->successful() || ! file_exists($wavPath) || filesize($wavPath) === 0) {
            @unlink($wavPath);

            return [
                'success' => false,
                'error' => $espeak->errorOutput() ?: 'Local espeak-ng synthesis failed.',
            ];
        }

        $ffmpeg = Process::timeout(10)->run([
            'ffmpeg',
            '-y',
            '-loglevel', 'error',
            '-i', $wavPath,
            '-codec:a', 'libmp3lame',
            '-qscale:a', '4',
            $outputMp3Path,
        ]);

        if ($ffmpeg->successful() && file_exists($outputMp3Path) && filesize($outputMp3Path) > 0) {
            @unlink($wavPath);

            return [
                'success' => true,
                'voice' => "espeak-ng:{$espeakVoice}",
                'relative_path' => $this->toPublicRelativePath($outputMp3Path),
            ];
        }

        // If ffmpeg fails or is unavailable, keep valid WAV file so browser <audio> can still play it
        return [
            'success' => true,
            'voice' => "espeak-ng:{$espeakVoice}",
            'relative_path' => $this->toPublicRelativePath($wavPath),
        ];
    }

    protected function generateWithWindowsSapi(string $text, string $outputMp3Path, string $voice): array
    {
        $wavPath = preg_replace('/\.mp3$/i', '.wav', $outputMp3Path) ?: ($outputMp3Path.'.wav');

        $psScript = 'Add-Type -AssemblyName System.Speech; '
            .'$s = New-Object System.Speech.Synthesis.SpeechSynthesizer; '
            .'$s.SetOutputToWaveFile($env:TTS_OUT_WAV); '
            .'$s.Speak($env:TTS_TEXT); '
            .'$s.Dispose();';

        $result = Process::env([
            'TTS_OUT_WAV' => $wavPath,
            'TTS_TEXT' => $text,
        ])->timeout(15)->run([
            'powershell',
            '-NoProfile',
            '-NonInteractive',
            '-Command',
            $psScript,
        ]);

        if (! $result->successful() || ! file_exists($wavPath) || filesize($wavPath) === 0) {
            @unlink($wavPath);

            return [
                'success' => false,
                'error' => $result->errorOutput() ?: 'Windows SAPI synthesis failed.',
            ];
        }

        return [
            'success' => true,
            'voice' => 'windows-sapi:default',
            'relative_path' => $this->toPublicRelativePath($wavPath),
        ];
    }

    protected function generateWithEdgeTts(string $text, string $outputPath, string $voice): array
    {
        $edgeVoice = str_contains($voice, 'Neural') ? $voice : 'id-ID-ArdiNeural';

        $result = Process::timeout(15)->run([
            'edge-tts',
            '--text', $text,
            '--write-media', $outputPath,
            '--voice', $edgeVoice,
        ]);

        if ($result->successful() && file_exists($outputPath) && filesize($outputPath) > 0) {
            return [
                'success' => true,
                'voice' => $edgeVoice,
                'relative_path' => $this->toPublicRelativePath($outputPath),
            ];
        }

        return [
            'success' => false,
            'error' => $result->errorOutput() ?: 'Local edge-tts failed.',
        ];
    }

    protected function mapEspeakVoice(string $voice): string
    {
        $lower = strtolower($voice);
        if (str_starts_with($lower, 'id')) {
            return 'id';
        }
        if (str_starts_with($lower, 'en')) {
            return 'en';
        }

        return preg_match('/^[a-z]{2}(-[a-z]{2})?$/i', $voice) ? $lower : 'id';
    }

    protected function toPublicRelativePath(string $fullPath): string
    {
        $prefix = rtrim(storage_path('app/public'), '/\\').DIRECTORY_SEPARATOR;
        $normalizedFull = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $fullPath);
        $normalizedPrefix = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $prefix);

        if (str_starts_with($normalizedFull, $normalizedPrefix)) {
            $relative = substr($normalizedFull, strlen($normalizedPrefix));

            return str_replace('\\', '/', $relative);
        }

        return str_replace('\\', '/', $fullPath);
    }

    protected function useS3Storage(): bool
    {
        return config('filesystems.default') === 's3';
    }

    protected function audioFileExists(string $relativePath): bool
    {
        if ($this->useS3Storage()) {
            return Storage::disk('s3')->exists($relativePath);
        }

        return file_exists(storage_path('app/public/'.$relativePath));
    }

    protected function persistAudioFile(string $relativePath, string $localFullPath): void
    {
        if (! $this->useS3Storage() || ! file_exists($localFullPath)) {
            return;
        }

        $stream = fopen($localFullPath, 'r');
        if ($stream === false) {
            throw new \RuntimeException("Unable to read generated audio file at {$localFullPath}");
        }

        try {
            $uploaded = Storage::disk('s3')->put($relativePath, $stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        if (! $uploaded) {
            throw new \RuntimeException("Failed to upload audio file to S3: {$relativePath}");
        }

        @unlink($localFullPath);
    }

    protected function deleteAudioFile(string $relativePath): void
    {
        if ($this->useS3Storage()) {
            Storage::disk('s3')->delete($relativePath);

            return;
        }

        $fullPath = storage_path('app/public/'.$relativePath);
        if (file_exists($fullPath)) {
            @unlink($fullPath);
        }
    }
}
