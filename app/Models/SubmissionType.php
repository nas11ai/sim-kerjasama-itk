<?php

namespace App\Models;

use App\Enums\SubmissionKind;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property SubmissionKind|null $kind golongan untuk BR-RO-02; null = tanpa golongan
 * @property bool $is_active
 */
class SubmissionType extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'kind',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'kind' => SubmissionKind::class,
    ];

    public function schemes(): HasMany
    {
        return $this->hasMany(Scheme::class);
    }
}
