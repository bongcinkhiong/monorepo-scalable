<?php

namespace App\Http\Controllers;

use App\Models\Poem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use App\Models\Outbox;
use Illuminate\Support\Facades\DB;

class PoemController extends Controller
{
    private bool $cacheDown = false;
    private const TTL_DETAIL = 300;
    private const TTL_LIST = 60;

    // GET /api/poems?user_id=1&category=sedih&per_page=10
    public function index(Request $request): JsonResponse
    {
        $version = $this->listVersion();
        $key = "poems:list:v{$version}:" . md5(json_encode($request->query()));

        $hit = true;
        $data = $this->remember($key, self::TTL_LIST, function () use ($request, &$hit) {
            $hit = false;

            $query = Poem::where('status', 'published');
            if ($request->filled('user_id')) {
                $query->where('user_id', $request->integer('user_id'));
            }
            if ($request->filled('category')) {
                $query->where('category', $request->string('category'));
            }

            return $query->latest()->paginate($request->integer('per_page', 10))->toArray();
        });

        return response()->json($data)->header('X-Cache', $this->cacheHeader($hit));
    }

    public function show(int $id): JsonResponse
    {
        $hit = true;
        $data = $this->remember("poem:{$id}", self::TTL_DETAIL, function () use ($id, &$hit) {
            $hit = false;
            return Poem::findOrFail($id)->toArray();
        });

        return response()->json(['data' => $data])->header('X-Cache', $this->cacheHeader($hit));
    }


    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => 'required|string|max:150',
            'body' => 'required|string',
            'background' => 'nullable|string|max:30',
            'category' => ['nullable', 'in:' . implode(',', Poem::CATEGORIES)],
            'status' => 'nullable|in:draft,published',
        ]);

        $poem = DB::transaction(function () use ($data, $request) {
            $poem = Poem::create($data + [
                'user_id'     => $request->attributes->get('user_id'),
                'author_name' => $request->attributes->get('user_name'),
            ]);
            Outbox::record('poem.created', $this->payload($poem->fresh()));
            return $poem;
        });

        return response()->json(['data' => $poem->fresh()], 201);
    }

    // PUT /api/poems/{id}
    public function update(Request $request, int $id): JsonResponse
    {
        $poem = Poem::findOrFail($id);

        if ($poem->user_id !== $request->attributes->get('user_id')) {
            return response()->json(['message' => 'Forbidden: bukan pemilik puisi'], 403);
        }

        $data = $request->validate([
            'title' => 'sometimes|required|string|max:150',
            'body' => 'sometimes|required|string',
            'background' => 'nullable|string|max:30',
            'category' => ['sometimes', 'nullable', 'in:' . implode(',', Poem::CATEGORIES)],
            'status' => 'nullable|in:draft,published',
        ]);

        DB::transaction(function () use ($poem, $data) {
            $poem->update($data);
            Outbox::record('poem.updated', $this->payload($poem->fresh()));
        });

        return response()->json(['data' => $poem->fresh()]);
    }

    // DELETE /api/poems/{id}
    public function destroy(Request $request, int $id): JsonResponse
    {
        $poem = Poem::findOrFail($id);

        if ($poem->user_id !== $request->attributes->get('user_id')) {
            return response()->json(['message' => 'Forbidden: bukan pemilik puisi'], 403);
        }

        DB::transaction(function () use ($poem, $id) {
            $poem->delete();
            Outbox::record('poem.deleted', ['poem_id' => $id]);
        });

        return response()->json(['message' => 'Puisi dihapus']);
    }
    // Hapus cache detail + naikkan versi list (semua cache list lama jadi tidak terpakai)

    private function payload(Poem $poem): array
    {
        return [
            'poem_id' => $poem->id,
            'user_id' => $poem->user_id,
            'author_name' => $poem->author_name,
            'title' => $poem->title,
            'body' => $poem->body,
            'background' => $poem->background,
            'category' => $poem->category,
            'status' => $poem->status,
        ];
    }

    public function mine(Request $request): JsonResponse
    {
        $query = Poem::where('user_id', $request->attributes->get('user_id'));

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        return response()->json(
            $query->latest()->paginate($request->integer('per_page', 10))
        );
    }

    private function remember(string $key, int $ttl, \Closure $fn)
    {
        try {
            return Cache::remember($key, $ttl, $fn);
        } catch (\Throwable $e) {
            $this->cacheDown = true;
            Log::warning('Cache tidak tersedia, fallback ke database: ' . $e->getMessage());
            return $fn();
        }
    }

    private function listVersion(): int
    {
        try {
            return (int) Cache::get('poems:list:version', 0);
        } catch (\Throwable $e) {
            $this->cacheDown = true;
            return 0;
        }
    }

    private function cacheHeader(bool $hit): string
    {
        return $this->cacheDown ? 'BYPASS' : ($hit ? 'HIT' : 'MISS');
    }
}
