{{--
    «طلب حذف الحساب» — الرابطُ الذي يطلبه متجر Google Play (Data safety ← Delete account URL): كيف يطلب
    صاحبُ الحساب حذفَه، وما يُحذف، ومتى. والحذفُ يدويٌّ من فريق المطوِّر: حذفُ السجلّ في النظام لينٌ يُقفل
    الدخولَ ولا يمحو البيانات (App\Observers\GeneratesAccount)، فالمحوُ النهائيّ عملٌ يقوم به الفريق.
    وفي آخرها ملخّصٌ بالإنجليزية لمراجِع المتجر.
--}}
@php
    $developer = config('developer.name');
    $contacts = collect(config('developer.contacts'))->keyBy('label');
    $email = $contacts['البريد'];
    $whatsapp = $contacts['واتساب'];

    $deleted = [
        'الحساب: الاسم واسم المستخدم وكلمة المرور ورقم الهاتف.',
        'بيانات الطالب التي أدخلها المعهد: النسب وتاريخ الولادة والعنوان والصف الدراسي وبيانات الأهل والوضع الصحي.',
        'سجلّات الحلقة: الحضور والغياب والتأخّر، والتسميع وتقديراته، والنقاط، وملاحظات السلوك، وأعذار الغياب.',
        'بيانات الجهاز: نوعه ونظام تشغيله وإصدار التطبيق، ورمز الإشعارات.',
    ];
@endphp

