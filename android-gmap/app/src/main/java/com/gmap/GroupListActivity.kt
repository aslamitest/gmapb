package com.gmap

import android.content.Intent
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
import android.widget.Toast
import androidx.appcompat.app.AppCompatActivity

class GroupListActivity : AppCompatActivity() {
    private lateinit var listView: ListView
    private lateinit var emptyView: TextView
    private val groups = mutableListOf<GroupModel>()
    private var selectedGroup: GroupModel? = null
    private var memberName: String = ""

    private val adapter = ArrayAdapter<GroupModel>(this, android.R.layout.simple_list_item_1, groups)

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        setContentView(R.layout.activity_group_list)

        val fab = findViewById<ImageButton>(R.id.fab_create_group)
        fab.setOnClickListener { openCreateGroup() }

        emptyView = findViewById(R.id.empty_view)
        listView = findViewById(R.id.list_groups)
        listView.emptyView = emptyView
        listView.adapter = adapter

        memberName = intent.getStringExtra("member_name").orEmpty()
        val code = intent.getStringExtra("group_code").orEmpty()
        if (code.isNotBlank()) {
            loadGroup(code)
        } else {
            refreshGroups()
        }
    }

    private fun loadGroup(code: String) {
        val call = ClientService.groupService.getGroup(code)
        call.enqueue(object : retrofit2.Callback<ApiResponse<GroupModel>> {
            override fun onResponse(
                call: retrofit2.Call<ApiResponse<GroupModel>>,
                response: retrofit2.Response<ApiResponse<GroupModel>>
            ) {
                if (response.isSuccessful && response.body()?.success == true && response.body()?.data != null) {
                    val g = response.body()!!.data!!
                    groups.clear()
                    groups.add(g)
                    adapter.notifyDataSetChanged()
                    Toast.makeText(this@GroupListActivity, "عضو گرامی: ${g.name}", Toast.LENGTH_SHORT).show()
                    openMap(g)
                } else {
                    Toast.makeText(this@GroupListActivity, response.body()?.message ?: "غلط", Toast.LENGTH_SHORT).show()
                }
            }

            override fun onFailure(call: retrofit2.Call<ApiResponse<GroupModel>>, t: Throwable) {
                Toast.makeText(this@GroupListActivity, getString(R.string.error_network), Toast.LENGTH_SHORT).show()
            }
        })
    }

    override fun onResume() {
        super.onResume()
        if (selectedGroup == null) refreshGroups()
    }

    private fun refreshGroups() {
        val call = ClientService.groupService.getGroup("all")
        call.enqueue(object : retrofit2.Callback<ApiResponse<List<GroupModel>>> {
            override fun onResponse(
                call: retrofit2.Call<ApiResponse<List<GroupModel>>>,
                response: retrofit2.Response<ApiResponse<List<GroupModel>>>
            ) {
                if (response.isSuccessful && response.body()?.success == true && response.body()?.data != null) {
                    groups.clear()
                    groups.addAll(response.body()!!.data!!)
                    adapter.notifyDataSetChanged()
                    selectedGroup = null
                    openMapIfOne(groups.size == 1)
                } else {
                    emptyView.visibility = View.VISIBLE
                    listView.visibility = View.GONE
                }
            }

            override fun onFailure(call: retrofit2.Call<ApiResponse<List<GroupModel>>>, t: Throwable) {
                Toast.makeText(this@GroupListActivity, getString(R.string.error_network), Toast.LENGTH_SHORT).show()
            }
        })
    }

    private fun openCreateGroup() {
        val intent = Intent(this, GroupListActivity::class.java).apply {
            putExtra("member_name", memberName)
        }
        startActivity(intent)
    }

    private fun openMap(group: GroupModel) {
        val intent = Intent(this, MapActivity::class.java).apply {
            putExtra("group_code", group.code)
            putExtra("member_name", memberName)
            putExtra("group_id", group.id)
        }
        startActivity(intent)
    }

    private fun openMapIfOne(count: Int) {
        if (count == 1) {
            val g = groups.first()
            openMap(g)
        }
    }
}
