<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\ImportLibraryCsv;
use App\Actions\ImportLibraryFile;
use App\Actions\LendLibraryBook;
use App\Actions\ReplaceStoredImage;
use App\Actions\ReturnLibraryBook;
use App\Actions\SaveLibraryBook;
use App\Actions\SaveLibraryChallenge;
use App\Actions\SaveLibrarySettings;
use App\Actions\SaveLibraryShelf;
use App\Enums\ReadingLevel;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\LibraryBookResource;
use App\Http\Resources\V1\LibraryLoanResource;
use App\Http\Resources\V1\ReaderProfileResource;
use App\Models\Circle;
use App\Models\Institute;
use App\Models\LibraryBook;
use App\Models\LibraryChallenge;
use App\Models\LibraryLoan;
use App\Models\LibraryShelf;
use App\Models\Student;
use App\Queries\LibraryCatalogQuery;
use App\Queries\LibraryHubQuery;
use App\Queries\LibraryLeaderboardQuery;
use App\Queries\ReaderProfileQuery;
use App\Support\ApiScope;
use App\Support\BadgeSettings;
use App\Support\LibraryForm;
use App\Support\LibraryPoints;
use App\Support\LibrarySettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * بابُ المكتبة في برنامج الإدارة — م.10.2. REST مباشر كالإعلانات: الإعارةُ والإرجاعُ عند مكتب
 * المكتبة متّصلان بطبعهما، ولا يُصفّان أوف-لاين.
 *
 * كلُّها خلف `library.manage`، والمكتبةُ الموقوفة تعيد 404 إلا `overview` الذي يقول إنها موقوفة.
 */
class LibraryAdminController extends Controller
{
    public function overview(Request $request, LibraryCatalogQuery $catalog): JsonResponse
    {
        $institute = $this->institute($request);
        $settings = LibrarySettings::for($institute);

        return response()->json(['data' => [
            'enabled' => $settings->enabled(),
            'settings' => $settings->toArray(),
            'badges' => BadgeSettings::for($institute)->toArray(),
            'levels' => Circle::LEVELS,
            'next_book_code' => $catalog->nextCode($institute),
            'counts' => $settings->enabled() ? $catalog->overview($institute) : null,
            'shelves' => $this->shelvesOf($institute),
        ]]);
    }

    /**
     * ما تعرضه البوّابةُ تحت أبوابها — بأرقام `LibraryHubQuery` نفسها التي تعرضها اللوحة.
     */
    public function hub(Request $request, LibraryHubQuery $hub): JsonResponse
    {
        $institute = $this->enabledInstitute($request);
        $challenge = $hub->challenge($institute);

        return response()->json(['data' => [
            'month' => $hub->month($institute),
            'due_soon' => LibraryLoanResource::collection($hub->dueSoon($institute)),
            'recent' => LibraryLoanResource::collection($hub->recent($institute)),
            'popular' => $hub->popular($institute)->map(fn (LibraryBook $book): array => [
                ...(new LibraryBookResource($book))->resolve($request),
                'reads_count' => $book->reads_count,
            ]),
            'leaders' => $hub->leaders($institute),
            'challenge' => $challenge === null ? null : ['title' => $challenge->title, 'completions_count' => $challenge->completions_count],
            'recent_readers' => $hub->recentReaders($institute)->map(fn (Student $student): array => $this->readerPayload($student)),
        ]]);
    }

    /**
     * قرّاءٌ باسمهم أو رقمهم لخطوة الإعارة الأولى، ومع كلٍّ ما معه الآن.
     */
    public function students(Request $request, LibraryHubQuery $hub): JsonResponse
    {
        $students = $hub->matchingReaders($this->enabledInstitute($request), (string) $request->query('q', ''));

        return response()->json(['data' => $students->map(fn (Student $student): array => $this->readerPayload($student))]);
    }

    /**
     * التفعيلُ والصيغةُ واللوحة — لمن يملك إعدادات المعهد (مديره)، لا لأمين المكتبة وحده:
     * معاملاتُ النقاط تمسّ مجموعَ كلّ طالب.
     */
    public function updateSettings(Request $request, SaveLibrarySettings $save): JsonResponse
    {
        abort_unless($request->user()->can('settings.manage'), 403, 'إعداداتُ المكتبة لمدير المعهد.');

        $validated = $request->validate([
            ...LibraryForm::settingsRules(),
            'badges.week_ends_on' => ['nullable', 'integer', 'min:0', 'max:6'],
            'badges.notify' => ['nullable', 'boolean'],
        ]);

        $save->handle($this->institute($request), (array) ($validated['library'] ?? []), $validated['badges'] ?? null);

        return $this->overview($request, app(LibraryCatalogQuery::class));
    }

