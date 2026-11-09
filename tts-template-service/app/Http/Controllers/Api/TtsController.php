<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AudioSynthesis;
use App\Services\TtsService;
use Illuminate\Http\Request;

class TtsController extends Controller
{
    /**
     * Get TTS audio status and URL by poem ID.
     */
    public function show(int $poemId)
    {
        $audio = AudioSynthesis::where('poem_id', $poemId)
            ->latest()
            ->first();

        if (! $audio) {
            return response()->json([
                'status' => 'not_found',
                'message' => "Audio for poem #{$poemId} not found.",
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'data' => [
                'id' => $audio->id,
                'poem_id' => $audio->poem_id,
                'voice' => $audio->voice,
                'status' => $audio->status,
                'audio_url' => $audio->file_path ? asset('storage/'.$audio->file_path) : null,
                'created_at' => $audio->created_at,
            ],
        ]);
    }

    /**
     * Generate TTS audio directly via HTTP request.
     */
    public function generate(Request $request, TtsService $ttsService)
    {
        $validated = $request->validate([
            'poem_id' => 'required|integer',
            'text' => 'required|string',
            'voice' => 'nullable|string',
        ]);

        $poemId = $validated['poem_id'];
        $text = $validated['text'];
        $result = $ttsService->generate($poemId, $text, $validated['voice'] ?? null);

        if (! $result['success']) {
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to generate audio.',
                'error' => $result['error'],
            ], 500);
        }

        $record = $result['record'];
        $fileName = $result['file_name'];

        return response()->json([
            'status' => 'success',
            'message' => $result['cached'] ? 'Cached audio returned.' : 'Audio generated successfully.',
            'data' => [
                'id' => $record->id,
                'poem_id' => $record->poem_id,
                'voice' => $record->voice,
                'provider' => $record->provider,
                'cached' => $result['cached'],
                'audio_url' => asset('storage/'.$fileName),
            ],
        ], $result['cached'] ? 200 : 201);
    }
}
