<?php

namespace App\Models;

use App\Enums\AgreementStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StatusTransition extends Model
{
    use HasFactory;

    protected $fillable = [
        'agreement_id',
        'from_status',
        'to_status',
        'user_id',
        'reason',
        'effective_at',
    ];

    protected $casts = [
        'from_status' => AgreementStatus::class,
        'to_status' => AgreementStatus::class,
    ];

    public function agreement(): BelongsTo
    {
        return $this->belongsTo(Agreement::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
