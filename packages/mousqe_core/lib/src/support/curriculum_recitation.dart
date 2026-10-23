import '../data/circle_views.dart';

/// قسمُ التسميع: القرآن، أو الحديث، أو المتون — نظيرُ `CurriculumType::recitable()` في الخادم.
///
/// القرآنُ مختارٌ دائماً عند فتح التسميع، والحديثُ والمتون لمن يملك صلاحيتهما
/// ([permission]): بالدور للمشرف فما فوق، وبإذن بطاقته للأستاذ.
enum RecitationCategory {
  quran,
  hadith,
  mutun;

  /// اسمُ القسم على زرّه.
  String get label => switch (this) {
    RecitationCategory.quran => 'القرآن',
    RecitationCategory.hadith => 'الحديث',
    RecitationCategory.mutun => 'المتون',
  };

  /// وحدةُ المدى: يُسمَّع الحديثُ بأرقام أحاديثه والمتنُ بأرقام أبياته.
  String get unitLabel => switch (this) {
    RecitationCategory.quran => 'آية',
    RecitationCategory.hadith => 'حديث',
    RecitationCategory.mutun => 'بيت',
  };

  /// اسمُ الوحدة جمعاً — عنوانُ عدّاد البند.
  String get unitsLabel => switch (this) {
    RecitationCategory.quran => 'الآيات',
    RecitationCategory.hadith => 'الأحاديث',
    RecitationCategory.mutun => 'الأبيات',
  };

  /// الصلاحيةُ التي تفتح القسم — والقرآن بلا صلاحية.
  String? get permission => switch (this) {
    RecitationCategory.quran => null,
    RecitationCategory.hadith => 'recitations.hadith',
    RecitationCategory.mutun => 'recitations.mutun',
  };

  /// مفتاحُ عدّاد البند في `curriculum_items.meta`.
  String? get metaKey => switch (this) {
    RecitationCategory.quran => null,
    RecitationCategory.hadith => 'hadiths',
    RecitationCategory.mutun => 'abyat',
  };

  /// القسمُ من نوع المنهج (`curricula.type`) — و`null` لما لا يُسمَّع بمدى من أرقام.
  static RecitationCategory? ofCurriculumType(String? type) => switch (type) {
    'hadith' => RecitationCategory.hadith,
    'mutun' => RecitationCategory.mutun,
    _ => null,
  };

  /// الأقسامُ التي يملكها الحساب، والقرآن أوّلها دائماً.
  static List<RecitationCategory> allowed(bool Function(String permission) can) => [
    for (final category in values)
      if (category.permission == null || can(category.permission!)) category,
  ];
}

/// بندٌ يُسمَّع منه: «الأربعون النبوية (1)» بأحاديثه، أو «البيقونية» بأبياتها.
class RecitationItem {
  const RecitationItem({
    required this.id,
    required this.uuid,
    required this.name,
    required this.category,
    required this.unitCount,
  });

  final int id;
  final String uuid;
  final String name;
  final RecitationCategory category;

  /// عددُ الأحاديث أو الأبيات — حدُّ «إلى» في المدى.
  final int unitCount;

  @override
  bool operator ==(Object other) => other is RecitationItem && other.id == id;

  @override
  int get hashCode => id.hashCode;
}

/// مسوّدةُ تسميع حديثٍ أو متن: البندُ ومداه بالأرقام — نظيرُ `CurriculumRecitation` في الخادم.
///
/// النقاطُ لا تُحسب هنا: الخادمُ يحسبها من الجديد وحده ويجمّدها، كما في التسميع القرآني.
class CurriculumRecitationDraft {
  CurriculumRecitationDraft._(this.category, this.items, this._item, this._from, this._to);

  /// مسوّدةٌ تُفتح حيث وقف الطالب في القسم: البندُ الذي لم يُختم من الرقم التالي، أو
  /// الذي يليه من أوّله إن خُتم. ولا تسميعَ سابقاً ⇒ أوّلُ بنود القسم كاملاً.
  factory CurriculumRecitationDraft.resuming(
    RecitationCategory category,
    List<RecitationItem> items,
    RecitationEntry? last,
  ) {
    final index = last == null ? -1 : items.indexWhere((item) => item.id == last.curriculumItemId);

    if (index < 0) {
      final first = items.isEmpty ? null : items.first;

      return CurriculumRecitationDraft._(category, items, first, 1, first?.unitCount ?? 1);
    }

    final current = items[index];

    if (last!.toAyah < current.unitCount) {
      return CurriculumRecitationDraft._(category, items, current, last.toAyah + 1, current.unitCount);
    }

    final next = index + 1 < items.length ? items[index + 1] : current;

    return CurriculumRecitationDraft._(category, items, next, 1, next.unitCount);
  }

  /// مسوّدةٌ من تسميعٍ مسجَّل — تُفتح لتصحيحه.
  factory CurriculumRecitationDraft.from(
    RecitationCategory category,
    List<RecitationItem> items,
    RecitationEntry entry,
  ) {
    final item = items.where((item) => item.id == entry.curriculumItemId).firstOrNull;

    return CurriculumRecitationDraft._(category, items, item, entry.fromAyah, entry.toAyah);
  }

  final RecitationCategory category;
  final List<RecitationItem> items;

  RecitationItem? _item;
  int _from;
  int _to;

  RecitationItem? get item => _item;
  int get from => _from;
  int get to => _to;

  /// بندٌ آخر يُفتح كاملاً من أوّله.
  void pickItem(RecitationItem item) {
    _item = item;
    _from = 1;
    _to = item.unitCount;
  }

  void setFrom(int? value) => _from = value ?? _from;

  void setTo(int? value) => _to = value ?? _to;

  String? fromError(String? value) => _numberError(value);

  /// «إلى» لا تسبق «من» ولا تتجاوز عدّاد البند.
  String? toError(String? value, String fromValue) {
    final error = _numberError(value);

    if (error != null) {
      return error;
    }

    final from = int.tryParse(fromValue.trim());
    final to = int.tryParse((value ?? '').trim());

    return from != null && to != null && to < from ? 'لا تسبق «من» ($from)' : null;
  }

  String? _numberError(String? value) {
    final total = _item?.unitCount ?? 1;
    final number = int.tryParse((value ?? '').trim());

    return number == null || number < 1 || number > total ? 'بين 1 و$total' : null;
  }
}
