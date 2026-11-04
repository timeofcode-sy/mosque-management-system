<?php

namespace App\Support;

use App\Enums\BadgeCategory;
use App\Enums\BadgeKind;
use App\Enums\BadgeMetric;
use App\Enums\BadgePeriod;
use App\Enums\BadgeScope;
use App\Enums\BadgeTier;
use App\Models\Badge;
use Illuminate\Validation\Rule;

/**
 * قواعدُ استمارة الشارة — م.10.1. مصدرٌ واحد للّوحة و`/admin/badges` فلا تفترق القاعدتان.
 *
 * ما تطلبه الشارة يتبع نوعها: العتبةُ مقياسٌ وحدّ، والأوائلُ مقياسٌ وفترةٌ ونطاق، والانتظامُ
 * مقياسٌ وحدٌّ وفترةٌ وأدنى جلسات، واليدويةُ اسمٌ وحسب. وما لا يخصّ النوعَ يُفرَّغ عند الحفظ
 * (attributes) فلا تبقى في يدويةٍ عتبةٌ قديمة من نوعٍ سابق.
 */
final class BadgeForm
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(?string $kind): array
    {
        $kind = BadgeKind::tryFrom((string) $kind);
        $needsMetric = $kind !== null && $kind !== BadgeKind::Manual;

        return [
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:500'],
            'icon' => ['required', Rule::in(Badge::ICONS)],
            'tier' => ['required', Rule::enum(BadgeTier::class)],
            'category' => ['required', Rule::enum(BadgeCategory::class)],
            'kind' => ['required', Rule::enum(BadgeKind::class)],
            'metric' => [$needsMetric ? 'required' : 'nullable', Rule::enum(BadgeMetric::class)],
            'threshold' => [
                in_array($kind, [BadgeKind::Milestone, BadgeKind::Streak], true) ? 'required' : 'nullable',
                'numeric', 'min:0.01', 'max:100000',
            ],
            'period' => [$kind?->isPeriodic() ? 'required' : 'nullable', Rule::enum(BadgePeriod::class)],
            'scope' => [$kind === BadgeKind::PeriodLeader ? 'required' : 'nullable', Rule::enum(BadgeScope::class)],
            'top_n' => ['nullable', 'integer', 'min:1', 'max:50'],
            'min_value' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'min_sessions' => ['nullable', 'integer', 'min:1', 'max:200'],
            'teacher_can_award' => ['boolean'],
            'is_active' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65000'],
        ];
    }

    /**
     * قيمٌ متحقَّقٌ منها ⇐ أعمدةُ الشارة، بتفريغ ما لا يخصّ النوع.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public static function attributes(array $validated): array
    {
        $kind = BadgeKind::from((string) $validated['kind']);
        $metric = BadgeMetric::tryFrom((string) ($validated['metric'] ?? ''));

        return [
            'name' => trim((string) $validated['name']),
            'description' => blank($validated['description'] ?? null) ? null : trim((string) $validated['description']),
            'icon' => $validated['icon'],
            'tier' => $validated['tier'],
            'category' => $validated['category'],
            'kind' => $kind,
            'metric' => $kind === BadgeKind::Manual ? null : $metric,
            'threshold' => in_array($kind, [BadgeKind::Milestone, BadgeKind::Streak], true) ? $validated['threshold'] : null,
            'period' => $kind->isPeriodic() ? $validated['period'] : null,
            'scope' => $kind === BadgeKind::PeriodLeader ? $validated['scope'] : null,
            'top_n' => $kind === BadgeKind::PeriodLeader ? (int) ($validated['top_n'] ?? 1) : 1,
            'min_value' => $kind === BadgeKind::PeriodLeader && filled($validated['min_value'] ?? null) ? $validated['min_value'] : null,
            'min_sessions' => $kind === BadgeKind::Streak ? (int) ($validated['min_sessions'] ?? 1) : null,
            'teacher_can_award' => $kind === BadgeKind::Manual && (bool) ($validated['teacher_can_award'] ?? false),
            'is_active' => (bool) ($validated['is_active'] ?? true),
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
        ];
    }
}
