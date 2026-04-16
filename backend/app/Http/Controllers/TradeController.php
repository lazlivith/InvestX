<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Services\PriceService;
use App\Services\TradeService;
use Illuminate\Http\Request;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Exception;

class TradeController extends Controller
{
    protected $tradeService;

    public function __construct(TradeService $tradeService)
    {
        $this->tradeService = $tradeService;
    }

    public function placeOrder(Request $request, PriceService $priceService)
    {
        $request->validate([
            'ticker' => 'required|string',
            'quantity' => 'required|numeric|min:0.01',
            'type' => 'required|in:MARKET,LIMIT',
            'side' => 'required|in:BUY,SELL',
            'limit_price' => 'required_if:type,LIMIT|numeric|nullable',
        ]);

        $user = auth('api')->user();
        $wallet = $user->wallet;

        if ($request->type === 'MARKET') {
            // Exécution immédiate avec le prix temps réel
            $price = $priceService->getCurrentPrice($request->ticker);
            return $this->tradeService->executeOrder($wallet, $request->all(), $price);
        }

        // Logique d'Escrow : On bloque les fonds immédiatement pour un achat LIMIT
        if ($request->side === 'BUY') {
            $escrowAmount = $request->quantity * $request->limit_price;
            if ($wallet->cash_available < $escrowAmount) {
                return response()->json(['error' => 'Solde insuffisant pour bloquer les fonds de cet ordre limite.'], 422);
            }
            // On retire l'argent du solde disponible (il reste sur le wallet mais n'est plus "utilisable")
            $wallet->decrement('cash_available', $escrowAmount);
        }

        // Ordre LIMIT : On l'enregistre avec le statut 'PENDING'
        $order = Order::create([
            'user_id'     => $user->id,
            'wallet_id'   => $wallet->id,
            'ticker'      => strtoupper($request->ticker),
            'type'        => 'LIMIT',
            'side'        => $request->side,
            'quantity'    => $request->quantity,
            'limit_price' => $request->limit_price,
            'status'      => 'PENDING',
        ]);

        return response()->json(['message' => 'Ordre limite placé avec succès', 'order' => $order]);
    }

