<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Concerns\HasUuid;
use App\Concerns\RecordsSyncChanges;
use App\Contracts\Syncable;
use App\Enums\CurriculumType;
use App\Enums\TeacherStatus;
use App\Observers\TeacherObserver;
use Database\Factories\TeacherFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'institute_id', 'user_id', 'display_name', 'phone', 'national_id', 'birth_date',
    'specialization', 'qualification', 'photo_path', 'address', 'hired_on', 'status', 'notes',
    'can_conduct_exams', 'can_recite_hadith', 'can_recite_mutun', 'can_take_lesson_attendance',
])]
#[ObservedBy(TeacherObserver::class)]
class Teacher extends Model implements Syncable
{
    /** @use HasFactory<TeacherFactory> */
    use HasFactory, HasUuid, RecordsSyncChanges, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'birth_date' => DateOnly::class,
            'hired_on' => DateOnly::class,
            'status' => TeacherStatus::class,
            'can_conduct_exams' => 'boolean',
            'can_recite_hadith' => 'boolean',
            'can_recite_mutun' => 'boolean',
            'can_take_lesson_attendance' => 'boolean',
        ];
    }

    /**
     * صلاحياتُ الأستاذ التي يمنحها المعهدُ له وحده من بطاقته، لا لدور «أستاذ» كلّه:
     * اسمُ الصلاحية => عمودُ إذنها في صفّه. والمشرفُ فما فوق يملكها بدوره
     * (RolesAndPermissionsSeeder)، وAppServiceProvider::configureTeacherPermissions يقرأ العمود.
     *
     * @var array<string, string>
     */
    public const PERMISSIONS = [
        'exams.conduct' => 'can_conduct_exams',
        'recitations.hadith' => 'can_recite_hadith',
        'recitations.mutun' => 'can_recite_mutun',
        'lessons.attendance' => 'can_take_lesson_attendance',
    ];

    /**
     * عناوينُ الصلاحيات كما تظهر مفاتيحَ في بطاقة الأستاذ.
     *
     * @var array<string, string>
     */
    public const PERMISSION_LABELS = [
        'can_conduct_exams' => 'إجراء الاختبارات',
        'can_recite_hadith' => 'إضافة وتعديل تسميع الحديث',
        'can_recite_mutun' => 'إضافة وتعديل تسميع المتون',
        'can_take_lesson_attendance' => 'تسجيل حضور الدروس الجماعية',
    ];

    /**
     * صلاحيةُ تسميع قسمٍ من المناهج — `recitations.hadith` أو `recitations.mutun`.
     * القرآن لا صلاحية له: كلُّ من يسمّع يسمّعه.
     */
    public static function recitePermission(CurriculumType $type): string
    {
        return 'recitations.'.$type->value;
    }

    public function institute(): BelongsTo
    {
        return $this->belongsTo(Institute::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function courseCircles(): BelongsToMany
    {
        return $this->belongsToMany(CourseCircle::class, 'course_circle_teachers')
            ->withPivot(['role', 'joined_on', 'left_on'])
            ->withTimestamps();
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(TeacherAttendance::class);
    }

    public function memorizationLogs(): HasMany
    {
        return $this->hasMany(MemorizationLog::class);
    }

    public function customFieldValues(): MorphMany
    {
        return $this->morphMany(CustomFieldValue::class, 'entity');
    }

    /**
     * @see Syncable
     */
    public function syncInstituteId(): ?int
    {
        return $this->institute_id;
    }
}
