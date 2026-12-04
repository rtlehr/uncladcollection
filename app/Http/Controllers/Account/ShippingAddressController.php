<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Services\Account\ShippingAddressBook;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ShippingAddressController extends Controller
{
    public function index(Request $request, ShippingAddressBook $book): Response
    {
        return Inertia::render('Account/Addresses/Index', [
            'addresses' => $book->query($request->user())->orderByDesc('is_default')->orderBy('id')->get(['id', 'nickname', 'address', 'is_default']),
        ]);
    }

    public function store(Request $request, ShippingAddressBook $book): RedirectResponse
    {
        $book->save($request->user(), $request->validate($book->rules()));
        return back()->with('success', 'Shipping address saved.');
    }

    public function update(Request $request, ShippingAddressBook $book, int $address): RedirectResponse
    {
        $book->query($request->user())->findOrFail($address);
        $book->save($request->user(), $request->validate($book->rules()), $address);
        return back()->with('success', 'Shipping address updated.');
    }

    public function default(Request $request, ShippingAddressBook $book, int $address): RedirectResponse
    {
        $book->makeDefault($request->user(), $address);
        return back()->with('success', 'Default shipping address updated.');
    }

    public function destroy(Request $request, ShippingAddressBook $book, int $address): RedirectResponse
    {
        $book->delete($request->user(), $address);
        return back()->with('success', 'Shipping address removed.');
    }
}
