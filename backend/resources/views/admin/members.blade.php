@extends('admin.layout')

@section('title', $group ? 'اعضای گروه ' . $group->name : 'همه اعضا')

@section('content')
    <h1>
        @if($group)
            اعضای گروه «{{ $group->name }}»
            <a href="{{ route('admin.members', [], false) }}" style="font-size:.85rem">(همه اعضا)</a>
        @else
            همه اعضا
        @endif
    </h1>

    <table>
        <thead>
            <tr>
                @include('admin.partials.sort-link', ['column' => 'name', 'label' => 'نام عضو'])
                @include('admin.partials.sort-link', ['column' => 'group_name', 'label' => 'نام گروه'])
                @include('admin.partials.sort-link', ['column' => 'last_seen_at', 'label' => 'آخرین ارسال موقعیت'])
                <th>موقعیت</th>
                <th>عملیات</th>
            </tr>
        </thead>
        <tbody>
            @forelse($members as $member)
                <tr>
                    <td><span class="dot" style="background:{{ $member->color }}"></span> {{ $member->name }}</td>
                    <td><a href="{{ route('admin.members', ['group' => $member->group_id], false) }}">{{ $member->group_name }}</a></td>
                    <td>{{ $member->last_seen_at ? $member->last_seen_at->diffForHumans() : 'هنوز موقعیتی نفرستاده' }}</td>
                    <td class="muted">{{ $member->lat !== null ? number_format($member->lat, 4) . ' , ' . number_format($member->lng, 4) : '—' }}</td>
                    <td>
                        <details>
                            <summary>ویرایش و حذف</summary>

                            <form class="inline" method="POST" action="{{ route('admin.members.update', $member, false) }}">
                                @csrf
                                @method('PUT')
                                <label>نام<input type="text" name="name" value="{{ $member->name }}" required></label>
                                <button type="submit">ذخیره</button>
                            </form>

                            <form class="inline" method="POST" action="{{ route('admin.members.destroy', $member, false) }}">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="danger">حذف عضو</button>
                            </form>

                            @error('name.' . $member->id)
                                <div class="err">نام نمی‌تواند خالی باشد.</div>
                            @enderror
                        </details>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="muted">عضوی پیدا نشد.</td></tr>
            @endforelse
        </tbody>
    </table>

    @include('admin.partials.pager', ['items' => $members])
@endsection