    public function storeShelf(Request $request, SaveLibraryShelf $save): JsonResponse
    {
        $institute = $this->enabledInstitute($request);
        $shelf = $save->handle($institute, $request->validate(LibraryForm::shelfRules()));

        return response()->json(['data' => $this->shelfPayload($shelf)], 201);
    }

    public function updateShelf(Request $request, string $uuid, SaveLibraryShelf $save): JsonResponse
    {
        $institute = $this->enabledInstitute($request);
        $shelf = LibraryShelf::query()->where('institute_id', $institute->id)->where('uuid', $uuid)->firstOrFail();

        return response()->json(['data' => $this->shelfPayload($save->handle($institute, $request->validate(LibraryForm::shelfRules()), $shelf))]);
    }

    public function destroyShelf(Request $request, string $uuid): JsonResponse
    {
        $institute = $this->enabledInstitute($request);
        $shelf = LibraryShelf::query()->where('institute_id', $institute->id)->where('uuid', $uuid)->firstOrFail();

        if ($shelf->books()->exists()) {
            throw ValidationException::withMessages(['shelf' => 'في هذا التصنيف كتبٌ — انقلها إلى تصنيفٍ آخر أولاً.']);
        }

        $shelf->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }

    public function books(Request $request, LibraryCatalogQuery $catalog): JsonResponse
    {
        $books = $catalog->search($this->enabledInstitute($request), $request->only(['q', 'shelf', 'status', 'loanable', 'sort']), min(100, max(10, (int) $request->query('per_page', 30))));

        return LibraryBookResource::collection($books)->response();
    }

