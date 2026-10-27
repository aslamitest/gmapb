<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\AdminAuth;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PasswordController extends Controller
{
    public function show()
    {
        return view('admin.password', ['usingDefault' => AdminAuth::usingDefaultPassword()]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'current_password' => 'required|string',
            'password' => 'required|string|min:6|confirmed',
        ], [], [
            'current_password' => 'رمز فعلی',
            'password' => 'رمز جدید',
            'password.confirmation' => 'تکرار رمز جدید',
        ]);

        if (!AdminAuth::verify($data['current_password'])) {
            throw ValidationException::withMessages(['current_password' => 'رمز فعلی درست نیست.']);
        }

        AdminAuth::storePassword($data['password']);

        return view('admin.password', [
            'usingDefault' => false,
            'saved' => 'رمز جدید ذخیره شد.',
        ]);
    }
}
