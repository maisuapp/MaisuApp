<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\ServiceProvider;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReputationEvent extends Model
{
    use HasFactory;

    protected $table = 'reputation_events';

    protected $fillable = [
        'provider_id',
        'event_type',
        'payload',
        'fingerprint_hash',
    ];

    protected $casts = [
        'payload' => 'array',
    ];

    /**
     * Parent service provider profile.
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(ServiceProvider::class, 'provider_id');
    }
}
