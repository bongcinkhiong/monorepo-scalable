<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        $response = Http::acceptJson()
            ->post(config('services.auth.url') . '/api/login', $credentials);

        if ($response->failed()) {
            return back()
                ->withErrors(['email' => $response->json('message') ?? 'Login gagal'])
                ->onlyInput('email');
        }

        $request->session()->regenerate();
        $request->session()->put('auth_token', $response->json('token'));
        $request->session()->put('auth_user', $response->json('user'));

        return redirect()->route('dashboard');
    }

    public function showRegister()
    {
        return view('auth.register');   
    }

    public function register(Request $request)
    {
        $data = $request->validate([
            'name'     => 'required|string|max:255',
            'email'    => 'required|email',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $response = Http::acceptJson()
            ->post(config('services.auth.url') . '/api/register', [
                'name'                  => $data['name'],
                'email'                 => $data['email'],
                'password'              => $data['password'],
                'password_confirmation' => $request->input('password_confirmation'),
            ]);

        if ($response->status() === 422) {
            return back()
                ->withErrors($response->json('errors') ?? ['email' => 'Data tidak valid'])
                ->onlyInput('name', 'email');
        }

        if ($response->failed()) {
            return back()
                ->withErrors(['email' => 'Register gagal, coba lagi'])
                ->onlyInput('name', 'email');
        }

        $request->session()->regenerate();
        $request->session()->put('auth_token', $response->json('token'));
        $request->session()->put('auth_user', $response->json('user'));

        return redirect()->route('dashboard');
    }

    public function logout(Request $request)
    {
        Http::withToken($request->session()->get('auth_token'))
            ->post(config('services.auth.url') . '/api/logout');

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
