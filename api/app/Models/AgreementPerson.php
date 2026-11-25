<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgreementPerson extends Model
{
    use HasFactory;

    protected $table = 'agreement_people';

    protected $fillable = [
        'agreement_id',
        'person_id',
        'role',
        'start_date',
        'end_date',
        'career',
        'academic_tutor',
        'company_tutor',
        'weekly_hours',
        'stipend',
        'insurance',
        'tasks',
    ];

    protected $casts = [
        'start_date'   => 'date',
        'end_date'     => 'date',
        'weekly_hours' => 'integer',
        'stipend'      => 'decimal:2',
    ];

    public function agreement(): BelongsTo
    {
        return $this->belongsTo(Agreement::class);
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }
}
