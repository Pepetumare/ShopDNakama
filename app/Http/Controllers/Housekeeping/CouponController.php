<?php

namespace App\Http\Controllers\Housekeeping;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Services\CouponIdentity;
use App\Services\CouponService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CouponController extends Controller
{
    public function index(CouponService $service)
    {
        $coupons = Coupon::query()->withCount([
            'redemptions as confirmed_uses' => fn ($query) => $query->where('status', CouponRedemption::CONSUMED),
            'redemptions as protected_uses' => fn ($query) => $query->whereIn('status', [CouponRedemption::RESERVED, CouponRedemption::REVIEW_REQUIRED]),
        ])->latest('id')->paginate(20);

        return view('housekeeping.coupons.index', compact('coupons'));
    }

    public function create()
    {
        return view('housekeeping.coupons.form', ['coupon' => new Coupon(['is_active' => true])]);
    }

    public function store(Request $request, CouponIdentity $identity, CouponService $service)
    {
        $request->merge(['code' => $identity->code((string) $request->input('code'))]);
        $data = $this->validated($request);
        $coupon = DB::transaction(function () use ($data, $request, $service) {
            $coupon = Coupon::create($data);
            $service->adminEvent($coupon, $request->user()->id, 'created', $service->adminSnapshot($coupon));

            return $coupon;
        }, 3);

        return to_route('housekeeping.coupons.edit', $coupon)->with('status', 'Cupón creado.');
    }

    public function edit(Coupon $coupon, CouponService $service)
    {
        return view('housekeeping.coupons.form', ['coupon' => $coupon, 'usage' => $service->usageCounts($coupon)]);
    }

    public function update(Request $request, Coupon $coupon, CouponIdentity $identity, CouponService $service)
    {
        $request->merge(['code' => $identity->code((string) $request->input('code'))]);
        $data = $this->validated($request, $coupon->id);
        DB::transaction(function () use ($data, $request, $coupon, $service) {
            $locked = Coupon::whereKey($coupon->id)->lockForUpdate()->firstOrFail();
            $usage = $service->usageCounts($locked);
            if ((int) $data['max_uses'] < $usage['consumed'] + $usage['protected']) {
                throw ValidationException::withMessages(['max_uses' => 'El máximo no puede ser menor que los usos confirmados y las reservas protegidas.']);
            }
            $before = $service->adminSnapshot($locked);
            $locked->update($data);
            $service->adminEvent($locked, $request->user()->id, 'updated', ['before' => $before, 'after' => $service->adminSnapshot($locked)]);
        }, 3);

        return to_route('housekeeping.coupons.edit', $coupon)->with('status', 'Cupón actualizado.');
    }

    public function history(Coupon $coupon)
    {
        $redemptions = $coupon->redemptions()->with(['order', 'checkoutAttempt', 'events'])->latest('id')->paginate(25);
        $events = $coupon->adminEvents()->with('actor')->paginate(25, ['*'], 'admin_page');

        return view('housekeeping.coupons.history', compact('coupon', 'redemptions', 'events'));
    }

    private function validated(Request $request, ?int $couponId = null): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'min:3', 'max:64', 'regex:/\A[A-Z0-9][A-Z0-9_-]*\z/', Rule::unique('coupons', 'code')->ignore($couponId)],
            'discount_percent' => ['required', 'integer', 'min:1', 'max:99'],
            'max_uses' => ['required', 'integer', 'min:1', 'max:1000000'],
            'is_active' => ['required', 'boolean'], 'starts_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date', 'after:starts_at'],
        ]);
    }
}
