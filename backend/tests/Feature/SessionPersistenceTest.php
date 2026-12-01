<?php

namespace Tests\Feature;

use App\Http\Middleware\RestoreMemberSession;
use App\Models\Group;
use App\Models\GroupMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SessionPersistenceTest extends TestCase
{
    use RefreshDatabase;

    private function member(string $name = 'سارا'): GroupMember
    {
        $group = Group::create(['name' => 'گروه', 'code' => 'code']);
        $member = GroupMember::create([
            'group_id' => $group->id,
            'name' => $name,
            'token' => Str::random(40),
            'color' => '#3388ff',
        ]);
        $member->setRelation('group', $group);

        return $member;
    }

    private function rememberCookie($response)
    {
        return collect($response->headers->getCookies())
            ->first(function ($cookie) {
                return $cookie->getName() === RestoreMemberSession::COOKIE;
            });
    }

    public function test_login_sets_remember_cookie_and_redirects_to_map(): void
    {
        $group = Group::create(['name' => 'گروه', 'code' => 'ABC']);

        $response = $this->post('/login', [
            'group_name' => 'گروه',
            'group_code' => 'ABC',
            'member_name' => 'علی',
        ]);

        $response->assertRedirect('/group/' . $group->id);
        $this->assertNotNull($this->rememberCookie($response));
    }

    public function test_remember_cookie_restores_session_without_login(): void
    {
        $member = $this->member();

        $this->withCookie(RestoreMemberSession::COOKIE, $member->token)
            ->get('/')
            ->assertRedirect('/group/' . $member->group_id);
    }

    public function test_home_redirects_logged_in_member_to_their_map(): void
    {
        $member = $this->member();

        $this->withSession([
            'member_id' => $member->id,
            'group_id' => $member->group_id,
            'member_token' => $member->token,
        ])->get('/')->assertRedirect('/group/' . $member->group_id);
    }

    public function test_stale_session_is_logged_out_after_login_elsewhere(): void
    {
        $member = $this->member();
        $member->forceFill(['token' => 'token-from-another-device'])->save();

        $this->withSession([
            'member_id' => $member->id,
            'group_id' => $member->group_id,
            'member_token' => 'previous-token',
        ])->get('/')->assertOk()->assertSee('ورود به گروه');
    }

    public function test_map_page_is_served_without_cache(): void
    {
        $member = $this->member();

        $response = $this->withSession([
            'member_id' => $member->id,
            'group_id' => $member->group_id,
            'member_token' => $member->token,
        ])->get('/group/' . $member->group_id);

        $response->assertOk();
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_logout_forgets_session_and_remember_cookie(): void
    {
        $member = $this->member();

        $response = $this->withSession([
            'member_id' => $member->id,
            'group_id' => $member->group_id,
            'member_token' => $member->token,
        ])->post('/exit');

        $response->assertRedirect('/');
        $response->assertSessionMissing('member_id');
        $cookie = $this->rememberCookie($response);
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isCleared());
    }
}
