<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MutationConflict extends Model
{
    protected $fillable = [
        'agreement_id', 'user_id', 'operation_id', 'request_hash', 'base_version',
        'action', 'payload', 'server_snapshot', 'status', 'resolved_by', 'resolved_at', 'reason', 'file_deleted_at',
    ];

    protected $hidden = ['request_hash'];

    protected $casts = [
        'payload' => 'array', 'server_snapshot' => 'array', 'base_version' => 'integer',
        'resolved_at' => 'datetime', 'file_deleted_at' => 'datetime',
    ];
}
