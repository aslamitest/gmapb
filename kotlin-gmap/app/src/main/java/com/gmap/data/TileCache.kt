package com.gmap.data

import android.content.Context
import okhttp3.OkHttpClient
import okhttp3.Request
import java.io.File
import java.util.concurrent.TimeUnit
import kotlin.math.*

object TileCache {
    private val client = OkHttpClient.Builder().connectTimeout(15, TimeUnit.SECONDS).readTimeout(20, TimeUnit.SECONDS).build()

    fun tileFile(ctx: Context, z: Int, x: Int, y: Int): File {
        return File(File(ctx.filesDir, "tiles/$z/$x"), "$y.png")
    }

    fun has(ctx: Context, z: Int, x: Int, y: Int): Boolean = tileFile(ctx, z, x, y).exists()

    fun get(ctx: Context, z: Int, x: Int, y: Int): File? {
        val f = tileFile(ctx, z, x, y)
        return if (f.exists() && f.length() > 0) f else null
    }

    fun downloadTile(ctx: Context, z: Int, x: Int, y: Int): Boolean {
        val f = tileFile(ctx, z, x, y)
        if (f.exists() && f.length() > 0) return true
        f.parentFile?.mkdirs()
        val hosts = listOf("a", "b", "c")
        for (h in hosts) {
            try {
                val url = "https://$h.tile.openstreetmap.org/$z/$x/$y.png"
                val req = Request.Builder().url(url).header("User-Agent", "GMapNative/1.0").build()
                client.newCall(req).execute().use { resp ->
                    if (!resp.isSuccessful) return@use
                    val bytes = resp.body?.bytes() ?: return@use
                    f.writeBytes(bytes)
                    return true
                }
            } catch (_: Exception) { }
        }
        return false
    }

    fun downloadAround(ctx: Context, lat: Double, lng: Double, radiusMeters: Double, zooms: IntRange, onProgress: (Int, Int) -> Unit = { _, _ -> }): Int {
        val tiles = linkedSetOf<Triple<Int, Int, Int>>()
        for (z in zooms) {
            val (cx, cy) = latLngToTile(lat, lng, z)
            val rTiles = radiusToTiles(lat, radiusMeters, z)
            val minX = (cx - rTiles).coerceAtLeast(0)
            val maxX = (cx + rTiles)
            val minY = (cy - rTiles).coerceAtLeast(0)
            val maxY = (cy + rTiles)
            for (x in minX..maxX) for (y in minY..maxY) tiles.add(Triple(z, x, y))
        }
        val total = tiles.size
        var done = 0
        for ((z, x, y) in tiles) {
            downloadTile(ctx, z, x, y)
            done++
            if (done % 10 == 0 || done == total) onProgress(done, total)
        }
        return total
    }

    fun downloadForPoints(ctx: Context, points: List<Pair<Double, Double>>, radiusMeters: Double, zooms: IntRange = 13..16, onProgress: (Int, Int) -> Unit = { _, _ -> }): Int {
        val tiles = linkedSetOf<Triple<Int, Int, Int>>()
        for ((lat, lng) in points) {
            for (z in zooms) {
                val (cx, cy) = latLngToTile(lat, lng, z)
                val rTiles = radiusToTiles(lat, radiusMeters, z)
                val minX = (cx - rTiles).coerceAtLeast(0)
                val maxX = cx + rTiles
                val maxTile = (1 shl z) - 1
                val minY = (cy - rTiles).coerceAtLeast(0)
                val maxY = (cy + rTiles).coerceAtMost(maxTile)
                for (x in minX..maxX.coerceAtMost(maxTile)) for (y in minY..maxY) tiles.add(Triple(z, x, y))
            }
        }
        val total = tiles.size
        var done = 0
        for ((z, x, y) in tiles) {
            downloadTile(ctx, z, x, y)
            done++
            if (done % 10 == 0 || done == total) onProgress(done, total)
        }
        return total
    }

    private fun latLngToTile(lat: Double, lng: Double, z: Int): Pair<Int, Int> {
        val n = 2.0.pow(z.toDouble())
        val x = ((lng + 180.0) / 360.0 * n).toInt()
        val latRad = Math.toRadians(lat)
        val y = ((1.0 - asinh(tan(latRad)) / Math.PI) / 2.0 * n).toInt()
        return x to y
    }

    private fun radiusToTiles(lat: Double, radiusMeters: Double, z: Int): Int {
        val mPerTile = 156543.03392 * cos(Math.toRadians(lat)) / 2.0.pow(z.toDouble())
        return ceil(radiusMeters / mPerTile).toInt().coerceAtLeast(1)
    }
}
