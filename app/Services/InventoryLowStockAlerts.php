<?php
namespace App\Services;

use App\Models\Asset;
use App\Models\ProductVariant;
use App\Models\User;
use App\Notifications\CustomerAccountNotification;
use Illuminate\Support\Facades\DB;

class InventoryLowStockAlerts
{
    public function run(): int
    {
        if (! config('inventory.low_stock_notifications') || ! app(MarketplaceFeatureService::class)->enabled('store')) return 0;
        $recipients = User::query()->where('is_disabled', false)->whereNotNull('email_verified_at')->get()->filter(fn (User $user) => $user->hasPermission('view_admin') && $user->hasPermission('manage_images'));
        if ($recipients->isEmpty()) return 0;
        $count = 0;
        ProductVariant::query()->where(fn ($q) => $q->where('low_stock_alerted', true)->orWhere(fn ($q) => $q->where('is_active', true)->where('inventory_mode', 'stocked')->whereRaw('on_hand <= reserved_quantity + low_stock_threshold')))->chunkById(100, function ($variants) use ($recipients, &$count) {
            foreach ($variants as $candidate) {
                $alert = DB::transaction(function () use ($candidate, $recipients) {
                    $variant = ProductVariant::query()->lockForUpdate()->find($candidate->id);
                    if (! $variant) return null;
                    $asset = Asset::find($variant->asset_id);
                    $available = max(0, $variant->on_hand - $variant->reserved_quantity);
                    $low = $asset?->fulfillment_type?->requiresShipment() && $variant->is_active && $variant->inventory_mode === 'stocked' && $available <= $variant->low_stock_threshold;
                    if (! $low) {
                        if ($variant->low_stock_alerted) $variant->forceFill(['low_stock_alerted' => false])->save();
                        return null;
                    }
                    if ($variant->low_stock_alerted) return null;
                    $title = $available === 0 ? 'Inventory out of stock' : 'Inventory low stock';
                    $message = "{$asset->title} ({$variant->sku}): {$available} available; threshold {$variant->low_stock_threshold}.";
                    $url = url('/admin/assets/inventory').'?'.http_build_query(['search' => $variant->sku]);
                    foreach ($recipients as $user) {
                        $user->notifyNow(new CustomerAccountNotification('inventory', $title, $message, $url, 'View inventory', ['variant_id' => $variant->id], ['database']));
                    }
                    $variant->forceFill(['low_stock_alerted' => true])->save();
                    return [$title, $message, $url, $variant->id];
                });
                if ($alert === null) continue;
                $count++;
                if (config('inventory.low_stock_email')) {
                    foreach ($recipients as $user) {
                        try {
                            $user->notify(new CustomerAccountNotification('inventory', $alert[0], $alert[1], $alert[2], 'View inventory', ['variant_id' => $alert[3]], ['mail']));
                        } catch (\Throwable $e) { report($e); }
                    }
                }
            }
        });
        return $count;
    }
}
