package com.gmap

import android.Manifest
import android.app.NotificationChannel
import android.app.NotificationManager
import android.app.PendingIntent
import android.app.Service
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.content.pm.ServiceInfo
import android.location.Location
import android.location.LocationListener
import android.location.LocationManager
import android.os.Build
import android.os.Bundle
import android.os.Handler
import android.os.IBinder
import android.os.Looper
import android.os.PowerManager
import android.os.SystemClock
import androidx.core.app.NotificationCompat
import androidx.core.app.ServiceCompat
import androidx.core.content.ContextCompat
import org.json.JSONObject
import java.net.HttpURLConnection
import java.net.URL
import java.util.concurrent.RejectedExecutionException
import java.util.concurrent.SynchronousQueue
import java.util.concurrent.ThreadPoolExecutor
import java.util.concurrent.TimeUnit
import java.util.concurrent.atomic.AtomicBoolean
import java.util.concurrent.atomic.AtomicLong
import kotlin.math.PI
import kotlin.math.cos
import kotlin.math.hypot
import kotlin.math.max

data class TrackingConfig(
    val groupId: Long,
    val token: String,
    val url: String,
    val historyUrl: String,
    val historyToken: String,
    val historyEnabled: Boolean,
    val syncIntervalSeconds: Int = 10,
) {
    val hasGroup: Boolean get() = groupId > 0 && token.isNotBlank() && url.isNotBlank()
    val hasHistory: Boolean get() = historyEnabled && historyToken.isNotBlank() && historyUrl.isNotBlank()

    companion object {
        const val MIN_SYNC_INTERVAL_SECONDS = 5
        const val MAX_SYNC_INTERVAL_SECONDS = 3600
        const val DEFAULT_SYNC_INTERVAL_SECONDS = 10

        private fun JSONObject.optStringSafe(name: String): String =
            if (isNull(name)) "" else optString(name, "")

        fun fromJson(json: String): TrackingConfig? = try {
            val obj = JSONObject(json)
            val groupId = obj.optLong("group_id", 0)
            val token = obj.optStringSafe("token")
            val url = obj.optStringSafe("url")
            val historyUrl = obj.optStringSafe("history_url")
            val historyToken = obj.optStringSafe("history_token")
            val historyEnabled = obj.optBoolean("history_enabled", false)
            val syncInterval = obj.optInt("sync_interval", DEFAULT_SYNC_INTERVAL_SECONDS)
                .coerceIn(MIN_SYNC_INTERVAL_SECONDS, MAX_SYNC_INTERVAL_SECONDS)
            val config = TrackingConfig(groupId, token, url, historyUrl, historyToken, historyEnabled, syncInterval)
            if (config.hasGroup || config.hasHistory) config else null
        } catch (_: Exception) {
            null
        }
    }
}

object TrackingPrefs {
    private const val NAME = "gmap_tracking"
    private const val KEY_GROUP_ID = "group_id"
    private const val KEY_TOKEN = "token"
    private const val KEY_URL = "url"
    private const val KEY_HISTORY_URL = "history_url"
    private const val KEY_HISTORY_TOKEN = "history_token"
    private const val KEY_HISTORY_ENABLED = "history_enabled"
    private const val KEY_SYNC_INTERVAL = "sync_interval"
    private const val KEY_PROMPTED = "background_prompted"

    private fun prefs(context: Context) = context.getSharedPreferences(NAME, Context.MODE_PRIVATE)

    fun save(context: Context, config: TrackingConfig) {
        prefs(context).edit()
            .putLong(KEY_GROUP_ID, config.groupId)
            .putString(KEY_TOKEN, config.token)
            .putString(KEY_URL, config.url)
            .putString(KEY_HISTORY_URL, config.historyUrl)
            .putString(KEY_HISTORY_TOKEN, config.historyToken)
            .putBoolean(KEY_HISTORY_ENABLED, config.historyEnabled)
            .putInt(KEY_SYNC_INTERVAL, config.syncIntervalSeconds)
            .apply()
    }

    fun load(context: Context): TrackingConfig? {
        val p = prefs(context)
        val groupId = p.getLong(KEY_GROUP_ID, 0)
        val token = p.getString(KEY_TOKEN, "") ?: ""
        val url = p.getString(KEY_URL, "") ?: ""
        val historyUrl = p.getString(KEY_HISTORY_URL, "") ?: ""
        val historyToken = p.getString(KEY_HISTORY_TOKEN, "") ?: ""
        val historyEnabled = p.getBoolean(KEY_HISTORY_ENABLED, false)
        val syncInterval = p.getInt(KEY_SYNC_INTERVAL, TrackingConfig.DEFAULT_SYNC_INTERVAL_SECONDS)
            .coerceIn(TrackingConfig.MIN_SYNC_INTERVAL_SECONDS, TrackingConfig.MAX_SYNC_INTERVAL_SECONDS)
        val config = TrackingConfig(groupId, token, url, historyUrl, historyToken, historyEnabled, syncInterval)
        return if (config.hasGroup || config.hasHistory) config else null
    }

