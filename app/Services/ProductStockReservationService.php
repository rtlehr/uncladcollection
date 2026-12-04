<?php

namespace App\Services;

use App\Models\Order;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/** Called within the order transaction. Lock variants in ascending ID order. */
final class ProductStockReservationService
{
    public function reserve(Order $order): void
    {
        $totals = [];
        foreach ($order->items as $item) {
            $id = $item->configuration_snapshot['inventory_variant_id'] ?? null;
            if ($id === null) continue;
            $id = (int) $id;
            if (isset($totals[$id]) && $totals[$id]['asset_id'] !== (int) $item->asset_id) {
                throw new LogicException('Inconsistent inventory variant ownership.');
            }
            $totals[$id] ??= ['asset_id' => (int) $item->asset_id, 'quantity' => 0];
            $totals[$id]['quantity'] += (int) $item->quantity;
        }
        ksort($totals, SORT_NUMERIC);
        foreach ($totals as $id => $entry) {
            $variant = ProductVariant::query()->lockForUpdate()->findOrFail($id);
            if (! $variant->is_active || (int) $variant->asset_id !== $entry['asset_id']) {
                throw ValidationException::withMessages(['cart' => 'A selected product combination is no longer available.']);
            }
            if ($variant->inventory_mode !== 'stocked') continue;
            $quantity = $entry['quantity'];
            if ($quantity < 1 || $quantity > $variant->on_hand - $variant->reserved_quantity) {
                throw ValidationException::withMessages(['cart' => 'Stock has changed during checkout. Review your cart and try again.']);
            }
            $variant->increment('reserved_quantity', $quantity);
            DB::table('product_stock_reservations')->insert([
                'order_id' => $order->id, 'product_variant_id' => $id,
                'quantity' => $quantity, 'status' => 'reserved',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function hasReservations(Order $order): bool
    {
        return DB::table('product_stock_reservations')->where('order_id', $order->id)->exists();
    }

    /** Caller must hold the order lock; all stock and payment updates commit together. */
    public function resolve(Order $order, bool $paid): void
    {
        $rows = DB::table('product_stock_reservations')->where('order_id', $order->id)
            ->orderBy('product_variant_id')->lockForUpdate()->get();
        foreach ($rows as $row) {
            if ($row->status !== 'reserved') {
                if ($paid && $row->status === 'released') {
                    throw new LogicException('Payment received after stock release for order '.$order->id.'. Reconciliation required.');
                }
                continue;
            }
            $variant = ProductVariant::query()->lockForUpdate()->findOrFail($row->product_variant_id);
            $quantity = (int) $row->quantity;
            if ($variant->reserved_quantity < $quantity || $variant->on_hand < $variant->reserved_quantity) {
                throw new LogicException('Inventory reservation balance mismatch for order '.$order->id);
            }
            $variant->reserved_quantity -= $quantity;
            if ($paid) $variant->on_hand -= $quantity;
            $variant->save();
            if ($paid) {
                $variant->movements()->create([
                    'user_id' => null, 'quantity_delta' => -$quantity,
                    'balance_after' => $variant->on_hand, 'reason' => 'Paid order '.$order->order_number,
                ]);
            }
            DB::table('product_stock_reservations')->where('id', $row->id)->update([
                'status' => $paid ? 'consumed' : 'released', 'resolved_at' => now(), 'updated_at' => now(),
            ]);
        }
    }
}
