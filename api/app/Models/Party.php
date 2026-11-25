<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Party extends Model
{
    use HasFactory;

    protected $fillable = [
        'agreement_id',
        'institution_name',
        'is_unlpam',
        'cuit',
        'address',
        'contact_email',
        'contact_phone',
    ];

    protected $casts = [
        'is_unlpam' => 'boolean',
    ];

    public function agreement(): BelongsTo
    {
        return $this->belongsTo(Agreement::class);
    }

    public function representatives(): HasMany
    {
        return $this->hasMany(Representative::class);
    }
}
