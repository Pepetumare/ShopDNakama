<?php

namespace App\Services;

use App\Models\CheckoutAttempt;
use App\Models\Coupon;
use App\Models\CouponAdminEvent;
use App\Models\CouponEmailVerification;
use App\Models\CouponRedemption;
use App\Models\CouponRedemptionEvent;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CouponService
{
    public const SESSION_CODE = '_cart_coupon_code';

    private const COUNTED_STATES = [CouponRedemption::RESERVED, CouponRedemption::REVIEW_REQUIRED, CouponRedemption::CONSUMED];

    public function __construct(private CouponIdentity $identity, private CouponPricing $pricing) {}

    public function applyToCart(Request $request, string $rawCode, Collection $lines): array
    {
        $code = $this->identity->code($rawCode);
        $coupon = Coupon::query()->where('code', $code)->first();
        if (! $coupon) {
            $request->session()->forget(self::SESSION_CODE);

            return ['ok' => false, 'message' => 'El código ingresado no es válido.'];
        }

        $quote = $this->assess($coupon, $lines, $this->verifiedAccountHash($request));
        if (! $quote['ok']) {
            $request->session()->forget(self::SESSION_CODE);

            return ['ok' => false, 'message' => $quote['message']];
        }

        $request->session()->put(self::SESSION_CODE, $coupon->code);

        return ['ok' => true, 'message' => $this->selectionMessage($request)];
    }

    public function removeFromCart(Request $request): void
    {
        $request->session()->forget(self::SESSION_CODE);
    }

    public function cartQuote(Request $request, Collection $lines): array
    {
        $code = $request->session()->get(self::SESSION_CODE);
        if (! is_string($code) || $code === '') {
            return ['coupon' => null, 'discount_cents' => 0, 'error' => null, 'message' => null, 'code' => null];
        }

        $coupon = Coupon::query()->where('code', $this->identity->code($code))->first();
        if (! $coupon) {
            return ['coupon' => null, 'discount_cents' => 0, 'error' => 'El código ingresado no es válido.', 'message' => null, 'code' => $code];
        }

        $quote = $this->assess($coupon, $lines, $this->verifiedAccountHash($request));
        if (! $quote['ok']) {
            return ['coupon' => $coupon, 'discount_cents' => 0, 'error' => $quote['message'], 'message' => null, 'code' => $coupon->code];
        }

        return ['coupon' => $coupon, 'discount_cents' => $quote['discount_cents'], 'error' => null,
            'message' => $this->selectionMessage($request), 'code' => $coupon->code];
    }

    public function assess(Coupon $coupon, Collection $lines, ?string $identityHash): array
    {
        $now = now();
        if (! $coupon->is_active) {
            return ['ok' => false, 'message' => 'El código ingresado no es válido.'];
        }
        if ($coupon->starts_at && $coupon->starts_at->gt($now)) {
            return ['ok' => false, 'message' => 'Este cupón aún no está vigente.'];
        }
        if ($coupon->expires_at && $coupon->expires_at->lt($now)) {
            return ['ok' => false, 'message' => 'Este cupón ha vencido.'];
        }

        if ($identityHash) {
            $existing = CouponRedemption::query()->where('coupon_id', $coupon->id)->where('identity_hash', $identityHash)->first();
            if ($existing?->status === CouponRedemption::CONSUMED) {
                return ['ok' => false, 'message' => 'Este cupón ya fue utilizado por este cliente.'];
            }
            if ($existing?->status === CouponRedemption::REVIEW_REQUIRED) {
                return ['ok' => false, 'message' => 'Este cupón está retenido en una revisión de pago. Recupera ese intento antes de continuar.'];
            }
            if ($existing?->status === CouponRedemption::RESERVED) {
                return ['ok' => false, 'message' => 'Este cupón está reservado en un intento de pago previo. Recupera ese intento antes de continuar.'];
            }
        }

        if ($this->protectedUses($coupon->id) >= $coupon->max_uses) {
            return ['ok' => false, 'message' => 'Este código de descuento ha alcanzado su límite de usos.'];
        }

        try {
            $discount = $this->pricing->discountCents(
                $this->pricing->subtotalCents($lines),
                $coupon->discount_percent,
                $this->pricing->quantity($lines),
            );
        } catch (ValidationException $exception) {
            return ['ok' => false, 'message' => $exception->errors()['coupon'][0] ?? 'Este descuento no produce un total válido.'];
        }

        return ['ok' => true, 'coupon' => $coupon, 'discount_cents' => $discount];
    }

    /** Must run inside checkout's transaction after products have been locked in stable ID order. */
    public function prepareReservation(CheckoutAttempt $attempt, string $identityHash, int $subtotalCents, int $quantity): Coupon
    {
        if (! $attempt->coupon_id || ! $attempt->coupon_code || ! $attempt->coupon_percent || ! $attempt->coupon_discount_cents) {
            throw ValidationException::withMessages(['coupon' => 'Vuelve al carrito para revisar el cupón antes de continuar.']);
        }

        $coupon = Coupon::query()->whereKey($attempt->coupon_id)->lockForUpdate()->firstOrFail();
        if (! $coupon->is_active || $coupon->code !== $attempt->coupon_code
            || $coupon->discount_percent !== (int) $attempt->coupon_percent
            || ($coupon->starts_at && $coupon->starts_at->gt(now()))
            || ($coupon->expires_at && $coupon->expires_at->lt(now()))) {
            throw ValidationException::withMessages(['coupon' => 'El cupón cambió o dejó de estar disponible. Revisa el carrito.']);
        }

        $redemption = CouponRedemption::query()->where('coupon_id', $coupon->id)
            ->where('identity_hash', $identityHash)->lockForUpdate()->first();
        if ($redemption?->status === CouponRedemption::CONSUMED) {
            throw ValidationException::withMessages(['coupon' => 'Este cupón ya fue utilizado por este cliente.']);
        }
        if (in_array($redemption?->status, [CouponRedemption::RESERVED, CouponRedemption::REVIEW_REQUIRED], true)) {
            throw ValidationException::withMessages(['coupon' => 'Este cupón sigue retenido por otro intento de pago. Recupera ese intento antes de continuar.']);
        }

        $discount = $this->pricing->discountCents($subtotalCents, (int) $attempt->coupon_percent, $quantity);
        if ($discount !== (int) $attempt->coupon_discount_cents) {
            throw ValidationException::withMessages(['coupon' => 'El precio o el descuento cambió. Revisa el carrito antes de pagar.']);
        }
        if ($this->protectedUses($coupon->id, lock: true) >= $coupon->max_uses) {
            throw ValidationException::withMessages(['coupon' => 'Este código de descuento ha alcanzado su límite de usos. Puedes quitarlo y continuar sin cupón.']);
        }

        return $coupon;
    }

    public function reserveForOrder(Coupon $coupon, string $identityHash, CheckoutAttempt $attempt, Order $order, int $discountCents): CouponRedemption
    {
        // The caller holds the coupon row lock and has validated capacity.
        $redemption = CouponRedemption::query()->where('coupon_id', $coupon->id)
            ->where('identity_hash', $identityHash)->lockForUpdate()->first();
        if ($redemption && $redemption->status !== CouponRedemption::RELEASED) {
            throw ValidationException::withMessages(['coupon' => 'Este cupón ya tiene una reserva o uso asociado.']);
        }

        $now = now()->utc();
        if (! $redemption) {
            $redemption = CouponRedemption::create([
                'coupon_id' => $coupon->id, 'identity_hash' => $identityHash,
                'checkout_attempt_id' => $attempt->id, 'order_id' => $order->id,
                'status' => CouponRedemption::RESERVED, 'reserved_at' => $now,
            ]);
        } else {
            $redemption->forceFill([
                'checkout_attempt_id' => $attempt->id, 'order_id' => $order->id,
                'status' => CouponRedemption::RESERVED, 'reserved_at' => $now,
                'confirmed_at' => null, 'released_at' => null,
            ])->save();
        }

        $this->event($redemption, 'reserved', ['coupon_percent' => $coupon->discount_percent, 'discount_cents' => $discountCents]);

        return $redemption;
    }

    /** Only positive evidence that the preference was never sent may release coupon capacity. */
    public function releaseUnpublished(Order $order, string $reason): bool
    {
        if (! $order->coupon_id) {
            return true;
        }
        Coupon::query()->whereKey($order->coupon_id)->lockForUpdate()->first();
        $redemption = CouponRedemption::query()->where('order_id', $order->id)->lockForUpdate()->first();
        if (! $redemption || $redemption->status === CouponRedemption::RELEASED) {
            return true;
        }
        if ($redemption->status !== CouponRedemption::RESERVED) {
            return false;
        }

        $redemption->forceFill(['status' => CouponRedemption::RELEASED, 'released_at' => now()->utc()])->save();
        $this->event($redemption, 'released_not_sent', ['reason' => mb_substr($reason, 0, 80)]);

        return true;
    }

    public function requireReview(Order $order, string $reason): void
    {
        if (! $order->coupon_id) {
            return;
        }
        Coupon::query()->whereKey($order->coupon_id)->lockForUpdate()->first();
        $redemption = CouponRedemption::query()->where('order_id', $order->id)->lockForUpdate()->first();
        if (! $redemption || $redemption->status !== CouponRedemption::RESERVED) {
            return;
        }

        $redemption->forceFill(['status' => CouponRedemption::REVIEW_REQUIRED])->save();
        $this->event($redemption, 'review_required', ['reason' => mb_substr($reason, 0, 80)]);
    }

    /** Called only after exact amount, currency, reference, preference and approval are verified. */
    public function consumeForApprovedOrder(Order $order): bool
    {
        if (! $order->coupon_id) {
            return true;
        }
        Coupon::query()->whereKey($order->coupon_id)->lockForUpdate()->first();
        $redemption = CouponRedemption::query()->where('order_id', $order->id)->lockForUpdate()->first();
        if (! $redemption || ! in_array($redemption->status, [CouponRedemption::RESERVED, CouponRedemption::REVIEW_REQUIRED, CouponRedemption::CONSUMED], true)) {
            return false;
        }
        if ($redemption->status === CouponRedemption::CONSUMED) {
            return true;
        }

        $redemption->forceFill(['status' => CouponRedemption::CONSUMED, 'confirmed_at' => now()->utc()])->save();
        $this->event($redemption, 'consumed', ['order_id' => $order->id]);

        return true;
    }

    public function protectedUses(int $couponId, bool $lock = false): int
    {
        $query = CouponRedemption::query()->where('coupon_id', $couponId)->whereIn('status', self::COUNTED_STATES);

        return $lock ? $query->lockForUpdate()->get(['id'])->count() : $query->count();
    }

    public function usageCounts(Coupon $coupon): array
    {
        $counts = CouponRedemption::query()->where('coupon_id', $coupon->id)->selectRaw(
            'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS consumed, SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END) AS protected',
            [CouponRedemption::CONSUMED, CouponRedemption::RESERVED, CouponRedemption::REVIEW_REQUIRED]
        )->first();
        $consumed = (int) ($counts->consumed ?? 0);
        $protected = (int) ($counts->protected ?? 0);

        return ['consumed' => $consumed, 'protected' => $protected,
            'remaining' => max(0, $coupon->max_uses - $consumed - $protected)];
    }

    public function verifiedAccountHash(Request $request): ?string
    {
        $user = $request->user();
        if (! $user || ! $user->email_verified_at || ! filled($user->email)) {
            return null;
        }

        return app(CouponIdentity::class)->emailHash($user->email);
    }

    public function selectionMessage(Request $request): string
    {
        return $request->user()?->email_verified_at
            ? 'Cupón aplicado. El descuento se confirmará al finalizar la compra.'
            : 'Cupón aplicado. Completa la verificación de tu correo para utilizarlo.';
    }

    public function cartSnapshot(Request $request, Collection $lines): array
    {
        $quote = $this->cartQuote($request, $lines);
        if (! $quote['coupon'] || $quote['error']) {
            return ['coupon_id' => null, 'coupon_code' => null, 'coupon_percent' => null, 'coupon_discount_cents' => 0];
        }

        return ['coupon_id' => $quote['coupon']->id, 'coupon_code' => $quote['coupon']->code,
            'coupon_percent' => (int) $quote['coupon']->discount_percent, 'coupon_discount_cents' => $quote['discount_cents']];
    }

    public function guestVerification(CheckoutAttempt $attempt, Request $request, string $email): bool
    {
        if (! $attempt->coupon_id || $request->user()) {
            return (bool) ($request->user()?->email_verified_at);
        }
        $challenge = CouponEmailVerification::query()->where('checkout_attempt_id', $attempt->id)
            ->where('session_hash', $this->identity->sessionHash((string) $request->session()->get('_guest_checkout_identity')))
            ->where('email_hash', $this->identity->emailHash($email))->whereNotNull('verified_at')
            ->whereNull('consumed_at')->where('expires_at', '>', now())->latest('id')->first();

        return (bool) $challenge;
    }

    public function sendGuestOtp(CheckoutAttempt $attempt, Request $request, string $email): void
    {
        abort_if($request->user() || ! $attempt->coupon_id, 403);
        abort_unless($attempt->state === CheckoutAttempt::DRAFT && $attempt->order_id === null, 409);
        $email = $this->identity->normalizeEmail($email);
        $emailHash = $this->identity->emailHash($email);
        $sessionHash = $this->identity->sessionHash((string) $request->session()->get('_guest_checkout_identity'));
        $guestLock = $this->identity->guestCheckoutHash($request);
        abort_unless($guestLock, 403);
        DB::transaction(function () use ($attempt, $request, $email, $emailHash, $sessionHash, $guestLock) {
            DB::table('checkout_guest_locks')->insertOrIgnore(['session_hash' => $guestLock, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('checkout_guest_locks')->where('session_hash', $guestLock)->lockForUpdate()->firstOrFail();
            $lockedAttempt = CheckoutAttempt::whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedAttempt->state === CheckoutAttempt::DRAFT && $lockedAttempt->order_id === null, 409);
            $challenge = CouponEmailVerification::query()->where('checkout_attempt_id', $attempt->id)
                ->where('session_hash', $sessionHash)->where('email_hash', $emailHash)->whereNull('consumed_at')->latest('id')->lockForUpdate()->first();
            if ($challenge && $challenge->last_sent_at?->gt(now()->subMinute())) {
                throw ValidationException::withMessages(['coupon_email' => 'Espera un minuto antes de solicitar otro código.']);
            }
            if ($challenge && $challenge->resend_count >= 3) {
                throw ValidationException::withMessages(['coupon_email' => 'Alcanzaste el límite de reenvíos para este intento.']);
            }
            $code = (string) random_int(100000, 999999);
            $nonce = Str::random(32);
            $row = CouponEmailVerification::create([
                'checkout_attempt_id' => $attempt->id, 'session_hash' => $sessionHash, 'email_hash' => $emailHash,
                'code_hash' => $this->identity->otpHash($nonce, $sessionHash, $emailHash, $code),
                'attempts' => 0, 'resend_count' => ($challenge?->resend_count ?? 0) + 1,
                'expires_at' => now()->addMinutes(10), 'last_sent_at' => now(),
            ]);
            $request->session()->put('_coupon_otp_nonce_'.$attempt->id, $nonce);
            app(TransactionalNotifications::class)->queue('coupon_email_otp', $email, ['otp' => $code], null, 'coupon_otp:'.$row->id);
        }, 3);
    }

    public function verifyGuestOtp(CheckoutAttempt $attempt, Request $request, string $email, string $code): void
    {
        abort_if($request->user() || ! $attempt->coupon_id, 403);
        abort_unless($attempt->state === CheckoutAttempt::DRAFT && $attempt->order_id === null, 409);
        $emailHash = $this->identity->emailHash($email);
        $sessionHash = $this->identity->sessionHash((string) $request->session()->get('_guest_checkout_identity'));
        $valid = DB::transaction(function () use ($attempt, $request, $emailHash, $sessionHash, $code) {
            $lockedAttempt = CheckoutAttempt::whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            if ($lockedAttempt->state !== CheckoutAttempt::DRAFT || $lockedAttempt->order_id !== null) {
                return false;
            }
            $challenge = CouponEmailVerification::query()->where('checkout_attempt_id', $attempt->id)
                ->where('session_hash', $sessionHash)->where('email_hash', $emailHash)->whereNull('consumed_at')
                ->latest('id')->lockForUpdate()->first();
            if (! $challenge || $challenge->expires_at->isPast() || $challenge->attempts >= 5 || $challenge->verified_at !== null
                || ! hash_equals($challenge->code_hash, $this->identity->otpHash(
                    (string) $request->session()->get('_coupon_otp_nonce_'.$attempt->id), $sessionHash, $emailHash, $code))) {
                if ($challenge && $challenge->attempts < 5) {
                    $challenge->increment('attempts');
                }

                return false;
            }
            $challenge->forceFill(['verified_at' => now()])->save();

            return true;
        }, 3);
        if (! $valid) {
            throw ValidationException::withMessages(['coupon_otp' => 'El código no es válido o venció. Solicita uno nuevo.']);
        }
    }

    public function consumeGuestVerification(CheckoutAttempt $attempt, Request $request, string $email): void
    {
        if (! $attempt->coupon_id || $request->user()) {
            return;
        }
        $emailHash = $this->identity->emailHash($email);
        $sessionHash = $this->identity->sessionHash((string) $request->session()->get('_guest_checkout_identity'));
        $challenge = CouponEmailVerification::query()->where('checkout_attempt_id', $attempt->id)
            ->where('session_hash', $sessionHash)->where('email_hash', $emailHash)->whereNotNull('verified_at')
            ->whereNull('consumed_at')->where('expires_at', '>', now())->lockForUpdate()->latest('id')->first();
        if (! $challenge) {
            throw ValidationException::withMessages(['coupon_email' => 'Verifica el correo para utilizar el cupón.']);
        }
        $challenge->forceFill(['consumed_at' => now()])->save();
    }

    public function identityHashForCheckout(Request $request, string $email): string
    {
        if ($request->user()) {
            if (! $request->user()->email_verified_at || $this->identity->normalizeEmail($request->user()->email) !== $this->identity->normalizeEmail($email)) {
                throw ValidationException::withMessages(['customer_email' => 'Para usar el cupón debes comprar con el correo verificado de tu cuenta.']);
            }
        }

        return $this->identity->emailHash($email);
    }

    public function adminSnapshot(Coupon $coupon): array
    {
        return ['code' => $coupon->code, 'discount_percent' => $coupon->discount_percent,
            'max_uses' => $coupon->max_uses, 'is_active' => $coupon->is_active,
            'starts_at' => $coupon->starts_at?->toIso8601String(), 'expires_at' => $coupon->expires_at?->toIso8601String()];
    }

    public function adminEvent(Coupon $coupon, ?int $actorId, string $event, array $snapshot): void
    {
        CouponAdminEvent::create(['coupon_id' => $coupon->id, 'actor_id' => $actorId, 'event' => $event, 'snapshot' => $snapshot]);
    }

    private function event(CouponRedemption $redemption, string $event, array $details): void
    {
        CouponRedemptionEvent::create([
            'coupon_redemption_id' => $redemption->id,
            'checkout_attempt_id' => $redemption->checkout_attempt_id,
            'order_id' => $redemption->order_id,
            'event' => $event,
            'details' => $details,
        ]);
    }
}
