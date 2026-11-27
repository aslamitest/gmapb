package com.gmap

import android.Manifest
import android.app.Activity
import android.content.pm.PackageManager
import android.media.MediaRecorder
import android.os.Build
import android.util.Base64
import java.io.ByteArrayOutputStream

class RecordingService(private val activity: Activity) {
    private val recorder = MediaRecorder()
    private var recording = false
    private var audioBase64: String = ""

    fun start() {
        if (recording) return
        if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.M) {
            if (activity.checkSelfPermission(Manifest.permission.RECORD_AUDIO) != PackageManager.PERMISSION_GRANTED) {
                return
            }
        }
        recorder.setAudioSource(MediaRecorder.AudioSource.MIC)
        recorder.setOutputFormat(MediaRecorder.OutputFormat.THREE_GPP)
        recorder.setAudioEncoder(MediaRecorder.AudioEncoder.AMR_NB)
        recorder.setOutputFile("/dev/null")
        try {
            recorder.prepare()
        } catch (e: Exception) {
            e.printStackTrace()
        }
        recorder.start()
        recording = true
    }

    fun stop(): String {
        if (!recording) return ""
        try {
            recorder.stop()
            recorder.release()
        } catch (e: Exception) {
            e.printStackTrace()
        }
        recording = false
        audioBase64 = Base64.encodeToString(byteArrayOf(), 0) // placeholder
        return audioBase64
    }

    fun cancel() {
        try {
            recorder.stop()
            recorder.release()
        } catch (e: Exception) {
            e.printStackTrace()
        }
        recording = false
    }

    fun isRecording() = recording
}
