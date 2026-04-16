<?php

namespace App\Services;

use App\Models\News;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class NewsService
{
    protected $apiKey;
    protected $baseUrl = 'https://newsapi.org/v2/everything';

    public function __construct()
    {
        $this->apiKey = config('services.newsapi.key');
    }

    /**
     * Recupere et stocke les news pour un ticker specifique
     */
    public function fetchNewsForTicker($ticker)
    {
        $response = Http::withoutVerifying()->get($this->baseUrl, [
            'q' => $ticker . ' stock market',
            'language' => 'en',
            'sortBy' => 'publishedAt',
            'apiKey' => $this->apiKey,
        ]);

        if ($response->successful()) {
            $articles = $response->json()['articles'];

            foreach ($articles as $article) {
                if ($article['title'] === '[Removed]') {
                    continue;
                }

                News::updateOrCreate(
                    ['url' => $article['url']],
                    [
                        'id' => Str::uuid(),
                        'ticker' => $ticker,
                        'title' => $article['title'],
                        'description' => $article['description'],
                        'published_at' => Carbon::parse($article['publishedAt']),
                    ]
                );
            }

            return count($articles);
        }

        return 0;
    }
}
