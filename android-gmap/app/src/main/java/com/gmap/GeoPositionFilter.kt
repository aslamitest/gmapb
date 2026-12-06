package com.gmap

import kotlin.math.PI
import kotlin.math.cos
import kotlin.math.hypot
import kotlin.math.max

class GeoPositionFilter {
    data class Result(val lat: Double, val lng: Double, val ok: Boolean)

    private companion object {
        const val MIN_ACCURACY = 4.0
        const val MAX_ACCURACY = 500.0
        const val MAX_SPEED = 45.0
        const val PROCESS_ACCEL = 0.9
        const val GATE2 = 25.0
        const val RESET_AFTER_REJECTS = 4
        const val MAX_GAP_MS = 20_000L
        const val REBASE_METERS = 50_000.0
    }

    private class Axis {
        var p = 0.0
        var v = 0.0
        var p00 = 0.0
        var p01 = 0.0
        var p10 = 0.0
        var p11 = 0.0

        fun reset(r: Double) {
            p = 0.0
            v = 0.0
            p00 = r
            p01 = 0.0
            p10 = 0.0
            p11 = 100.0
        }
    }

    private var refLat = 0.0
    private var refLng = 0.0
    private var mPerLat = 111320.0
    private var mPerLng = 111320.0
    private var ready = false
    private var lastTs = 0L
    private var rejects = 0
    private val ax = Axis()
    private val ay = Axis()

    fun update(lat: Double, lng: Double, accuracy: Double, tsMs: Long): Result {
        val acc = if (accuracy.isFinite()) accuracy.coerceIn(MIN_ACCURACY, MAX_ACCURACY) else MAX_ACCURACY
        val r = acc * acc
        if (!ready) {
            reset(lat, lng, r)
            lastTs = tsMs
            return Result(lat, lng, true)
        }
        var dtMs = tsMs - lastTs
        if (dtMs <= 0L) dtMs = 10L
        if (dtMs > MAX_GAP_MS) {
            reset(lat, lng, r)
            lastTs = tsMs
            return Result(lat, lng, true)
        }
        lastTs = tsMs

        val dt = dtMs / 1000.0
        val q = PROCESS_ACCEL * PROCESS_ACCEL
        predictAxis(ax, dt, q)
        predictAxis(ay, dt, q)

        val mx = (lng - refLng) * mPerLng
        val my = (lat - refLat) * mPerLat
        val dx = mx - ax.p
        val dy = my - ay.p
        val dist = hypot(dx, dy)
        val mahal = (dx * dx) / (ax.p00 + r) + (dy * dy) / (ay.p00 + r)
        val hardDist = MAX_SPEED * max(dt, 1.0) + 3 * acc + 20

        if (mahal > GATE2 || dist > hardDist) {
            rejects++
            if (rejects >= RESET_AFTER_REJECTS) {
                reset(lat, lng, r)
                lastTs = tsMs
                return Result(lat, lng, true)
            }
            return Result(refLat + ay.p / mPerLat, refLng + ax.p / mPerLng, false)
        }

        rejects = 0
        updateAxis(ax, mx, r)
        updateAxis(ay, my, r)

        if (hypot(ax.p, ay.p) > REBASE_METERS) {
            val outLat = refLat + ay.p / mPerLat
            val outLng = refLng + ax.p / mPerLng
            setRef(outLat, outLng)
            ax.p = 0.0
            ay.p = 0.0
        }

        return Result(refLat + ay.p / mPerLat, refLng + ax.p / mPerLng, true)
    }

    private fun setRef(lat: Double, lng: Double) {
        refLat = lat
        refLng = lng
        val rad = lat * PI / 180.0
        mPerLat = 111132.92 - 559.82 * cos(2 * rad) + 1.175 * cos(4 * rad)
        mPerLng = max(1.0, 111412.84 * cos(rad) - 93.5 * cos(3 * rad))
    }

    private fun reset(lat: Double, lng: Double, r: Double) {
        setRef(lat, lng)
        ax.reset(r)
        ay.reset(r)
        ready = true
        lastTs = 0L
        rejects = 0
    }

    private fun predictAxis(a: Axis, dt: Double, q: Double) {
        a.p += a.v * dt
        val dt2 = dt * dt
        val dt3 = dt2 * dt
        val dt4 = dt2 * dt2
        val p00 = a.p00 + dt * (a.p10 + a.p01) + dt2 * a.p11 + q * dt4 / 4.0
        val p01 = a.p01 + dt * a.p11 + q * dt3 / 2.0
        val p10 = a.p10 + dt * a.p11 + q * dt3 / 2.0
        val p11 = a.p11 + q * dt2
        a.p00 = p00
        a.p01 = p01
        a.p10 = p10
        a.p11 = p11
    }

    private fun updateAxis(a: Axis, z: Double, r: Double) {
        val s = a.p00 + r
        if (s <= 1e-9) return
        val k0 = a.p00 / s
        val k1 = a.p10 / s
        val innov = z - a.p
        a.p += k0 * innov
        a.v += k1 * innov
        val p00 = a.p00
        val p01 = a.p01
        a.p00 = p00 - k0 * p00
        a.p01 = p01 - k0 * p01
        a.p10 = a.p10 - k1 * p00
        a.p11 = a.p11 - k1 * p01
    }
}
