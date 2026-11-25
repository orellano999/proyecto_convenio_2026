<?php

namespace App\Models;

use App\Enums\DocumentType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Document extends Model
{
    use HasFactory;

    protected $fillable = [
        'agreement_id',
        'type',
        'original_name',
        'stored_path',
        'mime_type',
        'size_bytes',
        'sha256_hash',
        'uploaded_by',
        'review_status', 'reviewed_by', 'reviewed_at', 'review_reason', 'supersedes_id', 'file_deleted_at',
    ];

    protected $hidden = ['stored_path'];

    protected $casts = [
        'type' => DocumentType::class,
        'size_bytes' => 'integer',
        'reviewed_at' => 'datetime',
        'file_deleted_at' => 'datetime',
    ];

    public function agreement(): BelongsTo
    {
        return $this->belongsTo(Agreement::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