    /**
     * نسخةُ ملف المكتبة القديم (JSON) أو فهرسٌ CSV — كما في «استيراد» باللوحة.
     */
    public function import(Request $request, ImportLibraryFile $import): JsonResponse
    {
        $institute = $this->enabledInstitute($request);
        $validated = $request->validate(['file' => ['required', 'file', 'max:10240', 'mimes:json,csv,txt']], attributes: ['file' => 'الملف']);

        try {
            return response()->json(['data' => $import->handle($institute, (string) file_get_contents($validated['file']->getRealPath()))]);
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['file' => $exception->getMessage()]);
        }
    }

    public function export(Request $request): Response
    {
        return response(ImportLibraryCsv::export($this->enabledInstitute($request)), 200, ['Content-Type' => 'text/csv; charset=utf-8']);
    }

    public function storeBook(Request $request, SaveLibraryBook $save): JsonResponse
    {
        $institute = $this->enabledInstitute($request);
        $book = $save->handle($institute, $request->validate(LibraryForm::bookRules($institute)));

        return response()->json(['data' => new LibraryBookResource($book->load('shelf')->loadCount('openLoans'))], 201);
    }

    public function updateBook(Request $request, string $uuid, SaveLibraryBook $save): JsonResponse
    {
        $institute = $this->enabledInstitute($request);
        $book = $this->book($institute, $uuid);
        $book = $save->handle($institute, $request->validate(LibraryForm::bookRules($institute, $book)), $book);

        return response()->json(['data' => new LibraryBookResource($book->load('shelf')->loadCount('openLoans'))]);
    }

    public function destroyBook(Request $request, string $uuid): JsonResponse
    {
        $book = $this->book($this->enabledInstitute($request), $uuid);

        if ($book->openLoans()->exists()) {
            throw ValidationException::withMessages(['book' => 'الكتاب مُعارٌ الآن — سجّل إرجاعه قبل حذفه.']);
        }

        $book->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }

    public function storeCover(Request $request, string $uuid, ReplaceStoredImage $images): JsonResponse
    {
        $book = $this->book($this->enabledInstitute($request), $uuid);
        $validated = $request->validate(ReplaceStoredImage::rules(), attributes: ['image' => 'الغلاف']);

        return response()->json(['data' => [
            'cover_path' => $images->store($book, 'cover_path', 'books', $request->file('image'), $validated['upload_uuid'] ?? null),
        ]]);
    }

    public function destroyCover(Request $request, string $uuid, ReplaceStoredImage $images): JsonResponse
    {
        $images->remove($this->book($this->enabledInstitute($request), $uuid), 'cover_path');

        return response()->json(['data' => ['cover_path' => null]]);
    }

    /**
     * الإعاراتُ الجارية (المتأخرةُ أولاً) أو المُرجَعة (الأحدثُ أولاً)، بحثاً بالكتاب أو الطالب.
     */
    public function loans(Request $request): JsonResponse
    {
        $institute = $this->enabledInstitute($request);
        $returned = $request->query('status') === 'returned';
        $q = trim((string) $request->query('q', ''));

        $loans = LibraryLoan::query()
            ->whereHas('student', fn ($query) => $query->where('institute_id', $institute->id))
            ->when($returned, fn ($query) => $query->returned()->orderByDesc('returned_on'), fn ($query) => $query->open()->orderBy('due_on'))
            ->when($request->query('student'), fn ($query, $uuid) => $query->whereHas('student', fn ($student) => $student->where('uuid', $uuid)))
            ->when($q !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->whereHas('book', fn ($book) => $book->where('title', 'like', "%{$q}%")->orWhere('code', 'like', "%{$q}%"))
                ->orWhereHas('student', fn ($student) => $student->where('first_name', 'like', "%{$q}%")->orWhere('family_name', 'like', "%{$q}%"))))
            ->with(['book.shelf', 'student:id,uuid,first_name,father_name,family_name'])
            ->paginate(min(100, max(10, (int) $request->query('per_page', 50))));

        return LibraryLoanResource::collection($loans)->response();
    }

    public function lend(Request $request, LendLibraryBook $lend): JsonResponse
    {
        $institute = $this->enabledInstitute($request);
        $validated = $request->validate([
            'book_uuid' => ['required', 'uuid'],
            'student_uuid' => ['required', 'uuid'],
            'days' => ['nullable', 'integer', 'min:1', 'max:90'],
        ]);

        $book = $this->book($institute, $validated['book_uuid']);
        $student = Student::query()->where('institute_id', $institute->id)->where('uuid', $validated['student_uuid'])->firstOrFail();

        try {
            $loan = $lend->handle($book, $student, $request->user(), $validated['days'] ?? null);
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['book_uuid' => $exception->getMessage()]);
        }

        return response()->json(['data' => new LibraryLoanResource($loan->load('book.shelf', 'student'))], 201);
    }

    /**
     * نقاطُ كلّ مستوى إنجاز لهذه الإعارة، في موعدها وبعده: تتبدّل المعاينةُ على الشاشة بلا طلبٍ جديد.
     */
    public function previewLoan(Request $request, string $uuid): JsonResponse
    {
        $institute = $this->enabledInstitute($request);
        $loan = $this->loan($institute, $uuid)->load('book.shelf');
        $settings = LibrarySettings::for($institute);

        return response()->json(['data' => [
            'on_time' => ! $loan->isOverdue(),
            'levels' => array_map(fn (ReadingLevel $level): array => [
                'value' => $level->value,
                'label' => $level->label(),
                'multiplier' => $settings->levelMultiplier($level),
                'on_time' => LibraryPoints::for($loan->book, $level, true, $settings),
                'late' => LibraryPoints::for($loan->book, $level, false, $settings),
            ], ReadingLevel::cases()),
        ]]);
    }

    public function returnLoan(Request $request, string $uuid, ReturnLibraryBook $return): JsonResponse
    {
        $loan = $this->loan($this->enabledInstitute($request), $uuid);

        try {
            $return->handle($loan, $request->validate(LibraryForm::returnRules()), $request->user());
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['level' => $exception->getMessage()]);
        }

        return response()->json(['data' => new LibraryLoanResource($loan->refresh()->load('book.shelf', 'student'))]);
    }

    public function correctLoan(Request $request, string $uuid, ReturnLibraryBook $return): JsonResponse
    {
        $loan = $this->loan($this->enabledInstitute($request), $uuid);

        try {
            $return->correct($loan, $request->validate(LibraryForm::returnRules()));
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['level' => $exception->getMessage()]);
        }

        return response()->json(['data' => new LibraryLoanResource($loan->refresh()->load('book.shelf', 'student'))]);
    }

    /**
     * إلغاءُ إعارةٍ سُجّلت خطأً — حذفٌ ليّن يصل الأجهزةَ حذفاً، وتسقط نقاطُها من المجموع.
     */
    public function destroyLoan(Request $request, string $uuid): JsonResponse
    {
        $this->loan($this->enabledInstitute($request), $uuid)->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }

    public function challenges(Request $request): JsonResponse
    {
        $institute = $this->enabledInstitute($request);

        $challenges = LibraryChallenge::query()
            ->where('institute_id', $institute->id)
            ->with('shelf')
            ->withCount('completions')
            ->orderByDesc('ends_on')
            ->get();

        return response()->json(['data' => $challenges->map(fn (LibraryChallenge $challenge): array => $this->challengePayload($challenge))]);
    }

    public function storeChallenge(Request $request, SaveLibraryChallenge $save): JsonResponse
    {
        $institute = $this->enabledInstitute($request);
        $challenge = $save->handle($institute, $request->validate(LibraryForm::challengeRules($institute)));

        return response()->json(['data' => $this->challengePayload($challenge->load('shelf')->loadCount('completions'))], 201);
    }

    public function updateChallenge(Request $request, string $uuid, SaveLibraryChallenge $save): JsonResponse
    {
        $institute = $this->enabledInstitute($request);
        $challenge = LibraryChallenge::query()->where('institute_id', $institute->id)->where('uuid', $uuid)->firstOrFail();
        $challenge = $save->handle($institute, $request->validate(LibraryForm::challengeRules($institute)), $challenge);

        return response()->json(['data' => $this->challengePayload($challenge->load('shelf')->loadCount('completions'))]);
    }

    public function destroyChallenge(Request $request, string $uuid): JsonResponse
    {
        $institute = $this->enabledInstitute($request);
        LibraryChallenge::query()->where('institute_id', $institute->id)->where('uuid', $uuid)->firstOrFail()->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }

    /**
     * لوحةُ التميّز كاملةً للطاقم: كلُّ القرّاء في كلّ مستوى بأسمائهم (لا قطعَ عند N).
     */
    public function leaderboard(Request $request, LibraryLeaderboardQuery $board): JsonResponse
    {
        return response()->json(['data' => $board->build($this->enabledInstitute($request), (string) $request->query('period', 'month'), forStaff: true)]);
    }

    public function reader(Request $request, string $uuid, ReaderProfileQuery $profile): JsonResponse
    {
        $institute = $this->enabledInstitute($request);
        $student = Student::query()->where('institute_id', $institute->id)->where('uuid', $uuid)->firstOrFail();

        return response()->json(['data' => new ReaderProfileResource($profile->for($student))]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function shelvesOf(Institute $institute): array
    {
        return LibraryShelf::query()
            ->where('institute_id', $institute->id)
            ->withCount('books')
            ->orderBy('sort_order')
            ->get()
            ->map(fn (LibraryShelf $shelf): array => $this->shelfPayload($shelf))
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function shelfPayload(LibraryShelf $shelf): array
    {
        return [
            'uuid' => $shelf->uuid,
            'name' => $shelf->name,
            'base_points' => (float) $shelf->base_points,
            'color' => $shelf->color,
            'is_reference' => (bool) $shelf->is_reference,
            'sort_order' => $shelf->sort_order,
            'books_count' => $shelf->books_count ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function readerPayload(Student $student): array
    {
        return [
            'uuid' => $student->uuid,
            'name' => $student->full_name,
            'first_name' => $student->first_name,
            'registration_no' => $student->registration_no,
            'photo_path' => $student->photo_path,
            'open_loans' => $student->open_loans_count ?? null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function challengePayload(LibraryChallenge $challenge): array
    {
        return [
            'uuid' => $challenge->uuid,
            'title' => $challenge->title,
            'description' => $challenge->description,
            'starts_on' => $challenge->starts_on->toDateString(),
            'ends_on' => $challenge->ends_on->toDateString(),
            'target_books' => $challenge->target_books,
            'target_pages' => $challenge->target_pages,
            'shelf_uuid' => $challenge->shelf?->uuid,
            'shelf' => $challenge->shelf?->name,
            'circle_level' => $challenge->circle_level,
            'reward_points' => (float) $challenge->reward_points,
            'completions_count' => $challenge->completions_count ?? null,
        ];
    }

    private function book(Institute $institute, string $uuid): LibraryBook
    {
        return LibraryBook::query()->where('institute_id', $institute->id)->where('uuid', $uuid)->firstOrFail();
    }

    private function loan(Institute $institute, string $uuid): LibraryLoan
    {
        return LibraryLoan::query()
            ->where('uuid', $uuid)
            ->whereHas('student', fn ($query) => $query->where('institute_id', $institute->id))
            ->firstOrFail();
    }

    private function enabledInstitute(Request $request): Institute
    {
        $institute = $this->institute($request);

        abort_unless(LibrarySettings::for($institute)->enabled(), 404, 'المكتبة غير مفعّلة في هذا المعهد.');

        return $institute;
    }

    private function institute(Request $request): Institute
    {
        return ApiScope::for($request->user())->institute();
    }
}
