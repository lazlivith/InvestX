<?php

namespace App\Notifications;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Notifications\Messages\MailMessage;

class OrderExecutedNotification extends Notification
{
    use Queueable;

    public function __construct(
        protected Order $order,
        protected float $executedPrice
    ) {}

    /**
     * Channels on which the notification will be sent.
     */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    /**
     * E-mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $side   = $this->order->side;   // BUY | SELL
        $ticker = $this->order->ticker;
        $qty    = $this->order->quantity;
        $price  = number_format($this->executedPrice, 2);

        return (new MailMessage)
            ->subject("Order Executed: {$side} {$qty} {$ticker}")
            ->greeting("Hello {$notifiable->name},")
            ->line("Your {$side} limit order has been executed.")
            ->line("**Asset:** {$ticker}")
            ->line("**Quantity:** {$qty}")
            ->line("**Execution price:** \${$price}")
            ->action('View Portfolio', url('/portfolio'))
            ->line('Thank you for using InvestX!');
    }

    /**
     * Database / array representation of the notification.
     */
    public function toArray(object $notifiable): array
    {
        return [
            'order_id'        => $this->order->id,
            'ticker'          => $this->order->ticker,
            'side'            => $this->order->side,
            'quantity'        => $this->order->quantity,
            'limit_price'     => $this->order->limit_price,
            'executed_price'  => $this->executedPrice,
            'message'         => "{$this->order->side} order for {$this->order->quantity} {$this->order->ticker} executed at \${$this->executedPrice}",
        ];
    }
}
