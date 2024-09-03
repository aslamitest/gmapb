<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Support\Str;

class UserController extends Controller
{
    public function index(Request $request)
    {
        // تخصیص کد، نام و شماره گروه تصادفی
        $user = User::create([
            'unique_code' => Str::random(10),
            'name' => 'User_' . Str::random(5),
            'group_number' => rand(1, 100),  // عدد تصادفی برای شماره گروه
        ]);
    
        // ارسال کاربران با کد شناسایی مشترک برای نمایش
        $similarUsers = User::where('unique_code', $user->unique_code)
                            ->where('id', '!=', $user->id)
                            ->get();
    
        return view('user.index', compact('user', 'similarUsers'));
    }

    public function update(Request $request, $id)
    {
        $user = User::findOrFail($id);
        
        $user->update($request->only(['name', 'location', 'group_number', 'unique_code']));
        
        return redirect()->route('user.index');
    }

    public function deleteOldUsers()
    {
        // حذف کاربران بعد از چند دقیقه عدم فعالیت
        User::where('updated_at', '<', now()->subMinutes(30))->delete();
    }

    public function checkUniqueCode(Request $request, $id)
{
    $user = User::findOrFail($id);

    if ($user->unique_code !== $request->input('unique_code')) {
        return back()->withErrors(['unique_code' => 'Unique code is incorrect!']);
    }

    return redirect()->route('user.index');
}

}