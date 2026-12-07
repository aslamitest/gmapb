package com.gmap

import android.Manifest
import android.annotation.SuppressLint
import android.app.AlertDialog
import android.content.*
import android.content.pm.PackageManager
import android.location.Location
import android.location.LocationListener
import android.location.LocationManager
import android.hardware.Sensor
import android.hardware.SensorEventListener
import android.hardware.SensorManager
import android.media.MediaPlayer
import android.media.MediaRecorder
import android.net.Uri
import android.os.*
import android.provider.Settings
import android.view.MotionEvent
import android.view.View
import android.webkit.WebSettings
import android.webkit.WebView
import android.webkit.WebViewClient
import android.widget.*
import androidx.appcompat.app.AppCompatActivity
import androidx.core.app.ActivityCompat
import androidx.core.content.ContextCompat
import androidx.drawerlayout.widget.DrawerLayout
import androidx.lifecycle.lifecycleScope
import com.gmap.data.LocalStore
import com.gmap.net.Api
import com.gmap.net.ApiException
import com.google.gson.JsonArray
import com.google.gson.JsonObject
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import java.io.File
import java.text.SimpleDateFormat
import java.util.*

class MainActivity : AppCompatActivity() {

    private lateinit var drawer: DrawerLayout
    private lateinit var webView: WebView
    private lateinit var statusBar: TextView
    private lateinit var groupInfo: TextView
    private lateinit var recordSwitch: Switch
    private lateinit var micBtn: ImageButton
    private lateinit var compassView: TextView
    private var sensorManager: SensorManager? = null
    private var accel: FloatArray? = null
    private var magnet: FloatArray? = null
    private val sensorListener = object : SensorEventListener {
        override fun onSensorChanged(event: android.hardware.SensorEvent) {
            if (event.sensor.type == android.hardware.Sensor.TYPE_ACCELEROMETER) accel = event.values.clone()
            if (event.sensor.type == android.hardware.Sensor.TYPE_MAGNETIC_FIELD) magnet = event.values.clone()
            val a = accel ?: return
            val m = magnet ?: return
            val R = FloatArray(9); val I = FloatArray(9)
            if (!SensorManager.getRotationMatrix(R, I, a, m)) return
            val o = FloatArray(3)
            SensorManager.getOrientation(R, o)
            val az = ((Math.toDegrees(o[0].toDouble()) + 360) % 360).toFloat()
            compassView.rotation = -az
        }
        override fun onAccuracyChanged(sensor: android.hardware.Sensor?, accuracy: Int) {}
    }

    private var locationManager: LocationManager? = null
    private var myLat: Double? = null
    private var myLng: Double? = null
    private var activeGroupId: Long? = null
    private var activeGroupName: String? = null
    private var isOwner: Boolean = false
    private var syncIntervalMs: Long = 10000
    private var historyEnabled: Boolean = false
    private var historyToken: String = ""
    private var memberToken: String = ""
    private var lastVoiceUrl: String? = null
    private var mediaPlayer: MediaPlayer? = null
    private var recorder: MediaRecorder? = null
    private var recordFile: File? = null
    private var isRecording = false
    private var pollHandler = Handler(Looper.getMainLooper())

    private val prefs by lazy { getSharedPreferences("gmap_native", Context.MODE_PRIVATE) }

    // voice sync
    private val heardAudioIds = mutableSetOf<Long>()
    private var lastAudioSeenMs: Long = 0L
    private var audioPrimed = false
    private val audioQueue: ArrayDeque<JsonObject> = ArrayDeque()
    private var audioPlaying = false
    private var audioMode: String = "auto" // auto | alert | silent

    private val pollRunnable = object : Runnable {
        override fun run() {
            pollGroup()
            pollAudio()
            pollHandler.postDelayed(this, syncIntervalMs.coerceAtLeast(5000))
        }
    }

    private val locListener = object : LocationListener {
        override fun onLocationChanged(location: Location) { onNewLocation(location) }
        override fun onProviderEnabled(provider: String) {}
        override fun onProviderDisabled(provider: String) {}
        @Deprecated("Deprecated") override fun onStatusChanged(provider: String?, status: Int, extras: Bundle?) {}
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        if (!Api.isLoggedIn(this)) { goAuth(); return }
        setContentView(R.layout.activity_main)

        drawer = findViewById(R.id.drawer_layout)
        webView = findViewById(R.id.map_webview)
        statusBar = findViewById(R.id.status_bar)
        groupInfo = findViewById(R.id.group_info)
        recordSwitch = findViewById(R.id.switch_record)
        micBtn = findViewById(R.id.btn_mic)
        compassView = findViewById(R.id.compass)
        sensorManager = getSystemService(Context.SENSOR_SERVICE) as? SensorManager

        setupWebMap()
        setupUi()
        ensurePermissions()
        startLocationUpdates()
        bootstrap()
    }

    private fun goAuth() {
        startActivity(Intent(this, AuthActivity::class.java))
        finish()
    }

