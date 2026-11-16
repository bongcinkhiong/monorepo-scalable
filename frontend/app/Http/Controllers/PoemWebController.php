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
        return $this->api->call('puisi', 'get', '/categories', [], false)->json('data', []);
    }

    public function index(Request $request)
    {
        $res = $this->api->call('puisi', 'get', '/poems', $request->only('category', 'page'), false);

        return view('poems.index', [
            'poems' => $res->json('data', []),
            'page' => $res->json('current_page', 1),
            'lastPage' => $res->json('last_page', 1),
            'categories' => $this->categories(),
            'category' => $request->query('category'),
        ]);
    }

    public function show(int $id)
    {
        $res = $this->api->call('puisi', 'get', "/poems/{$id}", [], false);
        abort_if($res->status() === 404, 404);

        return view('poems.show', ['poem' => $res->json('data')]);
    }

    public function mine(Request $request)
    {
        $res = $this->api->call('puisi', 'get', '/my-poems', $request->only('status', 'page'));
        if (!$res->successful())
            return $this->api->fail($res);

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
            $request->only('title', 'body', 'background', 'category', 'status')
        );

        if (!$res->successful())
            return $this->api->fail($res);

        return redirect()->route('poems.show', $res->json('data.id'))->with('ok', 'Puisi dibuat.');
    }

    public function edit(int $id)
    {
        $res = $this->api->call('puisi', 'get', "/poems/{$id}", [], false);
        abort_if($res->status() === 404, 404);

        $poem = $res->json('data');
        abort_if((int) $poem['user_id'] !== (int) session('auth_user.id'), 403);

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
            $request->only('title', 'body', 'background', 'category', 'status')
        );

        if (!$res->successful())
            return $this->api->fail($res);

        return redirect()->route('poems.show', $id)->with('ok', 'Puisi diperbarui.');
    }

    public function destroy(int $id)
    {
        $res = $this->api->call('puisi', 'delete', "/poems/{$id}");
        if (!$res->successful())
            return $this->api->fail($res);

        return redirect()->route('poems.index')->with('ok', 'Puisi dihapus.');
    }


}
