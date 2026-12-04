@extends('admin.layout')

@section('title', 'کاربران')

@section('content')
    <h1>کاربران ثبت‌نام‌شده <span class="muted" style="font-size:.85rem">({{ $users->total() }} نفر)</span></h1>

    <form class="inline" method="GET" action="{{ route('admin.users', [], false) }}">
        <input type="text" name="q" value="{{ $q }}" placeholder="جست‌وجوی نام یا شماره تلفن">
        <button type="submit">جست‌وجو</button>
        @if($q !== '')
            <a href="{{ route('admin.users', [], false) }}" class="muted" style="font-size:.85rem">پاک کردن</a>
        @endif
        <a href="{{ route('admin.users.settings', [], false) }}" style="margin-inline-start:auto;font-size:.85rem">تنظیمات همه کاربران</a>
    </form>

    <table>
        <thead>
            <tr>
                @include('admin.partials.sort-link', ['column' => 'name', 'label' => 'نام'])
                @include('admin.partials.sort-link', ['column' => 'phone', 'label' => 'شماره تلفن'])
                <th>وضعیت ثبت‌نام</th>
                <th>تعداد گروه</th>
                <th>ذخیره موقعیت</th>
                @include('admin.partials.sort-link', ['column' => 'location_history_min_distance', 'label' => 'حداقل فاصله'])
                @include('admin.partials.sort-link', ['column' => 'created_at', 'label' => 'تاریخ ثبت‌نام'])
                <th>تاریخچه</th>
            </tr>
        </thead>
        <tbody>
            @forelse($users as $user)
                <tr>
                    <td><a href="{{ route('admin.users.show', $user, false) }}">{{ $user->name }}</a></td>
                    <td>{{ $user->phone ?: '—' }}</td>
                    <td>
                        @if($user->phone_verified_at)
                            <span class="dot" style="background:#16a34a"></span> تایید شده
                        @else
                            <span class="dot" style="background:#f59e0b"></span> تایید نشده
                        @endif
                    </td>
                    <td>{{ $user->accepted_groups_count }}</td>
                    <td>
                        @if($user->effectiveLocationHistoryEnabled())
                            <span class="dot" style="background:#16a34a"></span> فعال
                        @else
                            <span class="dot" style="background:#64748b"></span> غیرفعال
                        @endif
                        <span class="muted" style="font-size:.75rem">{{ $user->location_history_enabled_use_default ? 'پیشفرض' : 'سفارشی' }}</span>
                    </td>
                    <td>{{ number_format($user->effectiveLocationHistoryMinDistance()) }} متر
                        <span class="muted" style="font-size:.75rem">{{ $user->location_history_min_distance_use_default ? 'پیشفرض' : 'سفارشی' }}</span>
                    </td>
                    <td title="{{ $user->created_at }}">
                        {{ $user->created_at ? $user->created_at->diffForHumans() : '—' }}
                    </td>
                    <td><a href="{{ route('admin.users.show', $user, false) }}">مشاهده و ویرایش</a></td>
                </tr>
            @empty
                <tr><td colspan="8" class="muted">کاربری پیدا نشد.</td></tr>
            @endforelse
        </tbody>
    </table>

    @include('admin.partials.pager', ['items' => $users])
@endsection
