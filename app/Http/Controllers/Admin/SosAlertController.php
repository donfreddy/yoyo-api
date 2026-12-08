<?php

namespace App\Http\Controllers\Admin;

use App\Enums\SosStatus;
use App\Http\Controllers\Controller;
use App\Models\SosAlert;
use App\Services\Safety\SosService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** SOS queue: acknowledge an alert while helping, then close it as resolved or a false alarm. */
class SosAlertController extends Controller
{
    private const TAB_OPEN = 'open';

    private const TAB_ALL = 'all';

    /** The SOS service records which admin handled each alert and refuses changes to closed ones. */
    public function __construct(private readonly SosService $sos) {}

    /** Alerts newest first (open ones by default) with the caller's phone and emergency contacts, the ride and the admin handling it. */
    public function index(Request $request): View
    {
        $tab = $request->string('status', self::TAB_OPEN)->toString();

        return view('admin.sos.index', [
            'alerts' => SosAlert::query()
                ->with(['user:id,name,country_code,phone,user_type', 'user.driver:id,user_id', 'user.emergencyContacts', 'ride:id,uuid,booking_number,status', 'handler:id,name'])
                ->when($tab === self::TAB_OPEN, fn ($q) => $q->whereIn('status', SosStatus::open()))
                ->when(! in_array($tab, [self::TAB_OPEN, self::TAB_ALL], true), fn ($q) => $q->where('status', $tab))
                ->latest('id')
                ->paginate((int) setting('admin.per_page'))
                ->withQueryString(),
            'tab' => $tab,
            'tabs' => [self::TAB_OPEN => __('Open'), SosStatus::Resolved->value => __('Resolved'), SosStatus::FalseAlarm->value => __('False alarm'), self::TAB_ALL => __('All')],
            'outcomes' => collect(SosStatus::cases())->reject(fn (SosStatus $status) => in_array($status, SosStatus::open(), true))->mapWithKeys(fn (SosStatus $status) => [$status->value => $status->label()])->all(),
        ]);
    }

    /** Marks an open alert as being handled by this admin; refuses one that is already closed. */
    public function acknowledge(Request $request, SosAlert $sosAlert): RedirectResponse
    {
        $this->sos->acknowledge($sosAlert, $request->user('admin'));

        return back()->with('success', __('Alert acknowledged. Close it once the situation is resolved.'));
    }

    /** Closes an open alert as resolved or a false alarm, with optional notes; refuses one that is already closed. */
    public function close(Request $request, SosAlert $sosAlert): RedirectResponse
    {
        $data = $request->validate([
            'outcome' => ['required', Rule::enum(SosStatus::class)->except(SosStatus::open())],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $this->sos->close($sosAlert, $request->user('admin'), SosStatus::from($data['outcome']), $data['notes'] ?? null);

        return back()->with('success', __('Alert closed.'));
    }
}
