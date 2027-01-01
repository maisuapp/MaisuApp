<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\ProviderAuditLog;
use App\Models\ReputationEvent;
use App\model\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ServiceProvider extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'service_providers';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'identity_hash',
        'user_id',
        'name',
        'business_name',
        'corporate_number',
        'catalog_status',
        'source_license_code',
        'source_terms_url',
        'source_record_url',
        'source_collected_at',
        'public_listing_approved_at',
        'category_id',
        'prefecture_code',
        'city',
        'address',
        'contact_phone',
        'contact_email',
        'website',
        'social_links',
        'rating_avg',
        'reviews_count',
        'source_name',
        'source_ref_id',
        'source_metadata',
        'claim_status',
        'verification_level',
        'quality_score',
        'ai_profile_summary_en',
        'ai_profile_summary_ja',
        'skills_vector',
        'last_verified_at',
        'status',
        // Trust & Intelligence Layer Extensions
        'cultural_tags',
        'cultural_embedding',
        'credibility_fingerprint',
        'reputation_score',
        'cooling_period_until',
        'market_insights',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'social_links' => 'array',
        'source_metadata' => 'array',
        'skills_vector' => 'array',
        'cultural_tags' => 'array',
        'cultural_embedding' => 'array',
        'market_insights' => 'array',
        'rating_avg' => 'float',
        'reviews_count' => 'integer',
        'quality_score' => 'integer',
        'reputation_score' => 'float',
        'last_verified_at' => 'datetime',
        'cooling_period_until' => 'datetime',
        'source_collected_at' => 'datetime',
        'public_listing_approved_at' => 'datetime',
    ];

    /**
     * Scope for publicly visible active providers (APPI compliant).
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    /**
     * Scope for claimed profiles.
     */
    public function scopeClaimed(Builder $query): Builder
    {
        return $query->where('claim_status', 'claimed');
    }

    /**
     * Scope for providers currently in penalty cooling period.
     */
    public function scopeInCoolingPeriod(Builder $query): Builder
    {
        return $query->whereNotNull('cooling_period_until')
            ->where('cooling_period_until', '>', now());
    }

    /**
     * Scope to protect PII in public directory listings.
     */
    public function scopeMasked(Builder $query): Builder
    {
        return $query->select([
            'id',
            'business_name',
            'name',
            'category_id',
            'prefecture_code',
            'city',
            'website',
            'rating_avg',
            'reviews_count',
            'claim_status',
            'verification_level',
            'quality_score',
            'reputation_score',
            'cultural_tags',
            'ai_profile_summary_en',
            'ai_profile_summary_ja',
            'cooling_period_until',
            'status',
            'created_at',
            'updated_at',
        ]);
    }

    /**
     * Generate identity hash for O(1) deduplication.
     */
    public static function calculateIdentityHash(
        ?string $name,
        ?string $phone,
        ?string $prefectureCode,
        ?string $fallbackBusinessName = null,
        ?string $fallbackAddress = null
    ): string {
        $resolvedName = trim((string) $name);
        if ($resolvedName === '') {
            $resolvedName = trim((string) $fallbackBusinessName);
        }
        if ($resolvedName === '') {
            $resolvedName = trim((string) $fallbackAddress);
        }

        $normalizedName = mb_strtolower($resolvedName, 'UTF-8');
        $normalizedPhone = preg_replace('/[^\d+]/', '', (string) $phone);
        $normalizedPref = trim((string) $prefectureCode);

        return hash('sha256', "{$normalizedName}|{$normalizedPhone}|{$normalizedPref}");
    }

    /**
     * Recalculate and seal the Credibility Fingerprint hash from the latest events.
     * Chained cumulative SHA-256 trail ensuring immutability.
     *
     * @param bool $save
     * @return string
     */
    public function recalculateCredibilityFingerprint(bool $save = true): string
    {
        $events = $this->reputationEvents()
            ->orderBy('id', 'asc')
            ->take(10)
            ->get();

        $hashAccumulator = hash('sha256', "provider_seed_{$this->id}_{$this->created_at}");

        foreach ($events as $event) {
            $payloadString = json_encode($event->payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $hashAccumulator = hash('sha256', "{$hashAccumulator}|{$event->id}|{$event->event_type}|{$payloadString}");
        }

        $this->credibility_fingerprint = $hashAccumulator;

        if ($save && $this->exists) {
            $this->saveQuietly();
        }

        return $this->credibility_fingerprint;
    }

    /**
     * Check if provider qualifies for the MaisuApp "High Trust" badge.
     *
     * Rules:
     * - reputation_score > 80.0
     * - cooling_period_until is null or already expired
     */
    public function isHighTrust(): bool
    {
        if ((float) $this->reputation_score <= 80.0) {
            return false;
        }

        if ($this->cooling_period_until !== null && $this->cooling_period_until->isFuture()) {
            return false;
        }

        return true;
    }

    /**
     * Calculate and update data quality score (0 - 100).
     */
    public function updateQualityScore(bool $save = true): int
    {
        $score = 0;

        if (!empty($this->contact_phone)) {
            $score += 20;
        }

        if (!empty($this->website) && filter_var($this->website, FILTER_VALIDATE_URL)) {
            $score += 20;
        }

        if ((float) $this->rating_avg > 0.0) {
            $score += 20;
        }

        if (!empty($this->ai_profile_summary_en) || !empty($this->ai_profile_summary_ja)) {
            $score += 40;
        }

        $this->quality_score = min(100, $score);

        if ($save && $this->exists) {
            $this->saveQuietly();
        }

        return $this->quality_score;
    }

    /**
     * Accessor for masked phone (APPI public protection).
     */
    public function getMaskedContactPhoneAttribute(): ?string
    {
        if (empty($this->contact_phone)) {
            return null;
        }

        $len = strlen($this->contact_phone);
        if ($len < 8) {
            return '***-****';
        }

        $prefix = substr($this->contact_phone, 0, 6);
        $suffix = substr($this->contact_phone, -4);

        return "{$prefix}***-{$suffix}";
    }

    /**
     * Accessor for masked email.
     */
    public function getMaskedContactEmailAttribute(): ?string
    {
        if (empty($this->contact_email)) {
            return null;
        }

        return 'contato_protegido@maisuapp.jp';
    }

    /**
     * Relationship: Audit logs.
     */
    public function auditLogs(): HasMany
    {
        return $this->hasMany(ProviderAuditLog::class, 'provider_id');
    }

    /**
     * Relationship: Reputation events ledger.
     */
    public function reputationEvents(): HasMany
    {
        return $this->hasMany(ReputationEvent::class, 'provider_id');
    }

    /**
     * Relationship: Claimed user profile.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
