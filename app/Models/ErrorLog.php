<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ErrorLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'level',
        'module',
        'exception_class',
        'message',
        'file',
        'line',
        'url',
        'method',
        'ip_address',
        'user_id',
        'user_agent',
        'stack_trace',
        'context',
        'is_resolved',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'line' => 'integer',
            'context' => 'array',
            'is_resolved' => 'boolean',
            'resolved_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
