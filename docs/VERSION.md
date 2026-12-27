# إصدارات نزلاً

رقمٌ واحد للنظام كلّه: تطبيقُ «نزلاً» (الأستاذ · ولي الأمر · الطالب · الإدارة) يخرج لأندرويد (APK وGoogle Play)
وويندوز معاً بنفس الإصدار ونفس رقم البناء. وكانت الإدارةُ تطبيقاً منفصلاً (`admin_desktop` · `admin_android`) حتى 1.2.5.

**لا يُحرَّر هذا الملفُّ باليد إلا في نصّ «أبرز التغييرات».** يحدّثه
[`scripts/export-apps.ps1`](../scripts/export-apps.ps1) عند كل تصدير: يحسب الرقمَ التالي، ويبني، ثم
يضيف المدخلَ في رأس قسمه — **ولا يكتب شيئاً إن فشل بناءُ أيِّ تطبيق**، فكلُّ رقمٍ هنا نسخةٌ خرجت فعلاً.

| | القاعدة |
|---|---|
| **الإصدار** `X.Y.Z` | نسخةٌ نهائية للمستخدمين. إن سبقتها بيتا تأخذ رقمَها (`1.1.0-beta.3` ← `1.1.0`)، وإلا يُرفع الرقم بحسب `-Bump` |
| **البيتا** `X.Y.Z-beta.N` | نسخةُ تجربة قبل الإصدار. تتتابع على نفس الرقم (`beta.1` ← `beta.2`) حتى يخرج إصدارُه، ثم تبدأ دورةٌ جديدة |
| **رقم البناء** `build` | عدّادٌ واحد يزيد مع كل نسخة — بيتا كانت أو إصداراً. أندرويد لا يثبّت نسخةً فوق أخرى أعلى منها رقماً |

## الإصدار (Release)
<!-- release-entries -->

### 1.8.0 - build 44 - 2026-12-28

Commit `089a09f` - apps: mobile, windows, mobile_play

- الموقع للطالب وولي الأمر: صفحات الحضور والحفظ والسلوك والإنجازات والمكتبة والدروس الجماعية والإعلانات، بعد أن كانت في التطبيق وحده
- ولي الأمر يقدّم عذر الغياب من الموقع ويتابع جواب الإدارة عليه
- سجل الجلسات في الموقع للأستاذ والإدارة، والحلقات والأوسمة للاطلاع، وقائمة الطلاب غير المسجلين في حلقة
- حسابي في التطبيق لكل الأدوار: تعديل الاسم والبريد وحذف الحساب
- التطبيق للإدارة: حذف طالب، وحذف وقت دوام غير مستعمل، ونسخ دورة، وسجل منح الأوسمة وسحبها، وتعيين أمين المكتبة، وتصدير بيانات الدخول، وتفقد الأساتذة، وتقارير الدروس الجماعية للمشرف
- التطبيق للأستاذ: سجل أوسمة طلاب حلقاته وسحب ما منحه هو
- التطبيق لمشرف المعاهد فما فوق: مقارنة المعاهد، ومعها رسائل التواصل والأجهزة وسجل التغييرات وإصدارات التطبيقات لفريق النظام
- إلغاء إبراز الرقم الأهم في اللوحات وعودة البطاقات متساوية
- أمان: الأستاذ في الموقع يرى حلقاته وطلابها وحدهم
- أمان: تحديث حزم الخادم لسدّ ثغرات معلنة
- سؤال تأكيد قبل كل حذف في الموقع، والتعارضات وسجل التغييرات بالعربية
- نماذج التطبيق تنتقل إلى الحقل الناقص، ودقائق التأخر لا تتجاوز مدة الدوام
- إصلاح: تجمّد التطبيق أثناء مزامنة كبيرة، ورسالة واضحة عند انقطاع الشبكة
- إصلاح: شاشة سوداء بعد تبديل الخادم من شاشة البدء

English:

- Website for students and guardians: attendance, memorization, manners, achievements, library, group lessons and announcements pages, until now only in the app
- Guardians can submit an absence excuse on the website and follow the answer to it
- Session log on the website for teachers and staff, read-only circles and badges, and a list of students with no circle
- My account in the app for every role: edit the name and email, or delete the account
- App for staff: delete a student, delete an unused shift, copy a course, badge award log with revoking, appoint a librarian, export credentials, teacher attendance, and group lesson reports for supervisors
- App for teachers: badge log of the students in their circles, and revoking the badges they awarded
- App for region supervisors and above: institute comparison, along with contact messages, devices, change log and app releases for the system team
- The highlighted key number on the dashboards is gone and the tiles are equal again
- Security: teachers on the website see only their own circles and students
- Security: server packages updated to close published vulnerabilities
- The website asks before every delete, and conflicts and the change log are in Arabic
- App forms jump to the missing field, and late minutes never exceed the shift length
- Fix: the app froze during a large sync, and a network cut now shows a clear message
- Fix: black screen after switching the server from the splash screen

### 1.7.0 - build 43 - 2026-12-23

Commit `8c3a1dc` - apps: mobile, windows, mobile_play

- قسم جديد للأوسمة في التطبيق: كل أوسمة المعهد بتفاصيلها وكيفية نيلها ومن نالها، وإضافة وسام جديد وتعديله وحذفه لمدير المعهد
- إضافة وسام جديد مباشرة من نافذة منح الوسام في ملف الطالب
- خطوات إعداد المعهد الست في الصفحة الرئيسية صارت تُضغط وتفتح كل منها شاشتها
- إبراز الرقم الأهم تربوياً في كل لوحة: نسبة الحضور للإدارة والأستاذ والأجزاء المحفوظة للطالب وولي الأمر
- واجهة أوضح لتصدير التقارير مع تكبير الصفحة بلمسة واحدة
- صور التقارير بدقة 300 نقطة في البوصة بدل 150 وكل صفحة في صورة، ومن الموقع بأربعة أضعاف الدقة بدل ضعفين
- خيارات التقارير وأشرطة البحث والتصفية تختفي عند التمرير للأسفل وتعود عند التمرير للأعلى
- إصلاح: تعديل وسام من الموقع كان يعيد ترتيبه إلى أول القائمة
- أمان: تحديث حزم الخادم لسدّ ثغرات معلنة

English:

- New badges section in the app: every institute badge with its details, how it is earned and who holds it, and institute admins can add, edit and delete badges
- Add a new badge straight from the award dialog in the student profile
- The six institute setup steps on the home page can now be tapped and each opens its own screen
- The most important educational number stands out on every dashboard: attendance rate for staff and teachers, memorized juz for students and guardians
- Clearer report export screen with one-tap page zoom
- Report images at 300 dpi instead of 150 with one image per page, and from the website at four times the resolution instead of two
- Report options and search and filter bars hide on scrolling down and return on scrolling up
- Fix: editing a badge on the website moved it to the top of the list
- Security: server packages updated to close published vulnerabilities

### 1.6.8 - build 42 - 2026-12-14

Commit `eba8b22` - apps: mobile, windows, mobile_play

- بطاقات الطلاب تُطبع على دفعات من 50 طالباً بدل طباعة الجميع دفعة واحدة فلا تفشل الطباعة مع الأعداد الكبيرة
- صور الطلاب على البطاقات صارت نسخاً مصغّرة خفيفة بدل الصور الأصلية الكبيرة
- إصلاح: صورة الطالب على البطاقة كانت تظهر باهتة
- إصلاح: البيت في الشريط السفلي للبطاقة صار في الوسط
- أمان: تحديث إطار Laravel إلى 13.46.x وعدد من الحزم لسدّ ثغرات معلنة

English:

- Student cards print in batches of 50 students instead of all at once so printing no longer fails with large numbers
- Student photos on the cards are now light thumbnails instead of the large original photos
- Fix: the student photo on the card appeared faded
- Fix: the verse in the card footer is now centered
- Security: Laravel framework raised to 13.46.x along with several packages to close published vulnerabilities

### 1.6.7 - build 41 - 2026-12-08

Commit `7fd387f` - apps: mobile, windows, mobile_play

- تحديث بطاقات الطلاب
- شعارات البطاقات للمعاهد

English:

- Student cards updated
- Card logos for institutes

### 1.6.6 - build 40 - 2026-12-04

Commit `c9bba24` - apps: mobile, windows, mobile_play

- أمان: مدير المعهد لا يستطيع إنشاء معهد جديد من صفحة بيانات المعهد إذا لم يبقَ له معهد عامل والإنشاء للفريق وحده وللبقية التسجيل الذاتي
- أمان: تحديث إطار Laravel إلى 13.45.0 لسدّ ثغرة استنزاف الموارد في التحقق من الأرقام (CVE-2026-142610)
- الإضافة من Excel تذهب دائماً إلى معهد المدير نفسه ولا يُغيَّر اسم معهده ولا إعداداته من المصنّف وصار ذلك مُختبَراً

English:

- Security: an institute admin left without a working institute can no longer create a new one from the institute data page and creating one there is for the team only while everyone else signs up
- Security: Laravel framework raised to 13.45.0 to close a resource exhaustion flaw in numeric validation (CVE-2026-142610)
- Adding from Excel always goes into the director's own institute and never changes its name or settings from the workbook and this is now covered by tests

