<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    public function show()
    {
        return view('admin.settings', ['settings' => AppSetting::current()]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'default_location_history_enabled' => 'required|boolean',
            'default_location_history_min_distance' => 'required|integer|min:0|max:100000',
            'location_sync_interval' => 'required|integer|min:5|max:3600',
            'default_audio_limit' => 'nullable|integer|min:0|max:100000',
            'default_audio_retention_days' => 'nullable|integer|min:0|max:3650',
        ], [], [
            'default_location_history_enabled' => 'وضعیت پیشفرض ذخیره موقعیت',
            'default_location_history_min_distance' => 'حداقل فاصله پیشفرض',
            'location_sync_interval' => 'فاصله ارسال موقعیت',
            'default_audio_limit' => 'حداکثر تعداد پیشفرض صوت',
            'default_audio_retention_days' => 'حداکثر نگهداری پیشفرض صوت',
        ]);

        foreach (['default_audio_limit', 'default_audio_retention_days'] as $field) {
            if (array_key_exists($field, $data) && (int) $data[$field] === 0) {
                $data[$field] = null;
            }
        }

        $settings = AppSetting::current();
        $settings->fill($data)->save();

        return $this->relativeRedirect('/admin-trsguiv/settings')
            ->with('status', 'تنظیمات پیشفرض ذخیره شد.');
    }
}
