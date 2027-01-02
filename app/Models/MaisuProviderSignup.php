<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MaisuProviderSignup extends Model
{
    protected $table = 'maisu_provider_signups';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'name',
        'category',
        'city',
        'contact',
        'email',
        'experience',
        'base_price_jpy',
        'description',
        'status',
        'privacy_consent_at',
        'reviewed_at',
        'verification_evidence_url',
    ];

    protected $casts = [
        'base_price_jpy' => 'integer',
        'privacy_consent_at' => 'datetime',
        'reviewed_at' => 'datetime',
    ];
}
