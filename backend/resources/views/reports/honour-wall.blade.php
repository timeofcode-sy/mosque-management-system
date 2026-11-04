<x-report-sheet
    :title="'جدار الشرف — '.($wall['from'] ?? '')"
    :institute="$institute"
    heading="جدار الشرف"
    :subheading="$institute->name"
    :meta="[
        'الأسبوع' => ($wall['from'] ?? '—').' إلى '.($wall['to'] ?? '—'),
        'عدد الأوسمة' => count($wall['entries']),
    ]"
>
    @if ($wall['entries'] === [])
        <p class="rounded-lg border border-line bg-surface p-4 text-center text-sm text-muted">
            لم تُمنح أوسمةُ أسبوعٍ بعد — تُمنح ليلةَ انتهاء الأسبوع.
        </p>
    @else
        @foreach (collect($wall['entries'])->groupBy('scope') as $scope => $entries)
            <section class="mb-6 break-inside-avoid">
                <h2 class="mb-3 border-b-2 border-bronze pb-1 font-display text-xl text-ink">{{ $scope }}</h2>
                <div class="grid grid-cols-2 gap-3">
                    @foreach ($entries as $entry)
                        <div class="flex items-center gap-3 rounded-lg border border-line p-3">
                            <x-badge-medal :badge="(object) ['name' => $entry['badge'], 'icon' => $entry['icon'], 'tier' => \App\Enums\BadgeTier::tryFrom((string) $entry['tier'])]" />
                            <div>
                                <div class="text-lg font-semibold text-ink">{{ $entry['student'] }}</div>
                                <div class="text-sm text-bronze-ink">
                                    {{ $entry['badge'] }}
                                    @if ($entry['value'] !== null && $entry['unit'])
                                        <span class="latin-numerals">· {{ $entry['value'] }} {{ $entry['unit'] }}</span>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endforeach
    @endif
</x-report-sheet>
