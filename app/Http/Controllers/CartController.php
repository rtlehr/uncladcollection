<?php

namespace App\Http\Controllers;

use App\Commerce\Cart\CartEngine;
use App\Commerce\Fulfillment\ShippingAddress;
use App\Models\AssetOffering;
use App\Services\Account\ShippingAddressBook;
use App\Services\UserImpersonationService;
use App\Models\CartItem;
use App\Models\Image;
use App\Models\LicenseType;
use App\Services\StripeCheckoutService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CartController extends Controller
{
    public function index(Request $request): Response
    {
        $cartItems = CartItem::query()
            ->with([
                'image',
                'licenseType:id,name,description,price_cents,currency',
                'asset.primaryPreviewFile',
                'assetOffering.licenseType:id,name,description,price_cents,currency',
            ])
            ->where('user_id', $request->user()->id)
            ->latest()
            ->get()
            ->map(function (CartItem $cartItem): array {
                if ($cartItem->asset_id && $cartItem->asset && $cartItem->assetOffering) {
                    $preview = $cartItem->asset->primaryPreviewFile;

                    return [
                        'id' => $cartItem->id,
                        'kind' => 'asset',
                        'quantity' => $cartItem->quantity,
                        'unit_price_cents' => $cartItem->final_unit_price_cents ?? $cartItem->price_cents,
                        'line_total_cents' => $cartItem->line_total_cents ?? $cartItem->price_cents,
                        'currency' => $cartItem->currency,
                        'configuration' => $cartItem->configuration_snapshot,
                        'pricing' => $cartItem->pricing_snapshot,
                        'shipping_address' => $cartItem->shipping_address_snapshot,
                        'requires_shipping' => $cartItem->asset->fulfillment_type?->requiresShipment() ?? false,
                        'asset' => [
                            'id' => $cartItem->asset->id,
                            'title' => $cartItem->asset->title,
                            'slug' => $cartItem->asset->slug,
                            'preview_url' => $preview ? route('assets.preview', [$cartItem->asset, $preview]) : null,
                        ],
                        'offering' => [
                            'id' => $cartItem->assetOffering->id,
                            'name' => $cartItem->assetOffering->name,
                            'description' => $cartItem->assetOffering->description,
                        ],
                    ];
                }

                return [
                    'id' => $cartItem->id,
                    'kind' => 'legacy_image',
                    'quantity' => 1,
                    'unit_price_cents' => $cartItem->price_cents,
                    'line_total_cents' => $cartItem->price_cents,
                    'currency' => $cartItem->currency,
                    'configuration' => null,
                    'pricing' => null,
                    'image' => [
                        'id' => $cartItem->image->id,
                        'title' => $cartItem->image->title,
                        'slug' => $cartItem->image->slug,
                        'preview_url' => $cartItem->image->thumbnail_url
                            ?? $cartItem->image->icon_url
                            ?? $cartItem->image->high_res_url
                            ?? $cartItem->image->original_url,
                    ],
                    'license_type' => [
                        'id' => $cartItem->licenseType->id,
                        'name' => $cartItem->licenseType->name,
                        'description' => $cartItem->licenseType->description,
                    ],
                ];
            });

        $inventoryError = null;
        try {
            app(\App\Services\ProductAvailabilityService::class)->assertCart(CartItem::where('user_id', $request->user()->id)->with('asset')->get());
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $inventoryError = $exception->errors()['cart'][0] ?? $exception->getMessage();
        }

        $shippingItems = $cartItems->filter(fn (array $item) => $item['requires_shipping'] ?? false);
        $legacyAddresses = $shippingItems->pluck('shipping_address')->filter(fn ($address) => is_array($address) && ShippingAddress::fromInput($address)->isComplete() && ($address['country_code'] ?? null) === 'US')->map(fn ($address) => ShippingAddress::fromInput($address)->toArray())->unique(fn ($address) => ShippingAddress::fromInput($address)->hash())->values();
        $addresses = $shippingItems->isNotEmpty() && ! app(UserImpersonationService::class)->active($request)
            ? app(ShippingAddressBook::class)->query($request->user())->orderByDesc('is_default')->orderBy('id')->get(['id', 'nickname', 'address', 'is_default'])
            : [];

        return Inertia::render('Cart/Index', [
            'pickupLocations' => app(\App\Services\LocalPickupService::class)->locations(CartItem::where('user_id', $request->user()->id)->with('asset')->get()),
            'shippingPreviewEnabled' => ! config('shipping.enabled') && (bool) config('shipping.preview_enabled'),
            'shippingEnabled' => (bool) config('shipping.enabled'),
            'requiresShipping' => $shippingItems->isNotEmpty(),
            'savedAddresses' => $addresses,
            'legacyAddress' => $legacyAddresses->count() === 1 ? $legacyAddresses->first() : null,
            'multipleLegacyAddresses' => $legacyAddresses->count() > 1,
            'shippingInput' => $request->session()->getOldInput() ? collect($request->session()->getOldInput())->only(['saved_address_id', 'address', 'save_address', 'nickname', 'pickup_location_id'])->all() : null,
            'inventoryError' => $inventoryError,
            'cartItems' => $cartItems,
            'cartTotalCents' => $cartItems->sum('line_total_cents'),
            'containsAssetItems' => $cartItems->contains(fn (array $item) => $item['kind'] === 'asset'),
            'assetCheckoutEnabled' => true,
        ]);
    }

    public function store(Request $request, CartEngine $cartEngine): RedirectResponse
    {
        if ($request->filled('asset_offering_id')) {
            $validated = $request->validate([
                'asset_offering_id' => ['required', 'integer', 'exists:asset_offerings,id'],
                'lines' => ['required', 'array', 'min:1', 'max:50'],
                'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
                'lines.*.selections' => ['nullable', 'array'],
                'shipping_address' => ['nullable', 'array'],
                'shipping_address.full_name' => ['nullable', 'string', 'max:255'],
                'shipping_address.company' => ['nullable', 'string', 'max:255'],
                'shipping_address.address_line_1' => ['nullable', 'string', 'max:255'],
                'shipping_address.address_line_2' => ['nullable', 'string', 'max:255'],
                'shipping_address.city' => ['nullable', 'string', 'max:120'],
                'shipping_address.region' => ['nullable', 'string', 'max:120'],
                'shipping_address.postal_code' => ['nullable', 'string', 'max:32'],
                'shipping_address.country_code' => ['nullable', 'string', 'size:2'],
                'shipping_address.phone' => ['nullable', 'string', 'max:40'],
                'shipping_address.delivery_instructions' => ['nullable', 'string', 'max:1000'],
            ]);

            $offering = AssetOffering::query()
                ->where('is_active', true)
                ->with('asset')
                ->findOrFail($validated['asset_offering_id']);

            $address = isset($validated['shipping_address'])
                ? ShippingAddress::fromInput($validated['shipping_address'])
                : null;

            $cartEngine->addAssetLines($request->user(), $offering, $validated['lines'], $address);

            return back()->with('success', 'Configured items added to your cart.');
        }

        $validated = $request->validate([
            'image_id' => ['required', 'integer', 'exists:images,id'],
            'license_type_id' => ['required', 'integer', 'exists:license_types,id'],
        ]);

        $image = Image::query()->where('is_active', true)->findOrFail($validated['image_id']);
        $licenseType = LicenseType::query()->where('is_active', true)->findOrFail($validated['license_type_id']);

        CartItem::query()->updateOrCreate(
            [
                'user_id' => $request->user()->id,
                'image_id' => $image->id,
                'license_type_id' => $licenseType->id,
            ],
            [
                'price_cents' => $licenseType->price_cents,
                'quantity' => 1,
                'line_total_cents' => $licenseType->price_cents,
                'currency' => $licenseType->currency,
            ],
        );

        return back()->with('success', 'Asset added to cart.');
    }

    public function update(Request $request, CartItem $cartItem, CartEngine $cartEngine): RedirectResponse
    {
        abort_if($cartItem->user_id !== $request->user()->id, 403);

        if ($cartItem->asset_id) {
            $validated = $request->validate(['quantity' => ['required', 'integer', 'min:1', 'max:999']]);
            $cartEngine->updateAssetQuantity($cartItem, (int) $validated['quantity']);

            return back()->with('success', 'Cart quantity updated.');
        }

        $validated = $request->validate(['license_type_id' => ['required', 'integer', 'exists:license_types,id']]);
        $licenseType = LicenseType::query()->where('is_active', true)->findOrFail($validated['license_type_id']);
        $cartItem->update([
            'license_type_id' => $licenseType->id,
            'price_cents' => $licenseType->price_cents,
            'line_total_cents' => $licenseType->price_cents,
            'currency' => $licenseType->currency,
        ]);

        return back()->with('success', 'Cart item updated.');
    }

    public function destroy(Request $request, CartItem $cartItem, CartEngine $cartEngine): RedirectResponse
    {
        abort_if($cartItem->user_id !== $request->user()->id, 403);
        $cartEngine->remove($cartItem);

        return back()->with('success', 'Item removed from cart.');
    }

    public function clear(Request $request): RedirectResponse
    {
        CartItem::query()->where('user_id', $request->user()->id)->delete();

        return back()->with('success', 'Cart cleared.');
    }

    public function shippingQuote(Request $request, \App\Services\ShippingQuoteService $quotes): \Illuminate\Http\JsonResponse
    {
        abort_unless(config('shipping.enabled') || config('shipping.preview_enabled'), 404);
        $data = $request->validate(['region'=>'required|string|max:120']);
        $items = CartItem::where('user_id',$request->user()->id)->with('asset')->get();
        return response()->json(['methods'=>$quotes->quote($items,$data['region'])]);
    }

    public function checkout(Request $request, StripeCheckoutService $stripeCheckoutService, ShippingAddressBook $book): RedirectResponse
    {
        $cartItems = CartItem::query()
            ->with([
                'image',
                'licenseType',
                'asset.configurationGroups.values.rules',
                'assetOffering.asset',
                'assetOffering.licenseType',
                'assetOffering.pricingTiers',
            ])
            ->where('user_id', $request->user()->id)
            ->get();

        if ($cartItems->isEmpty()) {
            return back()->with('error', 'Your cart is empty.');
        }

        $pickup = $request->validate(['pickup_location_id'=>'nullable|integer|min:1'])['pickup_location_id'] ?? null;
        if ($pickup !== null) {
            $total = $request->validate(['quoted_total_cents'=>'required|integer|min:0'])['quoted_total_cents'];
            $session = $stripeCheckoutService->createCartCheckoutSession($request->user(), $cartItems, null, null, (int) $total, (int) $pickup);
            return redirect()->away($session->url);
        }
        $address = null;
        $shippingMethod = null;
        $quotedTotal = null;
        if ($cartItems->contains(fn (CartItem $item) => $item->asset?->fulfillment_type?->requiresShipment())) {
            if (! config('shipping.enabled') && config('shipping.preview_enabled')) {
                throw \Illuminate\Validation\ValidationException::withMessages(['cart'=>'Shipping preview is enabled. Physical checkout is temporarily disabled until shipping payment integration is complete.']);
            }
            if (config('shipping.enabled')) {
                $quote = $request->validate(['shipping_method' => 'required|string|max:50', 'quoted_total_cents' => 'required|integer|min:0']);
                $shippingMethod = $quote['shipping_method'];
                $quotedTotal = (int) $quote['quoted_total_cents'];
            }
            $selection = $request->validate([
                'saved_address_id' => ['nullable', 'integer'],
                'save_address' => ['sometimes', 'boolean'],
            ]);
            if (! empty($selection['saved_address_id'])) {
                $record = $book->query($request->user())->findOrFail($selection['saved_address_id']);
                $data = validator(['address' => $record->address], $book->rules())->validate();
                $address = ShippingAddress::fromInput($data['address']);
            } else {
                $data = $request->validate($book->rules());
                $address = ShippingAddress::fromInput($data['address']);
            }
            if (! $address->isComplete() || $address->countryCode !== 'US') {
                throw \Illuminate\Validation\ValidationException::withMessages(['address' => 'Enter a complete US shipping address.']);
            }
            if (empty($selection['saved_address_id']) && ($selection['save_address'] ?? false)) {
                $book->saveForCheckout($request->user(), $data);
            }
        }

        $session = $stripeCheckoutService->createCartCheckoutSession($request->user(), $cartItems, $address, $shippingMethod, $quotedTotal);

        return redirect()->away($session->url);
    }
}
