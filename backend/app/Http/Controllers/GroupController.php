<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Models\GroupMember;
use App\Models\User;
use App\Http\Middleware\RestoreMemberSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

class GroupController extends Controller
{
    private const REMEMBER_MINUTES = 60 * 24 * 365 * 5;

    public function home(Request $request)
    {
        if (Auth::check()) {
            return $this->relativeRedirect(route('map.page', [], false));
        }
        return view('home');
    }

    public function showCreate()
    {
        if ($this->hasGroup(Auth::user())) {
            return $this->relativeRedirect(route('map.page', [], false))
                ->withErrors(['group' => 'برای ساخت گروه جدید ابتدا از گروه فعلی خارج شوید یا گروه را حذف کنید.']);
        }

        return view('create', ['suggestedCode' => $this->generateGroupCode()]);
    }

    public function create(Request $request)
    {
        $user = Auth::user();
        if ($this->hasGroup($user)) {
            return $this->relativeRedirect(route('map.page', [], false))
                ->withErrors(['group' => 'برای ساخت گروه جدید ابتدا از گروه فعلی خارج شوید یا گروه را حذف کنید.']);
        }

        $data = $request->validate(['group_name' => 'required|string|max:100']);

        $group = Group::create([
            'name' => trim($data['group_name']),
            'code' => $this->generateGroupCode(),
            'owner_user_id' => $user->id,
        ]);

        $member = GroupMember::create([
            'group_id' => $group->id,
            'user_id' => $user->id,
            'name' => $user->name ?: $user->phone,
            'status' => 'accepted',
            'token' => Str::random(40),
            'color' => sprintf('#%06x', random_int(0, 0xffffff)),
            'responded_at' => now(),
        ]);

        $this->setActiveMember($request, $member);

        return $this->relativeRedirect(route('groups.members', $group, false));
    }

    public function members(Request $request, Group $group)
    {
        $user = Auth::user();
        $membership = $this->acceptedMembership($user, $group);
        if (!$membership) abort(403);

        $group->load(['members.user', 'owner']);
        $isOwner = $group->owner_user_id === $user->id;

        return view('groups.members', [
            'group' => $group,
            'isOwner' => $isOwner,
            'members' => $group->members()->whereIn('status', ['accepted', 'pending'])->orderByRaw("status='pending' desc")->orderBy('id')->get(),
        ]);
    }

    public function inviteMember(Request $request, Group $group)
    {
        $user = Auth::user();
        if ($group->owner_user_id !== $user->id) abort(403);

        $data = $request->validate(['phone' => 'required|string|max:32']);
        $phone = $this->normalizePhone($data['phone']);
        $target = User::where('phone', $phone)->first();

        if (!$target) {
            return back()->withErrors(['phone' => 'کاربری با این شماره ثبت نام نکرده است.'])->withInput();
        }

        $existing = GroupMember::where('group_id', $group->id)
            ->where(function ($q) use ($target, $phone) {
                $q->where('user_id', $target->id)->orWhere('invited_phone', $phone);
            })->first();

        if ($existing && $existing->status === 'accepted') {
            return back()->withErrors(['phone' => 'این کاربر عضو گروه است.'])->withInput();
        }

        $member = $existing ?: new GroupMember(['group_id' => $group->id]);
        $member->fill([
            'user_id' => $target->id,
            'name' => $target->name ?: $target->phone,
            'status' => 'pending',
            'invited_phone' => $phone,
            'invited_by_user_id' => $user->id,
            'token' => $member->token ?: Str::random(40),
            'color' => $member->color ?: sprintf('#%06x', random_int(0, 0xffffff)),
            'responded_at' => null,
        ]);
        $member->save();

        return back()->with('status', 'دعوت ارسال شد.');
    }

    public function removeMember(Request $request, Group $group, GroupMember $member)
    {
        $user = Auth::user();
        if ($group->owner_user_id !== $user->id || $member->group_id !== $group->id) abort(403);
        if ($member->user_id === $group->owner_user_id) return back()->withErrors(['phone' => 'سازنده گروه قابل حذف نیست.']);
        $member->delete();
        return back()->with('status', 'عضو حذف شد.');
    }

