@extends('layouts.app')

@section('content')

    <div class="mb-4">
        <a href="{{ route('poems.index') }}"
           class="text-blue-600 hover:underline text-sm">
            ← Kembali ke daftar puisi
        </a>
    </div>

    <article class="bg-white rounded-xl shadow p-6 mb-5">

        <div class="mb-4">
            <span class="text-sm text-gray-500">
                {{ ucfirst($poem['category']) }}
            </span>

            <h2 class="text-2xl font-bold mt-2">
                {{ $poem['title'] }}
            </h2>

            <p class="text-sm text-gray-500 mt-2">
                Ditulis oleh {{ $poem['author_name'] }}
            </p>
        </div>

        <div class="border-t border-gray-100 pt-5">
            <pre class="whitespace-pre-wrap font-serif text-lg leading-relaxed">{{ $poem['body'] }}</pre>
        </div>

        @if(!empty($poem['card_url']))
            <div class="mt-5">
                <h3 class="font-bold mb-2">Kartu puisi</h3>

                <img
                    class="max-w-full rounded-lg"
                    src="{{ $poem['card_url'] }}"
                    alt="Kartu puisi"
                    onerror="this.replaceWith(document.createTextNode('Kartu puisi belum tersedia.'))"
                >
            </div>
        @endif

    </article>

    {{-- Statistik interaksi --}}
    <section class="bg-white rounded-xl shadow p-5 mb-5">

        <h3 class="font-bold text-lg mb-4">
            Interaksi Puisi
        </h3>

        <div class="flex gap-6 text-sm text-gray-600 mb-5">
            <div>
                <span class="font-bold text-xl text-gray-900">
                    {{ $stats['like_count'] ?? 0 }}
                </span>
                <p>Like</p>
            </div>

            <div>
                <span class="font-bold text-xl text-gray-900">
                    {{ $stats['comment_count'] ?? 0 }}
                </span>
                <p>Komentar</p>
            </div>
        </div>

        @if(session('auth_token'))
            <div class="flex flex-wrap gap-3">

                <form method="POST"
                      action="{{ route('poems.like', $poem['id']) }}">
                    @csrf

                    <button type="submit"
                            class="bg-blue-600 hover:bg-blue-700 text-white px-5 py-2 rounded-lg">
                        ♥ Like
                    </button>
                </form>

                <form method="POST"
                      action="{{ route('poems.unlike', $poem['id']) }}">
                    @csrf
                    @method('DELETE')

                    <button type="submit"
                            class="border border-gray-300 hover:bg-gray-100 px-5 py-2 rounded-lg">
                        Unlike
                    </button>
                </form>

            </div>
        @else
            <p class="text-sm text-gray-500">
                <a href="{{ route('login') }}"
                   class="text-blue-600 hover:underline">
                    Login
                </a>
                untuk menyukai puisi ini.
            </p>
        @endif

    </section>

    {{-- Komentar --}}
    <section class="bg-white rounded-xl shadow p-5 mb-5">

        <h3 class="font-bold text-lg mb-4">
            Komentar ({{ $stats['comment_count'] ?? 0 }})
        </h3>

        @if(session('auth_token'))
            <form method="POST"
                  action="{{ route('poems.comment', $poem['id']) }}"
                  class="mb-6">

                @csrf

                <label class="block text-sm font-semibold mb-2">
                    Tulis komentar
                </label>

                <textarea
                    name="body"
                    rows="4"
                    required
                    maxlength="5000"
                    placeholder="Bagikan pendapatmu tentang puisi ini..."
                    class="w-full border rounded-lg px-4 py-3 focus:ring-2 focus:ring-blue-400 focus:outline-none"
                >{{ old('body') }}</textarea>

                <button type="submit"
                        class="mt-3 bg-blue-600 hover:bg-blue-700 text-white px-5 py-2 rounded-lg">
                    Kirim Komentar
                </button>

            </form>
        @else
            <p class="text-sm text-gray-500 mb-5">
                <a href="{{ route('login') }}"
                   class="text-blue-600 hover:underline">
                    Login
                </a>
                untuk menulis komentar.
            </p>
        @endif

        <div class="space-y-4">

            @forelse($comments as $comment)

                <div class="border-t pt-4">

                    <div class="flex justify-between gap-3">
                        <span class="font-semibold">
                            {{ $comment['name'] ?? 'Pengguna' }}
                        </span>

                        <span class="text-xs text-gray-400">
                            {{ isset($comment['created_at'])
                                ? \Carbon\Carbon::parse($comment['created_at'])->format('d M Y H:i')
                                : '' }}
                        </span>
                    </div>

                    <p class="text-gray-700 mt-2 whitespace-pre-line">
                        {{ $comment['body'] }}
                    </p>

                </div>

            @empty

                <p class="text-gray-500 text-sm">
                    Belum ada komentar. Jadilah yang pertama berkomentar!
                </p>

            @endforelse

        </div>

    </section>

    {{-- Tombol pemilik puisi --}}
    @if((int) session('auth_user.id') === (int) $poem['user_id'])

        <div class="flex items-center gap-3 mb-6">

            <a href="{{ route('poems.edit', $poem['id']) }}"
               class="bg-blue-600 text-white px-4 py-2 rounded-lg text-sm">
                Edit Puisi
            </a>

            <form method="POST"
                  action="{{ route('poems.destroy', $poem['id']) }}"
                  onsubmit="return confirm('Hapus puisi ini?')">

                @csrf
                @method('DELETE')

                <button type="submit"
                        class="bg-red-600 text-white px-4 py-2 rounded-lg text-sm">
                    Hapus Puisi
                </button>

            </form>

        </div>

    @endif

@endsection
