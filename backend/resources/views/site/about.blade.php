{{--
    حول التطبيق: ما هو نزلاً، وواجهاتُه الثلاث، ومزاياه بالتفصيل (#features)، ولمن هو (#audiences — تبويباتٌ
    تعمل بالأسهم، وبلا JS تظهر الأقسامُ كلُّها متتالية)، والأمانُ والخصوصية، ومطوِّرُه.
--}}
@php
    use App\Support\PublicSite;

    $features = [
        [
            'icon' => 'clipboard-document-check',
            'title' => 'تفقّدُ الحضور بضغطة',
            'text' => 'يفتح الأستاذ جلسة اليوم فيجد كشف حلقته، ويحدّد حالة كل طالبٍ بنقرةٍ واحدة. وحين يختار «متأخّر» تُحسب دقائق التأخّر وحدها من بداية الدوام، وتبقى قابلةً للتصحيح بيده.',
            'points' => ['أربع حالات: حاضر، متأخّر، غائب بعذر، غائب', 'إقفال الجلسة بعد التفقّد، وتصحيحها بصلاحية المشرف', 'تفقّد الأساتذة أنفسهم ومتابعة التزامهم'],
        ],
        [
            'icon' => 'book-open-text',
            'title' => 'التسميعُ والمحفوظات',
            'text' => 'يُسجَّل التسميع باختيار الجزء ثم السورة والآية، مع عدد الأخطاء والتقدير. وتُرسم أجزاء الطالب المحفوظة على خريطةٍ من ثلاثين خطّاً، فيُرى تقدّمه بنظرةٍ واحدة.',
            'points' => ['حفظٌ جديد ومراجعة لكلٍّ منهما سجلّه', 'ما يُعاد يعود تلقائيّاً في الجلسة التالية', 'سجلّ سبر الأجزاء ونتائجه'],
        ],
        [
            'icon' => 'star',
            'title' => 'نقاطٌ وترتيب',
            'text' => 'نقاطٌ تُحتسب من الحفظ والحضور، ونقاطٌ تشجيعيّة يمنحها الأستاذ لمن يستحقّها، وترتيبٌ للطلاب داخل الحلقة وللحلقات في الدوام، يوماً بيوم وتراكميّاً.',
            'points' => ['منافسةٌ صحّيّة تحفّز الطلاب', 'ترتيبٌ يوميّ وتراكميّ', 'ترتيب الدوام يُطبع ويُشارك'],
        ],
        [
            'icon' => 'arrow-path',
            'title' => 'يعمل دون اتصال',
            'text' => 'يتفقّد الأستاذ ويسمّع في المسجد وجهازه بلا شبكة، فيُحفظ كلّ شيءٍ على الجهاز في طابورٍ مرتّب، ثم يتزامن وحده حين يعود الاتصال، ويخبره شريطٌ في أعلى الشاشة بما بقي.',
            'points' => ['لا يضيع تفقّدٌ ولا تسميع', 'شاشات الإدارة في التطبيق تعمل دون اتصال كذلك', 'حلٌّ واضح لأيّ تعارضٍ بين جهازين'],
        ],
        [
            'icon' => 'envelope-open',
            'title' => 'أعذارُ الغياب',
            'text' => 'يقدّم وليّ الأمر عذر غياب ابنه من هاتفه، من تاريخٍ إلى تاريخ مع السبب، ويتابع حالته حتى يراجعه المشرف، فيصير الغياب «غائب بعذر» قبل أن يقع.',
            'points' => ['تقديمٌ ومتابعة من تطبيق وليّ الأمر', 'مراجعةٌ وقبولٌ أو رفض من المشرف', 'سجلٌّ كامل لكل الأعذار'],
        ],
        [
            'icon' => 'document-chart-bar',
            'title' => 'تقاريرُ وإحصائيات',
            'text' => 'لوحةٌ تعرض نسب الحضور ومنحناها، والأجزاء المحفوظة لكل حلقة، والغياب المتكرّر. وتقاريرُ يوميّة ونقاطٌ وترتيبٌ وملفّ طالبٍ كامل، تُطبع أو تُحفظ PDF أو صورة.',
            'points' => ['تقرير الحلقة اليوميّ', 'ملفّ الطالب بحضوره وحفظه ونقاطه', 'طباعةٌ من الجهاز حتى دون اتصال'],
        ],
        [
            'icon' => 'megaphone',
            'title' => 'الإعلاناتُ والتواصل',
            'text' => 'يكتب المعهد إعلاناته من اللوحة فتصل إلى تطبيق الطالب: موعد اختبار، أو عطلة، أو حفل تكريم.',
            'points' => ['إعلانٌ واحد يصل إلى الجميع', 'لكل معهدٍ إعلاناته', 'تظهر في التطبيق مع أوّل مزامنة'],
        ],
        [
            'icon' => 'building-office-2',
            'title' => 'إدارةُ المعهد كاملاً',
            'text' => 'الطلاب وتسجيلهم ونقلهم بين الحلقات، والدورات والدوامات، والمناهج، والمستخدمون وصلاحيّاتهم، وطباعة بطاقات الدخول، وبيانات المعهد وشعاره.',
            'points' => ['أكثر من معهدٍ في نظامٍ واحد', 'استيراد معهدٍ كامل من Excel', 'صلاحيّاتٌ دقيقة لكل دور'],
        ],
    ];

    $audiences = [
        'teacher' => [
            'label' => 'الأستاذ',
            'icon' => 'academic-cap',
            'title' => 'الأستاذ: حلقتك في جيبك',
            'text' => 'تطبيق «نزلاً» للهاتف يجعل الجلسة أسرع وأدقّ، ويحفظ وقتك للتعليم لا للأوراق.',
            'points' => ['تفقّد الحلقة كلّها بضغطةٍ لكل طالب، حتى دون اتصال', 'تسجيل التسميع والمراجعة بتقديراتها', 'منح نقاطٍ تشجيعيّة وملاحظات سلوك', 'ملفّ كل طالب: حضوره ونسبته ونقاطه ومحفوظاته', 'سجلّ الجلسات السابقة لحلقاتك'],
        ],
        'supervisor' => [
            'label' => 'المشرف والمدير',
            'icon' => 'building-library',
            'title' => 'المشرف ومدير المعهد: المعهد كلّه أمامك',
            'text' => 'لوحة تحكّم في المتصفّح، وإدارةٌ كاملة في تطبيق «نزلاً» على أندرويد وويندوز تعمل دون اتصال، بما في اللوحة كلّه.',
            'points' => ['متابعة الحلقات كلّها وتصحيح التفقّد وإقفال الجلسات', 'تسجيل الطلاب ونقلهم، والحلقات والدوامات والمناهج', 'مراجعة أعذار الغياب وتفقّد الأساتذة', 'تقارير وإحصائيّات تُطبع أو تُحفظ PDF', 'المستخدمون والصلاحيّات وبطاقات الدخول'],
        ],
        'guardian' => [
            'label' => 'وليّ الأمر',
            'icon' => 'user-group',
            'title' => 'وليّ الأمر: اطمئنّ على ابنك',
            'text' => 'تطبيق متابعة يريك ما يجري في الحلقة دون أن تسأل الأستاذ.',
            'points' => ['حضور كل ابنٍ يوماً بيوم ونسبته', 'تقدّمه في الحفظ والتسميع وتقديراته', 'تقريره الأسبوعيّ والشهريّ', 'تقديم عذر الغياب مسبقاً ومتابعة حالته', 'كلّ أبنائك في المعهد من حسابٍ واحد'],
        ],
        'student' => [
            'label' => 'الطالب',
            'icon' => 'sparkles',
            'title' => 'الطالب: إنجازك أمام عينيك',
            'text' => 'تطبيق عرضٍ وتحفيز يرى فيه الطالب أثر انضباطه رقماً أمامه.',
            'points' => ['حضوره ونسبته ومنحناها في آخر ثلاثين يوماً', 'ترتيبه بين زملائه في الحلقة', 'وِرد اليوم وما أنجزه من الحفظ', 'نقاطه وشاراته', 'إعلانات المعهد'],
        ],
    ];
