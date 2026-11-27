package com.gmap

import android.content.Intent
import android.os.Bundle
import android.widget.Button
import android.widget.EditText
import android.widget.LinearLayout
import android.widget.TextView
import androidx.appcompat.app.AppCompatActivity

class MainActivity : AppCompatActivity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        setContentView(R.layout.activity_main)

        val groupName = findViewById<EditText>(R.id.input_group_name)
        val groupCode = findViewById<EditText>(R.id.input_group_code)
        val memberName = findViewById<EditText>(R.id.input_member_name)
        val btnCreate = findViewById<Button>(R.id.btn_create_group)
        val btnLogin = findViewById<Button>(R.id.btn_login)

        btnCreate.setOnClickListener {
            val g = groupName.text.toString().trim()
            val c = groupCode.text.toString().trim()
            val m = memberName.text.toString().trim()
            if (g.isBlank() || c.isBlank() || m.isBlank()) {
                val tv = findViewById<TextView>(R.id.error_message)
                tv.text = getString(R.string.error_empty_field)
                return@setOnClickListener
            }
            val intent = Intent(this, GroupListActivity::class.java).apply {
                putExtra("group_code", c)
                putExtra("member_name", m)
            }
            startActivity(intent)
        }

        btnLogin.setOnClickListener {
            val g = groupName.text.toString().trim()
            val c = groupCode.text.toString().trim()
            val m = memberName.text.toString().trim()
            if (g.isBlank() || c.isBlank() || m.isBlank()) {
                val tv = findViewById<TextView>(R.id.error_message)
                tv.text = getString(R.string.error_empty_field)
                return@setOnClickListener
            }
            val intent = Intent(this, GroupListActivity::class.java).apply {
                putExtra("group_code", c)
                putExtra("member_name", m)
            }
            startActivity(intent)
        }
    }
}
