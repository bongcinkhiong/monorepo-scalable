@extends('layouts.app')

@section('content')
    <h2 class="text-2xl font-bold">{{ $poem['title'] }}</h2>
    <div class="text-sm text-gray-500 mb-4">oleh {{ $poem['author_name'] }} · {{ $poem['category'] }}</div>

    <div class="bg-white rounded-lg shadow p-4 mb-4">
        <pre class="whitespace-pre-wrap font-serif text-lg leading-relaxed">{{ $poem['body'] }}</pre>
    </div>

    @if(!empty($poem['card_url']))
        <h4 class="font-bold mb-2">Kartu puisi</h4>
        <img class="max-w-full rounded mb-4" src="{{ $poem['card_url'] }}" alt="Kartu puisi"
            onerror="this.replaceWith(document.createTextNode('Kartu belum tersedia (service template belum jalan).'))">
    @endif

    @if((int) session('auth_user.id') === (int) $poem['user_id'])
        <div class="flex items-center gap-3">
            <a href="{{ route('poems.edit', $poem['id']) }}" class="bg-blue-600 text-white px-3 py-1 rounded text-sm">Edit</a>
            <form method="POST" action="{{ route('poems.destroy', $poem['id']) }}"
                onsubmit="return confirm('Hapus puisi ini?')">
                @csrf
                @method('DELETE')
                <button class="bg-red-600 text-white px-3 py-1 rounded text-sm">Hapus</button>
            </form>
        </div>
    @endif
@endsection
