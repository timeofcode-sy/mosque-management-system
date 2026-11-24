/// أخطاء الشبكة مصنَّفة حسب [API.md §5](../../../../docs/API.md).
sealed class ApiException implements Exception {
  const ApiException(this.message);

  final String message;

  @override
  String toString() => message;
}

/// `401` — بلا توكن أو توكن مُبطَل.
///
/// ورسالتُها عربيةٌ دائماً: لارافيل يردّ «Unauthenticated.» بالإنجليزية، وهي تظهر لصاحب الجهاز
/// على شاشة الدخول.
class UnauthenticatedException extends ApiException {
  const UnauthenticatedException([super.message = sessionEnded]);

  static const String sessionEnded = 'انتهت جلستك على هذا الجهاز — سجّل الدخول من جديد.';
}

/// `403` بنص «هذا الحساب مقفل» — يُعالَج في طبقة أعلى بمسح drift كاملاً
/// ([SYNC-PROTOCOL.md §8](../../../../docs/SYNC-PROTOCOL.md) البند 10).
class AccountLockedException extends ApiException {
  const AccountLockedException([super.message = 'هذا الحساب مقفل.']);
}

/// `403` لدورٍ أو صلاحية غير متوفّرة، أو `404` لصفٍّ خارج ملكية المستخدم.
class ForbiddenException extends ApiException {
  const ForbiddenException(super.message);
}

/// ✅ م.11.7 — `403` بـ`code: institute_*`: أوقف الفريقُ المعهدَ أو أرشفه (`institute_suspended` ·
/// `institute_archived` · `institute_blocked` عند الدخول). **لا يمسح شيئاً** خلافاً لـ[AccountLockedException]:
/// الطابورُ والمخزنُ باقيان، والتوكنُ صالح، فإن فُعّل المعهدُ عاد الجهازُ إلى عمله. والرسالةُ فيها السببُ بالعربية.
///
/// تمدّ [ForbiddenException] فتعامَل حيث لا يُعرف عنها شيءٌ معاملةَ الرفض المعتاد.
class InstituteBlockedException extends ForbiddenException {
  const InstituteBlockedException(super.message, {required this.code});

  final String code;
}

/// ✅ م.11.7 — صنفُ ردّ `403`: بـ`code` الخادم أوّلاً، ثم بنصّه لخادمٍ أقدم.
///
/// قفلُ الحساب **يمسح مخزنَ الجهاز وطابورَه**، فلا يُستنتج إلا منه صراحةً (`account_locked`)، أو من «مقفل» في رسالةٍ
/// بلا رمز (خادمٌ قبل 1.5.0). وإيقافُ المعهد (`institute_*`) شيءٌ آخر: يُردّ صاحبُه ويبقى كلُّ ما على جهازه — وسببُه
/// نصٌّ حرٌّ يكتبه الفريق فقد تقع فيه الكلمةُ نفسُها، فلا يُقرأ نصُّه أبداً متى حمل رمزاً.
ApiException forbiddenFrom({String? code, String? message}) {
  if (code != null && code.startsWith('institute_')) {
    return InstituteBlockedException(message ?? 'هذا المعهد موقوف.', code: code);
  }

  if (code == 'account_locked' || (code == null && (message?.contains('مقفل') ?? false))) {
    return AccountLockedException(message ?? 'هذا الحساب مقفل.');
  }

  return ForbiddenException(message ?? 'Forbidden');
}

/// `422` فشل تحقّق — تحمل رسائل الحقول كما وصلت من الخادم.
class ValidationException extends ApiException {
  const ValidationException(super.message, this.errors);

  final Map<String, List<String>> errors;
}

/// أي خطأ آخر (500 أو استثناء شبكة) — عام.
class UnknownApiException extends ApiException {
  const UnknownApiException(super.message);
}
