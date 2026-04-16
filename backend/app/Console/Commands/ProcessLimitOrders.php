<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Order;
use App\Services\PriceService;
use App\Services\TradeService;
use App\Notifications\OrderExecutedNotification;

class ProcessLimitOrders extends Command
{
    protected $signature = 'orders:process';
    protected $description = 'Vérifie et exécute les ordres LIMIT en attente';

    public function handle(PriceService $priceService, TradeService $tradeService)
    {
        $pendingOrders = Order::where('status', 'PENDING')
            ->where('type', 'LIMIT')
            ->get();

        foreach ($pendingOrders as $order) {
            try {
                $currentPrice = $priceService->getCurrentPrice($order->ticker);

                // Logique de déclenchement
                $shouldExecute = ($order->side === 'BUY' && $currentPrice <= $order->limit_price) 
                              || ($order->side === 'SELL' && $currentPrice >= $order->limit_price);

                if ($shouldExecute) {
                    // On utilise le wallet lié à l'ordre
                    $tradeService->executeOrder($order->wallet, $order->toArray(), $currentPrice);

                    // Envoyer la notification à l'utilisateur propriétaire du wallet
                    $order->wallet->user->notify(new OrderExecutedNotification($order, $currentPrice));

                    $this->info("Ordre {$order->id} ({$order->ticker}) exécuté à {$currentPrice}");
                }
            } catch (\Exception $e) {
                $this->error("Erreur sur l'ordre {$order->id} : " . $e->getMessage());
            }
        }
    }
}