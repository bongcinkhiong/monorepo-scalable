<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Process;

class TemplateController extends Controller
{

    public function renderCard(Request $request)
    {
        $judul = $request->query('judul', 'Judul Puisi');
        $penulis = $request->query('penulis', '');
        $bait = $request->query('bait', $request->query('text', 'Penggalan bait puisi...'));
        $bg = $request->query('bg', 'latar1');

        $scriptPath = base_path('scripts/generate-card.mjs');

        // Tambahkan env() untuk menyertakan variabel sistem Windows
        $result = Process::env([
            'SystemRoot' => getenv('SystemRoot') ?: 'C:\Windows',
            'SystemDrive' => getenv('SystemDrive') ?: 'C:',
            'USERPROFILE' => getenv('USERPROFILE') ?: 'C:\Users\Default',
        ])->run([
            'node',
            $scriptPath,
            '--judul', $judul,
            '--penulis', $penulis,
            '--bait', $bait,
            '--bg', $bg,
        ]);

        if ($result->failed() || empty($result->output())) {
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to render poem card.',
                'error' => $result->errorOutput(),
            ], 500);
        }

        return response($result->output(), 200, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
