<?php

namespace App\Actions;

use App\Enums\TeacherStatus;
use App\Models\CustomField;
use App\Models\CustomFieldValue;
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

            $this->syncCustomFieldValues($institute, $teacher, $customFieldValues);

            return $teacher->refresh();
        });
    }

    /**
     * واصفاتُ الأستاذ في معهده وحدها تُكتب: معرّفٌ لواصفة طالب أو لمعهدٍ آخر يُتجاهل. والقيمةُ الفارغة تمحو
     * القيمةَ المحفوظة، فمن أفرغ الحقلَ لا يجده ممتلئاً بعد الحفظ.
     *
     * @param  array<int|string, mixed>  $values
     */
    private function syncCustomFieldValues(Institute $institute, Teacher $teacher, array $values): void
    {
        if ($values === []) {
            return;
        }

        $fields = CustomField::query()
            ->where('institute_id', $institute->id)
            ->where('entity', 'teacher')
            ->get(['id', 'uuid']);

        $ids = $fields->pluck('id', 'uuid')->union($fields->pluck('id', 'id'));

        foreach ($values as $key => $value) {
            $id = $ids->get($key);

            if ($id === null) {
                continue;
            }

            $owner = ['custom_field_id' => $id, 'entity_type' => $teacher->getMorphClass(), 'entity_id' => $teacher->id];

            if ($value === '' || $value === null || $value === []) {
                // واحدةً واحدة لا حذفاً جماعياً — فيصل الحذفُ الأجهزةَ عبر سجلّ التغييرات.
                CustomFieldValue::query()->where($owner)->get()->each->delete();

                continue;
            }

            CustomFieldValue::updateOrCreate($owner, ['value' => $value]);
        }
    }
}
