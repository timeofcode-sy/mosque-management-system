<?php

namespace App\Actions;

use App\Models\Institute;
use App\Models\LibraryBook;
use App\Models\LibraryShelf;
use Illuminate\Support\Collection;

/**
 * يستورد فهرساً من CSV — م.10.3: تصديرُ ملف المكتبة القديم (الرمز، العنوان، المؤلف، الرف، الصفحات،
 * قابل_للإعارة، ملاحظات)، أو تصديرُ تطبيق Book Catalogue (title، author_details، bookshelf، pages).
 *
 * ما سبق رمزُه يُترك، والتصنيفُ المجهول يُنشأ. ويُعاد الملفُّ نفسُه بلا تكرار.
 */
class ImportLibraryCsv
{
    /**
     * أعمدةُ التصدير — بترتيب ملف المكتبة القديم فيعود إليه ما خرج منه.
     */
    public const HEADERS = ['الرمز', 'العنوان', 'المؤلف', 'الرف', 'الصفحات', 'قابل_للإعارة', 'ملاحظات'];

    /**
     * @return array{books: int, shelves: int, skipped: int}
     */
    public function handle(Institute $institute, string $contents): array
    {
        $rows = $this->rows($contents);

        if ($rows->isEmpty()) {
            return ['books' => 0, 'shelves' => 0, 'skipped' => 0];
        }

        $shelves = LibraryShelf::query()->where('institute_id', $institute->id)->get()->keyBy('name');
        $codes = LibraryBook::withTrashed()->where('institute_id', $institute->id)->pluck('code')->flip();
        $fallbackShelf = $shelves->first();
        $created = ['books' => 0, 'shelves' => 0, 'skipped' => 0];
        $next = LibraryBook::withTrashed()->where('institute_id', $institute->id)->count();

        foreach ($rows as $row) {
            $title = trim($row['العنوان'] ?? $row['title'] ?? '');

            if ($title === '') {
                continue;
            }

            $code = trim($row['الرمز'] ?? $row['id'] ?? $row['code'] ?? '') ?: (string) ++$next;

            if ($codes->has($code)) {
                $created['skipped']++;

                continue;
            }

            $shelfName = trim($row['الرف'] ?? $row['bookshelf'] ?? '');
            $shelf = $shelfName === '' ? $fallbackShelf : $shelves->get($shelfName);

            if ($shelf === null && $shelfName !== '') {
                $shelf = $shelves[$shelfName] = LibraryShelf::create([
                    'institute_id' => $institute->id,
                    'name' => $shelfName,
                    'base_points' => 10,
                    'sort_order' => (int) $shelves->max('sort_order') + 10,
                ]);
                $created['shelves']++;
            }

            $loanable = trim($row['قابل_للإعارة'] ?? 'نعم');

            LibraryBook::create([
                'institute_id' => $institute->id,
                'library_shelf_id' => $shelf?->id,
                'code' => $code,
                'title' => $title,
                'author' => trim($row['المؤلف'] ?? $row['author_details'] ?? $row['author'] ?? '') ?: null,
                'pages' => (int) ($row['الصفحات'] ?? $row['pages'] ?? 0),
                'loanable' => ! in_array(mb_strtolower($loanable), ['لا', 'false', '0', 'no'], true),
                'notes' => trim($row['ملاحظات'] ?? $row['notes'] ?? '') ?: null,
            ]);

            $codes[$code] = true;
            $created['books']++;
        }

        return $created;
    }

    /**
     * @return Collection<int, array<string, string>>
     */
    private function rows(string $contents): Collection
    {
        $contents = preg_replace('/^\x{FEFF}/u', '', $contents) ?? $contents;
        $lines = array_values(array_filter(preg_split('/\r\n|\n|\r/', $contents) ?: [], fn (string $line): bool => trim($line) !== ''));

        if (count($lines) < 2) {
            return new Collection;
        }

        $headers = array_map(fn (string $header): string => mb_strtolower(trim($header)), str_getcsv(array_shift($lines)));

        return collect($lines)->map(function (string $line) use ($headers): array {
            $cells = str_getcsv($line);

            return array_combine($headers, array_pad(array_slice($cells, 0, count($headers)), count($headers), ''));
        });
    }

    /**
     * الفهرسُ كاملاً CSV بأعمدة ملف المكتبة القديم، مع BOM فيقرؤه Excel عربياً.
     */
    public static function export(Institute $institute): string
    {
        $books = LibraryBook::query()->where('institute_id', $institute->id)->with('shelf')->orderBy('code')->get();
        $quote = fn ($value): string => '"'.str_replace('"', '""', (string) $value).'"';

        $lines = [implode(',', self::HEADERS)];

        foreach ($books as $book) {
            $lines[] = implode(',', array_map($quote, [
                $book->code, $book->title, $book->author, $book->shelf?->name, $book->pages, $book->loanable ? 'نعم' : 'لا', $book->notes,
            ]));
        }

        return "\u{FEFF}".implode("\n", $lines);
    }
}
