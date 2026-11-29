<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Group;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GroupController extends Controller
{
    public function index(Request $request)
    {
        $sort = $request->query('sort', 'name');
        $sort = in_array($sort, ['name', 'members'], true) ? $sort : 'name';
        $dir = $request->query('dir') === 'desc' ? 'desc' : 'asc';

        $query = Group::withCount('members')
            ->withCount(['members as active_members_count' => fn ($q) => $q
                ->where('last_seen_at', '>=', now()->subSeconds(20))]);

        // $dir فقط می‌تواند asc/desc باشد (بالا نرمال‌سازی شده) پس درج آن در SQL امن است.
        $query = $sort === 'members'
            ? $query->orderBy('members_count', $dir)
            : $query->orderByRaw('LOWER(name) ' . $dir);

        $groups = $query->paginate(25)->withQueryString();

        return view('admin.groups', [
            'groups' => $groups,
            'route' => 'admin.groups',
            'columns' => ['name', 'members'],
            'sort' => $sort,
            'dir' => $dir,
        ]);
    }

    public function update(Request $request, Group $group)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('groups')
                ->ignore($group->id)
                ->where(fn ($query) => $query->where('code', $request->input('code')))],
            'code' => 'required|string|max:50',
        ], [], ['name' => 'نام گروه', 'code' => 'کد تایید']);

        $group->update($data);

        return $this->relativeRedirect('/admin/members?group=' . $group->id);
    }

    public function destroy(Request $request, Group $group)
    {
        $request->validate(['confirm_name' => 'required|in:' . $group->name]);

        $group->members()->delete();
        $group->delete();

        return $this->relativeRedirect('/admin');
    }
}
