<?php

namespace App\Http\Controllers;

use App\Models\Poem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PoemController extends Controller
{
    // GET /api/poems?user_id=1&per_page=10
    public function index(Request $request): JsonResponse
    {
        $query = Poem::where('status', 'published');

        if ($request->filled('user_id')) {
            $query->where('user_id', $request->integer('user_id'));
        }

        if ($request->filled('category')) {
            $query->where('category', $request->string('category'));
        }

        return response()->json(
            $query->latest()->paginate($request->integer('per_page', 10))
        );
    }

    // GET /api/poems/{id}
    public function show(int $id): JsonResponse
    {
        return response()->json(['data' => Poem::findOrFail($id)]);
    }

    // POST /api/poems
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => 'required|string|max:150',
            'body' => 'required|string',
            'background' => 'nullable|string|max:30',
            'category' => ['nullable', 'in:' . implode(',', Poem::CATEGORIES)],
            'status' => 'nullable|in:draft,published',
        ]);

        $poem = Poem::create($data + [
            'user_id' => $request->attributes->get('user_id'),
            'author_name' => $request->attributes->get('user_name'),
        ]);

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
            'category' => ['nullable', 'in:' . implode(',', Poem::CATEGORIES)],
            'status' => 'nullable|in:draft,published',
        ]);

        $poem->update($data);

        return response()->json(['data' => $poem->fresh()]);
    }

    // DELETE /api/poems/{id}
    public function destroy(Request $request, int $id): JsonResponse
    {
        $poem = Poem::findOrFail($id);

        if ($poem->user_id !== $request->attributes->get('user_id')) {
            return response()->json(['message' => 'Forbidden: bukan pemilik puisi'], 403);
        }

        $poem->delete();

        return response()->json(['message' => 'Puisi dihapus']);
    }
}
