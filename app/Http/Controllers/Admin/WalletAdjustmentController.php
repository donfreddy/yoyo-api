<?php

namespace App\Http\Controllers\Admin;

use App\Enums\TransactionSource;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\Wallet\WalletService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Manual credit / debit with a reason; the admin and reason are kept on the ledger entry. */
class WalletAdjustmentController extends Controller
{
    /** Credits or debits a rider's or driver's wallet with a reason and logs it; a debit may take the balance below zero. */
    public function store(Request $request, User $user, WalletService $wallet): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['credit', 'debit'])],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:99999999'],
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ]);
        $admin = $request->user('admin');

        // Admins may push a balance below zero on purpose (e.g. recovering a chargeback as dues).
        $data['type'] === 'credit'
            ? $wallet->credit($user, (float) $data['amount'], TransactionSource::AdminAdjustment, description: $data['reason'], admin: $admin)
            : $wallet->debit($user, (float) $data['amount'], TransactionSource::AdminAdjustment, description: $data['reason'], admin: $admin, allowNegative: true);

        ActivityLog::record('wallet_adjusted', "Wallet {$data['type']} of ".money($data['amount'])." for user #{$user->id}", $user, $data, $admin);

        return back()->with('success', __('Wallet updated. New balance: :balance', ['balance' => money($user->wallet_balance)]));
    }
}
