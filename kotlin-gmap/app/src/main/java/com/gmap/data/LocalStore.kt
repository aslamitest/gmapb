package com.gmap.data

import android.content.Context
import org.json.JSONArray
import org.json.JSONObject
import java.io.File
import java.text.SimpleDateFormat
import java.util.*

data class TrackPoint(val lat: Double, val lng: Double, val at: Long)

object LocalStore {
    private fun dir(ctx: Context): File = File(ctx.filesDir, "tracks").apply { mkdirs() }
    private fun dayKey(at: Long): String = SimpleDateFormat("yyyy-MM-dd", Locale.US).format(Date(at))
    private fun file(ctx: Context, day: String): File = File(dir(ctx), "$day.json")

    @Synchronized
    fun addPoint(ctx: Context, lat: Double, lng: Double, at: Long) {
        val day = dayKey(at)
        val arr = readArray(ctx, day)
        val last = if (arr.length() > 0) arr.getJSONObject(arr.length() - 1) else null
        if (last != null) {
            val d = distanceMeters(last.getDouble("lat"), last.getDouble("lng"), lat, lng)
            val dt = at - last.optLong("at", 0)
            if (d < 5 && dt < 5000) return
        }
        val o = JSONObject().put("lat", lat).put("lng", lng).put("at", at)
        arr.put(o)
        // cap per day to avoid runaway
        val trimmed = if (arr.length() > 20000) {
            val n = JSONArray(); val start = arr.length() - 20000
            for (i in start until arr.length()) n.put(arr.get(i)); n
        } else arr
        file(ctx, day).writeText(trimmed.toString())
    }

    @Synchronized
    fun readDay(ctx: Context, day: String): List<TrackPoint> {
        val arr = readArray(ctx, day)
        val out = ArrayList<TrackPoint>(arr.length())
        for (i in 0 until arr.length()) {
            val o = arr.optJSONObject(i) ?: continue
            out.add(TrackPoint(o.optDouble("lat"), o.optDouble("lng"), o.optLong("at")))
        }
        return out
    }

    @Synchronized
    fun listDays(ctx: Context): List<Pair<String, Int>> {
        val files = dir(ctx).listFiles()?.filter { it.name.endsWith(".json") } ?: emptyList()
        return files.map { f ->
            val day = f.name.removeSuffix(".json")
            val count = try { JSONArray(f.readText()).length() } catch (_: Exception) { 0 }
            day to count
        }.sortedByDescending { it.first }
    }

    @Synchronized
    fun readRange(ctx: Context, days: List<String>): List<TrackPoint> {
        val out = mutableListOf<TrackPoint>()
        for (d in days.sorted()) out.addAll(readDay(ctx, d))
        return out
    }

    private fun readArray(ctx: Context, day: String): JSONArray {
        val f = file(ctx, day)
        if (!f.exists()) return JSONArray()
        return try { JSONArray(f.readText()) } catch (_: Exception) { JSONArray() }
    }

    fun distanceMeters(lat1: Double, lon1: Double, lat2: Double, lon2: Double): Double {
        val R = 6371000.0
        val dLat = Math.toRadians(lat2 - lat1)
        val dLon = Math.toRadians(lon2 - lon1)
        val a = Math.sin(dLat / 2) * Math.sin(dLat / 2) +
            Math.cos(Math.toRadians(lat1)) * Math.cos(Math.toRadians(lat2)) *
            Math.sin(dLon / 2) * Math.sin(dLon / 2)
        return 2 * R * Math.asin(Math.sqrt(a))
    }
}
