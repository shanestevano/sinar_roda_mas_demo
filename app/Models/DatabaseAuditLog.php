<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Immutable row-level audit record populated automatically by SQL triggers.
 */
class DatabaseAuditLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'table_name',
        'record_id',
        'event_type',
        'old_values',
        'new_values',
        'db_user',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
