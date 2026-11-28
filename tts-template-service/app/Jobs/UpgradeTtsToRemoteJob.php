<?php

namespace App\Jobs;

use App\Models\AudioSynthesis;
use App\Services\TtsService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class UpgradeTtsToRemoteJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $backoff = 30;

    public function __construct(
        public readonly int $audioSynthesisId,
        public readonly string $text,
    ) {}

    public function handle(TtsService $ttsService): void
    {
        $record = AudioSynthesis::find($this->audioSynthesisId);

        if (! $record || ! $record->needs_upgrade) {
            return;
        }

        $maxAttempts = (int) config('services.tts.max_upgrade_attempts', 5);
        if ($record->upgrade_attempts >= $maxAttempts) {
            Log::warning('Max TTS upgrade attempts reached.', [
                'audio_synthesis_id' => $record->id,
                'poem_id' => $record->poem_id,
                'attempts' => $record->upgrade_attempts,
            ]);

            return;
        }

        $result = $ttsService->upgradeToRemote($record, $this->text);

        if (! $result['upgraded'] && ! ($result['permanent'] ?? false)) {
            $delay = max(5, (int) ($result['retry_after'] ?? $this->backoff));
            if ($this->attempts() < $this->tries) {
                $this->release($delay);
            }
        }
    }
}