    fun clear(context: Context) {
        prefs(context).edit()
            .remove(KEY_GROUP_ID)
            .remove(KEY_TOKEN)
            .remove(KEY_URL)
            .remove(KEY_HISTORY_URL)
            .remove(KEY_HISTORY_TOKEN)
            .remove(KEY_HISTORY_ENABLED)
            .remove(KEY_SYNC_INTERVAL)
            .apply()
    }

    fun wasPrompted(context: Context): Boolean = prefs(context).getBoolean(KEY_PROMPTED, false)

    fun markPrompted(context: Context) {
        prefs(context).edit().putBoolean(KEY_PROMPTED, true).apply()
    }
}

class LocationSyncService : Service() {
    companion object {
        private const val NOTIFICATION_ID = 71
        private const val CHANNEL_ID = "gmap_background_location"
        private const val LOCATION_MIN_TIME_MS = 5_000L
        private const val LOCATION_MIN_DISTANCE_M = 10f
    }

    private val executor = ThreadPoolExecutor(1, 1, 30L, TimeUnit.SECONDS, SynchronousQueue()).apply {
        allowCoreThreadTimeOut(true)
    }
    private val handler = Handler(Looper.getMainLooper())
    private var locationManager: LocationManager? = null
    private var config: TrackingConfig? = null
    private var wakeLock: PowerManager.WakeLock? = null
    @Volatile private var lastLocation: Location? = null
    private val posting = AtomicBoolean(false)
    private val lastPostedAtMs = AtomicLong(0L)
    private val locationFilter = GeoPositionSmoother()
    private var foregroundStarted = false

    @Suppress("DEPRECATION")
    private val locationListener = object : LocationListener {
        override fun onLocationChanged(location: Location) {
            val current = lastLocation
            if (current != null && location.time < current.time) return
            lastLocation = filterLocation(location)
            postLocation()
        }

        override fun onStatusChanged(provider: String?, status: Int, extras: Bundle?) {}
        override fun onProviderEnabled(provider: String) {}
        override fun onProviderDisabled(provider: String) {}
    }

    private val heartbeat = object : Runnable {
        override fun run() {
            postLocation()
            handler.postDelayed(this, syncIntervalMs())
        }
    }

    private fun syncIntervalMs(): Long =
        (config?.syncIntervalSeconds ?: TrackingConfig.DEFAULT_SYNC_INTERVAL_SECONDS)
            .coerceIn(TrackingConfig.MIN_SYNC_INTERVAL_SECONDS, TrackingConfig.MAX_SYNC_INTERVAL_SECONDS) * 1000L

    override fun onCreate() {
        super.onCreate()
        createChannel()
        foregroundStarted = ensureForeground()
    }

    override fun onStartCommand(intent: Intent?, flags: Int, startId: Int): Int {
        val fromIntent = intent?.let {
            val cfg = TrackingConfig(
                groupId = it.getLongExtra("group_id", 0),
                token = it.getStringExtra("token") ?: "",
                url = it.getStringExtra("url") ?: "",
                historyUrl = it.getStringExtra("history_url") ?: "",
                historyToken = it.getStringExtra("history_token") ?: "",
                historyEnabled = it.getBooleanExtra("history_enabled", false),
                syncIntervalSeconds = it.getIntExtra(
                    "sync_interval",
                    TrackingConfig.DEFAULT_SYNC_INTERVAL_SECONDS
                ).coerceIn(TrackingConfig.MIN_SYNC_INTERVAL_SECONDS, TrackingConfig.MAX_SYNC_INTERVAL_SECONDS),
            )
            if (cfg.hasGroup || cfg.hasHistory) cfg else null
        }
        config = fromIntent ?: TrackingPrefs.load(this)
        if (config == null || !hasLocationPermission() || !foregroundStarted) {
            stopSelf()
            return START_NOT_STICKY
        }
        if (fromIntent != null) {
            TrackingPrefs.save(this, fromIntent)
        }
        acquireWakeLock()
        startLocationUpdates()
        handler.removeCallbacks(heartbeat)
        handler.post(heartbeat)
        return START_STICKY
    }

