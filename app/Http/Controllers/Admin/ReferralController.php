<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ReferralStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SettingsRequest;
use App\Models\Referral;
use App\Services\Admin\SettingsForm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Refer & Earn: who invited whom, the rewards paid, and the reward settings. */
class ReferralController extends Controller
{
    private const SETTINGS_SECTION = 'referral';

    /** The shared settings form, used here for the referral reward section. */
    public function __construct(private readonly SettingsForm $form) {}

    /**
     * Referrals newest first, filtered by status or searched by code or either user's name or phone.
     * Also shows counts per status, total rewards paid and the reward settings, read-only without referrals.edit.
     */
    public function index(Request $request): View
    {
        $status = ReferralStatus::tryFrom((string) $request->query('status'));
        $search = trim((string) $request->query('search'));

        return view('admin.referrals.index', [
            'referrals' => Referral::query()
                ->with(['referrer.driver:id,user_id', 'referred.driver:id,user_id'])
                ->when($status, fn ($query) => $query->where('status', $status))
                ->when($search !== '', fn ($query) => $query->where(fn ($q) => $q
                    ->where('referral_code', $search)
                    ->orWhereHas('referrer', fn ($user) => $user->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"))
                    ->orWhereHas('referred', fn ($user) => $user->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"))))
                ->latest('id')
                ->paginate((int) setting('admin.per_page'))
                ->withQueryString(),
            'status' => $status?->value ?? 'all',
            'counts' => Referral::query()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status'),
            'rewardsPaid' => (float) Referral::where('status', ReferralStatus::Completed)->selectRaw('SUM(referrer_reward + referred_reward) as total')->value('total'),
            'groups' => $this->form->groups(self::SETTINGS_SECTION),
            'canEdit' => Gate::allows('referrals.edit'),
        ]);
    }

    /** Saves the on/off switch and both rewards; only new sign-ups get them, earlier referrals keep the amounts they started with. */
    public function updateSettings(SettingsRequest $request): RedirectResponse
    {
        $this->form->save(self::SETTINGS_SECTION, $request);

        return redirect()->route('admin.referrals.index')->with('success', __('Referral settings saved. New sign-ups get these rewards.'));
    }
}
