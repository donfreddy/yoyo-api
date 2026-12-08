<?php

namespace App\Http\Controllers\Api\V1\Common;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\WalletTransactionResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Wallet balance and ledger (riders and drivers). A negative balance is dues: fees or commission still owed. */
class WalletController extends ApiController
{
    /** The balance, any dues owed (the negative part), the currency and the top-up limits. */
    public function balance(Request $request): JsonResponse
    {
        $balance = (float) $request->user()->wallet_balance;

        return $this->success([
            'balance' => $balance,
            'dues' => $balance < 0 ? -$balance : 0.0,
            'currency' => setting('currency.code'),
            'min_topup' => (float) setting('wallet.min_topup'),
            'max_balance' => (float) setting('wallet.max_balance'),
        ]);
    }

    /** The user's wallet ledger, newest first and paginated, each entry with the record behind it. */
    public function transactions(Request $request): JsonResponse
    {
        $transactions = $request->user()->walletTransactions()
            ->with('reference')
            ->latest('id')
            ->paginate((int) setting('wallet.per_page'));

        return $this->success(WalletTransactionResource::collection($transactions));
    }
}
