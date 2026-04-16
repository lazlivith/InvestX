<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use App\Models\News;
use Carbon\Carbon;

class ImportNews extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'news:import {ticker}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Importe les news financières depuis Finnhub';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $ticker = strtoupper($this->argument('ticker'));
        $apiKey = config('services.finnhub.key');

        $this->info("Récupération des news pour $ticker...");

        $response = Http::withoutVerifying()->withHeaders([
            'Accept' => 'application/json',
        ])->get("https://finnhub.io/api/v1/company-news", [
            'symbol' => $ticker,
            'from' => now()->subDays(7)->format('Y-m-d'),
            'to' => now()->format('Y-m-d'),
            'token' => $apiKey,
        ]);

        if (!$response->successful()) {
            $this->error("Finnhub Error: " . $response->body());
            return Command::FAILURE;
        }

        $newsData = $response->json();
        foreach ($newsData as $item) {
            // On utilise le modèle News pour gérer l'UUID automatique (HasUuid)
            News::updateOrCreate(
                ['url' => $item['url']], // Évite les doublons via l'URL unique fournie par Finnhub
                [
                    'ticker'       => $ticker,
                    'title'        => $item['headline'],
                    'description'  => $item['summary'],
                    'published_at' => Carbon::createFromTimestamp($item['datetime']),
                ]
            );
        }
        $this->info(count($newsData) . " articles importés pour $ticker !");
        return Command::SUCCESS;
    }
}
