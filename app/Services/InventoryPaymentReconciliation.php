<?php

namespace App\Services;

use App\Commerce\Checkout\CheckoutEngine;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class InventoryPaymentReconciliation
{
    public function __construct(private InventoryPaymentGateway $gateway, private CheckoutEngine $checkout) {}

    public function run(Order $order, bool $cancel = false, ?int $actor = null): string
    {
        $result = 'review_required';
        try {
            $order->refresh();
            if (! $this->outstanding($order)) return $result = 'already_resolved';
            if ($order->payment_provider !== Order::PAYMENT_PROVIDER_STRIPE || ! $order->stripe_checkout_session_id
                || ! in_array($order->status, [Order::STATUS_PENDING, Order::STATUS_FAILED], true)) {
                return $result = 'review_required';
            }
            $session = $this->gateway->retrieve($order->stripe_checkout_session_id);
            $this->validateSession($order, $session);
            if ($cancel && $session->status === 'open' && $session->payment_status === 'unpaid') {
                // Stripe, not the local clock, decides whether payment or expiration wins.
                $session = $this->gateway->expire($order->stripe_checkout_session_id);
                $this->validateSession($order, $session);
            }
            return $result = DB::transaction(function () use ($order, $session): string {
                $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
                if (! $this->outstanding($locked)) return 'already_resolved';
                $this->validateSession($locked, $session);
                if (! in_array($locked->status, [Order::STATUS_PENDING, Order::STATUS_FAILED], true)) return 'review_required';
                if ($session->payment_status === 'paid' && $session->status === 'complete' && is_string($session->payment_intent ?? null) && $session->payment_intent !== '') {
                    $locked->update(['payment_reference' => $session->payment_intent, 'stripe_payment_intent_id' => $session->payment_intent]);
                    $this->checkout->markPaid($locked);
                    return 'paid';
                }
                if ($session->status === 'expired' && $session->payment_status === 'unpaid') {
                    $this->checkout->closeUnpaid($locked, true);
                    return 'released';
                }
                return $session->status === 'open' ? 'open' : 'review_required';
            }, attempts: 3);
        } catch (Throwable $e) {
            // Do not log remote response bodies or secrets. A provider error never releases stock.
            $result = 'verification_failed';
            return $result;
        } finally {
            DB::table('inventory_reconciliation_events')->insert([
                'order_id' => $order->id, 'user_id' => $actor,
                'action' => $cancel ? 'cancel' : 'reconcile', 'result' => $result,
                'created_at' => now(),
            ]);
        }
    }

    private function outstanding(Order $order): bool
    {
        return DB::table('product_stock_reservations')->where('order_id', $order->id)->where('status', 'reserved')->exists();
    }

    private function validateSession(Order $order, object $session): void
    {
        $metadata = $session->metadata ?? null;
        if ($order->payment_provider !== Order::PAYMENT_PROVIDER_STRIPE
            || ($session->id ?? null) !== $order->stripe_checkout_session_id
            || ($session->mode ?? null) !== 'payment'
            || (string) ($metadata->order_id ?? '') !== (string) $order->id
            || ($metadata->order_number ?? null) !== $order->order_number
            || (string) ($metadata->user_id ?? '') !== (string) $order->user_id
            || ($metadata->checkout_type ?? null) !== 'cart'
            || (string) ($metadata->commerce_version ?? '') !== (string) $order->commerce_version
            || ! isset($session->amount_total) || (int) $session->amount_total !== $order->total_cents
            || strtoupper((string) ($session->currency ?? '')) !== strtoupper($order->currency)) {
            throw new RuntimeException('Stripe checkout identity or amount mismatch.');
        }
    }
}
