{{-- حول نزلاً: نبذةٌ موجزة عن النظام وواجهاته وميزاته، ومطوّرُه. --}}
<x-layouts::site title="حول نزلاً" description="نزلاً نظامٌ لإدارة حلقات تحفيظ القرآن الكريم في المساجد والمعاهد، من تطوير Time of Code. نبذةٌ عنه وعن ميزاته.">
    <section class="nz-pattern-night py-12 text-star sm:py-16" aria-labelledby="about-title">
        <div class="nz-container grid items-center gap-8 lg:grid-cols-[1.2fr_.8fr]">
            <div>
                <span class="nz-tag" style="background: var(--night-line); color: var(--bronze)">حول التطبيق</span>
                <h1 id="about-title" class="my-4 text-balance text-[34px] leading-[1.3] font-bold sm:text-[44px]">نزلاً</h1>
                <p class="max-w-[38em] text-[17px] leading-[1.9] text-[#D9E2DD]">
                    نظامٌ لإدارة حلقات تحفيظ القرآن الكريم في المساجد والمعاهد: التفقّدُ والتسميعُ والنقاطُ والتقارير،
                    على الهاتف والحاسوب، حتى دون اتصال.
                </p>
            </div>
            <div class="hidden place-items-center lg:grid">
                <img src="/brand/logos/nuzuln-mark.svg" alt="" class="w-[min(220px,60%)]" width="220" height="313">
            </div>
        </div>
    </section>

    <section class="py-12 sm:py-16" aria-labelledby="apps-title">
        <div class="nz-container">
            <h2 id="apps-title" class="font-display mb-6 text-[26px] leading-[1.35] font-bold sm:text-[30px]">ثلاثُ واجهاتٍ لنظامٍ واحد</h2>
            <ul class="grid gap-6 sm:grid-cols-3">
                <li class="rounded-xl border border-line bg-raised p-6">
                    <flux:icon icon="device-phone-mobile" class="size-7 text-primary" />
                    <h3 class="mt-3 mb-2 text-[19px] font-semibold">تطبيق نزلاً للهاتف</h3>
                    <p class="text-muted">للأستاذ ووليّ الأمر والطالب: دخولٌ واحد، ولكلٍّ شاشاتُه بحسب حسابه.</p>
                </li>
                <li class="rounded-xl border border-line bg-raised p-6">
                    <flux:icon icon="computer-desktop" class="size-7 text-primary" />
                    <h3 class="mt-3 mb-2 text-[19px] font-semibold">برنامج الإدارة</h3>
                    <p class="text-muted">للمشرف ومدير المعهد على ويندوز وأندرويد، يعمل دون اتصال ويتزامن حين يعود.</p>
                </li>
                <li class="rounded-xl border border-line bg-raised p-6">
                    <flux:icon icon="globe-alt" class="size-7 text-primary" />
                    <h3 class="mt-3 mb-2 text-[19px] font-semibold">لوحة التحكم</h3>
                    <p class="text-muted">في المتصفّح على <span dir="ltr">{{ config('nuzuln.domain') }}</span>: الإدارةُ الكاملة والتقاريرُ المطبوعة.</p>
                </li>
            </ul>
        </div>
    </section>

    <section class="nz-pattern-soft py-12 sm:py-16" aria-labelledby="features-title">
        <div class="nz-container">
            <div class="text-[13px] font-semibold text-bronze-ink">ما يقدّمه النظام</div>
            <h2 id="features-title" class="font-display mt-2 mb-6 text-[26px] leading-[1.35] font-bold sm:text-[30px]">ميزات النظام</h2>

            <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3" data-test="system-features">
                @foreach ([
                    ['icon' => 'clipboard-document-check', 'title' => 'تفقّدٌ بضغطة', 'text' => 'حاضر أو غائب أو متأخّر لكل طالب، ودقائقُ التأخّر تُحسب من بداية الدوام وتبقى قابلةً للتصحيح.'],
                    ['icon' => 'book-open', 'title' => 'تسميعٌ ومحفوظات', 'text' => 'يُسجَّل التسميعُ من الجزء والسورة والآية بتقديره، وتُرسم أجزاءُ الطالب المحفوظة على خريطة.'],
                    ['icon' => 'star', 'title' => 'نقاطٌ وترتيب', 'text' => 'نقاطٌ تُحتسب من الحفظ والحضور وما يمنحه الأستاذ، وترتيبٌ للطلاب والحلقات يوماً بيوم وتراكمياً.'],
                    ['icon' => 'arrow-path', 'title' => 'يعمل دون اتصال', 'text' => 'يتفقّد الأستاذُ ويسمّع في المسجد بلا شبكة، ويتزامن كلُّ شيءٍ وحده حين يعود الاتصال.'],
                    ['icon' => 'users', 'title' => 'وليُّ الأمر والطالب', 'text' => 'يتابع وليُّ الأمر حضورَ ابنه وحفظَه وسلوكَه، ويقدّم عذرَ الغياب من هاتفه، ويرى الطالبُ إنجازه.'],
                    ['icon' => 'document-chart-bar', 'title' => 'تقاريرُ وإحصائيات', 'text' => 'تقاريرُ يومية ونقاطٌ وترتيبٌ وملفُّ طالب، تُطبع أو تُحفظ PDF أو صورةً لمشاركتها.'],
                ] as $feature)
                    <li class="rounded-xl border border-line bg-raised p-5">
                        <flux:icon :icon="$feature['icon']" class="size-6 text-primary" />
                        <h3 class="mt-3 mb-1 text-[17px] font-semibold">{{ $feature['title'] }}</h3>
                        <p class="text-muted">{{ $feature['text'] }}</p>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>

    <section class="py-12 sm:py-16" aria-labelledby="owner-title">
        <div class="nz-container flex flex-wrap items-center justify-between gap-6 rounded-xl border border-line bg-raised p-6">
            <div class="flex items-center gap-4">
                <img src="{{ config('developer.logo') }}" alt="{{ config('developer.name') }}" class="h-16 w-auto" width="104" height="80">
                <div>
                    <h2 id="owner-title" class="text-[19px] font-semibold">من تطوير <span dir="ltr">{{ config('developer.name') }}</span> وملكيّتها</h2>
                    <p class="text-muted">{{ config('developer.tagline') }} · {{ config('developer.address') }}</p>
                </div>
            </div>
            <a href="{{ route('developer') }}" class="nz-btn">حول المطوِّر</a>
        </div>
    </section>
</x-layouts::site>
