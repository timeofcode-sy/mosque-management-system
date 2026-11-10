import 'dart:io';

import 'package:mousqe_core/mousqe_core.dart';
import 'package:path/path.dart' as p;

import '../config.dart';

/// ملفُّ مخزن برنامج الإدارة على ويندوز قبل 1.3.0.
const String legacyAdminDatabaseFile = 'mousqe_admin.sqlite';

/// 🔄 1.3.0 — حاسوبٌ كان عليه برنامجُ الإدارة يصير عليه التطبيقُ الواحد بالتحديث الذاتي، **فيُكمل
/// صاحبُه على جلسته ومخزنه وطابوره** بلا دخولٍ جديد.
///
/// البرنامجان باسمٍ واحد على ويندوز (`Nuzuln\Nuzuln`)، فمجلّدُ البيانات والمخزنُ الآمن هما هما، ومفتاحا
/// التوكن ومعرّفِ الجهاز (`mousqe.token` · `mousqe.device_uuid`) هما مفتاحا الحساب الأوّل. فيبقى أمران:
///
/// 1. ملفُّ المخزن باسمه القديم ⇒ يُعاد تسميتُه ملفَّ الحساب الأوّل (ومعه `-wal` و`-shm`).
/// 2. جلسةٌ بلا سطحٍ محفوظ — برنامجُ الإدارة لم يكن يحفظ سطحاً — كانت ستطلب دخولاً جديداً
///    ([SessionController.restore]) ⇒ يُكتب سطحُ الإدارة.
///
/// ولا يفعل شيئاً إن كان للحساب الأوّل ملفٌّ قبلها: لا يُكتب فوق مخزنٍ قائم أبداً.
Future<void> migrateAdminDesktopStore({
  Future<Directory> Function()? directory,
  AppDatabase Function(String file)? open,
  Future<String?> Function()? readToken,
}) async {
  final folder = await (directory ?? databaseDirectory)();
  final legacy = File(p.join(folder.path, legacyAdminDatabaseFile));
  final target = File(p.join(folder.path, defaultDatabaseFile));

  if (!await legacy.exists() || await target.exists()) {
    return;
  }

  for (final suffix in const ['', '-wal', '-shm']) {
    final from = File('${legacy.path}$suffix');
    if (await from.exists()) {
      await from.rename('${target.path}$suffix');
    }
  }

  final db = (open ?? AppDatabase.named)(defaultDatabaseFile);
  try {
    final token = await (readToken ?? TokenStore().readToken)();
    final surface = await db.readAppState(SessionController.surfaceKey);

    if (token != null && (surface == null || surface.isEmpty)) {
      await db.writeAppState(SessionController.surfaceKey, Surface.admin);
    }
  } finally {
    await db.close();
  }
}
