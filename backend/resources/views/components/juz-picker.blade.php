@props([
    /** @var array<int, int> رقمُ الجزء (1–30) ⇒ معرّفُ بنده في المنهج. */
    'items' => [],
    /** خاصيةُ Livewire التي تحمل معرّفات البنود المحفوظة. */
    'model' => 'memorizedItemIds',
])

{{--
    اختيارُ الأجزاء المحفوظة بشريط الأسنان نفسه الذي يعرضها (x-juz-progress · .nz-juz): الضغطُ على سنٍّ يُبدّله.
    والمحفوظُ القديم يكون في الغالب من أوّل المصحف أو من آخره (أوّلُ ثلاثة وآخرُ خمسة)، فحقلا «من البداية» و«من النهاية»
    يحملان طولَ المدى المتّصل من كل طرف: تغييرُ أحدهما يستبدل مداه وحده، ولا يمسّ ما اختير بالضغط في الوسط.

    الحالةُ في Livewire لا هنا: `$wire.{model}` تحمل معرّفات كل المناهج (والمتونُ بمربّعاتها في الاستمارة نفسها)، فالشريطُ
    يبدّل معرّفاتِ أجزائه وحدها ويؤجّل الإرسالَ إلى الحفظ ($set بلا live) كما يفعل wire:model.
--}}
<div
    {{ $attributes->class('nz-juz nz-juz--picker latin-numerals') }}
    x-data="{
        items: @js((object) $items),
        selected() {
            const ids = ($wire.{{ $model }} ?? []).map(Number);

            return Object.keys(this.items).map(Number).filter((juz) => ids.includes(this.items[juz]));
        },
        has(juz) {
            return this.selected().includes(juz);
        },
        write(juzList) {
            const own = Object.values(this.items);
            const others = ($wire.{{ $model }} ?? []).map(Number).filter((id) => ! own.includes(id));

            $wire.$set('{{ $model }}', [...others, ...juzList.map((juz) => this.items[juz])], false);
        },
        toggle(juz) {
            const current = this.selected();

            this.write(current.includes(juz) ? current.filter((j) => j !== juz) : [...current, juz]);
        },
        run(fromEnd) {
            let length = 0;

            while (length < 30 && this.has(fromEnd ? 30 - length : length + 1)) {
                length++;
            }

            return length;
        },
        setRun(fromEnd, value) {
            const length = Math.max(0, Math.min(30, parseInt(value, 10) || 0));
            const old = this.run(fromEnd);
            const at = (i) => (fromEnd ? 31 - i : i);
            const removed = Array.from({ length: old }, (_, i) => at(i + 1));
            const added = Array.from({ length }, (_, i) => at(i + 1));

            this.write([...new Set([...this.selected().filter((juz) => ! removed.includes(juz)), ...added])]);
        },
    }"
>
    <flux:text size="sm">اضغط على الجزء لتحديده أو إلغائه، أو اكتب عدد الأجزاء المحفوظة من أوّل المصحف ومن آخره.</flux:text>

    <div class="nz-juz__label">
        <b x-text="`محفوظ ${selected().length} من 30 جزءًا`"></b>
        <flux:button size="xs" variant="ghost" type="button" x-on:click="write([])" x-show="selected().length > 0">مسح</flux:button>
    </div>

    <div class="nz-juz__bar" role="group" aria-label="الأجزاء المحفوظة">
        @for ($juz = 1; $juz <= 30; $juz++)
            @if (isset($items[$juz]))
                <button
                    type="button"
                    class="nz-juz__seg"
                    x-bind:class="{ 'nz-juz__seg--done': has({{ $juz }}) }"
                    x-bind:aria-pressed="has({{ $juz }})"
                    x-on:click="toggle({{ $juz }})"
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
            <span @class(['max-sm:invisible' => $juz !== 1 && $juz % 5 !== 0]) x-bind:class="{ 'nz-juz__tick--done': has({{ $juz }}) }">{{ $juz }}</span>
        @endfor
    </div>

    <div class="mt-2 grid max-w-md grid-cols-2 gap-4">
        <flux:field>
            <flux:label>من أوّل المصحف</flux:label>
            <flux:input type="number" min="0" max="30" x-bind:value="run(false)" x-on:change="setRun(false, $event.target.value)" data-test="juz-from-start" />
        </flux:field>
        <flux:field>
            <flux:label>من آخر المصحف</flux:label>
            <flux:input type="number" min="0" max="30" x-bind:value="run(true)" x-on:change="setRun(true, $event.target.value)" data-test="juz-from-end" />
        </flux:field>
    </div>
</div>
