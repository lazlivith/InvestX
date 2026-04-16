<?php

namespace App\Models;

use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Model;

class Wallet extends Model
{
    use HasUuid;

    protected $keyType = 'string';
    public $incrementing = false;
    protected $fillable = ['user_id', 'cash_available', 'currency'];

    protected $casts = [
        'cash_available' => 'float',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function positions()
    {
        return $this->hasMany(Position::class);
    }

    /**
     * Permet d'utiliser $wallet->balance même si la colonne s'appelle cash_available.
     */
    public function getBalanceAttribute()
    {
        return $this->cash_available;
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    public function transactions()
    {
        return $this->hasMany(Transaction::class);
    }
}
