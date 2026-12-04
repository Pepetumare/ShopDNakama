<?php

namespace App\Services;

use App\Models\GuestOrderAccessToken;
use App\Models\Order;
use Illuminate\Support\Facades\URL;

class GuestOrderAccess
{
    public function issue(Order $order): array
    {
        $token = bin2hex(random_bytes(32));
        $grant = GuestOrderAccessToken::create([
            'order_id' => $order->id,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(90),
        ]);

        return ['token' => $token, 'url' => URL::to(route('guest-orders.show', ['token' => $token], false), [], true), 'grant' => $grant];
    }

    public function find(string $token): ?GuestOrderAccessToken
    {
        return GuestOrderAccessToken::with(['order.items', 'order.customRequest'])
            ->where('token_hash', hash('sha256', $token))
            ->where('expires_at', '>', now())
            ->whereHas('order', fn ($order) => $order->whereNull('user_id'))
            ->first();
    }

    public function sessionUrl(?string $token): ?string
    {
        if (! is_string($token) || ! preg_match('/\A[a-f0-9]{64}\z/', $token) || ! $this->find($token)) {
            return null;
        }

        return URL::to(route('guest-orders.show', ['token' => $token], false), [], true);
    }
}
