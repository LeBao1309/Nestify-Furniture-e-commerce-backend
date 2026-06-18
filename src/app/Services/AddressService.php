<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Address;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AddressService
{
    public function list(User $user): Collection
    {
        return $user->addresses()->orderByDesc('is_default')->get();
    }

    public function store(User $user, array $data): Address
    {
        Log::info('[Address] store', ['user_id' => $user->id]);

        // The user's first address is their default (otherwise they'd have no
        // default until they explicitly set one). `is_default` isn't accepted from
        // the request, so this is the only way the first address gets defaulted.
        if (! $user->addresses()->exists()) {
            $data['is_default'] = true;
        }

        return $user->addresses()->create($data)->fresh();
    }

    public function update(Address $address, array $data): Address
    {
        Log::info('[Address] update', ['user_id' => $address->user_id, 'address_id' => $address->id]);

        $address->update($data);

        return $address->fresh();
    }

    public function delete(Address $address): void
    {
        Log::info('[Address] delete', ['user_id' => $address->user_id, 'address_id' => $address->id]);

        $address->delete();
    }

    public function setDefault(User $user, int $addressId): Address
    {
        Log::info('[Address] setDefault', ['user_id' => $user->id, 'address_id' => $addressId]);

        $address = $user->addresses()->findOrFail($addressId);

        DB::transaction(function () use ($user, $address): void {
            $user->addresses()->update(['is_default' => false]);
            $address->update(['is_default' => true]);
        });

        return $address->fresh();
    }
}
