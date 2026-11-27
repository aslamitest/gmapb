package com.gmap

import android.os.Bundle
import android.view.LayoutInflater
import android.view.View
import android.view.ViewGroup
import android.widget.ArrayAdapter
import android.widget.Button
import android.widget.EditText
import android.widget.ImageButton
import android.widget.ListView
import android.widget.TextView
import androidx.appcompat.app.AppCompatActivity

class RouteEditorActivity : AppCompatActivity() {
    private val points = mutableListOf<Position>()

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        setContentView(R.layout.activity_route_editor)

        val addWaypoint = findViewById<ImageButton>(R.id.btn_add_waypoint)
        val btnSave = findViewById<Button>(R.id.btn_save_route)
        val btnClear = findViewById<Button>(R.id.btn_clear_route)
        val listView = findViewById<ListView>(R.id.list_points)
        val empty = findViewById<TextView>(R.id.empty_view)

        val adapter = ArrayAdapter<Position>(this, android.R.layout.simple_list_item_1, points)
        listView.adapter = adapter
        empty.visibility = View.GONE

        addWaypoint.setOnClickListener {
            points.add(Position(lat = 0.0, lng = 0.0))
            adapter.notifyDataSetChanged()
            val origin = findViewById<EditText>(R.id.input_origin)
            val dest = findViewById<EditText>(R.id.input_destination)
            origin.text?.clear()
            dest.text?.clear()
        }

        btnSave.setOnClickListener {
            val call = ClientService.groupService.saveRoute("demo", RouteRequest(points = points))
            ClientService.call(call, { Toast.makeText(this, getString(R.string.label_route_changed), Toast.LENGTH_SHORT).show() }, { t -> Toast.makeText(this, getString(R.string.error_network), Toast.LENGTH_SHORT).show() })
        }

        btnClear.setOnClickListener {
            points.clear()
            adapter.notifyDataSetChanged()
        }
    }
}
