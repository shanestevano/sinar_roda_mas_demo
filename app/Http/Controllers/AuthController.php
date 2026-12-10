<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\ErrorReportingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }

        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $throttleKey = Str::transliterate(Str::lower($credentials['email']).'|'.$request->ip());
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            app(ErrorReportingService::class)->logMessage(
                'warning',
                "Rate limit login tercapai untuk kredensial: {$credentials['email']}",
                ['email' => $credentials['email']],
                $request,
                'AUTH'
            );

            return back()->withErrors([
                'email' => "Terlalu banyak percobaan login. Silakan coba lagi dalam {$seconds} detik.",
            ])->onlyInput('email');
        }

        $remember = (bool) $request->boolean('remember');

        if (Auth::attempt($credentials, $remember)) {
            RateLimiter::clear($throttleKey);
            $user = Auth::user();

            if (! $user->is_active) {
                app(ErrorReportingService::class)->logMessage(
                    'warning',
                    "Akun non-aktif mencoba login: {$credentials['email']}",
                    ['email' => $credentials['email']],
                    $request,
                    'AUTH'
                );
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return back()->withErrors(['email' => 'Akun Anda dinonaktifkan. Silakan hubungi Administrator.']);
            }

            $request->session()->regenerate();
            ActivityLog::record('LOGIN', 'User masuk ke sistem: ' . $user->name . ' (' . strtoupper($user->role) . ')');

            return redirect()->intended(route('dashboard'));
        }

        RateLimiter::hit($throttleKey, 60);
        app(ErrorReportingService::class)->logMessage(
            'warning',
            "Percobaan login gagal untuk kredensial: {$credentials['email']}",
            ['email' => $credentials['email']],
            $request,
            'AUTH'
        );

        return back()->withErrors([
            'email' => 'Kombinasi email dan kata sandi tidak cocok.',
        ])->onlyInput('email');
    }

    public function quickLogin(string $role): RedirectResponse
    {
        if (! app()->environment(['local', 'testing'])) {
            abort(404);
        }

        $validRoles = ['admin', 'owner', 'gudang', 'kasir'];
        if (! in_array($role, $validRoles)) {
            abort(404);
        }

        $user = User::where('role', $role)->where('is_active', true)->first();
        if (! $user) {
            return back()->with('error', "User dengan peran {$role} tidak ditemukan.");
        }

        Auth::login($user);
        request()->session()->regenerate();
        ActivityLog::record('QUICK_LOGIN', "Simulasi login cepat sebagai: {$user->name} ({$role})");

        return redirect()->route('dashboard');
    }

    public function logout(Request $request): RedirectResponse
    {
        if (Auth::check()) {
            ActivityLog::record('LOGOUT', 'User keluar dari sistem: ' . Auth::user()->name);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
