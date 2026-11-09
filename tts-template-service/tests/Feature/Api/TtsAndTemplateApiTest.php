<?php

namespace Tests\Feature\Api;

use App\Models\AudioSynthesis;
use App\Services\TtsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TtsAndTemplateApiTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Test GET /api/template/card returns image stream.
     */
    public function test_template_card_endpoint_returns_jpeg_image(): void
    {
        $response = $this->get('/api/card?judul=Test+Judul&penulis=Javier&bait=Bait+pertama');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'image/jpeg');
    }

    /**
     * Test GET /api/tts/{poemId} when not found.
     */
    public function test_tts_not_found_returns_404(): void
    {
        $response = $this->getJson('/api/tts/999999');

        $response->assertStatus(404)
            ->assertJson([
                'status' => 'not_found',
            ]);
    }

    /**
     * Test GET /api/tts/{poemId} when audio exists.
     */
    public function test_tts_returns_audio_record_when_exists(): void
    {
        $audio = AudioSynthesis::create([
            'poem_id' => 101,
            'voice' => 'id-ID-ArdiNeural',
            'file_path' => 'audio/poem_101.mp3',
            'status' => 'completed',
        ]);

        $response = $this->getJson('/api/tts/'.$audio->poem_id);

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'success',
                'data' => [
                    'poem_id' => 101,
                    'voice' => 'id-ID-ArdiNeural',
                    'status' => 'completed',
                ],
            ]);
    }

    public function test_tts_generate_returns_success_response_for_new_audio(): void
    {
        $record = AudioSynthesis::create([
            'poem_id' => 202,
            'content_hash' => hash('sha256', 'Test puisi|id-ID-ArdiNeural'),
            'voice' => 'id-ID-ArdiNeural',
            'provider' => 'local',
            'file_path' => 'audio/poem_202.mp3',
            'status' => 'completed',
        ]);

        $this->mock(TtsService::class, function ($mock) use ($record): void {
            $mock->shouldReceive('generate')
                ->once()
                ->andReturn([
                    'success' => true,
                    'cached' => false,
                    'provider' => 'local',
                    'record' => $record,
                    'file_name' => $record->file_path,
                ]);
        });

        $response = $this->postJson('/api/tts/generate', [
            'poem_id' => 202,
            'text' => 'Test puisi',
        ]);

        $response->assertCreated()
            ->assertJson([
                'status' => 'success',
                'data' => [
                    'cached' => false,
                    'provider' => 'local',
                ],
            ]);
    }
}
