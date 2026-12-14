{{--
    ✅ م.12.2 — بطاقاتُ الطلاب على وجهين: مقاسُ بطاقة الهوية (CR80: 85.6×54 ملم)، عشرٌ في كل صفحة A4 بخطوط قصٍّ
    خفيفة. الوجهُ: شعارُ المعهد واسمُه، وصورةُ الطالب واسمُه وحلقتُه ورقمه وسنةُ تولّده، وشريطٌ سفليّ أطول قليلاً
    نحو الجسم. الظهرُ: شعارُ نزلاً ورمزُ QR والحديث. صفحةُ الظهر باتجاه LTR فينعكس العمودان: الطباعةُ على الوجهين
    بقلب الورقة على الحافة الطويلة تُطابق ظهرَ كل بطاقةٍ وجهَها. والمقاساتُ style لا أدواتُ Tailwind. ونظيرُها في
    التطبيق `StudentCardsDocument` بالتصميم نفسه.
--}}
@php
    $primary = $theme['primary'] ?? '#0F5132';
    $secondary = $theme['secondary'] ?? '#C9A227';
    $surface = $theme['surface'] ?? '#F7F3EA';
    $cardLogoPng = filled($institute?->card_logo_png_path)
        ? Illuminate\Support\Facades\Storage::url($institute->card_logo_png_path)
        : (filled($institute?->name) && trim($institute->name) === 'معهد عمر الفاروق'
            ? '/brand/logos/umar-farouq-square.png'
            : null);
    $logo = $cardLogoPng ?: App\Support\TrimmedLogo::url($institute?->logo_path);