### 1.6.5 - build 39 - 2026-12-04

Commit `c6926f2` - apps: mobile, windows, mobile_play

- إصلاح: نقل طالب إلى حلقة كان فيها من قبل كان يفشل بخطأ في قاعدة البيانات
- الطالب المفصول لا يُحسب في حضور الحلقة ولا في إحصاءاتها ونسبها حتى في أيامه الماضية
- الجنس في استمارة الطالب خياران فقط (ذكر أو أنثى) والافتراضي يختاره مدير المعهد في بيانات المعهد
- العملية التي يرفضها الخادم لا تبقى عالقة في الجهاز: تُقبل وتظهر في شاشة التعارضات بسببها فيعيد المدير تطبيقها أو يتخلى عنها
- نقل طالب لا تسجيل جارٍ له في الدورة يسجّله في الحلقة الجديدة ونقله إلى حلقته نفسها لا يُعدّ خطأ

English:

- Fix: transferring a student back to a circle he had been in failed with a database error
- A dismissed student is no longer counted in the circle attendance or its stats and rates even for his past days
- Gender on the student form has two options only (male or female) and the default is chosen by the institute director in the institute data
- An operation the server refuses no longer stays stuck on the device: it is accepted and shown with its reason on the conflicts screen where the admin applies it again or drops it
- Transferring a student with no running enrollment in the course enrolls him in the new circle and transferring him to his own circle is no longer an error

### 1.6.4 - build 38 - 2026-12-02

Commit `baf0270` - apps: mobile, windows, mobile_play

- إصلاح: التقاط صورة الطالب بالكاميرا كان يُغلق التطبيق على الهواتف التي لم يُمنح فيها إذن الكاميرا
- يطلب التطبيق إذن الكاميرا قبل فتحها وإن رُفض الإذن تظهر رسالة توضّح كيف يُسمح به أو اختيار الصورة من المعرض

English:

- Fix: taking a student photo with the camera closed the app on phones where the camera permission was not granted
- The app asks for the camera permission before opening it and if refused a message explains how to allow it or pick the photo from the gallery

### 1.6.3 - build 37 - 2026-12-02

Commit `2c6d1af` - apps: mobile, windows, mobile_play

- بطاقات الطلاب: صورة الطالب في إطار مربع بجانب رمز QR والحلقة ورقم المعرّف بينهما والاسم كاملاً في سطر واحد تحتهما
- شعار المعهد على البطاقة تُقصّ هوامشه البيضاء فيظهر أكبر وأوضح
- اسم الطالب بخط أوضح وفي أسفل البطاقة البيت «تعلّم فليس المرء يولد عالماً · وما العلم إلا بالتعلم يدرك»
- إصلاح: اسم المعهد على بطاقات PDF في التطبيق وعنوان تقرير الدروس يظهران بحروف متصلة صحيحة

English:

- Student cards: the student photo in a square frame beside the QR code with the circle and ID between them and the full name on one line below
- The institute logo on the card is trimmed of its white margins so it shows larger and clearer
- The student name in a clearer font and the verse "Learn for no one is born a scholar · knowledge is reached only by learning" at the bottom of the card
- Fix: the institute name on the app PDF cards and the lessons report title print with properly joined letters

### 1.6.2 - build 36 - 2026-12-02

Commit `b0b3965` - apps: mobile, windows, mobile_play

- الدروس الجماعية: درس المعهد كله يضم الطلاب بلا حلقات فيُعدّون في «لم يُسجَّل» ويُكتبون غائبين عند «إنهاء الدرس»
- خيار «تضمين الطلاب بلا حلقات» في استمارة الدرس، مفعّل افتراضياً
- إصلاح: «سُجّل X من Y» في دروس اليوم لا يزيد على العدد حين يحضر ضيوف
- إصلاح: استيراد مصنّف كبير من Excel يكتمل دون انتهاء المهلة، وقائمة المعاهد تعدّ حلقات كل معهد وطلابه

English:

- Group lessons: a whole-institute lesson includes students without a circle, so they count as not recorded and are marked absent when the lesson is finished
- An "Include students without a circle" option in the lesson form, on by default
- Fix: "recorded X of Y" in today's lessons no longer exceeds the total when guests attend
- Fix: importing a big Excel workbook completes within the time limit, and the institutes list counts each institute's circles and students

### 1.6.1 - build 35 - 2026-11-30

Commit `7d4ae94` - apps: mobile, windows, mobile_play

- إشعارات الإعلانات للطلاب وأولياء الأمور والأساتذة: تصل كل من يرى الإعلان فور نشره أو حين يحين موعده
- الطالب والأستاذ يُسألان إذن الإشعارات عند الدخول كما ولي الأمر
- الإشعار الذي يصل والتطبيق مفتوح يظهر شريطاً بعنوانه ونصه بدل أن يضيع
- تنبيه السعة لا يُرسل إلا مقابل حصة الاستضافة المضبوطة

English:

- Announcement notifications for students, guardians and teachers: everyone who sees an announcement is notified when it is published or when its time comes
- Students and teachers are asked for notification permission at sign-in, like guardians
- A notification that arrives while the app is open shows as a banner with its title and text instead of being lost
- The capacity alert is sent only against the configured hosting quota

### 1.6.0 - build 34 - 2026-11-30

Commit `642e26d` - apps: mobile, windows, mobile_play

- إشعارات الإعلانات للطلاب وأولياء الأمور والأساتذة: تصل كل من يرى الإعلان فور نشره أو حين يحين موعده
- الطالب والأستاذ يُسألان إذن الإشعارات عند الدخول كما ولي الأمر
- الإشعار الذي يصل والتطبيق مفتوح يظهر شريطاً بعنوانه ونصه بدل أن يضيع
- تنبيه السعة لا يُرسل إلا مقابل حصة الاستضافة المضبوطة
- أُوقف بناء أندرويد في GitHub أول مرة لنفاد الذاكرة، ونجح عند إعادة تشغيله. و1.6.1 هي نفسها بذاكرة بناء أقل

English:

- Announcement notifications for students, guardians and teachers: everyone who sees an announcement is notified when it is published or when its time comes
- Students and teachers are asked for notification permission at sign-in, like guardians
- A notification that arrives while the app is open shows as a banner with its title and text instead of being lost
- The capacity alert is sent only against the configured hosting quota
- The Android build on GitHub first ran out of memory and passed when re-run. 1.6.1 is the same release built with less memory

### 1.5.2 - build 33 - 2026-11-30

Commit `f4c69be` - apps: mobile, windows, mobile_play

- إصلاح: الدخول إلى التطبيق وتسجيل الجهاز يعملان من جديد ومعه رمز الإشعارات
- إصلاح: صفحات الطالب والحلقة والدرس وتقارير الطباعة وحضور الابن لولي الأمر تعمل بعد نقل قاعدة البيانات

English:

- Fix: signing in to the app and registering the device work again, together with the notification token
- Fix: the student, circle and lesson pages, print reports and a child's attendance for guardians work after the database move

### 1.5.1 - build 32 - 2026-11-30

Commit `3cbaccf` - apps: mobile, windows, mobile_play

- إصلاح: الصفحة الرئيسية لموقع nuzuln.com تعمل من جديد بعد نقل قاعدة البيانات إلى ملف لكل معهد
- الإشعارات الفورية لأولياء الأمور تعمل: الغياب وقرارات الأعذار والشارات

English:

- Fix: the nuzuln.com home page works again after the move to one database file per institute
- Instant notifications for guardians are on: absences, excuse decisions and badges

### 1.5.0 - build 31 - 2026-11-30

Commit `be83e1e` - apps: mobile, windows, mobile_play

- الدروس الجماعية: دروس ومحاضرات لعدة حلقات أو للمعهد كله، لمرة واحدة أو أسبوعية، تجمعها تصنيفات
- تسجيل حضور الدروس بمسح بطاقة الطالب بكاميرا الجوال، أو بالبحث عن اسمه أو رقمه، أو من القائمة، حتى دون اتصال
- إداريون وأساتذة يأذن لهم المعهد من بطاقاتهم يسجلون الحضور، وإنهاء الدرس يسجل الغياب لمن لم يحضر
- بطاقات QR للطلاب بشعار المسجد واسمه وألوانه، عشر في كل صفحة A4، من اللوحة والتطبيق
- نقاط لحضور الدروس، وتقارير حضور تطبع، وسجل الدروس للطالب وولي الأمر
- إصلاح: الطالب المنقول أو المحذوف أو المنسحب لم يعد يظهر في كشف حلقته القديمة، وتتطابق الأعداد بين التطبيق واللوحة

English:

- Group lessons: lessons and talks for several circles or the whole institute, once or weekly, grouped in categories
- Lesson attendance by scanning the student card with the phone camera, searching a name or number, or from the list, even offline
- Staff and the teachers an institute allows on their card record attendance, and ending a lesson marks the rest absent
- QR cards for students with the mosque logo, name and colours, ten per A4 page, from the panel and the app
- Points for lesson attendance, printable attendance reports, and the lesson record for students and guardians
- Fix: a transferred, deleted or withdrawn student no longer shows in the old circle roll, and counts match between the app and the panel

