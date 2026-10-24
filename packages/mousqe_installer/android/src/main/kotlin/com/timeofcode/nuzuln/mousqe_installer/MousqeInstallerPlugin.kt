package com.timeofcode.nuzuln.mousqe_installer

import android.app.Activity
import android.content.ActivityNotFoundException
import android.content.Context
import android.content.Intent
import android.net.Uri
import android.os.Build
import android.provider.MediaStore
import android.provider.Settings
import androidx.core.content.FileProvider
import io.flutter.embedding.engine.plugins.FlutterPlugin
import io.flutter.embedding.engine.plugins.activity.ActivityAware
import io.flutter.embedding.engine.plugins.activity.ActivityPluginBinding
import io.flutter.plugin.common.MethodCall
import io.flutter.plugin.common.MethodChannel
import io.flutter.plugin.common.MethodChannel.MethodCallHandler
import io.flutter.plugin.common.MethodChannel.Result
import io.flutter.plugin.common.PluginRegistry
import java.io.File

/**
 * Hands an APK the app downloaded to the system installer — shares files the app exported, and
 * picks an image from the camera or the gallery (`pickImage`).
 *
 * The app downloads and verifies the file itself (Dart); this side only answers whether the
 * app may ask to install packages, opens that setting, and starts the installer. Android shows
 * its own confirmation: an app installed outside a store cannot update itself silently.
 */
