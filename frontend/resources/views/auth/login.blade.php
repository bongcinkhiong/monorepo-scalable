<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen flex items-center justify-center bg-gray-100">
    <form method="POST" action="{{ route('login') }}"
          class="bg-white p-8 rounded-xl shadow w-full max-w-sm space-y-4">
        @csrf
        <h1 class="text-2xl font-bold text-center">Login</h1>
        <p class="text-md text-center font-medium text-gray-600">Selamat datang kembali di Puisi</p>
        <div>
            <label class="block text-sm mb-1">Email</label>
            <input type="email" name="email" value="{{ old('email') }}"
                   class="w-full border rounded px-3 py-2" required autofocus>
            @error('email')
                <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label class="block text-sm mb-1">Password</label>
            <input type="password" name="password"
                   class="w-full border rounded px-3 py-2" required>
        </div>

        <button class="w-full bg-blue-600 text-white py-2 rounded hover:bg-blue-700">
            Masuk
        </button>
                <p class="text-sm text-center">
        Belum punya akun?
        <a href="{{ route('register') }}" class="text-blue-600 hover:underline">Daftar</a>
    </p>
    </form>


</body>
</html>
