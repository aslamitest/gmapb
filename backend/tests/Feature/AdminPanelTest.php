<?php

namespace Tests\Feature;

use App\Support\AdminAuth;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_wrong_password_is_rejected(): void
    {
        $this->from('/admin-trsguiv/login')
            ->post('/admin-trsguiv/login', ['password' => 'nope'])
            ->assertRedirect('/admin-trsguiv/login')
            ->assertSessionHasErrors('password');

        $this->assertFalse((bool) session('admin_authenticated'));
    }
}
