<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\Cache;
use Exception;

class PriceService
{
    protected $apiKey;
    protected $baseUrl = 'https://finnhub.io/api/v1';

    public function __construct()
    {
        $this->apiKey = config('services.finnhub.key');

        // Test de débogage : Vérifie que la clé est bien chargée depuis la config
        if (empty($this->apiKey)) {
            throw new Exception("Erreur de configuration : La clé API Finnhub (FINNHUB_KEY) n'est pas définie dans votre fichier .env ou votre configuration.");
        }
    }

    /**
     * Récupère le prix actuel (Last Price) d'un ticker
     */
    public function getCurrentPrice(string $ticker): float
    {
        $ticker = strtoupper($ticker);
        $cacheKey = "stock_price_{$ticker}";

        // Cache le prix pendant 60 secondes pour limiter les appels API
        return Cache::remember($cacheKey, 60, function () use ($ticker) {
            // Utilisation de withoutVerifying() pour éviter les erreurs SSL en local (XAMPP)
            $response = Http::withoutVerifying()->withHeaders([
                'Accept' => 'application/json',
            ])->get("{$this->baseUrl}/quote", [
                'symbol' => $ticker,
                'token'  => $this->apiKey,
            ]);

            // Debug : Si l'appel échoue, on renvoie une exception détaillée
            if ($response->failed()) {
                throw new Exception("Finnhub API Error: " . $response->status() . " - " . $response->body());
            }

            $data = $response->json();

            // Vérification robuste de la présence du prix 'c' (Current Price)
            if (!isset($data['c']) || $data['c'] == 0) {
                throw new Exception("Données de prix indisponibles pour {$ticker}. Réponse API: " . json_encode($data));
            }

            return (float) $data['c'];
        });
    }

    /**
     * Récupère les prix pour plusieurs tickers en une seule fois (via Pooling)
     */
    public function getMultiplePrices(array $tickers): array
    {
        $tickers = array_unique(array_map('strtoupper', $tickers));
        $prices = [];
        $missing = [];

        // 1. Vérifier ce qui est déjà en cache
        foreach ($tickers as $ticker) {
            $cacheKey = "stock_price_{$ticker}";
            if (Cache::has($cacheKey)) {
                $prices[$ticker] = (float) Cache::get($cacheKey);
            } else {
                $missing[] = $ticker;
            }
        }

        if (empty($missing)) return $prices;

        // 2. Récupérer les prix manquants en parallèle pour gagner du temps
        // Note: Cela compte toujours comme N appels dans votre limite Finnhub
        $responses = Http::pool(fn (Pool $pool) => 
            collect($missing)->map(fn ($ticker) => 
                $pool->as($ticker)->withoutVerifying()->withHeaders([
                    'Accept' => 'application/json',
                ])->get("{$this->baseUrl}/quote", [
                    'symbol' => $ticker,
                    'token'  => $this->apiKey,
                ])
            )
        );

        foreach ($responses as $ticker => $response) {
            if ($response->successful()) {
                $data = $response->json();
                $price = (float) ($data['c'] ?? 0);
                if ($price > 0) {
                    Cache::put("stock_price_{$ticker}", $price, 120); // Cache de 2 min
                    $prices[$ticker] = $price;
                }
            }
        }

        return $prices;
    }

    /**
     * Récupère les données historiques (bougies) pour un ticker
     *
     * @param string $ticker Le symbole (ex: AAPL)
     * @param string $resolution Intervalle (1, 5, 15, 30, 60, D, W, M)
     * @param int|null $from Timestamp de début (Défaut: 30 jours en arrière)
     * @param int|null $to Timestamp de fin (Défaut: maintenant)
     */
    public function getHistoricalPrices(string $ticker, string $resolution = 'D', int $from = null, int $to = null): array
    {
        $ticker = strtoupper($ticker);
        $to = $to ?? time();
        $from = $from ?? ($to - (30 * 24 * 60 * 60)); // 30 jours par défaut

        $cacheKey = "stock_history_{$ticker}_{$resolution}_{$from}_{$to}";

        return Cache::remember($cacheKey, 3600, function () use ($ticker, $resolution, $from, $to) {
            $response = Http::withoutVerifying()->withHeaders([
                'Accept' => 'application/json',
            ])->get("{$this->baseUrl}/stock/candle", [
                'symbol'     => $ticker,
                'resolution' => $resolution,
                'from'       => $from,
                'to'         => $to,
                'token'      => $this->apiKey,
            ]);

            if ($response->failed()) {
                throw new Exception("Finnhub Candle API Error: " . $response->status() . " - " . $response->body());
            }

            $data = $response->json();

            // L'API Finnhub renvoie 's' => 'ok' si tout va bien, ou 'no_data' si rien n'est trouvé
            if (isset($data['s']) && $data['s'] !== 'ok') {
                throw new Exception("Aucune donnée historique trouvée pour {$ticker} sur cette période.");
            }

            return $data;
        });
    }
}