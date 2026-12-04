<?php

namespace Tests\Feature;

use App\Models\LocationHistoryPoint;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminUserSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $name, string $phone, bool $enabled = false, int $minDistance = 10): User
    {
        $user = User::create([
            'unique_code' => Str::upper(Str::random(12)),
            'name' => $name,
            'phone' => $phone,
            'password' => Hash::make('secret123'),
            'phone_verified_at' => now(),
        ]);
        $user->forceFill([
            'location_history_enabled' => $enabled,
            'location_history_enabled_use_default' => false,
            'location_history_min_distance' => $minDistance,
            'location_history_min_distance_use_default' => false,
        ])->save();

        return $user;
    }

    private function asAdmin()
    {
        return $this->withSession(['admin_authenticated' => true]);
    }

    private function point(User $user, float $lat, float $lng, string $at): void
    {
        LocationHistoryPoint::create([
            'user_id' => $user->id,
            'lat' => $lat,
            'lng' => $lng,
            'recorded_at' => Carbon::parse($at),
        ]);
    }

    public function test_admin_user_page_shows_settings_and_draws_the_selected_day_route(): void
    {
        $user = $this->user('کاربر تاریخچه', '09120000001', true, 25);
        $this->point($user, 35.70, 51.40, '2026-12-03 09:00:00');
        $this->point($user, 35.72, 51.42, '2026-12-03 12:00:00');
        $this->point($user, 35.80, 51.50, '2026-12-04 10:00:00');

        $this->asAdmin()
            ->get('/admin-trsguiv/users/' . $user->id . '?date=2026-12-03')
            ->assertOk()
            ->assertSee('کاربر تاریخچه')
            ->assertSee('تنظیمات کاربر')
            ->assertSee('حداقل فاصله ذخیره موقعیت (متر)')
            ->assertSee('مسیر تاریخ 2026-12-03')
            ->assertSee('2026-12-04')
            ->assertSee('id="history-map"', false)
            ->assertSee('35.7');
    }

    public function test_admin_can_update_a_users_settings(): void
    {
        $user = $this->user('نام قدیمی', '09120000001', false, 10);

        $this->asAdmin()
            ->put('/admin-trsguiv/users/' . $user->id, [
                'name' => 'نام جدید',
                'location_history_enabled_use_default' => '0',
                'location_history_enabled' => '0',
                'location_history_min_distance_use_default' => '0',
                'location_history_min_distance' => '45',
            ])
            ->assertRedirect('/admin-trsguiv/users/' . $user->id)
            ->assertSessionHas('status');

        $user->refresh();
        $this->assertSame('نام جدید', $user->name);
        $this->assertFalse($user->location_history_enabled);
        $this->assertSame(45, $user->location_history_min_distance);
    }

    public function test_admin_can_change_settings_for_all_users_together(): void
    {
        $first = $this->user('کاربر یک', '09120000001', false, 10);
        $second = $this->user('کاربر دو', '09120000002', true, 20);

        $this->asAdmin()
            ->put('/admin-trsguiv/users/settings', [
                'location_history_mode' => 'enable',
                'location_history_min_distance_mode' => 'value',
                'location_history_min_distance' => '50',
            ])
            ->assertRedirect('/admin-trsguiv/users/settings')
            ->assertSessionHas('status');

        foreach ([$first, $second] as $user) {
            $user->refresh();
            $this->assertTrue($user->location_history_enabled);
            $this->assertSame(50, $user->location_history_min_distance);
        }
    }

    public function test_bulk_settings_can_leave_distance_unchanged(): void
    {
        $first = $this->user('کاربر یک', '09120000001', false, 10);
        $second = $this->user('کاربر دو', '09120000002', true, 20);

        $this->asAdmin()
            ->put('/admin-trsguiv/users/settings', [
                'location_history_mode' => 'keep',
                'location_history_min_distance_mode' => 'keep',
                'location_history_min_distance' => '',
            ])
            ->assertRedirect('/admin-trsguiv/users/settings');

        $this->assertFalse($first->fresh()->location_history_enabled);
        $this->assertSame(10, $first->fresh()->location_history_min_distance);
        $this->assertTrue($second->fresh()->location_history_enabled);
        $this->assertSame(20, $second->fresh()->location_history_min_distance);
    }

    public function test_user_settings_page_renders_user_counts(): void
    {
        $this->user('کاربر یک', '09120000001', false, 10);
        $this->user('کاربر دو', '09120000002', true, 20);

        $this->asAdmin()
            ->get('/admin-trsguiv/users/settings')
            ->assertOk()
            ->assertSee('تنظیمات همه کاربران')
            ->assertSee('تعداد کاربران: 2')
            ->assertSee('فعال در ذخیره موقعیت: 1');
    }
}
