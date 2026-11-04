<?php

namespace Tests\Feature\Library;

use App\Actions\LendLibraryBook;
use App\Actions\ReturnLibraryBook;
use App\Actions\SaveLibrarySettings;
use App\Enums\BadgeMetric;
use App\Enums\ReadingLevel;
use App\Models\Badge;
use App\Models\CourseCircle;
use App\Models\Enrollment;
use App\Models\LibraryBook;
use App\Models\LibraryChallenge;
use App\Models\LibraryChallengeCompletion;
use App\Models\LibraryLoan;
use App\Models\LibraryShelf;
use App\Models\Student;
use App\Models\StudentBadge;
use App\Queries\LibraryLeaderboardQuery;
use App\Queries\StudentPointsQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use RuntimeException;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * المكتبة — م.10.2: الصيغةُ المركّبة، والتجميد، وشروطُ الإعارة، والتحدّيات، والمصدرُ السادس،
 * ولوحةُ التميّز بمستويات الحلقات.
 */
class LibraryTest extends TestCase
{
    use BuildsInstitute, RefreshDatabase;

    private LibraryShelf $novels;

    private CourseCircle $primary;

    private CourseCircle $prep;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildInstitute();
        app(SaveLibrarySettings::class)->handle($this->institute, ['enabled' => true]);
        $this->institute->refresh();

