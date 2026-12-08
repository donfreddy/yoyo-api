<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PaymentMethod;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\Payment\PaymentGateways;
use App\Services\Payment\PaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Every payment received (cash, wallet, gateways) with full / partial refunds. */
class PaymentController extends Controller
{
    /** Payments newest first: search by payment id, gateway transaction id or payer name; filter by status, purpose, method, gateway. */
    public function index(Request $request, PaymentGateways $gateways): View
    {
        $payments = Payment::query()
            ->with(['user:id,name,user_type', 'ride:id,uuid,booking_number'])
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($q) => $q
                ->where('uuid', $request->string('search'))
                ->orWhere('gateway_transaction_id', $request->string('search'))
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', '%'.$request->string('search').'%'))))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('purpose'), fn ($q) => $q->where('purpose', $request->string('purpose')))
            ->when($request->filled('method'), fn ($q) => $q->where('method', $request->string('method')))
            ->when($request->filled('gateway'), fn ($q) => $q->where('gateway', $request->string('gateway')))
            ->latest('id')
            ->paginate((int) setting('admin.per_page'))
            ->withQueryString();

        return view('admin.finance.payments', [
            'payments' => $payments,
            'statuses' => PaymentStatus::options(),
            'purposes' => PaymentPurpose::options(),
            'methods' => PaymentMethod::options(),
            'gateways' => collect($gateways->all())->mapWithKeys(fn ($gateway, $name) => [$name => $gateway->label()])->all(),
        ]);
    }

    /**
     * Refunds all or part of what is left, with a reason; gateway payments go back through their gateway, cash and wallet
     * ones as wallet credit. Only paid payments can be refunded; the payer is notified.
     */
    public function refund(Request $request, Payment $payment, PaymentService $payments): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:'.$payment->refundableAmount()],
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ]);

        $payments->refund($payment, (float) $data['amount'], $request->user('admin'), $data['reason']);

        return back()->with('success', __('Refunded :amount.', ['amount' => money($data['amount'])]));
    }
}
