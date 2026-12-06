package dev.wasal.wasal_app

import io.flutter.embedding.android.FlutterActivity
import io.flutter.embedding.engine.FlutterEngine
import io.flutter.plugin.common.MethodChannel

class MainActivity : FlutterActivity() {

    private val channelName = "wasal/call_service"

    override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
        super.configureFlutterEngine(flutterEngine)

        MethodChannel(flutterEngine.dartExecutor.binaryMessenger, channelName).setMethodCallHandler { call, result ->
            when (call.method) {
                "start" -> {
                    val text = call.argument<String>("text") ?: "مكالمة شغالة"
                    val video = call.argument<Boolean>("video") ?: false
                    try {
                        CallForegroundService.start(this, text, video)
                        result.success(true)
                    } catch (e: Exception) {
                        result.error("call_service", e.message, null)
                    }
                }
                "stop" -> {
                    try {
                        CallForegroundService.stop(this)
                        result.success(true)
                    } catch (e: Exception) {
                        result.error("call_service", e.message, null)
                    }
                }
                else -> result.notImplemented()
            }
        }
    }
}
