<?php

namespace Database\Seeders;

use App\Actions\AwardPeriodBadges;
use App\Actions\AwardStudentBadge;
use App\Actions\EvaluateMilestoneBadges;
use App\Actions\LendLibraryBook;
use App\Actions\ReturnLibraryBook;
use App\Actions\SaveLibrarySettings;
use App\Actions\SeedDefaultBadges;
use App\Enums\EnrollmentStatus;
use App\Enums\ReadingLevel;
use App\Models\Badge;
use App\Models\Enrollment;
use App\Models\Institute;
use App\Models\LibraryBook;
use App\Models\LibraryChallenge;
use App\Models\LibraryLoan;
use App\Models\LibraryShelf;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * المكتبةُ والشارات في المعهد التجريبي — م.10.3: فهرسٌ من كتب ملف المكتبة القديم وأمثالها،
 * وإعاراتٌ مُرجَعة بمستوياتها على مدى شهرين، وإعاراتٌ جارية (منها متأخرة)، وتحدٍّ جارٍ، ثم
 * أوسمةُ العتبات وأوائلُ الفترات المغلقة وبعضُ اليدوية — فتُفتح «مكتبتي» و«إنجازاتي» على بيانات.
 *
 * يعمل بعد التسميع والحضور: أوسمةُ «الأكثر حفظاً» تُحسب منهما.
 */
class DemoLibrarySeeder extends Seeder
{
    /**
     * @var list<array{0: string, 1: string, 2: string, 3: int, 4: int}> الرمز، العنوان، المؤلف، رقم التصنيف، الصفحات
     */
    private const BOOKS = [
        ['ق1', 'جزيرة الكنز', 'روبرت لويس ستيفنسون', 0, 160],
        ['ق2', 'حول العالم في ثمانين يوماً', 'جول فيرن', 0, 185],
        ['ق3', 'رحلات جليفر', 'جوناثان سويفت', 0, 140],
        ['ق4', 'البؤساء (مبسّطة)', 'فيكتور هوغو', 0, 210],
        ['ع1', 'موسوعة الفضاء المصوّرة', 'ناشيونال جيوغرافيك', 1, 110],
        ['ع2', 'عجائب جسم الإنسان', 'دار المعرفة', 1, 96],
        ['ع3', 'مخترعون غيّروا العالم', 'دار المعرفة', 1, 128],
        ['س1', 'رجال حول الرسول', 'خالد محمد خالد', 2, 320],
        ['س2', 'صلاح الدين الأيوبي', 'عبد الرحمن عزّام', 2, 150],
        ['س3', 'قصص الأنبياء للناشئة', 'ابن كثير (مختصر)', 2, 200],
        ['ذ1', 'العادات السبع للمراهقين', 'شون كوفي', 3, 250],
        ['ذ2', 'كيف تذاكر بذكاء', 'دار السلام', 3, 90],
        ['م1', 'معجم المعاني الكبير', 'مجمع اللغة', 4, 850],
    ];

    public function run(Institute $institute, User $admin): void
    {
        app(SaveLibrarySettings::class)->handle($institute, ['enabled' => true]);
        app(SeedDefaultBadges::class)->ensure($institute);
        $institute->refresh();

        $shelves = LibraryShelf::query()->where('institute_id', $institute->id)->orderBy('sort_order')->get()->values();

        $books = collect(self::BOOKS)->map(fn (array $row) => LibraryBook::create([
            'institute_id' => $institute->id,
            'library_shelf_id' => $shelves[$row[3]]->id,
            'code' => $row[0],
            'title' => $row[1],
            'author' => $row[2],
            'pages' => $row[4],
            'copies' => $row[3] === 0 ? 2 : 1,
            'loanable' => ! $shelves[$row[3]]->is_reference,
            'age_min' => 10,
            'age_max' => 17,
        ]))->filter(fn (LibraryBook $book): bool => $book->loanable)->values();

        $readers = Student::query()
            ->whereIn('id', Enrollment::query()->where('status', EnrollmentStatus::Active)->pluck('student_id'))
            ->where('institute_id', $institute->id)
            ->inRandomOrder(7)
            ->limit(18)
            ->get();

        $levels = [ReadingLevel::Read, ReadingLevel::Read, ReadingLevel::Summary, ReadingLevel::Summary, ReadingLevel::Activity, ReadingLevel::Returned];
        $lend = app(LendLibraryBook::class);
        $return = app(ReturnLibraryBook::class);
        mt_srand(7);

        foreach ($readers as $index => $reader) {
            $count = max(1, 5 - intdiv($index, 4));

            for ($i = 0; $i < $count; $i++) {
                $book = $books[($index * 3 + $i) % $books->count()];

                if ($book->openLoans()->count() >= $book->copies) {
                    continue;
                }

                $loanedOn = Carbon::today()->subDays(60 - $i * 12 - ($index % 5))->toDateString();
                $loan = LibraryLoan::create([
                    'library_book_id' => $book->id,
                    'student_id' => $reader->id,
                    'loaned_on' => $loanedOn,
                    'due_on' => Carbon::parse($loanedOn)->addDays(14)->toDateString(),
                    'loaned_by' => $admin->id,
                ]);

                $return->handle($loan, [
                    'level' => $levels[mt_rand(0, count($levels) - 1)]->value,
                    'returned_on' => Carbon::parse($loanedOn)->addDays(mt_rand(6, 17))->min(Carbon::today())->toDateString(),
                    'notes' => $i === 0 ? 'أبدى فهماً جيداً لمحتوى الكتاب.' : null,
                ], $admin);
            }
        }

        // إعاراتٌ جارية: ثلاثٌ في موعدها وواحدةٌ متأخرة.
        foreach ($readers->take(4) as $index => $reader) {
            $book = $books->first(fn (LibraryBook $candidate): bool => $candidate->openLoans()->count() < $candidate->copies);

            if ($book === null) {
                break;
            }

            $lend->handle($book, $reader, $admin, 14, Carbon::today()->subDays($index === 0 ? 20 : 3 + $index)->toDateString());
        }

        LibraryChallenge::create([
            'institute_id' => $institute->id,
            'title' => 'أربعةُ كتبٍ هذا الشهر',
            'description' => 'من أتمّ أربعة كتبٍ قبل آخر الشهر نال عشرين نقطة ووسام «بطل تحدٍّ».',
            'starts_on' => Carbon::today()->startOfMonth()->toDateString(),
            'ends_on' => Carbon::today()->endOfMonth()->toDateString(),
            'target_books' => 4,
            'reward_points' => 20,
        ]);

        app(AwardPeriodBadges::class)->handle($institute);
        app(EvaluateMilestoneBadges::class)->handle($institute);

        $volunteer = Badge::query()->where('institute_id', $institute->id)->where('key', 'volunteer')->first();
        $manners = Badge::query()->where('institute_id', $institute->id)->where('key', 'good-manners')->first();

        foreach ($readers->take(3) as $index => $reader) {
            app(AwardStudentBadge::class)->handle($reader, $index === 1 ? $manners : $volunteer, $admin, [
                'note' => $index === 1 ? 'أدبٌ جمٌّ مع زملائه وأستاذه.' : 'ساعد في ترتيب المكتبة.',
                'awarded_on' => Carbon::today()->subDays($index + 1)->toDateString(),
            ]);
        }
    }
}
