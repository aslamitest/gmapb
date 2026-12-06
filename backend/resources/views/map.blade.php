<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $group ? $group->name . ' — نقشه گروهی' : 'نقشه گروهی' }}</title>
    <link rel="stylesheet" href="/vendor/leaflet/leaflet.css">
    <style>
        html, body { margin:0; height:100%; font-family:system-ui, sans-serif; }
        #map { position:absolute; top:0; bottom:0; left:0; right:0; }
        #menu-btn { position:fixed; bottom:24px; right:16px; z-index:1100; width:56px; height:56px; border-radius:50%;
                    background:radial-gradient(circle at 30% 25%, #1e293b 0%, #0f172a 75%); border:1px solid #475569;
                    color:#e2e8f0; cursor:pointer; display:flex; align-items:center; justify-content:center;
                    box-shadow:0 6px 18px rgba(0,0,0,.55), inset 0 1px 0 rgba(255,255,255,.08); }
        #menu-btn:hover { filter:brightness(1.15); }
        #menu-btn .bars { display:flex; flex-direction:column; gap:4px; }
        #menu-btn .bars span { display:block; width:22px; height:2px; background:currentColor; border-radius:2px; }
        #quick-play { position:fixed; bottom:90px; right:19px; z-index:1100; width:42px; height:42px; border-radius:50%;
                      background:#ef4444; color:#fff; border:0; cursor:pointer; font-size:16px;
                      display:flex; align-items:center; justify-content:center;
                      box-shadow:0 4px 14px rgba(0,0,0,.45); }
        #quick-play:disabled { opacity:.45; cursor:default; }
        #quick-play:not(:disabled):active { background:#dc2626; }
        #drawer-backdrop { position:fixed; inset:0; z-index:1150; background:rgba(0,0,0,.45);
                           opacity:0; visibility:hidden; transition:opacity .25s ease, visibility .25s ease; }
        #drawer-backdrop.show { opacity:1; visibility:visible; }
        #drawer { position:fixed; top:0; right:0; bottom:0; width:min(92vw, 360px); box-sizing:border-box; z-index:1200;
                  background:#0f172a; border-left:1px solid #334155; color:#e2e8f0; padding:1rem;
                  display:flex; flex-direction:column; gap:1rem; overflow-y:auto;
                  transform:translateX(100%); transition:transform .25s ease; }
        #drawer.open { transform:translateX(0); }
        .drawer-head { display:flex; align-items:center; gap:.5rem; }
        .drawer-head b { flex:1; min-width:0; font-size:1.05rem; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
        #drawer-close { background:transparent; border:1px solid #334155; color:#cbd5e1; border-radius:8px;
                        cursor:pointer; padding:.25rem .55rem; font-size:1rem; font-family:inherit; }
        .drawer-info { display:flex; flex-direction:column; gap:.35rem; font-size:.85rem; color:#cbd5e1; }
        .drawer-info .pill { background:#1e293b; border:1px solid #334155; border-radius:999px;
                             padding:.25rem .7rem; font-size:.85rem; width:max-content; }
        .drawer-exit { background:#7f1d1d; color:#fff; border:0; border-radius:8px; padding:.5rem .9rem;
                       cursor:pointer; font-size:.9rem; font-family:inherit; width:100%; }
        .drawer-title { margin:0; font-size:.85rem; color:#94a3b8; font-weight:600; }
        .history-date { text-align:right; background:#1e293b; color:#e2e8f0; border:1px solid #334155;
                        border-radius:8px; padding:.45rem .6rem; cursor:pointer; font-family:inherit;
                        font-size:.82rem; }
        .history-date:hover { background:#334155; }
        .modal-actions { display:flex; gap:6px; margin-top:.8rem; }
        .modal-actions button { flex:1; background:#1e293b; color:#e2e8f0; border:1px solid #334155;
                             border-radius:8px; padding:.5rem .4rem; cursor:pointer;
                             font-size:.8rem; font-family:inherit; }
        .modal-actions button.primary { background:#2563eb; border-color:#2563eb; color:#fff; }
        #exit-backdrop { position:fixed; inset:0; z-index:1600; background:rgba(0,0,0,.6);
                         opacity:0; visibility:hidden; transition:opacity .2s ease, visibility .2s ease; }
        #exit-backdrop.show { opacity:1; visibility:visible; }
        #exit-modal { position:fixed; top:50%; left:50%; z-index:1650; width:min(92vw, 340px); box-sizing:border-box;
                      transform:translate(-50%,-50%) scale(.96); opacity:0; visibility:hidden;
                      background:#1e293b; border:1px solid #475569; border-radius:16px; padding:1rem;
                      color:#e2e8f0; box-shadow:0 12px 40px rgba(0,0,0,.6); text-align:center;
                      transition:transform .2s ease, opacity .2s ease, visibility .2s ease; }
        #exit-modal.show { transform:translate(-50%,-50%) scale(1); opacity:1; visibility:visible; }
        #exit-modal h3 { margin:.2rem 0 .4rem; font-size:1.05rem; }
        #exit-modal p { margin:.3rem 0; font-size:.85rem; color:#94a3b8; }
        #status { position:fixed; bottom:10px; left:10px; z-index:1000; background:rgba(15,23,42,.85); color:#cbd5e1;
                  padding:.35rem .7rem; border-radius:8px; font-size:.8rem; }
        /* «موقعیت من»: نقشه را روی موقعیت کاربر قفل می‌کند. پایینِ چپ، زیر چیپ وضعیت. */
        #follow { display:flex; align-items:center; gap:.45rem; width:100%; box-sizing:border-box;
                  background:#1e293b; border:1px solid #475569; border-radius:999px; padding:.55rem .8rem;
                  color:#e2e8f0; font-family:inherit; font-size:.85rem; cursor:pointer; }
        #follow .ic { width:11px; height:11px; border-radius:50%; border:2px solid #94a3b8; flex:none; }
        #follow.on { background:#2563eb; border-color:#2563eb; color:#fff; }
        #follow.on .ic { background:#fff; border-color:#fff; }
        /* فهرست اعضا: پایینِ راست نقشه، نام هر عضو با دایره‌ی هم‌رنگ دایره‌اش روی نقشه */
        #legend { width:100%; box-sizing:border-box; background:#1e293b; border:1px solid #475569; border-radius:12px;
                  padding:.5rem .65rem; color:#fff; font-size:.85rem; }
        #legend .row { display:flex; align-items:center; gap:8px; padding:3px 0; }
        #legend .dot { width:12px; height:12px; border-radius:50%; flex:none; }
        #legend .row span:nth-child(2) { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
        #legend .meta { margin-inline-start:auto; color:#94a3b8; font-size:.72rem; white-space:nowrap; }
        #legend .meta.off { color:#fca5a5; }
        /* علامت صوت آماده پخش در فهرست اعضا */
        #legend .row .vmark { flex:none; width:18px; height:18px; border-radius:50%; background:#ef4444;
                              display:flex; align-items:center; justify-content:center; font-size:11px; color:#fff; }
        /* پنل مسیر: بالایِ راست، همان استایل پنل اعضا؛ سرآیند آن یک دکمه‌ی باز/بسته است */
        #side-panels { display:flex; flex-direction:column; gap:8px; }
        #route { width:100%; box-sizing:border-box;
                 background:#1e293b; border:1px solid #475569; border-radius:12px;
                 color:#fff; font-size:.85rem; overflow:hidden; }
        #route-toggle { display:flex; align-items:center; gap:.4rem; width:100%; box-sizing:border-box;
                        padding:.5rem .65rem; background:transparent; border:0; color:#fff;
                        font-family:inherit; font-size:.85rem; cursor:pointer; text-align:start; }
        #route-toggle .ttl { font-weight:600; flex:none; }
        #route-toggle .rsum { color:#94a3b8; font-size:.72rem; min-width:0; overflow:hidden; text-overflow:ellipsis;
                              white-space:nowrap; margin-inline-start:auto; }
        #route-toggle .caret { flex:none; width:7px; height:7px; border-right:2px solid #94a3b8;
                               border-bottom:2px solid #94a3b8; transform:rotate(45deg);
                               transition:transform .15s ease; margin-inline-start:.2rem; }
        #route .btns { display:flex; gap:6px; margin-bottom:.4rem; }
        #route .btns button { flex:1; background:#1e293b; color:#e2e8f0; border:1px solid #334155; border-radius:8px;
                        padding:.4rem .3rem; cursor:pointer; font-size:.76rem; font-family:inherit; }
        #route .btns button.on { background:#2563eb; border-color:#2563eb; color:#fff; }
        #route .btns button.primary { background:#2563eb; border-color:#2563eb; color:#fff; }
        #route .btns button:disabled { opacity:.45; cursor:default; }
        #route .mut { color:#94a3b8; font-size:.76rem; margin-bottom:.4rem; line-height:1.5; }
        #route-body { padding:0 .65rem .5rem; }
        /* بسته: فقط سرآیند می‌ماند و خلاصه‌ی مسیر در همان نوار نمایش داده می‌شود. */
        #route.collapsed { width:auto; max-width:70vw; }
        #route.collapsed #route-body { display:none; }
        #route.collapsed #route-toggle { padding:.45rem .6rem; }
        #route.collapsed .rsum { display:inline; }
        #route:not(.collapsed) .rsum { display:none; }
        #route:not(.collapsed) #route-toggle .caret { margin-inline-start:auto; }
        #route.collapsed #route-toggle .caret { transform:rotate(-135deg); }
        #streets { margin-top:.3rem; max-height:26vh; overflow:auto; }
        #streets .strow { display:flex; gap:6px; align-items:baseline; padding:2px 0; font-size:.78rem; }
        #streets .strow .nm { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
        #streets .strow .ds { margin-inline-start:auto; color:#94a3b8; font-size:.72rem; white-space:nowrap; }
        /* پنل صداهای ارسالی گروه: بالای راست، زیر مسیر گروه */
        #voice-panel { width:100%; box-sizing:border-box;
                       background:#1e293b; border:1px solid #475569; border-radius:12px;
                       color:#fff; font-size:.85rem; overflow:hidden; }
        .voice-head { display:flex; align-items:center; gap:.25rem; box-sizing:border-box; }
        #voice-panel-toggle { display:flex; align-items:center; gap:.4rem; flex:1; min-width:0; box-sizing:border-box;
                              padding:.5rem .65rem; background:transparent; border:0; color:#fff;
                              font-family:inherit; font-size:.85rem; cursor:pointer; text-align:start; }
        #voice-autoplay { flex:none; border:1px solid #475569; background:#1e293b; color:#94a3b8;
                          border-radius:999px; padding:.25rem .5rem; font-size:.7rem; font-family:inherit;
                          cursor:pointer; white-space:nowrap; }
        #voice-autoplay[data-mode="auto"] { background:#166534; border-color:#22c55e; color:#fff; }
        #voice-autoplay[data-mode="alert"] { background:#92400e; border-color:#f59e0b; color:#fff; }
        #voice-autoplay[data-mode="silent"] { background:#1e293b; border-color:#475569; color:#94a3b8; }
        #voice-latest-play { flex:none; width:26px; height:26px; border-radius:50%; background:#ef4444;
                             color:#fff; border:0; cursor:pointer; font-size:12px; display:flex;
                             align-items:center; justify-content:center; margin-inline-end:.4rem; }
        #voice-latest-play:disabled { opacity:.45; cursor:default; }
        #voice-latest-play:not(:disabled):active { background:#dc2626; }
        #voice-panel-toggle .ttl { font-weight:600; flex:none; }
        #voice-panel-toggle .count { color:#94a3b8; font-size:.72rem; min-width:0; overflow:hidden; text-overflow:ellipsis; margin-inline-start:auto; }
        #voice-panel-toggle .caret { flex:none; width:7px; height:7px; border-right:2px solid #94a3b8;
                                     border-bottom:2px solid #94a3b8; transform:rotate(45deg);
                                     transition:transform .15s ease; margin-inline-start:.2rem; }
        #voice-panel.collapsed #voice-list { display:none; }
        #voice-panel.collapsed #voice-panel-toggle .caret { transform:rotate(-135deg); }
        #voice-list { padding:0 .65rem .5rem; }
        #voice-empty { color:#94a3b8; font-size:.76rem; margin-bottom:.4rem; line-height:1.5; }
        #voice-items .vrow { display:flex; align-items:flex-start; gap:6px; padding:.45rem .4rem;
                             border-bottom:1px solid #334155; cursor:pointer; transition:background .15s ease; }
        #voice-items .vrow:hover { background:#1e293b; }
        #voice-items .vrow:last-child { border-bottom:none; }
        #voice-items .vmeta { flex:1; }
        #voice-items .vname { font-weight:600; color:#e2e8f0; font-size:.82rem; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
        #voice-items .vtime { color:#94a3b8; font-size:.72rem; white-space:nowrap; }
        #voice-items .vplay { flex:none; width:28px; height:28px; border-radius:50%; background:#ef4444;
                              color:#fff; border:none; cursor:pointer; font-size:14px; display:flex;
                              align-items:center; justify-content:center; }
        #voice-items .vplay:active { background:#dc2626; }
        #voice-items .vdel { flex:none; width:26px; height:26px; border-radius:50%; background:#334155;
                             color:#cbd5e1; border:0; cursor:pointer; font-size:13px; display:flex;
                             align-items:center; justify-content:center; }
        #voice-items .vdel:hover { background:#7f1d1d; color:#fff; }
        #voice-items .vdel:disabled { opacity:.45; cursor:default; }
