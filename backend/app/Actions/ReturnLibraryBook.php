<?php

namespace App\Actions;

use App\Enums\ReadingLevel;
use App\Models\LibraryLoan;
use App\Models\User;
use App\Support\LibraryPoints;
use App\Support\LibrarySettings;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * إرجاعُ كتابٍ وتقييمُ إنجازه — م.10.2.
 *
 * النقاطُ تُجمَّد هنا (ومعها تفصيلُها للعرض)، ثم يُفحص ما أنجزه الطالب من تحدّيات، ثم شاراتُ
 * المكتبة. و«في الموعد» يقترحه تاريخُ الإرجاع ويحسمه أمينُ المكتبة (قد يعذر تأخّراً بمرض).
 *
 * والتصحيحُ (`correct`) يعيد التقييمَ على إعارةٍ مُرجَعة فيعيد حسابَ نقاطها هي وحدها — ولا يسحب
 * تحدّياً أُنجز ولا وساماً مُنح (المنحُ مجمَّد).
 */
class ReturnLibraryBook
{
    public function __construct(
        private readonly CompleteLibraryChallenges $challenges,
        private readonly EvaluateMilestoneBadges $badges,
    ) {}

    /**
     * @param  array{level: string|ReadingLevel, on_time?: bool|null, notes?: string|null, returned_on?: string|null}  $data
     */
    public function handle(LibraryLoan $loan, array $data, ?User $actor = null): LibraryLoan
    {
        if (! $loan->isOpen()) {
            throw new RuntimeException('أُرجع هذا الكتاب من قبل — صحّح تقييمه بدل إرجاعه ثانية.');
        }

        $returnedOn = $data['returned_on'] ?? Carbon::today()->toDateString();

        if ($returnedOn < $loan->loaned_on->toDateString()) {
            throw new RuntimeException('تاريخ الإرجاع قبل تاريخ الإعارة.');
        }

        $loan->returned_on = $returnedOn;
        $loan->returned_by = $actor?->id;

        $this->evaluate($loan, $data);

        return $loan;
    }

    /**
     * @param  array{level: string|ReadingLevel, on_time?: bool|null, notes?: string|null}  $data
     */
    public function correct(LibraryLoan $loan, array $data): LibraryLoan
    {
        if ($loan->isOpen()) {
            throw new RuntimeException('الكتاب لم يُرجع بعد.');
        }

        $this->evaluate($loan, $data);

        return $loan;
    }

    /**
     * @param  array{level: string|ReadingLevel, on_time?: bool|null, notes?: string|null}  $data
     */
    private function evaluate(LibraryLoan $loan, array $data): void
    {
        $loan->loadMissing('book.shelf', 'student.institute');

        $level = $data['level'] instanceof ReadingLevel ? $data['level'] : ReadingLevel::from((string) $data['level']);
        $onTime = $data['on_time'] ?? ($loan->returned_on->toDateString() <= $loan->due_on->toDateString());
        $breakdown = LibraryPoints::for($loan->book, $level, (bool) $onTime, LibrarySettings::for($loan->student->institute));

        $loan->fill([
            'level' => $level,
            'on_time' => (bool) $onTime,
            'points' => $breakdown['total'],
            'points_breakdown' => $breakdown,
            'notes' => blank($data['notes'] ?? null) ? $loan->notes : $data['notes'],
        ])->save();

        if ($level->counts()) {
            $this->challenges->handle($loan->student, $loan->returned_on->toDateString());
        }

        $this->badges->forStudent($loan->student);
    }
}
