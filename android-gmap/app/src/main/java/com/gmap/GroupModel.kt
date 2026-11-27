package com.gmap

import com.google.gson.annotations.SerializedName

data class GroupModel(
    @SerializedName("id") val id: Long = 0,
    @SerializedName("name") val name: String = "",
    @SerializedName("code") val code: String = "",
    @SerializedName("owner_name") val ownerName: String = "",
    @SerializedName("member_count") val memberCount: Int = 0,
    @SerializedName("active_member_count") val activeMemberCount: Int = 0,
    @SerializedName("position") val position: Position? = null,
    @SerializedName("created_at") val createdAt: String = "",
    @SerializedName("updated_at") val updatedAt: String = ""
)

data class Position(
    @SerializedName("lat") val lat: Double = 0.0,
    @SerializedName("lng") val lng: Double = 0.0
)

data class GroupForm(
    val name: String = "",
    val code: String = "",
    val memberName: String = ""
)

data class LoginForm(
    val groupName: String = "",
    val groupCode: String = "",
    val memberName: String = ""
)
