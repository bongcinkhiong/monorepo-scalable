<?php

namespace Tests\Feature;

use App\Jobs\UpgradeTtsToRemoteJob;
use App\Models\AudioSynthesis;
use App\Services\TtsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class TtsReliabilityFailoverTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        config()->set('services.elevenlabs.api_key', 'test-api-key');
        config()->set('services.elevenlabs.base_url', 'https://api.elevenlabs.io');
        config()->set('services.elevenlabs.timeout', 3.0);
        config()->set('services.elevenlabs.cb_failure_threshold', 3);
        config()->set('services.elevenlabs.cb_cooldown_seconds', 30);
        config()->set('services.tts.local_driver', 'espeak');
        config()->set('services.tts.local_voice', 'id');
    }

    protected function tearDown(): void
    {
        // Clean up any test audio files created in storage/app/public/audio
        $audioDir = storage_path('app/public/audio');
        if (is_dir($audioDir)) {
            foreach (glob($audioDir.'/poem_99*.{mp3,wav}', GLOB_BRACE) ?: [] as $file) {
                @unlink($file);
            }
        }
        parent::tearDown();
    }

    private function fakeEspeakAndFfmpegCreatingFiles(): void
    {
        Process::fake(function ($process) {
            $command = is_array($process->command) ? implode(' ', $process->command) : (string) $process->command;

            if (str_contains($command, 'espeak-ng')) {
                // Find -w argument path
                $args = $process->command;
                $wIndex = array_search('-w', $args, true);
                if ($wIndex !== false && isset($args[$wIndex + 1])) {
                    $wavPath = $args[$wIndex + 1];
                    @mkdir(dirname($wavPath), 0755, true);
                    file_put_contents($wavPath, 'RIFF-FAKE-WAV-DATA');
                }

                return Process::result(output: '');
            }

            if (str_contains($command, 'ffmpeg')) {
                $args = $process->command;
                $mp3Path = end($args);
                @mkdir(dirname($mp3Path), 0755, true);
                file_put_contents($mp3Path, 'ID3-FAKE-MP3-LOCAL-BACKUP');

                return Process::result(output: '');
            }

            return Process::result(output: '');
        });
    }

    public function test_elevenlabs_timeout_falls_back_to_local_offline_tts_and_dispatches_upgrade_job(): void
    {
        Queue::fake();
        $this->fakeEspeakAndFfmpegCreatingFiles();

        Http::fake(function () {
            throw new ConnectionException('cURL error 28: Operation timed out after 3001 milliseconds');
        });

        $response = $this->postJson('/api/tts/generate', [
            'poem_id' => 991,
            'text' => 'Di bawah langit senja aku menanti.',
        ]);

        $response->assertCreated()
            ->assertJson([
                'status' => 'success',
                'data' => [
                    'poem_id' => 991,
                    'provider' => 'local',
                    'is_temporary' => true,
                    'cached' => false,
                ],
            ]);

        $this->assertDatabaseHas('audio_syntheses', [
            'poem_id' => 991,
            'provider' => 'local',
            'status' => 'completed',
            'needs_upgrade' => true,
        ]);

        Queue::assertPushed(UpgradeTtsToRemoteJob::class, function (UpgradeTtsToRemoteJob $job) {
            return $job->text === 'Di bawah langit senja aku menanti.';
        });
    }

    public function test_circuit_breaker_opens_after_threshold_and_skips_remote_calls(): void
    {
        Queue::fake();
        $this->fakeEspeakAndFfmpegCreatingFiles();

        Http::fake([
            'api.elevenlabs.io/*' => Http::response(['detail' => 'Service Unavailable'], 503),
        ]);

        // 3 failing requests should trip the circuit breaker (threshold = 3)
        for ($i = 1; $i <= 3; $i++) {
            $res = $this->postJson('/api/tts/generate', [
                'poem_id' => 991 + $i,
                'text' => "Puisi uji kegagalan ke {$i}",
            ]);
            $res->assertCreated()->assertJsonPath('data.provider', 'local');
        }

        // Circuit breaker should now be OPEN
        $this->getJson('/api/tts/status/circuit-breaker')
            ->assertOk()
            ->assertJsonPath('circuit_breaker.state', 'open')
            ->assertJsonPath('circuit_breaker.failures', 3)
            ->assertJsonPath('pending_upgrades', 3);

        // 4th request must NOT call ElevenLabs HTTP API at all (fail-fast to local)
        $res4 = $this->postJson('/api/tts/generate', [
            'poem_id' => 995,
            'text' => 'Puisi keempat saat circuit open',
        ]);
        $res4->assertCreated()
            ->assertJsonPath('data.provider', 'local')
            ->assertJsonPath('data.is_temporary', true);

        Http::assertSentCount(3);
    }

    public function test_upgrade_job_replaces_temporary_local_audio_with_elevenlabs_audio(): void
    {
        Queue::fake();
        $this->fakeEspeakAndFfmpegCreatingFiles();

        Http::fake([
            'api.elevenlabs.io/*' => Http::sequence()
                ->push(['detail' => 'Gateway Timeout'], 504)
                ->push('ID3-ELEVENLABS-HIGH-QUALITY-MP3', 200),
        ]);

        // Step 1: ElevenLabs times out -> fallback local saved
        $this->postJson('/api/tts/generate', [
            'poem_id' => 996,
            'text' => 'Hujan turun membasahi bumi.',
        ])->assertCreated()
            ->assertJsonPath('data.provider', 'local')
            ->assertJsonPath('data.is_temporary', true);

        $record = AudioSynthesis::where('poem_id', 996)->firstOrFail();
        $localFullPath = storage_path('app/public/'.$record->file_path);
        $this->assertFileExists($localFullPath);

        // Step 2: Simulate ElevenLabs recovery and run UpgradeTtsToRemoteJob
        $job = new UpgradeTtsToRemoteJob($record->id, 'Hujan turun membasahi bumi.');
        $job->handle(app(TtsService::class));

        $record->refresh();
        $this->assertSame('elevenlabs', $record->provider);
        $this->assertFalse($record->needs_upgrade);
        $this->assertNotNull($record->upgraded_at);
        $this->assertSame(1, $record->upgrade_attempts);

        $remoteFullPath = storage_path('app/public/'.$record->file_path);
        $this->assertFileExists($remoteFullPath);
        $this->assertSame('ID3-ELEVENLABS-HIGH-QUALITY-MP3', file_get_contents($remoteFullPath));
        $this->assertFileDoesNotExist($localFullPath);

        // Step 3: Subsequent GET /api/tts/{poemId} serves upgraded ElevenLabs audio
        $this->getJson('/api/tts/996')
            ->assertOk()
            ->assertJsonPath('data.provider', 'elevenlabs')
            ->assertJsonPath('data.is_temporary', false);
    }

    public function test_circuit_breaker_transitions_open_to_half_open_to_closed_after_cooldown(): void
    {
        Queue::fake();
        $this->fakeEspeakAndFfmpegCreatingFiles();

        config()->set('services.elevenlabs.cb_failure_threshold', 2);
        config()->set('services.elevenlabs.cb_cooldown_seconds', 10);

        Http::fake([
            'api.elevenlabs.io/*' => Http::sequence()
                ->push(['detail' => 'Error 1'], 500)
                ->push(['detail' => 'Error 2'], 500)
                ->push('ID3-ELEVENLABS-RECOVERED', 200),
        ]);

        // Trip circuit breaker (2 failures)
        $this->postJson('/api/tts/generate', ['poem_id' => 997, 'text' => 'Uji 1'])->assertCreated();
        $this->postJson('/api/tts/generate', ['poem_id' => 998, 'text' => 'Uji 2'])->assertCreated();

        $this->assertSame('open', app(TtsService::class)->getCircuitBreakerStatus()['state']);

        // Simulate cooldown elapsed
        Cache::put('cb:elevenlabs:opened_at', time() - 15);

        // Next request probes ElevenLabs (half_open -> closed on success)
        $res = $this->postJson('/api/tts/generate', ['poem_id' => 999, 'text' => 'Uji 3']);
        $res->assertCreated()
            ->assertJsonPath('data.provider', 'elevenlabs')
            ->assertJsonPath('data.is_temporary', false);

        $status = app(TtsService::class)->getCircuitBreakerStatus();
        $this->assertSame('closed', $status['state']);
        $this->assertSame(0, $status['failures']);
    }
}
