{{--
    الرئيسية (nuzuln.com): الواجهةُ ثم أرقامُ النظام الحيّة، ومختصرُ المزايا، وعرضٌ تفاعليّ للتفقّد يجرّبه الزائر،
    و«لمن نزلاً»، و«كيف تبدأ»، والأسئلةُ الشائعة، والحديث. والتفصيلُ في «حول التطبيق».
--}}
@php
    use App\Support\PublicSite;
    use App\Support\PublicStats;

    $faqs = collect(config('faq'))->where('home', true)->values()->all();

    $features = [
        ['icon' => 'clipboard-document-check', 'title' => 'الحضور بنقرة', 'text' => 'حاضر، متأخّر، غائب بعذر، غائب: نقرةٌ واحدة لكل طالب، ودقائقُ التأخّر تُحسب وحدها من بداية الدوام.'],
        ['icon' => 'book-open-text', 'title' => 'التسميع والمراجعة', 'text' => 'المقطعُ من السورة والآية، وعددُ الأخطاء والتقدير، وما يُعاد يعود تلقائيّاً في الجلسة التالية.'],
        ['icon' => 'star', 'title' => 'نقاطٌ تحفّز الطلاب', 'text' => 'نقاطٌ من الحفظ والحضور وما يمنحه الأستاذ، وترتيبٌ للطلاب والحلقات يوماً بيوم وتراكميّاً.'],
        ['icon' => 'arrow-path', 'title' => 'يعمل دون اتصال', 'text' => 'يتفقّد الأستاذُ ويسمّع في المسجد بلا شبكة، ويتزامن كلُّ شيءٍ وحده حين يعود الاتصال.'],
        ['icon' => 'users', 'title' => 'وليُّ الأمر في الصورة', 'text' => 'يرى حضورَ ابنه وحفظَه ونقاطَه من هاتفه، ويقدّم عذرَ الغياب فيراجعه المشرف.'],
        ['icon' => 'chart-bar', 'title' => 'تقاريرُ للمشرف', 'text' => 'نسبُ الحضور والأجزاءُ المحفوظة لكل حلقة، وترتيبٌ ونقاط، وتقاريرُ تُطبع أو تُحفظ PDF.'],
    ];

    $audiences = [
        ['icon' => 'academic-cap', 'title' => 'للأستاذ', 'text' => 'يتفقّد حلقته ويسجّل التسميع من هاتفه في دقائق، ويرى ما على كل طالبٍ في الجلسة القادمة.'],
        ['icon' => 'building-library', 'title' => 'للمشرف ومدير المعهد', 'text' => 'يتابع الحلقات كلَّها من لوحةٍ واحدة: الحضورُ والحفظُ والأعذارُ والتقاريرُ وتفقّدُ الأساتذة.'],
        ['icon' => 'user-group', 'title' => 'لوليّ الأمر', 'text' => 'يطمئنّ على ابنه في كل جلسة: حضورُه وحفظُه وسلوكُه ونقاطُه، دون أن يسأل الأستاذ.'],
        ['icon' => 'sparkles', 'title' => 'للطالب', 'text' => 'يرى إنجازَه بعينه: أجزاءَه المحفوظة ونقاطَه وترتيبَه بين زملائه، فيتشجّع على المزيد.'],
    ];

    $students = [
        ['name' => 'عبدالرحمن', 'detail' => 'الجزء 18 · سورة الملك', 'status' => 'present'],
        ['name' => 'يوسف', 'detail' => 'الجزء 29 · سورة نوح', 'status' => 'present'],
        ['name' => 'أنس', 'detail' => 'الجزء 30 · سورة النبأ', 'status' => 'late'],
        ['name' => 'حمزة', 'detail' => 'الجزء 27 · سورة الرحمن', 'status' => 'excused'],
        ['name' => 'عمر', 'detail' => 'الجزء 26 · سورة ق', 'status' => 'present'],
    ];

    $statuses = ['present' => 'حاضر', 'late' => 'متأخّر', 'excused' => 'بعذر', 'absent' => 'غائب'];
    $stats = PublicStats::worthShowing() ? PublicStats::get() : [];
@endphp

<x-layouts::site
    description="نظامٌ لإدارة حلقات تحفيظ القرآن في المساجد والمعاهد: الحضور والتسميع والنقاط والتقارير للأستاذ والمشرف ووليّ الأمر، على الجوال والحاسوب حتى دون اتصال."
    :schema="[PublicSite::softwareApplication(), PublicSite::faqPage($faqs)]"
