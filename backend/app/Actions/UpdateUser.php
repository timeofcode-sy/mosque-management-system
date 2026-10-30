<?php

namespace App\Actions;

use App\Enums\PanelRole;
use App\Models\User;
use App\Support\AccountAdministration;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * تعديلُ بيانات حسابٍ إداري من شاشة المستخدمين: الاسمُ والكنية والبريد والجوال (1.1.0).
 *
 * حراسةُ الإسناد نفسُها: لا يُعدّل أحدٌ حسابَ من يساويه أو يعلوه رتبةً، ولا حساباً خارج معهده. واسمُ المستخدم
 * وكلمةُ المرور لا يُمسّان هنا — كلمةُ المرور في «بيانات الدخول» وحدها.
 */
class UpdateUser
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(User $user): array
    {
        return [
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:32'],
            // 🔄 1.1.0 — إذنُ مشرف المعاهد بإدارة معاهده، أو الاطّلاع وحده. للمبرمج وحده.
            'manages_institutes' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @param  array{first_name: string, last_name: string, email?: ?string, phone?: ?string}  $data
     */
    public function handle(User $actor, User $user, array $data): User
    {
        if (! $actor->is($user) && ! AccountAdministration::canManage($actor, $user)) {
            throw new RuntimeException('لا تملك تعديل هذا الحساب.');
        }

        AssignUserRole::assertReaches($actor, $user, allowUnassigned: true);

        $attributes = [
            'first_name' => trim($data['first_name']),
            'last_name' => trim($data['last_name']),
            'email' => blank($data['email'] ?? null) ? null : trim((string) $data['email']),
            'phone' => blank($data['phone'] ?? null) ? null : trim((string) $data['phone']),
        ];

        if (array_key_exists('manages_institutes', $data)) {
            if (AccountAdministration::topRole($actor) !== PanelRole::Developer) {
                throw new RuntimeException('إذنُ مشرف المعاهد بالإدارة يمنحه المبرمج وحده.');
            }

            $attributes['manages_institutes'] = (bool) $data['manages_institutes'];
        }

        $user->update($attributes);

        return $user->refresh();
    }
}
