package com.gmap

import android.Manifest
import android.content.pm.PackageManager
import android.os.Bundle
import android.widget.Button
import android.widget.TextView
import android.widget.Toast
import androidx.appcompat.app.AppCompatActivity

class AudioRecorderActivity : AppCompatActivity() {
    private lateinit var recording: RecordingService
    private var memberName = ""

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        setContentView(R.layout.activity_audio_recorder)
        memberName = intent.getStringExtra("member_name").orEmpty()

        recording = RecordingService(this)

        val btnStart = findViewById<Button>(R.id.btn_start_recording)
        val btnStop = findViewById<Button>(R.id.btn_stop_recording)
        val tvStatus = findViewById<TextView>(R.id.tv_status)

        btnStart.setOnClickListener {
            if (!checkPermission()) return@setOnClickListener
            recording.start()
            btnStart.isEnabled = false
            btnStop.isEnabled = true
            tvStatus.text = getString(R.string.btn_start_recording)
        }

        btnStop.setOnClickListener {
            if (!recording.isRecording()) return
            val b64 = recording.stop()
            btnStart.isEnabled = true
            btnStop.isEnabled = false
            tvStatus.text = getString(R.string.msg_upload_ok, b64.take(20))
            uploadAudio(b64)
        }
    }

    private fun checkPermission(): Boolean {
        if (checkSelfPermission(Manifest.permission.RECORD_AUDIO) != PackageManager.PERMISSION_GRANTED) {
            requestPermissions(arrayOf(Manifest.permission.RECORD_AUDIO), 100)
            return false
        }
        return true
    }

    override fun onRequestPermissionsResult(requestCode: Int, permissions: Array<out String>, grantResults: IntArray) {
        super.onRequestPermissionsResult(requestCode, permissions, grantResults)
        if (requestCode == 100 && grantResults.isNotEmpty() && grantResults[0] == PackageManager.PERMISSION_GRANTED) {
            startRecording()
        } else {
            Toast.makeText(this, "دسترسی ضبط صدا رد شد.", Toast.LENGTH_SHORT).show()
        }
    }

    private fun startRecording() {
        recording.start()
        findViewById<Button>(R.id.btn_start_recording).isEnabled = false
        findViewById<Button>(R.id.btn_stop_recording).isEnabled = true
    }

    private fun uploadAudio(audioBase64: String) {
        val body = AudioUpload(memberName = memberName, audioBase64 = audioBase64)
        val call = ClientService.audioService.uploadAudio("demo", body)
        ClientService.call(call, { Toast.makeText(this, getString(R.string.msg_send_ok), Toast.LENGTH_SHORT).show() }, { t -> Toast.makeText(this, getString(R.string.msg_send_failed), Toast.LENGTH_SHORT).show() })
    }
}
