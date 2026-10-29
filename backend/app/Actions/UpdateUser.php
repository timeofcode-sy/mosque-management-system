<?php

namespace App\Actions;

use App\Models\User;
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
        ];
    }

    /**
     * @param  array{first_name: string, last_name: string, email?: ?string, phone?: ?string}  $data
     */
    public function handle(User $actor, User $user, array $data): User
    {
        if (! $actor->is($user) && ! AssignUserRole::outranks($actor, $user)) {
            throw new RuntimeException('لا تملك تعديل حسابٍ يساويك رتبةً أو يعلوك.');
        }

        AssignUserRole::assertReaches($actor, $user, allowUnassigned: true);

        $user->update([
            'first_name' => trim($data['first_name']),
            'last_name' => trim($data['last_name']),
            'email' => blank($data['email'] ?? null) ? null : trim((string) $data['email']),
            'phone' => blank($data['phone'] ?? null) ? null : trim((string) $data['phone']),
        ]);

        return $user->refresh();
    }
}
