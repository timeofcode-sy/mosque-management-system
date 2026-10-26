@props([
    /** @var array<int, int> رقمُ الجزء (1–30) ⇒ معرّفُ بنده في المنهج. */
    'items' => [],
    /** خاصيةُ Livewire التي تحمل معرّفات البنود المحفوظة. */
    'model' => 'memorizedItemIds',
])

{{--
    اختيارُ الأجزاء المحفوظة بشريط الأسنان نفسه الذي يعرضها (x-juz-picker · .nz-juz). الضغطُ على سنٍّ يُبدّله، والسحبُ
    عبر الأسنان يحدّد السلسلةَ بين سنّ البدء وسنّ الرفع، في أيّ اتجاهٍ ومن أيّ موضع، وتبقى السلاسلُ الأخرى كما هي —
    فالمحفوظُ القديم يكون غالباً من أوّل المصحف أو آخره (أوّلُ ثلاثة وآخرُ خمسة). والسحبُ يبدأ بحال سنّه: من سنٍّ
    محدَّد يُلغي السلسلة، ومن غيره يحدّدها.

    والأرقامُ تحت الأسنان كلُّها حين يتّسع الشريط، وفي الضيّق (أقلّ من 32rem — استعلامُ الحاوية لا الشاشة) الأوّلُ
    ومضاعفاتُ الخمسة وحدها.

    والأسنانُ عشراتٌ بينها فراغٌ أوسع (بعد الجزء 10 و20) يُقرأ به الموضعُ بنظرة.

    السنُّ تحت المؤشر أقربُ الأسنان إليه أفقيّاً لا العنصرُ الذي فوقه، فيبقى السحبُ صحيحاً في الفراغ بينها، وبعد
    طرفَي الشريط، وباللمس. والضغطةُ من لوحة المفاتيح (`detail === 0`) تبدّل السنَّ وحده.

    الحالةُ في Livewire لا هنا: `$wire.{model}` تحمل معرّفات كل المناهج (والمتونُ بمربّعاتها في الاستمارة نفسها)، فالشريطُ
    يبدّل معرّفاتِ أجزائه وحدها ويؤجّل الإرسالَ إلى الحفظ ($set بلا live) كما يفعل wire:model. وأثناء السحب تُرسم
    المسودّةُ (`draft`) ولا تُكتب إلا عند الرفع.
--}}
<div
    {{ $attributes->class('nz-juz nz-juz--picker latin-numerals @container') }}
    x-data="{
        items: @js((object) $items),
        drag: null,
        draft: null,
        selected() {
            const ids = ($wire.{{ $model }} ?? []).map(Number);

            return Object.keys(this.items).map(Number).filter((juz) => ids.includes(this.items[juz]));
        },
        has(juz) {
            return (this.draft ?? this.selected()).includes(juz);
        },
        write(juzList) {
            const own = Object.values(this.items);
            const others = ($wire.{{ $model }} ?? []).map(Number).filter((id) => ! own.includes(id));

            $wire.$set('{{ $model }}', [...others, ...juzList.map((juz) => this.items[juz])], false);
        },
        juzAt(event) {
            const teeth = [...this.$refs.bar.children];
            const distance = (tooth) => {
                const rect = tooth.getBoundingClientRect();

                return Math.abs(event.clientX - (rect.left + rect.right) / 2);
            };

            return teeth.reduce((nearest, tooth, index) => (distance(tooth) < distance(teeth[nearest]) ? index : nearest), 0) + 1;
        },
        paint(to) {
            const [from, until] = [Math.min(this.drag.from, to), Math.max(this.drag.from, to)];
            const range = Object.keys(this.items).map(Number).filter((juz) => juz >= from && juz <= until);
            const kept = this.drag.base.filter((juz) => ! range.includes(juz));

            this.draft = this.drag.adding ? [...kept, ...range] : kept;
        },
        start(event) {
            if (event.button !== 0) {
                return;
            }

            const juz = this.juzAt(event);
            const base = this.selected();

            this.drag = { from: juz, base, adding: ! base.includes(juz) };
            this.$refs.bar.setPointerCapture(event.pointerId);
            this.paint(juz);
        },
        move(event) {
            if (this.drag) {
                this.paint(this.juzAt(event));
            }
        },
        finish() {
            if (this.drag) {
                this.write(this.draft);
            }

            this.drag = null;
            this.draft = null;
        },
        toggle(juz) {
            const current = this.selected();

            this.write(current.includes(juz) ? current.filter((j) => j !== juz) : [...current, juz]);
        },
    }"
>
    <flux:text size="sm">اضغط على الجزء لتحديده أو إلغائه، أو اسحب عبر الأسنان لتحديد سلسلةٍ كاملة — والسحبُ من جزءٍ محدَّد يلغيها.</flux:text>

    <div class="nz-juz__label">
        <b x-text="`محفوظ ${(draft ?? selected()).length} من 30 جزءًا`"></b>
        <flux:button size="xs" variant="ghost" type="button" x-on:click="write([])" x-show="selected().length > 0">مسح</flux:button>
    </div>

    <div
        class="nz-juz__bar"
        role="group"
        aria-label="الأجزاء المحفوظة"
        x-ref="bar"
        x-bind:data-dragging="drag !== null"
        x-on:pointerdown.prevent="start($event)"
        x-on:pointermove="move($event)"
        x-on:pointerup="finish()"
        x-on:pointercancel="finish()"
        x-on:lostpointercapture="finish()"
    >
        @for ($juz = 1; $juz <= 30; $juz++)
            @if (isset($items[$juz]))
                <button
                    type="button"
                    class="nz-juz__seg"
                    x-bind:class="{ 'nz-juz__seg--done': has({{ $juz }}) }"
                    x-bind:aria-pressed="has({{ $juz }})"
                    x-on:click="$event.detail === 0 && toggle({{ $juz }})"
                    aria-label="الجزء {{ $juz }}"
                    title="الجزء {{ $juz }}"
                ></button>
            @else
                <span class="nz-juz__seg" aria-hidden="true"></span>
            @endif
        @endfor
    </div>

    <div class="nz-juz__ticks" aria-hidden="true">
        @for ($juz = 1; $juz <= 30; $juz++)
            <span @class(['@max-lg:invisible' => $juz !== 1 && $juz % 5 !== 0]) x-bind:class="{ 'nz-juz__tick--done': has({{ $juz }}) }">{{ $juz }}</span>
        @endfor
    </div>
</div>
