@props(['cell' => true])

{{--
    مقبضُ السحب في قائمةٍ تُرتَّب بالسحب والإفلات (wire:sort) — بدل حقل «ترتيب العرض» الرقمي.
    السحبُ من المقبض وحده، فالنقرُ على الروابط والأزرار في الصفّ لا يبدأ سحباً.
--}}
@if ($cell)
    <flux:table.cell class="w-10">
        <span wire:sort:handle {{ $attributes->class('inline-flex cursor-grab touch-none items-center text-muted hover:text-ink active:cursor-grabbing') }} title="اسحب لتغيير الترتيب" aria-label="اسحب لتغيير الترتيب">
            <flux:icon.bars-2 variant="micro" />
        </span>
    </flux:table.cell>
@else
    <span wire:sort:handle {{ $attributes->class('inline-flex cursor-grab touch-none items-center text-muted hover:text-ink active:cursor-grabbing') }} title="اسحب لتغيير الترتيب" aria-label="اسحب لتغيير الترتيب">
        <flux:icon.bars-2 variant="micro" />
    </span>
@endif
