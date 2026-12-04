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
            'audio_limit_use_default' => 'required|boolean',
            'audio_limit' => 'nullable|integer|min:0|max:100000',
            'audio_retention_days_use_default' => 'required|boolean',
            'audio_retention_days' => 'nullable|integer|min:0|max:3650',
        ], [], ['name' => 'نام گروه', 'code' => 'کد تایید']);

        $data['audio_limit_use_default'] = (bool) $data['audio_limit_use_default'];
        $data['audio_retention_days_use_default'] = (bool) $data['audio_retention_days_use_default'];
        if ($data['audio_limit_use_default']) {
            $data['audio_limit'] = $group->audio_limit;
        } elseif (($data['audio_limit'] ?? null) !== null && (int) $data['audio_limit'] === 0) {
            $data['audio_limit'] = null;
        }
        if ($data['audio_retention_days_use_default']) {
            $data['audio_retention_days'] = $group->audio_retention_days;
        } elseif (($data['audio_retention_days'] ?? null) !== null && (int) $data['audio_retention_days'] === 0) {
            $data['audio_retention_days'] = null;
        }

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


    public function settings()
    {
        return view('admin.group-settings', [
            'totalGroups' => Group::count(),
        ]);
    }

    public function updateSettings(Request $request)
    {
        $data = $request->validate([
            'audio_limit_mode' => 'required|in:keep,default,value',
            'audio_limit' => 'nullable|integer|min:0|max:100000',
            'audio_retention_days_mode' => 'required|in:keep,default,value',
            'audio_retention_days' => 'nullable|integer|min:0|max:3650',
        ]);

        $updates = [];
        if ($data['audio_limit_mode'] === 'default') {
            $updates['audio_limit_use_default'] = true;
        } elseif ($data['audio_limit_mode'] === 'value') {
            $updates['audio_limit_use_default'] = false;
            $updates['audio_limit'] = (int) ($data['audio_limit'] ?? 0) > 0 ? (int) $data['audio_limit'] : null;
        }

        if ($data['audio_retention_days_mode'] === 'default') {
            $updates['audio_retention_days_use_default'] = true;
        } elseif ($data['audio_retention_days_mode'] === 'value') {
            $updates['audio_retention_days_use_default'] = false;
            $updates['audio_retention_days'] = (int) ($data['audio_retention_days'] ?? 0) > 0 ? (int) $data['audio_retention_days'] : null;
        }

        $count = $updates ? Group::query()->update($updates) : 0;

        return $this->relativeRedirect('/admin-trsguiv/groups/settings')
            ->with('status', $updates === []
                ? 'تغییری برای اعمال انتخاب نشده بود.'
                : 'تنظیمات ' . number_format($count) . ' گروه به‌روزرسانی شد.');
    }
}
