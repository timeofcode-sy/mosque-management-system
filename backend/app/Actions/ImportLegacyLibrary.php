<?php

namespace App\Actions;

use App\Enums\ReadingLevel;
use App\Models\Institute;
use App\Models\LibraryBook;
use App\Models\LibraryLoan;
use App\Models\LibraryShelf;
use App\Models\Student;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * يستورد النسخةَ الاحتياطية من ملف المكتبة القديم (`youth_library.html`، زرّ «تصدير نسخة احتياطية
 * كاملة») — م.10.3.
 *
 * التصنيفاتُ والكتبُ كما هي (ما سبق رمزُه في الفهرس يُترك)، والإعاراتُ بنقاطها ومستوياتها كما
 * سُجّلت هناك. وطلابُ الملف أسماءٌ مكتوبة، فيُطابَق كلٌّ باسمه الكامل أو باسمه واسم أبيه في طلاب
 * المعهد؛ ومن لم يُطابَق تُترك إعاراتُه ويُعاد اسمُه ليُصحَّح أو يُسجَّل ثم يُعاد الاستيراد.
 * والاستيرادُ يُعاد بلا ضرر: لا يتكرّر كتابٌ ولا إعارة.
 */
class ImportLegacyLibrary
{
    /**
     * @param  array<string, mixed>  $backup
     * @return array{shelves: int, books: int, loans: int, unmatched: list<string>}
     */
    public function handle(Institute $institute, array $backup): array
    {
        if (! isset($backup['books']) || ! is_array($backup['books'])) {
            throw new RuntimeException('ليس هذا ملفَّ نسخةٍ احتياطية من ملف المكتبة.');
        }

        return DB::transaction(function () use ($institute, $backup): array {
            $shelves = $this->shelves($institute, $backup);
            [$books, $bookIds] = $this->books($institute, $backup, $shelves['map']);
            [$loans, $unmatched] = $this->loans($institute, $backup, $bookIds);

            return ['shelves' => $shelves['created'], 'books' => $books, 'loans' => $loans, 'unmatched' => $unmatched];
        });
    }

    /**
     * @param  array<string, mixed>  $backup
     * @return array{created: int, map: array<string, int>}
     */
    private function shelves(Institute $institute, array $backup): array
    {
        $names = collect((array) ($backup['shelves'] ?? []))
            ->merge(collect($backup['books'])->pluck('shelf'))
            ->filter()
            ->map(fn ($name): string => trim((string) $name))
            ->unique();

        $existing = LibraryShelf::query()->where('institute_id', $institute->id)->get()->keyBy('name');
        $created = 0;
        $order = (int) $existing->max('sort_order');

        foreach ($names as $name) {
            if ($existing->has($name)) {
                continue;
            }

            $base = (float) data_get($backup, "pts.{$name}.0", 10);

            $existing[$name] = LibraryShelf::create([
                'institute_id' => $institute->id,
                'name' => $name,
                'base_points' => $base,
                'is_reference' => str_contains($name, 'مرجع'),
                'sort_order' => $order += 10,
            ]);
            $created++;
        }

        return ['created' => $created, 'map' => $existing->map(fn (LibraryShelf $shelf): int => $shelf->id)->all()];
    }

