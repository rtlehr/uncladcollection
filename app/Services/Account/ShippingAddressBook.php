<?php

namespace App\Services\Account;

use App\Commerce\Fulfillment\ShippingAddress;
use App\Models\CustomerShippingAddress;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ShippingAddressBook
{
    public function query(User $user): Builder
    {
        return CustomerShippingAddress::query()->where('user_id', $user->id);
    }

    public function rules(): array
    {
        return [
            'nickname' => ['nullable', 'string', 'max:80'],
            'is_default' => ['sometimes', 'boolean'],
            'address' => ['required', 'array'],
            'address.full_name' => ['required', 'string', 'max:255'],
            'address.company' => ['nullable', 'string', 'max:255'],
            'address.address_line_1' => ['required', 'string', 'max:255'],
            'address.address_line_2' => ['nullable', 'string', 'max:255'],
            'address.city' => ['required', 'string', 'max:120'],
            'address.region' => ['required', 'string', 'max:120'],
            'address.postal_code' => ['required', 'string', 'max:32'],
            'address.country_code' => ['required', 'in:US'],
            'address.phone' => ['nullable', 'string', 'max:40'],
            'address.delivery_instructions' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function save(User $user, array $data, ?int $id = null): CustomerShippingAddress
    {
        return DB::transaction(function () use ($user, $data, $id) {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $record = $id === null ? new CustomerShippingAddress(['user_id' => $user->id]) : $this->query($user)->findOrFail($id);
            $default = ($data['is_default'] ?? false) || $record->is_default || ! $this->query($user)->where('is_default', true)->exists();
            if ($default) {
                $this->query($user)->where('is_default', true)->when($id !== null, fn ($query) => $query->where('id', '!=', $id))->update(['is_default' => false]);
            }
            $record->fill(['nickname' => $data['nickname'] ?? null, 'address' => ShippingAddress::fromInput($data['address'])->toArray(), 'is_default' => $default]);
            $record->save();
            return $record;
        });
    }

    public function saveForCheckout(User $user, array $data): CustomerShippingAddress
    {
        return DB::transaction(function () use ($user, $data) {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $hash = ShippingAddress::fromInput($data['address'])->hash();
            $existing = $this->query($user)->get()->first(fn ($record) => ShippingAddress::fromInput($record->address)->hash() === $hash);
            return $existing ?? $this->save($user, $data);
        });
    }

    public function makeDefault(User $user, int $id): void
    {
        DB::transaction(function () use ($user, $id) {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $record = $this->query($user)->findOrFail($id);
            $this->query($user)->where('is_default', true)->where('id', '!=', $id)->update(['is_default' => false]);
            $record->update(['is_default' => true]);
        });
    }

    public function delete(User $user, int $id): void
    {
        DB::transaction(function () use ($user, $id) {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $record = $this->query($user)->findOrFail($id);
            $wasDefault = $record->is_default;
            $record->delete();
            if ($wasDefault) {
                $this->query($user)->orderBy('id')->first()?->update(['is_default' => true]);
            }
        });
    }
}
