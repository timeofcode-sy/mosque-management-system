<?php

namespace App\Models;

use App\Enums\RegistrationAudience;
use App\Enums\RegistrationStatus;
use App\Enums\SyrianGovernorate;
use Database\Factories\MosqueRegistrationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * طلبُ تسجيل مسجدٍ أرسله زائرٌ من «سجّل مسجدك» في الموقع العام.
 *
 * يقرؤه من يُنشئ المعاهد (institutes.manage: المشرف الأعلى والمبرمج) في «طلبات التسجيل»،
 * فيتواصل مع صاحبه على واتساب ويقيّد أين وصل الطلب.
 */
#[Fillable([
    'mosque_name', 'manager_name', 'whatsapp', 'governorate', 'area', 'audience', 'notes',
    'status', 'reviewed_by', 'reviewed_at', 'ip_address', 'institute_id', 'possible_duplicate',
])]
class MosqueRegistration extends Model
{
    /** @use HasFactory<MosqueRegistrationFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'governorate' => SyrianGovernorate::class,
            'audience' => RegistrationAudience::class,
            'status' => RegistrationStatus::class,
            'reviewed_at' => 'datetime',
            'possible_duplicate' => 'boolean',
        ];
    }

    /**
     * ✅ م.11.6 — المعهدُ الذي وُلد من هذا التسجيل (التسجيلُ الذاتي).
     */
    public function institute(): BelongsTo
    {
        return $this->belongsTo(Institute::class)->withTrashed();
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopePending(Builder $query): void
    {
        $query->where('status', RegistrationStatus::Pending->value);
    }

    /**
     * رابطُ محادثة واتساب مع صاحب الطلب: الرقمُ بأرقامه وحدها، والصفرُ المحلّي يصير رمزَ سوريا.
     */
    public function whatsappUrl(): string
    {
        $digits = preg_replace('/\D+/', '', $this->whatsapp) ?? '';

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($digits, '0')) {
            $digits = '963'.substr($digits, 1);
        }

        return 'https://wa.me/'.$digits;
    }
}
