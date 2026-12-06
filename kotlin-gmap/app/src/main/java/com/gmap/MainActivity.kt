package com.gmap

import android.Manifest
import android.annotation.SuppressLint
import android.app.AlertDialog
import android.content.BroadcastReceiver
import android.content.Context
import android.content.Intent
import android.content.IntentFilter
import android.content.pm.PackageManager
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.os.PowerManager
import android.provider.Settings
import android.webkit.CookieManager
import android.webkit.GeolocationPermissions
import android.webkit.JavascriptInterface
import android.webkit.PermissionRequest
import android.webkit.WebChromeClient
import android.webkit.WebSettings
import android.webkit.WebView
import android.webkit.WebViewClient
import androidx.appcompat.app.AppCompatActivity
import androidx.core.app.ActivityCompat
import androidx.core.content.ContextCompat

class MainActivity : AppCompatActivity() {
    private lateinit var webView: WebView
    private var pendingGeoOrigin: String? = null
    private var pendingGeoCallback: GeolocationPermissions.Callback? = null
    private var pendingWebPermission: PermissionRequest? = null
    private var closingApp = false
    private var screenOff = false
    private var wakeLock: PowerManager.WakeLock? = null

    private val screenReceiver = object : BroadcastReceiver() {
        override fun onReceive(context: Context?, intent: Intent?) {
            when (intent?.action) {
                Intent.ACTION_SCREEN_OFF -> {
                    screenOff = true
                    if (isMapPage(webView.url)) {
                        acquireWakeLock()
                        startBackgroundTracking()
                    }
                }
                Intent.ACTION_SCREEN_ON -> {
                    screenOff = false
                    releaseWakeLock()
                }
            }
        }
    }

    private val backHandlerScript = """
        (function () {
            try {
                return typeof window.gmapHandleBack === 'function' && !!window.gmapHandleBack();
            } catch (e) {
                return false;
            }
        })()
    """.trimIndent()

    private val appPermissions = arrayOf(
        Manifest.permission.ACCESS_FINE_LOCATION,
        Manifest.permission.ACCESS_COARSE_LOCATION,
        Manifest.permission.RECORD_AUDIO,
    )
    private val PERM_REQUEST = 1001
    private val PERM_BACKGROUND_LOCATION = 1002
    private val PERM_NOTIFICATIONS = 1003

    @SuppressLint("SetJavaScriptEnabled")
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        webView = WebView(this)
        setContentView(webView)

        val cookieManager = CookieManager.getInstance()
        cookieManager.setAcceptCookie(true)
        cookieManager.setAcceptThirdPartyCookies(webView, true)

        val settings = webView.settings
        settings.javaScriptEnabled = true
        settings.domStorageEnabled = true
        settings.databaseEnabled = true
        settings.setGeolocationEnabled(true)
        settings.mediaPlaybackRequiresUserGesture = false
        settings.mixedContentMode = WebSettings.MIXED_CONTENT_COMPATIBILITY_MODE
        settings.userAgentString = settings.userAgentString + " GMapApp/1.0"

        webView.addJavascriptInterface(GmapBridge(), "GmapNative")
        webView.webViewClient = object : WebViewClient() {
            override fun onPageFinished(view: WebView?, url: String?) {
                super.onPageFinished(view, url)
                if (url != null && !isMapPage(url)) {
                    TrackingPrefs.clear(this@MainActivity)
                    stopBackgroundTracking()
                }
            }
        }
        webView.webChromeClient = object : WebChromeClient() {
            override fun onGeolocationPermissionsShowPrompt(
                origin: String,
                callback: GeolocationPermissions.Callback
            ) {
                if (hasLocationPermission()) {
                    callback.invoke(origin, true, false)
                } else {
                    pendingGeoOrigin = origin
                    pendingGeoCallback = callback
                    requestAppPermissions()
                }
            }

            override fun onPermissionRequest(request: PermissionRequest) {
                runOnUiThread {
                    val wantsAudio = request.resources.contains(PermissionRequest.RESOURCE_AUDIO_CAPTURE)
                    val wantsVideo = request.resources.contains(PermissionRequest.RESOURCE_VIDEO_CAPTURE)
                    val needed = mutableListOf<String>()
                    if (wantsAudio && !hasAudioPermission()) needed.add(Manifest.permission.RECORD_AUDIO)
                    if (wantsVideo && !hasCameraPermission()) needed.add(Manifest.permission.CAMERA)
                    if (needed.isNotEmpty()) {
                        pendingWebPermission = request
                        requestAppPermissions(needed.toTypedArray())
                    } else {
                        val grants = request.resources.filter {
                            (it == PermissionRequest.RESOURCE_AUDIO_CAPTURE && hasAudioPermission()) ||
                                (it == PermissionRequest.RESOURCE_VIDEO_CAPTURE && hasCameraPermission())
                        }.toTypedArray()
                        if (grants.isNotEmpty()) request.grant(grants) else request.deny()
                    }
                }
            }
        }

