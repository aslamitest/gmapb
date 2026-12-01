<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Models\GroupMember;
use App\Http\Middleware\RestoreMemberSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

class GroupController extends Controller
{
    private const REMEMBER_MINUTES = 60 * 24 * 365 * 5;

    public function home(Request $request)
    {
        $member = $this->currentMember($request);
        if ($member && $member->group) {
            return $this->relativeRedirect(route('map', $member->group, false));
        }

        return view('home');
    }

    public function showCreate()
    {
        return view('create', ['suggestedCode' => $this->generateGroupCode()]);
    }

    public function create(Request $request)
    {
        $data = $request->validate([
            'group_name' => 'required|string|max:100',
            'group_code' => 'required|string|max:50',
            'member_name' => 'required|string|max:100',
        ]);

        if ($this->findGroup($data['group_name'], $data['group_code'])) {
            return $this->relativeRedirect(route('groups.create.form', [], false))
                ->withErrors(['group_name' => 'گروهی با این نام و کد تایید از قبل وجود دارد.'])->withInput();
        }

        $group = Group::create(['name' => $data['group_name'], 'code' => $data['group_code']]);

        return $this->join($group, $data['member_name']);
    }

    public function showLogin(Request $request)
    {
        $name = $request->query('group_name');
        $code = $request->query('group_code');

        return view('login', [
            'groupName' => is_string($name) ? mb_substr($name, 0, 100) : '',
            'groupCode' => is_string($code) ? mb_substr($code, 0, 50) : '',
        ]);
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'group_name' => 'required|string|max:100',
            'group_code' => 'required|string|max:50',
            'member_name' => 'required|string|max:100',
        ]);

        $group = $this->findGroup($data['group_name'], $data['group_code']);

        if (!$group) {
            return $this->relativeRedirect(route('login.form', [], false))
                ->withErrors(['group_code' => 'گروهی با این نام و کد تایید پیدا نشد.'])->withInput();
        }

        return $this->join($group, $data['member_name']);
    }

    public function exit(Request $request)
    {
        $member = $this->currentMember($request);
        if ($member) {
            $member->delete();
        }
        $request->session()->forget(['member_id', 'group_id', 'member_token']);
        Cookie::queue(Cookie::forget(RestoreMemberSession::COOKIE));

        return $this->relativeRedirect(route('home', [], false));
    }

    private function generateGroupCode(): string
    {
        do {
            $code = Str::upper(Str::random(6) . '-' . Str::random(6) . '-' . Str::random(6) . '-' . Str::random(6));
        } while (Group::whereRaw('LOWER(code) = ?', [Str::lower($code)])->exists());

        return $code;
    }

    private function findGroup(string $name, string $code): ?Group
    {
        return Group::where('code', $code)
            ->whereRaw('LOWER(name) = ?', [Str::lower(trim($name))])
            ->first();
    }

    private function join(Group $group, string $name)
    {
        // A repeated name (ignoring letter case) inside the same group reuses the
        // existing row; both sessions then drive the same member entry.
        $member = GroupMember::where('group_id', $group->id)
            ->whereRaw('LOWER(name) = ?', [Str::lower(trim($name))])
            ->first();
        if (!$member) {
            $member = new GroupMember(['group_id' => $group->id, 'name' => $name]);
        }
        if (!$member->exists) {
            $member->color = sprintf('#%06x', random_int(0, 0xffffff));
        }
        $member->token = Str::random(40);
        $member->save();

        session([
            'member_id' => $member->id,
            'group_id' => $group->id,
            'member_token' => $member->token,
        ]);
        Cookie::queue(RestoreMemberSession::COOKIE, $member->token, self::REMEMBER_MINUTES);

        return $this->relativeRedirect(route('map', $group, false));
    }

    private function currentMember(Request $request)
    {
        return GroupMember::find($request->session()->get('member_id'));
    }
}