<x-layouts::site title="طلب حذف الحساب" description="كيف تطلب حذف حسابك في تطبيق «نزلاً» وبياناته، وما يُحذف منها، ومتى يتمّ الحذف من الخادم والنسخ الاحتياطية." :breadcrumbs="['طلب حذف الحساب' => 'account-deletion']">
    <article class="pt-6 pb-12 sm:pb-16" aria-labelledby="deletion-title" data-test="account-deletion">
        <div class="nz-container max-w-[760px]">
            <x-site.breadcrumbs :trail="['طلب حذف الحساب' => 'account-deletion']" class="mb-8" />
            <div class="text-[13px] font-semibold text-bronze-ink">نزلاً</div>
            <h1 id="deletion-title" class="font-display mt-2 mb-6 text-[34px] leading-[1.3] font-bold sm:text-[40px]">طلب حذف الحساب والبيانات</h1>
            <p class="text-[17px] leading-[1.9]">
                لمستخدمي تطبيق «نزلاً» للهاتف — الأستاذ ووليّ الأمر والطالب — من تطوير شركة
                <a href="{{ route('developer') }}" class="rounded-sm hover:underline" dir="ltr">{{ $developer }}</a>.
                لك أن تطلب حذف حسابك وكلّ بياناته، ولوليّ الأمر أن يطلب ذلك لابنه.
            </p>

            <section class="mt-8">
                <h2 class="mb-3 text-[20px] leading-[1.5] font-semibold"><span dir="ltr">1.</span> كيف تطلب الحذف</h2>
                <ol class="space-y-2">
                    <li class="flex items-start gap-3 leading-[1.9]">
                        <span class="shrink-0 font-semibold text-bronze-ink" dir="ltr">1.</span>
                        <span>
                            أرسل طلبك إلينا: البريد <a href="{{ $email['url'] }}?subject={{ rawurlencode('طلب حذف حساب في نزلاً') }}" class="rounded-sm hover:underline" dir="ltr">{{ $email['value'] }}</a>
                            أو واتساب <a href="{{ $whatsapp['url'] }}" class="rounded-sm hover:underline" dir="ltr">{{ $whatsapp['value'] }}</a> — أو قدّمه إلى إدارة معهدك فتوصله إلينا.
                        </span>
                    </li>
                    <li class="flex items-start gap-3 leading-[1.9]">
                        <span class="shrink-0 font-semibold text-bronze-ink" dir="ltr">2.</span>
                        <span>اذكر فيه اسمك الكامل واسم المستخدم واسم المعهد، وأنك تطلب حذف الحساب.</span>
                    </li>
                    <li class="flex items-start gap-3 leading-[1.9]">
                        <span class="shrink-0 font-semibold text-bronze-ink" dir="ltr">3.</span>
                        <span>نتحقّق أن الطلب من صاحب الحساب أو وليّ أمره، بالتواصل معك على الرقم المسجّل أو عبر إدارة المعهد، ثم نُعلمك حين يتمّ الحذف.</span>
                    </li>
                </ol>
            </section>

            <section class="mt-8">
                <h2 class="mb-3 text-[20px] leading-[1.5] font-semibold"><span dir="ltr">2.</span> ما يُحذف</h2>
                <ul class="space-y-2">
                    @foreach ($deleted as $point)
                        <li class="flex items-start gap-3 leading-[1.9]">
                            <span class="mt-[0.75em] size-1.5 shrink-0 bg-bronze-ink" aria-hidden="true"></span>
                            <span>{{ $point }}</span>
                        </li>
                    @endforeach
                </ul>
                <p class="mt-2 leading-[1.9]">ولك أن تطلب حذف بعض هذه البيانات دون الحساب، بالطريقة نفسها.</p>
            </section>

            <section class="mt-8">
                <h2 class="mb-3 text-[20px] leading-[1.5] font-semibold"><span dir="ltr">3.</span> متى</h2>
                <ul class="space-y-2">
                    <li class="flex items-start gap-3 leading-[1.9]">
                        <span class="mt-[0.75em] size-1.5 shrink-0 bg-bronze-ink" aria-hidden="true"></span>
                        <span>يُقفل الدخول إلى الحساب فور التحقّق من الطلب، وتُمسح نسخةُ بياناته من الجهاز عند فتح التطبيق.</span>
                    </li>
                    <li class="flex items-start gap-3 leading-[1.9]">
                        <span class="mt-[0.75em] size-1.5 shrink-0 bg-bronze-ink" aria-hidden="true"></span>
                        <span>تُحذف البيانات نهائياً من الخادم خلال <span dir="ltr">30</span> يوماً من الطلب.</span>
                    </li>
                    <li class="flex items-start gap-3 leading-[1.9]">
                        <span class="mt-[0.75em] size-1.5 shrink-0 bg-bronze-ink" aria-hidden="true"></span>
                        <span>وتُمحى من النسخ الاحتياطية خلال <span dir="ltr">90</span> يوماً.</span>
                    </li>
                </ul>
                <p class="mt-2 leading-[1.9]">ولا يبقى بعد ذلك شيءٌ من بياناتك، إلا ما يُلزمنا القانون بحفظه.</p>
            </section>

            <p class="mt-8 leading-[1.9]">وتفصيلُ ما نجمعه ولماذا في <a href="{{ route('privacy') }}" class="rounded-sm hover:underline">سياسة الخصوصية</a>.</p>

            <section class="mt-10 border-t border-line pt-6 text-[15px] leading-[1.8]" dir="ltr" lang="en" aria-label="English summary">
                <h2 class="mb-2 font-semibold">Account deletion — Nuzuln</h2>
                <p>
                    Users of the Nuzuln app (developer: {{ $developer }}) can request that their account and its data be deleted
                    by emailing <a href="{{ $email['url'] }}" class="rounded-sm hover:underline">{{ $email['value'] }}</a>
                    or messaging <a href="{{ $whatsapp['url'] }}" class="rounded-sm hover:underline">{{ $whatsapp['value'] }}</a> on WhatsApp
                    with their full name, username and institute, or through their institute's administration.
                    Deleted: the account (name, username, password, phone), the student's personal details, attendance, recitation,
                    points, behaviour notes and absence excuses, and device data with its notification token.
                    Sign-in is blocked once the request is verified; the data is deleted from the server within 30 days and from backups within 90 days.
                </p>
            </section>
        </div>
    </article>
</x-layouts::site>