    override fun onBind(intent: Intent?): IBinder? = null

    override fun onTaskRemoved(rootIntent: Intent?) {
        val cfg = TrackingPrefs.load(this)
        if (cfg != null && hasLocationPermission()) {
            val restart = Intent(applicationContext, LocationSyncService::class.java).apply {
                putExtra("group_id", cfg.groupId)
                putExtra("token", cfg.token)
                putExtra("url", cfg.url)
                putExtra("history_url", cfg.historyUrl)
                putExtra("history_token", cfg.historyToken)
                putExtra("history_enabled", cfg.historyEnabled)
                putExtra("sync_interval", cfg.syncIntervalSeconds)
            }
            try {
                ContextCompat.startForegroundService(applicationContext, restart)
            } catch (_: Exception) {
            }
        }
        super.onTaskRemoved(rootIntent)
    }

    override fun onDestroy() {
        handler.removeCallbacks(heartbeat)
        try {
            locationManager?.removeUpdates(locationListener)
        } catch (_: SecurityException) {
        }
        releaseWakeLock()
        executor.shutdownNow()
        super.onDestroy()
    }

    private fun hasLocationPermission(): Boolean =
        ContextCompat.checkSelfPermission(this, Manifest.permission.ACCESS_FINE_LOCATION) == PackageManager.PERMISSION_GRANTED ||
            ContextCompat.checkSelfPermission(this, Manifest.permission.ACCESS_COARSE_LOCATION) == PackageManager.PERMISSION_GRANTED

    @Suppress("MissingPermission")
    private fun startLocationUpdates() {
        val manager = getSystemService(Context.LOCATION_SERVICE) as? LocationManager ?: return
        locationManager = manager
        if (!hasLocationPermission()) return
        refreshLastKnownLocation()
        for (provider in arrayOf(LocationManager.GPS_PROVIDER, LocationManager.NETWORK_PROVIDER)) {
            try {
                if (!manager.isProviderEnabled(provider)) continue
                manager.requestLocationUpdates(
                    provider,
                    LOCATION_MIN_TIME_MS,
                    LOCATION_MIN_DISTANCE_M,
                    locationListener,
                    Looper.getMainLooper()
                )
            } catch (_: SecurityException) {
            } catch (_: Exception) {
            }
        }
        try {
            // Passive provider can deliver updates from other apps when GPS/network providers are throttled in background.
            manager.requestLocationUpdates(
                LocationManager.PASSIVE_PROVIDER,
                LOCATION_MIN_TIME_MS,
                LOCATION_MIN_DISTANCE_M,
                locationListener,
                Looper.getMainLooper()
            )
        } catch (_: Exception) {
        }
    }

    @Suppress("MissingPermission")
    private fun refreshLastKnownLocation() {
        if (lastLocation != null) return
        val manager = locationManager ?: (getSystemService(Context.LOCATION_SERVICE) as? LocationManager)?.also { locationManager = it } ?: return
        if (!hasLocationPermission()) return
        var best: Location? = null
        for (provider in arrayOf(LocationManager.GPS_PROVIDER, LocationManager.NETWORK_PROVIDER, LocationManager.PASSIVE_PROVIDER)) {
            try {
                val known = manager.getLastKnownLocation(provider) ?: continue
                val current = best
                if (current == null || known.time > current.time) {
                    best = known
                }
            } catch (_: SecurityException) {
            } catch (_: Exception) {
            }
        }
        val known = best ?: return
        lastLocation = filterLocation(known)
    }

    private fun filterLocation(location: Location): Location {
        val tsMs = if (location.elapsedRealtimeNanos > 0L) {
            location.elapsedRealtimeNanos / 1_000_000L
        } else {
            SystemClock.elapsedRealtime()
        }
        val filtered = locationFilter.update(
            location.latitude,
            location.longitude,
            location.accuracy.toDouble(),
            tsMs
        )
        // Persist locally for offline track (best-effort, no crash)
        try {
            val prefs = getSharedPreferences("gmap_native", Context.MODE_PRIVATE)
            if (prefs.getBoolean("record_enabled", false)) {
                com.gmap.data.LocalStore.addPoint(this, filtered.lat, filtered.lng, System.currentTimeMillis())
            }
        } catch (_: Exception) {}
        return Location(location).apply {
            latitude = filtered.lat
            longitude = filtered.lng
        }
    }

