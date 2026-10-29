@props([
    'field',
    'model',
])

@php
    use App\Enums\CustomFieldType;
@endphp

{{-- حقلٌ لواصفةٍ عرّفها المشرف — نوعُه من صفّ الواصفة لا من الشيفرة. تشترك فيه استمارتا الطالب والأستاذ. --}}
@switch($field->type)
    @case(CustomFieldType::Textarea)
        <flux:textarea wire:model="{{ $model }}" :label="$field->label" rows="3" />
        @break
    @case(CustomFieldType::Number)
        <flux:input wire:model="{{ $model }}" type="number" :label="$field->label" />
        @break
    @case(CustomFieldType::Date)
        <flux:input wire:model="{{ $model }}" type="date" :label="$field->label" />
        @break
    @case(CustomFieldType::Boolean)
        <flux:switch wire:model="{{ $model }}" :label="$field->label" />
        @break
    @case(CustomFieldType::Select)
    @case(CustomFieldType::MultiSelect)
        <flux:select
            wire:model="{{ $model }}"
            :label="$field->label"
            :multiple="$field->type === CustomFieldType::MultiSelect"
        >
            @if ($field->type === CustomFieldType::Select)
                {{-- خيارٌ فارغٌ حقيقي لا عنوان: الحقلُ اختياري، فمن اختار قيمةً يستطيع العودة عنها --}}
                <flux:select.option value="">—</flux:select.option>
            @endif
            @foreach ($field->options ?? [] as $option)
                <flux:select.option value="{{ $option }}">{{ $option }}</flux:select.option>
            @endforeach
        </flux:select>
        @break
    @default
        <flux:input wire:model="{{ $model }}" :label="$field->label" />
@endswitch
