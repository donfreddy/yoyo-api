<?php

namespace App\Http\Controllers\Admin;

use App\Enums\LostItemStatus;
use App\Http\Controllers\Controller;
use App\Models\LostItem;
use App\Services\Support\LostItemService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Lost & Found cases: follow up with the driver, arrange the return and close the case. */
class LostItemController extends Controller
{
    private const TAB_OPEN = 'open';

    private const TAB_ALL = 'all';

    /** Reports newest first with the rider, driver and ride; tabs show open cases (the default), one status, or all. */
    public function index(Request $request): View
    {
        $tab = $request->string('status', self::TAB_OPEN)->toString();

        return view('admin.lost-items.index', [
            'items' => LostItem::query()
                ->with(['rider:id,name,country_code,phone', 'driver.user:id,name,country_code,phone', 'ride:id,uuid,booking_number,completed_at'])
                ->when($tab === self::TAB_OPEN, fn ($q) => $q->open())
                ->when(! in_array($tab, [self::TAB_OPEN, self::TAB_ALL], true), fn ($q) => $q->where('status', $tab))
                ->latest('id')
                ->paginate((int) setting('admin.per_page'))
                ->withQueryString(),
            'tab' => $tab,
            'tabs' => [self::TAB_OPEN => __('Open'), LostItemStatus::Found->value => __('Found'), LostItemStatus::Returned->value => __('Returned'),
                LostItemStatus::NotFound->value => __('Not found'), LostItemStatus::Closed->value => __('Closed'), self::TAB_ALL => __('All')],
            'statuses' => LostItemStatus::options(),
        ]);
    }

    /** Sets the case status and internal notes, and logs it; the rider is notified when the status changes. */
    public function update(Request $request, LostItem $lostItem, LostItemService $lostItems): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::enum(LostItemStatus::class)],
            'admin_notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $lostItems->updateByAdmin($lostItem, $request->user('admin'), LostItemStatus::from($data['status']), $data['admin_notes'] ?? null);

        return back()->with('success', __('Lost item updated.'));
    }
}
