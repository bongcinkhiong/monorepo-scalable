<?php

namespace App\Http\Controllers;

use App\Models\PoemIndex;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'in:latest,top,recommended'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = PoemIndex::query();

        // Search berdasarkan judul dan isi puisi
        if (!empty($validated['q'])) {
            $keyword = $validated['q'];

            $query->where(function ($q) use ($keyword) {
                $q->where('title', 'LIKE', "%{$keyword}%")
                  ->orWhere('body', 'LIKE', "%{$keyword}%");
            });
        }

        // Filter berdasarkan kategori
        if (!empty($validated['category'])) {
            $query->where(
                'category',
                $validated['category']
            );
        }

        $sort = $validated['sort'] ?? 'latest';

        // Pengurutan hasil pencarian
        if ($sort === 'top') {
            $query->orderByDesc('like_count')
                  ->orderByDesc('created_at');
        } elseif ($sort === 'recommended') {
            // Sementara menggunakan popularitas interaksi.
            // Algoritma final perlu disepakati dengan kelompok.
            $query->orderByRaw('(like_count + comment_count) DESC')
                  ->orderByDesc('created_at');
        } else {
            $query->orderByDesc('created_at');
        }

        $poems = $query->paginate(
            $validated['per_page'] ?? 10
        );

        return response()->json([
            'message' => 'Search results retrieved successfully.',
            'filters' => [
                'q' => $validated['q'] ?? null,
                'category' => $validated['category'] ?? null,
                'sort' => $sort,
            ],
            'data' => $poems,
        ]);
    }
}
