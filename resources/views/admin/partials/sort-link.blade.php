@php
    // لینک مرتب‌سازی به‌صورت مسیر نسبی ساخته می‌شود تا هاست و پورت سرور داخلی در آن نیاید.
    $query = array_merge(request()->query(), [
        'sort' => $column,
        'dir' => ($sort === $column && $dir === 'asc') ? 'desc' : 'asc',
    ]);
@endphp
<th><a href="?{{ http_build_query($query) }}">{{ $label }}@if($sort === $column)&nbsp;{{ $dir === 'asc' ? '▲' : '▼' }}@endif</a></th>