/* دکمه قطب نما: بالا سمت چپ نقشه، کمی به راسترفته تا از روی دکمه‌های زوم نقشه نگذارد. */
        #north { position:fixed; top:14px; left:64px; z-index:1000; display:flex; align-items:center; justify-content:center;
                  background:radial-gradient(circle at 30% 25%, #1e293b 0%, #0f172a 75%); border:1px solid #475569;
                  border-radius:999px; width:56px; height:56px; cursor:pointer; color:#e2e8f0;
                  box-shadow:0 6px 18px rgba(0,0,0,.55), inset 0 1px 0 rgba(255,255,255,.08); }
        #north .ic { width:44px; height:44px; position:relative; }
        /* حلقه بیرونی قطب نما با نشانه‌های درجه‌بندی */
        #north .ic::before { content:''; position:absolute; inset:0; border:2px solid #64748b; border-radius:50%;
                              box-shadow:inset 0 0 0 1px rgba(0,0,0,.35); background:radial-gradient(circle at 50% 50%, rgba(15,23,42,.4), rgba(15,23,42,0)); }
        /* نشانه‌های درجه‌بندی (تیک‌های ریز) */
        #north .ic::after { content:''; position:absolute; inset:5px; border-radius:50%;
                              background:repeating-conic-gradient(from 0deg, transparent 0 3deg, rgba(148,163,184,.35) 3deg 4deg);
                              -webkit-mask:radial-gradient(circle, transparent 55%, #000 56%);
                                      mask:radial-gradient(circle, transparent 55%, #000 56%); }
        /* حروف جهت‌های فرعی */
        #north .ic .card { position:absolute; font-size:9px; font-weight:700; color:#94a3b8; opacity:.85; user-select:none; }
        #north .ic .card.e { top:50%; right:4px; transform:translateY(-50%); }
        #north .ic .card.s { bottom:4px; left:50%; transform:translateX(-50%); }
        #north .ic .card.w { top:50%; left:4px; transform:translateY(-50%); }
        #north .ic .needle { position:absolute; top:50%; left:50%; width:28px; height:32px; margin-left:-14px; margin-top:-16px;
                              background:#fff; border-radius:0; transition:none; will-change:transform; transform-origin:center center;
                              -webkit-clip-path:polygon(50% 0%, 0% 100%, 50% 62%, 100% 100%);
                                      clip-path:polygon(50% 0%, 0% 100%, 50% 62%, 100% 100%);
                              filter:drop-shadow(0 1px 2px rgba(0,0,0,.45)); }
        /* حرف N در بالای سوزن */
        #north .ic .nmark { position:absolute; top:3px; left:50%; transform:translateX(-50%); font-size:12px; font-weight:800;
                              color:#ff3b3b; text-shadow:0 1px 2px rgba(0,0,0,.6); letter-spacing:.5px; }
        #north.on { background:radial-gradient(circle at 30% 25%, #1d4ed8 0%, #1e3a8a 75%); border-color:#60a5fa; color:#fff; }
        #north.on .ic::before { border-color:#fff; }
        #north.on .ic .nmark { color:#fff; }
        #mic-btn { position:fixed; bottom:24px; left:50%; z-index:1000; display:flex; align-items:center; justify-content:center;
                  transform:translateX(-50%); background:radial-gradient(circle at 30% 25%, #1e293b 0%, #0f172a 75%); border:1px solid #475569;
                  border-radius:999px; width:56px; height:56px; cursor:pointer; color:#e2e8f0;
                  box-shadow:0 6px 18px rgba(0,0,0,.55), inset 0 1px 0 rgba(255,255,255,.08);
                  touch-action:none; user-select:none; -webkit-user-select:none;
                  transition:transform .15s ease, background .15s ease, box-shadow .15s ease; }
        #mic-btn .ic { width:22px; height:22px; display:flex; align-items:center; justify-content:center; }
        #mic-btn:hover { filter:brightness(1.15); }
        #mic-btn.on { background:#dc2626; border-color:#ef4444; box-shadow:0 0 0 6px rgba(239,68,68,.3);
                      transform:translateX(-50%) scale(2.5); z-index:1300; }
        /* نوتیفیکیشن صوت جدید */
        #voice-toast { position:fixed; bottom:110px; left:50%; z-index:2000; transform:translateX(-50%) translateY(120px);
                      visibility:hidden; display:flex; align-items:center; gap:.5rem; background:#1f2937; border:1px solid #374151;
                      border-radius:10px; color:#fff; font-size:.85rem; padding:.55rem .8rem; box-shadow:0 8px 24px rgba(0,0,0,.5);
                      transition:transform .25s ease, visibility .25s ease, opacity .25s ease; opacity:0; }
        #voice-toast.show { transform:translateX(-50%) translateY(0); visibility:visible; opacity:1; }
        #voice-toast-msg { flex:1; }
        #voice-toast-play { background:#ef4444; border:none; color:#fff; border-radius:6px; padding:.2rem .7rem; font-size:.8rem; cursor:pointer; }
        #voice-toast-dismiss { background:transparent; border:none; color:#9ca3af; font-size:1.2rem; line-height:1; cursor:pointer; padding:0 .2rem; }
        #voice-toast-play:hover { background:#dc2626; }
    </style>
    @include("partials.pwa-head")
</head>
<body>
<div id="map"></div>
<button type="button" id="menu-btn" aria-expanded="false" aria-controls="drawer" title="منو">
    <span class="bars" aria-hidden="true"><span></span><span></span><span></span></span>
</button>
<button type="button" id="quick-play" title="پخش آخرین صوت" aria-label="پخش آخرین صوت" disabled @if(!$canUseGroupFeatures) style="display:none" @endif>▶</button>
<div id="drawer-backdrop"></div>
<aside id="drawer" aria-hidden="true">
    <div class="drawer-head">
        <b>{{ $group ? $group->name : 'نقشه' }}</b>
        <button type="button" id="drawer-close" aria-label="بستن منو">✕</button>
    </div>

    @if($user)
        <form method="POST" action="{{ route('logout', [], false) }}" style="margin:0" onsubmit="return confirm('از حساب خود خارج شوید؟')">@csrf<button type="submit" class="drawer-exit">خروج از حساب</button></form>
        <div class="drawer-info">
            <span>شما: {{ $user->name }} @if($user->phone) ({{ $user->phone }}) @endif</span>
            @if($group)<span class="pill">تعداد اعضا: <span id="count">0</span></span><span class="pill">کد تایید: {{ $group->code }}</span>@endif
        </div>
        @if(session('status'))<div style="color:#86efac;font-size:.85rem">{{ session('status') }}</div>@endif
        @if($errors->any())<div style="color:#f87171;font-size:.85rem">{{ $errors->first() }}</div>@endif
    @endif

    @if(!$user)
        <a class="btn primary" href="{{ route('login.form', [], false) }}" style="display:block;padding:.7rem .9rem;border-radius:10px;background:#2563eb;color:#fff;text-decoration:none;text-align:center">ورود</a>
    @else
        @if(!$group)
            <div class="drawer-info"><span class="pill">هنوز عضو گروه فعالی نیستید. موقعیت خود را میبینید.</span></div>
            <a class="btn primary" href="{{ route('groups.create.form', [], false) }}" style="display:block;padding:.7rem .9rem;border-radius:10px;background:#2563eb;color:#fff;text-decoration:none;text-align:center">ایجاد گروه</a>
        @endif

        <section style="margin-top:.6rem">
            <h3 class="drawer-title">ذخیره موقعیت من</h3>
            <form method="POST" action="{{ route('location-history.toggle', [], false) }}" style="margin:.45rem 0 0">
                @csrf
                <button type="submit" style="width:100%;padding:.55rem .6rem;border-radius:8px;border:1px solid {{ $historyEnabled ? '#7f1d1d' : '#2563eb' }};background:{{ $historyEnabled ? '#7f1d1d' : '#2563eb' }};color:#fff;cursor:pointer;font-family:inherit;font-size:.85rem">
                    {{ $historyEnabled ? 'غیرفعال کردن ذخیره موقعیت' : 'فعال کردن ذخیره موقعیت' }}
                </button>
            </form>
            <div style="font-size:.78rem;color:#94a3b8;margin-top:.35rem">
                @if($historyEnabled)
                    فعال است؛ موقعیت جدید فقط اگر بیش از <span id="history-min-label">{{ $historyMinDistance }}</span> متر از قبلی فاصله داشته باشد ذخیره می‌شود.
                @else
                    با فعال کردن، موقعیت‌ها همراه تاریخ و ساعت روی سرور ذخیره می‌شوند.
                @endif
            </div>
        </section>

        <section style="margin-top:.6rem">
            <h3 class="drawer-title">تاریخچه موقعیت‌ها</h3>
            <div id="history-dates" style="display:flex;flex-direction:column;gap:.35rem;margin-top:.45rem">
                <div class="mut" style="font-size:.8rem;color:#94a3b8">در حال بارگذاری…</div>
            </div>
            <div id="history-info" style="font-size:.78rem;color:#cbd5e1;margin-top:.35rem"></div>
            <button type="button" id="history-clear" style="display:none;margin-top:.35rem;width:100%;padding:.45rem;border-radius:8px;border:1px solid #475569;background:#1e293b;color:#e2e8f0;cursor:pointer;font-family:inherit;font-size:.8rem">پاک کردن مسیر تاریخچه</button>
        </section>

        @if(isset($invitations) && $invitations->count())
            <section>
                <h3 class="drawer-title">دعوت به گروه</h3>
                @foreach($invitations as $inv)
                    <div style="background:#1e293b;border:1px solid #334155;border-radius:10px;padding:.6rem;margin-top:.5rem">
                        <div>{{ optional($inv->group)->name }}</div>
                        <div style="color:#94a3b8;font-size:.8rem">دعوت از: {{ optional($inv->invitedBy)->name }}</div>
                        <div style="display:flex;gap:.4rem;margin-top:.5rem">
                            <form method="POST" action="{{ route('groups.invites.accept', $inv, false) }}" style="flex:1">@csrf<button type="submit" style="width:100%;padding:.45rem;border:0;border-radius:8px;background:#2563eb;color:#fff;cursor:pointer">تایید</button></form>
                            <form method="POST" action="{{ route('groups.invites.reject', $inv, false) }}" style="flex:1">@csrf<button type="submit" style="width:100%;padding:.45rem;border:1px solid #475569;border-radius:8px;background:#1e293b;color:#fff;cursor:pointer">رد</button></form>
                        </div>
                    </div>
                @endforeach
            </section>
        @endif

        @if($canUseGroupFeatures && $group)
            <a href="{{ route('groups.members', $group, false) }}" style="display:block;padding:.7rem .9rem;border-radius:10px;background:#1e293b;border:1px solid #334155;color:#fff;text-decoration:none;text-align:center">اعضای گروه</a>
            @if(!$isOwner)
                <form method="POST" action="{{ route('groups.leave', $group, false) }}" style="margin:0" onsubmit="return confirm('از گروه خارج شوید؟')">
                    @csrf
                    <button type="submit" class="drawer-exit">خروج از گروه</button>
                </form>
            @endif
        @endif
        <div id="side-panels" @if(!($canUseGroupFeatures && $group)) style="display:none" @endif>
            <div id="route" class="{{ $isOwner ? '' : 'collapsed' }}">
                <button type="button" id="route-toggle" aria-expanded="{{ $isOwner ? 'true' : 'false' }}" aria-controls="route-body">
                    <span class="ttl">مسیر گروه</span><span class="rsum" id="route-sum"></span><span class="caret" aria-hidden="true"></span>
                </button>
                <div id="route-body">
                    <div class="btns" @if(!$isOwner) style="display:none" @endif>
                        <button type="button" id="pick-origin">مبدأ</button>
                        <button type="button" id="pick-dest">مقصد</button>
                        <button type="button" id="pick-waypoint">نقطهٔ میانی</button>
                    </div>
                    <div class="btns" @if(!$isOwner) style="display:none" @endif>
                        <button type="button" id="use-my-pos">از موقعیت من</button>
                        <button type="button" id="reset-pending">پاک کردن انتخاب</button>
                    </div>
                    <div class="mut" id="pending-info" @if(!$isOwner) style="display:none" @endif>برای شروع، «مبدأ» را بزنید و روی نقشه کلیک کنید.</div>
                    <div class="btns" @if(!$isOwner) style="display:none" @endif>
                        <button type="button" id="save-route" class="primary">ثبت مسیر</button>
                        <button type="button" id="clear-route">حذف مسیر گروه</button>
                    </div>
                    <div class="mut" id="routeinfo">هنوز مسیری ثبت نشده است.</div>
                    <div class="btns">
                        <button type="button" id="toggle-onroute">اعضا روی مسیر</button>
                        <button type="button" id="show-streets" @if(!$isOwner) style="display:none" @endif>خیابان‌های مسیر</button>
                    </div>
                    <div id="streets"></div>
                </div>
            </div>
            <div id="voice-panel" class="collapsed">
                <div class="voice-head">
                    <button type="button" id="voice-panel-toggle" aria-expanded="false" aria-controls="voice-list">
                        <span class="ttl">صداهای ارسالی</span><span class="count" id="voice-count">۰</span><span class="caret" aria-hidden="true"></span>
                    </button>
                    <button type="button" id="voice-autoplay" data-mode="auto" title="حالت پخش صوت: خودکار — برای تغییر کلیک کنید">خودکار</button>
                    <button type="button" id="voice-latest-play" title="پخش آخرین صوت" aria-label="پخش آخرین صوت" disabled>▶</button>
                </div>
                <div id="voice-list"><div class="mut" id="voice-empty">هنوز صدایی ارسال نشده است.</div><div id="voice-items"></div></div>
            </div>
        </div>
        <section @if(!($canUseGroupFeatures && $group)) style="display:none" @endif><h3 class="drawer-title">لیست اعضای گروه</h3><div id="legend"></div></section>
    @endif

    <section>
        <h3 class="drawer-title">موقعیت من</h3>
        <button type="button" id="follow" aria-pressed="false"><span class="ic" aria-hidden="true"></span><span class="lb"> موقعیت من</span></button>
    </section>
