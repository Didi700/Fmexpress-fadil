<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use App\Models\User;

class AuthController extends Controller
{
    public function showLogin()
    {
        if (Auth::check()) {
            return $this->redirectBasedOnRole();
        }
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        if (Auth::attempt($credentials, $request->filled('remember'))) {
            $request->session()->regenerate();

            $user = Auth::user();
            Log::info("Connexion réussie - User: {$user->email} - Role: {$user->role} - IP: {$request->ip()}");

            return $this->redirectBasedOnRole();
        }

        Log::warning("Tentative de connexion échouée - Email: {$credentials['email']} - IP: {$request->ip()}");

        return back()->withErrors([
            'email' => 'Ces identifiants ne correspondent pas à nos enregistrements.',
        ])->onlyInput('email');
    }

    public function showRegister()
    {
        if (Auth::check()) {
            return $this->redirectBasedOnRole();
        }
        return view('auth.register');
    }

    public function register(Request $request)
    {
        $validated = $request->validate([
            'prenom'     => 'required|string|max:255',
            'nom'        => 'required|string|max:255',
            'email'      => 'required|string|email|max:255|unique:users',
            'password'   => 'required|string|min:6|confirmed',
            'telephone'  => 'nullable|string',
        ]);

        $user = User::create([
            'prenom'    => $validated['prenom'],
            'nom'       => $validated['nom'],
            'email'     => $validated['email'],
            'password'  => Hash::make($validated['password']),
            'telephone' => $validated['telephone'] ?? null,
            'role'      => 'CLIENT',
        ]);

        Auth::login($user);

        Log::info("Nouvel utilisateur inscrit - Email: {$user->email} - IP: {$request->ip()}");

        return redirect()->route('dashboard');
    }

    public function logout(Request $request)
    {
        $email = Auth::user()->email;
        Log::info("Déconnexion - User: {$email} - IP: {$request->ip()}");

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect()->route('login');
    }

    private function redirectBasedOnRole()
    {
        $user = Auth::user();
        if ($user->isAdmin()) {
            return redirect()->route('admin.dashboard');
        }
        return redirect()->route('dashboard');
    }
}