### 1.4.1 - build 30 - 2026-11-25

Commit `15e08fc` - apps: mobile, windows, mobile_play

- أمان: تحديث مكتبة مفاتيح المرور على الخادم لسد ثغرات أُعلنت فيها

English:

- Security: the server's passkey library is updated to close advisories published against it

### 1.4.0 - build 29 - 2026-11-25

Commit `62787e3` - apps: mobile, windows, mobile_play

- أنشئ معهدك مجاناً: مدير المعهد ينشئ معهده وحسابه بنفسه من nuzuln.com/start وزر في شاشة الدخول يفتح الصفحة
- ابدأ هنا: قائمة في رئيسية المدير الجديد تدله على ما بقي حتى أول تفقد
- الاستيراد والتصدير: المدير يصدّر معهده في Excel ويضيف إليه حلقات وطلاباً من مصنّف بعد تحقق لا يكتب شيئاً
- إغلاق المعهد بكتابة اسمه، ويبقى 30 يوماً يمكن فيها استعادته قبل حذفه
- لفريق نزلاً: حالة كل معهد وحدوده وميزاته في اللوحة والتطبيق، والإيقاف بسبب مكتوب، وسجل القرارات
- إيقاف المعهد لا يمسح بيانات أجهزة أهله، وقفل الحساب وحده يمسحها
- النسخ الاحتياطية مشفرة إلى قناة Telegram خاصة، واستعادة معهد واحد دون أن يرجع غيره
- الخادم جاهز لقاعدة بيانات مستقلة لكل معهد، مع قياس السعة كل ليلة والتنبيه على المعاهد الخاملة

English:

- Create your institute for free: a director creates the institute and their account at nuzuln.com/start, and a button on the sign-in screen opens the page
- Start here: a checklist on a new director's home shows what is left before the first attendance
- Import and export: a director exports the institute to Excel and adds circles and students from a workbook after a check that writes nothing
- Closing an institute by typing its name, with 30 days to bring it back before it is deleted
- For the Nuzuln team: each institute's status, limits and features in the panel and the app, suspension with a written reason, and a decision log
- Suspending an institute no longer wipes its members' devices, only a locked account does
- Backups are encrypted to a private Telegram channel, and one institute can be restored without rolling back the others
- The server is ready for a separate database per institute, with nightly capacity checks and alerts on idle institutes

### 1.3.1 - build 28 - 2026-11-11

Commit `ea85360` - apps: mobile, windows, mobile_play

- حسابات المبرمج والمشرف الأعلى تدخل التطبيق بصفة الإدارة، وكانت تُرد برسالة أن الحساب لا يحمل صفة

English:

- Developer and super administrator accounts now sign in to the app as administration, instead of being told the account carries no role

### 1.3.0 - build 27 - 2026-11-11

Commit `3723862` - apps: mobile, windows, mobile_play

- تطبيق واحد لكل الصفات: الأستاذ وولي الأمر والطالب والإدارة على أندرويد (Google Play) وويندوز
- الإدارة صارت صفة في نزلاً، وتطبيق الإدارة المنفصل توقف وبرنامج ويندوز يحدّث نفسه إلى التطبيق الواحد
- الحساب الذي يحمل صفتين (أستاذ ومشرف) يُحفظ مرتين ويُبدَّل بينهما بلا كلمة مرور
- انتهاء الجلسة لا يحذف الحساب ولا ما لم يُرسل بعد
- واجهة حاسوب للأستاذ وولي الأمر والطالب: قائمة جانبية وعمود مقروء
- أمان: ولي الأمر والطالب خارج تيار المزامنة، والأستاذ يكتب في حلقاته وحدها، وصلاحيات اللوحة تسري على الصفحات المفتوحة
- إصلاحات: الخروج يوقف إشعارات الجهاز، ورفع الصور لا يكتب فوق صورة أخرى، وتحديثات أمنية لمكتبات الخادم

English:

- One app for every role: teacher, guardian, student and administration on Android (Google Play) and Windows
- Administration is now a role in Nuzuln. The separate admin app is retired and the Windows program updates itself into the one app
- An account with two roles (teacher and supervisor) is saved twice and switched without a password
- An expired session no longer removes the account or what has not been sent yet
- A desktop layout for teachers, guardians and students: a side menu and a readable column
- Security: guardians and students are out of the sync stream, teachers write only in their own circles, and panel permissions apply to open pages
- Fixes: signing out stops that device's notifications, an image upload never overwrites another, and security updates to server libraries

### 1.2.5 - build 26 - 2026-11-10

Commit `641132b` - apps: mobile, admin_desktop, admin_android, mobile_play

- تحديث التطبيقات من Google Play: إصدارٌ يُنشر على المتجر يعرض زرّ «التحديث من Google Play» يفتح صفحة التطبيق بدل التنزيل من داخله
- لوحة «تحديثات التطبيقات»: طريقة تحديث ثالثة «Google Play» لكل إصدار، مع رابط صفحة نزلاً جاهزاً، والإلزامي يحجب التطبيق حتى يُحدَّث كما هو

English:

- App updates from Google Play: a release published to the store shows an "Update from Google Play" button that opens the app page instead of downloading in-app
- The App updates screen has a third update method, "Google Play", per release, with the Nuzuln store link ready, and a mandatory release still blocks the app until updated

### 1.2.4 - build 25 - 2026-11-07

Commit `9f11341` - apps: mobile, admin_desktop, admin_android, mobile_play

- المزامنة أكثر أماناً: انتهاء الجلسة لم يعد يمسح ما لم يُرسل من الجهاز، والأخطاء العابرة تُعاد تلقائياً بدل عزل العملية
- أول مزامنة أسرع بكثير، والتطبيق لا يتجمد أثناءها، وصفحات السحب مضغوطة
- المزامنة تعود وحدها بعد رجوع الشبكة وعند فتح التطبيق، والطلبات لا تعلق على شبكة ضعيفة
- لا يضيع حضور طالب بصمت: العملية تُرفض وتظهر لصاحب الجهاز إن لم يكن الطالب على الخادم
- استمارة طالب قديمة من جهاز بلا نت لا تمحو تعديلاً أحدث، وتُصحَّح أزمنة الجهاز إن كانت ساعته منحرفة
- الرقم الوطني لا يصل هواتف الأساتذة، ولا يكتب طلب في معهد على بيانات معهد آخر
- دعم تشفير النسخ الاحتياطية وإرسالها إلى خادم آخر، وتقارير أعطال الخادم إلى Sentry، وتعمل بعد ضبط إعداداتها
- الخادم جاهز للانتقال إلى MySQL بأمر نقل يطابق كل جدول، والخطوات في docs/mysql-migration/REPORT.md

English:

- Safer sync: an ended session no longer erases unsent writes, and passing errors retry on their own instead of isolating the operation
- A much faster first sync that no longer freezes the app, with compressed pull pages
- Sync resumes by itself when the network returns or the app reopens, and requests no longer hang on a weak network
- Attendance is no longer lost silently: if a student is missing on the server the operation is refused and shown on the device
- An old offline student form no longer erases a newer edit, and device clocks that drift are corrected
- The national ID no longer reaches teacher phones, and a request cannot write into another institute
- Support for encrypted offsite backups and server crash reports in Sentry, active once configured
- The server is ready to move to MySQL with a command that verifies every table: see docs/mysql-migration/REPORT.md

### 1.2.3 - build 24 - 2026-11-07

Commit `a423a35` - apps: mobile, admin_desktop, admin_android, mobile_play

- مكتبة برنامج الإدارة صارت كالموقع تماماً: ستة أبواب هي الإعارة والفهرس والقرّاء ولوحة التميّز وتحديات القراءة والأرشيف والإعدادات، بكل حقولها
- مكتب إعارة بثلاث خطوات، والإرجاع يعرض النقاط قبل التأكيد، والأرشيف يصحّح التقييم ويلغي الإعارة
- الفهرس في التطبيق: إدارة التصنيفات والبحث والحالة والاستيراد والتصدير، وعمر الكتاب وملاحظاته
- إصلاح: تعديل كتاب من التطبيق كان يمحو عمره وملاحظاته
- بوّابة المكتبة على الهاتف شبكة أبواب بعمودين، وأرقامها في صف واحد
- زر «كتابٌ جديد» في الموقع يفتح نموذج الإضافة مباشرة لا الفهرس
- استمارتا «تواصل معنا» و«سجّل مسجدك»: رقم الهاتف مع رمز الدولة وسوريا أولاً، ويُرفض الرقم غير الصحيح والنص العشوائي
- نقش الهوية أهدأ في الموقع والتطبيقات: خط أرفع ولون أخفت ونجمة في مسدس من كل أربعة، ولا ينقطع قبل تذييل الصفحة الرئيسية

English:

