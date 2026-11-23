<?php

namespace App\Http\Controllers;

use App\Services\ApiClient;
use Illuminate\Http\Request;

class PoemWebController extends Controller
{
    private const BACKGROUNDS = ['latar1', 'latar2', 'latar3', 'latar5'];

    public function __construct(private ApiClient $api)
    {
    }

    private function categories(): array
    {
        return $this->api
            ->call('puisi', 'get', '/categories', [], false)
            ->json('data', []);
    }

    public function index(Request $request)
    {
        $res = $this->api->call(
            'search',
            'get',
            '/search',
            $request->only('q', 'category', 'sort', 'page', 'per_page'),
            false
        );

        if (!$res->successful()) {
            return $this->api->fail($res);
        }

        $result = $res->json('data', []);

        return view('poems.index', [
            'poems' => $result['data'] ?? [],
            'page' => $result['current_page'] ?? 1,
            'lastPage' => $result['last_page'] ?? 1,
            'categories' => $this->categories(),
            'category' => $request->query('category'),
            'keyword' => $request->query('q'),
            'sort' => $request->query('sort', 'latest'),
        ]);
    }

    public function show(int $id)
    {
        $res = $this->api->call(
            'puisi',
            'get',
            "/poems/{$id}",
            [],
            false
        );

        abort_if($res->status() === 404, 404);

        if (!$res->successful()) {
            return $this->api->fail($res);
        }

        $statsResponse = $this->api->call(
            'interaction',
            'get',
            "/poems/{$id}/stats",
            [],
            false
        );

        $commentsResponse = $this->api->call(
            'interaction',
            'get',
            "/poems/{$id}/comments",
            [],
            false
        );

        $commentsResult = $commentsResponse->json('data', []);

        return view('poems.show', [
            'poem' => $res->json('data'),
            'stats' => $statsResponse->successful()
                ? $statsResponse->json()
                : ['like_count' => 0, 'comment_count' => 0],
            'comments' => $commentsResponse->successful()
                ? ($commentsResult['data'] ?? [])
                : [],
        ]);
    }

    public function like(int $id)
    {
        $res = $this->api->call(
            'interaction',
            'post',
            "/poems/{$id}/like"
        );

        if (!$res->successful()) {
            return $this->api->fail($res);
        }

        return redirect()
            ->route('poems.show', $id)
            ->with('ok', 'Kamu menyukai puisi ini.');
    }

    public function unlike(int $id)
    {
        $res = $this->api->call(
            'interaction',
            'delete',
            "/poems/{$id}/like"
        );

        if (!$res->successful()) {
            return $this->api->fail($res);
        }

        return redirect()
            ->route('poems.show', $id)
            ->with('ok', 'Like berhasil dibatalkan.');
    }

    public function comment(Request $request, int $id)
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $res = $this->api->call(
            'interaction',
            'post',
            "/poems/{$id}/comments",
            $validated
        );

        if (!$res->successful()) {
            return $this->api->fail($res);
        }

        return redirect()
            ->route('poems.show', $id)
            ->with('ok', 'Komentar berhasil ditambahkan.');
    }

    public function mine(Request $request)
    {
        $res = $this->api->call(
            'puisi',
            'get',
            '/my-poems',
            $request->only('status', 'page')
        );

        if (!$res->successful()) {
            return $this->api->fail($res);
        }

        return view('poems.mine', [
            'poems' => $res->json('data', []),
            'page' => $res->json('current_page', 1),
            'lastPage' => $res->json('last_page', 1),
        ]);
    }

    public function create()
    {
        return view('poems.form', [
            'poem' => null,
            'categories' => $this->categories(),
            'backgrounds' => self::BACKGROUNDS,
        ]);
    }

    public function store(Request $request)
    {
        $res = $this->api->call(
            'puisi',
            'post',
            '/poems',
            $request->only(
                'title',
                'body',
                'background',
                'category',
                'status'
            )
        );

        if (!$res->successful()) {
            return $this->api->fail($res);
        }

        return redirect()
            ->route('poems.show', $res->json('data.id'))
            ->with('ok', 'Puisi dibuat.');
    }

    public function edit(int $id)
    {
        $res = $this->api->call(
            'puisi',
            'get',
            "/poems/{$id}",
            [],
            false
        );

        abort_if($res->status() === 404, 404);

        if (!$res->successful()) {
            return $this->api->fail($res);
        }

        $poem = $res->json('data');

        abort_if(
            (int) $poem['user_id'] !== (int) session('auth_user.id'),
            403
        );

        return view('poems.form', [
            'poem' => $poem,
            'categories' => $this->categories(),
            'backgrounds' => self::BACKGROUNDS,
        ]);
    }

    public function update(Request $request, int $id)
    {
        $res = $this->api->call(
            'puisi',
            'put',
            "/poems/{$id}",
            $request->only(
                'title',
                'body',
                'background',
                'category',
                'status'
            )
        );

        if (!$res->successful()) {
            return $this->api->fail($res);
        }

        return redirect()
            ->route('poems.show', $id)
            ->with('ok', 'Puisi diperbarui.');
    }

    public function destroy(int $id)
    {
        $res = $this->api->call(
            'puisi',
            'delete',
            "/poems/{$id}"
        );

        if (!$res->successful()) {
            return $this->api->fail($res);
        }

        return redirect()
            ->route('poems.index')
            ->with('ok', 'Puisi dihapus.');
    }

    public function tts(Request $request, int $id)
    {
        $data = $request->validate([
            'text' => 'required|string|max:5000',
        ]);

        try {
            // 1. Cek cache audio untuk puisi ini
            $checkResponse = $this->api->call('card', 'get', "/tts/{$id}", [], false);

            if ($checkResponse->successful()) {
                $json = $checkResponse->json();
                if (($json['status'] ?? '') === 'success' && !empty($json['data']['audio_url'])) {
                    return response()->json($json);
                }
            }

            // 2. Generate baru jika belum tersedia
            $genResponse = $this->api->call('card', 'post', '/tts/generate', [
                'poem_id' => $id,
                'text'    => $data['text'],
            ], false);

        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'TTS service tidak bisa dihubungi',
            ], 503);
        }

        if (!$genResponse->successful()) {
            return response()->json([
                'status'  => 'error',
                'message' => 'TTS service error',
            ], $genResponse->status());
        }

        return response()->json($genResponse->json(), $genResponse->status());
    }
}
