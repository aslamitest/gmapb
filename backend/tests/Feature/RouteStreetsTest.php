<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\GroupMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RouteStreetsTest extends TestCase
{
    use RefreshDatabase;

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

    private function stepsResponse(): array
    {
        return [
            'code' => 'Ok',
            'routes' => [[
                'distance' => 2400.0,
                'duration' => 400.0,
                'summary' => 'خیابان مطهری، خیابان ولیعصر',
                // هندسه هم در این پاسخ هست: همان fake برای درخواست geometry (مراحل مسیر) استفاده می‌شود.
                'geometry' => [
                    'type' => 'LineString',
                    'coordinates' => [[51.41, 35.7], [51.42, 35.71], [51.43, 35.72]],
                ],
                'legs' => [[
                    'steps' => [
                        ['name' => 'خیابان مطهری', 'distance' => 300.5],
                        // مرحله‌های پیاپیِ هم‌نام باید به یک خیابان جمع شوند.
                        ['name' => 'خیابان مطهری', 'distance' => 199.5],
                        ['name' => '', 'distance' => 40.0],
                        ['name' => 'خیابان ولیعصر', 'distance' => 1860.0],
                    ],
                ]],
            ]],
        ];
    }

    public function test_consecutive_steps_of_one_street_are_merged_in_order()
    {
        Http::fake(['*' => Http::response($this->stepsResponse())]);

        $group = $this->group();
        $member = $this->member($group);
        $rev = $this->as($member)->postJson(route('group.route.store', $group, false), ['points' => $this->twoPoints()])
            ->json('rev');

        $this->as($member)->getJson(route('group.route.streets', $group, false))
            ->assertStatus(200)
            ->assertJsonPath('rev', $rev)
            ->assertJsonPath('summary', 'خیابان مطهری، خیابان ولیعصر')
            ->assertJsonPath('streets.0.name', 'خیابان مطهری')
            ->assertJsonPath('streets.0.distance', 500)
            ->assertJsonPath('streets.1.name', 'خیابان ولیعصر')
            ->assertJsonPath('streets.1.distance', 1860)
            ->assertJsonCount(2, 'streets');
    }

    public function test_the_streets_are_asked_from_the_router_only_once_per_route()
    {
        Http::fake(['*' => Http::response($this->stepsResponse())]);

        $group = $this->group();
        $member = $this->member($group);
        $this->as($member)->postJson(route('group.route.store', $group, false), ['points' => $this->twoPoints()]);

        $this->as($member)->getJson(route('group.route.streets', $group, false))->assertStatus(200);
        $this->as($member)->getJson(route('group.route.streets', $group, false))->assertStatus(200);

        // یک درخواست برای هندسه‌ی مسیر و یک درخواست برای مراحل آن، نه بیشتر.
        Http::assertSentCount(2);
    }

    public function test_the_streets_are_asked_with_steps_and_without_geometry()
    {
        Http::fake(['*' => Http::response($this->stepsResponse())]);

        $group = $this->group();
        $member = $this->member($group);
        $this->as($member)->postJson(route('group.route.store', $group, false), ['points' => $this->twoPoints()]);

        $this->as($member)->getJson(route('group.route.streets', $group, false))->assertStatus(200);

        Http::assertSent(fn($request) => str_contains($request->url(), 'steps=true')
            && str_contains($request->url(), 'overview=false'));
    }

    public function test_a_member_of_another_group_cannot_read_the_streets()
    {
        $group = $this->group();
        $outsider = $this->member($this->group(), 'بیرون');

        $this->as($outsider)->getJson(route('group.route.streets', $group, false))->assertStatus(401);
    }

    public function test_a_visitor_without_a_member_session_cannot_read_the_streets()
    {
        $this->getJson(route('group.route.streets', $this->group(), false))->assertStatus(401);
    }

    public function test_streets_without_a_route_come_back_empty()
    {
        $group = $this->group();
        $member = $this->member($group);

        $this->as($member)->getJson(route('group.route.streets', $group, false))
            ->assertStatus(200)
            ->assertJson(['rev' => null, 'streets' => []]);
    }

    public function test_streets_are_reported_unavailable_when_the_router_fails()
    {
        Http::fake(['*' => Http::response(null, 500)]);

        $group = $this->group();
        $member = $this->member($group);
        // مسیر از قبل ثبت شده و هندسه‌اش هم هست؛ فقط در لحظه‌ی خواندن، سرویس پایین است.
        $group->forceFill([
            'route_rev' => 'b203f43eec3a',
            'route_points' => [[35.7, 51.41], [35.72, 51.43]],
            'route_geom' => [[35.7, 51.41], [35.72, 51.43]],
        ])->save();

        $this->as($member)->getJson(route('group.route.streets', $group, false))
            ->assertStatus(503)
            ->assertJsonPath('error', 'نام خیابان‌ها الان در دسترس نیست.');
    }

    public function test_a_route_without_geometry_is_not_persisted_when_the_router_fails()
    {
        Http::fake(['*' => Http::response(null, 500)]);

        $group = $this->group();
        $member = $this->member($group);

        $this->as($member)->postJson(route('group.route.store', $group, false), ['points' => $this->twoPoints()])
            ->assertStatus(503);

        $group->refresh();
        $this->assertNull($group->route_points, 'بدون هندسه هیچ مسیری روی گروه نمی‌ماند');
        $this->assertNull($group->route_rev);
    }
}
