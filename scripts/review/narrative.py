"""The system overview: the written parts (what Nuzuln is, its parts and rules) around the facts read
from the code (roles and permissions, routes, scheduled jobs, table counts)."""

from __future__ import annotations

from collections import Counter
from datetime import date

import catalog

ARCHITECTURE = """flowchart TB
  subgraph Clients
    P["Nuzuln phone app<br/>teacher · guardian · student<br/>(Flutter, Android)"]
    A["Admin app<br/>supervisor · admin<br/>(Flutter, Windows + Android)"]
    W["Web panel<br/>(Livewire + Flux)"]
    S["Public website<br/>nuzuln.com"]
  end
  subgraph Server["Laravel 13 server"]
    API["REST API v1<br/>Sanctum tokens"]
    SYNC["Offline sync<br/>pull · push · conflicts"]
    PANEL["Panel routes<br/>Fortify · passkeys"]
    JOBS["Scheduler + queue<br/>badges · archive · backup"]
  end
  DB[("Database<br/>MySQL in production<br/>SQLite in development")]
  FCM["Firebase Cloud Messaging"]
  P -- "REST + sync, offline-first (drift/SQLite)" --> API
  A -- "REST + sync, offline-first (drift/SQLite)" --> API
  API --> SYNC
  W --> PANEL
  S --> PANEL
  API --> DB
  SYNC --> DB
  PANEL --> DB
  JOBS --> DB
  JOBS -- "push notifications" --> FCM
  FCM --> P
"""

COMPONENTS = [
    ('backend/', 'Laravel 13 server: domain actions, queries, REST API v1, sync, scheduler, Livewire web panel and the public website.',
     'خادم Laravel 13: إجراءاتُ الدومين والاستعلامات والـAPI والمزامنة والمهامّ المجدولة ولوحةُ التحكم Livewire والموقعُ العام.'),
    ('apps/nuzuln/', 'The phone app "Nuzuln" (Android): one app with three surfaces chosen from the account\'s role — teacher, guardian, student. Several accounts can be saved and switched (1.2.0).',
     'تطبيقُ الهاتف «نزلاً» (أندرويد): تطبيقٌ واحد بثلاثة أسطح يحسمها دورُ الحساب — الأستاذ ووليّ الأمر والطالب — مع حفظ أكثر من حساب والتبديل بينها (1.2.0).'),
    ('apps/admin_desktop/', 'The admin app for supervisors and institute admins: Windows desktop and an Android phone layout, working offline on synced data.',
     'برنامجُ الإدارة للمشرفين ومديري المعاهد: ويندوز ونسخةُ هاتفٍ أندرويد، يعمل أوف-لاين على البيانات المزامَنة.'),
    ('packages/mousqe_core/', 'Shared data layer for the apps: API client, drift database, sync engine, repositories, session and accounts.',
     'طبقةُ البيانات المشتركة: عميلُ الـAPI ومخزنُ drift ومحرّكُ المزامنة والمستودعات والجلسة والحسابات.'),
    ('packages/mousqe_ui/', 'Shared widgets and screens in the Nuzuln identity (RTL Arabic, light and dark).',
     'الودجتس والشاشاتُ المشتركة بهوية نزلاً (عربيةٌ من اليمين، فاتحٌ وداكن).'),
    ('packages/nuzul_ui/', 'Brand tokens and the generated icon set.', 'رموزُ الهوية ومجموعةُ الأيقونات المولَّدة.'),
    ('packages/mousqe_installer/', 'Windows installer support for the admin app.', 'دعمُ مثبّت ويندوز لبرنامج الإدارة.'),
]

