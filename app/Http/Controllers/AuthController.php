<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function showLogin()
    {
        $quickAccessEnabled = app()->environment('local', 'testing')
            && (config('app.expo_quick_login') || config('app.demo_mode'));
        $quickRoles = [];

        if ($quickAccessEnabled) {
            $activeRoles = User::query()
                ->where('active', true)
                ->whereIn('role', array_keys(Access::ROLES))
                ->get(['role', 'email'])
                ->filter(fn (User $user) => mb_strtolower($user->email) === $user->role.'@paperbag.test')
                ->pluck('role')
                ->unique()
                ->all();

            $quickRoles = collect(Access::ROLES)->only($activeRoles)->all();
        }

        return view('auth.login', [
            'quickAccessEnabled' => $quickAccessEnabled && ! empty($quickRoles),
            'quickRoles' => $quickRoles,
        ]);
    }

    public function login(Request $request)
    {
        $data = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
        $key = 'login:'.mb_strtolower($data['email']).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => 'Terlalu banyak percobaan. Coba lagi dalam satu menit.']);
        }
        if (! Auth::attempt([...$data, 'active' => true], $request->boolean('remember'))) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['email' => 'Email atau kata sandi tidak sesuai.']);
        }
        RateLimiter::clear($key);
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
