<?php

namespace App\Services;

use App\Enums\OrderFulfillmentStatus;
use App\Models\Order;
use App\Models\OrderFulfillmentEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use App\Services\Notifications\CustomerNotificationService;

class OrderFulfillmentService
{
    public function __construct(private readonly CustomerNotificationService $notifications) {}
    public function update(Order $order, array $data, ?User $actor = null): Order
    {
        return DB::transaction(function () use ($order, $data, $actor): Order {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            $status = OrderFulfillmentStatus::from($data['fulfillment_status']);
            $pickup = $order->shipping_method_snapshot['pickup'] ?? null;
            $pickupStatus = in_array($status, [OrderFulfillmentStatus::ReadyForPickup, OrderFulfillmentStatus::Collected], true);
            if ($pickupStatus && (! $pickup || ! $order->isPaid())) {
                throw \Illuminate\Validation\ValidationException::withMessages(['fulfillment_status'=>'Only paid pickup orders can be marked ready for pickup or collected.']);
            }
            if ($pickup && in_array($status, [OrderFulfillmentStatus::Shipped, OrderFulfillmentStatus::Delivered], true)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['fulfillment_status'=>'Pickup orders cannot be marked shipped or delivered.']);
            }
            if ($pickup && $status === OrderFulfillmentStatus::Fulfilled && $order->fulfillment_status !== OrderFulfillmentStatus::Collected && $order->fulfillment_status !== OrderFulfillmentStatus::Fulfilled) {
                throw \Illuminate\Validation\ValidationException::withMessages(['fulfillment_status'=>'Confirm collection before marking a pickup order fulfilled.']);
            }
            if ($status === OrderFulfillmentStatus::Collected && ! in_array($order->fulfillment_status, [OrderFulfillmentStatus::ReadyForPickup, OrderFulfillmentStatus::Collected], true)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['fulfillment_status'=>'Mark the order ready for pickup before confirming collection.']);
            }
            if ($pickup && in_array($order->fulfillment_status, [OrderFulfillmentStatus::Collected, OrderFulfillmentStatus::Fulfilled], true) && ! in_array($status, [OrderFulfillmentStatus::Collected, OrderFulfillmentStatus::Fulfilled], true)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['fulfillment_status'=>'A collected order cannot return to an earlier pickup status.']);
            }
            $changed = $order->fulfillment_status !== $status;
            $updates = [
                'fulfillment_status' => $status->value,
                'shipping_carrier' => $pickup ? null : ($data['shipping_carrier'] ?? null),
                'tracking_number' => $pickup ? null : ($data['tracking_number'] ?? null),
                'fulfillment_notes' => $data['fulfillment_notes'] ?? null,
            ];

            if ($status === OrderFulfillmentStatus::Shipped && ! $order->shipped_at) {
                $updates['shipped_at'] = now();
            }
            if ($status === OrderFulfillmentStatus::Delivered && ! $order->delivered_at) {
                $updates['delivered_at'] = now();
            }
            if (in_array($status, [OrderFulfillmentStatus::Fulfilled, OrderFulfillmentStatus::Collected], true) && ! $order->fulfilled_at) {
                $updates['fulfilled_at'] = now();
            }

            $order->update($updates);

            OrderFulfillmentEvent::create([
                'order_id' => $order->id,
                'user_id' => $actor?->id,
                'status' => $status->value,
                'note' => $data['event_note'] ?? null,
                'metadata' => [
                    'shipping_carrier' => $updates['shipping_carrier'],
                    'tracking_number' => $updates['tracking_number'],
                ],
                'created_at' => now(),
            ]);

            $updated = $order->refresh()->loadMissing('user');
            DB::afterCommit(function () use ($updated, $status, $pickup, $changed): void {
                if (! $updated->user || ($pickup && ! $changed)) return;
                $label = str($status->value)->replace('_', ' ')->title()->toString();
                $message = "Order {$updated->order_number} is now {$label}.";
                if ($status === OrderFulfillmentStatus::ReadyForPickup && $pickup) {
                    $message .= ' Collect at '.$pickup['name'].' — '.$pickup['address'].'. '.($pickup['hours'] ?? '').' '.($pickup['instructions'] ?? '');
                }
                if ($updated->tracking_number) $message .= " Tracking: {$updated->tracking_number}.";
                $this->notifications->send($updated->user, 'fulfillment', "Order {$label}", $message, route('account.orders.show', $updated), 'View order', ['order_id' => $updated->id, 'status' => $status->value], 'order.fulfillment_updated', [
                    'order_number' => $updated->order_number,
                    'fulfillment_status' => $label,
                    'tracking_number' => $pickup ? 'Not applicable — local pickup' : ($updated->tracking_number ?: 'Not available'),
                    'order_url' => route('account.orders.show', $updated),
                ]);
            });
            return $updated;
        });
    }
}