- The library in the admin app now matches the website: six doors, the desk, the catalogue, readers and the leaderboard, reading challenges, the archive and settings, with all their fields
- A three-step circulation desk, returns that show the points before confirming, and an archive that corrects a rating or cancels a loan
- The catalogue in the app: managing shelves, search and status, import and export, and a book's ages and notes
- Fixed: editing a book from the app erased its ages and notes
- On the phone, the library hub is a two-column grid of doors with its numbers in a single row
- The "New book" button on the website opens the add form directly, not the catalogue
- The "Contact us" and "Register your mosque" forms take a phone number with its country code, Syria first, and reject invalid numbers and random text
- A calmer brand pattern on the website and in the apps: a thinner line, a fainter colour and one star in every four hexagons, unbroken before the home page footer

### 1.2.2 - build 23 - 2026-11-07

Commit `2cd9d3e` - apps: mobile, admin_desktop, admin_android, mobile_play

- النقاط تُختار من قيم جاهزة ظاهرة كلها (1 · 2 · 5 · 10 · 15 · 25) بدل كتابة رقم، بزر منح أو خصم، في التطبيق وبرنامج الإدارة والموقع
- حد يومي للأستاذ في توزيع النقاط يضبطه كل معهد من إعداداته (100 افتراضاً): يظهر ما بقي له، وتتعطل القيم التي لا يسعها، والخصم والإدارة خارج الحد
- الاختبارات أنقى: سجل ببطاقات واضحة، وورقة مستقلة لاختبار جديد، واختيار الطالب من قائمة بالبحث والأسماء تحت عناوين حلقاتها، وزر يعيد إلى كل الطلاب
- دقائق التأخر تُحفظ وتظهر في الكشف، فقد كانت تُمحى قبل الحفظ، والعبارة في حوارها كاملة
- البطاقات بارتفاع واحد و«الجلسات» و«بعذر» باسم قصير، وتنقسم صفّين مع الخط الكبير، والملاحظات لا تخرج عن الشاشة
- النقاط الممنوحة قبل فتح الجلسة تبقى في كشف يومها بعد المزامنة، وتُعدَّل وتُحذف
- إصلاح أعطال سجّلها Sentry: انهيار برنامج الإدارة عند تدوير الهاتف، وحوارات لا تُغلق حين تتغيّر القائمة خلفها
- حماية: لا يكتب معرّفٌ يرسله جهاز فوق سجل طالب آخر في النقاط والتسميع والأوسمة

English:

- Points are chosen from ready values, all on show (1 · 2 · 5 · 10 · 15 · 25), instead of typing a number, with an award or deduct switch, in the app, the admin app and the website
- A daily limit on the points a teacher hands out, set by each institute (100 by default): what is left is shown, values that no longer fit are disabled, and deductions and the administration are outside the limit
- Cleaner exams: a log of clear cards, a separate sheet for a new exam, a searchable student list with names under their circles, and one tap back to all students
- Late minutes are kept and shown on the roll, they were erased before saving, and the hint in their dialog is shown in full
- Stat cards share one height, with the shorter labels "Sessions" and "Excused", split into two rows at large text, and notes no longer run off the screen
- Points given before a session is opened stay on that day's roll after syncing, and can be edited and deleted
- Crashes reported by Sentry are fixed: the admin app falling over when the phone turned, and dialogs that would not close when the list behind them changed
- Security: a uuid sent by a device can no longer overwrite another student's points, recitations or badges

### 1.2.1 - build 22 - 2026-11-05

Commit `d7402bd` - apps: mobile, admin_desktop, admin_android, mobile_play

- المكتبة صارت بوّابة بأبواب كبيرة تحمل أخبارها (المتأخرات، الأول هذا الشهر، التحدّي الجاري) بدل الألسنة، في الموقع وبرنامج الإدارة و«مكتبتي»
- مكتب إعارة جديد: القارئ ثم الكتاب من شبكة أغلفة ثم المدّة، والإعارات الجارية مرتّبة بحسب الإلحاح، والإرجاع ببلاطات مستوى الإنجاز ونقاط تُحسب أمامك
- أغلفة الكتب المولَّدة أهدأ وأوضح، والكتب على الرفوف أكبر
- «إنجازاتي» بلا أقسام: أبرز الأوسمة والأقرب إلى النيل، والباقي في صفحة مستقلة
- لكل وسام صفحة: ما هو، وكيف يُنال، ومتى نلته، وكم طالباً في المعهد ناله
- زر الرجوع من أي تبويب يعيد إلى الرئيسية ولا يُخرج من التطبيق
- برنامج الإدارة: القسم الذي تتركه يعود إلى أوّله حين ترجع إليه

English:

