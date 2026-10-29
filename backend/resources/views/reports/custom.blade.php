@php
    use App\Queries\ReportQuery;
@endphp

<x-report-sheet
    :title="'تقرير '.ReportQuery::types()[$report['type']].' — '.$report['from'].' إلى '.$report['to']"
    :institute="$institute"
    :heading="'تقرير '.ReportQuery::types()[$report['type']].' — '.ReportQuery::entities()[$report['entity']]"
    :subheading="$course?->name"
    :meta="array_filter([
        'المدّة' => $range->label(),
        'من' => $report['from'],
        'إلى' => $report['to'],
        'الترتيب' => ReportQuery::sorts()[$report['sort']],
        'التجميع' => ReportQuery::groupings()[$report['group']],
        'الدوام' => $shiftName,
        'الحلقة' => $circleName,
    ])"
>
    @forelse ($report['groups'] as $section)
        <section @class(['break-inside-avoid-page', 'mt-6' => ! $loop->first])>
            @if ($report['group'] === ReportQuery::GROUP_CIRCLE)
                <h2 class="mb-2 font-display text-base font-bold">
                    {{ $section['title'] }}
                    @if ($section['shift'])
                        <span class="text-sm font-normal text-muted">· {{ $section['shift'] }}</span>
                    @endif
                </h2>
            @endif

            <x-report-table :report="$report" :rows="$section['rows']" print />
        </section>
    @empty
        <p class="rounded-lg border border-line bg-surface p-4 text-center text-sm text-muted">لا بيانات لهذه المعايير.</p>
    @endforelse
</x-report-sheet>
