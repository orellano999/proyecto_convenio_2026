<?php

namespace App\Models;

use App\Enums\LinkType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgreementLink extends Model
{
    use HasFactory;

    protected $fillable = [
        'agreement_id',
        'linked_agreement_id',
        'link_type',
    ];

    protected $casts = [
        'link_type' => LinkType::class,
    ];

    public function agreement(): BelongsTo
    {
        return $this->belongsTo(Agreement::class, 'agreement_id');
    }

    public function linkedAgreement(): BelongsTo
    {
        return $this->belongsTo(Agreement::class, 'linked_agreement_id');
    }
}
