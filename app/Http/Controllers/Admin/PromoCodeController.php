<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DiscountType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PromoCodeRequest;
use App\Models\ActivityLog;
use App\Models\PromoCode;
use App\Models\VehicleType;
use App\Models\Zone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Promo codes riders enter at booking; the discount is platform-funded and redeemed when the ride completes. */
class PromoCodeController extends Controller
{
    /** Codes newest first, searchable by code or title, in tabs: active (usable now), scheduled, expired and inactive. */
    public function index(Request $request): View
    {
        $status = $request->query('status', 'all');

        return view('admin.promo-codes.index', [
            'promos' => PromoCode::query()
                ->when($status === 'active', fn ($query) => $query->valid())
                ->when($status === 'scheduled', fn ($query) => $query->where('is_active', true)->where('starts_at', '>', now()))
                ->when($status === 'expired', fn ($query) => $query->where('expires_at', '<', now()))
                ->when($status === 'inactive', fn ($query) => $query->where('is_active', false))
                ->when($request->filled('search'), function ($query) use ($request) {
                    $term = '%'.trim($request->string('search')).'%';
                    $query->where(fn ($q) => $q->where('code', 'like', $term)->orWhere('title', 'like', $term));
                })
                ->latest('id')
                ->paginate((int) setting('admin.per_page'))->withQueryString(),
            'status' => $status,
            'tabs' => ['all' => __('All'), 'active' => __('Active'), 'scheduled' => __('Scheduled'), 'expired' => __('Expired'), 'inactive' => __('Inactive')],
        ]);
    }

    /** Empty form with defaults: a percentage discount, no minimum fare, one use per rider, switched on. */
    public function create(): View
    {
        return $this->form(new PromoCode(['discount_type' => DiscountType::Percentage, 'min_fare' => 0, 'usage_limit_per_user' => 1, 'is_active' => true]));
    }

    /** Creates the code (saved in capitals) and logs it; with no vehicle type or zone ticked it applies to all of them. */
    public function store(PromoCodeRequest $request): RedirectResponse
    {
        $promo = PromoCode::create($request->promoData());
        ActivityLog::record('created', "Created promo code {$promo->code}", $promo);

        return redirect()->route('admin.promo-codes.index')->with('success', __('Promo code :code created.', ['code' => $promo->code]));
    }

    /** Every redemption: who used the code, on which ride, and the discount given. */
    public function show(PromoCode $promoCode): View
    {
        return view('admin.promo-codes.show', [
            'promo' => $promoCode,
            'usages' => $promoCode->usages()->with(['user:id,name,phone,country_code,user_type', 'ride:id,uuid,booking_number'])->latest('id')
                ->paginate((int) setting('admin.per_page')),
            'totalDiscount' => (float) $promoCode->usages()->sum('discount_amount'),
            'riders' => $promoCode->usages()->distinct()->count('user_id'),
        ]);
    }

    /** The same form, filled with the code's current values. */
    public function edit(PromoCode $promoCode): View
    {
        return $this->form($promoCode);
    }

    /** Saves the form and logs it; a blank cap, usage limit, date or description clears the old value. */
    public function update(PromoCodeRequest $request, PromoCode $promoCode): RedirectResponse
    {
        $promoCode->update($request->promoData());
        ActivityLog::record('updated', "Updated promo code {$promoCode->code}", $promoCode);

        return redirect()->route('admin.promo-codes.index')->with('success', __('Promo code :code updated.', ['code' => $promoCode->code]));
    }

    /** Soft delete: redemptions keep pointing at the code, and the code itself cannot be reused. */
    public function destroy(PromoCode $promoCode): RedirectResponse
    {
        $promoCode->delete();
        ActivityLog::record('deleted', "Deleted promo code {$promoCode->code}", $promoCode);

        return redirect()->route('admin.promo-codes.index')->with('success', __('Promo code :code deleted.', ['code' => $promoCode->code]));
    }

    /** The create/edit form, with the discount types and the vehicle types and zones a code can be limited to. */
    private function form(PromoCode $promo): View
    {
        return view('admin.promo-codes.form', [
            'promo' => $promo,
            'discountTypes' => DiscountType::options(),
            'vehicleTypes' => VehicleType::orderBy('sort_order')->pluck('name', 'id')->all(),
            'zones' => Zone::selectOptions(),
        ]);
    }
}
