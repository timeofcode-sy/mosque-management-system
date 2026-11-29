{{--
    ✅ م.12.2 — بطاقاتُ الطلاب ذات رمز QR: مقاسُ بطاقة الهوية (CR80: 85.6×54 ملم)، عشرٌ في كل صفحة A4 بخطوط قصٍّ
    خفيفة. ألوانُها ألوانُ المعهد (InstituteTheme)، وعليها شعارُه واسمُه، واسمُ الطالب وحلقتُه ورقمُ معرّفه، ورمزُه.
    والمقاساتُ style لا أدواتُ Tailwind: الطباعةُ بالملّيمتر، وبناءُ CSS قديمٌ قد يُسقط الأداة. ونظيرُها في التطبيق
    `StudentCardsDocument` بالتصميم نفسه.
--}}
@php
    $primary = $theme['primary'] ?? '#0F5132';
    $secondary = $theme['secondary'] ?? '#C9A227';
    $surface = $theme['surface'] ?? '#F7F3EA';
    $logo = $institute?->logo_path ? Storage::url($institute->logo_path) : null;
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>بطاقات الطلاب — {{ $institute?->name }}</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    @vite(['resources/css/app.css', 'resources/js/report-image.js'])

    <style>
        @page { size: A4 portrait; margin: 7mm 0; }

        html, body { height: auto; min-height: 100%; overflow: visible; }
        body { display: block; }

        .cards-page {
            width: 210mm;
            margin: 6mm auto;
            padding: 0 15mm;
            display: grid;
            grid-template-columns: repeat(2, 85.6mm);
            grid-auto-rows: 54mm;
            column-gap: 8.8mm;
            row-gap: 3mm;
            justify-content: center;
            box-sizing: border-box;
        }

        .card {
            position: relative;
            width: 85.6mm;
            height: 54mm;
            border-radius: 3mm;
            overflow: hidden;
            background: {{ $surface }};
            outline: 0.2mm dashed #c8c3b8;
            outline-offset: 0.6mm;
            break-inside: avoid;
            display: flex;
            flex-direction: column;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .card-band {
            position: relative;
            height: 15mm;
            background: {{ $primary }};
            display: flex;
            align-items: center;
            gap: 2.5mm;
            padding: 0 3.5mm;
            color: #fff;
        }

        .card-band::after {
            content: '';
            position: absolute;
            inset: 0;
            background: url('/brand/pattern/nuzuln-pattern-tile-night.svg') 0 0 / 22mm auto;
            opacity: 0.18;
            pointer-events: none;
        }

        .card-logo {
            position: relative;
            z-index: 1;
            width: 10.5mm;
            height: 10.5mm;
            border-radius: 2mm;
            background: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            overflow: hidden;
        }

        .card-logo img { max-width: 9mm; max-height: 9mm; object-fit: contain; }

        .card-institute { position: relative; z-index: 1; min-width: 0; line-height: 1.25; }
        .card-institute strong { display: block; font-size: 9.5pt; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .card-institute span { font-size: 6.5pt; opacity: 0.85; }

        .card-body {
            position: relative;
            flex: 1;
            display: flex;
            align-items: center;
            gap: 3mm;
            padding: 2.5mm 3.5mm 2mm;
        }

        .card-body::before {
            content: '';
            position: absolute;
            inset: 0;
            background: url('/brand/pattern/nuzuln-pattern-tile-mist.svg') 0 0 / 30mm auto;
            opacity: 0.55;
            pointer-events: none;
        }

        .card-student { position: relative; flex: 1; min-width: 0; }
        .card-student .label { font-size: 6pt; color: #6b675e; }
        .card-student .name {
            font-size: 12.5pt;
            font-weight: 700;
            color: {{ $primary }};
            line-height: 1.35;
            margin-top: 0.5mm;
        }
        .card-student .meta { margin-top: 1.6mm; font-size: 7pt; color: #3f3c35; line-height: 1.6; }
        .card-student .meta b { color: {{ $primary }}; font-weight: 600; }

        .card-qr {
            position: relative;
            flex-shrink: 0;
            text-align: center;
        }

        .card-qr .frame {
            width: 25mm;
            height: 25mm;
            padding: 1.4mm;
            border-radius: 2mm;
            background: #fff;
            border: 0.5mm solid {{ $secondary }};
            box-sizing: border-box;
        }

        .card-qr .frame svg { width: 100%; height: 100%; display: block; }
        .card-qr small { display: block; margin-top: 0.6mm; font-size: 5.5pt; color: #6b675e; }

        .card-foot {
            height: 4mm;
            background: {{ $secondary }};
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 3.5mm;
            font-size: 5.5pt;
            color: {{ $primary }};
        }

        @media print {
            * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            .no-print { display: none !important; }
            body { background: #fff !important; }
            .cards-page { margin: 0 auto; }
            .cards-page + .cards-page { break-before: page; }
        }
    </style>
</head>
<body class="bg-sunken font-sans text-ink">
    <div class="no-print sticky top-0 z-10 flex flex-wrap items-center justify-between gap-2 border-b border-line bg-raised px-4 py-3">
        <span class="text-sm text-muted">
            {{ $rows->count() }} بطاقة · اطبع على ورق مقوّى بلا هوامش إضافية (المقاس 100%)، ثم قُصّ على الخطوط المنقّطة.
        </span>
        <div class="flex flex-wrap gap-2">
            <button type="button" data-report-image="بطاقات الطلاب" class="nz-btn nz-btn--secondary nz-btn--sm">حفظ صورة</button>
            <button type="button" onclick="window.print()" class="nz-btn nz-btn--primary nz-btn--sm" data-test="print-cards">طباعة / حفظ PDF</button>
        </div>
    </div>

    @if ($rows->isEmpty())
        <p class="mx-auto mt-10 max-w-md rounded-lg border border-line bg-raised p-6 text-center text-sm text-muted">لا طلاب مطابقين.</p>
    @endif

    @foreach ($rows->chunk(10) as $page)
        <section class="cards-page">
            @foreach ($page as $row)
                @php($student = $row['student'])
                <article class="card" data-test="student-card">
                    <header class="card-band">
                        <div class="card-logo">
                            @if ($logo)
                                <img src="{{ $logo }}" alt="">
                            @else
                                <img src="/brand/logos/nuzuln-mark-small-night.svg" alt="">
                            @endif
                        </div>
                        <div class="card-institute">
                            <strong class="font-display">{{ $institute?->name }}</strong>
                            <span>بطاقةُ طالب · حلقاتُ تحفيظ القرآن الكريم</span>
                        </div>
                    </header>

                    <div class="card-body">
                        <div class="card-student">
                            <div class="label">اسم الطالب</div>
                            <div class="name font-display">{{ $student->full_name }}</div>
                            <div class="meta">
                                @if ($row['circle'])
                                    <div>الحلقة: <b>{{ $row['circle'] }}</b></div>
                                @endif
                                @if ($student->registration_no)
                                    <div>رقم المعرّف: <b class="latin-numerals" dir="ltr">{{ $student->registration_no }}</b></div>
                                @endif
                            </div>
                        </div>

                        <div class="card-qr">
                            <div class="frame">{!! App\Support\StudentQr::svg($student, 200, $primary) !!}</div>
                            <small>امسح للحضور</small>
                        </div>
                    </div>

                    <footer class="card-foot">
                        <span>﴿ وَقُل رَّبِّ زِدْنِي عِلْمًا ﴾</span>
                        <span dir="ltr">{{ config('nuzuln.domain') }}</span>
                    </footer>
                </article>
            @endforeach
        </section>
    @endforeach
</body>
</html>
