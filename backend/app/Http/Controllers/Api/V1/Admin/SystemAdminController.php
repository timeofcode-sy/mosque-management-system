<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\SyncOperation;
use App\Http\Controllers\Controller;
use App\Models\AppRelease;
use App\Models\ChangeLog;
use App\Models\SyncDevice;
use App\Queries\AppUpdateQuery;
use App\Support\ChangeLogPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

/**
 * أدواتُ المبرمج في التطبيق (`system.debug`): الأجهزةُ وسجلُّ التغييرات وإصداراتُ التطبيقات — للقراءة،
 * ومعها نشرُ الإصدار أو سحبُه. ورفعُ ملفّ الإصدار يبقى في الموقع.
 */
class SystemAdminController extends Controller
{
    public function devices(Request $request): JsonResponse
    {
        $search = (string) ($request->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? '');

        $page = SyncDevice::query()
            ->with('user:id,first_name,last_name')
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->where('model', 'like', "%{$search}%")
                ->orWhere('manufacturer', 'like', "%{$search}%")
                ->orWhere('platform', 'like', "%{$search}%")
                ->orWhere('app_version', 'like', "%{$search}%")))
            ->orderByDesc('last_pulled_at')
            ->paginate(30);

        return $this->page($page, fn (SyncDevice $device): array => [
            'uuid' => $device->device_uuid,
            'user' => $device->user?->name,
            'app' => SyncDevice::appLabel($device->app),
            'platform' => $device->platform,
            'model' => trim($device->manufacturer.' '.$device->model) ?: null,
            'os_version' => $device->os_version,
            'app_version' => $device->app_version,
            'app_build' => $device->app_build,
            'pending_ops' => (int) $device->pending_ops,
            'failed_ops' => (int) $device->failed_ops,
            'last_pulled_at' => $device->last_pulled_at?->toIso8601String(),
        ]);
    }

    public function changeLog(Request $request, ChangeLogPresenter $presenter): JsonResponse
    {
        $filters = $request->validate([
            'operation' => ['nullable', Rule::enum(SyncOperation::class)],
            'table' => ['nullable', 'string', 'max:64'],
        ]);

        // بلا عدٍّ لكل السجلّ: قد يبلغ عشراتِ الألوف، والتطبيقُ لا يحتاج إلا «هل بعد هذه صفحة».
        $page = ChangeLog::query()
            ->with('actor:id,first_name,last_name')
            ->when($filters['operation'] ?? null, fn ($query, string $operation) => $query->where('operation', $operation))
            ->when($filters['table'] ?? null, fn ($query, string $table) => $query->where('table_name', $table))
            ->latest('id')
            ->simplePaginate(30);

        $described = $presenter->describe($page->getCollection());

        return response()->json([
            'data' => $page->getCollection()->map(fn (ChangeLog $entry): array => [
                'id' => $entry->id,
                ...$described[$entry->id],
                'operation' => $entry->operation->value,
                'operation_label' => $entry->operation->label(),
                'actor' => $entry->actor?->name,
                'created_at' => $entry->created_at?->toIso8601String(),
            ])->all(),
            'meta' => ['current_page' => $page->currentPage(), 'has_more' => $page->hasMorePages()],
        ]);
    }

    public function releases(AppUpdateQuery $query): JsonResponse
    {
        $overview = $query->overview();

        return response()->json([
            'data' => AppRelease::query()
                ->orderByDesc('build_number')
                ->orderBy('target')
                ->get()
                ->map(fn (AppRelease $release): array => self::release($release))
                ->all(),
            'targets' => collect($overview)->map(fn (array $target): array => [
                'active' => $target['active'],
                'up_to_date' => $target['upToDate'],
            ])->all(),
        ]);
    }

    public function publishRelease(Request $request, string $uuid): JsonResponse
    {
        $publish = (bool) $request->validate(['published' => ['required', 'boolean']])['published'];
        $release = AppRelease::query()->where('uuid', $uuid)->firstOrFail();

        $release->update(['published_at' => $publish ? ($release->published_at ?? now()) : null]);

        return response()->json(['data' => self::release($release)]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function release(AppRelease $release): array
    {
        return [
            'uuid' => $release->uuid,
            'target' => $release->target->value,
            'target_label' => $release->target->label(),
            'version' => $release->version,
            'build_number' => $release->build_number,
            'title' => $release->title,
            'notes' => $release->notes,
            'is_mandatory' => $release->is_mandatory,
            'published_at' => $release->published_at?->toIso8601String(),
        ];
    }

    /**
     * @param  callable(SyncDevice): array<string, mixed>  $payload
     */
    private function page(LengthAwarePaginator $page, callable $payload): JsonResponse
    {
        return response()->json([
            'data' => array_map($payload, $page->items()),
            'meta' => ['current_page' => $page->currentPage(), 'has_more' => $page->hasMorePages(), 'total' => $page->total()],
        ]);
    }
}
