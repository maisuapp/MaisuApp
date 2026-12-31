<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MarketGapInsight extends Model
{
    use HasFactory;

    protected $table = 'market_gap_insights';

    protected $fillable = [
        'category_id',
        'prefecture_code',
        'demand_trend',
        'skill_gap',
        'recommendation_text_en',
        'recommendation_text_ja',
        'generated_at',
    ];

    protected $casts = [
        'skill_gap' => 'array',
        'generated_at' => 'datetime',
    ];
}
