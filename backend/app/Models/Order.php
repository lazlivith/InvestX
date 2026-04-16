<?php

namespace App\Models;

use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    use HasUuid;

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'user_id',
        'wallet_id',
        'ticker',
        'type',
        'side',
        'status',
        'quantity',
        'limit_price',
    ];

    protected $casts = [
        'quantity' => 'float',
        'limit_price' => 'float',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function wallet()
    {
        return $this->belongsTo(Wallet::class);
    }
}
