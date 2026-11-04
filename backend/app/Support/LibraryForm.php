<?php

namespace App\Support;

use App\Enums\ReadingLevel;
use App\Models\Circle;
use App\Models\Institute;
use App\Models\LibraryBook;
use Illuminate\Validation\Rule;

/**
 * قواعدُ استمارات المكتبة — م.10.2. مصدرٌ واحد للّوحة و`/admin/library/*`.
 */
final class LibraryForm
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public static function bookRules(Institute $institute, ?LibraryBook $book = null): array
    {
        return [
            'code' => [
                'required', 'string', 'max:32',
                Rule::unique('library_books', 'code')
                    ->where('institute_id', $institute->id)
                    ->whereNull('deleted_at')
                    ->ignore($book?->id),
            ],
            'title' => ['required', 'string', 'max:200'],
            'author' => ['nullable', 'string', 'max:150'],
            'shelf_uuid' => [
                'required', 'uuid',
                Rule::exists('library_shelves', 'uuid')->where('institute_id', $institute->id)->whereNull('deleted_at'),
            ],
            'pages' => ['nullable', 'integer', 'min:0', 'max:5000'],
            'copies' => ['nullable', 'integer', 'min:1', 'max:200'],
            'loanable' => ['boolean'],
            'age_min' => ['nullable', 'integer', 'min:4', 'max:25'],
            'age_max' => ['nullable', 'integer', 'min:4', 'max:25', 'gte:age_min'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function shelfRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:80'],
            'base_points' => ['required', 'numeric', 'min:0', 'max:1000'],
            'color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'is_reference' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65000'],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function challengeRules(Institute $institute): array
    {
        return [
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'target_books' => ['required', 'integer', 'min:1', 'max:100'],
            'target_pages' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'shelf_uuid' => [
                'nullable', 'uuid',
                Rule::exists('library_shelves', 'uuid')->where('institute_id', $institute->id)->whereNull('deleted_at'),
            ],
            'circle_level' => ['nullable', Rule::in(Circle::LEVELS)],
            'reward_points' => ['required', 'numeric', 'min:0', 'max:1000'],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function returnRules(): array
    {
        return [
            'level' => ['required', Rule::enum(ReadingLevel::class)],
            'on_time' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
            'returned_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function settingsRules(): array
    {
        return [
            'library.enabled' => ['boolean'],
            'library.default_loan_days' => ['integer', 'min:1', 'max:90'],
            'library.max_active_loans' => ['integer', 'min:1', 'max:10'],
            'library.count_in_total' => ['boolean'],
            'library.points.level_multiplier.*' => ['numeric', 'min:0', 'max:20'],
            'library.points.pages_per_point' => ['integer', 'min:1', 'max:500'],
            'library.points.pages_cap' => ['integer', 'min:0', 'max:500'],
            'library.points.on_time' => ['numeric', 'min:0', 'max:100'],
            'library.reader_levels' => ['array', 'size:3'],
            'library.reader_levels.*' => ['integer', 'min:1', 'max:100000'],
            'library.leaderboard.names' => ['boolean'],
            'library.leaderboard.top_default' => ['integer', 'min:1', 'max:50'],
            'library.leaderboard.top_per_level' => ['array'],
            'library.leaderboard.top_per_level.*' => ['integer', 'min:1', 'max:50'],
        ];
    }
}
