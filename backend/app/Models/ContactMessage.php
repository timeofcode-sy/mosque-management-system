<?php

namespace App\Models;

use App\Enums\ContactMessageStatus;
use App\Enums\ContactSubject;
use Database\Factories\ContactMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * رسالةٌ أرسلها زائرٌ من «تواصل معنا» في الموقع العام.
 *
 * يقرؤها من يُنشئ المعاهد (institutes.manage) في «رسائل التواصل»، ويردّ على صاحبها
 * بواتساب أو البريد، ويقيّد أين وصلت.
 */
#[Fillable(['name', 'phone', 'email', 'subject', 'message', 'status', 'handled_by', 'handled_at', 'ip_address'])]
class ContactMessage extends Model
{
    /** @use HasFactory<ContactMessageFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'subject' => ContactSubject::class,
            'status' => ContactMessageStatus::class,
            'handled_at' => 'datetime',
        ];
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeUnread(Builder $query): void
    {
        $query->where('status', ContactMessageStatus::New->value);
    }

    /**
     * رابطُ محادثة واتساب مع صاحب الرسالة — بقاعدة MosqueRegistration::whatsappUrl نفسها.
     */
    public function whatsappUrl(): ?string
    {
        if (blank($this->phone)) {
            return null;
        }

        return (new MosqueRegistration(['whatsapp' => $this->phone]))->whatsappUrl();
    }
}
