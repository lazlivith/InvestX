<?php

namespace App\Models;

use App\Traits\HasUuid;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class News extends Model
{
    use HasFactory, HasUuid;

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'ticker', 'title', 'description', 'url',
        'published_at', 'nlp_score', 'llm_score', 'sentiment_label'
    ];

    protected $casts = [
        'published_at' => 'datetime',
        'nlp_score' => 'float',
        'llm_score' => 'float',
    ];
}
