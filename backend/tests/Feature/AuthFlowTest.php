<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_creates_unverified_user_and_shows_sms_code(): void
    {
        $response = $this->post('/register', [
            'name' => 'علی',
            'phone' => '09121234567',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ]);

        $response->assertRedirect('/register/verify');
        $response->assertSessionHas('auth_phone', '09121234567');
        $response->assertSessionHas('sms_code_preview');

        $user = User::where('phone', '09121234567')->first();
        $this->assertNotNull($user);
        $this->assertSame('علی', $user->name);
        $this->assertNull($user->phone_verified_at);
        $this->assertMatchesRegularExpression('/^\d{6}$/', (string) $user->sms_code);
    }

    public function test_verify_marks_phone_verified_and_redirects_to_login(): void
    {
        $this->post('/register', [
            'name' => 'علی',
            'phone' => '09121234567',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ]);

        $user = User::where('phone', '09121234567')->first();

        $this->post('/register/verify', [
            'phone' => '09121234567',
            'sms_code' => $user->sms_code,
        ])->assertRedirect('/login');

        $this->assertNotNull($user->fresh()->phone_verified_at);
        $this->assertNull($user->fresh()->sms_code);
    }

    public function test_wrong_sms_code_is_rejected(): void
    {
        $this->post('/register', [
            'name' => 'علی',
            'phone' => '09121234567',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ]);

        $this->post('/register/verify', [
            'phone' => '09121234567',
            'sms_code' => '000000',
        ])->assertSessionHasErrors('sms_code');

        $this->assertNull(User::where('phone', '09121234567')->first()->phone_verified_at);
    }

    public function test_verified_phone_cannot_register_again(): void
    {
        User::create([
            'unique_code' => 'existing-code',
            'name' => 'علی',
            'phone' => '09121234567',
            'password' => Hash::make('secret123'),
            'phone_verified_at' => now(),
        ]);

        $this->post('/register', [
            'name' => 'علی',
            'phone' => '09121234567',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertSessionHasErrors('phone');
    }

    public function test_login_with_correct_credentials_redirects_to_map(): void
    {
        $user = User::create([
            'unique_code' => 'login-code',
            'name' => 'علی',
            'phone' => '09121234567',
            'password' => Hash::make('secret123'),
            'phone_verified_at' => now(),
        ]);

        $this->post('/login', [
            'phone' => '09121234567',
            'password' => 'secret123',
        ])->assertRedirect('/map');

        $this->assertAuthenticatedAs($user);
    }

    public function test_login_with_wrong_password_is_rejected(): void
    {
        User::create([
            'unique_code' => 'login-code',
            'name' => 'علی',
            'phone' => '09121234567',
            'password' => Hash::make('secret123'),
            'phone_verified_at' => now(),
        ]);

        $this->post('/login', [
            'phone' => '09121234567',
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('phone');

        $this->assertGuest();
    }

    public function test_login_and_register_pages_render(): void
    {
        $this->get('/login')->assertOk()->assertSee('ورود');
        $this->get('/register')->assertOk()->assertSee('ثبت');
    }

    public function test_verify_page_reveals_code_preview(): void
    {
        $this->post('/register', [
            'name' => 'علی',
            'phone' => '09121234567',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ]);

        $code = User::where('phone', '09121234567')->first()->sms_code;

        $this->get('/register/verify')->assertOk()->assertSee($code);
    }

    public function test_map_requires_authentication(): void
    {
        $this->get('/map')->assertRedirect('/login');
    }

    public function test_guest_home_shows_login_entry(): void
    {
        $this->get('/')->assertOk()->assertSee('ورود');
    }
}
