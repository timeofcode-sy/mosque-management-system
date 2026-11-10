# firebase_core على ويندوز — بديلٌ لا يفعل شيئاً (🔄 1.3.0).
#
# الإشعاراتُ (FCM) لأندرويد وحده: firebase_messaging لا يدعم ويندوز، والتطبيقُ لا يستدعي Firebase على
# ويندوز أصلاً (lib/main.dart). لكنّ firebase_core يحمل وصلةَ ويندوز تنزّل Firebase C++ SDK (ملفٌّ ضخم من
# dl.google.com) في كل بناءٍ نظيف وتربطه بالبرنامج — والنطاقُ محجوبٌ في بلد المطوّر، فلا يُبنى البرنامجُ
# محلياً أصلاً، ويثقل البناءَ في CI بلا فائدة.
#
# فيُستبدل مجلّدُ وصلة firebase_core بهذا (windows/CMakeLists.txt): هدفٌ بالاسم نفسه
# (firebase_core_plugin) يعرّف دالّةَ التسجيل التي يستدعيها generated_plugin_registrant.cc، ولا شيءَ غيرها.
cmake_minimum_required(VERSION 3.14)
project(firebase_core_stub LANGUAGES CXX)

add_library(firebase_core_plugin STATIC "firebase_core_stub.cpp")
apply_standard_settings(firebase_core_plugin)
set_target_properties(firebase_core_plugin PROPERTIES CXX_VISIBILITY_PRESET hidden)
target_compile_definitions(firebase_core_plugin PUBLIC FLUTTER_PLUGIN_IMPL)
target_include_directories(firebase_core_plugin INTERFACE "${CMAKE_CURRENT_SOURCE_DIR}/include")
target_include_directories(firebase_core_plugin PRIVATE "${CMAKE_CURRENT_SOURCE_DIR}/include")
target_link_libraries(firebase_core_plugin PRIVATE flutter)

set(firebase_core_bundled_libraries "" PARENT_SCOPE)
