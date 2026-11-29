{{-- ✅ م.12.2 — كشفُ موعدٍ من مواعيد درسٍ جماعي: الجمهورُ مجمّعاً بالحلقات بحالاتهم، والتواقيع. --}}
@php
    $labels = ['present' => 'حاضر', 'late' => 'متأخر', 'excused' => 'معذور', 'absent' => 'غائب'];
    $counts = collect($labels)->mapWithKeys(fn ($label, $key) => [$label => (string) $statuses->filter(fn ($row) => $row->status->value === $key)->count()])->all();
@endphp
<x-report-sheet
    :title="'كشف حضور — '.$lesson->title"
    :institute="$institute"
    :heading="'كشف حضور: '.$lesson->title"
    :subheading="$lesson->category?->name"
    :meta="[
        'التاريخ' => $session->session_date->toDateString(),
        'الوقت' => $lesson->start_time ? $lesson->start_time.($lesson->end_time ? ' – '.$lesson->end_time : '') : null,
        'المُلقي' => $lesson->presenter_name,
        'الحالة' => $session->status->label(),
        ...$counts,
        'لم يُسجَّل' => (string) $rows->reject(fn ($row) => $statuses->has($row['student_id']))->count(),
    ]"
>
    @foreach ($rows->groupBy(fn ($row) => $row['circle'] ?? 'بلا حلقة') as $circle => $group)
        <h2 class="avoid-break mt-6 mb-2 font-display text-base font-semibold">{{ $circle }} <span class="latin-numerals text-sm text-muted">({{ $group->count() }})</span></h2>
        <table class="w-full border-collapse text-sm">
            <thead>
                <tr class="bg-sunken">
                    <th class="w-10 border border-line p-2 text-start">#</th>
                    <th class="border border-line p-2 text-start">الطالب</th>
                    <th class="w-28 border border-line p-2 text-start">الحالة</th>
                    <th class="w-24 border border-line p-2 text-start">التأخّر</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($group as $index => $row)
                    @php($attendance = $statuses->get($row['student_id']))
                    <tr>
                        <td class="latin-numerals border border-line p-2">{{ $loop->iteration }}</td>
                        <td class="border border-line p-2">{{ $row['name'] }}</td>
                        <td class="border border-line p-2">{{ $attendance ? $labels[$attendance->status->value] : '—' }}</td>
                        <td class="latin-numerals border border-line p-2">{{ $attendance?->late_minutes ? $attendance->late_minutes.' د' : '' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endforeach

    <div class="avoid-break mt-10 grid grid-cols-2 gap-10 text-sm">
        <div><p class="text-muted">المُلقي</p><div class="mt-8 border-t border-line"></div></div>
        <div><p class="text-muted">المشرف</p><div class="mt-8 border-t border-line"></div></div>
    </div>
</x-report-sheet>
