<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Group;
use App\Models\GroupMember;
use Illuminate\Http\Request;

class MemberController extends Controller
{
    public function index(Request $request)
    {
        $sort = $request->query('sort', 'name');
        $sort = in_array($sort, ['name', 'group_name', 'last_seen_at'], true) ? $sort : 'name';
        $dir = $request->query('dir') === 'desc' ? 'desc' : 'asc';

        $group = Group::find($request->query('group'));

        $columns = [
            'name' => 'LOWER(group_members.name)',
            'group_name' => 'LOWER(groups.name)',
            'last_seen_at' => 'group_members.last_seen_at',
        ];

        $members = GroupMember::query()
            ->join('groups', 'groups.id', '=', 'group_members.group_id')
            ->select('group_members.*', 'groups.name as group_name')
            ->when($group, fn ($query) => $query->where('group_members.group_id', $group->id))
            // $columns[$sort] نام ستون تأییدشده و $dir فقط asc/desc است.
            ->orderByRaw($columns[$sort] . ' ' . $dir)
            ->paginate(30)
            ->withQueryString();

        return view('admin.members', [
            'members' => $members,
            'group' => $group,
            'route' => 'admin.members',
            'columns' => ['name', 'group_name', 'last_seen_at'],
            'sort' => $sort,
            'dir' => $dir,
        ]);
    }

    public function update(Request $request, GroupMember $member)
    {
        $data = $request->validate(['name' => 'required|string|max:100'], [], ['name' => 'نام عضو']);
        $member->update($data);

        return $this->relativeRedirect('/admin-trsguiv/members?group=' . $member->group_id);
    }

    public function destroy(Request $request, GroupMember $member)
    {
        $member->delete();

        return $this->relativeRedirect('/admin-trsguiv/members?group=' . $member->group_id);
    }
}
