// بديلُ firebase_core على ويندوز: يُسجَّل ولا يفعل شيئاً — Firebase لا تُهيَّأ على ويندوز (lib/main.dart).
#include "firebase_core/firebase_core_plugin_c_api.h"

void FirebaseCorePluginCApiRegisterWithRegistrar(
    FlutterDesktopPluginRegistrarRef /*registrar*/) {}
