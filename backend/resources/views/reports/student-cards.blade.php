{{--
    ✅ م.12.2 — بطاقاتُ الطلاب ذات رمز QR: مقاسُ بطاقة الهوية (CR80: 85.6×54 ملم)، عشرٌ في كل صفحة A4 بخطوط قصٍّ
    خفيفة. ألوانُها ألوانُ المعهد (InstituteTheme)، وعليها شعارُه (بلا هوامشه: TrimmedLogo) واسمُه. وفي الجسم صورةُ الطالب
    في إطارٍ كإطار رمزه، وبينهما حلقتُه ورقمُ معرّفه، واسمُه كاملاً تحتهما في سطرٍ واحد يصغر خطُّه للاسم الطويل.
    والمقاساتُ style لا أدواتُ Tailwind: الطباعةُ بالملّيمتر، وبناءُ CSS قديمٌ قد يُسقط الأداة. ونظيرُها في التطبيق
    `StudentCardsDocument` بالتصميم نفسه.
--}}
@php
    $primary = $theme['primary'] ?? '#0F5132';
    $secondary = $theme['secondary'] ?? '#C9A227';
    $surface = $theme['surface'] ?? '#F7F3EA';
    $logo = App\Support\TrimmedLogo::url($institute?->logo_path);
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
            height: 11.5mm;
            min-width: 11.5mm;
            max-width: 20mm;
            padding: 0.9mm;
            border-radius: 2mm;
            background: #fff;
            box-shadow: 0 0 0 0.35mm {{ $secondary }};
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            box-sizing: border-box;
        }

        .card-logo img { max-height: 9.7mm; max-width: 18.2mm; display: block; object-fit: contain; }

        .card-institute { position: relative; z-index: 1; min-width: 0; line-height: 1.25; }
        .card-institute strong { display: block; font-size: 9.5pt; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .card-institute span { font-size: 6.5pt; opacity: 0.85; }

        .card-body {
            position: relative;
            flex: 1;
            display: flex;
            flex-direction: column;
            justify-content: center;
            gap: 1.4mm;
            padding: 2.4mm 3.5mm 1.8mm;
            min-height: 0;
        }

        .card-body::before {
            content: '';
            position: absolute;
            inset: 0;
            background: url('/brand/pattern/nuzuln-pattern-tile-mist.svg') 0 0 / 30mm auto;
            opacity: 0.55;
            pointer-events: none;
        }

        .card-top { position: relative; display: flex; align-items: center; gap: 2.5mm; }

        .card-frame {
            width: 21mm;
            height: 21mm;
            flex-shrink: 0;
            padding: 1.2mm;
            border-radius: 2mm;
            background: #fff;
            border: 0.5mm solid {{ $secondary }};
            box-sizing: border-box;
        }

        .card-frame svg { width: 100%; height: 100%; display: block; }
        .card-frame img { width: 100%; height: 100%; display: block; object-fit: cover; border-radius: 1.1mm; }
        .card-frame .no-photo {
            width: 100%;
            height: 100%;
            border-radius: 1.1mm;
            overflow: hidden;
            background: color-mix(in srgb, {{ $primary }} 9%, #fff);
            display: flex;
            align-items: flex-end;
            justify-content: center;
        }
        .card-frame .no-photo svg { width: 78%; height: auto; fill: color-mix(in srgb, {{ $primary }} 38%, #fff); }

        .card-facts { flex: 1; min-width: 0; text-align: center; display: flex; flex-direction: column; gap: 1.3mm; }
        .card-facts span { display: block; font-size: 5.8pt; color: #6b675e; line-height: 1.3; }
        .card-facts b { display: block; font-size: 8pt; font-weight: 600; color: {{ $primary }}; line-height: 1.3; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .card-facts small { font-size: 5.5pt; color: #6b675e; }

        .card-name {
            position: relative;
            font-size: 13pt;
            font-weight: 700;
            line-height: 1.3;
            color: {{ $primary }};
            white-space: nowrap;
            overflow: hidden;
        }

        .card-foot {
            height: 4.8mm;
            background: {{ $secondary }};
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 5mm;
            font-family: var(--font-quote);
            font-size: 7.5pt;
            color: {{ $primary }};
        }

        .card-foot i { width: 1mm; height: 1mm; transform: rotate(45deg); background: {{ $primary }}; opacity: 0.55; }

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
                        <div class="card-top">
                            <div class="card-frame">
                                @if ($student->photo_path)
                                    <img src="{{ Storage::url($student->photo_path) }}" alt="" data-test="card-photo">
                                @else
                                    <div class="no-photo"><svg viewBox="0 0 40 40" aria-hidden="true"><circle cx="20" cy="15" r="8"/><path d="M4 40c0-9 7-15 16-15s16 6 16 15z"/></svg></div>
                                @endif
                            </div>

                            <div class="card-facts">
                                @if ($row['circle'])
                                    <div><span>الحلقة</span><b>{{ $row['circle'] }}</b></div>
                                @endif
                                @if ($student->registration_no)
                                    <div><span>رقم المعرّف</span><b class="latin-numerals" dir="ltr">{{ $student->registration_no }}</b></div>
                                @endif
                                <small>امسح الرمز للحضور ←</small>
                            </div>

                            <div class="card-frame">{!! App\Support\StudentQr::svg($student, 200, $primary) !!}</div>
                        </div>

                        <div class="card-name" data-fit-name>{{ $student->full_name }}</div>
                    </div>

                    <footer class="card-foot">
                        <span>تعلَّمْ فليس المرءُ يُولَدُ عالِماً</span>
                        <i></i>
                        <span>وما العلمُ إلا بالتعلُّمِ يُدرَكُ</span>
                    </footer>
                </article>
            @endforeach
        </section>
    @endforeach
    <script>
        // الاسمُ كاملاً في سطرٍ واحد: يصغر خطُّه نصفَ نقطةٍ حتى يتّسع، ولا ينزل عن 8.
        document.fonts.ready.then(() => {
            for (const name of document.querySelectorAll('[data-fit-name]')) {
                let size = 13;
                while (name.scrollWidth > name.clientWidth && size > 8) {
                    size -= 0.5;
                    name.style.fontSize = size + 'pt';
                }
            }
        });
    </script>
</body>
</html>
