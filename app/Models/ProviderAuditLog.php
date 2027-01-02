<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\ServiceProvider;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProviderAuditLog extends Model
{
    use HasFactory;

    protected $table = 'provider_audit_logs';

    protected $fillable = [
        'provider_id',
        'action',
        'payload_before',
        'payload_after',
        'actor_type',
    ];

    protected $casts = [
        'payload_before' => 'array',
        'payload_after' => 'array',
    ];

    /**
     * Associated provider record.
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(ServiceProvider::class, 'provider_id');
    }

    /**
     * Helper to quickly record an audit log entry.
     */
    public static function record(
        int $providerId,
        string $action,
        ?array $before = null,
        ?array $after = null,
        string $actorType = 'system'
    ): self {
        return self::create([
            'provider_id' => $providerId,
            'action' => $action,
            'payload_before' => $before,
            'payload_after' => $after,
            'actor_type' => $actorType,
        ]);
    }
}
