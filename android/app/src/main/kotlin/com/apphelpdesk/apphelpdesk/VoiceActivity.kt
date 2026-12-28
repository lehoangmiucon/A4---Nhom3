package com.apphelpdesk.apphelpdesk

import android.Manifest
import android.app.Activity
import android.content.ActivityNotFoundException
import android.content.Intent
import android.content.pm.PackageManager
import android.net.Uri
import android.os.Build
import android.os.Bundle
import android.view.WindowInsets
import android.webkit.CookieManager
import android.webkit.PermissionRequest
import android.webkit.ValueCallback
import android.webkit.WebChromeClient
import android.webkit.WebResourceError
import android.webkit.WebResourceRequest
import android.webkit.WebView
import android.webkit.WebViewClient
import android.widget.LinearLayout
import android.widget.Toast

class VoiceActivity : Activity() {
    private var webView: WebView? = null
    private var microphoneRequest: PermissionRequest? = null
    private var fileSelection: ValueCallback<Array<Uri>>? = null

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        val url = Uri.parse(intent.getStringExtra(URL).orEmpty())
        val cookies = intent.getStringArrayListExtra(COOKIES)
        if (cookies.isNullOrEmpty() || cookies.any { it.isBlank() } || !isSupported(url)) {
            finish()
            return
        }

        val view = WebView(this)
        webView = view
        view.settings.apply {
            javaScriptEnabled = true
            domStorageEnabled = true
            allowFileAccess = false
            allowContentAccess = false
            mediaPlaybackRequiresUserGesture = false
        }
        view.webViewClient = object : WebViewClient() {
            override fun shouldOverrideUrlLoading(view: WebView, request: WebResourceRequest): Boolean {
                if (!request.isForMainFrame) return false
                if (request.url.toString() == "helpdesk-mobile://back") {
                    finish()
                    return true
                }
                if (!sameOrigin(request.url, url)) return true
                if (request.url.path == url.path?.removeSuffix("/mobile/voice") + "/customer/portal") {
                    val draft = request.url.encodedFragment ?: return false
                    setResult(RESULT_OK, Intent().putExtra(DRAFT, draft))
                    finish()
                    return true
                }
                return false
            }

            override fun onReceivedError(
                view: WebView,
                request: WebResourceRequest,
                error: WebResourceError,
            ) {
                if (request.isForMainFrame) {
                    Toast.makeText(this@VoiceActivity, "Không kết nối được máy chủ Helpdesk.", Toast.LENGTH_LONG).show()
                }
            }
        }
        view.webChromeClient = object : WebChromeClient() {
            override fun onPermissionRequest(request: PermissionRequest) {
                val grant = PermissionRequest.RESOURCE_AUDIO_CAPTURE
                if (!sameOrigin(request.origin, url) || grant !in request.resources) {
                    request.deny()
                    return
                }
                if (checkSelfPermission(Manifest.permission.RECORD_AUDIO) == PackageManager.PERMISSION_GRANTED) {
                    request.grant(arrayOf(grant))
                } else if (microphoneRequest == null) {
                    microphoneRequest = request
                    requestPermissions(arrayOf(Manifest.permission.RECORD_AUDIO), MICROPHONE)
                } else {
                    request.deny()
                }
            }

            override fun onPermissionRequestCanceled(request: PermissionRequest) {
                if (microphoneRequest == request) microphoneRequest = null
            }

            override fun onShowFileChooser(
                webView: WebView,
                callback: ValueCallback<Array<Uri>>,
                params: FileChooserParams,
            ): Boolean {
                fileSelection?.onReceiveValue(null)
                fileSelection = callback
                try {
                    startActivityForResult(params.createIntent(), FILE_PICKER)
                } catch (_: ActivityNotFoundException) {
                    fileSelection = null
                    callback.onReceiveValue(null)
                    webView.evaluateJavascript("window.dispatchEvent(new Event('helpdesk:voice-image-picker-closed'))", null)
                }
                return true
            }
        }


        setContentView(LinearLayout(this).apply {
            orientation = LinearLayout.VERTICAL
            if (Build.VERSION.SDK_INT >= 35) {
                setOnApplyWindowInsetsListener { container, insets ->
                    val bars = insets.getInsets(WindowInsets.Type.systemBars())
                    container.setPadding(bars.left, bars.top, bars.right, bars.bottom)
                    insets
                }
            }
            addView(view, LinearLayout.LayoutParams(-1, 0, 1f))
        })
        val cookieManager = CookieManager.getInstance()
        var pendingCookies = cookies.size
        var allAccepted = true
        cookies.forEach { cookie ->
            cookieManager.setCookie(url.toString(), cookie) { accepted ->
                if (webView !== view || isFinishing) return@setCookie
                allAccepted = allAccepted && accepted
                pendingCookies--
                if (pendingCookies == 0) {
                    if (allAccepted) {
                        view.loadUrl(url.toString())
                    } else {
                        Toast.makeText(this, "Không mở được phiên trợ lý AI.", Toast.LENGTH_LONG).show()
                        finish()
                    }
                }
            }
        }
    }

    override fun onRequestPermissionsResult(
        requestCode: Int,
        permissions: Array<out String>,
        grantResults: IntArray,
    ) {
        super.onRequestPermissionsResult(requestCode, permissions, grantResults)
        if (requestCode != MICROPHONE) return
        val request = microphoneRequest ?: return
        microphoneRequest = null
        if (grantResults.firstOrNull() == PackageManager.PERMISSION_GRANTED) {
            request.grant(arrayOf(PermissionRequest.RESOURCE_AUDIO_CAPTURE))
        } else {
            request.deny()
        }
    }

    override fun onActivityResult(requestCode: Int, resultCode: Int, data: Intent?) {
        super.onActivityResult(requestCode, resultCode, data)
        if (requestCode == FILE_PICKER) {
            fileSelection?.onReceiveValue(WebChromeClient.FileChooserParams.parseResult(resultCode, data))
            fileSelection = null
            webView?.evaluateJavascript("window.dispatchEvent(new Event('helpdesk:voice-image-picker-closed'))", null)
        }
    }

    override fun onStop() {
        // The image picker covers this Activity. Keep that explicit call open;
        // its web page pauses outgoing mic frames until the picker returns.
        if (fileSelection == null) webView?.evaluateJavascript(
            "if(document.getElementById('voice-call')?.hidden===false)document.getElementById('voice-end')?.click()",
            null,
        )
        super.onStop()
    }

    override fun onDestroy() {
        microphoneRequest?.deny()
        fileSelection?.onReceiveValue(null)
        webView?.let {
            (it.parent as? LinearLayout)?.removeView(it)
            it.destroy()
        }
        webView = null
        super.onDestroy()
    }

    companion object {
        const val URL = "helpdesk_voice_url"
        const val COOKIES = "helpdesk_voice_cookies"
        const val DRAFT = "helpdesk_report_draft"
        private const val MICROPHONE = 1
        private const val FILE_PICKER = 2

        internal fun isSupported(uri: Uri): Boolean {
            val host = uri.host ?: return false
            if (uri.userInfo != null || host.isBlank()) return false
            return uri.scheme == "https" ||
                (uri.scheme == "http" && host in setOf("localhost", "127.0.0.1"))
        }

        private fun sameOrigin(first: Uri, second: Uri): Boolean =
            first.scheme == second.scheme &&
                first.host.equals(second.host, ignoreCase = true) &&
                effectivePort(first) == effectivePort(second)

        private fun effectivePort(uri: Uri): Int =
            if (uri.port >= 0) uri.port else if (uri.scheme == "https") 443 else 80
    }
}