- The library is now a hub of large doors carrying their news (overdue loans, this month's leader, the running challenge) instead of tabs, on the website, in the admin app and in "My library"
- A new circulation desk: the reader, then the book from a grid of covers, then the duration, open loans ordered by urgency, and returns with achievement-level tiles and points computed before your eyes
- Calmer, clearer generated book covers, and bigger books on the shelves
- "My achievements" without sections: the top medals and the nearest goals, with the rest on their own page
- Every badge has a page: what it is, how it is earned, when you earned it, and how many students in the institute hold it
- Back from any tab returns to the home tab instead of leaving the app
- Admin app: a section you leave reopens at its start when you come back

### 1.2.0 - build 21 - 2026-11-04

Commit `e5f515f` - apps: mobile, admin_desktop, admin_android, mobile_play

- حسابات متعدّدة على الهاتف: أضف أكثر من حساب (أستاذ، وليّ أمر، طالب) وبدّل بينها من «المزيد» دون تسجيل خروج، ولكل حساب بياناته وما ينتظر المزامنة
- الشارات: أوسمة آلية (عتبات القرآن والحديث والمتون، وأوائل الأسبوع والشهر والدورة في الحلقة أو المستوى، والانتظام) ويدوية (متطوّع، خُلُق حسن…) يمنحها الأستاذ لطلاب حلقته ولو دون اتصال، والمشرف لأي طالب
- «إنجازاتي» للطالب و«الإنجازات» لوليّ الأمر: خزانة الأوسمة، وما بقي على الوسام التالي، وجدار شرف الحلقة، وشريط «وسام جديد» في الرئيسية
- المكتبة داخل النظام: الرفوف والكتب بأغلفتها، والإعارة والإرجاع بنقاط تُحسب من التصنيف ومستوى الإنجاز والصفحات والالتزام بالموعد، والتحدّيات، ولوحة القرّاء لكل مستوى
- «مكتبتي» للطالب و«القراءة» لوليّ الأمر، مع تنبيه على بطاقة الابن حين يتأخّر كتاب
- نقاط المكتبة مصدر سادس في مجموع الطالب وتقرير النقاط، ويمكن إخراجها من الإعدادات
- أمين المكتبة: يمنحه المدير لمشرفٍ بعينه، ويعمل من باب «المكتبة» في الموقع وبرنامج الإدارة
- الأستاذ: «أو امنحه وساماً» في ورقة النقاط، ووسام صغير بجانب اسم من نال وساماً هذا الأسبوع في كشف التفقّد
- برنامج الإدارة: جدار شرف الأسبوع في الرئيسية، ومنح وسام من ملف الطالب، وعمود المكتبة في تقرير النقاط
- الموقع: صفحات الشارات وجدار شرف يُطبع، وصفحات المكتبة، واستيراد بيانات ملف المكتبة القديم

English:

- Several accounts on one phone: add more than one account (teacher, guardian, student) and switch between them from "More" without signing out, each with its own data and unsent work
- Badges: automatic (Quran, hadith and mutun milestones, week, month and course leaders per circle or level, consistency) and manual (volunteer, good manners…), which a teacher gives their own students even offline and a supervisor gives anyone
- "My achievements" for students and "Achievements" for guardians: the medal cabinet, progress to the next one, the circle's honour wall, and a "new badge" banner on the home screen
- The library inside the system: shelves and books with covers, loans and returns scored by shelf, achievement level, pages and punctuality, challenges, and a readers' board per level
- "My library" for students and "Reading" for guardians, with a warning on the child's card when a book is overdue
- Library points are a sixth source in the student's total and the points report, and can be left out in settings
- Librarian: the admin grants it to a specific supervisor, who works from the Library section on the website and in the admin app
- Teacher: "or award a badge" in the points sheet, and a small medal beside the name of anyone who earned a badge this week on the roll call
- Admin app: the week's honour wall on the home screen, awarding a badge from the student profile, and a library column in the points report
- Website: badge pages with a printable honour wall, library pages, and import of the old library file's data

### 1.1.0 - build 20 - 2026-10-30

Commit `86305ae` - apps: mobile, admin_desktop, admin_android, mobile_play

- التقارير: تقرير مخصّص من الخادم (طلاب أو حلقات · حضور أو نقاط أو أدب أو تسميع · أسبوع أو شهر أو الدورة أو مدة مخصّصة · مجمّع بالمعهد أو بكل حلقة) يُطبع PDF بالعربية من اليمين، وعمود الطالب في اليمين في كل التقارير
- باب «الإحصائيات» الجديد: الترتيب كاملاً، والمخطّط الدائري للحضور، ومنحنى النسبة
- باب «الحلقات» صار إدارة للحلقات: نموذج واحد بالهوية والدوام والقاعة والسعة والواصفات، وصفحة الحلقة تُسند الأساتذة وتبدّل أدوارهم وتنهيها كما في الموقع
- السعة تنبيه لا منع: يُقبل التسجيل والنقل فوقها مع رسالة
- إصلاح نقل الطالب: لا يظهر في حلقتين في يوم النقل، ولا يُكتب له حضور في حلقته القديمة
- مواقيت الدوام المرتبطة بالصلاة تُحسب لتاريخ الجلسة لا ليوم اليوم
- الأساتذة: نموذج كامل بالصورة والواصفات المخصّصة، والحساب يُنشأ وحده
- المستخدمون: يرى كلٌّ ويدير بحسب دوره (المشرف يرى فقط، والمدير يدير المشرفين، ومشرف المعاهد يدير معاهده أو يشاهدها بحسب ما يختاره المبرمج، والحساب الأساسي dev1000 لا يُحذف)، مع التعديل والحذف
- بيانات الدخول: زر «توليد كلمة مرور لمن لا كلمة له» يظهر حين يوجد من لا كلمة له، في الموقع والبرنامج
- الإعلانات: بطاقات بصورة وصفحة تفاصيل في التطبيقين والموقع
- الرئيسية: البطاقات تفتح أبوابها، وصفحة الحديث بتخريجه، وترتيب الحلقات مفصول بالدوام، والعدّادات تعدّ النشطين وحدهم
- بيانات المعهد كاملة في البرنامج (النقاط والسبر والألوان والمنطقة) وتُحفظ متّصلاً
- الواصفات المخصّصة بأنواعها (نعم/لا، خيارات متعدّدة، تاريخ، رقم) في استمارات الطالب والأستاذ والحلقة، وتُعرض في ملف الطالب وصفحة الحلقة
- أرقام الصفحة الرئيسية في nuzuln.com لا تعدّ المعهد التجريبي

English:

- Reports: a server-side custom report (students or circles; attendance, points, manners or recitation; week, month, course or a custom range; whole institute or per circle) printed as right-to-left Arabic PDF; the student column sits on the right in every report
- New Statistics section: full rankings, an attendance donut and a rate trend
- The Circles section now manages circles: one form for identity, shift, room, capacity and custom fields; the circle page assigns, re-roles and ends teachers like the website
- Capacity is a warning, not a block
- Student transfer fixed: never in two circles on the transfer day, and no attendance written in the old circle
- Prayer-anchored shift times are computed for the session date, not today
- Teachers: a full form with photo and custom fields; the account is created automatically
- Users: each role sees and manages by rank (supervisors view only, admins manage supervisors, region supervisors manage or only view their institutes as the developer chooses, the primary dev1000 account cannot be deleted), with edit and delete
- Credentials: an "issue passwords to those without" button, shown only when someone has none, on the website and in the app
- Announcements: image cards and a detail page in both apps and on the website
- Home: tiles open their sections, a hadith page with its sources, circle standings grouped by shift, counters count active records only
- Full institute settings in the admin app (points, exams, colours, prayer zone), saved online
- Typed custom fields (yes/no, multiple choice, date, number) in the student, teacher and circle forms, shown on the student profile and circle page
- The nuzuln.com home-page numbers leave out the trial institute

### 1.0.8 - build 19 - 2026-10-29

Commit `90bd95d` - apps: mobile, admin_desktop, admin_android, mobile_play

- التفقّد: يُفتح ملف الطالب بالضغط على اسمه، فيبقى بجانب الاسم التسميع والنقاط والملاحظة وحدها، في تطبيق الأستاذ وبرنامج الإدارة
- برنامج الإدارة: أُزيلت علامة ⓘ («قيمة مقترحة») من جانب اسم الطالب، وتبقى علامة «بانتظار المزامنة»
- أعداد الحالات فوق كشف الحلقة وفي «سجل الجلسات»: أيقونة كل حالة ورقمها بلونها في سطر واحد بلا كلمات، ثم المجموع، ويرى الأستاذ «غائب بعذر» منفصلاً
- الموقع: لا يتكرّر نصّ رابط في الرئيسية، ولكل صورة نصّ بديل، ومقدّمة الرئيسية تستعمل كلمات عنوانها
- بعد كل نشر للموقع يُبلَّغ Bing وYandex بصفحاته عبر IndexNow فيزورانها من جديد

English:

- Attendance: the student profile opens from a tap on the name, so only recitation, points and note stay beside it, in the teacher app and the admin app
- Admin app: the info mark ("suggested value") beside the student name is removed
- the pending-sync mark stays
- Status counts above the roll and in "Session log": each status as its icon and number in its colour on one line, without words, then the total
- the teacher sees "absent with excuse" on its own
- Site: no link text repeats on the home page, every image has alternative text, and the home lead uses the words of its heading
- After every site deploy, Bing and Yandex are told about its pages through IndexNow, so they visit them again

### 1.0.7 - build 18 - 2026-10-29

Commit `ece7a2d` - apps: mobile, admin_desktop, admin_android, mobile_play

- الموقع: الشريط العلوي خمس صفحات مستقلة بدل أقسام الرئيسية (الرئيسية، حول التطبيق، تواصل معنا، سجّل مسجدك، حول المطوِّر)، وقائمة جانبية على الجوال
- الرئيسية: أرقام حيّة من النظام، وعرض تفاعلي للتفقّد يجرّبه الزائر، و«لمن نزلاً» و«كيف تبدأ» والأسئلة الشائعة
- «حول التطبيق»: مزايا النظام بالتفصيل، وتبويبات بما يقدّمه لكل دور: الأستاذ والمشرف ومدير المعهد ووليّ الأمر والطالب
- «تواصل معنا»: استمارة تصل إلى «رسائل التواصل» في اللوحة عند المشرف الأعلى والمبرمج، وقنوات مباشرة مع زرّ نسخ، والأسئلة الشائعة كلها
- الموقع مهيّأ لمحرّكات البحث: خريطة الموقع وبطاقات المشاركة والبيانات المنظّمة، وتحويل www إلى nuzuln.com، واللوحة وصفحات الدخول خارج نتائج البحث
- التفقّد: كشف الحلقة يعرض اسم الطالب وكنيته، والاسم الثلاثي لمن تشابها في الحلقة، وتجتمع أيقونات التسميع والنقاط والملاحظة والملف في قائمة «إجراءات» حين لا تسعها البطاقة، في تطبيق الأستاذ وبرنامج الإدارة
- تحديثات أمنية لمكتبتي Livewire وsymfony/mime

English:

- Site: the top bar is five separate pages instead of sections of the home page (Home, About the app, Contact us, Register your mosque, About the developer), with a side menu on phones
- Home: live numbers from the system, an attendance demo the visitor can try, who Nuzuln is for, how to start, and frequently asked questions
- About the app: the features in detail, and tabs with what the system offers each role: teacher, supervisor, institute manager, guardian and student
- Contact us: a form that reaches "Contact messages" in the panel for the super admin and the developer, direct channels with a copy button, and every question
- The site is ready for search engines: a sitemap, share cards, structured data, www redirected to nuzuln.com, and the panel and sign-in pages kept out of search results
- Attendance: the roll shows the student's name and family name, the full three-part name only for students who share both in the circle, and the recitation, points, note and profile icons gather in one "Actions" menu when they do not fit, in the teacher app and the admin app
- Security updates to Livewire and symfony/mime

### 1.0.6 - build 17 - 2026-10-29

Commit `0465fbe` - apps: mobile, admin_desktop, admin_android, mobile_play

- الحديث الشريف بروايته «أعدَّ اللهُ له نُزُلاً من الجنّةِ» في الموقع واللوحة والتطبيقات
- الحديث يظهر كلمةً بعد كلمة ثم مصدره: في الموقع حين يبلغه القارئ، وفي رئيسيّة اللوحة والتطبيقات وعلى شاشة البدء
- شاشة البدء: الحديث محصور تحت الشعار ويُصغَّر ليتّسع، فلا يعلو الشعار مهما كبر خط الجهاز
- شريط سفلي واحد للتطبيقين: تسمية كل باب في سطر واحد تُصغَّر لتسع خانتها بدل أن تلتفّ («سجل الجلسات»)
- زرّا «فتح الجلسة وحفظ التفقّد» و«إقفال» بارتفاع واحد وتسمية في سطر واحد بأي حجم خط، وكذلك أزرار الجلسة في برنامج الإدارة
- بطاقة الطالب في التفقّد: إن لم يسع الاسمَ سطرٌ بجانب الأيقونات نزلت أيقونات التسميع والنقاط والملاحظة والملف تحته

English:

- The hadith in its narration "Allah prepares for him a place of hospitality (nuzulan) in Paradise" on the site, the panel and the apps
- The hadith appears word by word, then its source: on the site when the reader reaches it, and on the home pages of the panel and the apps and on the splash screen
- Splash screen: the hadith is confined under the logo and shrinks to fit, so it never rises over the logo however large the device font
- One bottom bar for both apps: each tab label stays on one line and shrinks to fit its slot instead of wrapping ("Session log")
- The "Open the session and save attendance" and "Lock" buttons share one height and keep their labels on one line at any font size, as do the session buttons in the admin app
- The student card in attendance: when the name does not fit on one line beside the icons, the recitation, points, note and profile icons move under it

### 1.0.5 - build 16 - 2026-10-26

Commit `9df3e68` - apps: mobile, admin_desktop, admin_android, mobile_play

- استمارة «سجّل مسجدك» في الموقع: زرّ الواجهة يفتح طلب تسجيل فيه اسم المسجد والمدير ورقم الواتساب والمحافظة والمنطقة والطلاب المستهدفون (ذكور أو إناث) والملاحظات
- «طلبات التسجيل» في اللوحة وبرنامج الإدارة للمشرف الأعلى والمبرمج: التواصل مع صاحب الطلب على واتساب، وتقييد حالته (جديد، تمّ التواصل، مقبول، معتذَر عنه)
- «النسخ الاحتياطية» للمبرمج في اللوحة وبرنامج الإدارة: تصدير قاعدة بيانات الخادم كاملةً وتنزيلها، مع تنزيل النسخ الليلية
- إلغاء النسخ الاحتياطي المحلي في برنامج الإدارة: النسخة المعتمدة هي نسخة الخادم

English:

- A "Register your mosque" form on the site: the home page button opens a registration request with the mosque name, the manager, a WhatsApp number, the governorate, the area, the students it serves (boys or girls) and notes
- "Registration requests" in the panel and the admin app, for the super admin and the developer: contact the requester on WhatsApp and record each request's status (new, contacted, accepted, declined)
- "Backups" for the developer in the panel and the admin app: export the whole server database and download it, along with the nightly backups
- The local backup in the admin app is removed: the backup that counts is the server's

### 1.0.4 - build 15 - 2026-10-26

Commit `2d82a7f` - apps: mobile, admin_desktop, admin_android, mobile_play

- تحديث مكتبة الإشعارات Firebase إلى أحدث إصدار (firebase_core 5.1 وfirebase_messaging 17)، مع إصلاحات في وصول الإشعارات في الخلفية وعند فتح التطبيق منها
- إصلاح بناء تطبيق الهاتف لأندرويد: تخطّي فحص lint قبل النسخة النهائية الذي تعذّر حلّ إحدى مكتباته

English:

- The Firebase notifications library is updated to its latest version (firebase_core 5.1, firebase_messaging 17), with fixes for notifications in the background and when opening the app from one
- Fixed the Android build of the mobile app: the pre-release lint pass, one of whose libraries could not be resolved, is skipped

### 1.0.3 - build 14 - 2026-10-26

Commit `4725cf8` - apps: mobile, admin_desktop, admin_android, mobile_play

- اختبارات الأجزاء تظهر للطالب وولي الأمر في شاشة المحفوظات، وفي برنامج الإدارة (قسم «الاختبارات» وملف الطالب) واللوحة
- مدير المعهد والمشرف يسجّلان اختبار الجزء من برنامج الإدارة واللوحة، والجزء الناجح يكسب نقاطاً بحسب «نقاط اختبار الجزء» في بيانات المعهد
- المحفوظات في استمارة الطالب بشريط الأجزاء في اللوحة وبرنامج الإدارة: الضغط على الجزء يحدّده، والسحب يحدّد سلسلة كاملة أو يلغيها
- الصفات الشخصية والمناهج العامة تصل برنامج الإدارة، فتظهر الصفات والمحفوظات في استمارة الطالب
- حالات الطالب ثلاث: نشط، مفصول، منسحب
- معرّف الطالب هو رقم اسم مستخدمه، وتاريخ التسجيل اليوم افتراضاً، والتاريخ الهجري يُحسب تلقائياً من الميلادي
- الصفحة الرئيسية والتفقّد والتقارير تعرض أستاذ الحلقة الحالي فقط
- شعار المعهد في الوضع الليلي يظهر بلون برونزي بلا خلفية بيضاء
- إصلاح خطأ 500 في صفحة الملف الشخصي لحسابات اسم المستخدم، وفي الصفحات التي تعرض طالباً حُفظ «منقطعاً» من برنامج الإدارة

English:

- Juz exams are shown to students and guardians in the memorization screen, and in the admin app (the Exams section and the student profile) and the panel
- The institute manager and the supervisor record juz exams from the admin app and the panel, and a passed juz earns points by the institute's "points per juz exam"
- Memorized juz are picked on the juz bar in the student form, in the panel and the admin app: a tap selects a juz, a drag selects or clears a whole run
- The shared personal traits and curricula reach the admin app, so the traits and the memorized section show in the student form
- Three student statuses: active, dismissed, withdrawn
- The student ID is the number in the student's username, the registration date defaults to today, and the Hijri date is computed from the Gregorian one
- The dashboard, attendance and reports show only the circle's current teacher
- The institute logo shows in bronze in the night theme, without a white plate
- Fixed a 500 error on the profile page for username accounts, and on pages showing a student saved as "left" from the admin app

### 1.0.2 - build 13 - 2026-10-24

Commit `a386c48` - apps: mobile, admin_desktop, admin_android, mobile_play

- رفع صور الطلاب والأساتذة من برنامج الإدارة على الهاتف وويندوز: بالكاميرا أو من المعرض، وتعديلها وحذفها
- إضافة شعار المعهد وحذفه من «بيانات المعهد»، فيظهر في رأس البرنامج والتقارير المطبوعة
- الصور والشعار تُحفظ وتُحذف دون اتصال، وتُرفع تلقائياً مع المزامنة حين تعود الشبكة
- الصور تُحفظ على الجهاز بعد عرضها أول مرة، فتظهر في التطبيقين والتقارير دون اتصال

English:

- Student and teacher photos from the admin app on phone and Windows: taken with the camera or picked from the gallery, then changed or removed
- Adding and removing the institute logo in "Institute details", shown in the app header and on printed reports
- Photos and the logo are saved and removed offline, and upload automatically with sync when the network returns
- Photos are kept on the device once seen, so they show in both apps and in reports offline

### 1.0.1 - build 12 - 2026-10-24

Commit `2077048` - apps: mobile, admin_desktop, admin_android, mobile_play

- تسميع الحديث والمتون في الجلسة من مناهج المعهد، والمتابعة من آخر موضع
- صلاحيات فردية لكل أستاذ من بطاقته: إجراء الاختبارات، وتسميع الحديث، وتسميع المتون
- حذف الحلقة من الموقع وبرنامج الإدارة، ويبقى سجلّها السابق محفوظاً
- إصلاح: الأستاذ الذي أُنهي إسناده كان يبقى ظاهراً بجانب الحلقة، وتبقى الحلقة في «حلقاتي» عنده
- نافذة إسناد الأستاذ لا تعرض المسنَدين إلى الحلقة من قبل

English:

- Hadith and Mutun recitation in the session from the institute's curricula, resuming from the last position
- Individual permissions on each teacher's card: conducting exams, Hadith recitation and Mutun recitation
- Deleting a circle from the website and the admin app, with its past record kept
- Fix: a teacher whose assignment ended still showed next to the circle, and the circle stayed in their "My circles"
- The assign-teacher dialog no longer lists teachers already assigned to the circle

### 1.0.0 - build 11 - 2026-10-22

Commit `e36f9d1` - apps: mobile_play

- أول إصدار نهائي، وأول نسخة على Google Play: بلا تحديث من داخل التطبيق ولا اختيار خادم، فـPlay يحدّثها

English:

- The first final release, and the first version on Google Play: no in-app updates and no server choice, since Play updates it

## البيتا (Beta)
<!-- beta-entries -->

### 1.0.0-beta.10 - build 10 - 2026-10-20

Commit `11d47ba` - apps: mobile, admin_android - admin_desktop: commit `843512b`

- شعار المعهد في التقارير والموقع بمستوى شعار نزلاً، وتقرير التفقّد بعمودَي التسميعات والنقاط ودقائقُ التأخّر في الملاحظة
- تصدير تقرير التفقّد من تطبيق الإدارة بشكل الموقع ومعلوماته (الشعاران والتاريخان والتسميعات والنقاط والحالة والملاحظات)
- صور الطلاب في التطبيقات كلها، والأيقونة الافتراضية حين لا صورة
- الوحدات كاملة: «12 دقيقة» و«15.3 نقطة»
- التسميع نوعان: حفظ وتلاوة، ولكلٍّ نقاطُ صفحته في بيانات المعهد
- الدوام المرتبط بأوقات الصلاة (بعد العشاء بربع ساعة ولمدة ساعة مثلاً) بمواقيت وزارة الأوقاف في دمشق، ودقائقُ التأخّر منه كل يوم
- استيراد المعاهد وتصديرها من Excel في الموقع، ونموذجٌ فارغ تملؤه المعاهد: ورقة للمعهد وأخرى للأساتذة وورقة لكل حلقة
- تسجيل طالب في الحلقة بالبحث بدل القائمة الطويلة، و«الأب متوفى» و«الأم متوفاة» في استمارة الطالب
- زر توليد كلمات المرور لكل من لم تصدر له في «بيانات الدخول»
- إزالة ألوان المعهد غير المستخدمة من تطبيق الإدارة، وإصلاح حفظٍ كان يمحو العنوان والاسم المختصر

English:

- The institute logo in reports and on the site at the same size as the Nuzuln logo, the attendance report with recitation and points columns, and the minutes late in the note
- Exporting the attendance report from the admin app in the site's layout and details (both logos, both dates, recitations, points, status and notes)
- Student photos in every app, with a default icon when there is no photo
- Units in full: "12 minutes" and "15.3 points"
- Two kinds of recitation, memorization and reading, each with its own points per page in the institute details
- Hours tied to prayer times (a quarter of an hour after Isha, for an hour, for example) by the Ministry of Awqaf times for Damascus, with the minutes late computed from them each day
- Importing and exporting institutes from Excel on the site, and a blank template for institutes to fill in: a sheet for the institute, one for the teachers and one per circle
- Enrolling a student in a circle by search instead of a long list, and "Father deceased" and "Mother deceased" in the student form
- A button that generates passwords for everyone who has none yet, in "Login details"
- Unused institute colors removed from the admin app, and a fix for a save that erased the address and the short name

### 1.0.0-beta.9 - build 9 - 2026-10-19

Commit `b37fcce` - apps: mobile, admin_android

- تطبيق الأستاذ بشريطٍ سفلي (الرئيسية · سجل الجلسات · الاختبارات · الإعلانات · المزيد) وتبويبُ «الاختبارات» لسبر الأجزاء وسجلِّه
- التفقّد: حاضر · غائب · متأخر فقط، وأيقوناتُ التسميع والنقاط والملاحظة والملف بجانب الاسم، ودقائقُ التأخّر ظاهرةٌ تُعدَّل بنقرة
- تصدير التقارير صورةً بجانب PDF في الموقع وبرنامج الإدارة
- الحلقات: تعديل الدوام والقاعة والطاقة بعد التفعيل، والتفعيل من نافذة الإضافة، والمستوى من قائمة، بلا لون
- الترتيب بالسحب والإفلات بدل حقل «ترتيب العرض» في الحلقات والدوامات والصفات والواصفات والمناهج
- صفحة «تفقّد الأساتذة»، والصفحةُ الرئيسية بحسب الدور (الأستاذ · وليّ الأمر · الطالب)
- فلترةٌ أوسع للطلاب: الصفة والمحفوظات (القرآن والحديث والمتون) والنقاط ونسبة الحضور
- الصفات العامّة يكتبها المشرف الأعلى ومشرف المعاهد، وصفاتُ المعهد مديرُه؛ بلا ألوان
- ملاحظةٌ واحدة الشكل في الموقع والتطبيقات، و«حول التطبيق» بهاتف المعهد وبريده
- الشعار المتحرّك في شاشة البدء، وسجلُّ التغييرات والأجهزة بالعربية
- إصلاح: القوائم كانت تُظهر أول خيار كأنه مختار، وانزياحُ آخر خانة في شبكة الصفات

English:

- The teacher app with a bottom bar (Home · Session log · Exams · Announcements · More) and an "Exams" tab for juz tests and their history
- Attendance: present · absent · late only, with recitation, points, note and profile icons next to the name, and the minutes late shown and edited with a tap
- Exporting reports as an image alongside PDF on the site and in the admin app
- Circles: the hours, room and capacity can be edited after activation, a circle can be activated from the add dialog, the level is picked from a list, and there is no color
- Drag-and-drop ordering instead of the "display order" field for circles, hours, traits, descriptors and curricula
- A "Teacher attendance" page, and a home page by role (teacher · guardian · student)
- Wider student filters: trait, memorization (Quran, Hadith and Mutun), points and attendance rate
- Shared traits are written by the super admin and the institutes supervisor, and an institute's own traits by its manager; no colors
- One note style across the site and the apps, and "About" with the institute's phone and email
- The animated logo on the splash screen, and the changelog and devices in Arabic
- Fix: lists showed the first option as if it were selected, and the last cell in the traits grid was shifted

### 1.0.0-beta.8 - build 8 - 2026-10-15

Commit `3ba80cc` - apps: mobile, admin_desktop, admin_android

- دمج تطبيقات الأستاذ ووليّ الأمر والطالب نهائياً في تطبيق «نزلاً» وحذف القديمة
- دور «مشرف معاهد» يشرف على معاهد محدّدة ويقارن بينها في «لوحة المعاهد»
- «الخصوصية» و«الشروط والأحكام» في «حول التطبيق» بدل تراخيص البرمجيات
- أيقونة جديدة للإعلانات: لوحة إعلانات بدل مكبّر الصوت
- «الصفحة الرئيسية» بدل «الداشبورد» و«لوحة المعلومات»، وبطاقة الحديث بعرض الصفحة
- إصلاح: القائمة الجانبية في الموقع على الهاتف كانت تغطي الشاشة ولا تختفي

English:

- The teacher, guardian and student apps are merged for good into the "Nuzuln" app, and the old ones are removed
- An "Institutes supervisor" role oversees chosen institutes and compares them on the "Institutes board"
- "Privacy" and "Terms and conditions" in "About" instead of the software licenses
- A new announcements icon: a notice board instead of the megaphone
- "Home page" instead of "Dashboard" and "Information board", and the hadith card at full page width
- Fix: the site's side menu on phones covered the screen and would not close

### 1.0.0-beta.7 - build 7 - 2026-10-14

Commit `0b5946c` - apps: mobile, admin_desktop, admin_android

- شريطٌ سفليّ لتطبيق الطالب (الرئيسية · حضوري · حفظي · سلوكي · المزيد) ورئيسيةٌ جديدة بالإحصاءات
- تطبيق وليّ الأمر على النمط نفسِه، مع اختيار الابن من رأس الشاشة
- صفحة الحفظ: شريطُ الأجزاء وتحته سجلُّ التسميع بدل النسب المئوية
- تأكيدٌ قبل تسجيل الخروج في كل التطبيقات
- برنامج الإدارة: الأساتذة والإعلانات والواصفات والصفات، وتبديلُ كلمة المرور من بيانات الدخول
- التفقّد يعرض حلقاتِ اليوم وحدها، وزرّ «التفقّد الاستدراكي» للبقية
- الهاتف: أعذار الغياب في الشريط السفلي، وسجلّ الجلسات داخل التفقّد، والسحبُ للتحديث
- المصطلحات: غياب بعذر · أوقات الدوام · الحلقات المفعّلة
- وصفُ الأجهزة المزامِنة وإحصاءاتُها للمطوّر
- مفتاحُ توقيعٍ دائم، وملفّاتُ أندرويد بثلث حجمها

English:

- A bottom bar for the student app (Home · My attendance · My memorization · My conduct · More) and a new home with statistics
- The guardian app in the same style, with the child chosen from the top of the screen
- The memorization page: the juz bar with the recitation log under it, instead of percentages
- A confirmation before signing out in every app
- The admin app: teachers, announcements, descriptors and traits, and changing a password from the login details
- Attendance shows only today's circles, with a "Late attendance" button for the rest
- Phone: absence excuses in the bottom bar, the session log inside attendance, and pull to refresh
- Terms: excused absence · hours · active circles
- A description of the syncing devices and their statistics, for the developer
- A permanent signing key, and Android files at a third of their size

### 1.0.0-beta.6 - build 6 - 2026-10-14

Commit `740f41c` - apps: mobile, admin_desktop, admin_android

- التحديث من داخل التطبيقات: شاشة «تحديثات التطبيقات» في اللوحة لنشر إصدار وسجل تغييراته، وتنزيله وتثبيته من داخل التطبيق على أندرويد وويندوز، اختيارياً أو إلزامياً.
- زر مزامنة صغير في الشريط العلوي على الهاتف يتغير شكله بحال المزامنة، بدل شريط المزامنة.
- حديث «من غدا إلى المسجد أو راح» في الصفحة الرئيسية لكل التطبيقات واللوحة، وعلى شاشة البدء ثانيتين.
- شريط الأجزاء الثلاثين في ملف الطالب وجدول الحلقة باللوحة، وفي ملف الطالب وتقدم الحفظ في التطبيقات.
- المكتبات بآخر إصداراتها، وSQLite مدمجة بلا إضافة قديمة.
- برنامج ويندوز يحمل مكتبات Visual C++ فيعمل دونها، وتخرج مع كل نسخة ورقة المتطلبات التشغيلية.
- إصلاح: أرقام مشرقية في شريط الأجزاء صارت لاتينية كبقية النظام.

English:

- In-app updates: an "App updates" screen in the panel publishes a version and its changelog, which is downloaded and installed from inside the app on Android and Windows, optionally or mandatorily.
- A small sync button in the phone's top bar whose look follows the sync state, instead of the sync bar.
- The hadith "Whoever goes to the mosque in the morning or the evening" on the home page of every app and the panel, and on the splash screen for two seconds.
- The bar of the thirty juz in the student profile and the circle table in the panel, and in the student profile and memorization progress in the apps.
- Libraries at their latest versions, and SQLite built in without an old plugin.
- The Windows program ships the Visual C++ libraries so it runs without them, and every version comes with a system requirements sheet.
- Fix: Eastern Arabic digits in the juz bar are now Latin like the rest of the system.

### 1.0.0-beta.5 - build 5 - 2026-10-14

Commit `979d10f` - apps: mobile, admin_desktop, admin_android

- اسم الأم بقسمين: اسم الأم وكنيتها، في الاستمارة باللوحة وبرنامج الإدارة.
- ضم معهد كامل من مصنف Excel وتصديره بالبنية نفسها (institute:import و institute:export)، والحسابات بلا كلمات مرور حتى تُصدَر.
- بحث عربي متسامح (أحمد = احمد، عبد الرحمن = عبدالرحمن) مرتب بالأقرب، وتصفية الطلاب بمعلوماتهم: الأب متوفى، السكن، العنوان، الصف، المواليد، الأجزاء المحفوظة، بلا حلقة — في اللوحة وبرنامج الإدارة.
- مخططات الحضور تفاعلية ومتحركة في الصفحة الرئيسية والإحصائيات وملف الطالب.
- الجانب السلوكي (ملاحظات التفقد والصفات ونقاط السلوك) لولي الأمر والطالب والأستاذ، وملف طالب أوفى عند الأستاذ: العمر والصف والأهل والوضع الصحي والمحفوظات.
- المظهر في كل التطبيقات: وضع فاتح أو داكن أو تلقائي، وحجم الخط.
- إصلاح: أزرار الحذف والتنبيهات في الوضع الفاتح كانت تمتلئ لوناً واحداً فتختفي كتابتها.
- إصلاح: رقم هاتف مشترك (توأمان، أستاذ هو ولي أمر) كان يُسقط تسجيل صاحبه.

English:

- The mother's name in two parts, her name and her family name, in the form in the panel and the admin app.
- Importing a whole institute from an Excel workbook and exporting it in the same structure (institute:import and institute:export), with accounts left without passwords until they are issued.
- Forgiving Arabic search (أحمد = احمد, عبد الرحمن = عبدالرحمن) sorted by the closest match, and filtering students by their details: father deceased, housing, address, grade, year of birth, memorized juz, no circle — in the panel and the admin app.
- Interactive, animated attendance charts on the home page, in statistics and in the student profile.
- The conduct side (attendance notes, traits and conduct points) for the guardian, the student and the teacher, and a fuller student profile for the teacher: age, grade, family, health and memorization.
- Appearance in every app: light, dark or automatic, and the text size.
- Fix: delete buttons and alerts in the light theme were filled with a single color, hiding their text.
- Fix: a shared phone number (twins, a teacher who is also a guardian) dropped its owner's registration.

### 1.0.0-beta.4 - build 4 - 2026-10-11

Commit `0e366d9` - apps: mobile, admin_desktop, admin_android

- تطبيق «نزلاً» واحد للهاتف يجمع الأستاذ وولي الأمر والطالب، ويُحسم سطحه من دور الحساب عند الدخول.
- صفحتا «حول التطبيق» (مع الدعم الفني والتقني) و«حول المطوِّر» Time of Code في تطبيق الهاتف وبرنامج الإدارة والموقع.
- معرّفا أندرويد الجديدان: com.timeofcode.nuzuln وcom.timeofcode.nuzuln.admin.
- إصلاح: الصفحة الرئيسية للموقع تتمرّر من جديد.

English:

- One "Nuzuln" phone app for the teacher, the guardian and the student, its interface decided by the account's role at sign-in.
- "About the app" (with technical support) and "About the developer" Time of Code pages in the phone app, the admin app and the site.
- The new Android IDs: com.timeofcode.nuzuln and com.timeofcode.nuzuln.admin.
- Fix: the site's home page scrolls again.

### 1.0.0-beta.3 - build 3 - 2026-10-10

Commit `bd7ebdc` - apps: teacher, admin_desktop, admin_android, guardian, student

- تطبيق الإدارة على الهاتف لأول مرة («نزلاً · الإدارة» لأندرويد): البرنامج نفسه بواجهة الهاتف وشريط سفلي (الرئيسية، التفقّد، الطلاب، الحلقات، المزيد) وعدّاد الأعذار المعلّقة.
- شاشات الإدارة كلها تتكيّف مع عرض الهاتف: كشف التفقّد بالحالات الأربع بعرض الشاشة، وقوائم بسطرين مع قائمة أفعال، واستمارات بعمود واحد، وزر رجوع أندرويد يغلق الشاشة المفتوحة أولاً.
- تقدّم الأجزاء من الآيات المسمَّعة، ودرجة نجاح السبر.
- اسم الأب الكامل مشتقّ، وربط الإخوة بوليّي الأمر نفسيهما في استمارة التسجيل (اللوحة وبرنامج الإدارة).
- ورقة الطباعة تمتد على صفحات A4.
- إعلانات لأولياء الأمور والأساتذة، وجمهور لكل إعلان (طلاب، أولياء أمور، أساتذة).
- أسماء التطبيقات على الهاتف باسم قارئها، وقوائم مرقّمة وأشرطة تمرير بألوان الهوية.
- إصلاحات: شاشة المعاهد في برنامج الإدارة، وزرّا تعديل الإعلان وإلغاء نشره، وكلمة مرور تتعذّر قراءتها لم تعد تُسقط الشاشة.

English:

- The admin app on phones for the first time ("Nuzuln · Admin" for Android): the same program with a phone interface, a bottom bar (Home, Attendance, Students, Circles, More) and a counter of pending excuses.
- Every admin screen adapts to phone width: the attendance sheet with its four states at screen width, two-line lists with an actions menu, single-column forms, and the Android back button closes the open screen first.
- Juz progress from the recited verses, and a pass mark for juz tests.
- The father's full name is derived, and siblings are linked to the same guardians in the registration form (panel and admin app).
- The print sheet spans A4 pages.
- Announcements for guardians and teachers, with an audience for each announcement (students, guardians, teachers).
- App names on the phone named after their reader, numbered lists, and scrollbars in the brand colors.
- Fixes: the institutes screen in the admin app, the edit and unpublish buttons on an announcement, and an unreadable password no longer brings the screen down.

### 1.0.0-beta.2 - build 2 - 2026-10-09

Commit `569381f` - apps: teacher, admin_desktop, guardian, student

- الهوية البصرية الجديدة نزلاً v3 في التطبيقات الأربعة: سمة فاتحة وليلية تتبع الجهاز، والخطوط والأيقونات والشعار والنقش الجديدة.
- أيقونة التطبيق وشاشة البدء الأصلية وأيقونة ويندوز من الهوية الجديدة (الشعار في المنتصف).
- القائمة الجانبية في برنامج المكتب تُطوى إلى شريط أيقونات وتُوسَّع بزر، ويُحفظ اختيار المشرف، وتُطوى تلقائيا دون 1024 بكسل.
- شارات الحالات والتنبيهات بأزواج الألوان الثابتة (حاضر، متأخر، غائب بعذر، غائب)، وحالات فارغة وخطأ ودون اتصال أوضح.
- شاشة الدخول على أرضية الليل المنقوشة، والتواريخ بأسماء الأشهر السورية، والأرقام لاتينية في كل مكان.
- تقارير PDF من برنامج المكتب على الورق الرسمي الجديد (الشعار، خط نحاسي، تذييل).
- ألوان المعهد لم تعد تصبغ التطبيقات: لوحة نزلاً ثابتة بتباين مضمون.

English:

- The new Nuzuln v3 identity in all four apps: light and night themes that follow the device, with the new fonts, icons, logo and pattern.
- The app icon, the native splash screen and the Windows icon from the new identity (the logo in the middle).
- The side menu in the desktop program folds into an icon bar and expands with a button, remembers the supervisor's choice, and folds by itself below 1024 pixels.
- Status badges and alerts in fixed color pairs (present, late, excused absence, absent), and clearer empty, error and offline states.
- The sign-in screen on the patterned night ground, dates with the Syrian month names, and Latin digits everywhere.
- PDF reports from the desktop program on the new official letterhead (logo, copper rule, footer).
- Institute colors no longer tint the apps: a fixed Nuzuln palette with guaranteed contrast.

### 1.0.0-beta.1 - build 1 - 2026-10-07

Commit `a97beee` - apps: teacher, admin_desktop, guardian, student

- أولُ نسخةٍ تُصدَّر للتطبيقات الأربعة معاً: الأستاذ وولي الأمر والطالب (أندرويد) والديسكتوب (ويندوز).
- الهويةُ الجديدة «نزلاً» (nuzuln.com): الاسم والشعار والأيقونات وشاشةُ البدء في كل التطبيقات.
- اختيارُ الخادم بثلاث نقراتٍ على شعار شاشة البدء: الخادمُ الرئيسي nuzuln.com أو خادمٌ محلّي على حاسوبٍ في الشبكة نفسها أو نقطةِ اتصالٍ منه.
- الأستاذ والديسكتوب يعملان بلا شبكة ويتزامنان حين تعود، وولي الأمر والطالب يقرآن من الخادم.
- إشعاراتُ ولي الأمر عبر Firebase.

English:

- The first export of all four apps together: teacher, guardian and student (Android) and the desktop program (Windows).
- The new "Nuzuln" identity (nuzuln.com): the name, logo, icons and splash screen in every app.
- Choosing the server with three taps on the splash logo: the main server nuzuln.com, or a local server on a computer on the same network or on its hotspot.
- The teacher and desktop apps work offline and sync when the network returns, and the guardian and student apps read from the server.
- Guardian notifications through Firebase.

