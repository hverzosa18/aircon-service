<?php

namespace App\Livewire;

use App\Models\Customer;
use App\Services\Sms\SmsSender;
use App\Support\Portal;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Component;

class PortalLogin extends Component
{
    public string $phone = '';

    public string $code = '';

    public bool $codeSent = false;

    private function cacheKey(string $phone): string
    {
        return 'portal-code:'.$phone;
    }

    public function sendCode(SmsSender $sms): void
    {
        $this->validate(['phone' => ['required', 'string', 'max:20']]);
        $phone = Customer::normalizePhone($this->phone);

        if (! preg_match('/^09\d{9}$/', $phone)) {
            $this->addError('phone', 'Enter a PH mobile number, like 0917 123 4567.');

            return;
        }

        foreach (['portal-send:'.$phone, 'portal-send-ip:'.request()->ip()] as $key) {
            if (RateLimiter::tooManyAttempts($key, 3)) {
                $this->addError('phone', 'Too many codes requested. Try again in '.ceil(RateLimiter::availableIn($key) / 60).' minutes.');

                return;
            }
            RateLimiter::hit($key, 600);
        }

        // Same response whether or not the number is ours, so the form can't be used to look up customers.
        if ($customer = Customer::where('phone', $phone)->first()) {
            $code = (string) random_int(100000, 999999);
            Cache::put($this->cacheKey($phone), ['hash' => Hash::make($code), 'attempts' => 0], now()->addMinutes(10));
            $sms->send($phone, "Your ".config('business.name')." sign-in code is {$code}. It expires in 10 minutes. Don't share it with anyone.", $customer);
        }

        $this->codeSent = true;
    }

    public function verify(): void
    {
        $this->validate(['code' => ['required', 'digits:6']], [], ['code' => 'code']);

        $phone = Customer::normalizePhone($this->phone);
        $entry = Cache::get($this->cacheKey($phone));

        if (! $entry || $entry['attempts'] >= 5) {
            Cache::forget($this->cacheKey($phone));
            $this->addError('code', 'This code has expired. Request a new one.');

            return;
        }

        if (! Hash::check($this->code, $entry['hash'])) {
            $entry['attempts']++;
            Cache::put($this->cacheKey($phone), $entry, now()->addMinutes(10));
            $this->addError('code', 'That code is not right. Check the SMS and try again.');

            return;
        }

        Cache::forget($this->cacheKey($phone));
        Portal::login(Customer::where('phone', $phone)->firstOrFail());

        $this->redirectRoute('portal.account');
    }

    public function startOver(): void
    {
        $this->reset();
    }

    public function render()
    {
        return view('livewire.portal-login');
    }
}
