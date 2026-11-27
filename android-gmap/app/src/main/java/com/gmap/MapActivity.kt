package com.gmap

import android.Manifest
import android.content.pm.PackageManager
import android.graphics.Color
import android.location.Location
import android.location.LocationListener
import android.location.LocationManager
import android.os.Bundle
import android.view.Menu
import android.view.MenuItem
import android.widget.ImageButton
import android.widget.LinearLayout
import android.widget.TextView
import android.widget.Toast
import androidx.appcompat.app.AppCompatActivity
import androidx.core.app.ActivityCompat

class MapActivity : AppCompatActivity(), LocationListener {
    private val memberPositions = mutableMapOf<String, Pair<Double, Double>>()
    private var groupId: Long = 0L
    private var memberName = ""
    private val positionTimer = java.util.Timer()
    private var isLocating = false
    private var locationProvider: String? = null

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        setContentView(R.layout.activity_map)

        groupId = intent.getLongExtra("group_id", 0L)
        memberName = intent.getStringExtra("member_name").orEmpty()

        findViewById<ImageButton>(R.id.btn_toggle_route_panel).setOnClickListener {
            Toast.makeText(this, R.string.btn_toggle_route_panel, Toast.LENGTH_SHORT).show()
        }

        findViewById<ImageButton>(R.id.btn_toggle_voice_panel).setOnClickListener {
            Toast.makeText(this, R.string.btn_toggle_voice_panel, Toast.LENGTH_SHORT).show()
        }

        refreshPosition()
        startPositionUpdates()
    }

    private fun startPositionUpdates() {
        val lm = getSystemService(LOCATION_SERVICE) as LocationManager
        locationProvider = if (ActivityCompat.checkSelfPermission(this, Manifest.permission.ACCESS_FINE_LOCATION) == PackageManager.PERMISSION_GRANTED) {
            LocationManager.GPS_PROVIDER
        } else null
        if (locationProvider != null) {
            try {
                lm.requestLocationUpdates(locationProvider!!, 5000, 10f, this)
                isLocating = true
            } catch (e: SecurityException) {
                e.printStackTrace()
            }
        }
    }

    override fun onLocationChanged(location: Location) {
        val lat = location.latitude
        val lng = location.longitude
        memberPositions[memberName] = Pair(lat, lng)
        updateCount()
        if (groupId != 0L) {
            syncPosition(lat, lng)
        }
    }

    override fun onStatusChanged(provider: String?, status: Int, extras: Bundle?) {}
    override fun onProviderEnabled(provider: String?) {}
    override fun onProviderDisabled(provider: String?) {}

    private fun syncPosition(lat: Double, lng: Double) {
        val body = object : PositionUpdate {
            override val member_name: String = memberName
            override val lat: Double = lat
            override val lng: Double = lng
        }
        val call = ClientService.groupService.syncPosition(groupId.toString(), body)
        ClientService.call(call, ::onSyncOk, { t -> Toast.makeText(this, getString(R.string.error_network), Toast.LENGTH_SHORT).show() })
    }

    private fun onSyncOk(response: GroupModel) {}

    private fun updateCount() {
        val tv = findViewById<TextView>(R.id.label_member_count)
        tv.text = getString(R.string.label_member_count, memberPositions.size)
    }

    override fun onCreateOptionsMenu(menu: Menu): Boolean {
        menu.add(Menu.NONE, 1, 0, R.string.btn_toggle_voice_panel)
        return true
    }

    override fun onOptionsItemSelected(item: MenuItem): Boolean = true

    override fun onDestroy() {
        super.onDestroy()
        positionTimer.cancel()
        try {
            getSystemService(LOCATION_SERVICE) as LocationManager?.
                    removeUpdates(this)
        } catch (e: Exception) { }
    }
}
