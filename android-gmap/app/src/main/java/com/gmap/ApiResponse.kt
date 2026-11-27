package com.gmap

import com.google.gson.annotations.SerializedName

data class ApiResponse<T>(
    @SerializedName("success") val success: Boolean = false,
    @SerializedName("message") val message: String = "",
    @SerializedName("data") val data: T? = null
)

data class AudioMessage(
    @SerializedName("id") val id: Long = 0,
    @SerializedName("group_id") val groupId: Long = 0,
    @SerializedName("member_name") val memberName: String = "",
    @SerializedName("audio_url") val audioUrl: String = "",
    @SerializedName("lat") val lat: Double = 0.0,
    @SerializedName("lng") val lng: Double = 0.0,
    @SerializedName("created_at") val createdAt: String = ""
)