</aside>
<div id="status">در حال انتظار برای موقعیت مکانی…</div>
<button type="button" id="north" aria-pressed="false" title="اصلاح زاویه نقشه">
    <span class="ic" aria-hidden="true">
        <span class="card e" aria-hidden="true">E</span>
        <span class="card s" aria-hidden="true">S</span>
        <span class="card w" aria-hidden="true">W</span>
        <span class="needle"></span>
        <span class="nmark">N</span>
    </span>
</button>
<button type="button" id="mic-btn" title="صوت" aria-label="صوت" @if(!$canUseGroupFeatures) style="display:none" @endif>
    <span class="ic" aria-hidden="true">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" width="22" height="22">
            <path d="M12 14a3 3 0 0 0 3-3V5a3 3 0 0 0-6 0v6a3 3 0 0 0 3 3z"/>
            <path d="M19 11a1 1 0 0 0-2 0 5 5 0 0 1-10 0 1 1 0 0 0-2 0 7 7 0 0 0 6 6.93V20H8a1 1 0 1 0 0 2h8a1 1 0 1 0 0-2h-3v-2.07A7 7 0 0 0 19 11z"/>
        </svg>
    </span>
</button>

<form id="exit-form" method="POST" action="{{ route('exit', [], false) }}" hidden>@csrf</form>

    <div id="voice-toast" class="voice-toast" role="alert" aria-live="polite" style="visibility:hidden; opacity:0;">
        <span class="voice-toast-msg" id="voice-toast-msg">صوت جدید</span>
        <button id="voice-toast-play" class="voice-toast-btn">پخش</button>
        <button id="voice-toast-dismiss" class="voice-toast-dismiss">✕</button>
    </div>

<div id="exit-backdrop"></div>
<div id="exit-modal" role="dialog" aria-modal="true" aria-labelledby="exit-title" aria-hidden="true">
    <h3 id="exit-title">بستن برنامه</h3>
    <p>بستن برنامه شما را از گروه خارج نمیکند.</p>
    <div class="modal-actions">
        <button type="button" id="exit-close">بستن</button>
        <button type="button" id="exit-minimize">مینیمایز</button>
        <button type="button" id="exit-cancel">لغو</button>
    </div>
</div>

<script src="/vendor/leaflet/leaflet.js"></script>
@php
    $trackingConfig = ($group && $member) ? [
        'group_id' => $group->id,
        'member_id' => $member->id,
        'token' => $member->token,
        'url' => url(route('api.group.location', $group, false)),
        'history_url' => url(route('location-history.points.api', [], false)),
        'history_token' => $historyToken ?? null,
        'history_enabled' => (bool) ($historyEnabled ?? false),
        'sync_interval' => max(5, (int) ($syncInterval ?? 10)),
    ] : (($user && ($historyToken ?? null)) ? [
        'group_id' => 0,
        'member_id' => 0,
        'token' => '',
        'url' => '',
        'history_url' => url(route('location-history.points.api', [], false)),
        'history_token' => $historyToken,
        'history_enabled' => (bool) ($historyEnabled ?? false),
        'sync_interval' => max(5, (int) ($syncInterval ?? 10)),
    ] : null);
