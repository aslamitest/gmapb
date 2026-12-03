<?php

namespace Tests\Feature;

use App\Http\Middleware\RestoreMemberSession;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class SessionPersistenceTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $phone = '09120000000', string $password = 'secret123'): User
    {
        return User::create([
            'unique_code' => Str::upper(Str::random(12)),
            'name' => 'سارا',
            'phone' => $phone,
            'password' => Hash::make($password),
            'phone_verified_at' => now(),
        ]);
    }

    private function member(?User $user = null, string $name = 'سارا'): GroupMember
    {
        $user = $user ?: $this->user();
        $group = Group::create(['name' => 'گروه', 'code' => 'code', 'owner_user_id' => $user->id]);
        $member = GroupMember::create([
            'group_id' => $group->id,
            'user_id' => $user->id,
            'name' => $name,
            'status' => 'accepted',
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

    private function asMember(GroupMember $member)
    {
        return $this->withSession([
            'member_id' => $member->id,
            'group_id' => $member->group_id,
            'member_token' => $member->token,
        ]);
    }

    public function test_login_redirects_to_map_and_remembers_user(): void
    {
        $user = $this->user('09121111111', 'secret123');

        $response = $this->post('/login', [
            'phone' => '09121111111',
            'password' => 'secret123',
        ]);

        $response->assertRedirect('/map');
        $this->assertAuthenticatedAs($user);
    }

    public function test_remember_cookie_restores_session_without_login(): void
    {
        $member = $this->member();

        $response = $this->withCookie(RestoreMemberSession::COOKIE, $member->token)
            ->get('/');

        $response->assertRedirect('/map');
        $this->assertAuthenticated();
    }

    public function test_home_redirects_logged_in_member_to_their_map(): void
    {
        $member = $this->member();
        Auth::login($member->user);

        $this->get('/')->assertRedirect('/map');
    }

    public function test_stale_member_session_is_cleared(): void
    {
        $member = $this->member();
        $member->forceFill(['token' => 'token-from-another-device'])->save();

        $this->withSession([
            'member_id' => $member->id,
            'group_id' => $member->group_id,
            'member_token' => 'previous-token',
        ])->get('/')->assertOk()->assertSee('ورود');
    }

    public function test_map_page_is_served_without_cache(): void
    {
        $member = $this->member();
        Auth::login($member->user);

        $response = $this->asMember($member)->get('/map');

        $response->assertOk();
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_logout_forgets_session_and_remember_cookie(): void
    {
        $member = $this->member();
        Auth::login($member->user);

        $response = $this->asMember($member)->post('/logout');

        $response->assertRedirect('/');
        $response->assertSessionMissing('member_id');
        $this->assertGuest();
        $cookie = $this->rememberCookie($response);
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isCleared());
    }
}
