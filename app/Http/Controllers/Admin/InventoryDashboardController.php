<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\ProductVariant;
use App\Services\ProductInventoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class InventoryDashboardController extends Controller
{
    private function base()
    {
        return DB::table('product_variants as v')->join('assets as a', 'a.id', '=', 'v.asset_id')
            ->whereNull('a.deleted_at')->whereIn('a.fulfillment_type', ['physical', 'hybrid']);
    }

    private function filtered(Request $request)
    {
        $filters = $request->validate(['search' => 'nullable|string|max:200', 'mode' => 'nullable|in:stocked,made_to_order,unlimited', 'status' => 'nullable|in:active,retired,low,out,reserved', 'sort' => 'nullable|in:product,method,on_hand,reserved,available,threshold', 'direction' => 'nullable|in:asc,desc']);
        $query = $this->base();
        if ($search = $filters['search'] ?? null) {
            $query->where(fn ($q) => $q->where('a.title', 'like', '%'.$search.'%')->orWhere('v.sku', 'like', '%'.$search.'%'));
        }
        if ($mode = $filters['mode'] ?? null) $query->where('v.inventory_mode', $mode);
        $status = $filters['status'] ?? null;
        if ($status === 'active' || $status === 'retired') $query->where('v.is_active', $status === 'active');
        if (in_array($status, ['low', 'out', 'reserved'], true)) {
            $query->where('v.inventory_mode', 'stocked')->where('v.is_active', true);
            if ($status === 'low') $query->whereRaw('v.on_hand > v.reserved_quantity AND v.on_hand <= v.reserved_quantity + v.low_stock_threshold');
            if ($status === 'out') $query->whereColumn('v.on_hand', '<=', 'v.reserved_quantity');
            if ($status === 'reserved') $query->where('v.reserved_quantity', '>', 0);
        }
        $sort = $filters['sort'] ?? null;
        $direction = $filters['direction'] ?? 'asc';
        $columns = ['product' => 'a.title', 'method' => 'v.inventory_mode', 'on_hand' => 'v.on_hand', 'reserved' => 'v.reserved_quantity', 'threshold' => 'v.low_stock_threshold'];
        if (in_array($sort, ['on_hand', 'reserved', 'available', 'threshold'], true)) {
            // Untracked quantities are displayed as blanks, and always sort last.
            $query->orderByRaw("CASE WHEN v.inventory_mode = 'stocked' THEN 0 ELSE 1 END");
        }
        if ($sort === 'available') {
            $query->orderByRaw('CASE WHEN v.on_hand > v.reserved_quantity THEN v.on_hand - v.reserved_quantity ELSE 0 END '.$direction);
        } elseif (isset($columns[$sort])) {
            $query->orderBy($columns[$sort], $direction);
            if ($sort === 'product') $query->orderBy('v.sku', $direction);
            if ($sort === 'method') $query->orderBy('v.is_active', $direction);
        }
        return $query->select('v.id', 'v.asset_id', 'v.sku', 'a.title', 'v.inventory_mode', 'v.is_active', 'v.on_hand', 'v.reserved_quantity', 'v.low_stock_threshold')->orderBy('v.id');
    }

    public function index(Request $request)
    {
        $active = $this->base()->where('v.is_active', true);
        $stocked = (clone $active)->where('v.inventory_mode', 'stocked');
        $metrics = [
            'Active SKUs' => (clone $active)->count(),
            'Units on hand' => (int) (clone $stocked)->sum('v.on_hand'),
            'Reserved units' => (int) (clone $stocked)->sum('v.reserved_quantity'),
            'Available units' => (int) (clone $stocked)->sum(DB::raw('CASE WHEN v.on_hand > v.reserved_quantity THEN v.on_hand - v.reserved_quantity ELSE 0 END')),
            'Low-stock SKUs' => (clone $stocked)->whereRaw('v.on_hand > v.reserved_quantity AND v.on_hand <= v.reserved_quantity + v.low_stock_threshold')->count(),
            'Out-of-stock SKUs' => (clone $stocked)->whereColumn('v.on_hand', '<=', 'v.reserved_quantity')->count(),
        ];
        $rows = $this->filtered($request)->paginate(30)->withQueryString();
        $history = null;
        if ($request->filled('history')) {
            $id = $request->validate(['history' => 'integer|min:1'])['history'];
            $variant = (clone $this->base())->where('v.id', $id)->select('v.id', 'v.sku')->first();
            abort_unless($variant, 404);
            $history = ['sku' => $variant->sku, 'movements' => DB::table('product_stock_movements')->where('product_variant_id', $id)->latest('id')->paginate(25, ['id','quantity_delta','balance_after','reason','user_id','created_at'], 'movement_page')->withQueryString()];
        }
        return Inertia::render('Admin/Assets/Inventory', ['metrics' => $metrics, 'variants' => $rows, 'filters' => $request->only('search', 'mode', 'status', 'sort', 'direction'), 'history' => $history]);
    }

    public function threshold(Request $request, Asset $asset, int $variant, ProductInventoryService $service)
    {
        $data = $request->validate(['low_stock_threshold' => 'required|integer|min:0|max:1000000000']);
        $service->updateThreshold($asset, $variant, (int) $data['low_stock_threshold']);
        return back()->with('success', 'Low-stock threshold saved.');
    }

    public function export(Request $request)
    {
        $query = $this->filtered($request);
        return response()->streamDownload(function () use ($query) {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['SKU', 'Product', 'Mode', 'Active', 'On hand', 'Reserved', 'Available', 'Threshold'], ',', '"', '');
            $safe = fn ($value) => preg_match('/^[\s]*[=+@-]|^[\t\r\n]/u', $value) ? "'".$value : $value;
            foreach ($query->cursor() as $row) {
                $tracked = $row->inventory_mode === 'stocked';
                fputcsv($file, [$safe($row->sku), $safe($row->title), $row->inventory_mode, $row->is_active ? 'Yes' : 'No', $tracked ? $row->on_hand : '', $tracked ? $row->reserved_quantity : '', $tracked ? max(0, $row->on_hand - $row->reserved_quantity) : '', $tracked ? $row->low_stock_threshold : ''], ',', '"', '');
            }
            fclose($file);
        }, 'inventory.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
