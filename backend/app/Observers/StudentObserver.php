<?php

namespace App\Observers;

use App\Models\Student;
use Illuminate\Database\Eloquent\Model;

/**
 * حسابُ الدخول تابعٌ لسجلّ الطالب — والسلوك كلّه في GeneratesAccount. ومعرّفُ الطالب يُؤخذ من اسم مستخدمه
 * حين يُولَّد (Student::syncRegistrationNo).
 */
class StudentObserver
{
    use GeneratesAccount {
        created as generateAccount;
        restored as restoreAccount;
    }

    public function created(Model $record): void
    {
        $this->generateAccount($record);

        /** @var Student $record */
        $record->syncRegistrationNo();
    }

    public function restored(Model $record): void
    {
        $this->restoreAccount($record);

        /** @var Student $record */
        $record->syncRegistrationNo();
    }
}
