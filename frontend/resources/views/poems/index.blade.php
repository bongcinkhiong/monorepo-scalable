@extends('layouts.app')

@section('content')

    <div class="mb-6">
        <h2 class="text-2xl font-bold mb-2">Jelajahi Puisi</h2>

        <p class="text-gray-500 mb-5">
            Temukan puisi berdasarkan judul, isi, atau kategori.
        </p>

        <form method="GET"
              action="{{ route('poems.index') }}"
              class="bg-white rounded-xl shadow p-4 space-y-4">

            <div>
                <label class="block text-sm font-semibold mb-2">
                    Cari puisi
                </label>

                <input
                    type="text"
                    name="q"
                    value="{{ $keyword ?? '' }}"
                    placeholder="Masukkan judul atau kata kunci puisi..."
                    class="w-full border rounded-lg px-4 py-3 focus:ring-2 focus:ring-blue-400 focus:outline-none"
                >
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">

                <div>
                    <label class="block text-sm font-semibold mb-2">
                        Kategori
                    </label>

                    <select name="category"
                            class="w-full border rounded-lg px-3 py-2">

                        <option value="">Semua kategori</option>

                        @foreach($categories as $c)
                            <option value="{{ $c }}"
                                @selected(($category ?? '') === $c)>
                                {{ ucfirst($c) }}
                            </option>
                        @endforeach

                    </select>
                </div>

                <div>
                    <label class="block text-sm font-semibold mb-2">
                        Urutkan
                    </label>

                    <select name="sort"
                            class="w-full border rounded-lg px-3 py-2">

                        <option value="latest"
                            @selected(($sort ?? 'latest') === 'latest')>
                            Terbaru
                        </option>

                        <option value="top"
                            @selected(($sort ?? '') === 'top')>
                            Terpopuler
                        </option>

                        <option value="recommended"
                            @selected(($sort ?? '') === 'recommended')>
                            Rekomendasi
                        </option>

                    </select>
                </div>

            </div>

            <div class="flex gap-2">

                <button type="submit"
                        class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-2 rounded-lg">
                    Cari Puisi
                </button>

                <a href="{{ route('poems.index') }}"
                   class="border px-5 py-2 rounded-lg hover:bg-gray-50">
                    Reset
                </a>

            </div>

        </form>
    </div>

    <div class="flex justify-between items-center mb-4">

        <h3 class="font-bold text-lg">Hasil Pencarian</h3>

        <span class="text-sm text-gray-500">
            Halaman {{ $page }} dari {{ $lastPage }}
        </span>

    </div>

    @include('poems._list')

@endsection
