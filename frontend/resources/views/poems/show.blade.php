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

        <div class="border-t border-gray-300 pt-5">
            <div class="border p-5 br-4 rounded-md" style="background-color: #e4e9f5; border-color: #1447e6;">
                <pre class="whitespace-pre-wrap font-serif text-md leading-relaxed">{{ $poem['body'] }}</pre>
            </div>
        </div>

        <div class="mb-4 mt-5">
            <button type="button"
                    id="tts-btn"
                    data-state="idle"
                    aria-live="polite"
                    class="inline-flex items-center gap-2 bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg text-sm disabled:opacity-70 disabled:cursor-not-allowed">

                {{-- Status: siap diklik --}}
                <span data-tts="idle">
                    🔊 <span>Dengarkan puisi</span>
                </span>

                {{-- Status: loading --}}
                <span data-tts="loading" hidden>
                    <svg class="tts-spinner" width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <circle opacity="0.25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path opacity="0.75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                    </svg>
                    <span>Memuat suara...</span>
                </span>

                {{-- Status: bersuara --}}
                <span data-tts="playing" hidden>
                    ⏹ <span>Berhenti (sedang dibacakan)</span>
                </span>
            </button>

            {{-- Notifikasi failover / status audio --}}
            <div id="tts-alert"
                 role="alert"
                 class="hidden mt-3 bg-red-50 border border-red-200 text-red-700 text-sm rounded-lg px-4 py-2">
            </div>
            <div id="tts-fallback-info"
                 role="status"
                 class="hidden mt-3 bg-amber-50 border border-amber-200 text-amber-800 text-sm rounded-lg px-4 py-2">
            </div>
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

<style>
    #tts-btn [data-tts] {
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        white-space: nowrap;
    }
    #tts-btn [data-tts][hidden] {
        display: none;
    }
    .tts-spinner {
        width: 16px;
        height: 16px;
        flex-shrink: 0;
        animation: tts-spin 1s linear infinite;
    }
    @keyframes tts-spin {
        to { transform: rotate(360deg); }
    }
</style>

<script>
(function () {
    const btn          = document.getElementById('tts-btn');
    const alertBox     = document.getElementById('tts-alert');
    const fallbackInfo = document.getElementById('tts-fallback-info');
    if (!btn) return;

    const TTS_URL  = @json(route('poems.tts', $poem['id']));
    const CSRF     = @json(csrf_token());
    const TTS_TEXT = @json($poem['body']);
    const TIMEOUT_MS = 15000;

    let audio = null;
    let audioUrl = null;     // cache blob supaya putar ulang tidak fetch lagi
    let alertTimer = null;

    function setState(state) {
        btn.dataset.state = state;
        btn.disabled = (state === 'loading');
        btn.querySelectorAll('[data-tts]').forEach(el => {
            el.hidden = (el.dataset.tts !== state);
        });
    }

    function showError(statusCode) {
        alertBox.textContent = `Suara gagal dimuat, coba lagi nanti (${statusCode})`;
        alertBox.classList.remove('hidden');
        clearTimeout(alertTimer);
        alertTimer = setTimeout(() => alertBox.classList.add('hidden'), 7000);
    }

    function hideError() {
        clearTimeout(alertTimer);
        alertBox.classList.add('hidden');
    }

    async function loadAudio() {
        const controller = new AbortController();
        const timer = setTimeout(() => controller.abort(), TIMEOUT_MS);

        try {
            const res = await fetch(TTS_URL, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': CSRF,
                    'Accept': 'application/json',
                },
                body: JSON.stringify({ text: TTS_TEXT }),
                signal: controller.signal,
            });

            if (!res.ok) {
                const err = new Error('TTS error');
                err.status = res.status;
                throw err;
            }

            const data = await res.json();
            const streamUrl = data?.data?.audio_url;

            if (!streamUrl) {
                const err = new Error('No audio URL');
                err.status = 500;
                throw err;
            }

            if (fallbackInfo) {
                if (data?.data?.is_temporary) {
                    fallbackInfo.textContent = 'Menggunakan suara cadangan lokal sementara. Versi kualitas tinggi sedang diproses di latar belakang.';
                    fallbackInfo.classList.remove('hidden');
                } else {
                    fallbackInfo.classList.add('hidden');
                }
            }

            audioUrl = data?.data?.is_temporary ? null : streamUrl;
            return streamUrl;
        } catch (e) {
            if (e.status) throw e;
            const err = new Error('TTS unreachable');
            err.status = (e.name === 'AbortError') ? 504 : 503;
            throw err;
        } finally {
            clearTimeout(timer);
        }
    }

    function stop() {
        if (audio) {
            audio.pause();
            audio.currentTime = 0;
        }
        setState('idle');
    }

    async function play(targetUrl) {
        if (!audio) {
            audio = new Audio(targetUrl);
            audio.addEventListener('ended', () => setState('idle'));
            audio.addEventListener('error', () => {
                audio = null;
                setState('idle');
                showError(415);
            });
        } else if (audio.src !== targetUrl) {
            audio.src = targetUrl;
        }

        try {
            await audio.play();
            setState('playing');
        } catch (e) {
            setState('idle');
            showError(500);
        }
    }

    btn.addEventListener('click', async function () {
        const state = btn.dataset.state;

        if (state === 'playing') return stop();
        if (state === 'loading') return;

        hideError();

        let targetUrl = audioUrl;
        if (!targetUrl) {
            setState('loading');
            try {
                targetUrl = await loadAudio();
            } catch (e) {
                setState('idle');
                showError(e.status || 500);
                return;
            }
        }

        await play(targetUrl);
    });

    // Bersihkan saat pindah halaman
    window.addEventListener('beforeunload', () => {
        if (audio) audio.pause();
    });
})();
</script>
@endsection