    private fun postLocation() {
        val cfg = config ?: TrackingPrefs.load(this)?.also { config = it } ?: return
        refreshLastKnownLocation()
        if (!posting.compareAndSet(false, true)) return
        val now = SystemClock.elapsedRealtime()
        val last = lastPostedAtMs.get()
        if (last != 0L && now - last < syncIntervalMs()) {
            posting.set(false)
            return
        }
        lastPostedAtMs.set(now)
        val location = lastLocation
        try {
            executor.execute {
                var unauthorized = false
                try {
                    unauthorized = when {
                        cfg.hasGroup -> postJson(cfg.url, "X-Member-Token", cfg.token, location)
                        cfg.hasHistory && location != null ->
                            postJson(cfg.historyUrl, "X-History-Token", cfg.historyToken, location)
                        else -> false
                    }
                } catch (_: Exception) {
                } finally {
                    posting.set(false)
                }
                if (unauthorized) {
                    TrackingPrefs.clear(this)
                    handler.post { stopSelf() }
                }
            }
        } catch (_: RejectedExecutionException) {
            posting.set(false)
        }
    }

    private fun postJson(url: String, headerName: String, headerValue: String, location: Location?): Boolean {
        val connection = URL(url).openConnection() as HttpURLConnection
        try {
            connection.requestMethod = "POST"
            connection.connectTimeout = 15_000
            connection.readTimeout = 15_000
            connection.setRequestProperty("Content-Type", "application/json; charset=utf-8")
            connection.setRequestProperty("Accept", "application/json")
            connection.setRequestProperty("Connection", "close")
            connection.setRequestProperty(headerName, headerValue)
            connection.doOutput = true
            val body = JSONObject()
            if (location != null) {
                body.put("lat", location.latitude)
                body.put("lng", location.longitude)
            }
            val bytes = body.toString().toByteArray(Charsets.UTF_8)
            connection.setFixedLengthStreamingMode(bytes.size)
            connection.outputStream.use { it.write(bytes) }
            val code = connection.responseCode
            try { connection.inputStream?.close() } catch (_: Exception) {}
            try { connection.errorStream?.close() } catch (_: Exception) {}
            return code == 401
        } finally {
            connection.disconnect()
        }
    }

    private fun acquireWakeLock() {
        if (wakeLock?.isHeld == true) return
        val manager = getSystemService(Context.POWER_SERVICE) as? PowerManager ?: return
        val lock = manager.newWakeLock(PowerManager.PARTIAL_WAKE_LOCK, "gmap:location_sync")
        lock.setReferenceCounted(false)
        try {
            lock.acquire()
            wakeLock = lock
        } catch (_: Exception) {
        }
    }

    private fun releaseWakeLock() {
        try {
            wakeLock?.let { if (it.isHeld) it.release() }
        } catch (_: Exception) {
        }
        wakeLock = null
    }

    private fun ensureForeground(): Boolean {
        val type = if (hasLocationPermission()) {
            ServiceInfo.FOREGROUND_SERVICE_TYPE_LOCATION
        } else {
            ServiceInfo.FOREGROUND_SERVICE_TYPE_NONE
        }
        return try {
            ServiceCompat.startForeground(this, NOTIFICATION_ID, buildNotification(), type)
            true
        } catch (_: Exception) {
            try {
                startForeground(NOTIFICATION_ID, buildNotification())
                true
            } catch (_: Exception) {
                false
            }
        }
    }

    private fun createChannel() {
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.O) return
        val channel = NotificationChannel(
            CHANNEL_ID,
            getString(R.string.background_location_channel),
            NotificationManager.IMPORTANCE_LOW
        )
        getSystemService(NotificationManager::class.java).createNotificationChannel(channel)
    }

    private fun buildNotification(): android.app.Notification {
        val pendingIntent = PendingIntent.getActivity(
            this,
            0,
            Intent(this, MainActivity::class.java),
            PendingIntent.FLAG_UPDATE_CURRENT or PendingIntent.FLAG_IMMUTABLE
        )
        return NotificationCompat.Builder(this, CHANNEL_ID)
            .setSmallIcon(android.R.drawable.ic_menu_mylocation)
            .setContentTitle(getString(R.string.background_location_title))
            .setContentText(getString(R.string.background_location_text))
            .setContentIntent(pendingIntent)
            .setOngoing(true)
            .setPriority(NotificationCompat.PRIORITY_LOW)
            .build()
    }
}

class GeoPositionSmoother {
    data class Result(val lat: Double, val lng: Double, val ok: Boolean)

    private companion object {
        const val MIN_ACCURACY = 4.0
        const val MAX_ACCURACY = 500.0
        const val MAX_SPEED = 45.0
        const val PROCESS_ACCEL = 0.9
        const val GATE2 = 25.0
        const val RESET_AFTER_REJECTS = 4
        const val MAX_GAP_MS = 20_000L
        const val REBASE_METERS = 50_000.0
    }

