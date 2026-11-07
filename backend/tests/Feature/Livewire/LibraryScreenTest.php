<?php

namespace Tests\Feature\Livewire;

use App\Actions\SaveLibrarySettings;
use App\Models\LibraryBook;
use App\Models\LibraryLoan;
use App\Models\LibraryShelf;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\BuildsInstitute;
use Tests\TestCase;

/**
 * صفحاتُ المكتبة في اللوحة — م.10.3: التفعيل، والفهرسُ بغلافه، والإعارةُ والإرجاعُ بمعاينة النقاط،
 * والاستيرادُ من ملف المكتبة القديم، وأمينُ المكتبة من شاشة المستخدمين.
 */
class LibraryScreenTest extends TestCase
{
    use BuildsInstitute, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildInstitute();
    }

    public function test_a_disabled_library_says_so_and_the_settings_enable_it(): void
    {
        $this->get(route('library.index'))->assertOk()->assertSee('المكتبة غير مفعّلة');

        Livewire::test('pages::library.settings')
            ->set('library.enabled', true)
            ->set('library.leaderboard.top_per_level.إعدادي', 8)
            ->call('save')
            ->assertHasNoErrors();

        $settings = $this->institute->refresh()->settings['library'];
        $this->assertTrue($settings['enabled']);
        $this->assertSame(['إعدادي' => 8], $settings['leaderboard']['top_per_level']);
        $this->assertSame(5, LibraryShelf::query()->where('institute_id', $this->institute->id)->count());

        foreach (['library.index', 'library.desk', 'library.books', 'library.readers', 'library.challenges', 'library.history'] as $route) {
            $this->get(route($route))->assertOk();
        }
    }

    public function test_a_book_is_added_with_its_cover(): void
    {
        Storage::fake('public');
        $this->enable();
        $shelf = LibraryShelf::query()->where('institute_id', $this->institute->id)->orderBy('sort_order')->first();

        Livewire::test('pages::library.books')
            ->call('create')
            ->set('form.code', 'ق1')
            ->set('form.title', 'جزيرة الكنز')
            ->set('form.shelf_uuid', $shelf->uuid)
            ->set('form.pages', 160)
            ->set('cover', UploadedFile::fake()->image('cover.jpg', 400, 600))
            ->call('save')
            ->assertHasNoErrors();

        $book = LibraryBook::query()->sole();
        $this->assertSame('جزيرة الكنز', $book->title);
        Storage::disk('public')->assertExists($book->cover_path);
    }

    public function test_the_hub_new_book_button_opens_the_form_once(): void
    {
        $this->enable();

        $this->get(route('library.index'))->assertSee(route('library.books', ['new' => 1]), false);

        Livewire::withQueryParams(['new' => 1])
            ->test('pages::library.books')
            ->assertDispatched('modal-show', name: 'book-form')
            ->assertSet('form.title', '')
            ->assertSet('new', false);

        Livewire::withQueryParams([])->test('pages::library.books')->assertNotDispatched('modal-show');
    }

    public function test_lend_then_return_with_a_live_points_preview(): void
    {
        $this->enable();
        $shelf = LibraryShelf::query()->where('institute_id', $this->institute->id)->where('name', 'قصص وروايات اليافعين')->sole();
        $book = LibraryBook::factory()->create(['institute_id' => $this->institute->id, 'library_shelf_id' => $shelf->id, 'pages' => 160]);
        $student = Student::factory()->create(['institute_id' => $this->institute->id, 'first_name' => 'زيد']);

        $screen = Livewire::test('pages::library.desk')
            ->set('bookSearch', $book->code)
            ->call('chooseBook', $book->id)
            ->set('studentSearch', 'زيد')
            ->call('chooseStudent', $student->id)
            ->call('lend')
            ->assertHasNoErrors();

        $loan = LibraryLoan::query()->sole();

        $screen->call('openReturn', $loan->id)
            ->set('level', 'summary')
            ->assertSee('33')
            ->call('confirmReturn');

        $this->assertSame(33.0, (float) $loan->refresh()->points);
    }

    public function test_the_hub_opens_each_door_with_its_news(): void
    {
        $this->enable();
        $book = LibraryBook::factory()->create(['institute_id' => $this->institute->id, 'title' => 'رجال حول الرسول', 'pages' => 200]);
        $late = Student::factory()->create(['institute_id' => $this->institute->id, 'first_name' => 'سالم']);
        $reader = Student::factory()->create(['institute_id' => $this->institute->id, 'first_name' => 'ياسر']);
        LibraryLoan::create(['library_book_id' => $book->id, 'student_id' => $late->id, 'loaned_on' => today()->subDays(20), 'due_on' => today()->subDays(2)]);
        LibraryLoan::create(['library_book_id' => $book->id, 'student_id' => $reader->id, 'loaned_on' => today()->subDays(9), 'due_on' => today()->addDays(5),
            'returned_on' => today(), 'level' => 'summary', 'on_time' => true, 'points' => 30]);

        Livewire::test('pages::library.index')
            ->assertSeeHtml('data-test="door-desk"')
            ->assertSeeHtml('data-test="door-books"')
            ->assertSee('1 متأخرة')
            ->assertSee('سالم')
            ->assertSee('ياسر')
            ->assertSee('+30');
    }

    public function test_the_desk_groups_loans_by_urgency_and_blocks_a_reader_at_the_limit(): void
    {
        $this->enable();
        $books = LibraryBook::factory()->count(3)->create(['institute_id' => $this->institute->id, 'copies' => 2]);
        $student = Student::factory()->create(['institute_id' => $this->institute->id, 'first_name' => 'عمر']);
        LibraryLoan::create(['library_book_id' => $books[0]->id, 'student_id' => $student->id, 'loaned_on' => today()->subDays(20), 'due_on' => today()->subDay()]);
        LibraryLoan::create(['library_book_id' => $books[1]->id, 'student_id' => $student->id, 'loaned_on' => today()->subDays(5), 'due_on' => today()->addDays(2)]);

        $desk = Livewire::test('pages::library.desk')->call('chooseStudent', $student->id);

        $this->assertCount(1, $desk->get('board')['overdue']);
        $this->assertCount(1, $desk->get('board')['soon']);
        $desk->assertSee('بلغ حدَّ الإعارات المفتوحة')
            ->call('chooseBook', $books[2]->id)
            ->call('lend')
            ->assertHasErrors('bookId');
    }

    public function test_the_legacy_backup_imports_books_and_matched_loans(): void
    {
        $this->enable();
        $student = Student::factory()->create(['institute_id' => $this->institute->id, 'first_name' => 'أحمد', 'father_name' => 'سامر']);

        $backup = [
            'shelves' => ['قصص وروايات اليافعين', 'رفٌّ جديد'],
            'books' => [
                ['id' => 'b1', 'code' => 'ق1', 'title' => 'جزيرة الكنز', 'author' => 'ستيفنسون', 'shelf' => 'قصص وروايات اليافعين', 'pages' => 160, 'loanable' => true],
                ['id' => 'b2', 'code' => 'ج1', 'title' => 'كتابٌ جديد', 'shelf' => 'رفٌّ جديد', 'pages' => 80, 'loanable' => true],
            ],
            'members' => [['id' => 'm1', 'name' => 'احمد سامر'], ['id' => 'm2', 'name' => 'زيد محمود']],
            'loans' => [
                ['id' => 'l1', 'bookId' => 'b1', 'memberId' => 'm1', 'loanDate' => '2026-10-01', 'dueDate' => '2026-10-15', 'returnDate' => '2026-10-10', 'pointsAwarded' => 25, 'level' => 2],
                ['id' => 'l2', 'bookId' => 'b2', 'memberId' => 'm2', 'loanDate' => '2026-10-01', 'dueDate' => '2026-10-15', 'returnDate' => null],
            ],
            'pts' => ['رفٌّ جديد' => [12, 20, 30]],
        ];

        $file = UploadedFile::fake()->createWithContent('library_backup.json', json_encode($backup));

        Livewire::test('pages::library.books')
            ->set('importFile', $file)
            ->call('import')
            ->assertHasNoErrors()
            ->assertSee('زيد محمود');

        $this->assertSame(2, LibraryBook::query()->count());
        $this->assertSame(12.0, (float) LibraryShelf::query()->where('name', 'رفٌّ جديد')->value('base_points'));
        $loan = LibraryLoan::query()->sole();
        $this->assertSame($student->id, $loan->student_id);
        $this->assertSame(25.0, (float) $loan->points);
        $this->assertSame('summary', $loan->level->value);

        // مرّةٌ ثانية لا تكرّر شيئاً.
        Livewire::test('pages::library.books')->set('importFile', UploadedFile::fake()->createWithContent('again.json', json_encode($backup)))->call('import');
        $this->assertSame(2, LibraryBook::query()->count());
        $this->assertSame(1, LibraryLoan::query()->count());
    }

    public function test_the_admin_makes_a_supervisor_librarian_from_the_users_screen(): void
    {
        $this->enable();
        $supervisor = User::factory()->create();
        $this->assignRole($supervisor, 'supervisor');

        Livewire::test('pages::users.index')->call('toggleLibrarian', $supervisor->id, true);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($supervisor->refresh());
        $this->get(route('library.index'))->assertOk();
        $this->get(route('library.settings'))->assertForbidden();
    }

    private function enable(): void
    {
        app(SaveLibrarySettings::class)->handle($this->institute, ['enabled' => true]);
        $this->institute->refresh();
    }
}
