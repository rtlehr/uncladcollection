<?php

namespace App\Observers;

use App\Models\Order;
use App\Services\Notifications\CustomerNotificationService;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

class OrderObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(private readonly CustomerNotificationService $notifications) {}

    public function updated(Order $order): void
    {
        if (! $order->wasChanged('status')) return;
        $order->loadMissing('user');
        if (! $order->user) return;

        $details = match ($order->status) {
            Order::STATUS_PAID => ['Order paid', "Your order {$order->order_number} has been paid. View your order for delivery and fulfillment details."],
            Order::STATUS_FAILED => ['Payment unsuccessful', "Payment for order {$order->order_number} was unsuccessful. Your card was not charged by this website."],
            Order::STATUS_CANCELED => ['Order canceled', "Order {$order->order_number} was canceled."],
            Order::STATUS_REFUNDED => ['Order refunded', "Order {$order->order_number} has been refunded."],
            Order::STATUS_PARTIALLY_REFUNDED => ['Order partially refunded', "A partial refund was issued for order {$order->order_number}."],
            default => null,
        };

        if (! $details) return;
        $pickup = $order->shipping_method_snapshot['pickup'] ?? null;
        $shippingMessage = $pickup
            ? 'Local pickup (free): '.$pickup['name'].' — '.$pickup['address'].'. '.($pickup['hours'] ?? '').' '.($pickup['instructions'] ?? '').' Wait for your ready-for-pickup notification.'
            : ($order->shipping_method_snapshot ? 'Shipping: '.$order->shipping_method_snapshot['name'].' ($'.number_format($order->shipping_cents / 100, 2).').' : '');
        if ($order->status === Order::STATUS_PAID && $shippingMessage !== '') $details[1] .= ' '.$shippingMessage;
        $this->notifications->send(
            $order->user,
            'orders',
            $details[0],
            $details[1],
            route('account.orders.show', $order),
            'View order',
            ['order_id' => $order->id, 'status' => $order->status],
            $order->status === Order::STATUS_PAID ? 'order.confirmed' : 'order.status_updated',
            [
                'order_number' => $order->order_number,
                'order_total' => $order->total_formatted,
                'order_shipping' => $shippingMessage,
                'order_status' => str($order->status)->replace('_', ' ')->title()->toString(),
                'order_message' => $details[1],
                'order_url' => route('account.orders.show', $order),
            ],
        );
    }
}
