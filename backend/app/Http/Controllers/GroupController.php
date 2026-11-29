<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Models\GroupMember;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class GroupController extends Controller
{
    public function home()
    {
        return view('home');
    }

    public function showCreate()
    {
        return view('create');
    }

    public function create(Request $request)
    {
        $data = $request->validate([
            'group_name' => 'required|string|max:100',
            'group_code' => 'required|string|max:50',
            'member_name' => 'required|string|max:100',
        ]);

        if (Group::where('name', $data['group_name'])->where('code', $data['group_code'])->exists()) {
            return $this->relativeRedirect(route('groups.create.form', [], false))
                ->withErrors(['group_name' => 'گروهی با این نام و کد تایید از قبل وجود دارد.'])->withInput();
        }

        $group = Group::create(['name' => $data['group_name'], 'code' => $data['group_code']]);

        return $this->join($group, $data['member_name']);
    }

    public function showLogin()
    {
        return view('login');
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'group_name' => 'required|string|max:100',
            'group_code' => 'required|string|max:50',
            'member_name' => 'required|string|max:100',
        ]);

        $group = Group::where('name', $data['group_name'])->where('code', $data['group_code'])->first();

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

        return $this->relativeRedirect(route('home', [], false));
    }

    private function join(Group $group, string $name)
    {
        // A repeated name inside the same group reuses the existing row instead of
        // creating a duplicate member; both sessions then drive the same member entry.
        $member = GroupMember::firstOrNew([
            'group_id' => $group->id,
            'name' => $name,
        ]);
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

        return $this->relativeRedirect(route('map', $group, false));
    }

    private function currentMember(Request $request)
    {
        return GroupMember::find($request->session()->get('member_id'));
    }
}