    @SuppressLint("SetJavaScriptEnabled")
    private fun setupWebMap() {
        val s = webView.settings
        s.javaScriptEnabled = true
        s.domStorageEnabled = true
        s.cacheMode = WebSettings.LOAD_DEFAULT
        s.mixedContentMode = WebSettings.MIXED_CONTENT_COMPATIBILITY_MODE
        webView.webViewClient = object : WebViewClient() {
            override fun shouldInterceptRequest(view: WebView?, request: android.webkit.WebResourceRequest?): android.webkit.WebResourceResponse? {
                val url = request?.url?.toString() ?: return super.shouldInterceptRequest(view, request)
                val m = Regex("""https://[abc]\.tile\.openstreetmap\.org/(\d+)/(\d+)/(\d+)\.png""").find(url)
                if (m != null) {
                    val z = m.groupValues[1].toInt()
                    val x = m.groupValues[2].toInt()
                    val y = m.groupValues[3].toInt()
                    val cached = com.gmap.data.TileCache.get(this@MainActivity, z, x, y)
                    if (cached != null) {
                        return android.webkit.WebResourceResponse("image/png", null, cached.inputStream())
                    }
                    // try download and cache then serve
                    val ok = com.gmap.data.TileCache.downloadTile(this@MainActivity, z, x, y)
                    val f = com.gmap.data.TileCache.get(this@MainActivity, z, x, y)
                    if (ok && f != null) {
                        return android.webkit.WebResourceResponse("image/png", null, f.inputStream())
                    }
                }
                return super.shouldInterceptRequest(view, request)
            }
        }
        webView.addJavascriptInterface(MapBridge(), "AndroidBridge")
        webView.loadUrl("file:///android_asset/map.html")
    }

    inner class MapBridge {
        @android.webkit.JavascriptInterface
        fun onPickCount(count: Int) { runOnUiThread { statusBar.text = "نقطه انتخاب شده: $count (ذخیره/لغو از منو)" } }
        @android.webkit.JavascriptInterface
        fun onPickLimit() { runOnUiThread { toast("حداکثر ۹ نقطه") } }
    }

    private fun setupUi() {
        findViewById<ImageButton>(R.id.btn_menu).setOnClickListener { drawer.open() }
        findViewById<Button>(R.id.btn_auth).setOnClickListener {
            AlertDialog.Builder(this).setTitle("حساب").setMessage("خروج از حساب؟")
                .setPositiveButton("خروج") { _, _ ->
                    lifecycleScope.launch(Dispatchers.IO) { try { Api.post(this@MainActivity, "/api/app/logout", JsonObject()) } catch (_: Exception) {} }
                    Api.setToken(this, null); stopTrackingService(); goAuth()
                }.setNegativeButton("انصراف", null).show()
        }

        recordSwitch.isChecked = prefs.getBoolean("record_enabled", false)
        recordSwitch.setOnCheckedChangeListener { _, checked ->
            prefs.edit().putBoolean("record_enabled", checked).apply()
            toast(if (checked) "ثبت مسیر فعال شد" else "ثبت مسیر غیرفعال شد")
            updateTrackingService()
        }

        findViewById<Button>(R.id.btn_my_tracks).setOnClickListener { showTracks() }
        findViewById<Button>(R.id.btn_voices).setOnClickListener { showVoices() }
        findViewById<Button>(R.id.btn_voice_mode).setOnClickListener { cycleAudioMode() }
        findViewById<Button>(R.id.btn_group_settings).setOnClickListener { showGroupSettings() }
        findViewById<Button>(R.id.btn_group_route).setOnClickListener { showGroupRoute() }
        findViewById<Button>(R.id.btn_group_members).setOnClickListener { showMembers() }
        findViewById<Button>(R.id.btn_offline_map).setOnClickListener { showOfflineMapDialog() }

        micBtn.setOnClickListener { if (!isRecording) playLastVoice() }
        micBtn.setOnLongClickListener { startRecording(); true }
        micBtn.setOnTouchListener { _, ev ->
            if (ev.action == MotionEvent.ACTION_UP || ev.action == MotionEvent.ACTION_CANCEL) {
                if (isRecording) { stopRecordingAndSend(); return@setOnTouchListener true }
            }
            false
        }
    }