    public function buy(Request $request, PriceService $priceService)
    {
        $request->validate([
            'ticker' => 'required|string',
            'quantity' => 'required|numeric|min:0.01',
        ]);

        $user = auth('api')->user();

        try {
            // ÉTAPE CRUCIALE : On récupère le prix réel côté serveur
            $realTimePrice = $priceService->getCurrentPrice($request->ticker);

            $result = $this->tradeService->executeBuyOrder(
                $user->wallet,
                $request->ticker,
                $request->quantity,
                $realTimePrice
            );

            return response()->json($result, 200);
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function sell(Request $request, PriceService $priceService)
    {
        $request->validate([
            'ticker' => 'required|string',
            'quantity' => 'required|numeric|min:0.01',
        ]);

        $user = auth('api')->user();
        $wallet = $user->wallet;

        try {
            // ÉTAPE CRUCIALE : On récupère le prix réel côté serveur pour sécuriser la transaction
            $realTimePrice = $priceService->getCurrentPrice($request->ticker);

            $result = $this->tradeService->executeSellOrder(
                $wallet,
                $request->ticker,
                $request->quantity,
                $realTimePrice
            );

            return response()->json($result, 200);
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    /**
     * Liste les ordres en attente (LIMIT)
     */
    public function openOrders()
    {
        $user = auth('api')->user();

        $orders = Order::where('wallet_id', $user->wallet->id)
            ->whereIn('status', ['PENDING', 'OPEN'])
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => $orders
        ]);
    }

    public function orders(Request $request)
    {
        $user = auth('api')->user();

        $query = \App\Models\Order::where('wallet_id', $user->wallet->id);

        // Filtre optionnel par ticker (ex: ?ticker=AAPL)
        if ($request->filled('ticker')) {
            $query->where('ticker', strtoupper($request->ticker));
        }

        // Filtre par date (début et fin)
        if ($request->filled('start_date')) {
            $query->whereDate('created_at', '>=', $request->start_date);
        }
        if ($request->filled('end_date')) {
            $query->whereDate('created_at', '<=', $request->end_date);
        }

        // Système de tri dynamique
        $sortField = $request->query('sort_by', 'date'); // par défaut 'date'
        $sortOrder = $request->query('sort_order', 'desc'); // par défaut 'desc'

        $allowedSorts = [
            'date' => 'created_at',
            'price' => 'limit_price',
            'quantity' => 'quantity'
        ];

        $column = $allowedSorts[$sortField] ?? 'created_at';
        $direction = in_array(strtolower($sortOrder), ['asc', 'desc']) ? $sortOrder : 'desc';

        // Pagination : par défaut 15 éléments par page
        $orders = $query->orderBy($column, $direction)
            ->paginate($request->query('per_page', 15));

        return response()->json($orders);
    }

    /**
     * Récupère l'historique des transactions financières (exécutions)
     */
    public function transactions(Request $request)
    {
        $user = auth('api')->user();
        $wallet = $user->wallet;

        if (!$wallet) {
            return response()->json(['error' => 'Portefeuille introuvable'], 404);
        }

        $query = $wallet->transactions();

        // Filtres optionnels
        if ($request->filled('ticker')) {
            $query->where('ticker', strtoupper($request->ticker));
        }

        if ($request->filled('start_date')) {
            $query->whereDate('executed_at', '>=', $request->start_date);
        }

        if ($request->filled('end_date')) {
            $query->whereDate('executed_at', '<=', $request->end_date);
        }

        // Tri par date d'exécution la plus récente par défaut
        $transactions = $query->orderBy('executed_at', 'desc')
            ->paginate($request->query('per_page', 15));

        return response()->json([
            'status' => 'success',
            'data' => $transactions
        ]);
    }

    /**
     * Annule un ordre en attente et rembourse l'escrow si nécessaire
     */
    public function cancelOrder($id)
    {
        $user = auth('api')->user();
        $wallet = $user->wallet;

        $order = Order::where('id', $id)
            ->where('wallet_id', $wallet->id)
            ->firstOrFail();

        if ($order->status !== 'PENDING') {
            return response()->json(['error' => 'Cet ordre ne peut plus être annulé (statut: ' . $order->status . ')'], 422);
        }

        return DB::transaction(function () use ($order, $wallet) {
            $order->update(['status' => 'CANCELLED']);

            // Si c'était un achat LIMIT, on rend l'argent bloqué au portefeuille
            if ($order->side === 'BUY' && $order->type === 'LIMIT') {
                $refundAmount = $order->quantity * $order->limit_price;
                $wallet->increment('cash_available', $refundAmount);
                return response()->json([
                    'status' => 'success',
                    'message' => 'Ordre annulé. ' . number_format($refundAmount, 2) . ' ont été restitués à votre solde.',
                    'new_balance' => $wallet->fresh()->cash_available
                ]);
            }

            return response()->json(['status' => 'success', 'message' => 'Ordre de vente annulé.']);
        });
    }

    public function portfolio(PriceService $priceService)
    {
        $user = auth('api')->user();
        $wallet = $user->wallet;
        $positions = $user->wallet->positions;

        // Pour un vrai projet, le "current_price" viendrait d'une API de prix en temps réel
        // Ici, on simule pour le calcul de l'Equity
        $totalEquity = $wallet->cash_available;
        $positions = $user->wallet->positions;

        $portfolioData = $positions->map(function ($position) use (&$totalEquity, $priceService) {
            try {
                $currentPrice = $priceService->getCurrentPrice($position->ticker);
            } catch (Exception $e) {
                $currentPrice = $position->average_purchase_price; // Fallback sur le PUMP si l'API échoue
            }

            $value = (float) $position->quantity * $currentPrice;
            $totalEquity += $value;

            return [
                'ticker' => $position->ticker,
                'quantity' => $position->quantity,
                'pump' => $position->average_purchase_price,
                'current_price' => $currentPrice,
                'unrealized_pnl' => ($currentPrice - $position->average_purchase_price) * $position->quantity,
            ];
        });

        return response()->json([
            'username' => $user->username,
            'cash_available' => $wallet->cash_available,
            'total_equity' => $totalEquity,
            'currency' => $wallet->currency,
            'positions' => $portfolioData
        ]);
    }

    /**
     * Récupère le portfolio détaillé avec P&L temps réel.
     */
    public function getPortfolio(PriceService $priceService)
    {
        $user = auth('api')->user();
        $wallet = $user->wallet;

        if (!$wallet) {
            return response()->json(['error' => 'Portefeuille introuvable'], 404);
        }

        $positions = $wallet->positions;
        $tickers = $positions->pluck('ticker')->unique()->toArray();

        // On récupère tous les prix d'un coup
        $prices = $priceService->getMultiplePrices($tickers);

        $portfolio = $positions->map(function ($position) use ($prices) {
            $ticker = strtoupper($position->ticker);
            $currentPrice = $prices[$ticker] ?? (float) $position->average_purchase_price;

            $currentValue = $position->quantity * $currentPrice;
            $totalCost = $position->quantity * $position->average_purchase_price;
            $unrealizedPnL = $currentValue - $totalCost;

            return [
                'ticker' => $position->ticker,
                'quantity' => (float) $position->quantity,
                'average_buy_price' => (float) $position->average_purchase_price,
                'current_price' => $currentPrice,
                'current_value' => round($currentValue, 2),
                'unrealized_pnl' => round($unrealizedPnL, 2),
                'pnl_percentage' => $totalCost > 0 ? round(($unrealizedPnL / $totalCost) * 100, 2) : 0,
            ];
        });

        return response()->json([
            'status' => 'success',
            'portfolio' => $portfolio,
            'total_portfolio_value' => round($portfolio->sum('current_value'), 2),
            'cash_available' => $wallet->cash_available
        ]);
    }
}