    public function update(Request $request, Group $group)
    {
        $user = Auth::user();
        if ($group->owner_user_id !== $user->id) abort(403);
        $data = $request->validate(['group_name' => 'required|string|max:100']);
        $group->update(['name' => trim($data['group_name'])]);
        return back()->with('status', 'نام گروه بروزرسانی شد.');
    }

    public function leave(Request $request, Group $group)
    {
        $user = Auth::user();
        $member = $this->acceptedMembership($user, $group);
        if (!$member) abort(403);

        if ($group->owner_user_id === $user->id) {
            return $this->relativeRedirect(route('groups.members', $group, false))
                ->withErrors(['group' => 'شما سازنده گروه هستید؛ برای خروج باید گروه را حذف کنید.']);
        }

        $member->delete();
        $this->clearActiveMember($request);

        return $this->relativeRedirect(route('map.page', [], false))
            ->with('status', 'از گروه خارج شدید.');
    }

    public function destroy(Request $request, Group $group)
    {
        $user = Auth::user();
        if ($group->owner_user_id !== $user->id) abort(403);

        $group->deleteAudioFiles($group->audioMessages()->get());
        $group->audioMessages()->delete();
        $group->members()->delete();
        $group->delete();
        $this->clearActiveMember($request);

        return $this->relativeRedirect(route('map.page', [], false))
            ->with('status', 'گروه حذف شد.');
    }

    public function acceptInvite(Request $request, GroupMember $member)
    {
        $user = Auth::user();
        if ($member->user_id !== $user->id || $member->status !== 'pending') abort(403);
        $member->forceFill(['status' => 'accepted', 'responded_at' => now()])->save();
        $this->setActiveMember($request, $member);
        return $this->relativeRedirect(route('map.page', [], false));
    }

    public function rejectInvite(Request $request, GroupMember $member)
    {
        $user = Auth::user();
        if ($member->user_id !== $user->id || $member->status !== 'pending') abort(403);
        $member->forceFill(['status' => 'rejected', 'responded_at' => now()])->save();
        return $this->relativeRedirect(route('map.page', [], false));
    }

    public function exit(Request $request)
    {
        $member = $this->currentMember($request);
        if ($member) {
            $member->forceFill(['last_seen_at' => null])->save();
        }
        $request->session()->forget(['member_id', 'group_id', 'member_token']);
        Cookie::queue(Cookie::forget(RestoreMemberSession::COOKIE));
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $this->relativeRedirect(route('home', [], false));
    }

    private function hasGroup(User $user): bool
    {
        return GroupMember::where('user_id', $user->id)->where('status', 'accepted')->exists()
            || Group::where('owner_user_id', $user->id)->exists();
    }

    private function clearActiveMember(Request $request): void
    {
        $request->session()->forget(['member_id', 'group_id', 'member_token']);
        Cookie::queue(Cookie::forget(RestoreMemberSession::COOKIE));
    }

    private function setActiveMember(Request $request, GroupMember $member): void
    {
        session([
            'member_id' => $member->id,
            'group_id' => $member->group_id,
            'member_token' => $member->token,
        ]);
        Cookie::queue(RestoreMemberSession::COOKIE, $member->token, self::REMEMBER_MINUTES);
    }

    private function acceptedMembership(User $user, Group $group): ?GroupMember
    {
        return GroupMember::where('group_id', $group->id)
            ->where('user_id', $user->id)
            ->where('status', 'accepted')
            ->first();
    }

    private function generateGroupCode(): string
    {
        do {
            $code = Str::upper(Str::random(6) . '-' . Str::random(6) . '-' . Str::random(6) . '-' . Str::random(6));
        } while (Group::whereRaw('LOWER(code) = ?', [Str::lower($code)])->exists());
        return $code;
    }

    private function currentMember(Request $request)
    {
        return GroupMember::find($request->session()->get('member_id'));
    }

    private function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone);
        if (str_starts_with($digits, '98')) $digits = '0' . substr($digits, 2);
        if (str_starts_with($digits, '9') && strlen($digits) === 10) $digits = '0' . $digits;
        return $digits ?: trim($phone);
    }
}
