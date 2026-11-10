import 'package:flutter_test/flutter_test.dart';
import 'package:nuzuln/src/features/admin/shell/destinations.dart';

import 'support/snapshots.dart';

List<String> _ids(List<String> permissions) => [
      for (final section in visibleSections(snapshotOf(permissions))) section.id,
    ];

void main() {
  test('the developer opens every door', () {
    expect(_ids(SeededRoles.developer), hasLength(desktopSections.length));
  });

  test('the library door needs library.manage and an institute that enabled it', () {
    expect(_ids(SeededRoles.admin), contains('library'));
    // المشرفُ لا يملكها إلا أن يمنحه المدير أمانةَ المكتبة.
    expect(_ids(SeededRoles.supervisor), isNot(contains('library')));
    expect(_ids([...SeededRoles.supervisor, 'library.manage']), contains('library'));

    final disabled = [
      for (final section in visibleSections(snapshotOf(SeededRoles.admin, libraryEnabled: false))) section.id,
    ];
    // مديرُ المعهد يبقى يراها: منها يفعّلها. وأمينُ المكتبة لا يراها موقوفة.
    expect(disabled, contains('library'));

    final librarian = [
      for (final section in visibleSections(snapshotOf([...SeededRoles.supervisor, 'library.manage'], libraryEnabled: false))) section.id,
    ];
    expect(librarian, isNot(contains('library')));
  });

  test('the institute admin opens every door but the institutes one', () {
    final ids = _ids(SeededRoles.admin);

    // `institutes.manage` منزوعةٌ من `admin` عمداً: يدير معهدَه ولا ينشئ معاهد
    // ([APPS-FEATURES.md §4.3]).
    expect(ids, isNot(contains('institutes')));
    expect(ids, containsAll(['users', 'settings', 'credentials', 'catalog']));
    expect(ids, containsAll(['teachers', 'announcements', 'fields']));
  });

  test('registration requests open to whoever creates institutes', () {
    // «سجّل مسجدك» يسبق المعهد: يقرؤه المشرفُ الأعلى والمبرمج، لا مديرُ معهدٍ ولا مشرف.
    expect(_ids(SeededRoles.developer), contains('registrations'));
    expect(_ids(SeededRoles.superAdmin), contains('registrations'));
    expect(_ids(SeededRoles.admin), isNot(contains('registrations')));
    expect(_ids(SeededRoles.supervisor), isNot(contains('registrations')));
  });

  test("the server backup is the developer's alone", () {
    expect(_ids(SeededRoles.developer), contains('backups'));
    expect(_ids(SeededRoles.superAdmin), isNot(contains('backups')));
    expect(_ids(SeededRoles.admin), isNot(contains('backups')));
    // والنسخُ المحلّي لملفّ drift أُلغي: لا بابَ له لأحد.
    expect(desktopSections.map((section) => section.id), isNot(contains('backup')));
  });

  test('the supervisor gets the daily doors, not the institute ones', () {
    final ids = _ids(SeededRoles.supervisor);

    expect(
      ids,
      containsAll([
        'attendance', 'circles', 'students', 'enrollments', 'excuses',
        'credentials', 'conflicts', 'dashboard', 'reports',
      ]),
    );
    // وهذا هو الفرقُ الذي يميّزه من مدير المعهد — صلاحياتٌ لا نسخةُ برنامج. و🔄 1.1.0 يرى «المستخدمون» (users.view)
    // ولا يدير فيه شيئاً (AccountAdministration على الخادم).
    expect(ids, contains('users'));
    expect(ids, isNot(contains('settings')));
    expect(ids, isNot(contains('institutes')));
    expect(ids, isNot(contains('catalog')));
  });

  test('a teacher account signing in here does not become an admin console', () {
    final ids = _ids(SeededRoles.teacher);

    expect(ids, containsAll(['attendance', 'circles', 'students']));
    expect(ids, isNot(contains('credentials')));
    expect(ids, isNot(contains('conflicts')));
    expect(ids, isNot(contains('users')));
  });

  test('a snapshot that never arrived opens nothing, not everything', () {
    // اللقطةُ الغائبة هي حالُ أوّل تشغيلٍ بلا شبكة — والواجهةُ تُخفي ما لا تتيقّن منه.
    expect(visibleSections(null), isEmpty);
  });

  test('one permission of the listed ones is enough to open a door', () {
    // «الطلاب» يفتحها القارئُ والكاتب معاً؛ والفرقُ بينهما داخلَ الشاشة.
    expect(_ids(['students.view']), contains('students'));
    expect(_ids(['students.manage']), contains('students'));
  });

  test('every door is guarded, and every guard is a real seeded permission', () {
    for (final section in desktopSections) {
      expect(
        section.permissions,
        isNotEmpty,
        reason: 'الباب «${section.label}» بلا حارس',
      );
      expect(
        SeededRoles.all,
        containsAll(section.permissions),
        reason: 'الباب «${section.label}» يحرسه اسمٌ ليس في كتالوج الخادم',
      );
    }
  });
}