class MousqeInstallerPlugin :
    FlutterPlugin,
    MethodCallHandler,
    ActivityAware,
    PluginRegistry.ActivityResultListener {
    private lateinit var channel: MethodChannel
    private var context: Context? = null
    private var activity: Activity? = null
    private var binding: ActivityPluginBinding? = null

    /** The `pickImage` call waiting for the camera or the gallery to return. */
    private var pendingPick: Result? = null

    /** Where the camera was asked to write its photo. */
    private var cameraFile: File? = null

    override fun onAttachedToEngine(binding: FlutterPlugin.FlutterPluginBinding) {
        context = binding.applicationContext
        channel = MethodChannel(binding.binaryMessenger, CHANNEL)
        channel.setMethodCallHandler(this)
    }

    override fun onDetachedFromEngine(binding: FlutterPlugin.FlutterPluginBinding) {
        channel.setMethodCallHandler(null)
        context = null
    }

    override fun onAttachedToActivity(binding: ActivityPluginBinding) {
        attach(binding)
    }

    override fun onDetachedFromActivityForConfigChanges() {
        detach()
    }

    override fun onReattachedToActivityForConfigChanges(binding: ActivityPluginBinding) {
        attach(binding)
    }

    override fun onDetachedFromActivity() {
        detach()
    }

    private fun attach(binding: ActivityPluginBinding) {
        this.binding = binding
        activity = binding.activity
        binding.addActivityResultListener(this)
    }

    private fun detach() {
        binding?.removeActivityResultListener(this)
        binding = null
        activity = null
    }

    override fun onMethodCall(call: MethodCall, result: Result) {
        val context = context ?: return result.error("NO_CONTEXT", "The plugin is not attached.", null)

        when (call.method) {
            "canInstall" -> result.success(canInstall(context))
            "openInstallSettings" -> result.success(openInstallSettings(context))
            "install" -> {
                val path = call.argument<String>("path")
                    ?: return result.error("BAD_ARGS", "No file path.", null)
                try {
                    install(context, File(path))
                    result.success(true)
                } catch (error: Exception) {
                    result.error("INSTALL_FAILED", error.message, null)
                }
            }
            "share" -> {
                val path = call.argument<String>("path")
                    ?: return result.error("BAD_ARGS", "No file path.", null)
                val mimeType = call.argument<String>("mimeType") ?: "application/octet-stream"
                val title = call.argument<String>("title")
                try {
                    result.success(share(context, File(path), mimeType, title))
                } catch (error: Exception) {
                    result.error("SHARE_FAILED", error.message, null)
                }
            }
            "pickImage" -> pickImage(context, call.argument<String>("source") ?: "gallery", result)
            else -> result.notImplemented()
        }
    }

    /**
     * Opens the camera or the gallery, and answers with the path of a copy of the image in
     * `cache/picked/` — or `null` when the person cancels. Neither needs a permission: the
     * gallery is the system photo picker, and the camera app writes through the file provider.
     */
    private fun pickImage(context: Context, source: String, result: Result) {
        val host = activity ?: return result.error("NO_ACTIVITY", "The app is not in the foreground.", null)

        if (pendingPick != null) {
            return result.error("ALREADY_ACTIVE", "An image is already being picked.", null)
        }

        val intent = if (source == "camera") {
            val file = File(pickedDir(context), "camera-${System.currentTimeMillis()}.jpg")
            val uri = FileProvider.getUriForFile(context, "${context.packageName}.mousqe_installer", file)
            cameraFile = file

            Intent(MediaStore.ACTION_IMAGE_CAPTURE)
                .putExtra(MediaStore.EXTRA_OUTPUT, uri)
                .addFlags(Intent.FLAG_GRANT_WRITE_URI_PERMISSION or Intent.FLAG_GRANT_READ_URI_PERMISSION)
        } else if (Build.VERSION.SDK_INT >= Build.VERSION_CODES.TIRAMISU) {
            Intent(MediaStore.ACTION_PICK_IMAGES).setType("image/*")
        } else {
            Intent(Intent.ACTION_GET_CONTENT).setType("image/*").addCategory(Intent.CATEGORY_OPENABLE)
        }

        pendingPick = result

        try {
            host.startActivityForResult(intent, if (source == "camera") REQUEST_CAMERA else REQUEST_GALLERY)
        } catch (_: ActivityNotFoundException) {
            pendingPick = null
            cameraFile = null
            result.error("NO_APP", if (source == "camera") "No camera app." else "No gallery app.", null)
        }
    }

    override fun onActivityResult(requestCode: Int, resultCode: Int, data: Intent?): Boolean {
        if (requestCode != REQUEST_CAMERA && requestCode != REQUEST_GALLERY) return false

        val result = pendingPick ?: return true
        val context = context
        pendingPick = null

        if (resultCode != Activity.RESULT_OK || context == null) {
            cameraFile?.delete()
            cameraFile = null
            result.success(null)
            return true
        }

        try {
            if (requestCode == REQUEST_CAMERA) {
                val file = cameraFile
                cameraFile = null
                result.success(if (file != null && file.length() > 0) file.path else null)
            } else {
                result.success(data?.data?.let { copyToCache(context, it) })
            }
        } catch (error: Exception) {
            result.error("PICK_FAILED", error.message, null)
        }

        return true
    }

    /** The gallery answers with a content URI readable only now — so it is copied while it is. */
    private fun copyToCache(context: Context, uri: Uri): String? {
        val file = File(pickedDir(context), "gallery-${System.currentTimeMillis()}")

        context.contentResolver.openInputStream(uri)?.use { input ->
            file.outputStream().use { output -> input.copyTo(output) }
        } ?: return null

        return file.path
    }

    private fun pickedDir(context: Context): File = File(context.cacheDir, "picked").apply { mkdirs() }

    /** Android 8+ asks per app ("install unknown apps"); older versions ask in the installer itself. */
    private fun canInstall(context: Context): Boolean =
        Build.VERSION.SDK_INT < Build.VERSION_CODES.O || context.packageManager.canRequestPackageInstalls()

    private fun openInstallSettings(context: Context): Boolean {
        if (Build.VERSION.SDK_INT < Build.VERSION_CODES.O) return false

        val intent = Intent(
            Settings.ACTION_MANAGE_UNKNOWN_APP_SOURCES,
            Uri.parse("package:${context.packageName}"),
        )

        return start(context, intent)
    }

    private fun install(context: Context, file: File) {
        require(file.exists()) { "The update file is missing: ${file.path}" }

        val uri = FileProvider.getUriForFile(context, "${context.packageName}.mousqe_installer", file)
        val intent = Intent(Intent.ACTION_VIEW)
            .setDataAndType(uri, "application/vnd.android.package-archive")
            .addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)

        if (!start(context, intent)) {
            throw IllegalStateException("No installer can open the update.")
        }
    }

    /**
     * Offers a file the app wrote under `cache/shared/` to other apps (save to files, WhatsApp…),
     * through the same file provider as the installer.
     */
    private fun share(context: Context, file: File, mimeType: String, title: String?): Boolean {
        require(file.exists()) { "The file to share is missing: ${file.path}" }

        val uri = FileProvider.getUriForFile(context, "${context.packageName}.mousqe_installer", file)
        val send = Intent(Intent.ACTION_SEND)
            .setType(mimeType)
            .putExtra(Intent.EXTRA_STREAM, uri)
            .addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION)

        return start(context, Intent.createChooser(send, title).addFlags(Intent.FLAG_GRANT_READ_URI_PERMISSION))
    }

    /** From the activity when there is one, so the installer opens on top of the app. */
    private fun start(context: Context, intent: Intent): Boolean {
        val host = activity
        if (host == null) intent.addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)

        return try {
            (host ?: context).startActivity(intent)
            true
        } catch (_: ActivityNotFoundException) {
            false
        }
    }

    private companion object {
        const val CHANNEL = "com.timeofcode.nuzuln/installer"
        const val REQUEST_CAMERA = 0x4E01
        const val REQUEST_GALLERY = 0x4E02
    }
}
