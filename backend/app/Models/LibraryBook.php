<?php

namespace App\Models;

use App\Concerns\HasUuid;
use Database\Factories\LibraryBookFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * كتابٌ في فهرس المكتبة — م.10.2. عنوانٌ واحد قد يكون له نسخٌ عدّة (`copies`)، والمتاحُ منها
 * ما زاد على الإعارات المفتوحة.
 *
 * الغلافُ مسارٌ على قرص `public` (`books/{uuid}.jpg`) يحلّه كلُّ عميلٍ رابطاً كصورة الطالب،
 * وما لا غلافَ له يُرسم له غلافٌ مولَّد بلون تصنيفه.
 */
#[Fillable([
    'institute_id', 'library_shelf_id', 'code', 'title', 'author', 'pages', 'copies', 'loanable',
    'age_min', 'age_max', 'notes', 'cover_path',
])]
class LibraryBook extends Model
{
    /** @use HasFactory<LibraryBookFactory> */
    use HasFactory, HasUuid, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pages' => 'integer',
            'copies' => 'integer',
            'loanable' => 'boolean',
            'age_min' => 'integer',
            'age_max' => 'integer',
        ];
    }

    public function institute(): BelongsTo
    {
        return $this->belongsTo(Institute::class);
    }

    public function shelf(): BelongsTo
    {
        return $this->belongsTo(LibraryShelf::class, 'library_shelf_id')->withTrashed();
    }

    public function loans(): HasMany
    {
        return $this->hasMany(LibraryLoan::class);
    }

    public function openLoans(): HasMany
    {
        return $this->loans()->whereNull('returned_on');
    }
}
