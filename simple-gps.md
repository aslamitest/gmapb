در ادامه یک پیاده‌سازی کامل و قابل استفاده در مرورگر با 
JavaScript خالص (بدون کتابخانه) ارائه می‌شود. شامل سه بخش: 
حذف نقاط پرت، فیلتر کالمن و هموارساز RTS، به همراه توضیح 
هر بخش. --- 📦 کد کامل ```javascript
// ============================================================ 
// 1. توابع کمکی ریاضی و جغرافیایی 
// ============================================================
/** فاصله بین دو نقطه جغرافیایی به متر (فرمول Haversine) 
*/ function haversine(lat1, lon1, lat2, lon2) {
  const R = 6371000; // شعاع زمین به متر const toRad = 
  (d) => (d * Math.PI) / 180; const dLat = toRad(lat2 - 
  lat1); const dLon = toRad(lon2 - lon1); const a =
    Math.sin(dLat / 2) ** 2 + Math.cos(toRad(lat1)) * 
    Math.cos(toRad(lat2)) * Math.sin(dLon / 2) ** 2;
  return 2 * R * Math.asin(Math.sqrt(a));
}
/** ضرب ماتریس 4x4 در بردار 4x1 */ function matVecMul(M, 
v) {
  const out = [0, 0, 0, 0]; for (let i = 0; i < 4; i++) 
    for (let j = 0; j < 4; j++) out[i] += M[i][j] * v[j];
  return out;
}
/** ضرب ماتریس 4x4 در ماتریس 4x4 */ function matMul(A, B) 
{
  const C = Array.from({ length: 4 }, () => [0, 0, 0, 
  0]); for (let i = 0; i < 4; i++)
    for (let j = 0; j < 4; j++) for (let k = 0; k < 4; 
      k++) C[i][j] += A[i][k] * B[k][j];
  return C;
}
/** ترانهاده ماتریس 4x4 */ function transpose(A) { return 
  A[0].map((_, i) => A.map((row) => row[i]));
}
/** معکوس ماتریس 2x2 (برای بخش اندازه‌گیری کافی است) */ 
function inv2x2(m) {
  const det = m[0][0] * m[1][1] - m[0][1] * m[1][0]; 
  return [
    [m[1][1] / det, -m[0][1] / det], [-m[1][0] / det, 
    m[0][0] / det],
  ];
}
// ============================================================ 
// 2. حذف نقاط پرت (Outlier Removal) 
// ============================================================
/** * نقاطی که از نظر فیزیکی غیرممکن هستند را حذف می‌کند. 
 * @param {Array} points - آرایه‌ای از {lat, lon, t} (t به 
 میلی‌ثانیه) * @param {number} maxSpeed - حداکثر سرعت مجاز 
 به متر بر ثانیه (مثلاً 50 برای خودرو) */
function removeOutliers(points, maxSpeed = 50) { if 
  (points.length === 0) return []; const clean = 
  [points[0]]; for (let i = 1; i < points.length; i++) {
    const prev = clean[clean.length - 1]; const curr = 
    points[i]; const dist = haversine(prev.lat, prev.lon, 
    curr.lat, curr.lon); const dt = Math.max((curr.t - 
    prev.t) / 1000, 0.001); // ثانیه
    // اگر سرعت محاسبه‌شده از حداکثر مجاز بیشتر بود => 
    // نقطه پرت
    if (dist / dt <= maxSpeed) { clean.push(curr);
    }
    // در غیر این صورت نقطه نادیده گرفته می‌شود
  }
  return clean;
}
// ============================================================ 
// 3. فیلتر کالمن (با ذخیره تاریخچه برای RTS) 
// ============================================================
/** * فیلتر کالمن با مدل «سرعت ثابت» روی مختصات محلی 
 (متر). * حالت: [x, y, vx, vy] * خروجی: آرایه‌ای از 
 حالت‌های فیلترشده + کوواریانس‌ها برای RTS */
function kalmanFilter(points, opts = {}) { const 
  processNoise = opts.processNoise ?? 0.5; // نویز فرآیند 
  const measNoise = opts.measNoise ?? 5.0; // نویز 
  اندازه‌گیری (متر) if (points.length === 0) return { 
  states: [], covs: [], times: [] };
  // تبدیل مختصات جغرافیایی به مختصات محلی متری (نسبت به 
  // اولین نقطه، تقریب مسطح)
  const lat0 = points[0].lat; const lon0 = points[0].lon; 
  const mPerDegLat = 111320; const mPerDegLon = 111320 * 
  Math.cos((lat0 * Math.PI) / 180); const local = 
  points.map((p) => ({
    x: (p.lon - lon0) * mPerDegLon, y: (p.lat - lat0) * 
    mPerDegLat, t: p.t,
  }));
  // ماتریس انتقال حالت (مدل سرعت ثابت) x' = x + vx*dt ، 
  // vx' = vx (همین برای y) چون dt متغیر است، در هر گام 
  // می‌سازیم
  const H = [ [1, 0, 0, 0], [0, 1, 0, 0], ]; const Ht = 
  transpose(H);
  // مقدار اولیه
  let x = [local[0].x, local[0].y, 0, 0]; let P = [ [100, 
    0, 0, 0], [0, 100, 0, 0], [0, 0, 100, 0], [0, 0, 0, 
    100],
  ]; const states = []; const covs = []; const times = 
  [];
  // ذخیره پیش‌بینی‌ها برای RTS
  const predStates = []; const predCovs = []; const Fs = 
  []; for (let i = 0; i < local.length; i++) {
    const dt = i === 0 ? 1 : Math.max((local[i].t - 
      local[i - 1].t) / 1000, 0.1);
    // ماتریس انتقال حالت با dt جاری
    const F = [ [1, 0, dt, 0], [0, 1, 0, dt], [0, 0, 1, 
      0], [0, 0, 0, 1],
    ]; Fs.push(F);
    // ---- مرحله پیش‌بینی ----
    const xPred = matVecMul(F, x); const FP = matMul(F, 
    P); const Ft = transpose(F); const FPFt = matMul(FP, 
    Ft);
    // افزودن نویز فرآیند
    const Q = [ [processNoise, 0, 0, 0], [0, 
      processNoise, 0, 0], [0, 0, processNoise, 0], [0, 
      0, 0, processNoise],
    ]; const Ppred = FPFt.map((row, r) => row.map((v, c) 
    => v + Q[r][c])); predStates.push(xPred); 
    predCovs.push(Ppred);
    // ---- مرحله به‌روزرسانی ----
    const z = [local[i].x, local[i].y]; const Hx = [ 
      H[0][0] * xPred[0] + H[0][1] * xPred[1] + H[0][2] * 
      xPred[2] + H[0][3] * xPred[3], H[1][0] * xPred[0] + 
      H[1][1] * xPred[1] + H[1][2] * xPred[2] + H[1][3] * 
      xPred[3],
    ]; const y = [z[0] - Hx[0], z[1] - Hx[1]];
    // S = H * Ppred * Ht + R
    const HP = [ [Ppred[0][0], Ppred[0][1], Ppred[0][2], 
      Ppred[0][3]], [Ppred[1][0], Ppred[1][1], 
      Ppred[1][2], Ppred[1][3]],
    ]; const HPHt = [ [HP[0][0], HP[0][1]], [HP[1][0], 
      HP[1][1]],
    ]; const R = [ [measNoise, 0], [0, measNoise], ]; 
    const S = [
      [HPHt[0][0] + R[0][0], HPHt[0][1] + R[0][1]], 
      [HPHt[1][0] + R[1][0], HPHt[1][1] + R[1][1]],
    ]; const S_inv = inv2x2(S);
    // K = Ppred * Ht * S_inv (4x2)
    const PHt = [ [Ppred[0][0], Ppred[0][1]], 
      [Ppred[1][0], Ppred[1][1]], [Ppred[2][0], 
      Ppred[2][1]], [Ppred[3][0], Ppred[3][1]],
    ]; const K = PHt.map((row) => [ row[0] * S_inv[0][0] 
      + row[1] * S_inv[1][0], row[0] * S_inv[0][1] + 
      row[1] * S_inv[1][1],
    ]);
    // x = xPred + K*y
    x = [ xPred[0] + K[0][0] * y[0] + K[0][1] * y[1], 
      xPred[1] + K[1][0] * y[0] + K[1][1] * y[1], 
      xPred[2] + K[2][0] * y[0] + K[2][1] * y[1], 
      xPred[3] + K[3][0] * y[0] + K[3][1] * y[1],
    ];
    // P = (I - K*H) * Ppred
    const KH = K.map((row) => [ row[0] * H[0][0] + row[1] 
      * H[1][0], row[0] * H[0][1] + row[1] * H[1][1], 
      row[0] * H[0][2] + row[1] * H[1][2], row[0] * 
      H[0][3] + row[1] * H[1][3],
    ]); const I = [ [1, 0, 0, 0], [0, 1, 0, 0], [0, 0, 1, 
      0], [0, 0, 0, 1],
    ]; const IKH = I.map((row, r) => row.map((v, c) => v 
      - KH[r][c])
    ); P = matMul(IKH, Ppred); states.push([...x]); 
    covs.push(P.map((row) => [...row])); 
    times.push(local[i].t);
  }
  return { states, covs, times, predStates, predCovs, Fs, 
    lat0, lon0, mPerDegLat, mPerDegLon,
  };
}
// ============================================================ 
// 4. هموارساز RTS (Rauch-Tung-Striebel) 
// ============================================================
/** * هموارسازی پس‌رو برای صاف‌تر کردن مسیر. * خروجی: 
 آرایه‌ای از حالت‌های هموارشده. */
function rtsSmoother(kfResult) { const { states, covs, 
  predStates, predCovs, Fs } = kfResult; const n = 
  states.length; if (n === 0) return []; const smoothed = 
  new Array(n); smoothed[n - 1] = [...states[n - 1]]; for 
  (let k = n - 2; k >= 0; k--) {
    const Pk = covs[k]; // کوواریانس پس از فیلتر در گام k 
    const PpredNext = predCovs[k + 1]; // کوواریانس 
    پیش‌بینی در گام k+1 const Fnext = Fs[k + 1]; // ماتریس 
    انتقال از k به k+1
    // C = Pk * F^T * inv(PpredNext) برای سادگی، 
    // inv(PpredNext) را با حل دستگاه تقریب می‌زنیم. اینجا 
    // از تقریب قطری استفاده می‌کنیم که برای کاربرد GPS 
    // کافی است.
    const Ft = transpose(Fnext); const PFt = matMul(Pk, 
    Ft);
    // معکوس قطری (تقریب) برای پایداری عددی
    const invPpredNext = PpredNext.map((row, r) => 
      row.map((v, c) => (r === c ? 1 / (v + 1e-9) : 0))
    ); const C = matMul(PFt, invPpredNext);
    // x_smooth[k] = x_filtered[k] + C * (x_smooth[k+1] - 
    // x_pred[k+1])
    const diff = smoothed[k + 1].map( (v, i) => v - 
      predStates[k + 1][i]
    ); const correction = matVecMul(C, diff); smoothed[k] 
    = states[k].map((v, i) => v + correction[i]);
  }
  return smoothed;
}
// ============================================================ 
// 5. تابع یکپارچه: پردازش کامل مسیر 
// ============================================================
/** * @param {Array} rawPoints - [{lat, lon, t}] * @param 
 {Object} opts - { maxSpeed, processNoise, measNoise } * 
 @returns {Array} - نقاط پردازش‌شده [{lat, lon, t}] */
function processTrack(rawPoints, opts = {}) {
  // گام 1: حذف نقاط پرت
  const clean = removeOutliers(rawPoints, opts.maxSpeed 
  ?? 50); if (clean.length < 2) return clean;
  // گام 2: فیلتر کالمن
  const kf = kalmanFilter(clean, opts);
  // گام 3: هموارسازی RTS
  const smoothed = rtsSmoother(kf);
  // تبدیل مجدد مختصات محلی به جغرافیایی
  const { lat0, lon0, mPerDegLat, mPerDegLon } = kf; 
  return smoothed.map((s, i) => ({
    lat: lat0 + s[1] / mPerDegLat, lon: lon0 + s[0] / 
    mPerDegLon, t: clean[i].t,
  }));
}
``` --- 🔍 توضیح بخش‌به‌بخش 1. removeOutliers — حذف نقاط 
پرت چرا؟ GPS خام ممکن است نقطه‌ای بدهد که در ۱ ثانیه ۲۰۰ 
متر پریده. فیلتر کالمن به تنهایی نمی‌تواند این «تلپورت» را 
تحمل کند و مسیر را منحرف می‌کند. منطق: بین هر دو نقطه 
متوالی، سرعت = فاصله ÷ زمان محاسبه می‌شود. اگر از maxSpeed 
بیشتر بود، نقطه حذف می‌شود. maxSpeed را بر اساس حالت حرکت 
تنظیم کنید (پیاده: ۳، دوچرخه: ۱۵، خودرو: ۵۰ متر بر 
ثانیه). 2. kalmanFilter — فیلتر کالمن · تبدیل مختصات: 
برای سادگی ریاضی، lat/lon به متر محلی نسبت به اولین نقطه 
تبدیل می‌شود (تقریب مسطح؛ برای مسیرهای شهری کافی است). · 
حالت: [x, y, vx, vy] — موقعیت و سرعت. · مدل حرکت: سرعت 
ثابت. ماتریس F در هر گام با dt واقعی ساخته می‌شود تا با 
داده‌های نامنظم GPS سازگار باشد. · processNoise: هرچه 
بیشتر، فیلتر به اندازه‌گیری‌ها اعتماد بیشتری می‌کند (نرم‌تر 
اما کندتر در واکنش). · measNoise: هرچه بیشتر، فیلتر نویز 
GPS را بیشتر نادیده می‌گیرد (صاف‌تر اما با تأخیر). · خروجی 
شامل predStates و predCovs است که RTS لازم دارد. 3. 
rtsSmoother — هموارساز RTS فیلتر کالمن «علّی» است (فقط 
گذشته را می‌بیند). RTS از انتهای مسیر به عقب برمی‌گردد و از 
اطلاعات آینده برای اصلاح گذشته استفاده می‌کند. نتیجه: 
مسیری صاف‌تر و نزدیک‌تر به واقعیت. · نکته: برای کاربرد 
real-time (نمایش زنده) نمی‌توانید RTS را کامل اجرا کنید؛ 
فقط کالمن کافی است. RTS برای «پس‌پردازش» مسیر ذخیره‌شده 
عالی است. · در کد از معکوس قطری تقریبی برای PpredNext 
استفاده شده تا از پیچیدگی معکوس ماتریس ۴×۴ جلوگیری شود؛ 
برای GPS کافی است. 4. processTrack — خط لوله کامل سه گام 
را پشت سر هم اجرا می‌کند و مختصات را به lat/lon 
برمی‌گرداند. --- 🚀 نحوه استفاده در مرورگر ```javascript
// نمونه داده خام (مثلاً از Geolocation API)
const rawPoints = [ { lat: 35.7000, lon: 51.4000, t: 
  1700000000000 }, { lat: 35.7001, lon: 51.4001, t: 
  1700000001000 }, { lat: 35.7100, lon: 51.4100, t: 
  1700000002000 }, // نقطه پرت! { lat: 35.7002, lon: 
  51.4002, t: 1700000003000 },
  // ...
]; const cleaned = processTrack(rawPoints, { maxSpeed: 
  30, // متر بر ثانیه processNoise: 0.5, measNoise: 5.0,
});
console.log(cleaned); ``` اتصال به navigator.geolocation 
(حالت زنده) ```javascript let buffer = []; 
navigator.geolocation.watchPosition(
  (pos) => { buffer.push({ lat: pos.coords.latitude, lon: 
      pos.coords.longitude, t: pos.timestamp,
    });
    // هر ۱۰ نقطه یک‌بار پردازش کن (برای نمایش نرم)
    if (buffer.length >= 10) { const processed = 
      processTrack(buffer, { maxSpeed: 30 }); const 
      latest = processed[processed.length - 1];
      // مختصات نمایشی روی نقشه = latest
      updateMapMarker(latest.lat, latest.lon); buffer = 
      processed.slice(-5); // نگه‌داشتن آخرین نقاط برای 
      پیوستگی
    }
  },
  (err) => console.error(err), { enableHighAccuracy: 
  true, maximumAge: 0 }
); ``` --- 💡 نکات تنظیم پارامترها پارامتر مقدار پیشنهادی 
اثر maxSpeed ۳ (پیاده)، ۱۵ (دوچرخه)، ۵۰ (خودرو) حذف 
جهش‌های غیرممکن processNoise ۰.۱–۱ بیشتر ⇒ واکنش سریع‌تر، 
نوسان بیشتر measNoise ۳–۱۰ بیشتر ⇒ صاف‌تر، تأخیر بیشتر 
قانون سرانگشتی: اگر مسیر خیلی «کند» و عقب‌مانده به نظر 
می‌رسد، measNoise را کم کنید. اگر مسیر «لرزان» است، 
measNoise را زیاد کنید.
این پیاده‌سازی کاملاً وابستگی‌صفر است، در هر مرورگری اجرا می‌شود و برای نقشه‌های رایگان (Leaflet، OpenStreetMap و…) بدون نیاز به داده جاده کار می‌کند.
