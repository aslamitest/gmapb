<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\AdminAuth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('admin.login');
    }

    public function login(Request $request)
    {
        $key = 'admin-login:' . $request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'password' => 'چند بار پشت سر هم اشتباه وارد کردید؛ ' .
                    RateLimiter::availableIn($key) . ' ثانیه بعد دوباره امتحان کنید.',
            ]);
        }

        $request->validate(['password' => 'required|string']);

        if (!AdminAuth::verify($request->input('password'))) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages(['password' => 'رمز عبور نادرست است.']);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();
        $request->session()->put('admin_authenticated', true);

        return $this->relativeRedirect('/admin-trsguiv');
    }

    public function logout(Request $request)
    {
        $request->session()->forget('admin_authenticated');

        return $this->relativeRedirect('/admin-trsguiv/login');
    }
}
