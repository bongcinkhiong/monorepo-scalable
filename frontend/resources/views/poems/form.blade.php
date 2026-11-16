@extends('layouts.app')

@section('content')
    <h2 class="text-2xl font-bold mb-4">{{ $poem ? 'Edit Puisi' : 'Tulis Puisi' }}</h2>

    <form method="POST" action="{{ $poem ? route('poems.update', $poem['id']) : route('poems.store') }}"
        class="bg-white rounded-lg shadow p-4 space-y-4">
        @csrf
        @if($poem)
            @method('PUT')
        @endif

        <div>
            <label class="block text-sm mb-1">Judul</label>
            <input name="title" value="{{ old('title', $poem['title'] ?? '') }}" class="w-full border rounded px-3 py-2"
                required maxlength="150">
        </div>

        <div>
            <label class="block text-sm mb-1">Isi puisi</label>
            <textarea name="body" rows="10" class="w-full border rounded px-3 py-2"
                required>{{ old('body', $poem['body'] ?? '') }}</textarea>
        </div>

        <div>
            <label class="block text-sm mb-1">Kategori</label>
            <select name="category" class="w-full border rounded px-3 py-2">
                @foreach($categories as $c)
                    <option value="{{ $c }}" @selected(old('category', $poem['category'] ?? 'lainnya') === $c)>{{ ucfirst($c) }}
                    </option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-sm mb-1">Background kartu</label>
            <select name="background" class="w-full border rounded px-3 py-2">
                @foreach($backgrounds as $b)
                    <option value="{{ $b }}" @selected(old('background', $poem['background'] ?? '') === $b)>{{ $b }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-sm mb-1">Pratinjau</label>
            <img id="preview" class="w-full rounded border" alt="Pratinjau kartu">
        </div>

        <script>
            (function () {
                const cardBase = @json(rtrim(config('services.card.url') ?? 'http://localhost:8003', '/'));
                const author = @json(session('auth_user.name') ?? '');
                const img = document.getElementById('preview');
                const f = img.closest('form');

                function updatePreview() {
                    const q = new URLSearchParams({
                        judul: f.elements['title'].value || 'Judul Puisi',
                        penulis: author,
                        bait: (f.elements['body'].value || 'Isi puisi...').substring(0, 150),
                        bg: f.elements['background'].value,
                    });
                    img.src = cardBase + '/api/card?' + q.toString();
                }

                ['title', 'body', 'background'].forEach(function (n) {
                    f.elements[n].addEventListener('change', updatePreview);
                });
                updatePreview();
            })();
        </script>

        <div>
            <label class="block text-sm mb-1">Status</label>
            <select name="status" class="w-full border rounded px-3 py-2">
                <option value="published" @selected(old('status', $poem['status'] ?? 'published') === 'published')>Published
                </option>
                <option value="draft" @selected(old('status', $poem['status'] ?? '') === 'draft')>Draft</option>
            </select>
        </div>

        <button class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">Simpan</button>
    </form>
@endsection
