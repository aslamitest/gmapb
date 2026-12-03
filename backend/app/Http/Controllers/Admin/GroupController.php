<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AudioMessage;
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

        $query = Group::withCount(['members', 'audioMessages'])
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
            'audio_limit' => 'nullable|integer|min:0|max:100000',
            'audio_retention_days' => 'nullable|integer|min:0|max:3650',
        ], [], ['name' => 'نام گروه', 'code' => 'کد تایید']);

        $group->update($data);
        $group->pruneAudios();

        return $this->relativeRedirect('/admin-trsguiv');
    }

    public function destroy(Request $request, Group $group)
    {
        $request->validate(['confirm_name' => 'required|in:' . $group->name]);

        $group->deleteAudioFiles($group->audioMessages()->get());
        $group->members()->delete();
        $group->delete();

        return $this->relativeRedirect('/admin-trsguiv');
    }

    public function audios(Request $request, Group $group)
    {
        $audios = $group->audioMessages()
            ->with('member')
            ->latest()
            ->paginate(20);

        return view('admin.audios', [
            'group' => $group,
            'audios' => $audios,
        ]);
    }

    public function destroyAudio(Request $request, Group $group, AudioMessage $audio)
    {
        if ($audio->group_id !== $group->id) {
            abort(404);
        }

        $group->deleteAudioFiles([$audio]);
        $audio->delete();

        return $this->relativeRedirect(route('admin.groups.audios', $group, false))
            ->with('status', 'صوت حذف شد.');
    }

    public function destroyAllAudios(Request $request, Group $group)
    {
        $audios = $group->audioMessages()->get();
        $group->deleteAudioFiles($audios);
        $group->audioMessages()->delete();

        return $this->relativeRedirect(route('admin.groups.audios', $group, false))
            ->with('status', 'همه صوت‌های گروه حذف شدند.');
    }
}
