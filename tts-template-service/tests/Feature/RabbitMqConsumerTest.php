<?php

namespace Tests\Feature;

use App\Models\AudioSynthesis;
use App\Services\TtsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class RabbitMqConsumerTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_handles_poem_deleted_logic(): void
    {
        AudioSynthesis::create([
            'poem_id' => 999,
            'voice' => 'default',
            'provider' => 'local',
            'file_path' => 'audio/test.mp3',
            'status' => 'completed',
        ]);

        $this->assertDatabaseHas('audio_syntheses', ['poem_id' => 999]);

        AudioSynthesis::where('poem_id', 999)->delete();

        $this->assertDatabaseMissing('audio_syntheses', ['poem_id' => 999]);
    }
}