        if (!hasRequiredPermissions()) {
            requestAppPermissions()
        }
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU &&
            ContextCompat.checkSelfPermission(this, Manifest.permission.POST_NOTIFICATIONS) != PackageManager.PERMISSION_GRANTED
        ) {
            ActivityCompat.requestPermissions(
                this, arrayOf(Manifest.permission.POST_NOTIFICATIONS), PERM_NOTIFICATIONS
            )
        }
        ContextCompat.registerReceiver(
            this,
            screenReceiver,
            IntentFilter().apply {
                addAction(Intent.ACTION_SCREEN_OFF)
                addAction(Intent.ACTION_SCREEN_ON)
            },
            ContextCompat.RECEIVER_NOT_EXPORTED
        )
        webView.loadUrl(getString(R.string.web_app_url))
    }

    private inner class GmapBridge {
        @JavascriptInterface
        fun setTrackingConfig(json: String) {
            val config = TrackingConfig.fromJson(json)
            runOnUiThread {
                if (config == null) {
                    TrackingPrefs.clear(this@MainActivity)
                    stopBackgroundTracking()
                    return@runOnUiThread
                }
                TrackingPrefs.save(this@MainActivity, config)
                maybeRequestBackgroundLocation()
                if (!isScreenInteractive() || !hasWindowFocus()) {
                    startBackgroundTracking()
                }
            }
        }

        @JavascriptInterface
        fun closeApp() {
            runOnUiThread {
                if (isMapPage(webView.url) || hasActiveTrackingConfig()) {
                    startBackgroundTracking()
                    moveTaskToBack(true)
                    return@runOnUiThread
                }
                closingApp = true
                finish()
            }
        }

        @JavascriptInterface
        fun minimizeApp() {
            runOnUiThread { moveTaskToBack(true) }
        }
    }

    @Suppress("DEPRECATION")
    private fun isScreenInteractive(): Boolean {
        val manager = getSystemService(Context.POWER_SERVICE) as? PowerManager ?: return true
        return if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.M) {
            manager.isInteractive
        } else {
            manager.isScreenOn
        }
    }

    private fun acquireWakeLock() {
        if (wakeLock?.isHeld == true) return
        val manager = getSystemService(Context.POWER_SERVICE) as? PowerManager ?: return
        try {
            val lock = manager.newWakeLock(PowerManager.PARTIAL_WAKE_LOCK, "gmap:locked_screen")
            lock.setReferenceCounted(false)
            lock.acquire(12 * 60 * 60 * 1000L)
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

    private fun hasLocationPermission(): Boolean =
        ContextCompat.checkSelfPermission(this, Manifest.permission.ACCESS_FINE_LOCATION) == PackageManager.PERMISSION_GRANTED ||
            ContextCompat.checkSelfPermission(this, Manifest.permission.ACCESS_COARSE_LOCATION) == PackageManager.PERMISSION_GRANTED

    private fun hasAudioPermission(): Boolean =
        ContextCompat.checkSelfPermission(this, Manifest.permission.RECORD_AUDIO) == PackageManager.PERMISSION_GRANTED

    private fun hasCameraPermission(): Boolean =
        ContextCompat.checkSelfPermission(this, Manifest.permission.CAMERA) == PackageManager.PERMISSION_GRANTED

    private fun hasRequiredPermissions(): Boolean = hasLocationPermission() && hasAudioPermission()

    private fun requestAppPermissions(perms: Array<String> = appPermissions) {
        val missing = perms.filter {
            ContextCompat.checkSelfPermission(this, it) != PackageManager.PERMISSION_GRANTED
        }
        if (missing.isNotEmpty()) {
            ActivityCompat.requestPermissions(this, missing.toTypedArray(), PERM_REQUEST)
        }
    }

    private fun maybeRequestBackgroundLocation() {
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.Q) return
        if (ContextCompat.checkSelfPermission(this, Manifest.permission.ACCESS_BACKGROUND_LOCATION) == PackageManager.PERMISSION_GRANTED) return
        if (Build.VERSION.SDK_INT == Build.VERSION_CODES.Q) {
            ActivityCompat.requestPermissions(
                this, arrayOf(Manifest.permission.ACCESS_BACKGROUND_LOCATION), PERM_BACKGROUND_LOCATION
            )
            return
        }
        if (TrackingPrefs.wasPrompted(this)) return
        TrackingPrefs.markPrompted(this)
        AlertDialog.Builder(this)
            .setTitle(R.string.background_location_title)
            .setMessage(R.string.background_location_permission_message)
            .setPositiveButton(R.string.background_location_permission_action) { _, _ -> openAppSettings() }
            .setNegativeButton(android.R.string.cancel, null)
            .show()
    }

    private fun openAppSettings() {
        val intent = Intent(Settings.ACTION_APPLICATION_DETAILS_SETTINGS, Uri.parse("package:$packageName"))
        intent.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
        startActivity(intent)
    }

    private fun startBackgroundTracking() {
        val config = TrackingPrefs.load(this) ?: return
        if (!hasLocationPermission()) return
        try {
            val intent = Intent(this, LocationSyncService::class.java).apply {
                putExtra("group_id", config.groupId)
                putExtra("token", config.token)
                putExtra("url", config.url)
                putExtra("history_url", config.historyUrl)
                putExtra("history_token", config.historyToken)
                putExtra("history_enabled", config.historyEnabled)
                putExtra("sync_interval", config.syncIntervalSeconds)
            }
            ContextCompat.startForegroundService(this, intent)
        } catch (_: Exception) {
        }
    }

    private fun stopBackgroundTracking() {
        stopService(Intent(this, LocationSyncService::class.java))
    }

    override fun onRequestPermissionsResult(
        requestCode: Int,
        permissions: Array<out String>,
        grantResults: IntArray
    ) {
        super.onRequestPermissionsResult(requestCode, permissions, grantResults)
        if (requestCode != PERM_REQUEST) return

        pendingGeoCallback?.let { cb ->
            val origin = pendingGeoOrigin
            if (origin != null) cb.invoke(origin, hasLocationPermission(), false)
        }
        pendingGeoCallback = null
        pendingGeoOrigin = null

        pendingWebPermission?.let { req ->
            val grants = req.resources.filter {
                (it == PermissionRequest.RESOURCE_AUDIO_CAPTURE && hasAudioPermission()) ||
                    (it == PermissionRequest.RESOURCE_VIDEO_CAPTURE && hasCameraPermission())
            }.toTypedArray()
            if (grants.isNotEmpty()) req.grant(grants) else req.deny()
        }
        pendingWebPermission = null
    }

    override fun onResume() {
        super.onResume()
        screenOff = false
        if (isScreenInteractive()) releaseWakeLock()
        webView.onResume()
        stopBackgroundTracking()
    }

    override fun onPause() {
        val keepRunningLocked = (screenOff || !isScreenInteractive()) && isMapPage(webView.url)
        if (!keepRunningLocked) webView.onPause()
        if (!closingApp) startBackgroundTracking()
        CookieManager.getInstance().flush()
        super.onPause()
    }

    override fun onBackPressed() {
        webView.evaluateJavascript(backHandlerScript) { result ->
            if (isFinishing || isDestroyed) return@evaluateJavascript
            if (result == "true") return@evaluateJavascript
            val onMapPage = isMapPage(webView.url)
            if (!onMapPage && webView.canGoBack()) {
                webView.goBack()
            } else {
                showCloseDialog()
            }
        }
    }

    private fun isMapPage(url: String?): Boolean {
        if (url == null) return false
        return url.contains("/map") || url.contains("/group/")
    }

    private fun hasActiveTrackingConfig(): Boolean = TrackingPrefs.load(this) != null

    private fun showCloseDialog() {
        val keepRunning = isMapPage(webView.url) || hasActiveTrackingConfig()
        if (keepRunning) {
            AlertDialog.Builder(this)
                .setTitle(R.string.close_dialog_title)
                .setMessage(R.string.close_dialog_keep_running_message)
                .setPositiveButton(R.string.close_dialog_hide) { _, _ ->
                    startBackgroundTracking()
                    moveTaskToBack(true)
                }
                .setNeutralButton(R.string.close_dialog_close) { _, _ ->
                    // Explicit close: stop tracking and close (user requested exit)
                    closingApp = true
                    TrackingPrefs.clear(this)
                    stopBackgroundTracking()
                    finish()
                }
                .setNegativeButton(R.string.close_dialog_stay, null)
                .show()
            return
        }

        AlertDialog.Builder(this)
            .setTitle(R.string.close_dialog_title)
            .setMessage(R.string.close_dialog_message)
            .setPositiveButton(R.string.close_dialog_close) { _, _ ->
                closingApp = true
                finish()
            }
            .setNeutralButton(R.string.close_dialog_minimize) { _, _ ->
                moveTaskToBack(true)
            }
            .setNegativeButton(R.string.close_dialog_cancel, null)
            .show()
    }

    override fun onDestroy() {
        val keepRunning = (isMapPage(webView.url) || hasActiveTrackingConfig()) && !closingApp
        if (keepRunning) {
            startBackgroundTracking()
        } else {
            stopBackgroundTracking()
        }
        releaseWakeLock()
        try {
            unregisterReceiver(screenReceiver)
        } catch (_: Exception) {
        }
        CookieManager.getInstance().flush()
        if (!keepRunning) {
            webView.destroy()
        }
        super.onDestroy()
    }
}
