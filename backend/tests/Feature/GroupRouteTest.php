<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\GroupMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GroupRouteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake([
            '*/route/v1/*' => Http::response([
                'code' => 'Ok',
                'routes' => [[
                    'distance' => 9884.9,
                    'duration' => 958.6,
                    'geometry' => [
                        'type' => 'LineString',
                        'coordinates' => [[51.41016, 35.69998], [51.42, 35.71], [51.44996, 35.74986]],
                    ],
                ]],
            ]),
        ]);
    }

    private function group(): Group
    {
        $owner = User::create(['unique_code' => uniqid('owner'), 'name' => 'مالک']);

        return Group::create(['name' => 'asd', 'code' => '1234', 'owner_user_id' => $owner->id]);
    }

    private function member(Group $group, string $name = 'سارا'): GroupMember
    {
        return GroupMember::create([
            'group_id' => $group->id,
            'user_id' => $group->owner_user_id,
            'name' => $name,
            'token' => 'token-' . $name,
            'color' => '#7a1f8c',
            'last_seen_at' => now(),
        ]);
    }

    private function as(GroupMember $member)
    {
        return $this->withSession([
            'member_id' => $member->id,
            'group_id' => $member->group_id,
            'member_token' => $member->token,
        ]);
    }

    private function twoPoints(): array
    {
        return [
            ['lat' => 35.70, 'lng' => 51.41],
            ['lat' => 35.72, 'lng' => 51.43],
        ];
    }

    public function test_sync_reports_no_route_before_one_is_set()
    {
        $group = $this->group();
        $member = $this->member($group);

        $this->as($member)->postJson(route('group.sync', $group, false), ['lat' => 35.7, 'lng' => 51.41])
            ->assertStatus(200)
            ->assertJson(['route' => null]);
    }

    public function test_setting_a_route_makes_it_visible_in_sync()
    {
        $group = $this->group();
        $member = $this->member($group);

        $this->as($member)->postJson(route('group.route.store', $group, false), ['points' => $this->twoPoints()])
            ->assertStatus(200)
            ->assertJson(['ok' => true])
            ->assertJsonPath('distance', 9884.9)
            ->assertJsonStructure(['rev']);

        $group->refresh();
        $this->assertNotNull($group->route_rev);
        $this->assertSame('سارا', $group->route_set_name);
        $this->assertCount(3, $group->route_geom, 'هندسه باید به عرض/طول برگردانده شده باشد');

        $this->as($member)->postJson(route('group.sync', $group, false), ['lat' => 35.7, 'lng' => 51.41])
            ->assertStatus(200)
            ->assertJsonPath('route.by', 'سارا')
            ->assertJsonPath('route.direct', false);
    }

    public function test_reposting_the_same_points_does_not_change_the_revision_or_hit_the_router()
    {
        $group = $this->group();
        $member = $this->member($group);

        $first = $this->as($member)->postJson(route('group.route.store', $group, false), ['points' => $this->twoPoints()])
            ->assertStatus(200)->json('rev');

        $before = Http::recorded()->count();

        $second = $this->as($member)->postJson(route('group.route.store', $group, false), ['points' => $this->twoPoints()])
            ->assertStatus(200)
            ->assertJson(['unchanged' => true]);

        $this->assertSame($first, $second->json('rev'));
        $this->assertSame($before, Http::recorded()->count(), ' نقاط یکسان نباید درخواست تازه‌ای به سرویس مسیریابی بفرستد');
    }

    public function test_a_member_of_another_group_cannot_change_the_route()
    {
        $group = $this->group();
        $outsider = $this->member($this->group(), 'بیرون');

        $this->as($outsider)->postJson(route('group.route.store', $group, false), ['points' => $this->twoPoints()])
            ->assertStatus(401);
    }

    public function test_a_visitor_without_a_member_session_cannot_use_route_endpoints()
    {
        $group = $this->group();

        $this->postJson(route('group.route.store', $group, false), ['points' => $this->twoPoints()])->assertStatus(401);
        $this->getJson(route('group.route.geometry', $group, false))->assertStatus(401);
        $this->deleteJson(route('group.route.clear', $group, false))->assertStatus(401);
    }

    public function test_at_least_two_points_are_required()
    {
        $group = $this->group();
        $member = $this->member($group);

        $this->as($member)->postJson(route('group.route.store', $group, false), [
            'points' => [['lat' => 35.7, 'lng' => 51.41]],
        ])->assertStatus(422);
    }

    public function test_waypoint_count_is_capped()
    {
        $group = $this->group();
        $member = $this->member($group);

        $points = [];
        for ($i = 0; $i < 10; $i++) {
            $points[] = ['lat' => 35.7 + $i / 100, 'lng' => 51.41 + $i / 100];
        }

        $this->as($member)->postJson(route('group.route.store', $group, false), ['points' => $points])
            ->assertStatus(422);
    }

    public function test_out_of_range_coordinates_are_rejected()
    {
        $group = $this->group();
        $member = $this->member($group);

        $this->as($member)->postJson(route('group.route.store', $group, false), [
            'points' => [
                ['lat' => 120, 'lng' => 51.41],
                ['lat' => 35.72, 'lng' => 51.43],
            ],
        ])->assertStatus(422);
    }

    public function test_origin_and_destination_cannot_be_the_same_point()
    {
        $group = $this->group();
        $member = $this->member($group);

        $this->as($member)->postJson(route('group.route.store', $group, false), [
            'points' => [
                ['lat' => 35.7, 'lng' => 51.41],
                ['lat' => 35.7, 'lng' => 51.41],
            ],
        ])->assertStatus(422);
    }

    public function test_clearing_a_route_removes_it_from_sync()
    {
        $group = $this->group();
        $member = $this->member($group);

        $this->as($member)->postJson(route('group.route.store', $group, false), ['points' => $this->twoPoints()]);

        $this->as($member)->deleteJson(route('group.route.clear', $group, false))
            ->assertStatus(200)
            ->assertJson(['ok' => true, 'rev' => null]);

        $group->refresh();
        $this->assertNull($group->route_rev);
        $this->assertNull($group->route_points);
        $this->assertNull($group->route_geom);

        $this->as($member)->postJson(route('group.sync', $group, false), ['lat' => 35.7, 'lng' => 51.41])
            ->assertJson(['route' => null]);
    }
}
