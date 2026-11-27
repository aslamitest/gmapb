package com.gmap

import retrofit2.Retrofit
import retrofit2.converter.gson.GsonConverterFactory

object ClientService {
    private const val BASE_URL = "https://gmap.ac9.ir/"

    private val retrofit: Retrofit by lazy {
        Retrofit.Builder()
            .baseUrl(BASE_URL)
            .addConverterFactory(GsonConverterFactory.create())
            .build()
    }

    val groupService: GroupService = retrofit.create(GroupService::class.java)


    fun <T> call(call: retrofit2.Call<T>, onSuccess: (T) -> Unit, onFailure: (Throwable) -> Unit) {
        call.enqueue(object : retrofit2.Callback<T> {
            override fun onResponse(call: retrofit2.Call<T>, response: retrofit2.Response<T>) {
                if (response.isSuccessful && response.body() != null) {
                    onSuccess(response.body()!!)
                } else {
                    onFailure(RuntimeException("HTTP ${response.code()}"))
                }
            }

            override fun onFailure(call: retrofit2.Call<T>, t: Throwable) {
                onFailure(t)
            }
        })
    }
}