MODULES = [
    ('Institutes and structure', 'Institutes, courses, shifts tied to fixed times or prayers, circles, teacher assignment per course.',
     'المعاهد والدورات والدوامات (بأوقاتٍ ثابتة أو مرتبطةٍ بالصلاة) والحلقات وإسنادُ الأساتذة.'),
    ('Students and guardians', 'The full registration form, guardians, traits, typed custom fields, generated accounts and printable credential cards.',
     'استمارةُ التسجيل كاملة وأولياءُ الأمور والصفاتُ والواصفاتُ المخصّصة والحساباتُ المولَّدة وبطاقاتُ الدخول.'),
    ('Attendance', 'Daily roll call per circle (offline on the teacher\'s phone), lateness computed from the shift, locking, retroactive correction, guardian excuses.',
     'التفقّدُ اليومي لكلّ حلقة (أوف-لاين على هاتف الأستاذ)، والتأخّرُ محسوباً من الدوام، والقفلُ، والتصحيحُ الرجعي، وأعذارُ أولياء الأمور.'),
    ('Recitation and assessment', 'Quran, hadith and mutun curricula, recitation logs, juz exams, evaluations, points from five sources plus the library.',
     'مناهجُ القرآن والحديث والمتون، وسجلُّ التسميع، واختباراتُ الأجزاء، والتقييمات، والنقاطُ من خمسة مصادر والمكتبة سادستها.'),
    ('Badges (1.2.0)', 'Automatic badges (milestones, week/month/course leaders, consistency) and manual ones; honour wall; notifications.',
     'الشارات: آليةٌ (عتبات، وأوائلُ الأسبوع والشهر والدورة، وانتظام) ويدوية، وجدارُ شرف، وإشعارات.'),
    ('Youth library (1.2.0)', 'Shelves and books with covers, loans and returns with frozen points, challenges, readers\' board per circle level, librarian permission.',
     'مكتبةُ الشباب: رفوفٌ وكتبٌ بأغلفتها، وإعارةٌ وإرجاعٌ بنقاطٍ مجمَّدة، وتحدّيات، ولوحةُ قرّاء لكلّ مستوى، وصلاحيةُ أمين المكتبة.'),
    ('Reports and statistics', 'Dashboard, rankings by shift, custom server-side reports printed as Arabic PDF.',
     'الرئيسية والترتيبُ بالدوام وتقاريرُ مخصّصة من الخادم تُطبع PDF بالعربية.'),
    ('Communication', 'Announcements by audience and circle with images, push notifications to guardians, public contact form, new-institute requests.',
     'إعلاناتٌ بحسب الفئة والحلقة مع صورها، وإشعاراتٌ لأولياء الأمور، ونموذجُ تواصل، وطلباتُ انضمام المعاهد.'),
    ('Administration', 'Users and roles per institute, region supervisors over several institutes, sync devices, conflicts, backups, in-app update releases.',
     'المستخدمون والأدوار لكلّ معهد، ومشرفو المعاهد على أكثر من معهد، والأجهزةُ المزامِنة، والتعارضات، والنسخُ الاحتياطي، وإصداراتُ التحديث.'),
]

SYNC_RULES = [
    ('Pull', 'Every write to a synced table adds a row to change_log scoped to its institute. Apps pull with a numeric cursor (since=) and apply rows to their drift copy by uuid.',
     'السحب: كلُّ كتابةٍ في جدولٍ مزامَن تضيف صفّاً إلى change_log محصوراً بمعهده، والتطبيقُ يسحب بمؤشّرٍ رقمي ويطبّق الصفوفَ على نسخته بالـuuid.'),
    ('Push', 'Offline actions queue as typed operations (attendance.take, recitation.save, points.award, badge.award…) with client-made uuids; a resent operation is skipped, a rejected one is isolated, not retried forever.',
     'الدفع: ما يُعمل أوف-لاين يُصفّ عملياتٍ مسمّاة بمعرّفاتٍ يولّدها الجهاز؛ المعادُ يُتخطّى، والمرفوضُ يُعزل ولا يُعاد إلى الأبد.'),
    ('Conflicts', 'Attendance conflicts are settled by recorded_at; the losing value is kept in sync_conflicts for review. Locked sessions refuse late edits.',
     'التعارض: يُحسم حضورُ التفقّد بوقت تسجيله، والقيمةُ الخاسرة تُحفظ للمراجعة، والجلسةُ المقفلة ترفض التعديلَ المتأخر.'),
    ('Accounts on one device', 'Since 1.2.0 each saved account on a phone has its own drift file, token and device id; switching never wipes or mixes data.',
     'منذ 1.2.0 لكلّ حسابٍ على الهاتف ملفُّ مخزنه وتوكنُه ومعرّفُ جهازه، فالتبديلُ لا يمسح شيئاً ولا يخلط البيانات.'),
]


