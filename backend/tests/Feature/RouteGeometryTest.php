<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\GroupMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RouteGeometryTest extends TestCase
{
    use RefreshDatabase;

    private function okResponse(): array
    {
        return [
            'code' => 'Ok',
            'routes' => [[
                'distance' => 1234.5,
                'duration' => 99.0,
                'geometry' => ['type' => 'LineString', 'coordinates' => [[51.41, 35.7], [51.42, 35.71]]],
            ]],
        ];
    }

    private function join(string $groupName = 'asd'): array
    {
        $owner = User::create(['unique_code' => uniqid('owner'), 'name' => 'مالک']);
        $group = Group::create(['name' => $groupName, 'code' => '1234', 'owner_user_id' => $owner->id]);
        $member = GroupMember::create([
            'group_id' => $group->id,
            'user_id' => $owner->id,
            'name' => 'سارا',
            'token' => 'token-' . $groupName,
            'color' => '#7a1f8c',
            'last_seen_at' => now(),
        ]);

        $session = $this->withSession([
            'member_id' => $member->id,
            'group_id' => $group->id,
            'member_token' => $member->token,
        ]);

        return [$group, $member, $session];
    }

    public function test_coordinates_are_sent_canonical_and_reversed_to_lng_lat()
    {
        Http::fake(['*' => Http::response($this->okResponse())]);

        [$group, , $actor] = $this->join();

        // ۳۵.۷ در ورودی کاربر و ۳۵.۷۰۰۰۰۰ در آدرس سرویس باید یک درخواست باشد.
        $actor->postJson(route('group.route.store', $group, false), [
            'points' => [
                ['lat' => 35.7, 'lng' => 51.4100000],
                ['lat' => 35.71, 'lng' => 51.42],
            ],
        ])->assertStatus(200);

        Http::assertSent(fn($request) => str_contains($request->url(), '/route/v1/driving/51.41000,35.70000;51.42000,35.71000')
            && str_contains($request->url(), 'overview=full')
            && str_contains($request->url(), 'geometries=geojson')
            && str_contains($request->url(), 'alternatives=2'));

        $group->refresh();
        $this->assertSame([[35.7, 51.41], [35.71, 51.42]], $group->route_geom);
    }

    public function test_identical_endpoints_in_two_groups_only_ask_the_router_once()
    {
        Http::fake(['*' => Http::response($this->okResponse())]);

        $points = [
            ['lat' => 35.70, 'lng' => 51.41],
            ['lat' => 35.72, 'lng' => 51.43],
        ];

        foreach ((['asd', 'beta']) as $name) {
            [$group, , $actor] = $this->join($name);
            $actor->postJson(route('group.route.store', $group, false), ['points' => $points])->assertStatus(200);
        }

        Http::assertSentCount(1);
    }

    public function test_geometry_is_not_resent_when_the_client_already_has_the_revision()
    {
        Http::fake(['*' => Http::response($this->okResponse())]);

        [$group, , $actor] = $this->join();
        $rev = $actor->postJson(route('group.route.store', $group, false), [
            'points' => [
                ['lat' => 35.7, 'lng' => 51.41],
                ['lat' => 35.72, 'lng' => 51.43],
            ],
        ])->json('rev');

        $actor->getJson(route('group.route.geometry', $group, false) . '?rev=' . $rev)
            ->assertStatus(304);

        $actor->getJson(route('group.route.geometry', $group, false) . '?rev=deadbeef')
            ->assertStatus(200)
            ->assertJsonPath('rev', $rev)
            ->assertJsonCount(2, 'coords');
    }

    public function test_geometry_without_a_route_reports_no_revision()
    {
        [$group, , $actor] = $this->join();

        $actor->getJson(route('group.route.geometry', $group, false))
            ->assertStatus(200)
            ->assertJson(['rev' => null]);
    }

    public function test_no_route_is_saved_when_the_routing_service_is_down()
    {
        Http::fake(['*' => Http::response(null, 500)]);

        [$group, , $actor] = $this->join();

        $actor->postJson(route('group.route.store', $group, false), [
            'points' => [
                ['lat' => 35.7, 'lng' => 51.41],
                ['lat' => 35.72, 'lng' => 51.43],
            ],
        ])->assertStatus(503)->assertJsonStructure(['error']);

        $group->refresh();
        $this->assertNull($group->route_rev);
        $this->assertNull($group->route_points);

        $actor->postJson(route('group.sync', $group, false), ['lat' => 35.7, 'lng' => 51.41])
            ->assertJsonPath('route', null);
    }

    public function test_a_routing_service_error_answer_is_treated_as_failure()
    {
        Http::fake(['*' => Http::response(['code' => 'NoRoute', 'message' => 'No route found'], 200)]);

        [$group, , $actor] = $this->join();

        $actor->postJson(route('group.route.store', $group, false), [
            'points' => [
                ['lat' => 35.7, 'lng' => 51.41],
                ['lat' => 35.72, 'lng' => 51.43],
            ],
        ])->assertStatus(503);

        // بی‌مسیری خطای قطعی است؛ تلاش دوباره وقت موبایل را می‌گیرد.
        Http::assertSentCount(1);
    }

    public function test_a_transient_router_error_is_retried_in_the_same_request()
    {
        config(['services.osrm.retries' => 3, 'services.osrm.retry_backoff_ms' => 0]);

        $calls = 0;
        Http::fake(function () use (&$calls) {
            $calls++;

            return $calls === 1 ? Http::response(null, 503) : Http::response($this->okResponse());
        });

        [$group, , $actor] = $this->join();

        $actor->postJson(route('group.route.store', $group, false), [
            'points' => [
                ['lat' => 35.7, 'lng' => 51.41],
                ['lat' => 35.72, 'lng' => 51.43],
            ],
        ])->assertStatus(200)->assertJsonPath('distance', 1234.5);

        $group->refresh();
        $this->assertNotNull($group->route_geom, 'خطای گذرا نباید مسیر را بی‌هندسه بگذارد');
    }

    public function test_the_fastest_candidate_route_is_the_one_drawn()
    {
        Http::fake(['*' => Http::response([
            'code' => 'Ok',
            'routes' => [
                ['distance' => 9000.0, 'duration' => 1200.0, 'geometry' => ['type' => 'LineString', 'coordinates' => [[51.41, 35.7], [51.415, 35.705], [51.42, 35.71]]]],
                ['distance' => 11000.0, 'duration' => 700.0, 'geometry' => ['type' => 'LineString', 'coordinates' => [[51.41, 35.7], [51.42, 35.71]]]],
                ['distance' => 8000.0, 'duration' => 1500.0, 'geometry' => ['type' => 'LineString', 'coordinates' => [[51.41, 35.7], [51.4, 35.7], [51.42, 35.71]]]],
            ],
        ])]);

        [$group, , $actor] = $this->join();

        $actor->postJson(route('group.route.store', $group, false), [
            'points' => [
                ['lat' => 35.7, 'lng' => 51.41],
                ['lat' => 35.72, 'lng' => 51.43],
            ],
        ])->assertStatus(200)->assertJsonPath('duration', 700);

        $group->refresh();
        $this->assertSame([[35.7, 51.41], [35.71, 51.42]], $group->route_geom);
    }

    public function test_a_route_row_left_without_geometry_is_repaired_on_read()
    {
        Http::fake(['*' => Http::response($this->okResponse())]);

        [$group, , $actor] = $this->join();

        // همان حالتی که روی موبایل گیر می‌کرد: نقاط ثبت شده، هندسه ندارد.
        $group->forceFill([
            'route_rev' => 'b203f43eec3a',
            'route_points' => [[35.7, 51.41], [35.71, 51.42]],
            'route_geom' => null,
        ])->save();

        // با rev یکسان هم ۳۰۴ نمی‌گیرد، چون هندسه‌ای برای فرستادن نیست.
        $actor->getJson(route('group.route.geometry', $group, false) . '?rev=b203f43eec3a')
            ->assertStatus(200)
            ->assertJsonPath('rev', 'b203f43eec3a')
            ->assertJsonCount(2, 'coords');

        $group->refresh();
        $this->assertNotNull($group->route_geom);
        $this->assertEqualsWithDelta(1234.5, $group->route_distance, 0.001);
        // نسخه عوض نشده: کلاینت‌های دیگر لازم نیست مسیر را تازه بگیرند.
        $this->assertSame('b203f43eec3a', $group->route_rev);

        // حالا که هندسه هست، همان rev واقعاً ۳۰۴ می‌گیرد.
        $actor->getJson(route('group.route.geometry', $group, false) . '?rev=b203f43eec3a')
            ->assertStatus(304);
    }

    public function test_saving_the_same_points_again_retries_while_geometry_is_missing()
    {
        Http::fake(['*' => Http::response($this->okResponse())]);

        [$group, , $actor] = $this->join();

        $group->forceFill([
            'route_rev' => 'b203f43eec3a',
            'route_points' => [[35.7, 51.41], [35.71, 51.42]],
            'route_geom' => null,
        ])->save();

        // قبلاً این حالت unchanged برمی‌گرداند و هرگز هندسه نمی‌گرفت؛ مسیر تا ابد نقطه‌چین می‌ماند.
        $actor->postJson(route('group.route.store', $group, false), [
            'points' => [
                ['lat' => 35.7, 'lng' => 51.41],
                ['lat' => 35.71, 'lng' => 51.42],
            ],
        ])->assertStatus(200)->assertJsonPath('unchanged', false);

        Http::assertSentCount(1);

        $group->refresh();
        $this->assertNotNull($group->route_geom);
    }
}
