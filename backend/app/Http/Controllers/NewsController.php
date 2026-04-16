<?php

namespace App\Http\Controllers;

use App\Models\News;
use Illuminate\Http\Request;

class NewsController extends Controller
{
    public function index($ticker)
    {
        $news = News::where('ticker', $ticker)
            ->whereNotNull('llm_score')
            ->orderBy('published_at', 'desc')
            ->get();

        return response()->json([
            'ticker' => $ticker,
            'global_sentiment' => $news->avg('llm_score'),
            'news_count' => $news->count(),
            'articles' => $news
        ]);
    }

    public function getSentiment($ticker)
    {
        $data = News::where('ticker', $ticker)
            ->whereNotNull('llm_score')
            ->orderBy('published_at', 'desc')
            ->take(5)
            ->get();

        return response()->json([
            'ticker' => $ticker,
            'sentiment_score' => $data->avg('llm_score'),
            'nlp_comparison' => $data->avg('nlp_score'),
            'articles' => $data
        ]);
    }
}
