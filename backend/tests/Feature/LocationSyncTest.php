<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\GroupMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LocationSyncTest extends TestCase
{
    use RefreshDatabase;

    private function group(string $code = 'location-code'): Group
    {
        return Group::create(['name' => 'گروه تست موقعیت', 'code' => $code]);
    }

    private function member(Group $group, string $token, ?string $lastSeenAt = null): GroupMember
    {
        return GroupMember::create([
            'group_id' => $group->id,
            'name' => 'عضو تست',
            'token' => $token,
            'color' => '#3388ff',
            'last_seen_at' => $lastSeenAt,
        ]);
    }

    private function url(Group $group): string
    {
        return '/api/groups/' . $group->id . '/location';
    }

    public function test_token_updates_location_without_web_session(): void
    {
        $group = $this->group();
        $member = $this->member($group, 'member-secret-token');

        $response = $this->postJson($this->url($group), [
            'lat' => 35.6892,
            'lng' => 51.389,
        ], ['X-Member-Token' => 'member-secret-token']);

        $response->assertOk();
        $response->assertJsonPath('self.id', $member->id);
        $this->assertDatabaseHas('group_members', [
            'id' => $member->id,
            'lat' => 35.6892,
            'lng' => 51.389,
        ]);
        $this->assertNotNull($member->fresh()->last_seen_at);
    }

    public function test_token_can_be_sent_in_request_body(): void
    {
        $group = $this->group();
        $member = $this->member($group, 'body-token');

        $this->postJson($this->url($group), [
            'token' => 'body-token',
            'lat' => 32.0,
            'lng' => 53.0,
        ])->assertOk();

        $this->assertDatabaseHas('group_members', ['id' => $member->id, 'lat' => 32.0]);
    }

    public function test_missing_or_wrong_token_is_rejected(): void
    {
        $group = $this->group();
        $this->member($group, 'correct-token');

        $this->postJson($this->url($group), ['lat' => 35, 'lng' => 51])->assertUnauthorized();
        $this->postJson($this->url($group), ['lat' => 35, 'lng' => 51], [
            'X-Member-Token' => 'wrong-token',
        ])->assertUnauthorized();
    }

    public function test_token_of_another_group_is_rejected(): void
    {
        $group = $this->group();
        $other = $this->group('other-code');
        $this->member($other, 'other-token');

        $this->postJson($this->url($group), ['lat' => 35, 'lng' => 51], [
            'X-Member-Token' => 'other-token',
        ])->assertUnauthorized();
    }

    public function test_heartbeat_without_coordinates_only_refreshes_last_seen(): void
    {
        $group = $this->group();
        $member = $this->member($group, 'heartbeat-token', now()->subMinute()->toDateTimeString());

        $this->postJson($this->url($group), [], [
            'X-Member-Token' => 'heartbeat-token',
        ])->assertOk();

        $fresh = $member->fresh();
        $this->assertNull($fresh->lat);
        $this->assertNull($fresh->lng);
        $this->assertTrue($fresh->last_seen_at->greaterThan(now()->subSeconds(10)));
    }

    public function test_out_of_range_coordinates_are_rejected(): void
    {
        $group = $this->group();
        $member = $this->member($group, 'bad-coords-token');

        $this->postJson($this->url($group), ['lat' => 100, 'lng' => 51], [
            'X-Member-Token' => 'bad-coords-token',
        ])->assertStatus(422);

        $this->assertDatabaseHas('group_members', ['id' => $member->id, 'lat' => null]);
    }
}
