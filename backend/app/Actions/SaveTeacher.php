<?php

namespace App\Actions;

use App\Enums\TeacherStatus;
use App\Models\Institute;
use App\Models\Teacher;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * يحفظ أستاذاً — من شاشة «الأساتذة» في اللوحة ومن برنامج الإدارة (`/admin/teachers`).
 *
 * والحسابُ يولَّد مع السجلّ في `TeacherObserver`، فلا شيءَ هنا عنه — ولا زرَّ «إنشاء حساب» في الطرفين
 * (1.1.0): ما يُنشأ وحده تديره «بيانات الدخول».
 */
class SaveTeacher
{
    /**
     * قواعدُ الاستمارة نفسُها في اللوحة والـAPI.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'display_name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'national_id' => ['nullable', 'string', 'max:32'],
            'birth_date' => ['nullable', 'date', 'before:today'],
            'specialization' => ['nullable', 'string', 'max:255'],
            'qualification' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'hired_on' => ['nullable', 'date'],
            'status' => ['required', Rule::enum(TeacherStatus::class)],
            'notes' => ['nullable', 'string'],
            // صلاحياتُ الأستاذ الفردية (Teacher::PERMISSIONS). و«sometimes» لأن برنامج إدارةٍ
            // لم يُحدَّث لا يرسلها، وغيابُها لا يعني سحبها.
            'can_conduct_exams' => ['sometimes', 'boolean'],
            'can_recite_hadith' => ['sometimes', 'boolean'],
            'can_recite_mutun' => ['sometimes', 'boolean'],
            'can_take_lesson_attendance' => ['sometimes', 'boolean'],
            // 🔄 1.1.0 — واصفاتُ الأستاذ المخصّصة، مفتاحُها معرّفُ الواصفة (uuid) كما في استمارة الطالب.
            'custom_fields' => ['sometimes', 'array'],
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<int|string, mixed>  $customFieldValues  مفتاحُها معرّفُ الواصفة: رقمُه من اللوحة أو uuid من الـAPI
     */
    public function handle(Institute $institute, array $attributes, ?Teacher $existing = null, array $customFieldValues = []): Teacher
    {
        // اتحادٌ لا نشر: النشرُ يعيد ترقيمَ المفاتيح الرقمية فتضيع معرّفاتُ الواصفات.
        $customFieldValues = $customFieldValues + (array) ($attributes['custom_fields'] ?? []);
        unset($attributes['custom_fields']);

        // الفراغُ من الاستمارة يُخزَّن null لا نصّاً فارغاً.
        $attributes = collect($attributes)->map(fn ($value) => $value === '' ? null : $value)->all();

        return DB::transaction(function () use ($institute, $attributes, $existing, $customFieldValues): Teacher {
            if ($existing !== null) {
                $existing->update($attributes);
                $teacher = $existing;
            } else {
                $teacher = Teacher::create([...$attributes, 'institute_id' => $institute->id]);
            }

            app(SyncCustomFieldValues::class)->handle($institute, $teacher, 'teacher', $customFieldValues);

            return $teacher->refresh();
        });
    }
}
