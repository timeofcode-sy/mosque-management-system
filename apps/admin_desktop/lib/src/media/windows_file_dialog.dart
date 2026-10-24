import 'dart:ffi';
import 'dart:isolate';

import 'package:ffi/ffi.dart';

/// حوارُ «فتح ملف» في ويندوز (`GetOpenFileNameW`) لاختيار صورة — بلا حزمةٍ وسيطة.
///
/// يعمل في عزلةٍ مستقلّة: الحوارُ مشروطٌ بخيطه حتى يُغلق، ولو فُتح في خيط الواجهة لتجمّدت النافذةُ
/// خلفه. ومالكُه النافذةُ الأمامية (نافذةُ البرنامج التي نُقر فيها الزرّ)، فيبقى فوقها ويحجبها.
///
/// يعيد المسارَ الكامل، أو `null` إن أُلغي.
Future<String?> openImageFileDialog({required String title}) {
  final owner = _foregroundWindow();

  return Isolate.run(() => _open(owner, title));
}

int _foregroundWindow() {
  try {
    return DynamicLibrary.open('user32.dll')
        .lookupFunction<IntPtr Function(), int Function()>('GetForegroundWindow')();
  } on Object {
    return 0;
  }
}

String? _open(int owner, String title) {
  // الحوارُ بنمط المستكشف يطلب خيطاً مهيّأً لـCOM.
  DynamicLibrary.open('ole32.dll')
      .lookupFunction<Int32 Function(Pointer<Void>, Uint32), int Function(Pointer<Void>, int)>(
        'CoInitializeEx',
      )(nullptr, _coinitApartmentThreaded | _coinitDisableOle1Dde);

  final getOpenFileName = DynamicLibrary.open('comdlg32.dll')
      .lookupFunction<Int32 Function(Pointer<_OpenFileName>), int Function(Pointer<_OpenFileName>)>(
        'GetOpenFileNameW',
      );

  const capacity = 1024;
  final file = calloc<Uint16>(capacity).cast<Utf16>();
  // المرشّحُ أزواجٌ يفصلها صفر وينتهي بصفرين — والثاني يضيفه toNativeUtf16.
  final filter = 'الصور (JPEG · PNG · WebP)\u0000*.jpg;*.jpeg;*.png;*.webp\u0000'.toNativeUtf16();
  final caption = title.toNativeUtf16();
  final dialog = calloc<_OpenFileName>();

  try {
    dialog.ref
      ..lStructSize = sizeOf<_OpenFileName>()
      ..hwndOwner = Pointer.fromAddress(owner)
      ..lpstrFilter = filter
      ..nFilterIndex = 1
      ..lpstrFile = file
      ..nMaxFile = capacity
      ..lpstrTitle = caption
      ..flags = _ofnExplorer | _ofnFileMustExist | _ofnPathMustExist | _ofnHideReadOnly | _ofnNoChangeDir;

    if (getOpenFileName(dialog) == 0) {
      return null;
    }

    final path = file.toDartString();

    return path.isEmpty ? null : path;
  } finally {
    calloc
      ..free(file)
      ..free(filter)
      ..free(caption)
      ..free(dialog);
  }
}

const _coinitApartmentThreaded = 0x2;
const _coinitDisableOle1Dde = 0x4;

const _ofnHideReadOnly = 0x4;
const _ofnNoChangeDir = 0x8;
const _ofnPathMustExist = 0x800;
const _ofnFileMustExist = 0x1000;
const _ofnExplorer = 0x80000;

/// `OPENFILENAMEW` — والحشوُ بين الحقول تحسبه `Struct` كما يحسبه المترجم.
final class _OpenFileName extends Struct {
  @Uint32()
  external int lStructSize;

  external Pointer<Void> hwndOwner;
  external Pointer<Void> hInstance;
  external Pointer<Utf16> lpstrFilter;
  external Pointer<Utf16> lpstrCustomFilter;

  @Uint32()
  external int nMaxCustFilter;

  @Uint32()
  external int nFilterIndex;

  external Pointer<Utf16> lpstrFile;

  @Uint32()
  external int nMaxFile;

  external Pointer<Utf16> lpstrFileTitle;

  @Uint32()
  external int nMaxFileTitle;

  external Pointer<Utf16> lpstrInitialDir;
  external Pointer<Utf16> lpstrTitle;

  @Uint32()
  external int flags;

  @Uint16()
  external int nFileOffset;

  @Uint16()
  external int nFileExtension;

  external Pointer<Utf16> lpstrDefExt;

  @IntPtr()
  external int lCustData;

  external Pointer<Void> lpfnHook;
  external Pointer<Utf16> lpTemplateName;
  external Pointer<Void> pvReserved;

  @Uint32()
  external int dwReserved;

  @Uint32()
  external int flagsEx;
}
