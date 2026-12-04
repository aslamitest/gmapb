<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\AdminAuth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_panel_lives_on_secret_path_only(): void
    {
        $this->get('/admin/login')->assertNotFound();
        $this->get('/admin-trsguiv/login')->assertOk();
    }

    public function test_default_password_logs_into_secret_panel(): void
    {
        $this->post('/admin-trsguiv/login', ['password' => '123456'])
            ->assertRedirect('/admin-trsguiv');

        $this->assertTrue(session('admin_authenticated'));
    }

    public function test_recovery_text_file_password_is_accepted(): void
    {
        $path = AdminAuth::recoveryPath();
        @mkdir(dirname($path), 0775, true);
        file_put_contents($path, "recover-me\n");

        try {
            $this->post('/admin-trsguiv/login', ['password' => 'recover-me'])
                ->assertRedirect('/admin-trsguiv');

            $this->assertTrue(session('admin_authenticated'));
        } finally {
            @unlink($path);
        }
    }

    public function test_admin_can_see_all_registered_users(): void
    {
        $first = $this->user('09120000001', 'کاربر اول');
        $second = $this->user('09120000002', 'کاربر دوم');

        $this->withSession(['admin_authenticated' => true])
            ->get('/admin-trsguiv/users')
            ->assertOk()
            ->assertSee('کاربران ثبت‌نام‌شده')
            ->assertSee($first->name)
            ->assertSee($first->phone)
            ->assertSee($second->name)
            ->assertSee($second->phone);
    }

    public function test_admin_can_search_registered_users_by_name_or_phone(): void
    {
        $first = $this->user('09120000001', 'کاربر اول');
        $second = $this->user('09120000002', 'کاربر دوم');

        $this->withSession(['admin_authenticated' => true])
            ->get('/admin-trsguiv/users?q=09120000002')
            ->assertOk()
            ->assertSee($second->name)
            ->assertDontSee($first->phone);
    }

    public function test_wrong_password_is_rejected(): void
    {
        $this->from('/admin-trsguiv/login')
            ->post('/admin-trsguiv/login', ['password' => 'nope'])
            ->assertRedirect('/admin-trsguiv/login')
            ->assertSessionHasErrors('password');

        $this->assertFalse((bool) session('admin_authenticated'));
    }

    private function user(string $phone, string $name): User
    {
        return User::create([
            'unique_code' => Str::upper(Str::random(12)),
            'name' => $name,
            'phone' => $phone,
            'password' => Hash::make('secret123'),
            'phone_verified_at' => now(),
        ]);
    }
}
