<?php

namespace App\Http\Controllers\Api\V1\Driver;

use App\Enums\WithdrawalStatus;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Api\Driver\UpdatePayoutDetailsRequest;
use App\Http\Resources\WithdrawalResource;
use App\Services\Safety\DeviceIntegrityService;
use App\Services\Wallet\WithdrawalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Payout requests: the balance, payout details, the open request and recent history in one call. */
class WithdrawalController extends ApiController
{
    /** WithdrawalService holds the payout rules; the device check keeps untrusted phones away from money actions. */
    public function __construct(private readonly WithdrawalService $withdrawals, private readonly DeviceIntegrityService $integrity) {}

    /** The balance, the minimum withdrawal, the masked payout details, the open request and recent requests. */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $recent = $user->withdrawals()->latest('id')->limit((int) setting('wallet.per_page'))->get();

        return $this->success([
            'balance' => (float) $user->wallet_balance,
            'currency' => setting('currency.code'),
            'min_withdrawal' => (float) setting('wallet.min_withdrawal'),
            'payout_details' => WithdrawalResource::maskedAccount($this->currentDriver()->payout_details),
            'open' => ($open = $recent->first(fn ($w) => in_array($w->status, [WithdrawalStatus::Pending, WithdrawalStatus::Approved], true)))
                ? new WithdrawalResource($open) : null,
            'history' => WithdrawalResource::collection($recent),
        ]);
    }

    /**
     * Requests a payout for the finance team and debits the wallet at once.
     * Refused on an untrusted phone, without payout details, below the minimum, above the balance or while another is open.
     */
    public function store(Request $request): JsonResponse
    {
        $amount = (float) $request->validate(['amount' => ['required', 'numeric', 'min:0.01', 'max:99999999']])['amount'];
        $this->integrity->ensureTrusted($request->user());

        $withdrawal = $this->withdrawals->request($request->user(), $amount);

        return $this->success(new WithdrawalResource($withdrawal), __('Withdrawal requested. We will notify you once it is processed.'), 201);
    }

    /** Saves where payouts go (bank, mobile money or PayPal), encrypted, and returns them masked; refused on an untrusted phone. */
    public function updatePayoutDetails(UpdatePayoutDetailsRequest $request): JsonResponse
    {
        $this->integrity->ensureTrusted($request->user());
        $driver = $this->currentDriver();
        $driver->update(['payout_details' => $request->details()]);

        return $this->success(['payout_details' => WithdrawalResource::maskedAccount($driver->payout_details)], __('Payout details saved.'));
    }
}
