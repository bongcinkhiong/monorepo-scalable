<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AudioSynthesis;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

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

        if (!$audio) {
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
                'audio_url' => $audio->file_path ? asset('storage/' . $audio->file_path) : null,
                'created_at' => $audio->created_at,
            ],
        ]);
    }

    /**
     * Generate TTS audio directly via HTTP request.
     */
    public function generate(Request $request)
    {
        $validated = $request->validate([
            'poem_id' => 'required|integer',
            'text' => 'required|string',
            'voice' => 'nullable|string',
        ]);

        $poemId = $validated['poem_id'];
        $text = $validated['text'];
        $voice = $validated['voice'] ?? 'id-ID-ArdiNeural';

        // Prepare storage filename
        $fileName = 'audio/poem_' . $poemId . '_' . time() . '.mp3';
        $fullPath = storage_path('app/public/' . $fileName);

        // Ensure directory exists
        if (!file_exists(dirname($fullPath))) {
            mkdir(dirname($fullPath), 0755, true);
        }

        // Run edge-tts CLI
        $result = Process::run([
            'edge-tts',
            '--text', $text,
            '--write-media', $fullPath,
            '--voice', $voice,
        ]);

        if ($result->failed() || !file_exists($fullPath)) {
            $record = AudioSynthesis::create([
                'poem_id' => $poemId,
                'voice' => $voice,
                'status' => 'failed',
                'error_message' => $result->errorOutput() ?: 'Failed to synthesize audio.',
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to generate audio.',
                'error' => $result->errorOutput(),
            ], 500);
        }

        $record = AudioSynthesis::create([
            'poem_id' => $poemId,
            'voice' => $voice,
            'file_path' => $fileName,
            'status' => 'completed',
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Audio generated successfully.',
            'data' => [
                'id' => $record->id,
                'poem_id' => $record->poem_id,
                'voice' => $record->voice,
                'audio_url' => asset('storage/' . $fileName),
            ],
        ], 201);
    }
}
