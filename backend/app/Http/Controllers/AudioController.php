<?php

namespace App\Http\Controllers;

use App\Models\AudioMessage;
use App\Models\Group;
use App\Models\GroupMember;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;

class AudioController extends Controller
{
    public function upload(Request $request, Group $group)
    {
        $member = $this->member($request);
        if (!$member || $member->group_id !== $group->id) {
            return response()->json(['error' => 'unauthorized'], 401);
        }

        $data = $request->validate([
            'audio' => 'required|file|mimes:webm,mp3,wav,ogg,m4a|max:10240',
        ]);

        $file = $request->file('audio');
        $ext = strtolower($file->extension() ?: 'webm');
        if (!in_array($ext, ['webm','mp3','wav','ogg','m4a'])) {
            $ext = 'webm';
        }
        $name = 'g' . $group->id . '_m' . $member->id . '_' . time() . '_' . Str::random(6) . '.' . $ext;
        $path = $file->storeAs('audio', $name, 'uploads');

        AudioMessage::create([
            'group_id' => $group->id,
            'member_id' => $member->id,
            'filename' => $name,
            'path' => $path,
            'mime' => $file->getMimeType(),
            'size' => $file->getSize(),
            'sent_at' => now(),
        ]);
        $group->pruneAudios();

        return response()->json([
            'path' => $path,
            'url' => Storage::url($path),
            'name' => $name,
            'size' => $file->getSize(),
            'mime' => $file->getMimeType(),
        ], 201);
    }
    /**
     * لیست پیام‌های صوتی که این عضو هنوز نشنیده (ارسال‌شده توسط سایر اعضا).
     * پس از دریافت، کلاینت محلی «شنیده» می‌کند تا دوباره پخش نشوند.
     */
    public function index(Request $request, Group $group)
    {
        $member = $this->member($request);
        if (!$member || $member->group_id !== $group->id) {
            return response()->json(['error' => 'unauthorized'], 401);
        }

        $since = $request->query('since');
        $query = AudioMessage::where('group_id', $group->id)
            ->where('member_id', '!=', $member->id) // فرستنده خودش را نمی‌گیرد
            ->latest();

        if ($since) {
            try {
                $ts = new \Carbon\Carbon($since);
                $query->where('sent_at', '>', $ts);
            } catch (\Throwable $e) { /* since نامعتبر، تمام پیام‌ها را بگیر */ }
        }

        $rows = $query->limit(20)->get();

        return response()->json([
            'messages' => $rows->map(function ($m) use ($group) {
                return [
                    'id' => $m->id,
                    'member_id' => $m->member_id,
                    'member_name' => optional($m->member)->name,
                    'url' => route('group.audio.serve', ['group' => $group, 'audio' => $m->id], false),
                    'mime' => $m->mime,
                    'sent_at' => optional($m->sent_at)->toIso8601String(),
                ];
            })->values(),
        ]);
    }
    /**
     * لیست تمام پیام‌های صوتی گروه (همه اعضا، برای نمایش در پنل)
     */
    public function all(Request $request, Group $group)
    {
        $member = $this->member($request);
        if (!$member || $member->group_id !== $group->id) {
            return response()->json(['error' => 'unauthorized'], 401);
        }

        $rows = AudioMessage::where('group_id', $group->id)
            ->latest()
            ->limit(50)
            ->get();

        return response()->json([
            'messages' => $rows->map(function ($m) use ($group) {
                return [
                    'id' => $m->id,
                    'member_id' => $m->member_id,
                    'member_name' => optional($m->member)->name,
                    'url' => route('group.audio.serve', ['group' => $group, 'audio' => $m->id], false),
                    'delete_url' => route('group.audio.destroy', ['group' => $group, 'audio' => $m->id], false),
                    'mime' => $m->mime,
                    'size' => $m->size,
                    'sent_at' => optional($m->sent_at)->toIso8601String(),
                ];
            })->values(),
        ]);
    }
    /**
     * پخش فایل صوتی ذخیره‌شده روی دیسک uploads.
     */
    public function serve(Request $request, Group $group, AudioMessage $audio)
    {
        $member = $this->member($request);
        if (!$member || $member->group_id !== $group->id) {
            abort(404);
        }
        if ($audio->group_id !== $group->id) {
            abort(404);
        }
        if (!Storage::disk('uploads')->exists($audio->path)) {
            abort(404);
        }
        return response()->file(Storage::disk('uploads')->path($audio->path), [
            'Content-Type' => $audio->mime ?: 'audio/webm',
            'Content-Disposition' => 'inline',
        ]);
    }
    public function destroy(Request $request, Group $group, AudioMessage $audio)
    {
        $member = $this->member($request);
        if (!$member || $member->group_id !== $group->id) {
            return response()->json(['error' => 'unauthorized'], 401);
        }
        if ($audio->group_id !== $group->id) {
            return response()->json(['error' => 'not_found'], 404);
        }
        if ($audio->member_id !== $member->id) {
            return response()->json(['error' => 'forbidden'], 403);
        }

        if ($audio->path && Storage::disk('uploads')->exists($audio->path)) {
            Storage::disk('uploads')->delete($audio->path);
        }
        $audio->delete();

        return response()->json(['ok' => true]);
    }

    private function member(Request $request)
    {
        return GroupMember::find($request->session()->get('member_id'));
    }
}
