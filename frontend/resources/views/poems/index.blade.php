@extends('layouts.app')

@section('content')
    <h2 class="text-2xl font-bold mb-4">Semua Puisi</h2>

    <form method="GET" action="{{ route('poems.index') }}" class="mb-4">
        <select name="category" onchange="this.form.submit()" class="border rounded px-3 py-2">
            <option value="">Semua kategori</option>
            @foreach($categories as $c)
                <option value="{{ $c }}" @selected($category === $c)>{{ ucfirst($c) }}</option>
            @endforeach
        </select>
    </form>

    @include('poems._list')
@endsection
