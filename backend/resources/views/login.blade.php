<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ورود به گروه</title>
    <style>
        body { margin:0; font-family:system-ui, sans-serif; background:#0f172a; color:#e2e8f0; display:flex; min-height:100vh; }
        .card { margin:auto; width:min(420px, 92vw); background:#1e293b; border:1px solid #334155; border-radius:16px; padding:1.5rem; }
        h1 { font-size:1.4rem; margin-top:0; }
        label { display:block; margin:.9rem 0 .3rem; font-size:.9rem; color:#94a3b8; }
        input { width:100%; box-sizing:border-box; padding:.7rem .8rem; border-radius:10px; border:1px solid #334155;
                background:#0f172a; color:#e2e8f0; font-size:1rem; }
        button { width:100%; margin-top:1.3rem; padding:.8rem; border:0; border-radius:10px; background:#2563eb;
                 color:#fff; font-size:1.05rem; cursor:pointer; }
        .err { color:#f87171; font-size:.85rem; margin-top:.4rem; }
        #scan-backdrop { position:fixed; inset:0; z-index:1400; background:rgba(0,0,0,.6); opacity:0; visibility:hidden;
                         transition:opacity .2s ease, visibility .2s ease; }
        #scan-backdrop.show { opacity:1; visibility:visible; }
        #scan-modal { position:fixed; top:50%; left:50%; z-index:1450; width:min(92vw, 360px); box-sizing:border-box;
                      transform:translate(-50%,-50%); background:#1e293b; border:1px solid #475569; border-radius:16px;
                      padding:1rem; color:#e2e8f0; box-shadow:0 12px 40px rgba(0,0,0,.6); text-align:center;
                      opacity:0; visibility:hidden; transition:opacity .2s ease, visibility .2s ease; }
        #scan-modal.show { opacity:1; visibility:visible; }
        #scan-video { display:block; width:100%; border-radius:10px; background:#000; }
        #scan-msg { font-size:.85rem; color:#94a3b8; margin-top:.6rem; min-height:1.2rem; }
        #scan-actions { display:flex; gap:6px; margin-top:.5rem; }
        #scan-actions button { flex:1; margin-top:0; font-size:.85rem; padding:.55rem .4rem; }
        #scan-actions button.secondary { background:#1e293b; border:1px solid #475569; color:#e2e8f0; }
        a.back { display:inline-block; margin-top:1rem; color:#94a3b8; font-size:.9rem; }
    </style>
    @include("partials.pwa-head")
</head>
<body>
<form class="card" method="POST" action="{{ route('login', [], false) }}">
    @csrf
    <h1>ورود به گروه</h1>
    <label for="member_name">نام شما</label>
    <input id="member_name" name="member_name" value="{{ old('member_name') }}" required>
    @error('member_name')<div class="err">{{ $message }}</div>@enderror

    <label for="group_name">نام گروه</label>
    <input id="group_name" name="group_name" value="{{ old('group_name', $groupName) }}" maxlength="100" required>
    @error('group_name')<div class="err">{{ $message }}</div>@enderror

    <label for="group_code">کد تایید گروه</label>
    <input id="group_code" name="group_code" value="{{ old('group_code', $groupCode) }}" maxlength="50" required>
    @error('group_code')<div class="err">{{ $message }}</div>@enderror

    <button type="button" id="scan-open">اسکن کد QR</button>
    <button type="submit">ورود به نقشه</button>
    <a class="back" href="{{ route('home', [], false) }}">بازگشت</a>
</form>
<div id="scan-backdrop"></div>
<div id="scan-modal" role="dialog" aria-modal="true" aria-labelledby="scan-title" aria-hidden="true">
    <b id="scan-title">اسکن کد گروه</b>
    <video id="scan-video" playsinline muted></video>
    <canvas id="scan-canvas" hidden></canvas>
    <div id="scan-msg">دوربین در حال آماده شدن…</div>
    <div id="scan-actions">
        <button type="button" id="scan-close" class="secondary">بستن</button>
    </div>
</div>
<script src="/vendor/jsqr/jsQR.min.js"></script>
<script>
    const SCAN_OPEN = document.getElementById('scan-open');
    const SCAN_MODAL = document.getElementById('scan-modal');
    const SCAN_BACKDROP = document.getElementById('scan-backdrop');
    const SCAN_VIDEO = document.getElementById('scan-video');
    const SCAN_CANVAS = document.getElementById('scan-canvas');
    const SCAN_MSG = document.getElementById('scan-msg');
    let scanStream = null;
    let scanFrame = null;

    function setScanModal(open) {
        SCAN_MODAL.classList.toggle('show', open);
        SCAN_BACKDROP.classList.toggle('show', open);
        SCAN_MODAL.setAttribute('aria-hidden', open ? 'false' : 'true');
    }
    function stopScan() {
        if (scanFrame) { cancelAnimationFrame(scanFrame); scanFrame = null; }
        if (scanStream) { scanStream.getTracks().forEach((t) => t.stop()); scanStream = null; }
        SCAN_VIDEO.srcObject = null;
    }
    function closeScan() { stopScan(); setScanModal(false); }
    function applyScan(text) {
        let name = '';
        let code = '';
        try {
            const url = new URL(text);
            name = url.searchParams.get('group_name') || '';
            code = url.searchParams.get('group_code') || '';
        } catch (_) {
            for (const line of String(text).split('\n')) {
                if (line.startsWith('گروه:')) name = line.slice(5).trim();
                if (line.startsWith('کد تایید:')) code = line.slice(9).trim();
            }
        }
        if (!name || !code) return false;
        document.getElementById('group_name').value = name;
        document.getElementById('group_code').value = code;
        return true;
    }
    function tickScan() {
        if (!SCAN_MODAL.classList.contains('show')) return;
        if (SCAN_VIDEO.readyState === SCAN_VIDEO.HAVE_ENOUGH_DATA && SCAN_VIDEO.videoWidth > 0 && typeof jsQR !== 'undefined') {
            const w = Math.min(SCAN_VIDEO.videoWidth, 640);
            const h = Math.round(SCAN_VIDEO.videoHeight * w / SCAN_VIDEO.videoWidth);
            SCAN_CANVAS.width = w;
            SCAN_CANVAS.height = h;
            const ctx = SCAN_CANVAS.getContext('2d', { willReadFrequently: true });
            ctx.drawImage(SCAN_VIDEO, 0, 0, w, h);
            const image = ctx.getImageData(0, 0, w, h);
            const found = jsQR(image.data, w, h);
            if (found && applyScan(found.data)) {
                SCAN_MSG.textContent = 'مشخصات گروه وارد شد.';
                closeScan();
                document.getElementById('member_name').focus();
                return;
            }
        }
        scanFrame = requestAnimationFrame(tickScan);
    }
    SCAN_OPEN.addEventListener('click', async () => {
        setScanModal(true);
        SCAN_MSG.textContent = 'دوربین در حال آماده شدن…';
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia || typeof jsQR === 'undefined') {
            SCAN_MSG.textContent = 'اسکن کد QR در این مرورگر در دسترس نیست.';
            return;
        }
        try {
            stopScan();
            scanStream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
            SCAN_VIDEO.srcObject = scanStream;
            await SCAN_VIDEO.play();
            SCAN_MSG.textContent = 'کد QR را جلوی دوربین بگیرید.';
            tickScan();
        } catch (_) {
            SCAN_MSG.textContent = 'دسترسی به دوربین ممکن نشد.';
        }
    });
    document.getElementById('scan-close').addEventListener('click', closeScan);
    SCAN_BACKDROP.addEventListener('click', closeScan);
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && SCAN_MODAL.classList.contains('show')) closeScan();
    });
</script>
    @include("partials.pwa-sw")
</body>
</html>