@endphp

<x-layouts::site
    title="حول التطبيق: مزايا نظام نزلاً ولمن هو"
    description="تعرّف على نزلاً، نظام إدارة حلقات تحفيظ القرآن: مزاياه بالتفصيل، وواجهاته للهاتف والحاسوب، وما يقدّمه للأستاذ والمشرف ووليّ الأمر والطالب."
    page-type="AboutPage"
    :breadcrumbs="['حول التطبيق' => 'about']"
    :schema="[PublicSite::softwareApplication()]"
>
    <x-site.page-hero
        eyebrow="حول التطبيق"
        title="نزلاً: نظامٌ لإدارة حلقات تحفيظ القرآن الكريم"
        lead="التفقّدُ والتسميعُ والنقاطُ والتقارير في نظامٍ واحد، للمساجد والمعاهد، على الهاتف والحاسوب، حتى دون اتصال."
        :trail="['حول التطبيق' => 'about']"
    >
        <div class="mt-8 flex flex-wrap gap-3">
            <a href="#features" class="nz-btn site-btn-glow" style="background: var(--bronze); color: var(--night)">المزايا بالتفصيل</a>
            <a href="#audiences" class="nz-btn site-btn-ghost">لمن نزلاً؟</a>
        </div>
    </x-site.page-hero>

    <section class="py-16 sm:py-20" aria-labelledby="story-title">
        <div class="nz-container grid items-center gap-10 lg:grid-cols-2 lg:gap-16">
            <div>
                <x-site.section-heading eyebrow="ما هو نزلاً؟" id="story-title" title="وُلد من داخل الحلقة، لا من خارجها" class="mb-6!" />
                <div class="grid gap-4 text-[17px] leading-[1.95]" data-reveal>
                    <p>
                        في كلّ مسجدٍ دفاترُ تفقّدٍ تمتلئ، وأوراقُ تسميعٍ تضيع، ووليُّ أمرٍ يسأل عن ابنه فلا يجد جواباً سريعاً.
                        نزلاً يجمع ذلك كلَّه في نظامٍ واحد: يسجّل الأستاذ ما يجري في الجلسة لحظةَ وقوعه، ويصل إلى المشرف ووليّ الأمر والطالب كلٌّ بقدر ما يعنيه.
                    </p>
                    <p>
                        صُمّم للواقع كما هو: شبكةٌ تنقطع في المسجد فيعمل دونها، وأساتذةٌ ليسوا تقنيّين فيكفيهم نقرةٌ لكل طالب، ولغةٌ عربيّة تُقرأ من اليمين كما ينبغي.
                    </p>
                    <p class="text-muted">
                        واسمُه من الحديث الشريف: «مَن غدا إلى المسجد أو راح، أعدّ الله له نُزُلاً من الجنّة كلّما غدا أو راح».
                    </p>
                </div>
            </div>

            <ul class="grid gap-4">
                @foreach ([
                    ['icon' => 'device-phone-mobile', 'title' => 'تطبيق «نزلاً»', 'text' => 'للأستاذ ووليّ الأمر والطالب والإدارة على أندرويد: دخولٌ واحد، ولكلٍّ شاشاتُه بحسب حسابه، وأكثرُ من حسابٍ على الهاتف نفسه.'],
                    ['icon' => 'computer-desktop', 'title' => '«نزلاً» على ويندوز', 'text' => 'التطبيقُ نفسُه على الحاسوب بقائمةٍ جانبية: للمشرف ومدير المعهد أوّلاً، يعمل دون اتصال ويتزامن حين يعود.'],
                    ['icon' => 'globe-alt', 'title' => 'لوحة التحكم', 'text' => 'في المتصفّح على '.config('nuzuln.domain').': الإدارةُ الكاملة والتقاريرُ المطبوعة.'],
                ] as $app)
                    <li class="site-card flex items-start gap-4 p-5" data-reveal style="--reveal-delay: {{ $loop->index * 90 }}ms">
                        <span class="site-icon shrink-0" aria-hidden="true"><flux:icon :icon="$app['icon']" class="size-6" /></span>
                        <div>
                            <h3 class="text-[18px] font-semibold">{{ $app['title'] }}</h3>
                            <p class="mt-1 text-muted">{{ $app['text'] }}</p>
                        </div>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>

    <section id="features" class="nz-pattern-soft scroll-mt-20 py-16 sm:py-20" aria-labelledby="features-title" data-test="system-features">
        <div class="nz-container">
            <x-site.section-heading eyebrow="ما يقدّمه النظام" id="features-title" title="ميزات النظام بالتفصيل" lead="ثماني ركائز يقوم عليها نزلاً، تغطّي يوم الحلقة من أوّل تفقّدٍ إلى آخر تقرير." :center="true" />

            <div class="grid gap-6 md:grid-cols-2">
                @foreach ($features as $feature)
                    <article class="site-card p-6 sm:p-7" data-reveal style="--reveal-delay: {{ ($loop->index % 2) * 90 }}ms">
                        <div class="flex items-center gap-4">
                            <span class="site-icon" aria-hidden="true"><flux:icon :icon="$feature['icon']" class="size-6" /></span>
                            <h3 class="text-[20px] leading-[1.5] font-semibold">{{ $feature['title'] }}</h3>
                        </div>
                        <p class="mt-4 leading-[1.95] text-muted">{{ $feature['text'] }}</p>
                        <ul class="mt-4 grid gap-2">
                            @foreach ($feature['points'] as $point)
                                <li class="flex items-start gap-2"><flux:icon icon="check" variant="mini" class="mt-1 size-4 shrink-0 text-primary" />{{ $point }}</li>
                            @endforeach
                        </ul>
                    </article>
                @endforeach
            </div>
        </div>
    </section>

    <section id="audiences" class="scroll-mt-20 py-16 sm:py-20" aria-labelledby="audiences-title">
        <div class="nz-container">
            <x-site.section-heading eyebrow="لمن نزلاً؟" id="audiences-title" title="لكلّ دورٍ شاشاتُه وما يعنيه" lead="دخولٌ واحد يحسم ما يراه كلّ مستخدم: فالأستاذ يرى حلقته، ووليّ الأمر يرى أبناءه، والمشرف يرى المعهد كلّه." :center="true" />

            <div class="site-tabs" data-tabs>
                <div class="site-tabs__list" role="tablist" aria-label="لمن نزلاً" hidden data-tablist>
                    @foreach ($audiences as $key => $audience)
                        <button type="button" role="tab" id="tab-{{ $key }}" aria-controls="panel-{{ $key }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}" tabindex="{{ $loop->first ? '0' : '-1' }}" class="site-tabs__tab">
                            <flux:icon :icon="$audience['icon']" variant="mini" class="size-5" />
                            {{ $audience['label'] }}
                        </button>
                    @endforeach
                </div>

                @foreach ($audiences as $key => $audience)
                    <div id="panel-{{ $key }}" role="tabpanel" aria-labelledby="tab-{{ $key }}" class="site-tabs__panel site-card grid gap-8 p-6 sm:p-8 lg:grid-cols-[.9fr_1.1fr]" data-reveal>
                        <div>
                            <span class="site-icon site-icon--lg" aria-hidden="true"><flux:icon :icon="$audience['icon']" class="size-8" /></span>
                            <h3 class="font-display mt-5 text-[24px] leading-[1.45] font-bold">{{ $audience['title'] }}</h3>
                            <p class="mt-3 text-[17px] leading-[1.9] text-muted">{{ $audience['text'] }}</p>
                        </div>
                        <ul class="grid content-center gap-3">
                            @foreach ($audience['points'] as $point)
                                <li class="flex items-start gap-3 rounded-md bg-surface px-4 py-3">
                                    <flux:icon icon="check-circle" variant="mini" class="mt-0.5 size-5 shrink-0 text-primary" />
                                    <span>{{ $point }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <section class="nz-pattern-soft py-16 sm:py-20" aria-labelledby="trust-title">
        <div class="nz-container">
            <x-site.section-heading eyebrow="الأمان والخصوصية" id="trust-title" title="بياناتُ طلابك أمانة" :center="true" />
            <div class="grid gap-6 md:grid-cols-3">
                <x-site.feature icon="lock-closed" title="لكلّ دورٍ ما يخصّه" :delay="0">صلاحيّاتٌ دقيقة: الأستاذ يرى حلقته، ووليّ الأمر أبناءه، ولا يطّلع أحدٌ على ما لا يعنيه.</x-site.feature>
                <x-site.feature icon="shield-check" title="اتصالٌ مشفّر" :delay="80">الاتصال بخادم نزلاً مشفّر، وكلمات المرور محفوظةٌ مُعمّاة، والحساب المقفل لا تنفعه جلسةٌ قائمة.</x-site.feature>
                <x-site.feature icon="eye-slash" title="لا نجمع ما لا نحتاجه" :delay="160">لا موقع جغرافيّ، ولا صور، ولا جهات اتصال. ولك أن تطلب حذف حسابك وبياناته متى شئت.</x-site.feature>
            </div>
            <p class="mt-8 text-center" data-reveal>
                <a href="{{ route('privacy') }}" class="site-link">سياسة الخصوصية</a>
                <span class="mx-2 text-muted">·</span>
                <a href="{{ route('terms') }}" class="site-link">الشروط والأحكام</a>
            </p>
        </div>
    </section>

    <section class="py-16 sm:py-20" aria-labelledby="owner-title">
        <div class="nz-container flex flex-wrap items-center justify-between gap-6 site-card p-6 sm:p-8" data-reveal>
            <div class="flex items-center gap-5">
                <img src="{{ config('developer.logo') }}" alt="{{ config('developer.name') }}" class="h-16 w-auto" width="104" height="80" loading="lazy">
                <div>
                    <h2 id="owner-title" class="text-[19px] font-semibold">من تطوير <span dir="ltr">{{ config('developer.name') }}</span> وملكيّتها</h2>
                    <p class="text-muted">{{ config('developer.tagline') }} · {{ config('developer.address') }}</p>
                </div>
            </div>
            <div class="flex flex-wrap gap-3">
                <a href="{{ route('developer') }}" class="nz-btn nz-btn--secondary">حول المطوِّر</a>
                <a href="{{ route('mosque-registration.create') }}" class="nz-btn nz-btn--primary">سجّل مسجدك الآن</a>
            </div>
        </div>
    </section>
</x-layouts::site>
