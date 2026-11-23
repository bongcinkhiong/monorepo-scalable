<?php

namespace App\Http\Controllers;

use App\Services\AuthClient;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function __construct(private AuthClient $auth)
    {
    }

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

        try {
            $response = $this->auth->request('post', '/api/login', $credentials);
        } catch (\RuntimeException $e) {
            return back()
                ->withErrors(['email' => 'Layanan login sedang tidak tersedia, coba lagi nanti.'])
                ->onlyInput('email');
        }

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

        try {
            $response = $this->auth->request('post', '/api/register', [
                'name'                  => $data['name'],
                'email'                 => $data['email'],
                'password'              => $data['password'],
                'password_confirmation' => $request->input('password_confirmation'),
            ]);
        } catch (\RuntimeException $e) {
            return back()
                ->withErrors(['email' => 'Layanan registrasi sedang tidak tersedia.'])
                ->onlyInput('name', 'email');
        }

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
        try {
            $this->auth->request('post', '/api/logout', [], $request->session()->get('auth_token'));
        } catch (\RuntimeException $e) {
            // abaikan, session FE tetap dihapus
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
