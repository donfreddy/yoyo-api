<?php

namespace App\Http\Controllers;

use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Services\Payment\Gateways\DemoGateway;
use App\Services\Payment\PaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Pages a hosted checkout returns to. The apps close their web view as soon as it reaches one of
 * these URLs; the pages only show a result when opened in a normal browser.
 */
class PaymentPageController extends Controller
{
    /**
     * Gateways redirect here after paying or cancelling; the outcome is checked with the gateway. The query the gateway
     * added (e.g. bKash's status=success|failure|cancel) is kept on the payment for gateways that need it to finish.
     */
    public function return(Request $request, Payment $payment, PaymentService $payments): View
    {
        $payments->recordReturn($payment, $request->query());
        $payment = $payments->confirm($payment);

        return view('payments.result', ['status' => match ($payment->status) {
            PaymentStatus::Paid => 'paid',
            PaymentStatus::Failed, PaymentStatus::Cancelled => 'failed',
            default => 'pending',
        }]);
    }

    /** Where Stripe returns after a card is saved; the app closes its web view here, a browser sees a "card saved" page. */
    public function cardSaved(): View
    {
        return view('payments.result', ['status' => 'card_saved']);
    }

    /** Demo mode only (signed link): a stand-in for a provider's checkout page. */
    public function demo(Payment $payment, DemoGateway $demo): View
    {
        $this->abortUnlessOpenDemo($payment, $demo);

        return view('payments.demo', [
            'payment' => $payment,
            'title' => match ($payment->purpose) {
                PaymentPurpose::WalletTopup => __('Wallet top-up'),
                PaymentPurpose::Tip => __('Tip for your driver'),
                PaymentPurpose::Ride => __('Ride :number', ['number' => $payment->ride?->booking_number]),
            },
        ]);
    }

    /** The demo page's pay or decline button: records the choice for the demo gateway, then goes to the normal return page. */
    public function demoSubmit(Request $request, Payment $payment, DemoGateway $demo): RedirectResponse
    {
        $this->abortUnlessOpenDemo($payment, $demo);
        $result = $request->validate(['result' => ['required', Rule::in(['paid', 'declined'])]])['result'];

        $payment->update(['gateway_response' => array_merge($payment->gateway_response ?? [], [DemoGateway::RESULT_KEY => $result])]);

        return redirect()->route('payments.return', $payment->uuid);
    }

    /** The demo page only works for an unpaid demo payment while demo mode is still on. */
    private function abortUnlessOpenDemo(Payment $payment, DemoGateway $demo): void
    {
        abort_unless($demo->isConfigured() && $payment->gateway === 'demo' && $payment->status === PaymentStatus::Pending, 404);
    }
}
