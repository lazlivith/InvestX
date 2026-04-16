<?php

namespace App\Models;

use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;

class Position extends Model
{
    use HasUuid;

    protected $keyType = 'string';
    public $incrementing = false;
    protected $fillable = ['wallet_id', 'ticker', 'quantity', 'average_purchase_price'];

    protected $casts = [
        'quantity'               => 'float',
        'average_purchase_price' => 'float',
    ];

    public function wallet()
    {
        return $this->belongsTo(Wallet::class);
    }
}

