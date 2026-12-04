<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Services\ProductInventoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ProductInventoryController extends Controller
{
    public function store(Request $request, Asset $asset, ProductInventoryService $service): RedirectResponse
    {
        $data = $request->validate([
            'sku' => ['required', 'string', 'max:80', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/'],
            'inventory_mode' => ['required', 'in:stocked,made_to_order,unlimited'],
            'option_value_ids' => ['array', 'max:30'],
            'option_value_ids.*' => ['integer', 'distinct', 'min:1'],
            'low_stock_threshold' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
        ]);
        $service->createVariant($asset, $data);
        return back()->with('success', 'Product variant created.');
    }

    public function generate(Request $request, Asset $asset, ProductInventoryService $service): RedirectResponse
    {
        $data = $request->validate([
            'prefix' => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/'],
            'group_ids' => ['array', 'max:30'],
            'group_ids.*' => ['integer', 'distinct', 'min:1'],
            'inventory_mode' => ['required', 'in:stocked,made_to_order,unlimited'],
            'low_stock_threshold' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
        ]);
        $count = $service->generate($asset, $data);
        return back()->with('success', "Created {$count} new variants. Existing combinations were preserved.");
    }

    public function update(Request $request, Asset $asset, int $variant, ProductInventoryService $service): RedirectResponse
    {
        $data = $request->validate([
            'sku' => ['required', 'string', 'max:80', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/'],
            'inventory_mode' => ['required', 'in:stocked,made_to_order,unlimited'],
            'low_stock_threshold' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'is_active' => ['required', 'boolean'],
        ]);
        $service->updateVariant($asset, $variant, $data);
        return back()->with('success', 'Variant settings saved.');
    }

    public function repair(Request $request, Asset $asset, int $variant, ProductInventoryService $service): RedirectResponse
    {
        $data = $request->validate([
            'option_value_ids' => ['required', 'array', 'max:30'],
            'option_value_ids.*' => ['integer', 'distinct', 'min:1'],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        $service->repairCombination($asset, $variant, $data['option_value_ids'], $data['reason'], $request->user()->id);
        return back()->with('success', 'Variant option references repaired. Stock and movement history preserved.');
    }

    public function adjust(Request $request, Asset $asset, int $variant, ProductInventoryService $service): RedirectResponse
    {
        $data = $request->validate(['delta' => ['required', 'integer', 'not_in:0', 'between:-1000000000,1000000000'], 'reason' => ['required', 'string', 'max:500']]);
        $service->adjust($asset, $variant, (int) $data['delta'], $data['reason'], $request->user()->id);
        return back()->with('success', 'Stock adjustment recorded.');
    }
}
