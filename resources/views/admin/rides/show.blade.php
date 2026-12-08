<x-admin.layout :title="$ride->booking_number">
    <x-admin.page-header :title="$ride->booking_number" :subtitle="__(':type · :vehicle · booked :date', ['type' => __($ride->ride_type->label()), 'vehicle' => $ride->vehicleType?->name, 'date' => $ride->created_at->toDayDateTimeString()])" :back="route('admin.rides.index')">
        <x-admin.status :value="$ride->status" class="text-sm" />
        @can('rides.cancel')
            @if ($ride->status->canTransitionTo(\App\Enums\RideStatus::Cancelled))
                <x-admin.button variant="danger" icon="x-mark" @click="$dispatch('open-modal', 'cancel-ride')">{{ __('Cancel ride') }}</x-admin.button>
            @endif
        @endcan
        @can('rides.create')
            @if (in_array($ride->status, [\App\Enums\RideStatus::NoDriverFound, \App\Enums\RideStatus::Cancelled], true))
                <x-admin.button variant="secondary" icon="arrow-path" :href="route('admin.rides.create', ['from' => $ride->uuid])">{{ __('Book again') }}</x-admin.button>
            @endif
        @endcan
    </x-admin.page-header>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-admin.card :title="__('Trip')">
                <ol class="space-y-4 text-sm">
                    <li class="flex gap-3"><span class="mt-1 size-3 shrink-0 rounded-full bg-emerald-500"></span><div><p class="font-medium">{{ $ride->pickup_address ?: __('Address not available (:point)', ['point' => $ride->pickup_lat.', '.$ride->pickup_lng]) }}</p>@if ($ride->pickup_note)<p class="text-gray-500">“{{ $ride->pickup_note }}”</p>@endif</div></li>
                    @foreach ($ride->stops as $stop)
                        <li class="flex gap-3"><span class="mt-1 size-3 shrink-0 rounded-full bg-amber-400"></span><div><p>{{ $stop->address ?: __('Address not available (:point)', ['point' => $stop->lat.', '.$stop->lng]) }}</p>@if ($stop->arrived_at)<p class="text-xs text-gray-500">{{ __('Reached :time', ['time' => $stop->arrived_at->format('H:i')]) }}</p>@endif</div></li>
                    @endforeach
                    <li class="flex gap-3"><span class="mt-1 size-3 shrink-0 rounded-full bg-red-500"></span><p class="font-medium">{{ $ride->drop_lat === null ? __('Open-ended (rental)') : ($ride->drop_address ?: __('Address not available (:point)', ['point' => $ride->drop_lat.', '.$ride->drop_lng])) }}</p></li>
                </ol>
                <x-admin.detail-list class="mt-5 border-t border-gray-200 pt-4 dark:border-gray-800" :items="[
                    __('Estimated') => $ride->estimated_distance_km.' km · '.$ride->estimated_duration_min.' min',
                    __('Actual') => $ride->actual_distance_km !== null ? $ride->actual_distance_km.' km · '.$ride->actual_duration_min.' min' : null,
                    __('Waiting') => $ride->waiting_minutes ? $ride->waiting_minutes.' min' : null,
                    __('Scheduled for') => $ride->scheduled_at?->toDayDateTimeString(),
                    __('Zone') => $ride->zone ? $ride->zone->name.' · '.$ride->zone->city?->name : null,
                    __('Passenger') => $ride->is_for_other ? $ride->passenger_name.' · '.$ride->passenger_phone : null,
                    __('Passengers & luggage') => $ride->passenger_count !== null || $ride->luggage_count !== null
                        ? collect([
                            $ride->passenger_count === null ? null : trans_choice(':count person|:count people', $ride->passenger_count),
                            $ride->luggage_count === null ? null : trans_choice(':count bag|:count bags', $ride->luggage_count),
                        ])->filter()->implode(' · ') : null,
                    __('Booked by') => $ride->bookedByAdmin ? __('Admin :name (phone booking)', ['name' => $ride->bookedByAdmin->name]) : null,
                    __('Cancelled') => $ride->cancelled_at ? __(':by · :reason', ['by' => __($ride->cancelled_by?->label() ?? ''), 'reason' => $ride->cancel_reason]) : null,
                ]" />
            </x-admin.card>

            <x-admin.card :title="__('Dispatch log')" :padding="false">
                @if ($ride->requests->isEmpty())
                    <x-admin.empty :message="__('No drivers have been offered this ride.')" icon="signal" />
                @else
                    @php($scored = $ride->requests->contains(fn ($offer) => $offer->score !== null))
                    <div class="overflow-x-auto">
                        <table class="table-base">
                            <thead><tr><th>{{ __('Round') }}</th><th>{{ __('Driver') }}</th><th class="!text-end">{{ __('Distance') }}</th>@if ($scored)<th class="!text-end">{{ __('Score') }}</th>@endif<th>{{ __('Offered') }}</th><th>{{ __('Response') }}</th></tr></thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                @foreach ($ride->requests as $offer)
                                    <tr>
                                        <td class="tabular-nums">{{ $offer->dispatch_round }}</td>
                                        <td><a href="{{ route('admin.drivers.show', $offer->driver_id) }}" class="text-brand-600 hover:underline dark:text-brand-400">{{ $offer->driver?->user?->name ?? '#'.$offer->driver_id }}</a></td>
                                        <td class="text-end tabular-nums">{{ $offer->distance_km }} km</td>
                                        @if ($scored)
                                            <td class="text-end tabular-nums">{{ $offer->score ?? '—' }}
                                                @if ($offer->score_factors)<span class="block text-xs text-gray-400">{{ collect($offer->score_factors)->map(fn ($value, $factor) => __(ucfirst($factor)).' '.$value)->implode(' · ') }}</span>@endif</td>
                                        @endif
                                        <td>{{ $offer->created_at->format('H:i:s') }}</td>
                                        <td><x-admin.status :value="$offer->status" />@if ($offer->reject_reason)<span class="ms-1 text-xs text-gray-500">“{{ $offer->reject_reason }}”</span>@endif
                                            @if ($offer->responded_at)<span class="block text-xs text-gray-400">{{ __('after :s s', ['s' => (int) $offer->created_at->diffInSeconds($offer->responded_at)]) }}</span>@endif</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-admin.card>

            @if ($dispatchable)
                <x-admin.card :title="__('Send to a driver')" :padding="false">
                    @if ($nearbyDrivers->isEmpty())
                        <x-admin.empty :message="__('No free online drivers for this vehicle type within :km km.', ['km' => $manualRadiusKm])" icon="signal" />
                    @else
                        <div class="overflow-x-auto">
                            <table class="table-base">
                                <thead><tr><th>{{ __('Driver') }}</th><th class="!text-end">{{ __('Distance') }}</th><th class="!text-end">{{ __('Rating') }}</th><th></th></tr></thead>
                                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                    @foreach ($nearbyDrivers as ['driver' => $candidate, 'distance_km' => $km])
                                        <tr>
                                            <td><a href="{{ route('admin.drivers.show', $candidate) }}" class="text-brand-600 hover:underline dark:text-brand-400">{{ $candidate->user?->name ?? '#'.$candidate->id }}</a></td>
                                            <td class="text-end tabular-nums">{{ $km }} km</td>
                                            <td class="text-end tabular-nums">★ {{ number_format((float) $candidate->user?->rating, 1) }}</td>
                                            <td class="text-end">
                                                <form method="POST" action="{{ route('admin.rides.offer', $ride) }}">
                                                    @csrf
                                                    <input type="hidden" name="driver_id" value="{{ $candidate->id }}">
                                                    <x-admin.button size="sm" variant="secondary" icon="paper-airplane" type="submit">{{ __('Send offer') }}</x-admin.button>
                                                </form>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </x-admin.card>
            @endif

            @if ($ride->noShowReports->isNotEmpty())
                <x-admin.card :title="__('No-shows')">
                    @foreach ($ride->noShowReports as $report)
                        <div class="flex flex-wrap items-center gap-3 text-sm">
                            <span class="font-medium">{{ $report->type->title() }}</span>
                            <x-admin.status :value="$report->status" />
                            <span class="tabular-nums text-gray-600 dark:text-gray-400">{{ money($report->type === \App\Enums\NoShowType::Rider ? $report->fee_amount : $report->penalty_amount) }}</span>
                            @can('no_shows.view')<a href="{{ route('admin.no-shows.index', ['status' => 'all']) }}" class="ms-auto text-brand-600 hover:underline dark:text-brand-400">{{ __('Review') }}</a>@endcan
                        </div>
                    @endforeach
                </x-admin.card>
            @endif

            <x-admin.card :title="__('Timeline')" :padding="false">
                @foreach ($ride->statusLogs as $log)
                    <div class="flex items-center gap-3 border-b border-gray-100 px-5 py-3 text-sm last:border-0 dark:border-gray-800">
                        <x-admin.status :value="$log->to_status" />
                        <span class="text-gray-600 dark:text-gray-400">{{ $log->note }}</span>
                        <span class="ms-auto text-xs text-gray-400">{{ $log->actor?->name ?? __('System') }} · {{ $log->created_at->format('M j, H:i:s') }}</span>
                    </div>
                @endforeach
            </x-admin.card>

            @if ($ride->chatMessages->isNotEmpty())
                <x-admin.card :title="__('Chat')">
                    <div class="max-h-96 space-y-3 overflow-y-auto">
                        @foreach ($ride->chatMessages as $message)
                            @php($fromDriver = $message->sender_id !== $ride->rider_id)
                            <x-admin.chat-bubble :message="$message->message" :right="$fromDriver" :meta="($fromDriver ? __('Driver') : __('Rider')).' · '.$message->created_at->format('H:i')" />
                        @endforeach
                    </div>
                </x-admin.card>
            @endif
        </div>

        <div class="space-y-6">
            <x-admin.card :title="__('People')">
                <x-admin.detail-list :items="[
                    __('Rider') => $ride->rider?->name.' · '.$ride->rider?->full_phone,
                    __('Driver') => $ride->driver ? $ride->driver->user?->name.' · '.$ride->driver->user?->full_phone : null,
                    __('Vehicle') => $ride->vehicle ? $ride->vehicle->display_name.' · '.$ride->vehicle->plate_number : null,
                    __('Ride PIN') => $ride->otp,
                ]" />
                <div class="mt-4 flex gap-2">
                    @if ($ride->rider)<x-admin.button size="sm" variant="secondary" :href="route('admin.riders.show', $ride->rider)">{{ __('Rider') }}</x-admin.button>@endif
                    @if ($ride->driver)<x-admin.button size="sm" variant="secondary" :href="route('admin.drivers.show', $ride->driver)">{{ __('Driver') }}</x-admin.button>@endif
                </div>
            </x-admin.card>

            <x-admin.card :title="$ride->total_fare !== null ? __('Final fare') : __('Quoted fare')">
                @if ($fare)
                    <div class="space-y-1.5 text-sm">
                        @foreach ($fare->toRiderArray()['items'] as $item)
                            <div class="flex justify-between gap-2"><span class="text-gray-600 dark:text-gray-400">{{ $item['label'] }}</span><span @class(['tabular-nums', 'text-emerald-600' => $item['amount'] < 0])>{{ money($item['amount']) }}</span></div>
                        @endforeach
                        <div class="flex justify-between border-t border-gray-200 pt-2 text-base font-semibold dark:border-gray-800"><span>{{ __('Total') }}</span><span class="tabular-nums">{{ money($fare->total) }}</span></div>
                        <div class="flex justify-between text-gray-500"><span>{{ __('Commission') }}</span><span class="tabular-nums">{{ money($fare->commission) }}</span></div>
                        <div class="flex justify-between text-gray-500"><span>{{ __('Driver earning') }}</span><span class="tabular-nums">{{ money($fare->driverEarning) }}</span></div>
                    </div>
                @endif
                <x-admin.detail-list class="mt-4 border-t border-gray-200 pt-4 dark:border-gray-800" :items="[
                    __('Payment') => __($ride->payment_method->label()).' · '.__($ride->payment_status->label()),
                    __('Promo') => $ride->promoCode?->code,
                    __('Cancellation fee') => $ride->cancellation_fee > 0 ? money($ride->cancellation_fee) : null,
                ]" />
            </x-admin.card>

            @if ($ride->status === \App\Enums\RideStatus::Completed)
                <x-admin.card :title="__('Ratings')">
                    @forelse ($ride->ratings as $rating)
                        <div class="border-b border-gray-100 py-3 text-sm first:pt-0 last:border-0 last:pb-0 dark:border-gray-800">
                            <p class="flex items-center justify-between gap-2">
                                <span class="text-gray-500 dark:text-gray-400">{{ $rating->rater_type === \App\Models\Rating::RATER_RIDER ? __('Rider → driver') : __('Driver → rider') }}</span>
                                <span class="tracking-wider text-amber-500" aria-label="{{ __(':n of :max stars', ['n' => $rating->rating, 'max' => \App\Models\Rating::MAX_STARS]) }}">{{ str_repeat('★', $rating->rating) }}<span class="text-gray-300 dark:text-gray-600">{{ str_repeat('★', \App\Models\Rating::MAX_STARS - $rating->rating) }}</span></span>
                            </p>
                            @if ($rating->tags)<p class="mt-1 text-xs text-gray-500">{{ collect($rating->tags)->map(fn ($tag) => __(config("ridex.ratings.tags.{$rating->rater_type}.{$tag}", $tag)))->implode(' · ') }}</p>@endif
                            @if ($rating->review)<p class="mt-1">“{{ $rating->review }}”</p>@endif
                        </div>
                    @empty
                        <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('Not rated yet.') }}</p>
                    @endforelse
                </x-admin.card>
            @endif

            @if ($ride->sosAlerts->isNotEmpty() || $ride->supportTickets->isNotEmpty() || $ride->lostItems->isNotEmpty())
                <x-admin.card :title="__('Safety & support')">
                    <ul class="space-y-2.5 text-sm">
                        @foreach ($ride->sosAlerts as $alert)
                            <li class="flex items-center justify-between gap-2">
                                @can('sos.view')<a href="{{ route('admin.sos.index', ['status' => 'all']) }}" class="font-medium text-red-600 hover:underline dark:text-red-400">{{ __('SOS · :time', ['time' => $alert->created_at->format('M j, H:i')]) }}</a>@else<span class="font-medium text-red-600">{{ __('SOS · :time', ['time' => $alert->created_at->format('M j, H:i')]) }}</span>@endcan
                                <x-admin.status :value="$alert->status" />
                            </li>
                        @endforeach
                        @foreach ($ride->supportTickets as $ticket)
                            <li class="flex items-center justify-between gap-2">
                                @can('support_tickets.view')<a href="{{ route('admin.tickets.show', $ticket) }}" class="truncate text-brand-600 hover:underline dark:text-brand-400">{{ $ticket->ticket_number }} · {{ $ticket->subject }}</a>@else<span class="truncate">{{ $ticket->ticket_number }} · {{ $ticket->subject }}</span>@endcan
                                <x-admin.status :value="$ticket->status" />
                            </li>
                        @endforeach
                        @foreach ($ride->lostItems as $item)
                            <li class="flex items-center justify-between gap-2">
                                @can('lost_items.view')<a href="{{ route('admin.lost-items.index', ['status' => 'all']) }}" class="truncate text-brand-600 hover:underline dark:text-brand-400">{{ __('Lost item: :item', ['item' => $item->item_name]) }}</a>@else<span class="truncate">{{ __('Lost item: :item', ['item' => $item->item_name]) }}</span>@endcan
                                <x-admin.status :value="$item->status" />
                            </li>
                        @endforeach
                    </ul>
                </x-admin.card>
            @endif
        </div>
    </div>

    @can('rides.cancel')
        <x-admin.reject-modal name="cancel-ride" :title="__('Cancel ride :booking', ['booking' => $ride->booking_number])" :action="route('admin.rides.cancel', $ride)"
                              :reason-label="__('Reason (shown to rider and driver)')" :submit-label="__('Cancel ride')" :hint="__('No cancellation fee is charged. Any assigned driver is released.')" />
    @endcan
</x-admin.layout>
