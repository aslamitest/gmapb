@extends('admin.layout')

@section('title', 'گروه‌ها')

@section('content')
    <h1>گروه‌ها <a href="{{ route('admin.groups.settings', [], false) }}" style="font-size:.85rem;font-weight:normal">(تنظیمات همه گروه‌ها)</a></h1>

    @if(session('status'))
        <div class="ok">{{ session('status') }}</div>
    @endif

    <table>
        <thead>
            <tr>
                @include('admin.partials.sort-link', ['column' => 'name', 'label' => 'نام گروه'])
                <th>کد تایید</th>
                @include('admin.partials.sort-link', ['column' => 'members', 'label' => 'تعداد اعضا'])
                <th>فعال الان</th>
                <th>صوتها</th>
                <th>عملیات</th>
            </tr>
        </thead>
        <tbody>
            @forelse($groups as $group)
                <tr>
                    <td><a href="{{ route('admin.members', ['group' => $group->id], false) }}">{{ $group->name }}</a></td>
                    <td>{{ $group->code }}</td>
                    <td>{{ $group->members_count }}</td>
                    <td>{{ $group->active_members_count }}</td>
                    <td><a href="{{ route('admin.groups.audios', $group, false) }}">{{ $group->audioMessages_count }}</a></td>
                    <td>
                        <details>
                            <summary>ویرایش و حذف</summary>

                            <form class="inline" method="POST" action="{{ route('admin.groups.update', $group, false) }}">
                                @csrf
                                @method('PUT')
                                <label>نام<input type="text" name="name" value="{{ $group->name }}" required></label>
                                <label>کد<input type="text" name="code" value="{{ $group->code }}" required></label>
                                <label>حداکثر تعداد صوت
                                    <select name="audio_limit_use_default">
                                        <option value="1" @if($group->audio_limit_use_default) selected @endif>پیشفرض</option>
                                        <option value="0" @if(!$group->audio_limit_use_default) selected @endif>سفارشی</option>
                                    </select>
                                    <input type="number" name="audio_limit" min="0" value="{{ $group->audio_limit }}" placeholder="نامحدود (در سفارشی 0=نامحدود)">
                                </label>
                                <label>حداکثر نگهداری (روز)
                                    <select name="audio_retention_days_use_default">
                                        <option value="1" @if($group->audio_retention_days_use_default) selected @endif>پیشفرض</option>
                                        <option value="0" @if(!$group->audio_retention_days_use_default) selected @endif>سفارشی</option>
                                    </select>
                                    <input type="number" name="audio_retention_days" min="0" value="{{ $group->audio_retention_days }}" placeholder="نامحدود (در سفارشی 0=نامحدود)">
                                </label>
                                <button type="submit">ذخیره</button>
                            </form>

                            <form class="inline" method="POST" action="{{ route('admin.groups.destroy', $group, false) }}">
                                @csrf
                                @method('DELETE')
                                <label>برای حذف، نام گروه را دوباره بنویسید
                                    <input type="text" name="confirm_name" required>
                                </label>
                                <button type="submit" class="danger">حذف گروه و اعضای آن</button>
                            </form>

                            @error('confirm_name')<div class="err">نام گروه را درست وارد نکردید.</div>@enderror
                            @error('name')<div class="err">{{ $message }}</div>@enderror
                        </details>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted">هنوز گروهی ساخته نشده است.</td></tr>
            @endforelse
        </tbody>
    </table>

    @include('admin.partials.pager', ['items' => $groups])
@endsection