@endphp
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>بطاقات الطلاب — {{ $institute?->name }}</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    @vite(['resources/css/app.css'])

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
            width: 11.5mm;
            height: 11.5mm;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            box-sizing: border-box;
        }

        .card-logo img { width: 11.5mm; height: 11.5mm; display: block; object-fit: contain; }

        .card-institute { position: relative; z-index: 1; min-width: 0; line-height: 1.25; }
        .card-institute strong { display: block; font-size: 9.5pt; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .card-institute span { font-size: 6.5pt; opacity: 0.85; }

        .card-body {
            position: relative;
            flex: 1;
            display: grid;
            grid-template-columns: 21mm minmax(0, 1fr);
            align-items: center;
            gap: 3mm;
            direction: rtl;
            padding: 2.2mm 3.5mm 2mm;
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

        .card-main { position: relative; flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 1.2mm; }

        .card-frame {
            /* فوق طبقة النقش `.card-body::before` (وهي معتمةٌ بنصف شفافية): بلا هذا تُرسم عليها فتبهت الصورة. */
            position: relative;
            z-index: 1;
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

        .card-facts {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 1.1mm 2mm;
            direction: rtl;
            text-align: right;
        }
        .card-facts > div { min-width: 0; }
        .card-facts span { display: block; font-size: 5.8pt; color: #6b675e; line-height: 1.3; }
        .card-facts b { display: block; font-size: 7.2pt; font-weight: 600; color: {{ $primary }}; line-height: 1.3; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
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
            height: 6.6mm;
            background: {{ $secondary }};
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 0 4mm;
            font-family: var(--font-quote);
            font-size: 7.5pt;
            color: {{ $primary }};
        }

        .card-foot span {
            min-width: 0;
            max-width: 100%;
            overflow: hidden;
            white-space: nowrap;
            text-align: center;
        }

        .card-foot i { width: 1mm; height: 1mm; transform: rotate(45deg); background: {{ $primary }}; opacity: 0.55; flex-shrink: 0; }

        .cards-page--back { direction: ltr; }

        .card--back {
            align-items: stretch;
            justify-content: flex-start;
            gap: 0;
            padding: 0;
            text-align: center;
        }

        .card--back .card-body {
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2mm;
            direction: rtl;
        }

        .back-qr {
            position: relative;
            width: 26mm;
            height: 26mm;
            padding: 1.1mm;
            border-radius: 2.5mm;
            background: #fff;
            border: 0.5mm solid {{ $secondary }};
            box-sizing: border-box;
        }

        .back-qr svg { width: 100%; height: 100%; display: block; }
        .back-qr-logo {
            position: absolute;
            inset: 50% auto auto 50%;
            width: 6.5mm;
            height: 6.5mm;
            transform: translate(-50%, -50%);
            padding: 0.7mm;
            border-radius: 1.2mm;
            background: #fff;
            box-sizing: border-box;
            box-shadow: 0 0 0 0.25mm {{ $secondary }};
        }
        .back-qr-logo img { width: 100%; height: 100%; object-fit: contain; }

        .back-hadith { display: none; }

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
            @if ($batches > 1)
                الدفعة {{ $batch }} من {{ $batches }} · {{ $rows->count() }} من {{ $total }} طالباً ·
            @else
                {{ $rows->count() }} بطاقة ·
            @endif
            على وجهين: اطبع بقلب الورقة على الحافة الطويلة، بلا هوامش إضافية (المقاس 100%)، ثم قُصّ على الخطوط المنقّطة.
        </span>
        <div class="flex flex-wrap items-center gap-2">
            <span class="text-xs text-muted" data-images-status></span>
            @if ($prevUrl)
                <a href="{{ $prevUrl }}" class="nz-btn nz-btn--secondary nz-btn--sm" data-test="cards-prev-batch">الدفعة السابقة</a>
            @endif
            @if ($nextUrl)
                <a href="{{ $nextUrl }}" class="nz-btn nz-btn--secondary nz-btn--sm" data-test="cards-next-batch">الدفعة التالية</a>
            @endif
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
                        <div class="card-frame">
                            @if ($student->photo_path)
                                <img src="{{ App\Support\CardPhoto::url($student->photo_path) }}" alt="" decoding="async" data-test="card-photo">
                            @else
                                <div class="no-photo"><svg viewBox="0 0 40 40" aria-hidden="true"><circle cx="20" cy="15" r="8"/><path d="M4 40c0-9 7-15 16-15s16 6 16 15z"/></svg></div>
                            @endif
                        </div>

                        <div class="card-main">
                            <div class="card-name" data-fit-name>{{ filled(trim((string) $student->full_name)) ? trim((string) $student->full_name) : '—' }}</div>
                            <div class="card-facts">
                                <div><span>الحلقة</span><b>{{ $row['circle'] ?: '—' }}</b></div>
                                <div><span>رقم الطالب</span><b class="latin-numerals" dir="ltr" data-test="card-registration-no">{{ filled($student->registration_no) ? $student->registration_no : '—' }}</b></div>
                                <div><span>{{ $row['phone_label'] }}</span><b class="latin-numerals" dir="ltr">{{ $row['phone'] ?: '—' }}</b></div>
                                <div><span>التولد</span><b class="latin-numerals" dir="ltr" data-test="card-birth-year">{{ $row['birth_year'] ?: '—' }}</b></div>
                            </div>
                        </div>
                    </div>

                    <footer class="card-foot">
                        <span data-fit-foot>قِيمَةُ الإِنْسَانِ مَا يُحْسِنُهُ ... أَكْثَرَ الإِنْسَانُ مِنْهُ أَوْ أَقَلّ</span>
                    </footer>
                </article>
            @endforeach
        </section>
        <section class="cards-page cards-page--back" dir="ltr">
            @foreach ($page as $row)
                @php($student = $row['student'])
                <article class="card card--back" dir="rtl" data-test="card-back">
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
                        <div class="back-qr">
                            {!! App\Support\StudentQr::svg($student, 220, $primary) !!}
                            <div class="back-qr-logo"><img src="/brand/logos/nuzuln-mark-small-night.svg" alt=""></div>
                        </div>
                    </div>
                    <footer class="card-foot">
                        <span class="font-quote" data-fit-foot data-test="card-hadith">مَنْ غَدَا إِلَى الْمَسْجِدِ أَوْ رَاحَ أَعَدَّ اللَّهُ لَهُ نُزُلًا مِنَ الْجَنَّةِ كُلَّمَا غَدَا أَوْ رَاحَ</span>
                    </footer>
                </article>
            @endforeach
        </section>
    @endforeach
    <script>
        // الاسمُ والبيتُ كاملَين في سطرٍ واحد: يصغر الخطُّ نصفَ نقطةٍ حتى يتّسع، ولا ينزل الاسمُ عن 8 ولا البيتُ عن 5.5.
        function fitText(selector, start, min) {
            for (const element of document.querySelectorAll(selector)) {
                let size = start;
                while (element.scrollWidth > element.clientWidth && size > min) {
                    size -= 0.5;
                    element.style.fontSize = size + 'pt';
                }
            }
        }

        document.fonts.ready.then(() => {
            fitText('[data-fit-name]', 13, 8);
            fitText('[data-fit-foot]', 7.5, 5.5);
        });

        // لا طباعةَ قبل أن تُحمَّل الصورُ وتُفكّ: الطباعةُ المبكرة تُخرج إطاراتٍ فارغةً أو تنهار على الدفعات الكبيرة.
        (() => {
            const button = document.querySelector('[data-test="print-cards"]');
            const status = document.querySelector('[data-images-status]');
            const images = [...document.images];
            let ready = 0;

            if (!button || images.length === 0) {
                return;
            }

            button.disabled = true;

            const finish = () => {
                button.disabled = false;
                status.textContent = '';
            };

            const timeout = setTimeout(finish, 30000);

            for (const image of images) {
                const loaded = image.complete
                    ? Promise.resolve()
                    : new Promise((resolve) => {
                        image.addEventListener('load', resolve, { once: true });
                        image.addEventListener('error', resolve, { once: true });
                    });

                loaded
                    .then(() => (image.decode ? image.decode().catch(() => {}) : null))
                    .then(() => {
                        ready++;
                        status.textContent = 'جارٍ تجهيز الصور… ' + ready + '/' + images.length;

                        if (ready === images.length) {
                            clearTimeout(timeout);
                            finish();
                        }
                    });
            }
        })();
    </script>
</body>
</html>
