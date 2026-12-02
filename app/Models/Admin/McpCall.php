<?php

namespace App\Models\Admin;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Une ligne du journal du connecteur MCP (écrite par McpCallLogger seulement).
 */
class McpCall extends Model
{
    public const UPDATED_AT = null;

    public const STATUSES = ['ok', 'error', 'denied', 'limited'];

    protected $guarded = ['id'];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
