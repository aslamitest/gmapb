package com.gmap.net

import android.content.Context
import com.google.gson.Gson
import com.google.gson.JsonObject
import okhttp3.*
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.RequestBody.Companion.asRequestBody
import okhttp3.RequestBody.Companion.toRequestBody
import java.io.File
import java.io.IOException
import java.util.concurrent.TimeUnit

object Api {
    private val gson = Gson()
    private val jsonType = "application/json; charset=utf-8".toMediaType()
    private val client: OkHttpClient = OkHttpClient.Builder()
        .connectTimeout(20, TimeUnit.SECONDS)
        .readTimeout(30, TimeUnit.SECONDS)
        .writeTimeout(30, TimeUnit.SECONDS)
        .build()

    private const val PREF = "gmap_auth"
    private const val KEY_TOKEN = "token"
    private const val KEY_BASE = "base_url"

    fun baseUrl(ctx: Context): String =
        ctx.getSharedPreferences(PREF, Context.MODE_PRIVATE).getString(KEY_BASE, "https://gmap.ac9.ir") ?: "https://gmap.ac9.ir"

    fun setBaseUrl(ctx: Context, url: String) {
        ctx.getSharedPreferences(PREF, Context.MODE_PRIVATE).edit().putString(KEY_BASE, url.trimEnd('/')).apply()
    }

    fun token(ctx: Context): String? =
        ctx.getSharedPreferences(PREF, Context.MODE_PRIVATE).getString(KEY_TOKEN, null)

    fun setToken(ctx: Context, token: String?) {
        ctx.getSharedPreferences(PREF, Context.MODE_PRIVATE).edit().putString(KEY_TOKEN, token).apply()
    }

    fun isLoggedIn(ctx: Context): Boolean = !token(ctx).isNullOrBlank()

    fun get(ctx: Context, path: String, auth: Boolean = true): JsonObject =
        request(ctx, "GET", path, null, auth)

    fun post(ctx: Context, path: String, body: JsonObject, auth: Boolean = true): JsonObject =
        request(ctx, "POST", path, body.toString().toRequestBody(jsonType), auth)

    fun delete(ctx: Context, path: String, auth: Boolean = true): JsonObject =
        request(ctx, "DELETE", path, null, auth)

    fun uploadAudio(ctx: Context, path: String, file: File): JsonObject {
        val body = MultipartBody.Builder().setType(MultipartBody.FORM)
            .addFormDataPart("audio", file.name, file.asRequestBody("audio/m4a".toMediaType()))
            .build()
        return request(ctx, "POST", path, body, true)
    }

    private fun request(ctx: Context, method: String, path: String, body: RequestBody?, auth: Boolean): JsonObject {
        val url = baseUrl(ctx).trimEnd('/') + path
        val b = Request.Builder().url(url).header("Accept", "application/json")
        if (auth) {
            val t = token(ctx)
            if (!t.isNullOrBlank()) b.header("Authorization", "Bearer $t")
        }
        when (method) {
            "POST" -> b.post(body ?: ByteArray(0).toRequestBody(null))
            "DELETE" -> if (body != null) b.delete(body) else b.delete()
            else -> b.get()
        }
        client.newCall(b.build()).execute().use { resp ->
            val text = resp.body?.string().orEmpty()
            if (resp.code == 401 && auth) {
                setToken(ctx, null)
                throw ApiException(401, "unauthorized")
            }
            val json = try { gson.fromJson(text, JsonObject::class.java) ?: JsonObject() } catch (_: Exception) { JsonObject().apply { addProperty("raw", text) } }
            if (!resp.isSuccessful) {
                val msg = when {
                    json.has("message") -> json.get("message").asString
                    json.has("error") -> json.get("error").asString
                    else -> "HTTP ${resp.code}"
                }
                throw ApiException(resp.code, msg)
            }
            return json
        }
    }

    fun absoluteUrl(ctx: Context, maybeRelative: String): String {
        if (maybeRelative.startsWith("http://") || maybeRelative.startsWith("https://")) return maybeRelative
        return baseUrl(ctx).trimEnd('/') + "/" + maybeRelative.trimStart('/')
    }
}

class ApiException(val code: Int, override val message: String) : IOException(message)
