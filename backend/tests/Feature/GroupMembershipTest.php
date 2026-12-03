<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\GroupMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class GroupMembershipTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $phone, string $name = 'کاربر'): User
    {
        return User::create([
            'unique_code' => Str::upper(Str::random(12)),
            'name' => $name,
            'phone' => $phone,
            'password' => Hash::make('secret123'),
            'phone_verified_at' => now(),
        ]);
    }

    public function test_user_can_create_group_and_becomes_owner_member(): void
    {
        $owner = $this->user('09120000001', 'مالک');

        $response = $this->actingAs($owner)->post('/groups/create', ['group_name' => 'تیم من']);

        $group = Group::where('name', 'تیم من')->first();
        $this->assertNotNull($group);
        $this->assertSame($owner->id, $group->owner_user_id);
        $response->assertRedirect('/groups/' . $group->id . '/members');

        $member = GroupMember::where('group_id', $group->id)->where('user_id', $owner->id)->first();
        $this->assertNotNull($member);
        $this->assertSame('accepted', $member->status);
    }

    public function test_create_form_and_members_page_render(): void
    {
        $owner = $this->user('09120000001', 'مالک');

        $this->actingAs($owner)->get('/groups/create')->assertOk()->assertSee('ایجاد گروه');

        $this->actingAs($owner)->post('/groups/create', ['group_name' => 'تیم من']);
        $group = Group::where('name', 'تیم من')->first();

        $this->actingAs($owner)->get('/groups/' . $group->id . '/members')
            ->assertOk()
            ->assertSee('تیم من')
            ->assertSee('دعوت عضو جدید');
    }

    public function test_map_renders_all_controls_for_user_without_group(): void
    {
        $user = $this->user('09120000001', 'بدون گروه');

        $this->actingAs($user)->get('/map')
            ->assertOk()
            ->assertSee('id="quick-play"', false)
            ->assertSee('id="mic-btn"', false)
            ->assertSee('id="pick-origin"', false)
            ->assertSee('id="toggle-onroute"', false)
            ->assertSee('id="voice-panel"', false)
            ->assertSee('id="side-panels"', false)
            ->assertDontSee('id="qr-open"', false)
            ->assertDontSee('کد QR');
    }

    public function test_user_with_group_cannot_create_another_group(): void
    {
        $owner = $this->user('09120000001', 'مالک');

        $this->actingAs($owner)->post('/groups/create', ['group_name' => 'گروه اول']);
        $group = Group::where('name', 'گروه اول')->first();

        $this->actingAs($owner)->get('/groups/create')
            ->assertRedirect('/map');

        $this->actingAs($owner)->post('/groups/create', ['group_name' => 'گروه دوم'])
            ->assertRedirect('/map')
            ->assertSessionHasErrors('group');

        $this->assertSame(1, Group::count());
        $this->assertDatabaseHas('groups', ['id' => $group->id, 'name' => 'گروه اول']);
        $this->assertDatabaseMissing('groups', ['name' => 'گروه دوم']);
    }

    public function test_member_can_leave_group_then_create_new_group(): void
    {
        $owner = $this->user('09120000001', 'مالک');
        $member = $this->user('09120000002', 'عضو');
        $group = Group::create(['name' => 'گروه قدیمی', 'code' => 'CODE', 'owner_user_id' => $owner->id]);
        foreach ([$owner, $member] as $u) {
            GroupMember::create([
                'group_id' => $group->id,
                'user_id' => $u->id,
                'name' => $u->name,
                'status' => 'accepted',
                'token' => Str::random(40),
                'color' => '#3388ff',
            ]);
        }

        $this->actingAs($member)
            ->post('/groups/' . $group->id . '/leave')
            ->assertRedirect('/map');

        $this->assertDatabaseMissing('group_members', [
            'group_id' => $group->id,
            'user_id' => $member->id,
        ]);

        $this->actingAs($member)->get('/groups/create')->assertOk();

        $this->actingAs($member)->post('/groups/create', ['group_name' => 'گروه جدید']);
        $this->assertDatabaseHas('groups', ['name' => 'گروه جدید', 'owner_user_id' => $member->id]);
    }

    public function test_owner_cannot_leave_but_can_delete_group(): void
    {
        $owner = $this->user('09120000001', 'مالک');
        $other = $this->user('09120000002', 'عضو');
        $group = Group::create(['name' => 'گروه', 'code' => 'CODE', 'owner_user_id' => $owner->id]);
        foreach ([$owner, $other] as $u) {
            GroupMember::create([
                'group_id' => $group->id,
                'user_id' => $u->id,
                'name' => $u->name,
                'status' => 'accepted',
                'token' => Str::random(40),
                'color' => '#3388ff',
            ]);
        }

        $this->actingAs($owner)
            ->post('/groups/' . $group->id . '/leave')
            ->assertRedirect('/groups/' . $group->id . '/members')
            ->assertSessionHasErrors('group');

        $this->assertDatabaseHas('groups', ['id' => $group->id]);

        $this->actingAs($owner)
            ->delete('/groups/' . $group->id)
            ->assertRedirect('/map');

        $this->assertDatabaseMissing('groups', ['id' => $group->id]);
        $this->assertDatabaseMissing('group_members', ['group_id' => $group->id]);
    }

    public function test_map_hides_share_and_qr_controls_for_group_owner(): void
    {
        $owner = $this->user('09120000001', 'مالک');

        $this->actingAs($owner)->post('/groups/create', ['group_name' => 'گروه من']);
        $group = Group::where('name', 'گروه من')->first();

        $this->actingAs($owner)->get('/map')
            ->assertOk()
            ->assertDontSee('حذف گروه')
            ->assertDontSee('id="qr-open"', false)
            ->assertDontSee('کپی لینک')
            ->assertDontSee('اشتراک');
    }

    public function test_owner_can_invite_registered_user_by_phone(): void
    {
        $owner = $this->user('09120000001', 'مالک');
        $invitee = $this->user('09120000002', 'مهمان');
        $group = Group::create(['name' => 'تیم', 'code' => 'CODE', 'owner_user_id' => $owner->id]);
        GroupMember::create([
            'group_id' => $group->id,
            'user_id' => $owner->id,
            'name' => 'مالک',
            'status' => 'accepted',
            'token' => Str::random(40),
            'color' => '#3388ff',
        ]);

        $this->actingAs($owner)
            ->post('/groups/' . $group->id . '/members', ['phone' => '09120000002'])
            ->assertRedirect();

        $this->assertDatabaseHas('group_members', [
            'group_id' => $group->id,
            'user_id' => $invitee->id,
            'status' => 'pending',
        ]);
    }

    public function test_non_owner_cannot_invite(): void
    {
        $owner = $this->user('09120000001', 'مالک');
        $other = $this->user('09120000002', 'دیگری');
        $group = Group::create(['name' => 'تیم', 'code' => 'CODE', 'owner_user_id' => $owner->id]);
        foreach ([$owner, $other] as $u) {
            GroupMember::create([
                'group_id' => $group->id,
                'user_id' => $u->id,
                'name' => $u->name,
                'status' => 'accepted',
                'token' => Str::random(40),
                'color' => '#3388ff',
            ]);
        }

        $this->actingAs($other)
            ->post('/groups/' . $group->id . '/members', ['phone' => '09120000003'])
            ->assertForbidden();
    }

    public function test_invitee_can_accept_invitation(): void
    {
        $owner = $this->user('09120000001', 'مالک');
        $invitee = $this->user('09120000002', 'مهمان');
        $group = Group::create(['name' => 'تیم', 'code' => 'CODE', 'owner_user_id' => $owner->id]);
        $invitation = GroupMember::create([
            'group_id' => $group->id,
            'user_id' => $invitee->id,
            'name' => 'مهمان',
            'status' => 'pending',
            'invited_by_user_id' => $owner->id,
            'invited_phone' => '09120000002',
            'token' => Str::random(40),
            'color' => '#3388ff',
        ]);

        $this->actingAs($invitee)
            ->post('/group-invitations/' . $invitation->id . '/accept')
            ->assertRedirect('/map');

        $this->assertSame('accepted', $invitation->fresh()->status);
        $this->assertNotNull($invitation->fresh()->responded_at);
    }

    public function test_invitee_can_reject_invitation(): void
    {
        $owner = $this->user('09120000001', 'مالک');
        $invitee = $this->user('09120000002', 'مهمان');
        $group = Group::create(['name' => 'تیم', 'code' => 'CODE', 'owner_user_id' => $owner->id]);
        $invitation = GroupMember::create([
            'group_id' => $group->id,
            'user_id' => $invitee->id,
            'name' => 'مهمان',
            'status' => 'pending',
            'token' => Str::random(40),
            'color' => '#3388ff',
        ]);

        $this->actingAs($invitee)
            ->post('/group-invitations/' . $invitation->id . '/reject')
            ->assertRedirect('/map');

        $this->assertSame('rejected', $invitation->fresh()->status);
    }

    public function test_invited_user_sees_pending_invitation_on_map(): void
    {
        $owner = $this->user('09120000001', 'مالک');
        $invitee = $this->user('09120000002', 'مهمان');
        $group = Group::create(['name' => 'تیم ویژه', 'code' => 'CODE', 'owner_user_id' => $owner->id]);
        GroupMember::create([
            'group_id' => $group->id,
            'user_id' => $invitee->id,
            'name' => 'مهمان',
            'status' => 'pending',
            'invited_by_user_id' => $owner->id,
            'token' => Str::random(40),
            'color' => '#3388ff',
        ]);

        $this->actingAs($invitee)->get('/map')
            ->assertOk()
            ->assertSee('تیم ویژه')
            ->assertSee('تایید');
    }

    public function test_owner_can_remove_member_but_not_self(): void
    {
        $owner = $this->user('09120000001', 'مالک');
        $member = $this->user('09120000002', 'عضو');
        $group = Group::create(['name' => 'تیم', 'code' => 'CODE', 'owner_user_id' => $owner->id]);
        $ownerMember = GroupMember::create([
            'group_id' => $group->id,
            'user_id' => $owner->id,
            'name' => 'مالک',
            'status' => 'accepted',
            'token' => Str::random(40),
            'color' => '#3388ff',
        ]);
        $otherMember = GroupMember::create([
            'group_id' => $group->id,
            'user_id' => $member->id,
            'name' => 'عضو',
            'status' => 'accepted',
            'token' => Str::random(40),
            'color' => '#3388ff',
        ]);

        $this->actingAs($owner)
            ->delete('/groups/' . $group->id . '/members/' . $otherMember->id)
            ->assertRedirect();

        $this->assertDatabaseMissing('group_members', ['id' => $otherMember->id]);

        $this->actingAs($owner)
            ->delete('/groups/' . $group->id . '/members/' . $ownerMember->id)
            ->assertRedirect();

        $this->assertDatabaseHas('group_members', ['id' => $ownerMember->id]);
    }
}
