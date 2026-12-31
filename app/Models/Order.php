<?php

namespace App\Models;

use App\model\User;
use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    protected $fillable = [
        'user_id',
        'service_provider_id',
        'service_category',
        'description',
        'status',
        'price',
        'guest_name',
        'guest_contact',
        'conversation_id',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function serviceProvider()
    {
        return $this->belongsTo(ServiceProvider::class, 'service_provider_id');
    }
}