@endphp
<script>
    const SYNC_URL = @json($group ? route('group.sync', $group, false) : null);
    const ROUTE_STORE_URL = @json($group ? route('group.route.store', $group, false) : null);
    const ROUTE_GEOM_URL = @json($group ? route('group.route.geometry', $group, false) : null);
    const ROUTE_STREETS_URL = @json($group ? route('group.route.streets', $group, false) : null);
    const ROUTE_CLEAR_URL = @json($group ? route('group.route.clear', $group, false) : null);
    const HISTORY_STORE_URL = @json(route('location-history.points', [], false));
    const HISTORY_DATES_URL = @json(route('location-history.dates', [], false));
    const HISTORY_ROUTE_URL = @json(route('location-history.route', [], false));
    const HISTORY_ENABLED = @json((bool)($historyEnabled ?? false));
    const HISTORY_MIN_DISTANCE = @json((int)($historyMinDistance ?? 10));
    const SYNC_INTERVAL_MS = @json(max(5, (int)($syncInterval ?? 10)) * 1000);
    const AUDIO_INDEX_URL = @json($group ? route('group.audio.index', $group, false) : null);
    const AUDIO_UPLOAD_URL = @json($group ? route('group.audio.upload', $group, false) : null);
    const SELF_ID = @json($member ? $member->id : null);
    const CSRF = document.querySelector('#exit-form input[name="_token"]').value;
    const IS_AUTH = @json((bool)($user ?? null));
    const HAS_GROUP = @json((bool)($group ?? null));
    const CAN_GROUP = @json((bool)($canUseGroupFeatures ?? false));
    const IS_OWNER = @json((bool)($isOwner ?? false));
    if (window.GmapNative && typeof window.GmapNative.setTrackingConfig === 'function') {
        try {
            window.GmapNative.setTrackingConfig(JSON.stringify(@json($trackingConfig)));
        } catch (_) {}
    }
    const MENU_BTN = document.getElementById('menu-btn');
    const DRAWER = document.getElementById('drawer');
    const DRAWER_BACKDROP = document.getElementById('drawer-backdrop');
    const DRAWER_CLOSE = document.getElementById('drawer-close');
    const overlayHistory = [];
    let suppressOverlayHistoryBack = false;
    let selfOverlayHistoryBack = false;
    let rootHistoryActive = false;
    function pushRootHistory() {
        rootHistoryActive = true;
        try { history.pushState({ gmapRoot: true }, ''); } catch (_) {}
    }
    function pushOverlayHistory(kind) {
        overlayHistory.push(kind);
        try { history.pushState({ gmapOverlay: kind }, ''); } catch (_) {}
    }
    function popOverlayHistory() {
        if (!overlayHistory.length || suppressOverlayHistoryBack) return;
        overlayHistory.pop();
        selfOverlayHistoryBack = true;
        try { history.back(); } catch (_) { selfOverlayHistoryBack = false; }
    }
    window.addEventListener('popstate', function () {
        if (selfOverlayHistoryBack) {
            selfOverlayHistoryBack = false;
            return;
        }
        if (overlayHistory.length) {
            const kind = overlayHistory.pop();
            suppressOverlayHistoryBack = true;
            if (kind === 'drawer') setDrawer(false);
            suppressOverlayHistoryBack = false;
            return;
        }
        if (rootHistoryActive) {
            pushRootHistory();
            setExitDialog(true);
        }
    });
    pushRootHistory();
    function setDrawer(open) {
        if (DRAWER.classList.contains('open') === open) return;
        DRAWER.classList.toggle('open', open);
        DRAWER_BACKDROP.classList.toggle('show', open);
        MENU_BTN.setAttribute('aria-expanded', open ? 'true' : 'false');
        DRAWER.setAttribute('aria-hidden', open ? 'false' : 'true');
        if (open) pushOverlayHistory('drawer');
        else popOverlayHistory();
    }
    MENU_BTN.addEventListener('click', () => setDrawer(!DRAWER.classList.contains('open')));
    DRAWER_CLOSE.addEventListener('click', () => setDrawer(false));
    DRAWER_BACKDROP.addEventListener('click', () => setDrawer(false));

    const EXIT_BACKDROP = document.getElementById('exit-backdrop');
    const EXIT_MODAL = document.getElementById('exit-modal');
    let exitDialogOpen = false;
    function setExitDialog(open) {
        exitDialogOpen = open;
        EXIT_BACKDROP.classList.toggle('show', open);
        EXIT_MODAL.classList.toggle('show', open);
        EXIT_MODAL.setAttribute('aria-hidden', open ? 'false' : 'true');
    }
    EXIT_BACKDROP.addEventListener('click', () => setExitDialog(false));
    document.getElementById('exit-cancel').addEventListener('click', () => setExitDialog(false));
    document.getElementById('exit-minimize').addEventListener('click', () => {
        setExitDialog(false);
        const bridge = window.GmapNative;
        if (bridge && typeof bridge.minimizeApp === 'function') {
            try { bridge.minimizeApp(); } catch (_) {}
        }
    });
    document.getElementById('exit-close').addEventListener('click', () => {
        setExitDialog(false);
        const bridge = window.GmapNative;
        if (bridge && typeof bridge.closeApp === 'function') {
            try { bridge.closeApp(); } catch (_) {}
            return;
        }
        rootHistoryActive = false;
        try { history.go(-2); } catch (_) { window.close(); }
    });

    window.gmapHandleBack = function () {
        if (DRAWER.classList.contains('open')) {
            setDrawer(false);
            return true;
        }
        if (exitDialogOpen) {
            setExitDialog(false);
            return true;
        }
        setExitDialog(true);
        return true;
    };
    document.addEventListener('keydown', (e) => {
        if (e.key !== 'Escape') return;
        if (exitDialogOpen) setExitDialog(false);
        else setDrawer(false);
    });

    const STATUS = document.getElementById('status');
    const COUNT = document.getElementById('count');
    const LEGEND = document.getElementById('legend');
    const PENDING_INFO = document.getElementById('pending-info');
    const ROUTE_INFO = document.getElementById('routeinfo');
    const ROUTE_SUM = document.getElementById('route-sum');
    const ROUTE_PANEL = document.getElementById('route');
    const VOICE_ALL_URL = @json($group ? route('group.audio.all', $group, false) : null);
    const MY_MEMBER_ID = @json($member ? $member->id : null);
    const VOICE_PANEL = document.getElementById('voice-panel');
    const VOICE_TOGGLE = document.getElementById('voice-panel-toggle');
    const VOICE_COUNT = document.getElementById('voice-count');
    const VOICE_LIST = document.getElementById('voice-list');
    const VOICE_ITEMS = document.getElementById('voice-items');
    const VOICE_EMPTY = document.getElementById('voice-empty');
    const LATEST_PLAY = document.getElementById('voice-latest-play');
    const QUICK_PLAY = document.getElementById('quick-play');
    const AUTOPLAY_BTN = document.getElementById('voice-autoplay');
    const AUTOPLAY_KEY = 'gmap.audioauto.' + @json($group ? $group->id : 0);
    const AUDIO_MODE_KEY = 'gmap.audiomode.' + @json($group ? $group->id : 0);
    let voiceCollapsed = true;
    let latestAudio = null;
    let currentAudio = null;
    let currentId = null;
    let audioQueue = [];
    let queuePlaying = false;
    let playbackToken = 0;
    const activeAudioIds = new Set();
    const heardAudioIds = new Set();

    function audioKey(msg) {
        if (!msg) return '';
        return msg.id != null ? 'id:' + msg.id : 'url:' + (msg.url || '');
    }
    function rememberAudio(msg) {
        if (msg && msg.id != null) heardAudioIds.add(msg.id);
    }

    function stopCurrentAudio() {
        playbackToken++;
        const audio = currentAudio;
        currentAudio = null;
        currentId = null;
        if (audio) {
            audio.pause();
            try { audio.removeAttribute('src'); audio.load(); } catch (_) {}
        }
    }

    function playNextQueued() {
        const msg = audioQueue.shift();
        if (!msg) {
            queuePlaying = false;
            currentAudio = null;
            currentId = null;
            return;
        }
        queuePlaying = true;
        stopCurrentAudio();
        const token = playbackToken;
        let advanced = false;
        const advance = function () {
            if (advanced || token !== playbackToken) return;
            advanced = true;
            activeAudioIds.delete(audioKey(msg));
            playNextQueued();
        };
        try {
            currentAudio = new Audio(msg.url);
            currentId = msg.id || null;
            currentAudio.addEventListener('ended', advance, { once: true });
            currentAudio.addEventListener('error', advance, { once: true });
            currentAudio.play().catch(advance);
        } catch (_) {
            advance();
        }
    }

    function enqueueAudioMessage(msg) {
        if (!msg || !msg.url) return;
        const key = audioKey(msg);
        if (activeAudioIds.has(key)) return;
        activeAudioIds.add(key);
        rememberAudio(msg);
        audioQueue.push(msg);
        if (!queuePlaying) playNextQueued();
    }

    const AUDIO_MODES = ['auto', 'alert', 'silent'];
    const AUDIO_MODE_LABELS = { auto: 'خودکار', alert: 'هشدار', silent: 'سکوت' };

    function loadAudioMode() {
        const stored = lsGet(AUDIO_MODE_KEY);
        if (AUDIO_MODES.includes(stored)) return stored;
        return lsGet(AUTOPLAY_KEY) === false ? 'silent' : 'auto';
    }

    let audioMode = loadAudioMode();
    function setAudioMode(mode) {
        audioMode = AUDIO_MODES.includes(mode) ? mode : 'auto';
        const label = AUDIO_MODE_LABELS[audioMode];
        AUTOPLAY_BTN.textContent = label;
        AUTOPLAY_BTN.dataset.mode = audioMode;
        AUTOPLAY_BTN.title = 'حالت پخش صوت: ' + label + ' — برای تغییر کلیک کنید';
        AUTOPLAY_BTN.setAttribute('aria-label', AUTOPLAY_BTN.title);
        lsSet(AUDIO_MODE_KEY, audioMode);
        lsDel(AUTOPLAY_KEY);
    }

    function playAlertBeep() {
        try {
            const Ctx = window.AudioContext || window.webkitAudioContext;
            if (!Ctx) return;
            if (!playAlertBeep.ctx) playAlertBeep.ctx = new Ctx();
            const ctx = playAlertBeep.ctx;
            if (ctx.state === 'suspended') ctx.resume().catch(function () {});
            const at = ctx.currentTime + 0.01;
            [0, 0.22].forEach(function (offset) {
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                const t = at + offset;
                osc.type = 'sine';
                osc.frequency.setValueAtTime(1046, t);
                gain.gain.setValueAtTime(0.0001, t);
                gain.gain.exponentialRampToValueAtTime(0.9, t + 0.01);
                gain.gain.setValueAtTime(0.9, t + 0.12);
                gain.gain.exponentialRampToValueAtTime(0.0001, t + 0.16);
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.start(t);
                osc.stop(t + 0.17);
            });
        } catch (_) {}
    }

    setAudioMode(audioMode);
    AUTOPLAY_BTN.addEventListener('click', function (e) {
        e.stopPropagation();
        const next = AUDIO_MODES[(AUDIO_MODES.indexOf(audioMode) + 1) % AUDIO_MODES.length];
        setAudioMode(next);
    });

    function setLatestAudio(messages) {
        latestAudio = messages[0] || null;
        LATEST_PLAY.disabled = !latestAudio;
        QUICK_PLAY.disabled = !latestAudio;
        LATEST_PLAY.title = latestAudio ? 'پخش آخرین صوت' : 'صدایی وجود ندارد';
        QUICK_PLAY.title = LATEST_PLAY.title;
    }

    LATEST_PLAY.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        if (latestAudio) enqueueAudioMessage(latestAudio);
    });

    QUICK_PLAY.addEventListener('click', function () {
        if (latestAudio) enqueueAudioMessage(latestAudio);
    });

    function deleteVoiceMessage(msg) {
        if (!msg || !msg.delete_url) return;
        if (!window.confirm('صوت ارسال‌شده حذف شود؟')) return;
        fetch(msg.delete_url, {
            method: 'DELETE',
            headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' }
        }).then(function (res) {
            if (!res.ok) throw new Error('delete failed');
            const wasCurrent = msg.id != null && currentId === msg.id;
            audioQueue = audioQueue.filter(function (item) {
                if (msg.id != null && item.id === msg.id) {
                    activeAudioIds.delete(audioKey(item));
                    return false;
                }
                return true;
            });
            if (wasCurrent) {
                stopCurrentAudio();
                activeAudioIds.delete(audioKey(msg));
                playNextQueued();
            }
            loadVoiceList();
        }).catch(function () {});
    }

    function loadVoiceList() {
        if (!VOICE_ALL_URL) return;
        fetch(VOICE_ALL_URL, { headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' } })
            .then(res => res.ok ? res.json() : null)
            .then(data => {
                const messages = Array.isArray(data.messages) ? data.messages : [];
                VOICE_COUNT.textContent = messages.length.toLocaleString('fa');
                setLatestAudio(messages);
                VOICE_ITEMS.innerHTML = '';
                VOICE_EMPTY.style.display = messages.length ? 'none' : 'block';
                messages.forEach(msg => {
                    const row = document.createElement('div');
                    row.className = 'vrow';
                    row.onclick = () => enqueueAudioMessage(msg);
                    const meta = document.createElement('div');
                    meta.className = 'vmeta';
                    const name = document.createElement('div');
                    name.className = 'vname';
                    name.textContent = msg.member_name || 'یک عضو';
                    const time = document.createElement('div');
                    time.className = 'vtime';
                    time.textContent = msg.sent_at ? new Date(msg.sent_at).toLocaleTimeString('fa-IR', { hour: '2-digit', minute: '2-digit' }) : '';
                    meta.append(name, time);
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'vplay';
                    btn.textContent = '▶';
                    if (msg.member_id === MY_MEMBER_ID && msg.delete_url) {
                        const del = document.createElement('button');
                        del.type = 'button';
                        del.className = 'vdel';
                        del.textContent = '✕';
                        del.title = 'حذف صوت';
                        del.addEventListener('click', function (e) {
                            e.preventDefault();
                            e.stopPropagation();
                            deleteVoiceMessage(msg);
                        });
                        row.append(meta, del, btn);
                    } else {
                        row.append(meta, btn);
                    }
                    VOICE_ITEMS.appendChild(row);
                });
            });
    }

    VOICE_TOGGLE.addEventListener('click', () => {
        voiceCollapsed = !voiceCollapsed;
        VOICE_TOGGLE.setAttribute('aria-expanded', voiceCollapsed ? 'false' : 'true');
        VOICE_PANEL.classList.toggle('collapsed', voiceCollapsed);
        if (!voiceCollapsed) loadVoiceList();
    });


    // --- Microphone: press-hold to record, release to playback (local only) ---
    (function () {
        const micBtn = document.getElementById('mic-btn');
        if (!micBtn) return;
        const micTitle = micBtn.getAttribute('title') || 'صوت';
        let mediaRecorder = null;
        let stream = null;
        let recording = false;
        let starting = false;
        let activePointerId = null;
        let pressActive = false;
        let startToken = 0;

        function setStatus(msg) {
            micBtn.title = msg || micTitle;
        }
        function cleanupStream() {
            if (stream) {
                stream.getTracks().forEach(t => t.stop());
                stream = null;
            }
        }
        function resetMic() {
            recording = false;
            starting = false;
            pressActive = false;
            activePointerId = null;
            mediaRecorder = null;
            micBtn.classList.remove('on');
            cleanupStream();
        }
        function uploadRecording(blob) {
            if (!(blob && blob.size > 0 && AUDIO_UPLOAD_URL)) {
                setStatus(micTitle);
                return;
            }
            const fd = new FormData();
            fd.append('audio', blob, 'recording.' + ((blob.type || 'audio/webm').split('/')[1] || 'webm'));
            setStatus('در حال ارسال به سرور...');
            fetch(AUDIO_UPLOAD_URL, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' },
                body: fd
            }).then(function (res) {
                return res.ok ? res.json() : null;
            }).then(function (data) {
                if (data && data.path) {
                    setStatus('✅ ذخیره شد: ' + data.name);
                    loadVoiceList();
                } else {
                    setStatus('❌ خرابی در ذخیره.');
                }
            }).catch(function () {
                setStatus('❌ خطای شبکه.');
            });
        }
        async function startRecording(e) {
            if (recording || starting) return;
            if (e) e.preventDefault();
            if (e && e.pointerId != null) {
                activePointerId = e.pointerId;
                try { micBtn.setPointerCapture(e.pointerId); } catch (_) {}
            }
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia || typeof MediaRecorder === 'undefined') {
                setStatus('این مرورگر از ضبط صوت پشتیبانی نمی‌کند.');
                return;
            }
            pressActive = true;
            starting = true;
            const token = ++startToken;
            let localStream = null;
            try {
                localStream = await navigator.mediaDevices.getUserMedia({ audio: true });
            } catch (err) {
                if (token === startToken) {
                    starting = false;
                    pressActive = false;
                    setStatus('دسترسی به میکروفون ممکن نشد.');
                }
                return;
            }
            if (token !== startToken || !pressActive) {
                localStream.getTracks().forEach(t => t.stop());
                if (token === startToken) starting = false;
                return;
            }
            stream = localStream;
            const recorderChunks = [];
            let recorder;
            try {
                recorder = new MediaRecorder(stream);
            } catch (err) {
                setStatus('این مرورگر از ضبط صوت پشتیبانی نمی‌کند.');
                resetMic();
                return;
            }
            recorder.ondataavailable = function (ev) {
                if (ev.data && ev.data.size > 0) recorderChunks.push(ev.data);
            };
            recorder.onstop = function () {
                const blob = new Blob(recorderChunks, { type: (recorderChunks[0] && recorderChunks[0].type) || 'audio/webm' });
                if (mediaRecorder === recorder) {
                    resetMic();
                }
                uploadRecording(blob);
            };
            recorder.onerror = function () {
                if (mediaRecorder === recorder) resetMic();
            };
            mediaRecorder = recorder;
            recording = true;
            starting = false;
            micBtn.classList.add('on');
            setStatus('در حال ضبط...');
            try {
                recorder.start();
            } catch (_) {
                resetMic();
                setStatus(micTitle);
            }
        }
        function stopRecording(e) {
            if (e && e.pointerId != null && activePointerId != null && e.pointerId !== activePointerId) return;
            pressActive = false;
            activePointerId = null;
            startToken++;
            starting = false;
            const wasRecording = recording;
            recording = false;
            micBtn.classList.remove('on');
            if (!wasRecording) return;
            const recorder = mediaRecorder;
            if (recorder && recorder.state !== 'inactive') {
                try { recorder.stop(); } catch (_) { resetMic(); setStatus(micTitle); }
            } else {
                resetMic();
                setStatus(micTitle);
            }
        }

        micBtn.addEventListener('pointerdown', startRecording);
        micBtn.addEventListener('pointerup', stopRecording);
        micBtn.addEventListener('pointercancel', stopRecording);
        micBtn.addEventListener('lostpointercapture', stopRecording);
        window.addEventListener('pointerup', stopRecording);
        document.addEventListener('visibilitychange', function () {
            if (document.hidden) stopRecording();
        });
    })();

    // --- دریافت و پخش پیام‌های صوتی سایر اعضا ---
    (function () {
        if (!AUDIO_INDEX_URL) return;
        let lastSeenMs = null;
        let primed = false;

        function audioTime(msg) {
            const t = msg && msg.sent_at ? new Date(msg.sent_at).getTime() : NaN;
            return isNaN(t) ? 0 : t;
        }
        function sinceParam() {
            if (!lastSeenMs) return null;
            return new Date(lastSeenMs - 1000).toISOString();
        }

        function showVoiceToast(msg) {
            if (!msg || !msg.url) return;
            const toast = document.getElementById('voice-toast');
            const txt = document.getElementById('voice-toast-msg');
            let playBtn = document.getElementById('voice-toast-play');
            let dismissBtn = document.getElementById('voice-toast-dismiss');
            if (!toast || !txt || !playBtn || !dismissBtn) return;
            txt.textContent = 'صوت جدید از ' + (msg.member_name || 'یک عضو') + ' — باز کنید';
            toast.classList.add('show');
            const onPlay = function () { toast.classList.remove('show'); enqueueAudioMessage(msg); };
            const onDismiss = function () { toast.classList.remove('show'); };
            playBtn.replaceWith(playBtn.cloneNode(true));
            playBtn = document.getElementById('voice-toast-play');
            playBtn.addEventListener('click', onPlay, { once: true });
            dismissBtn.replaceWith(dismissBtn.cloneNode(true));
            dismissBtn = document.getElementById('voice-toast-dismiss');
            dismissBtn.addEventListener('click', onDismiss, { once: true });
            //ismiss خودکار پس از ۱۵ ثانیه
            setTimeout(onDismiss, 15000);
        }

        async function pollAudio() {
            try {
                const since = sinceParam();
                const url = since ? AUDIO_INDEX_URL + '?since=' + encodeURIComponent(since) : AUDIO_INDEX_URL;
                const res = await fetch(url, {
                    method: 'GET',
                    headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' }
                });
                if (!res.ok) return;
                const data = await res.json();
                const messages = Array.isArray(data.messages) ? data.messages : [];
                messages.forEach(function (msg) {
                    markMemberVoice(msg.member_id, msg.url);
                    lastSeenMs = Math.max(lastSeenMs || 0, audioTime(msg));
                });
                if (!primed) {
                    primed = true;
                    messages.forEach(rememberAudio);
                    return;
                }
                const fresh = messages.filter(function (msg) {
                    return msg && msg.id != null && msg.url && !heardAudioIds.has(msg.id);
                });
                fresh.sort(function (a, b) {
                    const byTime = audioTime(a) - audioTime(b);
                    return byTime !== 0 ? byTime : Number(a.id) - Number(b.id);
                });
                let shouldBeep = false;
                fresh.forEach(function (msg) {
                    showVoiceToast(msg);
                    rememberAudio(msg);
                    if (audioMode === 'auto') enqueueAudioMessage(msg);
                    else if (audioMode === 'alert') shouldBeep = true;
                });
                if (shouldBeep) playAlertBeep();
                if (messages.length) loadVoiceList();
            } catch (_) { /* ignore network errors */ }
        }

        let started = false;
        function startPolling() {
            if (started) return;
            started = true;
            pollAudio();
            setInterval(pollAudio, 5000);
        }
        window.addEventListener('pointerdown', startPolling, { once: true });
        window.addEventListener('keydown', startPolling, { once: true });
        setTimeout(startPolling, 10000);
    })();

    const ROUTE_TOGGLE = document.getElementById('route-toggle');
    const STREETS_LIST = document.getElementById('streets');

    const map = L.map('map');
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap contributors'
    }).addTo(map);

    const markers = new Map();
    const legendRowMap = new Map();
    let myPos = null;
    let selfMarker = null;
    let firstFit = true;
    let lastMembers = [];
    let allMembers = [];

    const voiceReady = new Map(); // member_id -> { url }
    function playMemberVoice(url) {
        if (!url) return;
        enqueueAudioMessage({ url: url });
    }
    function markMemberVoice(memberId, url) {
        voiceReady.set(memberId, { url });
        const entry = markers.get(memberId);
        if (entry) { entry.voiceUrl = url; entry.circle.bindPopup('<div style="text-align:center;font-size:.85rem;padding:.2rem">🎙️ صوت آماده پخش است</div>'); }
        const row = legendRowMap.get(memberId);
        if (row) {
            let vmark = row.querySelector('.vmark');
            if (!vmark) { vmark = document.createElement('span'); vmark.className = 'vmark'; vmark.textContent = '🎙'; row.insertBefore(vmark, row.firstChild); }
        }
    }

    // «موقعیت من»: تا زمانی که فعال است نقشه روی موقعیت کاربر نگه داشته می‌شود.
    // حالتِ زنده است و مثل باز/بسته بودن پنل در حافظه نمی‌ماند.
    const FOLLOW = document.getElementById('follow');
    let following = false;
    function setFollowing(on) {
        following = on;
        FOLLOW.classList.toggle('on', on);
        FOLLOW.setAttribute('aria-pressed', on ? 'true' : 'false');
        keepCentered();
    }
    // بدون موقعیت یا در حالت خاموش، کاری نمی‌کند؛ پس هر جایی می‌شود صدا زد.
    function keepCentered() {
        if (following && myPos) map.panTo([myPos.lat, myPos.lng], { animate: true });
    }
