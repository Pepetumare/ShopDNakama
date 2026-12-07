<?php

namespace App\Services;

use Illuminate\Http\Request;

class CouponIdentity
{
    public function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email), 'UTF-8');
    }

    public function emailHash(string $email): string
    {
        return hash_hmac('sha256', $this->normalizeEmail($email), $this->key());
    }

    public function sessionHash(string $checkoutIdentity): string
    {
        return hash_hmac('sha256', $checkoutIdentity, $this->key());
    }

    public function guestCheckoutHash(Request $request): ?string
    {
        $identity = $request->session()->get('_guest_checkout_identity');
        if (! is_string($identity) || ! preg_match('/\A[a-f0-9]{64}\z/', $identity)) {
            return null;
        }

        return hash('sha256', $identity);
    }

    public function code(string $code): string
    {
        return mb_strtoupper(trim($code), 'UTF-8');
    }

    public function otpHash(string $nonce, string $sessionHash, string $emailHash, string $code): string
    {
        return hash_hmac('sha256', implode(':', [$nonce, $sessionHash, $emailHash, $code]), $this->key());
    }

    private function key(): string
    {
        $key = config('services.coupons.identity_key') ?: config('app.key');
        if (! is_string($key) || trim($key) === '') {
            throw new \RuntimeException('A stable secret is required for coupon identity hashes.');
        }

        return $key;
    }
}
