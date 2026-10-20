@php
    $v = $variables;
@endphp

<x-report-sheet
    :title="'تقرير '.$v['circle_name'].' — '.$v['date']"
    :institute="$courseCircle->course->institute"
    heading="تقرير التفقّد اليومي"
    :subheading="$v['circle_name'].' · '.$v['shift_name'].' · '.$v['shift_time']"
    :meta="[
        'اليوم' => $v['weekday'],
        'التاريخ' => $v['date'],
        'الهجري' => $v['date_hijri'],
        'الدورة' => $v['course_name'],
        'الأستاذ' => $v['teacher_names'],
        'القاعة' => $v['room'],
        'الترتيب اليومي' => $v['daily_rank'],
        'الترتيب الكلي' => $v['overall_rank'],
    ]"
>
    <section class="avoid-break grid grid-cols-5 gap-3 text-center">
        @foreach ([
            ['حاضر', $v['present'], 'text-present'],
            ['غائب', $v['absent'], 'text-absent'],
            ['متأخّر', $v['late'], 'text-late'],
            ['غائب بعذر', $v['excused'], 'text-excused'],
            ['النسبة', $v['rate'], 'text-primary'],
        ] as [$label, $value, $tone])
            <div class="rounded-lg border border-line p-3">
                <p class="text-xs text-muted">{{ $label }}</p>
                <p class="latin-numerals mt-1 font-display text-2xl font-semibold {{ $tone }}">{{ $value }}</p>
            </div>
        @endforeach
    </section>

    @if ($session === null)
        <p class="mt-6 rounded-lg border border-line bg-surface p-4 text-center text-sm text-muted">
            لم تُفتح جلسة تفقّد لهذه الحلقة في هذا التاريخ.
        </p>
    @else
        <section class="mt-6">
            <h2 class="font-display text-lg font-semibold">كشف الحضور</h2>

            <table class="mt-2 w-full border-collapse text-sm">
                <thead>
                    <tr class="bg-sunken text-start">
                        <th class="border border-line p-2 text-start">#</th>
                        <th class="border border-line p-2 text-start">الطالب</th>
                        <th class="border border-line p-2 text-start">الحالة</th>
                        <th class="border border-line p-2 text-start">التسميعات</th>
                        <th class="border border-line p-2 text-start">النقاط</th>
                        <th class="border border-line p-2 text-start">ملاحظة</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($session->attendances->sortBy(fn ($a) => $a->student->full_name)->values() as $i => $attendance)
                        <tr>
                            <td class="latin-numerals border border-line p-2">{{ $i + 1 }}</td>
                            <td class="border border-line p-2">{{ $attendance->student->full_name }}</td>
                            <td class="border border-line p-2">
                                <span class="{{ match ($attendance->status) {
 App\Enums\AttendanceStatus::Present => 'text-present',
                                    App\Enums\AttendanceStatus::Absent => 'text-absent',
                                    App\Enums\AttendanceStatus::Late => 'text-late',
                                    App\Enums\AttendanceStatus::Excused => 'text-excused',
                                } }} font-medium">{{ $attendance->status->label() }}</span>
                            </td>
                            <td class="latin-numerals border border-line p-2 text-xs">
                                @forelse ($recitations[$attendance->student_id] ?? [] as $recitation)
                                    <p>{{ $recitation }}</p>
                                @empty
                                    —
                                @endforelse
                            </td>
                            {{-- bdi: النقاطُ السالبة تُقرأ «-8» لا «8-» داخل السطر العربي --}}
                            <td class="latin-numerals border border-line p-2"><bdi dir="ltr">{{ ($points[$attendance->student_id] ?? 0) != 0 ? rtrim(rtrim(number_format((float) $points[$attendance->student_id], 2, '.', ''), '0'), '.') : '—' }}</bdi></td>
                            {{-- دقائقُ التأخّر في الملاحظة لا في عمودٍ مستقلّ --}}
                            <td class="latin-numerals border border-line p-2">{{ collect([
                                $attendance->late_minutes ? 'تأخّر '.$attendance->late_minutes.' دقيقة' : null,
                                $attendance->note,
                            ])->filter()->implode(' · ') ?: '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>

        <section class="avoid-break mt-6 grid grid-cols-2 gap-4 text-sm">
            @foreach ([
                'الغائبون' => $lists['absent'],
                'المتأخّرون' => $lists['late'],
                'الغائبون بعذر' => $lists['excused'],
            ] as $label => $names)
                @if ($names !== [])
                    <div class="rounded-lg border border-line p-3">
                        <h3 class="font-medium">{{ $label }} ({{ count($names) }})</h3>
                        <p class="mt-1 text-muted">{{ implode('، ', $names) }}</p>
                    </div>
                @endif
            @endforeach
        </section>

        <section class="avoid-break mt-10 grid grid-cols-2 gap-12 text-sm">
            <div>
                <p class="text-muted">توقيع الأستاذ</p>
                <div class="mt-8 border-t border-ink/40"></div>
            </div>
            <div>
                <p class="text-muted">توقيع المشرف</p>
                <div class="mt-8 border-t border-ink/40"></div>
            </div>
        </section>
    @endif
</x-report-sheet>