FOLLOW.addEventListener('click', () => setFollowing(!following));
    // کشیدن نقشه کارِ کاربر است و « موقعیت من» را خاموش می‌کند؛ panTo خودی این رخداد را نمی‌دهد.
    map.on('dragstart', () => { if (following) setFollowing(false); });

    /* قطب نما: بالا سمت چپ نقشه. سوزن جهت شمال جغرافیایی را نشان می‌دهد. */
    const NORTH = document.getElementById('north');

    // --- وضعیت سراسری ---
    let heading = null;          // زاویه خام نرمال‌شده [0, 360)
    let prevHeading = null;      // آخرین زاویه خام معتبر
    let needleRotation = 0;      // زاویه پیوسته‌ای که به CSS می‌دهیم
    let needleRotationSmoothed = 0; // زاویه نرم‌شده برای نمایش
    const SMOOTH = 0.2;          // ضریب lerp (کمتر = نرم‌تر)
    let hasInitialized = false;  // آیا اولین مقدار تنظیم شده؟
    let rafId = null;

    // --- نرمال‌سازی امن زاویه به [0, 360) ---
    function normalizeAngle(a) {
        return ((a % 360) + 360) % 360;
    }

    // --- کوتاه‌ترین اختلاف زاویه، در بازه (-180, 180] ---
    function shortestDelta(from, to) {
        let d = normalizeAngle(to - from);
        if (d > 180) d -= 360;
        return d;   // حالا در (-180, 180]
    }

    function setNorth(on) {
        NORTH.classList.toggle('on', on);
        NORTH.setAttribute('aria-pressed', on ? 'true' : 'false');
    }

    NORTH.addEventListener('click', () => setNorth(heading !== null));

    // --- دریافت زاویه از سنسور ---
    function onOrientation(e) {
        let h = null;

        if (typeof e.webkitCompassHeading === 'number' && e.webkitCompassHeading >= 0) {
            // iOS: مقدار مستقیماً heading است (0 = شمال)
            h = e.webkitCompassHeading;
        } else if (e.absolute === true && typeof e.alpha === 'number') {
            // Android: alpha خلاف جهت عقربه است، پس منفی می‌کنیم
            h = 360 - e.alpha;
        }

        if (h === null || !isFinite(h)) return;

        const newHeading = normalizeAngle(h);

        // گارد لرزش: اگر تغییر خیلی کوچک بود (< 0.5 درجه) نادیده بگیر
        if (prevHeading !== null) {
            const tinyDelta = Math.abs(shortestDelta(prevHeading, newHeading));
            if (tinyDelta < 0.5) {
                // فقط اگر واقعاً حرکت جدید نبود، کاری نکن
                return;
            }
        }

        heading = newHeading;
        scheduleUpdate();
        setNorth(true);
    }

    // --- به‌روزرسانی با requestAnimationFrame برای روانی ---
    function scheduleUpdate() {
        if (rafId !== null) return;
        rafId = requestAnimationFrame(() => {
            rafId = null;
            updateNeedle();
        });
    }

    // --- به‌روزرسانی عقربه ---
    function updateNeedle() {
        const needle = document.querySelector('#north .needle');
        if (!needle || heading === null) return;

        if (!hasInitialized) {
            // اولین بار: زاویه اولیه را مستقیم بگذار
            needleRotation = -heading;
            needleRotationSmoothed = needleRotation;
            hasInitialized = true;
        } else if (prevHeading !== null) {
            // همیشه کوتاه‌ترین مسیر را اضافه کن
            // توجه: مقصد −heading است، پس اختلاف باید منفی اعمال شود
            const delta = shortestDelta(prevHeading, heading);
            needleRotation -= delta;
        } else {
            // اگر prevHeading null بود ولی hasInitialized true (نباید رخ دهد)
            needleRotation = -heading;
        }

        prevHeading = heading;

        // نرمال‌سازی needleRotation برای جلوگیری از رشد بی‌نهایت
        // (اختیاری، برای جلوگیری از بی‌دقتی float در اعداد خیلی بزرگ)
        if (Math.abs(needleRotation) > 1e6) {
            needleRotation = normalizeAngle(needleRotation);
            if (needleRotation > 180) needleRotation -= 360;
        }

        // نرم‌سازی با lerp (به‌جای transition CSS تا تداخل نداشته باشد)
        needleRotationSmoothed += (needleRotation - needleRotationSmoothed) * SMOOTH;

        needle.style.transform = `rotate(${needleRotationSmoothed}deg)`;
    }

    // --- اتصال شنونده‌ها ---
    if ('ondeviceorientationabsolute' in window) {
        window.addEventListener('deviceorientationabsolute', onOrientation, true);
    } else {
        window.addEventListener('deviceorientation', onOrientation, true);
    }



    // برای دسترسی به حسگر قطب نما در iOS نیاز به permission است.
    function requestOrientation() {
        if (typeof DeviceOrientationEvent !== 'undefined' && typeof DeviceOrientationEvent.requestPermission === 'function') {
            DeviceOrientationEvent.requestPermission().then(state => {
                if (state === 'granted') {
                    if (typeof DeviceOrientationEvent.requestPermission === 'function') {
                        // iOS may require re-attaching after permission in some cases; ensure absolute listener exists
                        if (!('ondeviceorientationabsolute' in window)) {
                            window.addEventListener('deviceorientation', onOrientation);
                        }
                    }
                }
            }).catch(() => {});
        }
    }
    NORTH.addEventListener('click', requestOrientation, { once: true });

    function render(members) {
        lastMembers = members;
        members.forEach(m => {
            let entry = markers.get(m.id);
            if (!entry) {
                const circle = L.circleMarker([m.lat, m.lng], {
                    radius: 10, color: m.color, fillColor: m.color, fillOpacity: 0.85, weight: 2
                }).addTo(map);
                entry = { circle, voiceUrl: null };
                markers.set(m.id, entry);
                circle.on('click', () => { if (entry.voiceUrl) playMemberVoice(entry.voiceUrl); });
                circle.bindPopup('<div style="text-align:center;font-size:.85rem;padding:.2rem">🎙️ صوت آماده پخش است</div>');
            }
            entry.circle.setLatLng([m.lat, m.lng]);
        });
        markers.forEach((entry, id) => {
            if (!members.some(m => m.id === id)) {
                map.removeLayer(entry.circle);
                markers.delete(id);
            }
        });
        computePlacements();
        renderOverlay();
        if (members.length && firstFit) {
            firstFit = false;
            // اگر «موقعیت من» روشن است، دید کاربر به محدودهٔ همهٔ اعضا نمی‌پرد.
            if (following) keepCentered();
            else map.fitBounds(L.latLngBounds(members.map(m => [m.lat, m.lng])).pad(0.4));
        }
    }

    // نام‌ها با textContent درج می‌شوند تا ورودی کاربر هرگز به‌عنوان HTML اجرا نشود.
    function renderLegend(members) {
        LEGEND.textContent = ''; legendRowMap.clear();
        const list = (allMembers && allMembers.length) ? allMembers : members.map(m => ({ ...m, active: true }));
        if (!list.length) {
            LEGEND.textContent = 'هنوز عضوی در گروه نیست';
            return;
        }
        if (placements.size) {
            list.sort((a, b) => alongOf(a) - alongOf(b));
        }
        list.forEach(m => {
            const row = document.createElement('div');
            row.className = 'row';
            if (!m.active) row.style.opacity = '.5';
            const dotEl = document.createElement('span');
            dotEl.className = 'dot';
            dotEl.style.background = m.color;
            const name = document.createElement('span');
            name.textContent = m.name;
            row.append(dotEl, name);

            const at = placements.get(m.id);
            if (m.active && at) {
                const meta = document.createElement('span');
                meta.className = 'meta' + (at.offset > OFF_ROUTE_M ? ' off' : '');
                meta.textContent = at.offset > OFF_ROUTE_M
                    ? 'خارج از مسیر'
                    : faNum(at.along / 1000, 1) + ' از ' + faNum(routeIndex.total / 1000, 1) + ' کیلومتر';
                row.append(meta);
            } else if (!m.active) {
                const meta = document.createElement('span');
                meta.className = 'meta';
                meta.textContent = 'غیرفعال';
                row.append(meta);
            }

            LEGEND.append(row);
            legendRowMap.set(m.id, row);
        });
    }

    /* ------------------------------------------------------------------
       مسیر گروه: نقاط را کاربر با کلیک روی نقشه انتخاب می‌کند، سرور
       هندسه را از سرویس مسیریابی می‌گیرد و فقط شماره‌ی نسخه (rev) در هر
       همگام‌سازی می‌آید؛ هندسه در یک درخواست شرطی جدا خوانده می‌شود.
       ------------------------------------------------------------------ */
    const ROUTE_COLOR = '#2563eb', ORIGIN_COLOR = '#16a34a', DEST_COLOR = '#7f1d1d', WAY_COLOR = '#94a3b8';
    const routeLayer = L.layerGroup().addTo(map);
    const onRouteLayer = L.layerGroup().addTo(map);
    const pickLayer = L.layerGroup().addTo(map);
    const historyLayer = L.layerGroup().addTo(map);

    const HISTORY_DATES = document.getElementById('history-dates');
    const HISTORY_INFO = document.getElementById('history-info');
    const HISTORY_CLEAR = document.getElementById('history-clear');
    let historyDatesLoading = false;
    let historyDatesRefreshTimer = null;
    let lastHistoryPoint = null;

    function formatHistoryDate(date) {
        try {
            const d = new Date(date + 'T12:00:00');
            if (isNaN(d.getTime())) return date;
            return new Intl.DateTimeFormat('fa-IR', { year: 'numeric', month: 'long', day: 'numeric' }).format(d);
        } catch (_) {
            return date;
        }
    }

    function renderHistoryDates(dates) {
        if (!HISTORY_DATES) return;
        HISTORY_DATES.textContent = '';
        if (!dates.length) {
            const empty = document.createElement('div');
            empty.style.fontSize = '.8rem';
            empty.style.color = '#94a3b8';
            empty.textContent = 'هنوز موقعیتی ذخیره نشده است.';
            HISTORY_DATES.appendChild(empty);
            return;
        }
        dates.forEach(item => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'history-date';
            button.textContent = formatHistoryDate(item.date) + ' — ' + faNum(item.points) + ' نقطه';
            button.addEventListener('click', () => loadHistoryRoute(item.date));
            HISTORY_DATES.appendChild(button);
        });
    }

    async function loadHistoryDates() {
        if (!HISTORY_DATES || historyDatesLoading) return;
        historyDatesLoading = true;
        try {
            const res = await fetch(HISTORY_DATES_URL + '?t=' + Date.now(), {
                headers: { 'Accept': 'application/json' },
                cache: 'no-store'
            });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const data = await res.json();
            renderHistoryDates(Array.isArray(data.dates) ? data.dates : []);
        } catch (_) {
            HISTORY_DATES.textContent = 'خطا در دریافت تاریخ‌ها.';
        } finally {
            historyDatesLoading = false;
        }
    }

    function scheduleHistoryDatesRefresh() {
        if (historyDatesRefreshTimer) return;
        historyDatesRefreshTimer = setTimeout(() => {
            historyDatesRefreshTimer = null;
            loadHistoryDates();
        }, 10000);
    }

    function clearHistoryRoute() {
        historyLayer.clearLayers();
        if (HISTORY_INFO) HISTORY_INFO.textContent = '';
        if (HISTORY_CLEAR) HISTORY_CLEAR.style.display = 'none';
    }

    async function loadHistoryRoute(date) {
        try {
            if (HISTORY_INFO) HISTORY_INFO.textContent = 'در حال بارگذاری مسیر…';
            const res = await fetch(HISTORY_ROUTE_URL + '?date=' + encodeURIComponent(date) + '&t=' + Date.now(), {
                headers: { 'Accept': 'application/json' },
                cache: 'no-store'
            });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const data = await res.json();
            const points = (Array.isArray(data.points) ? data.points : [])
                .map(p => [Number(p.lat), Number(p.lng)])
                .filter(p => isFinite(p[0]) && isFinite(p[1]));

            clearHistoryRoute();
            if (!points.length) {
                if (HISTORY_INFO) HISTORY_INFO.textContent = 'برای این تاریخ موقعیتی ثبت نشده است.';
                return;
            }

            L.polyline(points, { color: '#f59e0b', weight: 4, opacity: .9 }).addTo(historyLayer);
            L.circleMarker(points[0], { radius: 6, color: '#fff', weight: 2, fillColor: '#16a34a', fillOpacity: 1 })
                .addTo(historyLayer).bindPopup('شروع');
            L.circleMarker(points[points.length - 1], { radius: 6, color: '#fff', weight: 2, fillColor: '#dc2626', fillOpacity: 1 })
                .addTo(historyLayer).bindPopup('پایان');

            if (points.length === 1) map.setView(points[0], Math.max(map.getZoom(), 16));
            else map.fitBounds(L.latLngBounds(points).pad(0.2));

            if (HISTORY_INFO) HISTORY_INFO.textContent = formatHistoryDate(date) + ' — ' + faNum(points.length) + ' نقطه';
            if (HISTORY_CLEAR) HISTORY_CLEAR.style.display = 'block';
            setDrawer(false);
        } catch (_) {
            if (HISTORY_INFO) HISTORY_INFO.textContent = 'خطا در دریافت مسیر این تاریخ.';
        }
    }

    if (HISTORY_CLEAR) HISTORY_CLEAR.addEventListener('click', clearHistoryRoute);

    async function recordHistoryPoint(lat, lng) {
        if (!HISTORY_ENABLED) return;
        if (lastHistoryPoint) {
            const dLat = (lat - lastHistoryPoint.lat) * 111320;
            const dLng = (lng - lastHistoryPoint.lng) * 111320 * Math.cos(lat * Math.PI / 180);
            if (Math.sqrt(dLat * dLat + dLng * dLng) <= HISTORY_MIN_DISTANCE) return;
        }
        try {
            const res = await fetch(HISTORY_STORE_URL, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' },
                body: JSON.stringify({ lat: lat, lng: lng })
            });
            if (!res.ok) return;
            const data = await res.json();
            lastHistoryPoint = { lat: lat, lng: lng };
            if (data && data.stored) scheduleHistoryDatesRefresh();
        } catch (_) {}
    }
    let routeRev = null;
    // rev ای که واقعاً روی نقشه رسم شده؛ فقط همین به سرور گفته می‌شود تا ۳۰۴ بگیریم.
    let drawnRev = null;
    let pending = { origin: null, dest: null, waypoints: [] };
    let picking = null;
    let saving = false;

    // تلاش دوباره‌ی محدود برای هندسه‌ی مسیر: یک خرابی گذرای سرویس مسیریابی نباید
    // مسیر را برای همیشه بی‌خط روی نقشه نگه دارد.
    const ROUTE_RETRY_DELAYS = [3000, 8000, 15000, 30000, 60000];
    let routeRetryTimer = null;
    let routeRetryStep = 0;

    const ROUTE_KEY = 'gmap.route.' + @json($group ? $group->id : 0);
    const POS_KEY = 'gmap.pos.' + @json($group ? $group->id : 0);
    const OUTBOX_KEY = 'gmap.outbox.' + @json($group ? $group->id : 0);
    const ONROUTE_KEY = 'gmap.onroute.' + @json($group ? $group->id : 0);
    const STREETS_KEY = 'gmap.streets.' + @json($group ? $group->id : 0);
    const PANEL_KEY = 'gmap.routepanel.' + @json($group ? $group->id : 0);

    function lsGet(key) {
        try { return JSON.parse(localStorage.getItem(key)); } catch (e) { return null; }
    }
    function lsSet(key, value) {
        try { localStorage.setItem(key, JSON.stringify(value)); } catch (e) { /* حالت خصوصی یا پر شدن حافظه */ }
    }
    function lsDel(key) {
        try { localStorage.removeItem(key); } catch (e) { }
    }

    // منوی «مسیر گروه» باز/بسته می‌شود و انتخاب کاربر در حافظه‌ی مرورگر می‌ماند،
    // چون روی موبایل همین پنل نیمی از نقشه را می‌پوشاند.
    function setRoutePanel(open) {
        ROUTE_PANEL.classList.toggle('collapsed', !open);
        ROUTE_TOGGLE.setAttribute('aria-expanded', open ? 'true' : 'false');
        lsSet(PANEL_KEY, open);
    }

    ROUTE_TOGGLE.addEventListener('click', () => setRoutePanel(ROUTE_PANEL.classList.contains('collapsed')));

    function orderedPending() {
        return [pending.origin, ...pending.waypoints, pending.dest].filter(p => p !== null);
    }

    function dot(latlng, color, radius) {
        return L.circleMarker(latlng, {
            radius: radius, color: color, fillColor: color, fillOpacity: 1, weight: 2
        });
    }

    function drawPending() {
        pickLayer.clearLayers();
        const list = orderedPending();

        list.forEach((p, i) => {
            const color = i === 0 ? ORIGIN_COLOR : (i === list.length - 1 && pending.dest ? DEST_COLOR : WAY_COLOR);
            pickLayer.addLayer(dot([p.lat, p.lng], color, 7));
        });

        if (pending.origin && pending.dest) {
            pickLayer.addLayer(L.polyline(list.map(p => [p.lat, p.lng]), {
                color: WAY_COLOR, weight: 4, opacity: .8, dashArray: '4,7'
            }));
        }

        renderPendingInfo();
    }

    function renderPendingInfo() {
        const parts = [];
        parts.push(pending.origin ? 'مبدأ انتخاب شد' : 'مبدأ: انتخاب نشده');
        if (pending.waypoints.length) parts.push('نقطهٔ میانی: ' + faNum(pending.waypoints.length));
        parts.push(pending.dest ? 'مقصد انتخاب شد' : 'مقصد: انتخاب نشده');
        PENDING_INFO.textContent = picking
            ? 'روی نقشه کلیک کنید… (' + pickingLabel(picking) + ')'
            : parts.join(' · ');

        document.getElementById('save-route').disabled = !(pending.origin && pending.dest) || saving;
    }

    function pickingLabel(mode) {
        return mode === 'origin' ? 'انتخاب مبدأ' : (mode === 'dest' ? 'انتخاب مقصد' : 'افزودن نقطهٔ میانی');
    }

    function setPicking(mode) {
        picking = picking === mode ? null : mode;
        ['origin', 'dest', 'waypoint'].forEach(m => {
            document.getElementById('pick-' + m).classList.toggle('on', picking === m);
        });
        renderPendingInfo();
    }

    map.on('click', e => {
        if (!picking) return;
        const point = { lat: +e.latlng.lat.toFixed(5), lng: +e.latlng.lng.toFixed(5) };

        if (picking === 'origin') pending.origin = point;
        else if (picking === 'dest') pending.dest = point;
        else if (orderedPending().length < 9) pending.waypoints.push(point);

        drawPending();
    });

    document.getElementById('pick-origin').addEventListener('click', () => setPicking('origin'));
    document.getElementById('pick-dest').addEventListener('click', () => setPicking('dest'));
    document.getElementById('pick-waypoint').addEventListener('click', () => setPicking('waypoint'));
    document.getElementById('reset-pending').addEventListener('click', () => {
        pending = { origin: null, dest: null, waypoints: [] };
        picking = null;
        ['origin', 'dest', 'waypoint'].forEach(m => document.getElementById('pick-' + m).classList.remove('on'));
        drawPending();
    });
    document.getElementById('use-my-pos').addEventListener('click', () => {
        if (!myPos) {
            PENDING_INFO.textContent = 'موقعیت شما هنوز مشخص نشده است.';
            return;
        }
        const point = { lat: +myPos.lat.toFixed(5), lng: +myPos.lng.toFixed(5) };
        if (!pending.origin) pending.origin = point;
        else if (!pending.dest) pending.dest = point;
        else if (orderedPending().length < 9) pending.waypoints.push(point);
        drawPending();
    });

    document.getElementById('save-route').addEventListener('click', async () => {
        if (saving) return;
        saving = true;
        renderPendingInfo();

        try {
            const res = await fetch(ROUTE_STORE_URL, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' },
                body: JSON.stringify({ points: orderedPending() })
            });
            const data = await res.json().catch(() => ({}));

            if (!res.ok) {
                ROUTE_INFO.textContent = data.error
                    || (res.status === 419 || res.status === 401 ? 'نشست شما تمام شده — صفحه را دوباره باز کنید.' : 'ثبت مسیر ممکن نشد.');
                return;
            }

            pending = { origin: null, dest: null, waypoints: [] };
            picking = null;
            ['origin', 'dest', 'waypoint'].forEach(m => document.getElementById('pick-' + m).classList.remove('on'));
            drawPending();

            renderRouteInfo(data);
            routeRev = data.rev;
            resetRouteRetry();
            loadRoute();
        } catch (e) {
            ROUTE_INFO.textContent = 'برای ثبت مسیر به اینترنت نیاز دارید.';
        } finally {
            saving = false;
            renderPendingInfo();
        }
    });

    document.getElementById('clear-route').addEventListener('click', async () => {
        try {
            const res = await fetch(ROUTE_CLEAR_URL, {
                method: 'DELETE',
                headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' }
            });
            if (!res.ok) return;
            clearRoute();
            ROUTE_INFO.textContent = 'مسیر حذف شد.';
        } catch (e) {
            ROUTE_INFO.textContent = 'برای حذف مسیر به اینترنت نیاز دارید.';
        }
    });

    // مسیر را رسم می‌کند و برمی‌گرداند که آیا هندسه‌ی خیابانی واقعاً آمده بود یا نه.
    function drawRoute(route) {
        const hasGeom = !!(route.coords && route.coords.length >= 2);
        const endpoints = route.points || route.coords;
        if (!endpoints || endpoints.length < 2) return false;

        const next = [];
        // بی‌هندسه، خط راست نقطه‌چین رسم نمی‌شود: آن «مسیر» نیست و مسیر حرکت را نشان نمی‌دهد.
        if (hasGeom) {
            next.push(L.polyline(route.coords, { color: ROUTE_COLOR, weight: 5, opacity: .85 }));
        }

        next.push(dot([endpoints[0][0], endpoints[0][1]], ORIGIN_COLOR, 8));
        for (let i = 1; i < endpoints.length - 1; i++) {
            next.push(dot([endpoints[i][0], endpoints[i][1]], WAY_COLOR, 6));
        }
        next.push(dot([endpoints[endpoints.length - 1][0], endpoints[endpoints.length - 1][1]], DEST_COLOR, 8));

        // تعویض یک‌باره، تا خط مسیر هرگز نیمه‌رسمیده دیده نشود.
        routeLayer.clearLayers();
        next.forEach(layer => routeLayer.addLayer(layer));

        routeIndex = hasGeom ? indexRoute(route.coords) : null;
        computePlacements();
        renderOverlay();

        return hasGeom;
    }

    /* ------------------------------------------------------------------
       عضو روی مسیر: نزدیک‌ترین نقطه‌ی خط مسیر با حساب و تقریب مختصات
       مستطیلی (equirectangular) در متر محاسبه می‌شود. همه‌ی این کارها
       محلی است و هیچ درخواستی به سرور اضافه نمی‌کند.
       ------------------------------------------------------------------ */
    const EARTH_R = 6371000, OFF_ROUTE_M = 200, CONNECTOR_M = 30;
    // روشن‌کردن این نمایش فقط یک انتخاب ظاهری است و در حافظه‌ی مرورگر می‌ماند.
    let showOnRoute = lsGet(ONROUTE_KEY) === true;
    let routeIndex = null;
    let placements = new Map();

    function indexRoute(coords) {
        const kx = Math.cos(coords[0][0] * Math.PI / 180) * Math.PI / 180 * EARTH_R;
        const ky = Math.PI / 180 * EARTH_R;
        const pts = coords.map(c => [c[1] * kx, c[0] * ky]);
        const cum = [0];
        for (let i = 1; i < pts.length; i++) {
            cum.push(cum[i - 1] + Math.hypot(pts[i][0] - pts[i - 1][0], pts[i][1] - pts[i - 1][1]));
        }
        return { pts, cum, kx, ky, total: cum[cum.length - 1] };
    }

    function projectOnRoute(lat, lng) {
        const { pts, cum, kx, ky } = routeIndex;
        const px = lng * kx, py = lat * ky;
        let best = null;

        for (let i = 0; i < pts.length - 1; i++) {
            const ax = pts[i][0], ay = pts[i][1];
            const dx = pts[i + 1][0] - ax, dy = pts[i + 1][1] - ay;
            const len2 = dx * dx + dy * dy;
            const t = len2 ? Math.max(0, Math.min(1, ((px - ax) * dx + (py - ay) * dy) / len2)) : 0;
            const cx = ax + dx * t, cy = ay + dy * t;
            const offset = Math.hypot(px - cx, py - cy);

            if (!best || offset < best.offset) {
                best = {
                    offset,
                    along: cum[i] + Math.sqrt(len2) * t,
                    latlng: [cy / ky, (kx ? cx / kx : lng)]
                };
            }
        }

        return best;
    }

    function computePlacements() {
        placements = new Map();
        if (!showOnRoute || !routeIndex) return;
        lastMembers.forEach(m => placements.set(m.id, projectOnRoute(m.lat, m.lng)));
    }

    function alongOf(member) {
        const at = placements.get(member.id);
        return at ? at.along : 0;
    }

    function renderOverlay() {
        renderLegend(lastMembers);
        onRouteLayer.clearLayers();
        if (!showOnRoute || !routeIndex) return;

        lastMembers.forEach(m => {
            const at = placements.get(m.id);
            if (!at) return;

            if (at.offset > CONNECTOR_M) {
                onRouteLayer.addLayer(L.polyline([[m.lat, m.lng], at.latlng], {
                    color: m.color, weight: 1.5, opacity: .8, dashArray: '2,5'
                }));
            }

            const label = document.createElement('div');
            label.textContent = at.offset > OFF_ROUTE_M
                ? m.name + ' — خارج از مسیر (' + faNum(at.offset) + ' متر)'
                : m.name + ' — ' + faNum(at.along / 1000, 1) + ' کیلومتر';
            onRouteLayer.addLayer(dot(at.latlng, m.color, 6).bindTooltip(label));
        });
    }

    document.getElementById('toggle-onroute').addEventListener('click', () => {
        showOnRoute = !showOnRoute;
        lsSet(ONROUTE_KEY, showOnRoute);
        document.getElementById('toggle-onroute').classList.toggle('on', showOnRoute);
        computePlacements();
        renderOverlay();
    });

    /* نام خیابان‌ها یک بار برای هر نسخه‌ی مسیر از سرور خوانده و در حافظه‌ی
       مرورگر می‌ماند؛ باز و بسته کردن فهرست دیگر درخواستی نمی‌فرستد. */
    let streetsVisible = false;

    function renderStreets(data) {
        STREETS_LIST.textContent = '';
        if (data.error) {
            STREETS_LIST.textContent = data.error;
            return;
        }
        if (data.summary) {
            const head = document.createElement('div');
            head.className = 'mut';
            head.textContent = data.summary;
            STREETS_LIST.append(head);
        }
        (data.streets || []).forEach(s => {
            const row = document.createElement('div');
            row.className = 'strow';
            const nm = document.createElement('span');
            nm.className = 'nm';
            nm.textContent = s.name;
            const ds = document.createElement('span');
            ds.className = 'ds';
            ds.textContent = s.distance >= 1000 ? faNum(s.distance / 1000, 1) + ' کیلومتر' : faNum(s.distance) + ' متر';
            row.append(nm, ds);
            STREETS_LIST.append(row);
        });
    }

    async function loadStreets() {
        const cached = lsGet(STREETS_KEY);
        if (cached && cached.rev && cached.rev === routeRev) {
            renderStreets(cached);
            return;
        }

        STREETS_LIST.textContent = 'در حال دریافت نام خیابان‌ها…';
        try {
            const res = await fetch(ROUTE_STREETS_URL, { headers: { 'Accept': 'application/json' } });
            const data = await res.json().catch(() => ({}));

            if (res.status === 419 || res.status === 401) {
                renderStreets({ error: 'نشست شما تمام شده — صفحه را دوباره باز کنید.' });
                return;
            }
            if (!res.ok || !data.rev) {
                renderStreets({ error: data.error || 'نام خیابان‌ها در دسترس نیست.' });
                return;
            }

            lsSet(STREETS_KEY, data);
            renderStreets(data);
        } catch (e) {
            renderStreets({ error: 'برای دریافت نام خیابان‌ها به اینترنت نیاز دارید.' });
        }
    }

    document.getElementById('show-streets').addEventListener('click', () => {
        streetsVisible = !streetsVisible;
        document.getElementById('show-streets').classList.toggle('on', streetsVisible);
        STREETS_LIST.textContent = '';

        if (!streetsVisible) return;
        if (!routeRev) {
            STREETS_LIST.textContent = 'هنوز مسیری ثبت نشده است.';
            return;
        }
        loadStreets();
    });

    function faNum(value, digits) {
        try {
            return new Intl.NumberFormat('fa-IR', { maximumFractionDigits: digits || 0 }).format(value);
        } catch (e) {
            return String(value);
        }
    }

    function renderRouteInfo(info, waiting) {
        ROUTE_INFO.textContent = '';
        if (!info || !info.rev) {
            ROUTE_INFO.textContent = 'هنوز مسیری ثبت نشده است.';
            ROUTE_SUM.textContent = '';
            return;
        }

        const bits = [];
        if (info.by) {
            bits.push('مسیر توسط: ' + info.by + (info.at ? ' — ' + new Date(info.at).toLocaleTimeString('fa-IR') : ''));
        }
        if (info.distance) bits.push(faNum(info.distance / 1000, 1) + ' کیلومتر');
        if (info.duration) bits.push(faNum(Math.round(info.duration / 60)) + ' دقیقه');

        const waitingRoute = waiting === undefined ? !!info.direct : waiting;
        if (waitingRoute) bits.push(routeRetryDone()
            ? 'مسیریابی انجام نشد؛ مسیر را دوباره ثبت کنید یا صفحه را تازه کنید.'
            : 'در حال آماده‌سازی مسیر…');

        bits.forEach(text => {
            const line = document.createElement('div');
            line.textContent = text;
            ROUTE_INFO.append(line);
        });

        // خلاصه‌ی یک‌خطی برای نوار سرآیند، که فقط وقتی پنل بسته است دیده می‌شود.
        if (waitingRoute) {
            ROUTE_SUM.textContent = routeRetryDone() ? 'مسیریابی انجام نشد' : 'در حال آماده‌سازی…';
        } else {
            const sum = [];
            if (info.distance) sum.push(faNum(info.distance / 1000, 1) + ' کیلومتر');
            if (info.duration) sum.push(faNum(Math.round(info.duration / 60)) + ' دقیقه');
            ROUTE_SUM.textContent = sum.join(' · ');
        }
    }

    function routeRetryDone() {
        return routeRetryStep >= ROUTE_RETRY_DELAYS.length && routeRetryTimer === null;
    }

    function resetRouteRetry() {
        if (routeRetryTimer !== null) {
            clearTimeout(routeRetryTimer);
            routeRetryTimer = null;
        }
        routeRetryStep = 0;
    }

    function scheduleRouteRetry() {
        if (routeRetryTimer !== null || routeRetryStep >= ROUTE_RETRY_DELAYS.length) return;

        routeRetryTimer = setTimeout(() => {
            routeRetryTimer = null;
            routeRetryStep++;
            loadRoute();
        }, ROUTE_RETRY_DELAYS[routeRetryStep]);
    }

    async function loadRoute() {
        try {
            const res = await fetch(ROUTE_GEOM_URL + '?rev=' + encodeURIComponent(drawnRev || ''), {
                headers: { 'Accept': 'application/json' }
            });
            if (res.status === 304) {
                resetRouteRetry();
                return;
            }
            if (!res.ok) {
                scheduleRouteRetry();
                return;
            }

            const route = await res.json();
            if (!route.rev) {
                clearRoute();
                return;
            }

            const drawn = drawRoute(route);
            routeRev = route.rev;
            lsSet(ROUTE_KEY, route);
            renderRouteInfo(route, !drawn);

            if (drawn) {
                drawnRev = route.rev;
                resetRouteRetry();
                if (streetsVisible) loadStreets();
            } else {
                // هندسه نیامده: drawnRev خالی می‌ماند تا درخواست بعدی پاسخ کامل بگیرد.
                scheduleRouteRetry();
            }
        } catch (e) {
            // آفلاین: همان چیزی که از localStorage بازیابی شده روی نقشه می‌ماند.
            scheduleRouteRetry();
        }
    }

    function clearRoute() {
        routeRev = null;
        drawnRev = null;
        routeIndex = null;
        placements = new Map();
        resetRouteRetry();
        routeLayer.clearLayers();
        onRouteLayer.clearLayers();
        lsDel(ROUTE_KEY);
        lsDel(STREETS_KEY);
        STREETS_LIST.textContent = '';
        renderLegend(lastMembers);
    }

    // قبل از اولین همگام‌سازی، مسیر و موقعیت آخر را از حافظه‌ی مرورگر برمی‌داریم.
    function hydrate() {
        document.getElementById('toggle-onroute').classList.toggle('on', showOnRoute);
        setRoutePanel(lsGet(PANEL_KEY) !== false);

        const stored = lsGet(ROUTE_KEY);
        if (stored && stored.rev) {
            routeRev = stored.rev;
            // drawnRev فقط وقتی پر می‌شود که هندسه واقعاً رسم شده باشد، وگرنه ۳۰۴ باعث
            // می‌شود مسیرِ بی‌هندسه تا ابد همین‌طور بماند.
            const drawn = drawRoute(stored);
            renderRouteInfo(stored, !drawn);
            if (drawn) drawnRev = stored.rev;
            else scheduleRouteRetry();
        }
        const lastPos = lsGet(POS_KEY);
        if (lastPos && typeof lastPos.lat === 'number') myPos = lastPos;
        drawPending();
    }

    let lastOkAt = 0;
    let inFlight = false;
    async function sync() {
        if (inFlight || !myPos || !SYNC_URL) return;
        inFlight = true;
        try {
            const res = await fetch(SYNC_URL, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' },
                body: JSON.stringify(myPos)
            });
            if (!res.ok) {
                if (res.status === 419 || res.status === 401) {
                    STATUS.textContent = 'نشست شما تمام شده — بعد از اتصال مجدد صفحه را دوباره باز کنید.';
                    clearInterval(tick);
                    return;
                }
                throw new Error('HTTP ' + res.status);
            }
            const data = await res.json();
            allMembers = Array.isArray(data.all_members) ? data.all_members : [];
            render(data.members);

            lsSet(POS_KEY, myPos);
            lsDel(OUTBOX_KEY);
            lastOkAt = Date.now();
            COUNT.textContent = data.member_count ?? data.active_count;
            markStale(false);

            renderRouteInfo(data.route);
            if (data.route && data.route.rev !== routeRev) {
                routeRev = data.route.rev;
                loadRoute();
            } else if (!data.route && routeRev !== null) {
                clearRoute();
            }

            STATUS.textContent = 'آخرین به‌روزرسانی: ' + new Date().toLocaleTimeString();
        } catch (e) {
            // سرور فقط آخرین موقعیت هر عضو را نگه می‌دارد، پس صف هم فقط تازه‌ترین
            // نقطه را نگه می‌دارد: ارسال تاریخچه‌ی موقعیت‌های بی‌فایده کار سرور را بالا می‌برد.
            lsSet(OUTBOX_KEY, { lat: myPos.lat, lng: myPos.lng, at: Date.now() });
            STATUS.textContent = 'آفلاین — موقعیت ارسال نشده، پس از اتصال فرستاده می‌شود.';
            markStale(true);
        } finally {
            inFlight = false;
        }
    }

    function markStale(stale) {
        markers.forEach(entry => {
            entry.circle.setStyle(stale ? { fillOpacity: .3, opacity: .5 } : { fillOpacity: .85, opacity: 1 });
        });
    }

    let watching = false;

    // فیلتر کالمن موقعیت (مدل سرعت ثابت، هر محور جداگانه) برای حذف نویز GPS و
    // جهش‌های غیرواقعی. نویز اندازه‌گیری از دقت هر نقطه گرفته می‌شود و نقاطی که
    // از نظر آماری جهش غیرممکن دارند رد می‌شوند.
    function createGeoFilter() {
        const MIN_ACCURACY = 4;
        const MAX_ACCURACY = 500;
        const MAX_SPEED = 45;
        const PROCESS_ACCEL = 0.9;
        const GATE2 = 25;
        const RESET_AFTER_REJECTS = 4;
        const MAX_GAP_MS = 20000;
        const REBASE_METERS = 50000;

        let refLat = 0, refLng = 0, mPerLat = 111320, mPerLng = 111320;
        let ready = false, lastTs = 0, rejects = 0;
        const ax = { p: 0, v: 0, p00: 0, p01: 0, p10: 0, p11: 0 };
        const ay = { p: 0, v: 0, p00: 0, p01: 0, p10: 0, p11: 0 };

        function setRef(lat, lng) {
            refLat = lat; refLng = lng;
            const rad = lat * Math.PI / 180;
            mPerLat = 111132.92 - 559.82 * Math.cos(2 * rad) + 1.175 * Math.cos(4 * rad);
            mPerLng = Math.max(1, 111412.84 * Math.cos(rad) - 93.5 * Math.cos(3 * rad));
        }
        function toMeters(lat, lng) { return { x: (lng - refLng) * mPerLng, y: (lat - refLat) * mPerLat }; }
        function toLatLng(x, y) { return { lat: refLat + y / mPerLat, lng: refLng + x / mPerLng }; }
        function resetAxis(a, r) { a.p = 0; a.v = 0; a.p00 = r; a.p01 = 0; a.p10 = 0; a.p11 = 100; }
        function reset(lat, lng, r) { setRef(lat, lng); resetAxis(ax, r); resetAxis(ay, r); ready = true; lastTs = 0; rejects = 0; }

        function predictAxis(a, dt, q) {
            a.p = a.p + a.v * dt;
            const dt2 = dt * dt, dt3 = dt2 * dt, dt4 = dt2 * dt2;
            const p00 = a.p00 + dt * (a.p10 + a.p01) + dt2 * a.p11 + q * dt4 / 4;
            const p01 = a.p01 + dt * a.p11 + q * dt3 / 2;
            const p10 = a.p10 + dt * a.p11 + q * dt3 / 2;
            const p11 = a.p11 + q * dt2;
            a.p00 = p00; a.p01 = p01; a.p10 = p10; a.p11 = p11;
        }
        function updateAxis(a, z, r) {
            const s = a.p00 + r;
            if (s <= 1e-9) return;
            const k0 = a.p00 / s, k1 = a.p10 / s;
            const innov = z - a.p;
            a.p += k0 * innov;
            a.v += k1 * innov;
            const p00 = a.p00, p01 = a.p01;
            a.p00 = p00 - k0 * p00;
            a.p01 = p01 - k0 * p01;
            a.p10 = a.p10 - k1 * p00;
            a.p11 = a.p11 - k1 * p01;
        }

        function update(lat, lng, accuracy, ts) {
            const acc = Math.min(MAX_ACCURACY, Math.max(MIN_ACCURACY, Number.isFinite(accuracy) ? accuracy : MAX_ACCURACY));
            const r = acc * acc;
            if (!ready) { reset(lat, lng, r); lastTs = ts; return { lat, lng, ok: true }; }
            let dt = (ts - lastTs) / 1000;
            if (!(dt > 0)) dt = 0.01;
            if (dt * 1000 > MAX_GAP_MS) { reset(lat, lng, r); lastTs = ts; return { lat, lng, ok: true }; }
            lastTs = ts;

            const q = PROCESS_ACCEL * PROCESS_ACCEL;
            predictAxis(ax, dt, q);
            predictAxis(ay, dt, q);

            const m = toMeters(lat, lng);
            const dx = m.x - ax.p, dy = m.y - ay.p;
            const dist = Math.hypot(dx, dy);
            const mahal = (dx * dx) / (ax.p00 + r) + (dy * dy) / (ay.p00 + r);
            const hardDist = MAX_SPEED * Math.max(dt, 1) + 3 * acc + 20;

            if (mahal > GATE2 || dist > hardDist) {
                rejects++;
                if (rejects >= RESET_AFTER_REJECTS) {
                    reset(lat, lng, r);
                    lastTs = ts;
                    return { lat, lng, ok: true, reset: true };
                }
                const out = toLatLng(ax.p, ay.p);
                return { lat: out.lat, lng: out.lng, ok: false };
            }

            rejects = 0;
            updateAxis(ax, m.x, r);
            updateAxis(ay, m.y, r);

            if (Math.hypot(ax.p, ay.p) > REBASE_METERS) {
                const out = toLatLng(ax.p, ay.p);
                setRef(out.lat, out.lng);
                ax.p = 0; ay.p = 0;
            }
            const out = toLatLng(ax.p, ay.p);
            return { lat: out.lat, lng: out.lng, ok: true };
        }

        return { update };
    }

    const positionFilter = createGeoFilter();

    function watchPosition() {
        if (watching) return;
        watching = true;
        if (!navigator.geolocation) {
            STATUS.textContent = 'مرورگر شما از موقعیت مکانی پشتیبانی نمی‌کند.';
            return;
        }
        navigator.geolocation.watchPosition(
            pos => {
                const smoothed = positionFilter.update(
                    pos.coords.latitude,
                    pos.coords.longitude,
                    pos.coords.accuracy,
                    Number.isFinite(pos.timestamp) ? pos.timestamp : Date.now()
                );
                const firstFix = myPos === null;
                myPos = { lat: smoothed.lat, lng: smoothed.lng };
                const latlng = [myPos.lat, myPos.lng];

                if (!HAS_GROUP) {
                    if (!selfMarker) {
                        selfMarker = L.circleMarker(latlng, {
                            radius: 7,
                            color: '#ffffff',
                            weight: 2,
                            fillColor: '#2563eb',
                            fillOpacity: 1
                        }).addTo(map).bindPopup('موقعیت شما');
                    } else {
                        selfMarker.setLatLng(latlng);
                    }
                }

                if (firstFix) {
                    map.setView(latlng, Math.max(map.getZoom(), 15), { animate: true });
                } else {
                    keepCentered();
                }
                if (!HAS_GROUP) recordHistoryPoint(myPos.lat, myPos.lng);
                sync();
            },
            err => { STATUS.textContent = 'خطا در دریافت موقعیت: ' + err.message; },
            { enableHighAccuracy: true, maximumAge: 4000, timeout: 10000 }
        );
    }

    window.addEventListener('online', () => { sync(); if (routeRev) loadRoute(); });
    window.addEventListener('offline', () => { STATUS.textContent = 'اتصال اینترنت قطع شده است.'; markStale(true); });

    const tick = setInterval(() => {
        if (myPos) sync(); else watchPosition();
        // داده‌ی روی نقشه بیش از پنجره‌ی فعالیت سرور (۲۰ ثانیه) قدیمی شده است.
        if (lastOkAt && Date.now() - lastOkAt > Math.max(20000, SYNC_INTERVAL_MS + 5000)) markStale(true);
    }, SYNC_INTERVAL_MS);

    const historyMinLabel = document.getElementById('history-min-label');
    if (historyMinLabel) historyMinLabel.textContent = faNum(HISTORY_MIN_DISTANCE);
    loadHistoryDates();
    hydrate();
    loadVoiceList();
    watchPosition();
    map.setView([21.4735, 39.1832], 5);
</script>
    @include("partials.pwa-sw")
</body>
</html>
