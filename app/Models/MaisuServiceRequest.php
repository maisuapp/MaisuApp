<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MaisuServiceRequest extends Model
{
    protected $table = 'maisu_service_requests';

    protected $fillable = [
        'protocol',
        'session_hash',
        'client_name',
        'client_contact',
        'city',
        'service_title',
        'service_details',
        'service_details_ja',
        'preferred_date',
        'budget_estimate',
        'service_provider_id',
        'status',
        'privacy_consent_at',
    ];

    protected $casts = [
        'privacy_consent_at' => 'datetime',
    ];
}
