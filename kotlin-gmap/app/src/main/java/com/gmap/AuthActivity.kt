package com.gmap

import android.content.Intent
import android.os.Bundle
import android.view.View
import android.widget.*
import androidx.appcompat.app.AppCompatActivity
import androidx.lifecycle.lifecycleScope
import com.gmap.net.Api
import com.gmap.net.ApiException
import com.google.gson.JsonObject
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext

class AuthActivity : AppCompatActivity() {
    private lateinit var phone: EditText
    private lateinit var name: EditText
    private lateinit var pass: EditText
    private lateinit var pass2: EditText
    private lateinit var code: EditText
    private lateinit var status: TextView
    private lateinit var btnLogin: Button
    private lateinit var btnRegister: Button
    private lateinit var btnSendCode: Button
    private lateinit var btnVerify: Button
    private lateinit var registerBox: LinearLayout
    private lateinit var verifyBox: LinearLayout

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        if (Api.isLoggedIn(this)) { goMain(); return }
        setContentView(R.layout.activity_auth)

        phone = findViewById(R.id.input_phone)
        name = findViewById(R.id.input_name)
        pass = findViewById(R.id.input_password)
        pass2 = findViewById(R.id.input_password2)
        code = findViewById(R.id.input_code)
        status = findViewById(R.id.status_text)
        btnLogin = findViewById(R.id.btn_login)
        btnRegister = findViewById(R.id.btn_register)
        btnSendCode = findViewById(R.id.btn_send_code)
        btnVerify = findViewById(R.id.btn_verify)
        registerBox = findViewById(R.id.register_box)
        verifyBox = findViewById(R.id.verify_box)

        findViewById<TextView>(R.id.toggle_register).setOnClickListener {
            registerBox.visibility = if (registerBox.visibility == View.VISIBLE) View.GONE else View.VISIBLE
        }

        btnLogin.setOnClickListener { doLogin() }
        btnSendCode.setOnClickListener { doRegister() }
        btnVerify.setOnClickListener { doVerify() }
    }

    private fun goMain() {
        startActivity(Intent(this, MainActivity::class.java))
        finish()
    }

    private fun setBusy(busy: Boolean, msg: String = "") {
        status.text = msg
        listOf(btnLogin, btnSendCode, btnVerify).forEach { it.isEnabled = !busy }
    }

    private fun doLogin() {
        val p = phone.text.toString().trim()
        val pw = pass.text.toString()
        if (p.isEmpty() || pw.isEmpty()) { status.text = "شماره و رمز را وارد کنید"; return }
        setBusy(true, "در حال ورود...")
        lifecycleScope.launch {
            try {
                val res = withContext(Dispatchers.IO) {
                    Api.post(this@AuthActivity, "/api/app/login", JsonObject().apply {
                        addProperty("phone", p); addProperty("password", pw)
                    }, auth = false)
                }
                val token = res.get("token").asString
                Api.setToken(this@AuthActivity, token)
                goMain()
            } catch (e: ApiException) {
                setBusy(false, e.message)
            } catch (e: Exception) {
                setBusy(false, "خطا در اتصال")
            }
        }
    }

    private fun doRegister() {
        val p = phone.text.toString().trim()
        val n = name.text.toString().trim()
        val pw = pass.text.toString()
        val pw2 = pass2.text.toString()
        if (n.isEmpty() || p.isEmpty() || pw.length < 6) { status.text = "نام، شماره و رمز (حداقل ۶) را وارد کنید"; return }
        if (pw != pw2) { status.text = "رمز عبور یکسان نیست"; return }
        setBusy(true, "در حال ارسال کد...")
        lifecycleScope.launch {
            try {
                val res = withContext(Dispatchers.IO) {
                    Api.post(this@AuthActivity, "/api/app/register", JsonObject().apply {
                        addProperty("name", n); addProperty("phone", p)
                        addProperty("password", pw); addProperty("password_confirmation", pw2)
                    }, auth = false)
                }
                val preview = if (res.has("sms_code_preview")) res.get("sms_code_preview").asString else ""
                verifyBox.visibility = View.VISIBLE
                setBusy(false, if (preview.isNotEmpty()) "کد تایید (تست): $preview" else "کد ارسال شد")
            } catch (e: ApiException) {
                setBusy(false, e.message)
            } catch (e: Exception) {
                setBusy(false, "خطا در اتصال")
            }
        }
    }

    private fun doVerify() {
        val p = phone.text.toString().trim()
        val c = code.text.toString().trim()
        if (p.isEmpty() || c.isEmpty()) { status.text = "شماره و کد را وارد کنید"; return }
        setBusy(true, "در حال تایید...")
        lifecycleScope.launch {
            try {
                withContext(Dispatchers.IO) {
                    Api.post(this@AuthActivity, "/api/app/verify", JsonObject().apply {
                        addProperty("phone", p); addProperty("sms_code", c)
                    }, auth = false)
                }
                setBusy(false, "ثبت نام انجام شد. وارد شوید.")
                registerBox.visibility = View.GONE
                verifyBox.visibility = View.GONE
            } catch (e: ApiException) {
                setBusy(false, e.message)
            } catch (e: Exception) {
                setBusy(false, "خطا در اتصال")
            }
        }
    }
}
