@extends('admin.layout')

@section('title', 'صوتهای گروه')

@section('content')
    <h1>صوتهای گروه {{ $group->name }}</h1>

    @if(session('status'))
        <div class="ok">{{ session('status') }}</div>
    @endif

    @if($group->audio_limit || $group->audio_retention_days)
        <div class="note">
            @if($group->audio_limit)حداکثر {{ $group->audio_limit }} صوت در این گروه مجاز است. @endif
            @if($group->audio_retention_days)صوتها بعد از {{ $group->audio_retention_days }} روز حذف میشوند. @endif
        </div>
    @endif

    <form class="inline" method="POST" action="{{ route('admin.groups.audios.destroy-all', $group, false) }}"
          onsubmit="return confirm('همه صوتهای این گروه حذف شوند؟')">
        @csrf
        @method('DELETE')
        <button type="submit" class="danger">حذف همه صوتها</button>
    </form>

    <table>
        <thead>
            <tr>
                <th>فرستنده</th>
                <th>زمان</th>
                <th>حجم</th>
                <th>عملیات</th>
            </tr>
        </thead>
        <tbody>
            @forelse($audios as $audio)
                <tr>
                    <td>{{ optional($audio->member)->name ?: 'یک عضو' }}</td>
                    <td>{{ ($audio->sent_at ?: $audio->created_at)->format('Y-m-d H:i') }}</td>
                    <td>{{ number_format($audio->size / 1024, 1) }} KB</td>
                    <td>
                        <form class="inline" method="POST" action="{{ route('admin.groups.audios.destroy', [$group, $audio], false) }}"
                              onsubmit="return confirm('این صوت حذف شود؟')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="danger">حذف</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="muted">صدایی در این گروه وجود ندارد.</td></tr>
            @endforelse
        </tbody>
    </table>

    @include('admin.partials.pager', ['items' => $audios])

    <p><a href="{{ route('admin.groups', [], false) }}">بازگشت به گروهها</a></p>
@endsection
