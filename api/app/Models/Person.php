<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Person extends Model
{
    use HasFactory;

    protected $table = 'people';

    protected $fillable = [
        'first_name',
        'last_name',
        'document_number',
        'email',
        'phone',
        'type',
    ];

    public function getFullNameAttribute(): string
    {
        return "{$this->last_name}, {$this->first_name}";
    }

    public function agreementParticipations(): HasMany
    {
        return $this->hasMany(AgreementPerson::class);
    }

    public function representations(): HasMany
    {
        return $this->hasMany(Representative::class);
    }
}
