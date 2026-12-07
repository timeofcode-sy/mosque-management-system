@props(['logoUrl' => null, 'cardLogoPngUrl' => null, 'cardLogoJpgUrl' => null])

{{--
    حقول نموذج المعهد — تشترك فيها شاشتان بنطاقين مختلفين: «بيانات المعهد» التي
    يحرّر بها مديرُ المعهد معهدَه، و«المعاهد» التي ينشئ بها المشرف الأعلى معهداً
    ويحرّر أيّها شاء. النموذج واحد، فلا يصحّ أن يتفرّع الحقلُ في إحداهما دون الأخرى.

    تعتمد على خصائص المكوّن المستدعي بأسمائها: name · short_name · phone · email ·
    address · is_active · logo · points · theme · attendance · sabr · students.
--}}
<div class="space-y-6">
    <flux:input wire:model="name" label="اسم المعهد" required autofocus />
    <flux:input wire:model="short_name" label="الاسم المختصر" description="يُستخدم في ترويسة التقارير الضيقة" />

    <div class="grid gap-6 sm:grid-cols-2">
        <flux:input wire:model="phone" label="الهاتف" />
        <flux:input wire:model="email" type="email" label="البريد الإلكتروني" />
    </div>

    <flux:input wire:model="address" label="العنوان" />

    <div class="grid gap-6 sm:grid-cols-3">
        <x-image-upload
            model="logo"
            label="الشعار العام"
            :existing-url="$logoUrl"
            size="h-24 w-48"
            fit="contain"
            hint="PNG أو JPG، حتى 2 ميغابايت"
        />
        <x-image-upload
            model="card_logo_png"
            label="شعار البطاقة PNG"
            :existing-url="$cardLogoPngUrl"
            size="h-24 w-24"
            fit="contain"
            hint="مربع وشفاف، 1:1، حتى 2 ميغابايت"
        />
        <x-image-upload
            model="card_logo_jpg"
            label="شعار البطاقة JPG"
            :existing-url="$cardLogoJpgUrl"
            size="h-24 w-24"
            fit="contain"
            hint="صورة مربعة، 1:1، حتى 2 ميغابايت"
        />
    </div>

    <flux:switch wire:model="is_active" label="المعهد فعّال" />

    <flux:separator text="التفقّد" />

    <flux:input
        wire:model="attendance.late_grace_minutes"
        type="number" min="0" max="240"
        label="فترة السماح · دقائق"
        description="دقائق التأخير تُحسب تلقائياً من بداية الدوام مطروحاً منها هذه الفترة. صفرٌ يعني احتساب التأخير من بداية الدوام تماماً."
        class="latin-numerals max-w-56"
        data-test="late-grace"
    />

    <flux:separator text="الطلاب" />

    <flux:select
        wire:model="students.default_gender"
        label="الجنس الافتراضي"
        description="تأتي به كلُّ استمارة طالبٍ جديد في اللوحة والتطبيق، ويبقى تغييرُه ممكناً فيها."
        class="max-w-56"
        data-test="default-gender"
    >
        @foreach (\App\Enums\Gender::options() as $value => $label)
            <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
        @endforeach
    </flux:select>

    <flux:separator text="سبر الأجزاء" />

    <flux:input
        wire:model="sabr.pass_mark"
        type="number" min="0" max="100"
        label="علامة النجاح · من 100"
        description="في نهاية تسميع كل جزء يسبر الأستاذ الطالب فيه بعلامة من 100، وينجح من بلغ هذه العلامة."
        class="latin-numerals max-w-56"
        data-test="sabr-pass-mark"
    />

    <flux:input
        wire:model="points.quran_exam_per_juz"
        type="number" step="0.5" min="0"
        label="نقاط سبر الجزء"
        description="تُضرب في علامة السبر: 90 من 100 تعطي تسعة أعشارها، ولا نقاط لمن لم ينجح. ويُحتسب آخرُ سبرٍ لكل جزء، مع نقاط القرآن."
        class="latin-numerals max-w-56"
        data-test="points-quran-exam"
    />

    <flux:separator text="النقاط" />

    <flux:input
        wire:model="points.teacher_daily_limit"
        type="number" step="1" min="0"
        label="حدّ الأستاذ اليومي من النقاط"
        description="مجموعُ ما يمنحه الأستاذ يدوياً في اليوم على طلابه جميعاً. الخصمُ خارج الحدّ، والإدارةُ بلا حدّ، وصفرٌ يعني بلا حدّ."
        class="latin-numerals max-w-56"
        data-test="points-teacher-daily-limit"
    />

    <flux:text size="sm" class="text-muted">
        نقاط القرآن للصفحة (خمسة عشر سطراً) بحسب نوع التسميع، وتُحتسب للأسطر الجديدة في كل نوعٍ دون المكرّر، ثم يضربها معامل التقدير.
    </flux:text>

    <div class="grid gap-6 sm:grid-cols-2">
        <flux:input
            wire:model="points.quran_hifz_per_page"
            type="number" step="0.5" min="0"
            label="القرآن · نقاط صفحة الحفظ"
            class="latin-numerals"
            data-test="points-quran-hifz"
        />
        <flux:input
            wire:model="points.quran_tilawah_per_page"
            type="number" step="0.5" min="0"
            label="القرآن · نقاط صفحة التلاوة"
            class="latin-numerals"
            data-test="points-quran-tilawah"
        />
    </div>

    <div class="grid gap-6 sm:grid-cols-2">
        <flux:input
            wire:model="points.hadith_per_item"
            type="number" step="0.5" min="0"
            label="الحديث · لكل حديث"
            class="latin-numerals"
            data-test="points-hadith"
        />
        <flux:input
            wire:model="points.mutun_per_bayt"
            type="number" step="0.5" min="0"
            label="المتون · لكل بيت"
            class="latin-numerals"
            data-test="points-mutun"
        />
    </div>

    <div>
        <flux:heading size="sm">نقاط الحضور</flux:heading>
        <div class="mt-3 grid gap-6 sm:grid-cols-4">
            @foreach (\App\Enums\AttendanceStatus::cases() as $status)
                <flux:input
                    wire:key="points-attendance-{{ $status->value }}"
                    wire:model="points.attendance.{{ $status->value }}"
                    type="number" step="0.5"
                    :label="$status->label()"
                    class="latin-numerals"
                    :data-test="'points-attendance-'.$status->value"
                />
            @endforeach
        </div>
    </div>

    <div>
        <flux:heading size="sm">معامل التقدير</flux:heading>
        <flux:text size="sm" class="mt-1 text-muted">نسبة مئوية تُضرب في نقاط التسميع.</flux:text>
        <div class="mt-3 grid gap-6 sm:grid-cols-3">
            @foreach (\App\Enums\RecitationGrade::cases() as $grade)
                <flux:input
                    wire:key="points-grade-{{ $grade->value }}"
                    wire:model="points.grade_multiplier.{{ $grade->value }}"
                    type="number" step="5" min="0" max="200"
                    :label="$grade->label().' %'"
                    class="latin-numerals"
                    :data-test="'points-grade-'.$grade->value"
                />
            @endforeach
        </div>
    </div>
</div>
