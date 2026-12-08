<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PushAudience;
use App\Enums\PushCampaignStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PushCampaignRequest;
use App\Models\ActivityLog;
use App\Models\PushCampaign;
use App\Models\User;
use App\Models\Zone;
use App\Services\Media\FileUploadService;
use App\Services\Notification\PushService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/** Push campaigns: announcements and offers to all users, riders or drivers (optionally one zone), now or scheduled. */
class PushCampaignController extends Controller
{
    /** Campaigns newest first with their zone and author, and a warning while Firebase push is not set up. */
    public function index(PushService $push): View
    {
        return view('admin.push.index', [
            'campaigns' => PushCampaign::with(['zone:id,name', 'creator:id,name'])->latest('id')->paginate((int) setting('admin.per_page')),
            'pushConfigured' => $push->isConfigured(),
        ]);
    }

    /** The compose form, with how many active users each audience reaches and a warning while Firebase push is not set up. */
    public function create(PushService $push): View
    {
        return view('admin.push.create', [
            'audiences' => PushAudience::options(),
            'audienceSizes' => [
                PushAudience::All->value => User::active()->count(),
                PushAudience::Riders->value => User::active()->riders()->count(),
                PushAudience::Drivers->value => User::active()->drivers()->count(),
            ],
            'zones' => Zone::selectOptions(),
            'pushConfigured' => $push->isConfigured(),
        ]);
    }

    /** Saves the campaign and its optional image; one due now is queued at once, a later one waits for the scheduler. */
    public function store(PushCampaignRequest $request, FileUploadService $files): RedirectResponse
    {
        $campaign = PushCampaign::create($request->safe()->only(['title', 'body', 'audience', 'zone_id']) + [
            'image' => $request->hasFile('image') ? $files->storePublic($request->file('image'), 'push-campaigns') : null,
            'scheduled_at' => $request->boolean('send_later') ? $request->date('scheduled_at') : now(),
            'created_by' => $request->user('admin')->id,
        ]);
        ActivityLog::record('created', "Created push campaign “{$campaign->title}”", $campaign);

        if ($campaign->scheduled_at->isFuture()) {
            return redirect()->route('admin.push.index')->with('success', __('Scheduled for :time.', ['time' => $campaign->scheduled_at->toDayDateTimeString()]));
        }

        $campaign->startSending();

        return redirect()->route('admin.push.index')->with('success', __('Sending now. Delivery runs in the background.'));
    }

    /** Only a campaign that has not started sending can be cancelled. */
    public function destroy(PushCampaign $pushCampaign, FileUploadService $files): RedirectResponse
    {
        if ($pushCampaign->status !== PushCampaignStatus::Scheduled) {
            return back()->with('error', __('This campaign has already been sent.'));
        }

        $pushCampaign->delete();
        $files->deletePublic($pushCampaign->image);
        ActivityLog::record('deleted', "Cancelled push campaign “{$pushCampaign->title}”", $pushCampaign);

        return redirect()->route('admin.push.index')->with('success', __('Campaign cancelled.'));
    }
}
