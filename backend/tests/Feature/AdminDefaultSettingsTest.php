<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Group;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminDefaultSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function admin()
    {
        return $this->withSession(['admin_authenticated' => true]);
    }

    private function user(string $name = 'کاربر'): User
    {
        $user = User::create([
            'unique_code' => Str::upper(Str::random(12)),
            'name' => $name,
            'phone' => '09' . random_int(100000000, 999999999),
            'password' => Hash::make('secret123'),
            'phone_verified_at' => now(),
        ]);
        return $user;
    }

    private function group(string $name = 'گروه'): Group
    {
        return Group::create(['name' => $name, 'code' => 'CODE' . Str::random(4)]);
    }

    public function test_admin_can_update_default_settings(): void
    {
        $this->admin()->put('/admin-trsguiv/settings', [
            'default_location_history_enabled' => '1',
            'default_location_history_min_distance' => '25',
            'location_sync_interval' => '12',
            'default_audio_limit' => '30',
            'default_audio_retention_days' => '7',
        ])->assertRedirect('/admin-trsguiv/settings');

        $settings = AppSetting::current();
        $this->assertTrue($settings->default_location_history_enabled);
        $this->assertSame(25, $settings->default_location_history_min_distance);
        $this->assertSame(12, $settings->location_sync_interval);
        $this->assertSame(30, $settings->default_audio_limit);
        $this->assertSame(7, $settings->default_audio_retention_days);
    }

    public function test_user_with_default_mode_follows_default_location_history_settings(): void
    {
        $settings = AppSetting::current();
        $settings->update([
            'default_location_history_enabled' => true,
            'default_location_history_min_distance' => 35,
        ]);

        $user = $this->user();
        $user->forceFill([
            'location_history_enabled_use_default' => true,
            'location_history_min_distance_use_default' => true,
            'location_history_enabled' => false,
            'location_history_min_distance' => 10,
        ])->save();

        $this->assertTrue($user->effectiveLocationHistoryEnabled());
        $this->assertSame(35, $user->effectiveLocationHistoryMinDistance());
    }

    public function test_group_with_default_mode_follows_default_audio_settings(): void
    {
        AppSetting::current()->update([
            'default_audio_limit' => 12,
            'default_audio_retention_days' => 3,
        ]);

        $group = $this->group();
        $group->forceFill([
            'audio_limit_use_default' => true,
            'audio_retention_days_use_default' => true,
            'audio_limit' => 99,
            'audio_retention_days' => 99,
        ])->save();

        $this->assertSame(12, $group->effectiveAudioLimit());
        $this->assertSame(3, $group->effectiveAudioRetentionDays());
    }

    public function test_bulk_user_settings_can_set_default_mode(): void
    {
        $u1 = $this->user('یک');
        $u2 = $this->user('دو');
        $u1->forceFill(['location_history_enabled_use_default' => false, 'location_history_enabled' => true, 'location_history_min_distance_use_default' => false, 'location_history_min_distance' => 50])->save();
        $u2->forceFill(['location_history_enabled_use_default' => false, 'location_history_enabled' => false, 'location_history_min_distance_use_default' => false, 'location_history_min_distance' => 70])->save();

        $this->admin()->put('/admin-trsguiv/users/settings', [
            'location_history_mode' => 'default',
            'location_history_min_distance_mode' => 'default',
        ])->assertRedirect('/admin-trsguiv/users/settings');

        $this->assertTrue($u1->fresh()->location_history_enabled_use_default);
        $this->assertTrue($u1->fresh()->location_history_min_distance_use_default);
        $this->assertTrue($u2->fresh()->location_history_enabled_use_default);
        $this->assertTrue($u2->fresh()->location_history_min_distance_use_default);
    }

    public function test_bulk_group_settings_can_set_default_mode(): void
    {
        $g1 = $this->group('گ۱');
        $g2 = $this->group('گ۲');
        $g1->forceFill(['audio_limit_use_default' => false, 'audio_limit' => 5, 'audio_retention_days_use_default' => false, 'audio_retention_days' => 9])->save();
        $g2->forceFill(['audio_limit_use_default' => false, 'audio_limit' => 7, 'audio_retention_days_use_default' => false, 'audio_retention_days' => 11])->save();

        $this->admin()->put('/admin-trsguiv/groups/settings', [
            'audio_limit_mode' => 'default',
            'audio_limit' => null,
            'audio_retention_days_mode' => 'default',
            'audio_retention_days' => null,
        ])->assertRedirect('/admin-trsguiv/groups/settings');

        $this->assertTrue($g1->fresh()->audio_limit_use_default);
        $this->assertTrue($g1->fresh()->audio_retention_days_use_default);
        $this->assertTrue($g2->fresh()->audio_limit_use_default);
        $this->assertTrue($g2->fresh()->audio_retention_days_use_default);
    }
}
