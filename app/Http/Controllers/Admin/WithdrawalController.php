<?php

namespace App\Http\Controllers\Admin;

use App\Enums\WithdrawalStatus;
use App\Http\Controllers\Controller;
use App\Models\Withdrawal;
use App\Services\Wallet\WithdrawalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Driver payout queue: approve, mark as paid with the bank reference, or reject (returns the money). */
class WithdrawalController extends Controller
{
    /** The withdrawal service moves each request through its states, logs it and notifies the driver. */
    public function __construct(private readonly WithdrawalService $withdrawals) {}

    /** Requests newest first, pending ones by default, with the count and total amount per status. */
    public function index(Request $request): View
    {
        $status = $request->string('status', WithdrawalStatus::Pending->value)->toString();

        return view('admin.finance.withdrawals', [
            'withdrawals' => Withdrawal::query()
                ->with(['user:id,name,country_code,phone', 'processedBy:id,name'])
                ->when($status !== 'all', fn ($q) => $q->where('status', $status))
                ->latest('id')
                ->paginate((int) setting('admin.per_page'))
                ->withQueryString(),
            'status' => $status,
            'counts' => Withdrawal::query()->selectRaw('status, COUNT(*) as total, SUM(amount) as amount')->groupBy('status')->get()->keyBy('status'),
        ]);
    }

    /** Approves a pending request and notifies the driver; the money is sent outside the panel, then marked as paid here. */
    public function approve(Request $request, Withdrawal $withdrawal): RedirectResponse
    {
        $this->withdrawals->approve($withdrawal, $request->user('admin'));

        return back()->with('success', __('Withdrawal approved. Mark it as paid once the transfer is sent.'));
    }

    /** Marks a pending or approved request as paid with the bank reference and an optional note, and notifies the driver. */
    public function pay(Request $request, Withdrawal $withdrawal): RedirectResponse
    {
        $data = $request->validate(['reference' => ['required', 'string', 'max:100'], 'note' => ['nullable', 'string', 'max:500']]);
        $this->withdrawals->markPaid($withdrawal, $request->user('admin'), $data['reference'], $data['note'] ?? null);

        return back()->with('success', __('Withdrawal marked as paid.'));
    }

    /** Rejects a pending or approved request with a reason, returns the held amount to the driver's wallet and notifies them. */
    public function reject(Request $request, Withdrawal $withdrawal): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']])['reason'];
        $this->withdrawals->reject($withdrawal, $request->user('admin'), $reason);

        return back()->with('success', __('Withdrawal rejected; the amount was returned to the driver\'s wallet.'));
    }
}
