<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Puisi</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-gray-100 min-h-screen">
    <nav class="bg-white shadow">
        <div class="max-w-3xl mx-auto px-4 py-3 flex items-center gap-4 flex-wrap">
            <a href="{{ route('poems.index') }}" class="font-bold text-lg">Puisi</a>

            @if(session('auth_token'))
                <a href="{{ route('poems.create') }}" class="text-gray-700 hover:underline">Tulis</a>
                <a href="{{ route('poems.mine') }}" class="text-gray-700 hover:underline">Puisi Saya</a>
                <span class="flex-1"></span>
                <span class="text-sm text-gray-500">{{ session('auth_user.name') }}</span>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="bg-gray-800 text-white px-3 py-1 rounded text-sm">Keluar</button>
                </form>
            @else
                <span class="flex-1"></span>
                <a href="{{ route('login') }}" class="text-blue-600 hover:underline">Masuk</a>
                <a href="{{ route('register') }}" class="text-blue-600 hover:underline">Daftar</a>
            @endif
        </div>
    </nav>

    <main class="max-w-3xl mx-auto px-4 py-6">
        @if(session('ok'))
            <div class="bg-green-100 text-green-800 p-3 rounded mb-4">{{ session('ok') }}</div>
        @endif
        @if($errors->any())
            <div class="bg-red-100 text-red-800 p-3 rounded mb-4">
                @foreach($errors->all() as $e) <div>{{ $e }}</div> @endforeach
            </div>
        @endif

        @yield('content')
    </main>
</body>
</html>
