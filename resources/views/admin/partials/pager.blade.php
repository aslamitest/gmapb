@php
    $page = max(1, (int) request('page', 1));
    $base = request()->query();
@endphp
<div class="pager">
    @if($page > 1)
        <a href="?{{ http_build_query(array_merge($base, ['page' => $page - 1])) }}">قبلی</a>
    @endif
    <span class="muted">صفحه‌ی {{ $page }} از {{ $items->lastPage() }}</span>
    @if($items->hasMorePages())
        <a href="?{{ http_build_query(array_merge($base, ['page' => $page + 1])) }}">بعدی</a>
    @endif
</div>
