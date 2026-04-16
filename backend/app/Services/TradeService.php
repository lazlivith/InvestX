<?php

namespace App\Services;

use App\Models\Position;
use App\Models\Transaction;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Exception;

class TradeService
{
    /**
     * Point d'entrée générique pour l'exécution d'un ordre
     */
    public function executeOrder($wallet, array $orderData, $currentPrice)
    {
        // On vérifie si un ordre existant est passé (cas d'un ordre LIMIT en cours d'exécution)
        $order = isset($orderData['id']) ? Order::find($orderData['id']) : null;

        if ($orderData['side'] === 'BUY') {
            return $this->executeBuyOrder($wallet, $orderData['ticker'], $orderData['quantity'], $currentPrice, $order);
        }
        
        return $this->executeSellOrder($wallet, $orderData['ticker'], $orderData['quantity'], $currentPrice, $order);
    }

    public function executeBuyOrder($wallet, $ticker, $quantity, $currentPrice, $order = null)
    {
        return DB::transaction(function () use ($wallet, $ticker, $quantity, $currentPrice, $order) {
            $totalCost = $quantity * $currentPrice;

            if (!$order) {
                // MARKET Order : On vérifie et on débite maintenant
                if ($wallet->cash_available < $totalCost) {
                    throw new Exception("Fonds insuffisants. Requis: $totalCost, Disponible: $wallet->cash_available");
                }
                $wallet->decrement('cash_available', $totalCost);

                $order = Order::create([
                    'user_id'   => $wallet->user_id,
                    'wallet_id' => $wallet->id,
                    'ticker'    => $ticker,
                    'type'      => 'MARKET',
                    'side'      => 'BUY',
                    'status'    => 'COMPLETED',
                    'quantity'  => $quantity,
                ]);
            } else {
                // LIMIT Order : L'argent a déjà été bloqué (Escrow) à la création de l'ordre
                $order->update(['status' => 'COMPLETED']);
                
                // Note: Si le prix d'exécution est meilleur que le limit_price, 
                // on pourrait rendre la différence ici (Price Improvement).
            }

            // 1. Enregistrement de la Transaction
            Transaction::create([
                'order_id'        => $order->id,
                'wallet_id'       => $wallet->id,
                'ticker'          => $ticker,
                'execution_price' => $currentPrice,
                'quantity'        => $quantity,
                'transaction_fees' => 0,
                'executed_at'     => now(),
            ]);

            // 2. Mise à jour de la Position (PMP)
            $position = Position::where('wallet_id', $wallet->id)
                                ->where('ticker', $ticker)
                                ->first();

            if ($position) {
                $oldTotalValue = $position->average_purchase_price * $position->quantity;
                $newPurchaseValue = $currentPrice * $quantity;
                $newTotalQuantity = $position->quantity + $quantity;

                $newPump = ($oldTotalValue + $newPurchaseValue) / $newTotalQuantity;

                $position->update([
                    'quantity' => $newTotalQuantity,
                    'average_purchase_price' => $newPump
                ]);
            } else {
                Position::create([
                    'wallet_id' => $wallet->id,
                    'ticker'    => $ticker,
                    'quantity'  => $quantity,
                    'average_purchase_price' => $currentPrice
                ]);
            }

            return [
                'status' => 'success',
                'message' => "Achat de $quantity $ticker réussi",
                'new_balance' => $wallet->fresh()->cash_available
            ];
        });
    }

    /**
     * Exécute une vente d'action (Market Order)
     */
    public function executeSellOrder($wallet, $ticker, $quantity, $currentPrice, $order = null)
    {
        return DB::transaction(function () use ($wallet, $ticker, $quantity, $currentPrice, $order) {
            // 1. Vérification de la possession des titres
            $position = Position::where('wallet_id', $wallet->id)
                                ->where('ticker', $ticker)
                                ->first();

            if (!$position || $position->quantity < $quantity) {
                throw new Exception("Quantité insuffisante de $ticker en portefeuille.");
            }

            // 2. Calcul du gain financier
            $totalGain = $quantity * $currentPrice;

            // Calcul du Profit réalisé pour l'historique : (Prix Vente - PUMP) * Quantité
            $realizedPnL = ($currentPrice - $position->average_purchase_price) * $quantity;

            if (!$order) {
                $order = Order::create([
                    'user_id'   => $wallet->user_id,
                    'wallet_id' => $wallet->id,
                    'ticker'    => $ticker,
                    'type'      => 'MARKET',
                    'side'      => 'SELL',
                    'status'    => 'COMPLETED',
                    'quantity'  => $quantity,
                ]);
            } else {
                $order->update(['status' => 'COMPLETED']);
            }

            // 4. Crédit du Wallet (on remet le cash disponible)
            $wallet->increment('cash_available', $totalGain);

            // 5. Enregistrement de la Transaction
            Transaction::create([
                'order_id'        => $order->id,
                'wallet_id'       => $wallet->id,
                'ticker'          => $ticker,
                'execution_price' => $currentPrice,
                'quantity'        => -$quantity, // Valeur négative pour indiquer une sortie
                'transaction_fees' => 0,
                'realized_pnl'    => $realizedPnL, // Ajouté pour stocker le PnL réalisé
                'executed_at'     => now(),
            ]);

            // 6. Mise à jour de la Position
            $newQuantity = $position->quantity - $quantity;

            if ($newQuantity == 0) {
                $position->delete(); // On ferme la position si tout est vendu
            } else {
                $position->update([
                    'quantity' => $newQuantity
                    // Le PUMP ne change pas lors d'une vente !
                ]);
            }

            return [
                'status' => 'success',
                'message' => "Vente de $quantity $ticker réussie",
                'ticker' => $ticker,
                'sell_price' => $currentPrice,
                'pump_at_sale' => $position->average_purchase_price,
                'realized_pnl' => $realizedPnL,
                'new_balance' => $wallet->fresh()->cash_available
            ];
        });
    }
}
