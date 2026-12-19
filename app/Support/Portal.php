<?php

namespace App\Support;

use App\Models\Customer;

/** Customer portal session. Customers have no passwords: they sign in with an SMS code or a signed link. */
class Portal
{
    private const KEY = 'portal_customer_id';

    public static function customer(): ?Customer
    {
        $id = session(self::KEY);

        return $id ? Customer::find($id) : null;
    }

    public static function login(Customer $customer): void
    {
        session()->regenerate();
        session([self::KEY => $customer->id]);
    }

    public static function logout(): void
    {
        session()->forget(self::KEY);
        session()->regenerate();
    }
}
