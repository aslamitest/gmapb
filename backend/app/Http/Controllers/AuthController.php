<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Cookie;
use App\Http\Middleware\RestoreMemberSession;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function showLogin(Request $request)
    {
        return view('auth.login', [
            'phone' => $request->session()->get('auth_phone', ''),
        ]);
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'phone' => 'required|string|max:32',
            'password' => 'required|string',
        ]);

        $phone = $this->normalizePhone($data['phone']);
        $user = User::where('phone', $phone)->first();

        if (!$user || !$user->password || !Hash::check($data['password'], $user->password)) {
            return back()->withErrors(['phone' => 'شماره تلفن یا رمز عبور نادرست است.'])->withInput();
        }

        Auth::login($user, true);
        $request->session()->regenerate();

        return $this->relativeRedirect(route('map.page', [], false));
    }

    public function showRegister()
    {
        return view('auth.register');
    }

    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'phone' => 'required|string|max:32',
            'password' => 'required|string|min:6|confirmed',
        ]);

        $phone = $this->normalizePhone($data['phone']);
        $smsCode = (string) random_int(100000, 999999);

        $user = User::where('phone', $phone)->first();
        if ($user && $user->phone_verified_at) {
            return back()->withErrors(['phone' => 'این شماره قبلاً ثبت شده است.'])->withInput();
        }

        if (!$user) {
            $user = new User();
            $user->unique_code = Str::upper(Str::random(12));
        }

        $user->name = trim($data['name']);
        $user->phone = $phone;
        $user->password = Hash::make($data['password']);
        $user->sms_code = $smsCode;
        $user->sms_code_expires_at = now()->addMinutes(10);
        $user->save();

        return $this->relativeRedirect(route('register.verify.form', [], false))
            ->with('auth_phone', $phone)
            ->with('sms_code_preview', $smsCode)
            ->with('status', 'کد تایید ارسال شد.');
    }

    public function showVerify(Request $request)
    {
        $phone = $request->session()->get('auth_phone');
        if (!$phone) {
            return $this->relativeRedirect(route('register.form', [], false));
        }

        return view('auth.verify', [
            'phone' => $phone,
            'smsCodePreview' => $request->session()->get('sms_code_preview'),
        ]);
    }

    public function verify(Request $request)
    {
        $data = $request->validate([
            'phone' => 'required|string|max:32',
            'sms_code' => 'required|string|max:10',
        ]);

        $phone = $this->normalizePhone($data['phone']);
        $user = User::where('phone', $phone)->first();
        if (!$user || !$user->sms_code || !hash_equals($user->sms_code, trim($data['sms_code']))) {
            return back()->withErrors(['sms_code' => 'کد تایید نادرست است.'])
                ->with('auth_phone', $phone)
                ->with('sms_code_preview', $user ? $user->sms_code : null)
                ->withInput();
        }

        if ($user->sms_code_expires_at && $user->sms_code_expires_at->isPast()) {
            return back()->withErrors(['sms_code' => 'کد تایید منقضی شده است.'])
                ->with('auth_phone', $phone)
                ->withInput();
        }

        $user->forceFill([
            'sms_code' => null,
            'sms_code_expires_at' => null,
            'phone_verified_at' => now(),
        ])->save();

        return $this->relativeRedirect(route('login.form', [], false))
            ->with('auth_phone', $phone)
            ->with('status', 'ثبت نام انجام شد. وارد شوید.');
    }

    public function logout(Request $request)
    {
        $member = \App\Models\GroupMember::find($request->session()->get('member_id'));
        if ($member) {
            $member->forceFill(['last_seen_at' => null])->save();
        }

        Auth::logout();
        $request->session()->forget(['member_id', 'group_id', 'member_token']);
        Cookie::queue(Cookie::forget(RestoreMemberSession::COOKIE));
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $this->relativeRedirect(route('home', [], false));
    }

    private function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone);
        if (str_starts_with($digits, '98')) $digits = '0' . substr($digits, 2);
        if (str_starts_with($digits, '9') && strlen($digits) === 10) $digits = '0' . $digits;
        return $digits ?: trim($phone);
    }
}