>
    {{-- الواجهة: أرضيةُ night بنقشٍ يتحرّك ببطء، والعلامةُ تتوهّج وحولها بطاقاتٌ صغيرة مما يجري في الحلقة. --}}
    <section class="site-hero nz-pattern-night py-14 text-star sm:py-20 lg:py-24" aria-labelledby="hero-title">
        <div class="nz-container grid items-center gap-12 lg:grid-cols-[1.15fr_.85fr]">
            <div data-reveal>
                <span class="nz-tag" style="background: var(--night-line); color: var(--bronze)">لحلقات المساجد والمعاهد في سوريا</span>
                <h1 id="hero-title" class="font-display my-5 text-balance text-[38px] leading-[1.25] font-bold sm:text-5xl lg:text-[58px]">
                    كلّ ما تحتاجه حلقتك، <span class="site-hero__accent">من الحضور إلى الإجازة</span>
                </h1>
                <p class="mb-8 max-w-[34em] text-[17px] leading-[1.95] text-[#D9E2DD] sm:text-[19px]">
                    نزلاً يجمع كلّ ما تحتاجه حلقتك في نظامٍ واحد لإدارة حلقات تحفيظ القرآن الكريم، من تفقّد الحضور إلى الختم ونيل الإجازة: يسجّل الأستاذ الحضور والتسميع بنقرةٍ لكل طالب، ويتابع المشرف الحلقات كلَّها من لوحةٍ واحدة، ويطمئنّ وليّ الأمر على حفظ ابنه، على الجوال والحاسوب، حتى دون اتصال.
                </p>
                <div class="flex flex-wrap gap-3">
                    <a href="{{ route('signup') }}" class="nz-btn site-btn-glow" style="background: var(--bronze); color: var(--night)" data-test="hero-signup">
                        أنشئ معهدك مجاناً
                        <flux:icon icon="arrow-left" variant="mini" class="size-5" />
                    </a>
                    <a href="{{ route('about') }}" class="nz-btn site-btn-ghost">تعرّف على النظام</a>
                </div>
                <ul class="mt-8 flex flex-wrap gap-x-6 gap-y-2 text-sm text-[#C9D6CF]">
                    @foreach (['يعمل دون اتصال', 'عربيٌّ بالكامل', 'للهاتف والحاسوب'] as $point)
                        <li class="flex items-center gap-2"><flux:icon icon="check-circle" variant="mini" class="size-5 text-bronze" />{{ $point }}</li>
                    @endforeach
                </ul>
            </div>

            <div class="relative grid place-items-center py-6" data-reveal style="--reveal-delay: 150ms" aria-hidden="true">
                <div class="site-mark">
                    <img src="/brand/logos/nuzuln-mark.svg" alt="شعار نزلاً: مسجدٌ بهلالٍ ونجمتين" class="w-[min(190px,48vw)] lg:w-[min(300px,70%)]" width="300" height="427" fetchpriority="high">
                </div>
                <div class="site-chip site-chip--a"><span class="nz-badge nz-badge--present"><flux:icon icon="check" variant="micro" />حاضر</span> عبدالرحمن</div>
                <div class="site-chip site-chip--b"><flux:icon icon="book-open-text" variant="mini" class="size-4 text-bronze" /> سورة الملك 1–15 · ممتاز</div>
                <div class="site-chip site-chip--c"><flux:icon icon="arrow-path" variant="mini" class="size-4 text-bronze" /> تمّت المزامنة</div>
            </div>
        </div>
    </section>

    @if ($stats !== [])
        <section class="border-b border-line bg-raised py-10" aria-label="نزلاً بالأرقام" data-test="public-stats">
            <dl class="nz-container grid grid-cols-2 gap-6 text-center lg:grid-cols-4">
                @foreach ($stats as $stat)
                    <div data-reveal style="--reveal-delay: {{ $loop->index * 90 }}ms">
                        <dd class="site-stat latin-numerals" data-count-to="{{ $stat['value'] }}">{{ number_format($stat['value']) }}</dd>
                        <dt class="mt-1 text-muted">{{ $stat['label'] }}</dt>
                    </div>
                @endforeach
            </dl>
        </section>
    @endif

    <section class="py-16 sm:py-20 lg:py-24" aria-labelledby="features-title">
        <div class="nz-container">
            <x-site.section-heading eyebrow="المزايا" id="features-title" title="صُمّم لما يجري فعلاً في الحلقة" lead="من أول نقرةٍ في التفقّد إلى تقرير آخر الشهر: كلُّ ما يحتاجه الأستاذ والمشرف ووليّ الأمر في نظامٍ واحد يتكلّم العربية كما تُتكلّم." />

            <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($features as $feature)
                    <x-site.feature :icon="$feature['icon']" :title="$feature['title']" :delay="$loop->index * 70">{{ $feature['text'] }}</x-site.feature>
                @endforeach
            </div>

            <div class="mt-10 text-center" data-reveal>
                <a href="{{ route('about') }}#features" class="site-link inline-flex items-center gap-1 text-[17px]">
                    كلّ مزايا نزلاً بالتفصيل <flux:icon icon="arrow-left" variant="mini" class="size-5" />
                </a>
            </div>
        </div>
    </section>

    {{-- جرّب بنفسك: صفوفُ تفقّدٍ تُنقر كما في التطبيق، وبطاقةُ طالبٍ يمتلئ شريطُ أجزائه. بياناتٌ توضيحية لا طلابٌ حقيقيون. --}}
    <section class="nz-pattern-soft py-16 sm:py-20 lg:py-24" aria-labelledby="demo-title">
        <div class="nz-container grid items-start gap-10 lg:grid-cols-[1.1fr_.9fr] lg:gap-14">
            <div>
                <x-site.section-heading eyebrow="جرّب بنفسك" id="demo-title" title="تفقّد حلقةٍ كاملة في أقلّ من دقيقة" lead="هكذا يرى الأستاذ حلقته في التطبيق. اختر حالة كل طالب، وراقب الملخّص يتغيّر معك." class="mb-6!" />

                <div class="site-card overflow-hidden p-0" data-attendance-demo data-reveal>
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-4 py-3">
                        <div>
                            <div class="font-semibold">حلقة أبيّ بن كعب</div>
                            <div class="text-xs text-muted">جلسة اليوم · دوام العصر</div>
                        </div>
                        <div class="flex flex-wrap gap-1.5 text-xs" aria-live="polite" data-attendance-summary>
                            @foreach ($statuses as $key => $label)
                                <span class="nz-badge nz-badge--{{ $key }}">{{ $label }} <span class="latin-numerals font-bold" data-count-of="{{ $key }}">{{ collect($students)->where('status', $key)->count() }}</span></span>
                            @endforeach
                        </div>
                    </div>
                    @foreach ($students as $student)
                        <div class="nz-row" data-attendance-row>
                            <div class="nz-row__who">
                                <div class="nz-row__name">{{ $student['name'] }}</div>
                                <div class="nz-row__detail">{{ $student['detail'] }}</div>
                            </div>
                            <div class="nz-segs" role="radiogroup" aria-label="حالة {{ $student['name'] }}">
                                @foreach ($statuses as $key => $label)
                                    <button type="button" role="radio" class="nz-seg nz-seg--{{ $key }}" data-status="{{ $key }}" aria-checked="{{ $student['status'] === $key ? 'true' : 'false' }}" tabindex="{{ $student['status'] === $key ? '0' : '-1' }}">{{ $label }}</button>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="grid gap-6 lg:pt-28">
                <article class="nz nz-card site-card-float" aria-label="مثال على بطاقة طالب" data-reveal style="--reveal-delay: 150ms">
                    <div class="nz-card__head">
                        <div class="nz-avatar" aria-hidden="true"><x-app-logo-icon :small="true" class="size-5 opacity-60" alt="نزلاً" /></div>
                        <div class="nz-card__who">
                            <div class="nz-card__name">عبدالرحمن</div>
                            <div class="nz-card__meta">حلقة أبيّ بن كعب · حضر اليوم</div>
                        </div>
                        <span class="nz-badge nz-badge--present"><flux:icon icon="check" variant="micro" />حاضر</span>
                    </div>
                    <div class="nz-juz nz-juz--sm site-juz">
                        <div class="nz-juz__label"><b>محفوظ 12 من 30 جزءاً</b><span>يحفظ الآن: الجزء 18</span></div>
                        <div class="nz-juz__bar" role="img" aria-label="محفوظ 12 جزءاً من 30، والجزء الحالي 18">
                            @for ($juz = 1; $juz <= 30; $juz++)
                                <span class="nz-juz__seg {{ $juz >= 19 ? 'nz-juz__seg--done' : ($juz === 18 ? 'nz-juz__seg--current' : '') }}" style="--i: {{ 30 - $juz }}"></span>
                            @endfor
                        </div>
                    </div>
                    <div class="nz-card__task"><span>التسميع القادم</span>سورة الملك 1–15</div>
                </article>
                <p class="text-muted leading-[1.9]" data-reveal style="--reveal-delay: 250ms">
                    ثلاثون خطّاً بزاوية الشعار تختصر رحلة الطالب مع القرآن: ما حُفظ، وما يُحفظ الآن، وما بقي حتى الختم والإجازة. يراها الأستاذ ووليّ الأمر والطالب نفسه.
                </p>
            </div>
        </div>
    </section>

    <section class="py-16 sm:py-20 lg:py-24" aria-labelledby="audiences-title">
        <div class="nz-container">
            <x-site.section-heading eyebrow="لمن نزلاً؟" id="audiences-title" title="لكلّ من في الحلقة نصيبٌ منه" lead="دخولٌ واحد، ولكلٍّ شاشاتُه بحسب دوره: الأستاذ والمشرف ومدير المعهد ووليّ الأمر والطالب." :center="true" />

            <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($audiences as $audience)
                    <x-site.feature :icon="$audience['icon']" :title="$audience['title']" :delay="$loop->index * 80">{{ $audience['text'] }}</x-site.feature>
                @endforeach
            </div>

            <div class="mt-10 text-center" data-reveal>
                <a href="{{ route('about') }}#audiences" class="site-link inline-flex items-center gap-1 text-[17px]">
                    ماذا يقدّم نزلاً لكلّ واحدٍ منهم <flux:icon icon="arrow-left" variant="mini" class="size-5" />
                </a>
            </div>
        </div>
    </section>

    <section class="nz-pattern-soft py-16 sm:py-20 lg:py-24" aria-labelledby="steps-title">
        <div class="nz-container grid items-start gap-10 lg:grid-cols-[.9fr_1.1fr] lg:gap-16">
            <div class="lg:sticky lg:top-28">
                <x-site.section-heading eyebrow="كيف تبدأ؟" id="steps-title" title="من الطلب إلى أول تفقّد، في أربع خطوات" lead="لا تحتاج إلى خبرةٍ تقنية: نرافقك من أول رسالةٍ حتى يعمل معهدك كاملاً على النظام." class="mb-6!" />
                <a href="{{ route('signup') }}" class="nz-btn nz-btn--primary" data-reveal>أنشئ معهدك الآن</a>
                <p class="mt-3 text-sm text-muted">أو <a href="{{ route('mosque-registration.create') }}" class="font-semibold text-primary underline-offset-4 hover:underline">دعنا نجهّزه عنك</a>.</p>
            </div>
            <x-site.steps :steps="config('site.steps')" />
        </div>
    </section>

    <section class="py-16 sm:py-20 lg:py-24" aria-labelledby="faq-title">
        <div class="nz-container max-w-[880px]">
            <x-site.section-heading eyebrow="الأسئلة الشائعة" id="faq-title" title="أسئلةٌ تصلنا كثيراً" :center="true" />
            <x-site.faq :items="$faqs" />
            <p class="mt-8 text-center text-muted" data-reveal>
                لم تجد جوابك؟ <a href="{{ route('contact') }}" class="site-link">اسألنا مباشرةً</a> أو اقرأ <a href="{{ route('contact') }}#faq" class="site-link">كلّ الأسئلة</a>.
            </p>
        </div>
    </section>

    <section class="pb-16 sm:pb-20" aria-label="حديث">
        <div class="nz-container">
            <x-hadith />
        </div>
    </section>

    <x-slot:closing>
        <section class="pt-14 pb-4 text-star sm:pt-16" aria-labelledby="cta-title">
            <div class="nz-container flex flex-wrap items-center justify-between gap-6" data-reveal>
                <div>
                    <h2 id="cta-title" class="font-display text-[26px] leading-[1.4] font-bold sm:text-[32px]">جاهزٌ لتنظيم حلقاتك؟</h2>
                    <p class="mt-2 text-[#D9E2DD]">مجاناً وفي دقيقتين: أنشئ معهدك وابدأ بإضافة حلقاتك اليوم.</p>
                </div>
                <div class="flex flex-wrap gap-3">
                    <a href="{{ route('signup') }}" class="nz-btn site-btn-glow" style="background: var(--bronze); color: var(--night)">أنشئ معهدك اليوم</a>
                    <a href="{{ route('contact') }}" class="nz-btn site-btn-ghost">تحدّث إلينا</a>
                </div>
            </div>
        </section>
    </x-slot:closing>
</x-layouts::site>
