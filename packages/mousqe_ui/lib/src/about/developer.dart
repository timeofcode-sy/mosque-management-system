import 'package:flutter/widgets.dart';

/// المطوِّرُ والمالك — **مصدرُه الواحد في تطبيقات فلاتر**.
///
/// ونظيرُه للموقع واللوحة `backend/config/developer.php`: من يعدّل هنا يعدّل هناك.
abstract final class Developer {
  static const String name = 'Time of Code';
  static const String arabicName = 'تايم أوف كود';
  static const String tagline = 'شركةُ حلولٍ برمجيةٍ ورقمية';

  static const String about =
      'شركةٌ سوريةٌ مقرُّها دمشق، تصمّم المواقعَ وتطوّر تطبيقاتِ الهاتف وتبني الهويّاتِ '
      'البصرية. تؤمن بأن البرمجيةَ الجيّدة تُرى في التفاصيل الصغيرة: أن يعمل التطبيقُ '
      'حين تنقطع الشبكة، وأن يُقرأ بالعربية كما تُقرأ، وأن يحفظ وقتَ من يستعمله.';

  static const String address = 'سوريا - دمشق';

  static const String logoAsset = 'assets/timeofcode_logo.png';
  static const String logoPackage = 'mousqe_ui';

  static const List<String> services = [
    'تصميم المواقع الإلكترونية',
    'تطوير تطبيقات الهاتف المحمول',
    'بناء الهوية البصرية',
    'تصاميم وسائل التواصل الاجتماعي',
    'إدارة صفحات التواصل الاجتماعي',
    'مونتاج الفيديو والموشن غرافيك',
  ];

  static const List<DeveloperContact> contacts = [
    DeveloperContact(
      kind: ContactKind.website,
      label: 'الموقع',
      value: 'timeofcode.com',
      uri: 'https://timeofcode.com',
    ),
    DeveloperContact(
      kind: ContactKind.email,
      label: 'البريد',
      value: 'Contact@timeofcode.com',
      uri: 'mailto:Contact@timeofcode.com',
    ),
    DeveloperContact(
      kind: ContactKind.phone,
      label: 'الهاتف',
      value: '+963 986 209 313',
      uri: 'tel:+963986209313',
    ),
    DeveloperContact(
      kind: ContactKind.whatsapp,
      label: 'واتساب',
      value: '+963 986 209 313',
      uri: 'https://wa.me/963986209313',
    ),
    DeveloperContact(
      kind: ContactKind.telegram,
      label: 'تيليغرام',
      value: '@Time_of_Code',
      uri: 'https://t.me/Time_of_Code',
    ),
    DeveloperContact(
      kind: ContactKind.facebook,
      label: 'فيسبوك',
      value: 'TimeofCode.sy',
      uri: 'https://www.facebook.com/TimeofCode.sy',
    ),
    DeveloperContact(
      kind: ContactKind.instagram,
      label: 'إنستغرام',
      value: '@timeofcode.sy',
      uri: 'https://www.instagram.com/timeofcode.sy',
    ),
  ];
}

/// هاتفُ المعهد وبريدُه — يُعرضان في «حول التطبيق» لمن يحتاج المساعدة، بدل أسماء أشخاص.
///
/// يأتيان في `/bootstrap` مع المعهد العامل ([InstituteContactScope])، وما لم يُضف أحدُهما في
/// بيانات المعهد لا يُعرض.
class InstituteContact {
  const InstituteContact({required this.name, this.phone, this.email});

  final String name;
  final String? phone;
  final String? email;

  bool get hasPhone => phone != null && phone!.trim().isNotEmpty;

  bool get hasEmail => email != null && email!.trim().isNotEmpty;

  bool get isEmpty => !hasPhone && !hasEmail;

  /// الرقمُ دولياً بلا رموز: `00963…` و`+963…` كما هما، والمحليُّ بصفرٍ أوّل (`0949…`) رقمٌ سوري.
  String get digits {
    final raw = (phone ?? '').replaceAll(RegExp(r'\D'), '');

    if (raw.startsWith('00')) {
      return raw.substring(2);
    }

    if (raw.startsWith('0')) {
      return '963${raw.substring(1)}';
    }

    return raw;
  }

  String get telUri => 'tel:+$digits';

  String get whatsappUri => 'https://wa.me/$digits';

  String get mailUri => 'mailto:${email!.trim()}';
}

/// يحمل [InstituteContact] للمعهد العامل إلى «حول التطبيق»؛ يضعه التطبيقُ فوق شاشاته من لقطة
/// الجلسة. وقبل الدخول لا معهد، فلا قسمَ تواصل.
class InstituteContactScope extends InheritedWidget {
  const InstituteContactScope({super.key, required this.contact, required super.child});

  final InstituteContact? contact;

  static InstituteContact? of(BuildContext context) =>
      context.dependOnInheritedWidgetOfExactType<InstituteContactScope>()?.contact;

  @override
  bool updateShouldNotify(InstituteContactScope oldWidget) =>
      oldWidget.contact?.name != contact?.name ||
      oldWidget.contact?.phone != contact?.phone ||
      oldWidget.contact?.email != contact?.email;
}

enum ContactKind { website, email, phone, whatsapp, telegram, facebook, instagram }

/// وسيلةُ تواصل: ما يُعرض ([value]) وما يُفتح ([uri]).
class DeveloperContact {
  const DeveloperContact({
    required this.kind,
    required this.label,
    required this.value,
    required this.uri,
  });

  final ContactKind kind;
  final String label;
  final String value;
  final String uri;
}
