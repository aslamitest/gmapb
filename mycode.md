برای اینکه کاربر فقط با نگه‌داشتن انگشت روی دکمه ضبط کند و 
با برداشتن انگشت صدا به‌صورت خودکار ارسال شود، از ترکیب 
رویدادهای pointerdown / pointerup (که هم ماوس و هم لمس را 
پوشش می‌دهد) استفاده می‌کنیم. این روش روی موبایل و دسکتاپ 
کار می‌کند. 🎙️ کد کامل سمت کلاینت (HTML + JS) ```html 
<button id="recordBtn" class="record-btn">
    🎤 نگه دارید و صحبت کنید </button> <div 
id="status"></div> <script> const btn = 
document.getElementById('recordBtn'); const statusEl = 
document.getElementById('status'); let mediaRecorder = 
null; let audioChunks = []; let stream = null; let 
isRecording = false;
// شروع ضبط هنگام فشار دادن
async function startRecording(e) { if (isRecording) 
    return; e.preventDefault(); // جلوگیری از انتخاب متن 
    روی موبایل try {
        stream = await 
        navigator.mediaDevices.getUserMedia({ audio: true 
        });
        mediaRecorder = new MediaRecorder(stream); 
        audioChunks = []; mediaRecorder.ondataavailable = 
        (event) => {
            if (event.data.size > 0) 
            audioChunks.push(event.data);
        };
        // وقتی ضبط متوقف شد، به‌صورت خودکار ارسال کن
        mediaRecorder.onstop = sendAudio; 
        mediaRecorder.start(); isRecording = true; 
        btn.classList.add('recording'); 
        statusEl.textContent = 'در حال ضبط...';
    } catch (err) {
        console.error('خطا در دسترسی به میکروفون:', err); 
        statusEl.textContent = 'دسترسی به میکروفون ممکن 
        نشد.';
    }
}
// توقف ضبط هنگام برداشتن انگشت/ماوس
function stopRecording(e) { if (!isRecording || 
    !mediaRecorder) return;
    e.preventDefault(); mediaRecorder.stop(); // این کار 
    onstop را صدا می‌زند isRecording = false; 
    btn.classList.remove('recording'); 
    statusEl.textContent = 'در حال ارسال...';
    // آزادسازی میکروفون
    if (stream) { stream.getTracks().forEach(t => 
        t.stop()); stream = null;
    }
}
// ارسال خودکار فایل به لاراول
async function sendAudio() { if (audioChunks.length === 
    0) {
        statusEl.textContent = 'صدایی ضبط نشد.'; return;
    }
    const blob = new Blob(audioChunks, { type: 
    'audio/webm' }); const formData = new FormData(); 
    formData.append('audio', blob, 'recording.webm'); try 
    {
        const res = await fetch('/api/upload-audio', { 
            method: 'POST', body: formData, headers: {
                'X-CSRF-TOKEN': 
                document.querySelector('meta[name="csrf-token"]').content, 
                'Accept': 'application/json',
            },
        });
        const data = await res.json(); if (res.ok) { 
            statusEl.textContent = '✅ ارسال شد: ' + 
            data.path;
            // اگر می‌خواهید صوت را فوراً پخش کنید: 
            // playAudio(data.path);
        } else {
            statusEl.textContent = '❌ خطا در ارسال.'; 
            console.error(data);
        }
    } catch (err) {
        console.error(err); statusEl.textContent = '❌ 
        خطای شبکه.';
    }
}
// اتصال رویدادها — pointer برای پوشش ماوس و لمس
btn.addEventListener('pointerdown', startRecording); 
btn.addEventListener('pointerup', stopRecording); 
btn.addEventListener('pointercancel', stopRecording); 
btn.addEventListener('pointerleave', stopRecording); // 
اگر انگشت از دکمه خارج شد
// جلوگیری از منوی راست‌کلیک طولانی روی موبایل
btn.addEventListener('contextmenu', e => 
e.preventDefault()); </script> ``` 📌 نکات مهم درباره این 
پیاده‌سازی · pointerdown / pointerup به‌جای mousedown / 
touchstart استفاده شده تا با یک کد، هم دسکتاپ و هم موبایل 
پوشش داده شود. · pointerleave و pointercancel هم مدیریت 
شده‌اند تا اگر کاربر انگشتش را از دکمه بیرون بکشد یا 
سیستم‌عامل رویداد را لغو کند، ضبط به‌درستی متوقف و ارسال 
شود. · e.preventDefault() در pointerdown از انتخاب متن و 
اسکرول ناخواسته روی موبایل جلوگیری می‌کند. · ارسال خودکار: 
با قرار دادن تابع sendAudio روی mediaRecorder.onstop، 
به‌محض توقف ضبط، آپلود به‌صورت خودکار انجام می‌شود و کاربر 
کار دیگری لازم نیست انجام دهد. 🎨 استایل پیشنهادی دکمه 
(CSS) ```css .record-btn {
    padding: 16px 32px; border: none; border-radius: 
    50px; background: #4a90d9; color: white; font-size: 
    16px; cursor: pointer; touch-action: none; /* جلوگیری 
    از اسکرول هنگام نگه‌داشتن */ user-select: none; 
    -webkit-user-select: none; -webkit-touch-callout: 
    none;
}
.record-btn.recording { background: #e74c3c; box-shadow: 
    0 0 0 6px rgba(231, 76, 60, 0.3);
}
``` 🔒 سمت لاراول (همان کد قبلی، با کمی بهبود) کنترلر 
لاراول همان است که قبلاً نوشتیم. فقط مطمئن شوید مسیر route 
با /api/upload-audio یکی باشد: ```php
// routes/api.php
Route::post('/upload-audio', [AudioController::class, 
'upload']); ``` ```php
// app/Http/Controllers/AudioController.php
public function upload(Request $request) { 
    $request->validate([
        'audio' => 
        'required|file|mimes:webm,ogg,mp3,wav,m4a|max:10240',
    ]); $path = $request->file('audio')->store('audio'); 
    return response()->json([
        'path' => $path, 'url' => Storage::url($path), 
    ]);
}
``` ⚠️ نکات مرورگری و محیط واقعی · HTTPS الزامی است: 
getUserMedia فقط در https:// یا localhost کار می‌کند. روی 
دامنه واقعی حتماً SSL فعال باشد. · پشتیبانی از فرمت: بیشتر 
مرورگرهای مدرن audio/webm تولید می‌کنند (Safari جدید هم 
پشتیبانی می‌کند، ولی در iOS قدیمی ممکن است نیاز به 
fallback به audio/mp4 داشته باشید). اگر به MP3 نیاز 
دارید، می‌توانید سمت سرور با ffmpeg تبدیل کنید:
  ```bash ffmpeg -i recording.webm -codec:a libmp3lame 
  recording.mp3 ```
· مدت ضبط: بهتر است یک تایمر یا حداکثر مدت (مثلاً ۶۰ 
ثانیه) اضافه کنید تا کاربر ناخواسته فایل بزرگ ارسال نکند:
  ```javascript
  // در startRecording بعد از mediaRecorder.start():
  setTimeout(() => { if (isRecording) stopRecording(new 
  Event('auto')); }, 60000); ```
· نمایش پیشرفت آپلود: برای فایل‌های بزرگ‌تر می‌توانید از 
XMLHttpRequest با رویداد progress استفاده کنید تا درصد 
آپلود را نشان دهید.
با این ساختار، تجربه کاربری دقیقاً همان چیزی است که خواستید: یک دکمه، نگه‌داشتن برای ضبط، برداشتن برای ارسال خودکار.
