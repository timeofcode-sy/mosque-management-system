<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\SetInstituteStatus;
use App\Actions\UpdateInstitutePlan;
use App\Enums\InstituteStatus;
use App\Http\Controllers\Controller;
use App\Models\Institute;
use App\Models\InstituteEvent;
use App\Support\InstituteDatabase;
use App\Support\InstituteFeatures;
use App\Support\InstituteLimits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * ✅ م.11.5d — «حساب المعهد في نزلاً» للتطبيق: الحالةُ والحدودُ والاستهلاكُ والميزاتُ وآخرُ القرارات — خلف
 * `institutes.manage`، والأفعالُ نفسُها التي تستعملها اللوحة (SetInstituteStatus و UpdateInstitutePlan).
 */
class InstitutePlanController extends Controller
{
    public function show(string $uuid): JsonResponse
    {
        return response()->json(['data' => $this->payload($this->institute($uuid))]);
    }

    public function update(Request $request, string $uuid, UpdateInstitutePlan $plan): JsonResponse
    {
        $validated = $request->validate([
            'limits' => ['array'],
            'limits.*' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'features' => ['array'],
            'features.*' => ['boolean'],
        ]);

        $institute = $this->institute($uuid);

        return $this->attempt(fn () => $plan->handle(
            $request->user(),
            $institute,
            $validated['limits'] ?? $institute->limits ?? [],
            $validated['features'] ?? $institute->features ?? [],
        ), $institute);
    }

    public function status(Request $request, string $uuid, SetInstituteStatus $action): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::enum(InstituteStatus::class)],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $institute = $this->institute($uuid);

        return $this->attempt(fn () => $action->handle(
            $request->user(),
            $institute,
            InstituteStatus::from($validated['status']),
            $validated['reason'] ?? null,
        ), $institute);
    }

    private function institute(string $uuid): Institute
    {
        return Institute::withTrashed()->where('uuid', $uuid)->firstOrFail();
    }

    private function attempt(callable $callback, Institute $institute): JsonResponse
    {
        try {
            $callback();
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['data' => $this->payload($institute->refresh())]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Institute $institute): array
    {
        $usage = is_file(app(InstituteDatabase::class)->path($institute)) || ! InstituteDatabase::isPerInstitute()
            ? app(InstituteDatabase::class)->run($institute, fn (): array => collect(InstituteLimits::KEYS)
                ->mapWithKeys(fn (string $key): array => [$key => InstituteLimits::usage($institute, $key)])
                ->all())
            : array_fill_keys(InstituteLimits::KEYS, 0);

        return [
            'uuid' => $institute->uuid,
            'name' => $institute->name,
            'status' => $institute->status->value,
            'status_label' => $institute->status->label(),
            'suspended_reason' => $institute->suspended_reason,
            'source' => $institute->source,
            'signed_up_at' => $institute->signed_up_at?->toIso8601String(),
            'last_activity_at' => $institute->last_activity_at?->toIso8601String(),
            'limits' => collect(InstituteLimits::KEYS)->map(fn (string $key): array => [
                'key' => $key,
                'label' => InstituteLimits::label($key),
                'limit' => InstituteLimits::limitOf($institute, $key),
                'usage' => $usage[$key],
            ])->all(),
            'features' => collect(InstituteFeatures::catalog())->map(fn (array $definition, string $feature): array => [
                'key' => $feature,
                'label' => $definition['label'],
                'enabled' => InstituteFeatures::enabled($institute, $feature),
            ])->values()->all(),
            'events' => $institute->events()->with('actor')->limit(20)->get()->map(fn (InstituteEvent $event): array => [
                'event' => $event->event,
                'label' => $event->label(),
                'data' => $event->data,
                'actor' => $event->actor?->name,
                'created_at' => $event->created_at?->toIso8601String(),
            ])->all(),
        ];
    }
}
