<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\GroupMember;
use App\Models\LocationHistoryPoint;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class LocationHistoryTest extends TestCase
{
    use RefreshDatabase;

    private function user(bool $enabled = false): User
    {
        $user = User::create([
            'unique_code' => uniqid('history-'),
            'name' => 'کاربر تاریخچه',
        ]);
        $user->forceFill([
            'location_history_enabled' => $enabled,
            'location_history_enabled_use_default' => false,
            'location_history_min_distance' => 10,
            'location_history_min_distance_use_default' => false,
        ])->save();

        return $user;
    }

    private function point(User $user, float $lat, float $lng, string $at)
    {
        return LocationHistoryPoint::create([
            'user_id' => $user->id,
            'lat' => $lat,
            'lng' => $lng,
            'recorded_at' => Carbon::parse($at),
        ]);
    }

    public function test_toggle_enables_and_disables_history(): void
    {
        $user = $this->user(false);

        $this->actingAs($user)->post(route('location-history.toggle', [], false))
            ->assertRedirect('/map');
        $fresh = $user->fresh();
        $this->assertFalse($fresh->location_history_enabled_use_default);
        $this->assertTrue($fresh->location_history_enabled);

        $this->actingAs($user)->post(route('location-history.toggle', [], false))
            ->assertRedirect('/map');
        $fresh = $user->fresh();
        $this->assertFalse($fresh->location_history_enabled_use_default);
        $this->assertFalse($fresh->location_history_enabled);
    }

    public function test_store_point_is_ignored_when_history_is_disabled(): void
    {
        $user = $this->user(false);

        $this->actingAs($user)->postJson(route('location-history.points', [], false), [
            'lat' => 35.7,
            'lng' => 51.4,
        ])->assertOk()->assertJson(['stored' => false, 'enabled' => false]);

        $this->assertSame(0, LocationHistoryPoint::count());
    }

    public function test_store_point_requires_more_than_ten_meters_from_the_last_point(): void
    {
        $user = $this->user(true);

        $this->actingAs($user)->postJson(route('location-history.points', [], false), [
            'lat' => 35.7000000,
            'lng' => 51.4000000,
        ])->assertOk()->assertJson(['stored' => true]);

        $this->actingAs($user)->postJson(route('location-history.points', [], false), [
            'lat' => 35.7000500,
            'lng' => 51.4000000,
        ])->assertOk()->assertJson(['stored' => false]);

        $this->actingAs($user)->postJson(route('location-history.points', [], false), [
            'lat' => 35.7002000,
            'lng' => 51.4000000,
        ])->assertOk()->assertJson(['stored' => true]);

        $this->assertSame(2, LocationHistoryPoint::where('user_id', $user->id)->count());
    }

    public function test_store_point_uses_the_users_configured_minimum_distance(): void
    {
        $user = $this->user(true);
        $user->forceFill(['location_history_min_distance' => 30, 'location_history_min_distance_use_default' => false])->save();

        $this->actingAs($user)->postJson(route('location-history.points', [], false), [
            'lat' => 35.7000000,
            'lng' => 51.4000000,
        ])->assertOk()->assertJson(['stored' => true]);

        $this->actingAs($user)->postJson(route('location-history.points', [], false), [
            'lat' => 35.7001000,
            'lng' => 51.4000000,
        ])->assertOk()->assertJson(['stored' => false]);

        $this->actingAs($user)->postJson(route('location-history.points', [], false), [
            'lat' => 35.7003000,
            'lng' => 51.4000000,
        ])->assertOk()->assertJson(['stored' => true]);

        $this->assertSame(2, LocationHistoryPoint::where('user_id', $user->id)->count());
    }

    public function test_dates_endpoint_lists_only_the_current_users_days(): void
    {
        $user = $this->user(true);
        $other = $this->user(true);
        $this->point($user, 35.7, 51.4, '2026-12-01 10:00:00');
        $this->point($user, 35.8, 51.5, '2026-12-01 11:00:00');
        $this->point($user, 35.9, 51.6, '2026-12-03 09:00:00');
        $this->point($other, 36.0, 52.0, '2026-12-02 09:00:00');

        $response = $this->actingAs($user)->getJson(route('location-history.dates', [], false));

        $response->assertOk()->assertJsonCount(2, 'dates');
        $response->assertJsonPath('dates.0.date', '2026-12-03');
        $response->assertJsonPath('dates.0.points', 1);
        $response->assertJsonPath('dates.1.date', '2026-12-01');
        $response->assertJsonPath('dates.1.points', 2);
    }

    public function test_route_endpoint_returns_ordered_points_for_the_requested_day(): void
    {
        $user = $this->user(true);
        $this->point($user, 35.80, 51.50, '2026-12-03 11:00:00');
        $this->point($user, 35.70, 51.40, '2026-12-03 09:00:00');
        $this->point($user, 35.90, 51.60, '2026-12-04 09:00:00');

        $response = $this->actingAs($user)->getJson(route('location-history.route', [], false) . '?date=2026-12-03');

        $response->assertOk()->assertJsonCount(2, 'points');
        $response->assertJsonPath('points.0.lat', 35.7);
        $response->assertJsonPath('points.1.lat', 35.8);
        $response->assertJsonPath('date', '2026-12-03');
    }

    public function test_service_worker_does_not_cache_history_endpoints(): void
    {
        $sw = file_get_contents(public_path('sw.js'));

        $this->assertStringContainsString("url.pathname.startsWith('/location-history/')", $sw);
    }

    public function test_group_location_sync_records_history_for_the_member_user(): void
    {
        $owner = $this->user(false);
        $group = Group::create(['name' => 'گروه', 'code' => 'hist-1', 'owner_user_id' => $owner->id]);
        $user = $this->user(true);
        $member = GroupMember::create([
            'group_id' => $group->id,
            'user_id' => $user->id,
            'name' => 'عضو',
            'token' => 'history-token',
            'color' => '#3388ff',
        ]);

        $this->postJson('/api/groups/' . $group->id . '/location', [
            'lat' => 35.7,
            'lng' => 51.4,
        ], ['X-Member-Token' => 'history-token'])->assertOk();

        $this->assertDatabaseHas('location_history_points', [
            'user_id' => $user->id,
            'lat' => 35.7,
            'lng' => 51.4,
        ]);

        $this->postJson('/api/groups/' . $group->id . '/location', [
            'lat' => 35.70001,
            'lng' => 51.4,
        ], ['X-Member-Token' => 'history-token'])->assertOk();

        $this->assertSame(1, LocationHistoryPoint::where('user_id', $user->id)->count());
        $this->assertSame($group->id, $member->fresh()->group_id);
    }

    public function test_group_location_sync_does_not_record_when_history_is_disabled(): void
    {
        $owner = $this->user(false);
        $group = Group::create(['name' => 'گروه', 'code' => 'hist-2', 'owner_user_id' => $owner->id]);
        $user = $this->user(false);
        GroupMember::create([
            'group_id' => $group->id,
            'user_id' => $user->id,
            'name' => 'عضو',
            'token' => 'history-token-2',
            'color' => '#3388ff',
        ]);

        $this->postJson('/api/groups/' . $group->id . '/location', [
            'lat' => 35.7,
            'lng' => 51.4,
        ], ['X-Member-Token' => 'history-token-2'])->assertOk();

        $this->assertSame(0, LocationHistoryPoint::where('user_id', $user->id)->count());
    }
}
