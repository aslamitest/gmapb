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
import androidx.core.app.NotificationCompat
import androidx.core.app.ServiceCompat
import androidx.core.content.ContextCompat
import org.json.JSONObject
import java.net.HttpURLConnection
import java.net.URL
import java.util.concurrent.Executors

data class TrackingConfig(
    val groupId: Long,
    val token: String,
    val url: String,
    val historyUrl: String,
    val historyToken: String,
    val historyEnabled: Boolean,
) {
    val hasGroup: Boolean get() = groupId > 0 && token.isNotBlank() && url.isNotBlank()
    val hasHistory: Boolean get() = historyEnabled && historyToken.isNotBlank() && historyUrl.isNotBlank()

    companion object {
        fun fromJson(json: String): TrackingConfig? = try {
            val obj = JSONObject(json)
            val groupId = obj.optLong("group_id", 0)
            val token = obj.optString("token", "")
            val url = obj.optString("url", "")
            val historyUrl = obj.optString("history_url", "")
            val historyToken = obj.optString("history_token", "")
            val historyEnabled = obj.optBoolean("history_enabled", false)
            val config = TrackingConfig(groupId, token, url, historyUrl, historyToken, historyEnabled)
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
        val config = TrackingConfig(groupId, token, url, historyUrl, historyToken, historyEnabled)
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
        private const val HEARTBEAT_MS = 10_000L
        private const val LOCATION_MIN_TIME_MS = 5_000L
        private const val LOCATION_MIN_DISTANCE_M = 10f
    }

    private val executor = Executors.newSingleThreadExecutor()
    private val handler = Handler(Looper.getMainLooper())
    private var locationManager: LocationManager? = null
    private var config: TrackingConfig? = null
    private var wakeLock: PowerManager.WakeLock? = null
    @Volatile private var lastLocation: Location? = null
    @Volatile private var posting = false

    @Suppress("DEPRECATION")
    private val locationListener = object : LocationListener {
        override fun onLocationChanged(location: Location) {
            val current = lastLocation
            if (current == null || location.time >= current.time) {
                lastLocation = location
                postLocation()
            }
        }

        override fun onStatusChanged(provider: String?, status: Int, extras: Bundle?) {}
        override fun onProviderEnabled(provider: String) {}
        override fun onProviderDisabled(provider: String) {}
    }

    private val heartbeat = object : Runnable {
        override fun run() {
            postLocation()
            handler.postDelayed(this, HEARTBEAT_MS)
        }
    }

    override fun onCreate() {
        super.onCreate()
        createChannel()
        ServiceCompat.startForeground(
            this,
            NOTIFICATION_ID,
            buildNotification(),
            ServiceInfo.FOREGROUND_SERVICE_TYPE_LOCATION
        )
        acquireWakeLock()
    }

    override fun onStartCommand(intent: Intent?, flags: Int, startId: Int): Int {
        config = TrackingPrefs.load(this)
        if (config == null) {
            stopSelf()
            return START_NOT_STICKY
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
        if (cfg != null) {
            val restart = Intent(applicationContext, LocationSyncService::class.java)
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
        for (provider in arrayOf(LocationManager.GPS_PROVIDER, LocationManager.NETWORK_PROVIDER)) {
            if (!manager.isProviderEnabled(provider)) continue
            try {
                manager.getLastKnownLocation(provider)?.let { known ->
                    val current = lastLocation
                    if (current == null || known.time > current.time) lastLocation = known
                }
                manager.requestLocationUpdates(
                    provider, LOCATION_MIN_TIME_MS, LOCATION_MIN_DISTANCE_M, locationListener, Looper.getMainLooper()
                )
            } catch (_: SecurityException) {
            }
        }
    }

    private fun postLocation() {
        val cfg = config ?: return
        if (posting) return
        posting = true
        val location = lastLocation
        executor.execute {
            var unauthorized = false
            try {
                if (cfg.hasGroup) {
                    val connection = URL(cfg.url).openConnection() as HttpURLConnection
                    connection.requestMethod = "POST"
                    connection.connectTimeout = 10_000
                    connection.readTimeout = 10_000
                    connection.setRequestProperty("Content-Type", "application/json; charset=utf-8")
                    connection.setRequestProperty("Accept", "application/json")
                    connection.setRequestProperty("X-Member-Token", cfg.token)
                    connection.doOutput = true
                    val body = JSONObject()
                    if (location != null) {
                        body.put("lat", location.latitude)
                        body.put("lng", location.longitude)
                    }
                    connection.outputStream.use { it.write(body.toString().toByteArray(Charsets.UTF_8)) }
                    unauthorized = connection.responseCode == 401
                    connection.disconnect()
                } else if (cfg.hasHistory && location != null) {
                    val connection = URL(cfg.historyUrl).openConnection() as HttpURLConnection
                    connection.requestMethod = "POST"
                    connection.connectTimeout = 10_000
                    connection.readTimeout = 10_000
                    connection.setRequestProperty("Content-Type", "application/json; charset=utf-8")
                    connection.setRequestProperty("Accept", "application/json")
                    connection.setRequestProperty("X-History-Token", cfg.historyToken)
                    connection.doOutput = true
                    val body = JSONObject()
                    body.put("lat", location.latitude)
                    body.put("lng", location.longitude)
                    connection.outputStream.use { it.write(body.toString().toByteArray(Charsets.UTF_8)) }
                    val code = connection.responseCode
                    connection.disconnect()
                    unauthorized = code == 401
                }
            } catch (_: Exception) {
            } finally {
                posting = false
            }
            if (unauthorized) {
                TrackingPrefs.clear(this)
                handler.post { stopSelf() }
            }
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
