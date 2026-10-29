@props([
    'report',
    'rows',
    'print' => false,
])

@php
    use App\Queries\ReportQuery;

    $showCircle = $report['entity'] === ReportQuery::ENTITY_STUDENTS && $report['group'] === ReportQuery::GROUP_INSTITUTE;
    $showShift = $report['entity'] === ReportQuery::ENTITY_CIRCLES;
    $cell = $print ? 'border border-line p-2' : 'border-b border-line px-4 py-2';
@endphp

{{-- جدولُ التقرير المخصّص — تشترك فيه الصفحةُ والطباعة. وعمودُ الترتيب آخرُ الأعمدة، بخطٍّ أثقل. --}}
<div class="overflow-x-auto">
    <table class="w-full border-collapse text-sm" data-test="custom-report-table">
        <thead>
            <tr class="bg-sunken">
                <th class="{{ $cell }} text-start">#</th>
                <th class="{{ $cell }} text-start">{{ $report['entity'] === ReportQuery::ENTITY_CIRCLES ? 'الحلقة' : 'الطالب' }}</th>
                @if ($showCircle)
                    <th class="{{ $cell }} text-start">الحلقة</th>
                @endif
                @if ($showShift)
                    <th class="{{ $cell }} text-start">الدوام</th>
                @endif
                @foreach ($report['columns'] as $column)
                    <th class="{{ $cell }} text-start">{{ $column['label'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    <td class="{{ $cell }} latin-numerals text-muted">{{ $loop->iteration }}</td>
                    <td class="{{ $cell }}">{{ $row['name'] }}</td>
                    @if ($showCircle)
                        <td class="{{ $cell }}">{{ $row['circle'] ?? '—' }}</td>
                    @endif
                    @if ($showShift)
                        <td class="{{ $cell }}">{{ $row['shift'] ?? '—' }}</td>
                    @endif
                    @foreach ($report['columns'] as $column)
                        <td @class([$cell, 'latin-numerals', 'font-semibold' => $column['key'] === $report['sort_key']])>
                            {{ $row['values'][$column['key']] }}{{ $column['unit'] ?? '' }}
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
