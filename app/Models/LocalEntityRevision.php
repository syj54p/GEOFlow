<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LocalEntityRevision extends Model
{
    protected $fillable = [
        'entity_id', 'version', 'snapshot_hash', 'snapshot_json', 'quality_json',
        'published_by_admin_id', 'published_at',
    ];

    protected function casts(): array
    {
        return [
            'entity_id' => 'integer',
            'version' => 'integer',
            'snapshot_json' => 'array',
            'quality_json' => 'array',
            'published_by_admin_id' => 'integer',
            'published_at' => 'datetime',
        ];
    }

    public function entity(): BelongsTo
    {
        return $this->belongsTo(LocalEntity::class, 'entity_id');
    }
}
