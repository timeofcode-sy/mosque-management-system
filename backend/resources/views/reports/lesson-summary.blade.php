{{-- ✅ م.12.2 — تقريرُ حضور الدروس الجماعية في مدّة: لدرسٍ أو تصنيفٍ أو للدروس كلّها (LessonReportQuery). --}}
<x-report-sheet
    :title="'تقرير الدروس الجماعية — '.$scope"
    :institute="$institute"
    heading="تقرير حضور الدروس الجماعية"
    :subheading="$scope"
    :meta="[
        'من' => $from,
        'إلى' => $to,
        'المواعيد' => (string) $report['totals']['sessions'],
        'الطلاب' => (string) $report['totals']['students'],
    ]"
>
    @if ($report['sessions']->isEmpty())
        <p class="mt-6 rounded-lg border border-line bg-surface p-4 text-center text-sm text-muted">لا مواعيد مسجَّلة في هذه المدّة.</p>
    @else
        <h2 class="mt-4 mb-2 font-display text-base font-semibold">المواعيد</h2>
        <table class="w-full border-collapse text-sm">
            <thead>
                <tr class="bg-sunken">
                    <th class="border border-line p-2 text-start">التاريخ</th>
                    <th class="border border-line p-2 text-start">الدرس</th>
                    <th class="border border-line p-2 text-start">حاضر</th>
                    <th class="border border-line p-2 text-start">متأخر</th>
                    <th class="border border-line p-2 text-start">معذور</th>
                    <th class="border border-line p-2 text-start">غائب</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($report['sessions'] as $row)
                    <tr>
                        <td class="latin-numerals border border-line p-2"><bdi>{{ $row['date'] }}</bdi></td>
                        <td class="border border-line p-2">{{ $row['lesson'] }}</td>
                        <td class="latin-numerals border border-line p-2">{{ $row['present'] }}</td>
                        <td class="latin-numerals border border-line p-2">{{ $row['late'] }}</td>
                        <td class="latin-numerals border border-line p-2">{{ $row['excused'] }}</td>
                        <td class="latin-numerals border border-line p-2">{{ $row['absent'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <h2 class="mt-8 mb-2 font-display text-base font-semibold">الطلاب</h2>
        <table class="w-full border-collapse text-sm">
            <thead>
                <tr class="bg-sunken">
                    <th class="border border-line p-2 text-start">الطالب</th>
                    <th class="border border-line p-2 text-start">الحلقة</th>
                    <th class="border border-line p-2 text-start">حاضر</th>
                    <th class="border border-line p-2 text-start">متأخر</th>
                    <th class="border border-line p-2 text-start">معذور</th>
                    <th class="border border-line p-2 text-start">غائب</th>
                    <th class="border border-line p-2 text-start">النسبة</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($report['students'] as $row)
                    <tr>
                        <td class="border border-line p-2">{{ $row['name'] }}</td>
                        <td class="border border-line p-2">{{ $row['circle'] }}</td>
                        <td class="latin-numerals border border-line p-2">{{ $row['present'] }}</td>
                        <td class="latin-numerals border border-line p-2">{{ $row['late'] }}</td>
                        <td class="latin-numerals border border-line p-2">{{ $row['excused'] }}</td>
                        <td class="latin-numerals border border-line p-2">{{ $row['absent'] }}</td>
                        <td class="latin-numerals border border-line p-2 font-semibold">{{ $row['rate'] }}%</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</x-report-sheet>
