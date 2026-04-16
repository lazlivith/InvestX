<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\NewsController;
use App\Http\Controllers\TradeController;
use App\Services\NewsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::post('register', [AuthController::class, 'register']);
Route::post('login', [AuthController::class, 'login']);
Route::get('/test-news/{ticker}', function ($ticker, NewsService $newsService) {
    $count = $newsService->fetchNewsForTicker($ticker);

    return response()->json([
        'status' => 'success',
        'ticker' => strtoupper($ticker),
        'articles_fetched' => $count,
    ]);
});
Route::get('/news/sentiment/{ticker}', [NewsController::class, 'index']);
Route::get('/sentiment/{ticker}', [NewsController::class, 'getSentiment']);

Route::middleware('auth:api')->group(function () {
    Route::post('refresh', [AuthController::class, 'refresh']);
    Route::get('me', [AuthController::class, 'me']);
    Route::post('/trade/buy', [TradeController::class, 'buy']);
    Route::post('/trade/sell', [TradeController::class, 'sell']);
    Route::get('/portfolio', [TradeController::class, 'portfolio']);

    // Étape 2 : Historique
    Route::get('/transactions', [TradeController::class, 'transactions']);

    // Étape 3 : Gestion des ordres
    Route::get('/orders', [TradeController::class, 'orders']);
    Route::delete('/orders/{id}', [TradeController::class, 'cancelOrder']);
});
