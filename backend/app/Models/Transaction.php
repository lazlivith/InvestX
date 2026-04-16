<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Transaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'wallet_id',
        'order_id',
        'realized_pnl', // Ajouté pour aligner avec la migration
        'ticker',
        'execution_price',
        'quantity',
        'transaction_fees',
        'executed_at'
    ];


    protected $casts = [
        'execution_price' => 'float',
        'quantity' => 'float',
        'transaction_fees' => 'float',
        'realized_pnl' => 'float', // Ajouté pour aligner avec la migration
    ];


    // Si tu n'as pas créé les colonnes created_at/updated_at
    // pour cette table, n'oublie pas :
    public $timestamps = false;
}
