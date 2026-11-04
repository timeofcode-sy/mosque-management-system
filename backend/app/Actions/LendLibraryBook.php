<?php

namespace App\Actions;

use App\Models\LibraryBook;
use App\Models\LibraryLoan;
use App\Models\Student;
use App\Models\User;
use App\Support\LibrarySettings;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * إعارةُ كتابٍ لطالب — م.10.2.
 *
 * ثلاثةُ شروط على الخادم لا في الواجهة: الكتابُ قابلٌ للإعارة، وله نسخةٌ متاحة (النسخُ ناقصاً
 * المفتوحَ من إعاراته)، والطالبُ لم يبلغ حدَّ الإعارات المفتوحة في إعدادات المعهد.
 */
class LendLibraryBook
{
    public function handle(LibraryBook $book, Student $student, ?User $actor = null, ?int $days = null, ?string $loanedOn = null): LibraryLoan
    {
        if ($book->institute_id !== $student->institute_id) {
            throw new RuntimeException('الكتاب والطالب من معهدين مختلفين.');
        }

        $settings = LibrarySettings::for($student->institute);

        if (! $book->loanable) {
            throw new RuntimeException('هذا الكتاب للمطالعة داخل المكتبة ولا يُعار.');
        }

        if ($book->openLoans()->count() >= max(1, $book->copies)) {
            throw new RuntimeException('نسخُ هذا الكتاب كلُّها مُعارة الآن.');
        }

        $open = LibraryLoan::query()->open()->where('student_id', $student->id)->count();

        if ($open >= $settings->maxActiveLoans()) {
            throw new RuntimeException("لدى الطالب {$open} من الكتب لم يُرجعها بعد — الحدُّ {$settings->maxActiveLoans()}.");
        }

        $loanedOn = Carbon::parse($loanedOn ?? Carbon::today()->toDateString())->startOfDay();

        return LibraryLoan::create([
            'library_book_id' => $book->id,
            'student_id' => $student->id,
            'loaned_on' => $loanedOn->toDateString(),
            'due_on' => $loanedOn->copy()->addDays($days ?? $settings->defaultLoanDays())->toDateString(),
            'loaned_by' => $actor?->id,
        ]);
    }
}
