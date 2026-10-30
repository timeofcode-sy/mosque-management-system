@props(['owner'])

{{--
    🔄 1.1.0 — قيمُ الواصفات المخصّصة لصاحبها (طالبٌ أو حلقة) تسميةً وقيمة: الفعّالةُ وحدها بترتيبها، والمنطقيّةُ
    «نعم»/«لا» (CustomFieldValue::displayValue). ولا شيء يُرسم إن لم تكن قيمة.
--}}
@php
    $entries = $owner->customFieldValues
        ->loadMissing('customField')
        ->filter(fn ($entry) => $entry->customField !== null && $entry->customField->is_active)
        ->sortBy(fn ($entry) => $entry->customField->sort_order)
        ->values();
@endphp

@if ($entries->isNotEmpty())
    <dl {{ $attributes->class('space-y-3 text-sm') }} data-test="custom-field-values">
        @foreach ($entries as $entry)
            <div class="flex justify-between gap-4">
                <dt class="text-muted">{{ $entry->customField->label }}</dt>
                <dd class="text-end">{{ $entry->displayValue() }}</dd>
            </div>
        @endforeach
    </dl>
@endif