        $this->novels = LibraryShelf::query()->where('institute_id', $this->institute->id)->where('name', 'قصص وروايات اليافعين')->sole();
        $this->primary = $this->makeCourseCircle('الصدّيق');
        $this->prep = $this->makeCourseCircle('الفاروق');
        $this->primary->circle->update(['level' => 'ابتدائي']);
        $this->prep->circle->update(['level' => 'إعدادي']);
    }

    public function test_enabling_the_library_seeds_the_starting_shelves_once(): void
    {
        $this->assertSame(5, LibraryShelf::query()->where('institute_id', $this->institute->id)->count());

        app(SaveLibrarySettings::class)->handle($this->institute, ['enabled' => true]);

        $this->assertSame(5, LibraryShelf::query()->where('institute_id', $this->institute->id)->count());
    }

    public function test_the_composite_formula_and_a_return_without_evaluation(): void
    {
        $student = $this->studentIn($this->primary);
        $book = $this->book(pages: 160);

        // أساسُ الروايات 10 × التلخيص 2 + ⌊160 ÷ 20⌋ + الالتزام 5 = 33
        $loan = $this->lendAndReturn($book, $student, ReadingLevel::Summary);
        $this->assertSame(33.0, (float) $loan->points);
        $this->assertEquals(['base' => 10.0, 'multiplier' => 2.0, 'level' => 20.0, 'pages' => 8.0, 'on_time' => 5.0, 'total' => 33.0], $loan->points_breakdown);

        // سقفُ الصفحات (20) ومتأخّرٌ بلا نقاط التزام: 10 × 1 + 20 = 30
        $long = $this->lendAndReturn($this->book(pages: 900), $student, ReadingLevel::Read, onTime: false);
        $this->assertSame(30.0, (float) $long->points);

        $this->assertSame(0.0, (float) $this->lendAndReturn($this->book(), $this->studentIn($this->primary), ReadingLevel::Returned)->points);
    }

    public function test_points_are_frozen_and_a_correction_recomputes_that_loan_alone(): void
    {
        $student = $this->studentIn($this->primary);
        $loan = $this->lendAndReturn($this->book(pages: 0), $student, ReadingLevel::Read);
        $this->assertSame(15.0, (float) $loan->points);

        $this->novels->update(['base_points' => 50]);
        $this->assertSame(15.0, (float) $loan->refresh()->points);

        app(ReturnLibraryBook::class)->correct($loan, ['level' => 'activity', 'on_time' => true]);
        $this->assertSame(180.0, (float) $loan->refresh()->points, 'الأساسُ الجديد 50 × 3.5 + 5');
    }

    public function test_lending_rules(): void
    {
        $lend = app(LendLibraryBook::class);
        $student = $this->studentIn($this->primary);

        $reference = $this->book(['loanable' => false]);
        $this->assertThrows(fn () => $lend->handle($reference, $student), RuntimeException::class, 'للمطالعة داخل المكتبة');

        $single = $this->book();
        $lend->handle($single, $this->studentIn($this->primary));
        $this->assertThrows(fn () => $lend->handle($single, $student), RuntimeException::class, 'كلُّها مُعارة');

        $twoCopies = $this->book(['copies' => 2]);
        $lend->handle($twoCopies, $student);
        $lend->handle($this->book(), $student);
        $this->assertThrows(fn () => $lend->handle($twoCopies, $student), RuntimeException::class, 'الحدُّ 2');

        $loan = LibraryLoan::query()->where('student_id', $student->id)->first();
        $this->assertSame(14, (int) $loan->loaned_on->diffInDays($loan->due_on));
    }

    public function test_a_challenge_completes_once_and_its_reward_joins_the_library_source(): void
    {
        $student = $this->studentIn($this->primary);
        LibraryChallenge::factory()->create(['institute_id' => $this->institute->id, 'target_books' => 2, 'reward_points' => 20]);
        LibraryChallenge::factory()->create(['institute_id' => $this->institute->id, 'title' => 'للإعدادي', 'target_books' => 1, 'circle_level' => 'إعدادي']);

        $this->lendAndReturn($this->book(pages: 0), $student, ReadingLevel::Read);
        $this->assertSame(0, $student->refresh()->hasMany(LibraryChallengeCompletion::class)->count());

        $this->lendAndReturn($this->book(pages: 0), $student, ReadingLevel::Read);
        $this->lendAndReturn($this->book(pages: 0), $student, ReadingLevel::Read);

        $completions = LibraryChallengeCompletion::query()->where('student_id', $student->id)->get();
        $this->assertCount(1, $completions, 'تحدّي الإعدادي ليس لطالب الابتدائي، والأوّلُ مرّةً واحدة');

        $today = Carbon::today()->toDateString();
        $totals = app(StudentPointsQuery::class)->forStudent($student, $today, $today);
        $this->assertSame(65.0, $totals['library'], '3 × 15 + مكافأة 20');
        $this->assertSame(65.0, $totals['total']);
    }

    public function test_the_institute_can_keep_library_points_out_of_the_total(): void
    {
        $student = $this->studentIn($this->primary);
        $this->lendAndReturn($this->book(pages: 0), $student, ReadingLevel::Read);
        app(SaveLibrarySettings::class)->handle($this->institute, ['count_in_total' => false]);

        $today = Carbon::today()->toDateString();
        $totals = app(StudentPointsQuery::class)->forStudent($student->refresh(), $today, $today);

        $this->assertSame(0.0, $totals['library']);
        $this->assertSame(0.0, $totals['total']);
    }

    public function test_a_library_milestone_is_awarded_on_return(): void
    {
        Badge::factory()->milestone(BadgeMetric::LibraryBooks, 1)->create(['institute_id' => $this->institute->id, 'name' => 'أوّل كتاب']);
        $student = $this->studentIn($this->primary);

        $this->lendAndReturn($this->book(), $student, ReadingLevel::Returned);
        $this->assertSame(0, StudentBadge::query()->count(), 'إرجاعٌ دون تقييم ليس كتاباً مقروءاً');

        $this->lendAndReturn($this->book(), $student, ReadingLevel::Read);
        $this->assertSame('أوّل كتاب', StudentBadge::query()->sole()->badge->name);
    }

    public function test_the_leaderboard_is_split_by_circle_level_and_cut_at_each_levels_top(): void
    {
        app(SaveLibrarySettings::class)->handle($this->institute, ['leaderboard' => ['top_default' => 5, 'top_per_level' => ['ابتدائي' => 2]]]);

        $readers = collect(range(1, 3))->map(fn () => $this->studentIn($this->primary));
        $prepReader = $this->studentIn($this->prep);

        foreach ($readers as $index => $reader) {
            foreach (range(0, $index) as $_) {
                $this->lendAndReturn($this->book(pages: 0), $reader, ReadingLevel::Read);
            }
        }
        $this->lendAndReturn($this->book(pages: 0), $prepReader, ReadingLevel::Read);

        $last = $readers->first();
        $board = app(LibraryLeaderboardQuery::class)->build($this->institute->refresh(), 'month', $last);

        $this->assertSame(['ابتدائي', 'إعدادي'], array_column($board['levels'], 'level'));
        $primary = $board['levels'][0];
        $this->assertSame(2, $primary['top']);
        $this->assertSame(3, $primary['readers']);
        $this->assertSame([$readers[2]->full_name, $readers[1]->full_name], array_column($primary['entries'], 'name'));
        $this->assertSame(['level' => 'ابتدائي', 'rank' => 3, 'of' => 3, 'points' => 15.0, 'books' => 1], $board['me']);

        app(SaveLibrarySettings::class)->handle($this->institute, ['leaderboard' => ['names' => false]]);
        $hidden = app(LibraryLeaderboardQuery::class)->build($this->institute->refresh(), 'month', $last);
        $this->assertSame([null, null], array_column($hidden['levels'][0]['entries'], 'name'));
    }

    private function studentIn(CourseCircle $courseCircle): Student
    {
        $student = Student::factory()->create(['institute_id' => $this->institute->id]);
        Enrollment::factory()->create(['course_circle_id' => $courseCircle->id, 'student_id' => $student->id]);

        return $student->refresh();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function book(array $attributes = [], int $pages = 160): LibraryBook
    {
        return LibraryBook::factory()->create([
            'institute_id' => $this->institute->id,
            'library_shelf_id' => $this->novels->id,
            'pages' => $pages,
            ...$attributes,
        ]);
    }

    private function lendAndReturn(LibraryBook $book, Student $student, ReadingLevel $level, bool $onTime = true): LibraryLoan
    {
        $loan = app(LendLibraryBook::class)->handle($book, $student);

        return app(ReturnLibraryBook::class)->handle($loan, ['level' => $level->value, 'on_time' => $onTime]);
    }
}