    private fun ensurePermissions() {
        val need = mutableListOf<String>()
        if (!hasPerm(Manifest.permission.ACCESS_FINE_LOCATION)) need += Manifest.permission.ACCESS_FINE_LOCATION
        if (!hasPerm(Manifest.permission.ACCESS_COARSE_LOCATION)) need += Manifest.permission.ACCESS_COARSE_LOCATION
        if (!hasPerm(Manifest.permission.RECORD_AUDIO)) need += Manifest.permission.RECORD_AUDIO
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU && !hasPerm(Manifest.permission.POST_NOTIFICATIONS)) need += Manifest.permission.POST_NOTIFICATIONS
        if (need.isNotEmpty()) ActivityCompat.requestPermissions(this, need.toTypedArray(), 1001)
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.Q && !hasPerm(Manifest.permission.ACCESS_BACKGROUND_LOCATION)) {
            // request later after foreground granted
        }
    }

    private fun hasPerm(p: String) = ContextCompat.checkSelfPermission(this, p) == PackageManager.PERMISSION_GRANTED

    @SuppressLint("MissingPermission")
    private fun startLocationUpdates() {
        val lm = getSystemService(Context.LOCATION_SERVICE) as? LocationManager ?: return
        locationManager = lm
        if (!hasPerm(Manifest.permission.ACCESS_FINE_LOCATION) && !hasPerm(Manifest.permission.ACCESS_COARSE_LOCATION)) return
        listOf(LocationManager.GPS_PROVIDER, LocationManager.NETWORK_PROVIDER).forEach { p ->
            try { if (lm.isProviderEnabled(p)) lm.requestLocationUpdates(p, 5000L, 5f, locListener, Looper.getMainLooper()) } catch (_: Exception) {}
        }
        try {
            val last = lm.getLastKnownLocation(LocationManager.GPS_PROVIDER) ?: lm.getLastKnownLocation(LocationManager.NETWORK_PROVIDER)
            if (last != null) onNewLocation(last)
        } catch (_: Exception) {}
    }

    private fun onNewLocation(loc: Location) {
        myLat = loc.latitude; myLng = loc.longitude
        val js = "setMyLocation(${loc.latitude},${loc.longitude},${loc.accuracy.toDouble()})"
        webView.evaluateJavascript(js, null)
        statusBar.text = "موقعیت: ${"%.5f".format(loc.latitude)}, ${"%.5f".format(loc.longitude)}"
        if (prefs.getBoolean("record_enabled", false)) {
            LocalStore.addPoint(this, loc.latitude, loc.longitude, System.currentTimeMillis())
        }
    }

    private fun bootstrap() {
        lifecycleScope.launch {
            try {
                val res = withContext(Dispatchers.IO) { Api.get(this@MainActivity, "/api/app/bootstrap") }
                applyBootstrap(res)
            } catch (e: ApiException) {
                if (e.code == 401) { goAuth(); return@launch }
                toast("خطا: ${e.message}")
            } catch (e: Exception) {
                toast("عدم اتصال به سرور")
            }
        }
    }

    private fun applyBootstrap(res: JsonObject) {
        val ag = res.getAsJsonObject("active_group")
        val am = res.getAsJsonObject("active_member")
        val hist = res.getAsJsonObject("history")
        syncIntervalMs = (res.get("sync_interval")?.asInt ?: 10) * 1000L
        if (hist != null) {
            historyEnabled = hist.get("enabled")?.asBoolean ?: false
            historyToken = hist.get("token")?.asString ?: ""
        }
        if (ag != null && am != null) {
            activeGroupId = ag.get("id").asLong
            activeGroupName = ag.get("name").asString
            isOwner = am.get("is_owner")?.asBoolean ?: false
            memberToken = am.get("token")?.asString ?: ""
            groupInfo.text = "گروه: $activeGroupName"
        } else {
            activeGroupId = null; activeGroupName = null; memberToken = ""
            groupInfo.text = "گروه: (عضو گروه نیستید)"
        }
        // reset voice sync state on group/bootstrap change
        heardAudioIds.clear(); audioQueue.clear(); audioPlaying = false; audioPrimed = false; lastAudioSeenMs = 0L
        updateTrackingService()
        pollHandler.removeCallbacks(pollRunnable)
        pollHandler.post(pollRunnable)
        handleInvitations(res)
    }

    private fun handleInvitations(res: JsonObject) {
        val inv = res.getAsJsonArray("invitations") ?: return
        if (inv.size() == 0) return
        val m = inv[0].asJsonObject
        val id = m.get("id").asLong
        val gname = m.get("group_name")?.asString ?: "گروه"
        val by = m.get("invited_by")?.asString ?: "کاربر"
        AlertDialog.Builder(this)
            .setTitle("دعوت به گروه")
            .setMessage("«$by» شما را به گروه «$gname» دعوت کرده است.")
            .setPositiveButton("پذیرش") { _, _ -> respondInvite(id, true) }
            .setNegativeButton("رد") { _, _ -> respondInvite(id, false) }
            .show()
    }

    private fun respondInvite(memberId: Long, accept: Boolean) {
        val path = "/api/app/group-invitations/$memberId/" + if (accept) "accept" else "reject"
        lifecycleScope.launch {
            try {
                withContext(Dispatchers.IO) { Api.post(this@MainActivity, path, JsonObject()) }
                toast(if (accept) "به گروه پیوستید" else "دعوت رد شد")
                bootstrap()
            } catch (e: ApiException) { toast(e.message) } catch (_: Exception) { toast("خطا") }
        }
    }

    private fun updateTrackingService() {
        val record = prefs.getBoolean("record_enabled", false)
        val gid = activeGroupId
        val shouldRun = (record || (gid != null && memberToken.isNotBlank())) && (hasPerm(Manifest.permission.ACCESS_FINE_LOCATION) || hasPerm(Manifest.permission.ACCESS_COARSE_LOCATION))
        if (!shouldRun) { stopTrackingService(); return }
        val cfg = TrackingConfig(
            groupId = gid ?: 0L,
            token = memberToken,
            url = if (gid != null) Api.baseUrl(this) + "/api/groups/$gid/location" else "",
            historyUrl = Api.baseUrl(this) + "/api/location-history/points",
            historyToken = historyToken,
            historyEnabled = record && historyToken.isNotBlank(),
            syncIntervalSeconds = (syncIntervalMs / 1000L).toInt().coerceIn(5, 3600)
        )
        TrackingPrefs.save(this, cfg)
        val intent = Intent(this, LocationSyncService::class.java).apply {
            putExtra("group_id", cfg.groupId)
            putExtra("token", cfg.token)
            putExtra("url", cfg.url)
            putExtra("history_url", cfg.historyUrl)
            putExtra("history_token", cfg.historyToken)
            putExtra("history_enabled", cfg.historyEnabled)
            putExtra("sync_interval", cfg.syncIntervalSeconds)
        }
        try { ContextCompat.startForegroundService(this, intent) } catch (_: Exception) {}
    }

    private fun stopTrackingService() {
        TrackingPrefs.clear(this)
        stopService(Intent(this, LocationSyncService::class.java))
    }

    private fun pollGroup() {
        if (activeGroupId == null) return
        pollGroupViaToken()
        pollRoute()
    }

    private fun pollGroupViaToken() {
        val gid = activeGroupId ?: return
        val token = memberToken
        if (token.isBlank()) return
        lifecycleScope.launch {
            try {
                val res = withContext(Dispatchers.IO) { syncWithToken(gid, token, myLat, myLng) }
                val members = res.getAsJsonArray("members") ?: JsonArray()
                val arr = JsonArray()
                for (el in members) {
                    val m = el.asJsonObject
                    if (m.get("lat") == null || m.get("lat").isJsonNull) continue
                    val o = JsonObject()
                    o.add("id", m.get("id")); o.add("name", m.get("name")); o.add("color", m.get("color"))
                    o.add("lat", m.get("lat")); o.add("lng", m.get("lng"))
                    arr.add(o)
                }
                webView.evaluateJavascript("setMembers(${arr})", null)
            } catch (_: Exception) { }
        }
    }

    private fun syncWithToken(groupId: Long, token: String, lat: Double?, lng: Double?): JsonObject {
        val url = Api.baseUrl(this).trimEnd('/') + "/api/groups/$groupId/location"
        val bodyJson = JsonObject().apply { if (lat != null && lng != null) { addProperty("lat", lat); addProperty("lng", lng) } }
        val media = okhttp3.MediaType.parse("application/json; charset=utf-8")!!
        val req = okhttp3.Request.Builder().url(url)
            .header("Accept", "application/json")
            .header("X-Member-Token", token)
            .post(okhttp3.RequestBody.create(media, bodyJson.toString()))
            .build()
        OkHttpHolder.client.newCall(req).execute().use { resp ->
            val text = resp.body?.string().orEmpty()
            if (!resp.isSuccessful) throw ApiException(resp.code, text)
            return com.google.gson.JsonParser.parseString(text).asJsonObject
        }
    }

    private fun pollRoute() {
        val gid = activeGroupId ?: return
        lifecycleScope.launch {
            try {
                val res = withContext(Dispatchers.IO) { Api.get(this@MainActivity, "/api/app/groups/$gid/route/geometry") }
                if (res.has("coords") && res.get("coords").isJsonArray) {
                    val coords = res.getAsJsonArray("coords")
                    webView.evaluateJavascript("setRoute(${coords})", null)
                }
            } catch (_: Exception) { }
        }
    }

    private fun audioSinceParam(): String? {
        val ms = lastAudioSeenMs
        if (ms <= 0L) return null
        val fmt = java.text.SimpleDateFormat("yyyy-MM-dd'T'HH:mm:ss'Z'", Locale.US)
        fmt.timeZone = TimeZone.getTimeZone("UTC")
        return fmt.format(Date(ms - 1000))
    }

    private fun pollAudio() {
        val gid = activeGroupId ?: return
        lifecycleScope.launch {
            try {
                val since = audioSinceParam()
                val path = "/api/app/groups/$gid/audios/index" + (if (since != null) "?since=${Uri.encode(since)}" else "")
                val res = withContext(Dispatchers.IO) { Api.get(this@MainActivity, path) }
                val msgs = res.getAsJsonArray("messages") ?: JsonArray()
                val list = mutableListOf<JsonObject>()
                for (el in msgs) {
                    val m = el.asJsonObject
                    list.add(m)
                    val t = parseIsoMs(m.get("sent_at")?.asString)
                    if (t > lastAudioSeenMs) lastAudioSeenMs = t
                    val id = if (m.has("id") && !m.get("id").isJsonNull) m.get("id").asLong else -1L
                    // mark seen on prime pass below
                }
                if (!audioPrimed) {
                    for (m in list) {
                        val id = if (m.has("id") && !m.get("id").isJsonNull) m.get("id").asLong else -1L
                        if (id > 0) heardAudioIds.add(id)
                    }
                    // set latest
                    if (list.isNotEmpty()) {
                        val u = Api.absoluteUrl(this@MainActivity, list[0].get("url").asString)
                        lastVoiceUrl = u
                    }
                    audioPrimed = true
                    return@launch
                }
                val fresh = list.filter { m ->
                    val id = if (m.has("id") && !m.get("id").isJsonNull) m.get("id").asLong else -1L
                    id > 0 && !heardAudioIds.contains(id)
                }.sortedBy { parseIsoMs(it.get("sent_at")?.asString) }
                var shouldBeep = false
                for (m in fresh) {
                    val id = m.get("id").asLong
                    heardAudioIds.add(id)
                    val u = Api.absoluteUrl(this@MainActivity, m.get("url").asString)
                    lastVoiceUrl = u
                    m.addProperty("url", u)
                    when (audioMode) {
                        "auto" -> enqueueVoice(m, manual = false)
                        "alert" -> { shouldBeep = true; statusBar.text = "صوت جدید از ${m.get("member_name")?.asString ?: "عضو"}" }
                        "silent" -> { /* no-op */ }
                    }
                }
                if (shouldBeep) playAlertBeep()
            } catch (_: Exception) { }
        }
    }

    private fun parseIsoMs(s: String?): Long {
        if (s.isNullOrBlank()) return 0L
        return try {
            val fmt = java.text.SimpleDateFormat("yyyy-MM-dd'T'HH:mm:ssXXX", Locale.US)
            fmt.parse(s)?.time ?: 0L
        } catch (_: Exception) {
            try {
                val fmt2 = java.text.SimpleDateFormat("yyyy-MM-dd'T'HH:mm:ss.SSS'Z'", Locale.US)
                fmt2.timeZone = TimeZone.getTimeZone("UTC")
                fmt2.parse(s)?.time ?: 0L
            } catch (_: Exception) { 0L }
        }
    }

    private fun playAlertBeep() {
        try {
            val tg = android.media.ToneGenerator(android.media.AudioManager.STREAM_NOTIFICATION, 100)
            tg.startTone(android.media.ToneGenerator.TONE_PROP_BEEP, 180)
            Handler(Looper.getMainLooper()).postDelayed({ try { tg.release() } catch (_: Exception) {} }, 400)
        } catch (_: Exception) { }
    }

    private fun cycleAudioMode() {
        audioMode = when (audioMode) { "auto" -> "alert"; "alert" -> "silent"; else -> "auto" }
        val label = when (audioMode) { "auto" -> "خودکار"; "alert" -> "بوق"; else -> "ساکت" }
        toast("حالت صوت: $label")
        statusBar.text = "حالت صوت: $label"
    }

    private fun showTracks() {
        val days = LocalStore.listDays(this)
        if (days.isEmpty()) { toast("مسیری ذخیره نشده"); return }
        val labels = days.map { "${it.first} (${it.second})" }.toTypedArray()
        AlertDialog.Builder(this).setTitle("مسیرهای من (روز را انتخاب کنید)")
            .setItems(labels) { _, which ->
                val day = days[which].first
                val points = LocalStore.readDay(this, day)
                val arr = JsonArray()
                points.forEach { p -> val o = JsonObject(); o.addProperty("lat", p.lat); o.addProperty("lng", p.lng); arr.add(o) }
                webView.evaluateJavascript("setHistory($arr)", null)
                drawer.close()
            }
            .setNegativeButton("بستن", null).show()
    }

    private fun showVoices() {
        val gid = activeGroupId ?: run { toast("گروهی فعال نیست"); return }
        lifecycleScope.launch {
            try {
                val res = withContext(Dispatchers.IO) { Api.get(this@MainActivity, "/api/app/groups/$gid/audios") }
                val msgs = res.getAsJsonArray("messages") ?: JsonArray()
                if (msgs.size() == 0) { toast("صوتی نیست"); return@launch }
                val labels = Array(msgs.size()) { i ->
                    val m = msgs[i].asJsonObject
                    val who = m.get("member_name")?.asString ?: "?"
                    val at = m.get("sent_at")?.asString ?: ""
                    "$who - $at"
                }
                AlertDialog.Builder(this@MainActivity).setTitle("صوت‌ها")
                    .setItems(labels) { _, which ->
                        val m = msgs[which].asJsonObject
                        val url = Api.absoluteUrl(this@MainActivity, m.get("url").asString)
                        val id = m.get("id").asLong
                        AlertDialog.Builder(this@MainActivity).setTitle("صوت")
                            .setMessage(labels[which])
                            .setPositiveButton("پخش") { _, _ -> lastVoiceUrl = url; enqueueVoice(m.apply { addProperty("url", url) }, manual = true) }
                            .setNeutralButton("حذف") { _, _ -> deleteVoice(gid, id) }
                            .setNegativeButton("بستن", null).show()
                    }.setNegativeButton("بستن", null).show()
            } catch (e: Exception) { toast("خطا در دریافت صوت‌ها") }
        }
    }

    private fun deleteVoice(groupId: Long, audioId: Long) {
        lifecycleScope.launch {
            try {
                withContext(Dispatchers.IO) { Api.delete(this@MainActivity, "/api/app/groups/$groupId/audios/$audioId") }
                toast("حذف شد")
            } catch (e: ApiException) { toast(e.message) } catch (_: Exception) { toast("خطا") }
        }
    }

    private fun showGroupSettings() {
        val options = mutableListOf("ایجاد گروه جدید", "انتخاب گروه فعال", "دعوت عضو (مالک)", "خروج از گروه", "حذف گروه (مالک)")
        AlertDialog.Builder(this).setTitle("تنظیمات گروه").setItems(options.toTypedArray()) { _, which ->
            when (which) {
                0 -> createGroupDialog()
                1 -> pickActiveGroup()
                2 -> inviteDialog()
                3 -> leaveGroup()
                4 -> deleteGroup()
            }
        }.show()
    }

    private fun createGroupDialog() {
        val input = EditText(this); input.hint = "نام گروه"
        AlertDialog.Builder(this).setTitle("ایجاد گروه").setView(input)
            .setPositiveButton("ایجاد") { _, _ ->
                val name = input.text.toString().trim()
                if (name.isEmpty()) return@setPositiveButton
                lifecycleScope.launch {
                    try {
                        withContext(Dispatchers.IO) { Api.post(this@MainActivity, "/api/app/groups", JsonObject().apply { addProperty("name", name) }) }
                        toast("گروه ایجاد شد"); bootstrap()
                    } catch (e: ApiException) { toast(e.message) } catch (_: Exception) { toast("خطا") }
                }
            }.setNegativeButton("انصراف", null).show()
    }

    private fun pickActiveGroup() {
        lifecycleScope.launch {
            try {
                val res = withContext(Dispatchers.IO) { Api.get(this@MainActivity, "/api/app/bootstrap") }
                val groups = res.getAsJsonArray("groups") ?: JsonArray()
                if (groups.size() == 0) { toast("گروهی ندارید"); return@launch }
                val labels = Array(groups.size()) { i -> groups[i].asJsonObject.getAsJsonObject("group").get("name").asString }
                AlertDialog.Builder(this@MainActivity).setTitle("انتخاب گروه")
                    .setItems(labels) { _, which ->
                        val g = groups[which].asJsonObject.getAsJsonObject("group")
                        activeGroupId = g.get("id").asLong
                        activeGroupName = g.get("name").asString
                        val m = groups[which].asJsonObject.getAsJsonObject("member")
                        isOwner = m.get("is_owner")?.asBoolean ?: false
                        memberToken = m.get("token")?.asString ?: ""
                        groupInfo.text = "گروه: $activeGroupName"
                        updateTrackingService()
                        toast("گروه فعال شد")
                    }.show()
            } catch (_: Exception) { toast("خطا") }
        }
    }

    private fun inviteDialog() {
        val gid = activeGroupId ?: run { toast("گروه فعال نیست"); return }
        if (!isOwner) { toast("فقط سازنده می‌تواند دعوت کند"); return }
        val input = EditText(this); input.hint = "شماره موبایل"
        AlertDialog.Builder(this).setTitle("دعوت عضو").setView(input)
            .setPositiveButton("ارسال") { _, _ ->
                val phone = input.text.toString().trim(); if (phone.isEmpty()) return@setPositiveButton
                lifecycleScope.launch {
                    try {
                        withContext(Dispatchers.IO) { Api.post(this@MainActivity, "/api/app/groups/$gid/members", JsonObject().apply { addProperty("phone", phone) }) }
                        toast("دعوت ارسال شد")
                    } catch (e: ApiException) { toast(e.message) } catch (_: Exception) { toast("خطا") }
                }
            }.setNegativeButton("انصراف", null).show()
    }

    private fun leaveGroup() {
        val gid = activeGroupId ?: run { toast("گروه فعال نیست"); return }
        lifecycleScope.launch {
            try {
                withContext(Dispatchers.IO) { Api.post(this@MainActivity, "/api/app/groups/$gid/leave", JsonObject()) }
                toast("خارج شدید"); bootstrap()
            } catch (e: ApiException) { toast(e.message) } catch (_: Exception) { toast("خطا") }
        }
    }

    private fun deleteGroup() {
        val gid = activeGroupId ?: run { toast("گروه فعال نیست"); return }
        if (!isOwner) { toast("فقط سازنده"); return }
        AlertDialog.Builder(this).setTitle("حذف گروه").setMessage("گروه حذف شود؟")
            .setPositiveButton("حذف") { _, _ ->
                lifecycleScope.launch {
                    try {
                        withContext(Dispatchers.IO) { Api.delete(this@MainActivity, "/api/app/groups/$gid") }
                        toast("حذف شد"); bootstrap()
                    } catch (e: ApiException) { toast(e.message) } catch (_: Exception) { toast("خطا") }
                }
            }.setNegativeButton("انصراف", null).show()
    }

    private fun showGroupRoute() {
        val gid = activeGroupId ?: run { toast("گروه فعال نیست"); return }
        val options = if (isOwner) arrayOf("نمایش مسیر گروه", "رسم/ذخیره مسیر جدید", "پاک کردن مسیر گروه") else arrayOf("نمایش مسیر گروه")
        AlertDialog.Builder(this).setTitle("مسیر گروه").setItems(options) { _, which ->
            when (options[which]) {
                "نمایش مسیر گروه" -> fetchAndShowRoute(gid)
                "رسم/ذخیره مسیر جدید" -> startRoutePick()
                "پاک کردن مسیر گروه" -> clearGroupRoute(gid)
            }
        }.show()
    }

    private fun fetchAndShowRoute(gid: Long) {
        lifecycleScope.launch {
            try {
                val res = withContext(Dispatchers.IO) { Api.get(this@MainActivity, "/api/app/groups/$gid/route/geometry") }
                if (res.has("coords") && res.get("coords").isJsonArray) {
                    webView.evaluateJavascript("setRoute(${res.getAsJsonArray("coords")})", null)
                    toast("مسیر گروه نمایش داده شد"); drawer.close()
                } else toast("مسیری برای گروه ثبت نشده")
            } catch (_: Exception) { toast("خطا") }
        }
    }

    private var pickingRoute = false

    private fun startRoutePick() {
        if (!isOwner) { toast("فقط سازنده"); return }
        pickingRoute = true
        drawer.close()
        webView.evaluateJavascript("startPickMode()", null)
        AlertDialog.Builder(this).setTitle("رسم مسیر")
            .setMessage("روی نقشه نقاط مسیر را بزنید (۲ تا ۹). سپس ذخیره کنید.")
            .setPositiveButton("ذخیره") { _, _ -> finishRoutePick(save = true) }
            .setNeutralButton("حذف آخرین") { _, _ -> webView.evaluateJavascript("undoPickPoint()", null); startRoutePickResume() }
            .setNegativeButton("لغو") { _, _ -> finishRoutePick(save = false) }
            .show()
    }

    private fun startRoutePickResume() {
        // reopen dialog after undo
        AlertDialog.Builder(this).setTitle("رسم مسیر")
            .setMessage("نقطه حذف شد. ادامه دهید.")
            .setPositiveButton("ذخیره") { _, _ -> finishRoutePick(save = true) }
            .setNeutralButton("حذف آخرین") { _, _ -> webView.evaluateJavascript("undoPickPoint()", null); startRoutePickResume() }
            .setNegativeButton("لغو") { _, _ -> finishRoutePick(save = false) }
            .show()
    }

    private fun finishRoutePick(save: Boolean) {
        val gid = activeGroupId ?: return
        if (!save) { webView.evaluateJavascript("cancelPickMode()", null); pickingRoute = false; return }
        webView.evaluateJavascript("getPickedPoints()") { raw ->
            val json = raw?.trim('"')?.replace("\"", """) ?: "[]"
            val arr = try { com.google.gson.JsonParser.parseString(json).asJsonArray } catch (_: Exception) { JsonArray() }
            if (arr.size() < 2) { toast("حداقل ۲ نقطه"); startRoutePickResume(); return@evaluateJavascript }
            val body = JsonObject()
            val pts = JsonArray()
            for (el in arr) { val o = el.asJsonObject; val p = JsonObject(); p.addProperty("lat", o.get("lat").asDouble); p.addProperty("lng", o.get("lng").asDouble); pts.add(p) }
            body.add("points", pts)
            lifecycleScope.launch {
                try {
                    val res = withContext(Dispatchers.IO) { Api.post(this@MainActivity, "/api/app/groups/$gid/route", body) }
                    webView.evaluateJavascript("cancelPickMode()", null)
                    if (res.has("coords")) webView.evaluateJavascript("setRoute(${res.getAsJsonArray("coords")})", null)
                    toast("مسیر ذخیره شد")
                } catch (e: ApiException) { toast(e.message) } catch (_: Exception) { toast("خطا در ذخیره مسیر") }
                pickingRoute = false
            }
        }
    }

    private fun clearGroupRoute(gid: Long) {
        lifecycleScope.launch {
            try {
                withContext(Dispatchers.IO) { Api.delete(this@MainActivity, "/api/app/groups/$gid/route") }
                webView.evaluateJavascript("setRoute([])", null)
                toast("مسیر پاک شد")
            } catch (e: ApiException) { toast(e.message) } catch (_: Exception) { toast("خطا") }
        }
    }

    private fun showMembers() {
        val gid = activeGroupId ?: run { toast("گروه فعال نیست"); return }
        lifecycleScope.launch {
            try {
                val res = withContext(Dispatchers.IO) { Api.get(this@MainActivity, "/api/app/groups/$gid/members") }
                val members = res.getAsJsonArray("members") ?: JsonArray()
                val labels = Array(members.size()) { i ->
                    val m = members[i].asJsonObject
                    val st = m.get("status")?.asString ?: ""
                    val owner = if (m.get("is_owner")?.asBoolean == true) " (مالک)" else ""
                    "${m.get("name")?.asString}$owner - $st"
                }
                AlertDialog.Builder(this@MainActivity).setTitle("اعضای گروه").setItems(labels, null)
                    .setNegativeButton("بستن", null).show()
            } catch (_: Exception) { toast("خطا") }
        }
    }

    private fun playLastVoice() {
        val url = lastVoiceUrl
        if (url != null) { enqueueVoice(JsonObject().apply { addProperty("url", url); addProperty("member_name", "آخرین صوت") }, manual = true); return }
        val gid = activeGroupId ?: run { showVoices(); return }
        lifecycleScope.launch {
            try {
                val res = withContext(Dispatchers.IO) { Api.get(this@MainActivity, "/api/app/groups/$gid/audios/latest") }
                val msg = if (res.has("message") && res.get("message").isJsonObject) res.getAsJsonObject("message") else null
                if (msg == null) { showVoices(); return@launch }
                val u = Api.absoluteUrl(this@MainActivity, msg.get("url").asString)
                lastVoiceUrl = u
                msg.addProperty("url", u)
                enqueueVoice(msg, manual = true)
            } catch (_: Exception) { showVoices() }
        }
    }

    private fun playUrl(url: String) { enqueueVoice(JsonObject().apply { addProperty("url", url) }, manual = true) }

    private fun enqueueVoice(msg: JsonObject, manual: Boolean = false) {
        val url = msg.get("url")?.asString ?: return
        val id = if (msg.has("id")) msg.get("id").asLong else -System.currentTimeMillis()
        if (!manual && id > 0 && heardAudioIds.contains(id)) return
        if (id > 0) heardAudioIds.add(id)
        val copy = msg.deepCopy()
        copy.addProperty("url", Api.absoluteUrl(this, url))
        audioQueue.addLast(copy)
        if (!audioPlaying) playNextInQueue()
    }

    private fun playNextInQueue() {
        val next = if (audioQueue.isNotEmpty()) audioQueue.removeFirst() else null
        if (next == null) { audioPlaying = false; statusBar.text = "آماده"; return }
        audioPlaying = true
        val url = next.get("url").asString
        val who = next.get("member_name")?.asString ?: "پیام صوتی"
        lifecycleScope.launch {
            val local = withContext(Dispatchers.IO) { resolvePlayableAudio(url) }
            if (local == null) { playNextInQueue(); return@launch }
            try {
                mediaPlayer?.release()
                mediaPlayer = MediaPlayer().apply {
                    setDataSource(local)
                    setOnPreparedListener { it.start(); statusBar.text = "در حال پخش: $who" }
                    setOnCompletionListener { playNextInQueue() }
                    setOnErrorListener { _, _, _ -> playNextInQueue(); true }
                    prepareAsync()
                }
            } catch (_: Exception) { playNextInQueue() }
        }
    }

    private fun resolvePlayableAudio(url: String): String? {
        // If local file already
        if (url.startsWith("file:") || url.startsWith("/")) return url
        return try {
            val reqBuilder = okhttp3.Request.Builder().url(url).header("Accept", "*/*")
            val t = Api.token(this)
            if (!t.isNullOrBlank()) reqBuilder.header("Authorization", "Bearer $t")
            OkHttpHolder.client.newCall(reqBuilder.build()).execute().use { resp ->
                if (!resp.isSuccessful) return null
                val bytes = resp.body?.bytes() ?: return null
                val f = File(cacheDir, "play_${url.hashCode()}_${System.currentTimeMillis()}.audio")
                f.writeBytes(bytes)
                f.absolutePath
            }
        } catch (_: Exception) { null }
    }

    private fun startRecording() {
        val gid = activeGroupId ?: run { toast("گروه فعال نیست"); return }
        if (!hasPerm(Manifest.permission.RECORD_AUDIO)) { ensurePermissions(); return }
        if (isRecording) return
        try {
            val f = File(cacheDir, "voice_${System.currentTimeMillis()}.m4a")
            val r = MediaRecorder()
            r.setAudioSource(MediaRecorder.AudioSource.MIC)
            r.setOutputFormat(MediaRecorder.OutputFormat.MPEG_4)
            r.setAudioEncoder(MediaRecorder.AudioEncoder.AAC)
            r.setOutputFile(f.absolutePath)
            r.prepare(); r.start()
            recorder = r; recordFile = f; isRecording = true
            statusBar.text = "در حال ضبط..."
        } catch (_: Exception) { toast("خطا در ضبط") }
    }

    private fun stopRecordingAndSend() {
        val gid = activeGroupId ?: return
        val r = recorder ?: return
        val f = recordFile ?: return
        try { r.stop() } catch (_: Exception) {}
        try { r.release() } catch (_: Exception) {}
        recorder = null; isRecording = false
        statusBar.text = "در حال ارسال صوت..."
        lifecycleScope.launch {
            try {
                withContext(Dispatchers.IO) { Api.uploadAudio(this@MainActivity, "/api/app/groups/$gid/audios", f) }
                toast("صوت ارسال شد"); statusBar.text = "صوت ارسال شد"
            } catch (e: Exception) { toast("ارسال صوت ناموفق") } finally { f.delete() }
        }
    }

    override fun onResume() {
        super.onResume()
        sensorManager?.getDefaultSensor(Sensor.TYPE_ACCELEROMETER)?.also {
            sensorManager?.registerListener(sensorListener, it, SensorManager.SENSOR_DELAY_UI)
        }
        sensorManager?.getDefaultSensor(Sensor.TYPE_MAGNETIC_FIELD)?.also {
            sensorManager?.registerListener(sensorListener, it, SensorManager.SENSOR_DELAY_UI)
        }
    }

    override fun onPause() {
        sensorManager?.unregisterListener(sensorListener)
        super.onPause()
    }

    override fun onDestroy() {
        pollHandler.removeCallbacks(pollRunnable)
        try { locationManager?.removeUpdates(locListener) } catch (_: Exception) {}
        // keep tracking service running if configured
        updateTrackingService()
        super.onDestroy()
    }

    override fun onBackPressed() {
        if (drawer.isOpen) { drawer.close(); return }
        // keep running in background when tracking active
        if (prefs.getBoolean("record_enabled", false) || (activeGroupId != null && memberToken.isNotBlank())) {
            updateTrackingService(); moveTaskToBack(true); return
        }
        super.onBackPressed()
    }

    private fun showOfflineMapDialog() {
        val input = EditText(this)
        input.hint = "شعاع به متر (مثلا 2000)"
        input.inputType = android.text.InputType.TYPE_CLASS_NUMBER
        input.setText("2000")
        AlertDialog.Builder(this).setTitle("ذخیره نقشه آفلاین")
            .setMessage("تایل‌های نقشه اطراف موقعیت فعلی ذخیره می‌شوند تا بدون اینترنت دیده شوند.")
            .setView(input)
            .setPositiveButton("ذخیره") { _, _ ->
                val radius = input.text.toString().toDoubleOrNull() ?: 2000.0
                downloadOffline(radius)
            }
            .setNegativeButton("انصراف", null).show()
    }

    private fun downloadOffline(radiusMeters: Double) {
        val lat = myLat; val lng = myLng
        if (lat == null || lng == null) { toast("موقعیت هنوز مشخص نیست"); return }
        statusBar.text = "در حال ذخیره نقشه..."
        lifecycleScope.launch {
            try {
                val total = withContext(Dispatchers.IO) {
                    com.gmap.data.TileCache.downloadAround(this@MainActivity, lat, lng, radiusMeters, 13..16) { done, totalCount ->
                        runOnUiThread { statusBar.text = "ذخیره نقشه: $done / $totalCount" }
                    }
                }
                toast("نقشه ذخیره شد ($total تایل)")
                statusBar.text = "نقشه آفلاین ذخیره شد"
            } catch (e: Exception) {
                toast("خطا در ذخیره نقشه")
                statusBar.text = "خطا"
            }
        }
    }

    private fun toast(msg: String) = Toast.makeText(this, msg, Toast.LENGTH_SHORT).show()
}

private object OkHttpHolder {
    val client: okhttp3.OkHttpClient = okhttp3.OkHttpClient.Builder().build()
}

private fun String.toRequestBody(mt: okhttp3.MediaType): okhttp3.RequestBody = okhttp3.RequestBody.create(mt, this)
private fun String.toMediaType(): okhttp3.MediaType = okhttp3.MediaType.parse(this) ?: "application/octet-stream".let { okhttp3.MediaType.parse(it)!! }