def render(facts: dict, arabic: bool, *, page, esc, ar_block, figure) -> str:
    tables = facts['tables']
    roles = facts['roles']
    permissions = facts['permissions']
    title = 'Nuzuln — System overview' + (' (English, with Arabic notes)' if arabic else '')
    body = [f'<h1>{esc(title)}</h1>',
            f'<div class="sub">Version {esc(facts["version"])} · generated {date.today().isoformat()} from the code.</div>']
    if arabic:
        body.append(ar_block('نظرةٌ عامّة على نظام «نزلاً»: مكوّناته، وأدواره وصلاحياته، ووحداته، وواجهةُ الـAPI، والمزامنة، والمهامُّ المجدولة. '
                             'الأرقامُ والجداولُ مقروءةٌ من الكود نفسه، والشرحُ العربي تحت كلّ قسم.', True))

    body.append('<h2>1. What Nuzuln is</h2>'
                '<p>Nuzuln manages Quran memorisation institutes run in mosques: their structure (courses, shifts, circles, teachers), '
                'students and guardians, daily attendance, recitation and assessment, points, badges and a youth library — '
                'for staff on the web and on a desktop/phone admin app, for teachers on a phone that works offline, '
                'and for guardians and students who follow progress from the same phone app.</p>')
    body.append(ar_block('«نزلاً» نظامٌ لإدارة معاهد تحفيظ القرآن في المساجد: هيكلُها (الدورات والدوامات والحلقات والأساتذة)، والطلابُ وأولياءُ أمورهم، '
                         'والتفقّدُ اليومي، والتسميعُ والتقييم، والنقاطُ والشاراتُ ومكتبةُ الشباب — للإدارة على الويب وبرنامج الإدارة، '
                         'وللأستاذ على هاتفٍ يعمل بلا شبكة، ولوليّ الأمر والطالب يتابعان من التطبيق نفسه.', arabic))

    body.append('<h2>2. Architecture</h2>' + figure('architecture', 'Components and how they talk', ARCHITECTURE))
    body.append(ar_block('المعمارية: تطبيقان (الهاتف وبرنامج الإدارة) يعملان أوف-لاين على نسخةٍ محلّية ويتزامنان مع الخادم عبر الـAPI، '
                         'ولوحةُ الويب والموقعُ العام على الخادم نفسه، والإشعاراتُ عبر Firebase.', arabic))
    head = '<tr><th>Part</th><th>What it is</th>' + ('<th class="ar">بالعربية</th>' if arabic else '') + '</tr>'
    rows = ''.join(f'<tr><td><code>{esc(path)}</code></td><td>{esc(en)}</td>' + (f'<td class="ar" dir="rtl">{esc(ar)}</td>' if arabic else '') + '</tr>'
                   for path, en, ar in COMPONENTS)
    body.append(f'<h3>Repository parts</h3><table>{head}{rows}</table>')

    body.append('<div class="page"></div><h2>3. Roles and permissions</h2>'
                f'<p>{len(roles)} roles built from {len(permissions)} permissions (spatie/laravel-permission, team mode keyed by institute). '
                'Developer and super admin cross institutes; every other role is granted per institute. '
                'A permission can also be granted directly to one user (the librarian).</p>')
    body.append(ar_block(f'{len(roles)} أدوار تُبنى من {len(permissions)} صلاحية، والإسنادُ لكلّ معهدٍ على حدة إلا المبرمجَ والمشرفَ العام فيعبران المعاهد. '
                         'وقد تُمنح صلاحيةٌ لمستخدمٍ بعينه مباشرةً (أمينُ المكتبة).', arabic))
    order = ['developer', 'super_admin', 'region_supervisor', 'admin', 'supervisor', 'teacher', 'guardian', 'student']
    names = [r for r in order if r in roles] + [r for r in roles if r not in order]
    header = ''.join(f'<th>{esc(r)}' + (f'<br><span dir="rtl">{esc(catalog.ROLES_AR.get(r, ""))}</span>' if arabic else '') + '</th>' for r in names)
    body.append('<table class="matrix"><tr><th>Permission</th>' + header + '</tr>'
                + '<tr><td><b>count</b></td>' + ''.join(f'<td><b>{len(roles[r])}</b></td>' for r in names) + '</tr>'
                + ''.join('<tr><td><code>' + esc(p) + '</code></td>' + ''.join('<td>' + ('●' if p in roles[r] else '') + '</td>' for r in names) + '</tr>'
                          for p in permissions) + '</table>')

    body.append('<div class="page"></div><h2>4. Functional modules</h2>')
    head = '<tr><th>Module</th><th>Scope</th>' + ('<th class="ar">بالعربية</th>' if arabic else '') + '</tr>'
    body.append('<table>' + head + ''.join(f'<tr><td><b>{esc(m)}</b></td><td>{esc(en)}</td>' + (f'<td class="ar" dir="rtl">{esc(ar)}</td>' if arabic else '') + '</tr>'
                                          for m, en, ar in MODULES) + '</table>')

    body.append('<h2>5. Interfaces</h2>')
    groups = Counter()
    for route in facts['routes']:
        uri = route['uri']
        if uri.startswith('api/v1/'):
            groups['api/v1/' + uri.split('/')[2]] += 1
        elif uri.startswith(('livewire', 'flux', '_boost', 'storage', 'sanctum', 'up')):
            groups['(framework)'] += 1
        else:
            groups['web panel and site'] += 1
    api_total = sum(v for k, v in groups.items() if k.startswith('api/'))
    body.append(f'<p>{len(facts["routes"])} routes in total: {api_total} in the REST API v1 used by the apps, the rest serve the web panel, the public site and the framework.</p>')
    body.append(ar_block(f'{len(facts["routes"])} مساراً: {api_total} منها في الـAPI الذي تستعمله التطبيقات، والباقي للوحة والموقع العام والإطار.', arabic))
    body.append('<table><tr><th>Group</th><th>Routes</th></tr>' + ''.join(f'<tr><td><code>{esc(k)}</code></td><td>{v}</td></tr>' for k, v in sorted(groups.items(), key=lambda x: -x[1])) + '</table>')

    body.append('<h2>6. Offline sync</h2><table><tr><th>Rule</th><th>How</th>' + ('<th class="ar">بالعربية</th>' if arabic else '') + '</tr>'
                + ''.join(f'<tr><td><b>{esc(k)}</b></td><td>{esc(en)}</td>' + (f'<td class="ar" dir="rtl">{esc(ar)}</td>' if arabic else '') + '</tr>' for k, en, ar in SYNC_RULES)
                + '</table>')

    body.append('<h2>7. Scheduled jobs</h2><p>Run by <code>schedule:run</code> every minute (cron on the host):</p><table><tr><th>Schedule</th></tr>'
                + ''.join(f'<tr><td><code>{esc(line.split(" .. ")[0])}</code></td></tr>' for line in facts['schedule']) + '</table>')
    body.append(ar_block('المهامُّ المجدولة: منحُ الشارات 00:45، وأرشفةُ سجلّ التغييرات 01:30، والنسخُ الاحتياطي 02:00، وتنظيفُ التوكنات المنتهية 03:00، وإعادةُ تهيئة المعهد التجريبي 04:00.', arabic))

    counts = {key: len([t for t in names if t in tables]) for key, (*_, names) in catalog.DOMAINS.items()}
    body.append('<h2>8. Data at a glance</h2>'
                f'<p>{len(tables)} tables, {sum(len(t["columns"]) for t in tables.values())} columns, '
                f'{sum(len(t["foreign"]) for t in tables.values())} foreign keys — the full dictionary and the ERDs are in the database report.</p>'
                '<table><tr><th>Domain</th>' + ('<th class="ar">المجال</th>' if arabic else '') + '<th>Tables</th></tr>'
                + ''.join(f'<tr><td>{esc(en)}</td>' + (f'<td class="ar" dir="rtl">{esc(ar)}</td>' if arabic else '') + f'<td>{counts[key]}</td></tr>'
                          for key, (en, ar, *_r) in catalog.DOMAINS.items()) + '</table>')

    body.append('<h2>9. Release and delivery</h2><ul>'
                f'<li>Current version: <b>{esc(facts["version"])}</b>. One version number for the whole system; every export is recorded in <code>docs/VERSION.md</code>.</li>'
                '<li>Pushing an <code>apps-v*</code> tag builds the apps on GitHub, attaches them to a release, sends the Play bundle to internal testing and deploys the website from that tag.</li>'
                '<li>The phone app updates itself from releases published in the panel; the Play build uses the store instead.</li>'
                '<li>Quality gates: the backend suite (PHPUnit, parallel) and the Flutter tests of every package and app run before each export.</li></ul>')
    body.append(ar_block('الإصدار والتسليم: رقمٌ واحد للنظام كلّه يُسجَّل في VERSION.md؛ ووسمُ apps-v يبني التطبيقات على GitHub وينشر الموقعَ منه؛ '
                         'والتطبيقُ يحدّث نفسه من الإصدارات المنشورة في اللوحة؛ واختباراتُ الخادم وفلاتر تجري قبل كلّ تصدير.', arabic))
    return page(title, '\n'.join(body))