    /**
     * @param  array<string, mixed>  $backup
     * @param  array<string, int>  $shelves
     * @return array{0: int, 1: array<string, int>}
     */
    private function books(Institute $institute, array $backup, array $shelves): array
    {
        $byCode = LibraryBook::query()->where('institute_id', $institute->id)->get()->keyBy('code');
        $created = 0;
        $ids = [];

        foreach ($backup['books'] as $row) {
            $code = trim((string) ($row['code'] ?? ''));
            $title = trim((string) ($row['title'] ?? ''));

            if ($title === '') {
                continue;
            }

            $code = $code !== '' ? $code : 'م'.Str::lower(Str::random(5));
            $book = $byCode->get($code);

            if ($book === null) {
                $book = LibraryBook::create([
                    'institute_id' => $institute->id,
                    'library_shelf_id' => $shelves[trim((string) ($row['shelf'] ?? ''))] ?? null,
                    'code' => $code,
                    'title' => $title,
                    'author' => blank($row['author'] ?? null) ? null : (string) $row['author'],
                    'pages' => (int) ($row['pages'] ?? 0),
                    'copies' => 1,
                    'loanable' => (bool) ($row['loanable'] ?? true),
                    'notes' => blank($row['notes'] ?? null) ? null : (string) $row['notes'],
                ]);
                $byCode[$code] = $book;
                $created++;
            }

            $ids[(string) ($row['id'] ?? $code)] = $book->id;
        }

        return [$created, $ids];
    }

    /**
     * @param  array<string, mixed>  $backup
     * @param  array<string, int>  $bookIds
     * @return array{0: int, 1: list<string>}
     */
    private function loans(Institute $institute, array $backup, array $bookIds): array
    {
        $members = collect((array) ($backup['members'] ?? []))->keyBy(fn ($member) => (string) ($member['id'] ?? ''));
        $students = Student::query()->where('institute_id', $institute->id)->get();

        $byName = [];

        foreach ($students as $student) {
            $byName[self::normalize($student->full_name)] = $student->id;
            $byName[self::normalize($student->first_name.' '.$student->father_name)] ??= $student->id;
            $byName[self::normalize($student->first_name.' '.$student->family_name)] ??= $student->id;
        }

        $imported = 0;
        $unmatched = [];

        foreach ((array) ($backup['loans'] ?? []) as $row) {
            $bookId = $bookIds[(string) ($row['bookId'] ?? '')] ?? null;
            $name = (string) data_get($members->get((string) ($row['memberId'] ?? '')), 'name', '');
            $studentId = $byName[self::normalize($name)] ?? null;

            if ($bookId === null || blank($row['loanDate'] ?? null)) {
                continue;
            }

            if ($studentId === null) {
                $unmatched[] = $name;

                continue;
            }

            $duplicate = LibraryLoan::withTrashed()
                ->where('library_book_id', $bookId)
                ->where('student_id', $studentId)
                ->whereDate('loaned_on', $row['loanDate'])
                ->exists();

            if ($duplicate) {
                continue;
            }

            $returned = filled($row['returnDate'] ?? null);
            $level = $returned ? [ReadingLevel::Returned, ReadingLevel::Read, ReadingLevel::Summary, ReadingLevel::Activity][(int) ($row['level'] ?? 1)] ?? ReadingLevel::Read : null;

            LibraryLoan::create([
                'library_book_id' => $bookId,
                'student_id' => $studentId,
                'loaned_on' => $row['loanDate'],
                'due_on' => $row['dueDate'] ?? $row['loanDate'],
                'returned_on' => $returned ? $row['returnDate'] : null,
                'level' => $level,
                'on_time' => $returned && ($row['returnDate'] <= ($row['dueDate'] ?? $row['returnDate'])),
                'points' => $returned ? (float) ($row['pointsAwarded'] ?? 0) : 0,
                'points_breakdown' => $returned ? ['imported' => true, 'total' => (float) ($row['pointsAwarded'] ?? 0)] : null,
                'notes' => blank($row['notes'] ?? null) ? null : (string) $row['notes'],
            ]);
            $imported++;
        }

        return [$imported, array_values(array_unique(array_filter($unmatched)))];
    }

    /**
     * اسمٌ للمطابقة: بلا تشكيل ولا تطويل، وبالألف والياء والتاء الموحّدة، ومسافاتٍ مفردة.
     */
    public static function normalize(string $name): string
    {
        $name = preg_replace('/[\x{064B}-\x{065F}\x{0640}]/u', '', $name) ?? $name;
        $name = strtr($name, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ى' => 'ي', 'ة' => 'ه']);

        return trim((string) preg_replace('/\s+/u', ' ', $name));
    }
}