    private class Axis {
        var p = 0.0
        var v = 0.0
        var p00 = 0.0
        var p01 = 0.0
        var p10 = 0.0
        var p11 = 0.0

        fun reset(r: Double) {
            p = 0.0
            v = 0.0
            p00 = r
            p01 = 0.0
            p10 = 0.0
            p11 = 100.0
        }
    }

    private var refLat = 0.0
    private var refLng = 0.0
    private var mPerLat = 111320.0
    private var mPerLng = 111320.0
    private var ready = false
    private var lastTs = 0L
    private var rejects = 0
    private val ax = Axis()
    private val ay = Axis()

    fun update(lat: Double, lng: Double, accuracy: Double, tsMs: Long): Result {
        val acc = if (accuracy.isFinite()) accuracy.coerceIn(MIN_ACCURACY, MAX_ACCURACY) else MAX_ACCURACY
        val r = acc * acc
        if (!ready) {
            reset(lat, lng, r)
            lastTs = tsMs
            return Result(lat, lng, true)
        }
        var dtMs = tsMs - lastTs
        if (dtMs <= 0L) dtMs = 10L
        if (dtMs > MAX_GAP_MS) {
            reset(lat, lng, r)
            lastTs = tsMs
            return Result(lat, lng, true)
        }
        lastTs = tsMs

        val dt = dtMs / 1000.0
        val q = PROCESS_ACCEL * PROCESS_ACCEL
        predictAxis(ax, dt, q)
        predictAxis(ay, dt, q)

        val mx = (lng - refLng) * mPerLng
        val my = (lat - refLat) * mPerLat
        val dx = mx - ax.p
        val dy = my - ay.p
        val dist = hypot(dx, dy)
        val mahal = (dx * dx) / (ax.p00 + r) + (dy * dy) / (ay.p00 + r)
        val hardDist = MAX_SPEED * max(dt, 1.0) + 3 * acc + 20

        if (mahal > GATE2 || dist > hardDist) {
            rejects++
            if (rejects >= RESET_AFTER_REJECTS) {
                reset(lat, lng, r)
                lastTs = tsMs
                return Result(lat, lng, true)
            }
            return Result(refLat + ay.p / mPerLat, refLng + ax.p / mPerLng, false)
        }

        rejects = 0
        updateAxis(ax, mx, r)
        updateAxis(ay, my, r)

        if (hypot(ax.p, ay.p) > REBASE_METERS) {
            val outLat = refLat + ay.p / mPerLat
            val outLng = refLng + ax.p / mPerLng
            setRef(outLat, outLng)
            ax.p = 0.0
            ay.p = 0.0
        }

        return Result(refLat + ay.p / mPerLat, refLng + ax.p / mPerLng, true)
    }

    private fun setRef(lat: Double, lng: Double) {
        refLat = lat
        refLng = lng
        val rad = lat * PI / 180.0
        mPerLat = 111132.92 - 559.82 * cos(2 * rad) + 1.175 * cos(4 * rad)
        mPerLng = max(1.0, 111412.84 * cos(rad) - 93.5 * cos(3 * rad))
    }

    private fun reset(lat: Double, lng: Double, r: Double) {
        setRef(lat, lng)
        ax.reset(r)
        ay.reset(r)
        ready = true
        lastTs = 0L
        rejects = 0
    }

    private fun predictAxis(a: Axis, dt: Double, q: Double) {
        a.p += a.v * dt
        val dt2 = dt * dt
        val dt3 = dt2 * dt
        val dt4 = dt2 * dt2
        val p00 = a.p00 + dt * (a.p10 + a.p01) + dt2 * a.p11 + q * dt4 / 4.0
        val p01 = a.p01 + dt * a.p11 + q * dt3 / 2.0
        val p10 = a.p10 + dt * a.p11 + q * dt3 / 2.0
        val p11 = a.p11 + q * dt2
        a.p00 = p00
        a.p01 = p01
        a.p10 = p10
        a.p11 = p11
    }

    private fun updateAxis(a: Axis, z: Double, r: Double) {
        val s = a.p00 + r
        if (s <= 1e-9) return
        val k0 = a.p00 / s
        val k1 = a.p10 / s
        val innov = z - a.p
        a.p += k0 * innov
        a.v += k1 * innov
        val p00 = a.p00
        val p01 = a.p01
        a.p00 = p00 - k0 * p00
        a.p01 = p01 - k0 * p01
        a.p10 = a.p10 - k1 * p00
        a.p11 = a.p11 - k1 * p01
    }
}
