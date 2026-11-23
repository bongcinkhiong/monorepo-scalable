@forelse($poems as $p)
    @php $pid = $p['poem_id'] ?? $p['id']; @endphp
    <div class="bg-white rounded-lg shadow p-4 mb-3">
        @if(!empty($p['card_url']))
            <a href="{{ route('poems.show', $pid) }}">
                <img src="{{ $p['card_url'] }}" alt="Kartu {{ $p['title'] }}" loading="lazy" class="w-full rounded mb-2">
            </a>
        @endif
        <h3 class="font-bold text-lg">
            <a href="{{ route('poems.show', $pid) }}" class="hover:underline">{{ $p['title'] }}</a>
        </h3>
        <div class="text-sm text-gray-500">
            oleh {{ $p['author_name'] ?? '-' }} · {{ $p['category'] ?? '-' }}
            @if(($p['status'] ?? '') === 'draft') · <b>draft</b> @endif
        </div>
        <p class="mt-2">{{ \Illuminate\Support\Str::limit($p['body'] ?? '', 140) }}</p>
    </div>
@empty
    <p class="text-gray-500">Belum ada puisi.</p>
@endforelse

@if($lastPage > 1)
    <div class="flex items-center gap-3 mt-4">
        @if($page > 1)
            <a class="bg-gray-800 text-white px-3 py-1 rounded text-sm"
                href="{{ request()->fullUrlWithQuery(['page' => $page - 1]) }}">« Sebelumnya</a>
        @endif
        <span class="text-sm text-gray-500">Halaman {{ $page }} / {{ $lastPage }}</span>
        @if($page < $lastPage)
            <a class="bg-gray-800 text-white px-3 py-1 rounded text-sm"
                href="{{ request()->fullUrlWithQuery(['page' => $page + 1]) }}">Berikutnya »</a>
        @endif
    </div>
@endif
