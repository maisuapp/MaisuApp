<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ScrapeJob extends Model
{
    use HasFactory;

    protected $table = 'scrape_jobs';

    protected $fillable = [
        'source_name',
        'status',
        'total_items',
        'processed_items',
        'error_log',
    ];

    protected $casts = [
        'total_items' => 'integer',
        'processed_items' => 'integer',
    ];

    /**
     * Increment the processed counter safely.
     */
    public function incrementProcessed(int $count = 1): void
    {
        $this->increment('processed_items', $count);

        if ($this->processed_items >= $this->total_items && $this->total_items > 0) {
            $this->update(['status' => 'success']);
        }
    }

    /**
     * Mark job as failed with log error.
     */
    public function markFailed(string $error): void
    {
        $this->update([
            'status' => 'failed',
            'error_log' => mb_substr($error, 0, 5000),
        ]);
    }
}
