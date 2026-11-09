<?php

namespace App\Services;

use App\Models\AudioSynthesis;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;

class TtsService
{
    /**
     * Synthesize poem text to audio with automatic fallback.
     */
    public function generate(int $poemId, string $text, ?string $preferredVoice = null): array
    {
        $localVoice = $preferredVoice ?: 'id-ID-ArdiNeural';
        $contentHash = hash('sha256', $text.'|'.$localVoice);
        $cached = AudioSynthesis::where('poem_id', $poemId)
            ->where('content_hash', $contentHash)
            ->where('status', 'completed')
            ->latest()
            ->first();

        if ($cached && $cached->file_path && file_exists(storage_path('app/public/'.$cached->file_path))) {
            return [
                'success' => true,
                'cached' => true,
                'provider' => $cached->provider,
                'record' => $cached,
                'file_name' => $cached->file_path,
            ];
        }

        $fileName = 'audio/poem_'.$poemId.'_'.$contentHash.'.mp3';
        $fullPath = storage_path('app/public/'.$fileName);

        if (! file_exists(dirname($fullPath))) {
            mkdir(dirname($fullPath), 0755, true);
        }

        // 1. Try ElevenLabs first (External)
        $apiKey = env('ELEVENLABS_API_KEY');
        if (! empty($apiKey)) {
            try {
                $elevenLabsResult = $this->generateWithElevenLabs($text, $fullPath);
                if ($elevenLabsResult['success']) {
                    $record = AudioSynthesis::create([
                        'poem_id' => $poemId,
                        'content_hash' => $contentHash,
                        'voice' => $elevenLabsResult['voice'],
                        'provider' => 'elevenlabs',
                        'file_path' => $fileName,
                        'status' => 'completed',
                    ]);

                    return [
                        'success' => true,
                        'cached' => false,
                        'provider' => 'elevenlabs',
                        'record' => $record,
                        'file_name' => $fileName,
                    ];
                }

                Log::warning('ElevenLabs failed, falling back to local TTS.', [
                    'poem_id' => $poemId,
                    'reason' => $elevenLabsResult['error'] ?? 'Unknown error',
                ]);
            } catch (\Throwable $e) {
                Log::warning('ElevenLabs exception, falling back to local TTS.', [
                    'poem_id' => $poemId,
                    'error' => $e->getMessage(),
                ]);
            }
        } else {
            Log::info('ELEVENLABS_API_KEY is not set. Using local TTS directly.', ['poem_id' => $poemId]);
        }

        // 2. Fallback to Local (edge-tts)
        $localResult = $this->generateWithLocal($text, $fullPath, $localVoice);

        if ($localResult['success']) {
            $record = AudioSynthesis::create([
                'poem_id' => $poemId,
                'content_hash' => $contentHash,
                'voice' => $localVoice,
                'provider' => 'local',
                'file_path' => $fileName,
                'status' => 'completed',
            ]);

            return [
                'success' => true,
                'cached' => false,
                'provider' => 'local',
                'record' => $record,
                'file_name' => $fileName,
            ];
        }

        // If both failed
        $record = AudioSynthesis::create([
            'poem_id' => $poemId,
            'content_hash' => $contentHash,
            'voice' => $localVoice,
            'provider' => 'local',
            'status' => 'failed',
            'error_message' => $localResult['error'] ?? 'Synthesis failed on both providers.',
        ]);

        return [
            'success' => false,
            'provider' => 'none',
            'error' => $localResult['error'] ?? 'Synthesis failed on both providers.',
            'record' => $record,
        ];
    }

    /**
     * Synthesize using ElevenLabs API.
     */
    protected function generateWithElevenLabs(string $text, string $outputPath): array
    {
        $apiKey = env('ELEVENLABS_API_KEY');
        $voiceId = env('ELEVENLABS_VOICE_ID', 'CwhRBWXzGAHq8TQ4Fs17'); // Rachel / default
        $modelId = env('ELEVENLABS_MODEL_ID', 'eleven_v4_turbo');

        $url = "https://api.elevenlabs.io/v1/text-to-speech/{$voiceId}";

        $response = Http::withHeaders([
            'xi-api-key' => $apiKey,
            'Content-Type' => 'application/json',
        ])->timeout(15)->post($url, [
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
     * Synthesize using Local edge-tts.
     */
    protected function generateWithLocal(string $text, string $outputPath, string $voice): array
    {
        $result = Process::run([
            'edge-tts',
            '--text', $text,
            '--write-media', $outputPath,
            '--voice', $voice,
        ]);

        if ($result->successful() && file_exists($outputPath) && filesize($outputPath) > 0) {
            return [
                'success' => true,
                'voice' => $voice,
            ];
        }

        return [
            'success' => false,
            'error' => $result->errorOutput() ?: 'Local edge-tts failed.',
        ];
    }
}
