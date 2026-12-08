<x-admin.layout :title="__('Dashboard')">
    <x-admin.page-header :title="__('Dashboard')" :subtitle="__('Overview for :date', ['date' => now()->translatedFormat('l, F j')])" />

    @if ($unhandledSos > 0)
        <a href="{{ route('admin.sos.index') }}" class="mb-6 flex items-center gap-3 rounded-xl bg-red-600 px-5 py-4 text-white shadow-sm hover:bg-red-700">
            <x-heroicon-o-exclamation-triangle class="size-6 shrink-0" />
            <span class="font-semibold">{{ trans_choice(':count SOS alert needs attention|:count SOS alerts need attention', $unhandledSos) }}</span>
            <span class="ms-auto text-sm font-medium">{{ __('Review now') }} →</span>
        </a>
    @endif

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-admin.stat :label="__('Rides today')" :value="number_format($stats['rides_today'])" icon="map-pin"
                      :hint="__(':completed completed · :cancelled cancelled', ['completed' => $stats['rides_completed_today'], 'cancelled' => $stats['rides_cancelled_today']])" />
        <x-admin.stat :label="__('Revenue today')" :value="money($stats['revenue_today'])" icon="banknotes" tone="violet"
                      :hint="__('Commission: :amount', ['amount' => money($stats['commission_today'])])" />
        <x-admin.stat :label="__('Drivers online')" :value="number_format($stats['drivers_online'])" icon="signal" tone="blue"
                      :hint="__(':active rides in progress', ['active' => $stats['rides_active']])"
                      :href="Route::has('admin.drivers.index') ? route('admin.drivers.index', ['online' => 1]) : null" />
        <x-admin.stat :label="__('Awaiting review')" :value="number_format($stats['drivers_pending_review'])" icon="identification" tone="amber"
                      :hint="__(':docs documents pending', ['docs' => $stats['documents_pending']])"
                      :href="route('admin.drivers.index', ['approval' => 'under_review'])" />
    </div>

    @if ($supportTickets || $lostItems)
        <div class="mt-6 grid gap-6 lg:grid-cols-2">
            @if ($supportTickets)
                <x-admin.card :title="__('Support tickets')" :padding="false">
                    <x-slot:actions><a href="{{ route('admin.tickets.index') }}" class="text-brand-600 hover:underline dark:text-brand-400">{{ __('View all') }}</a></x-slot:actions>
                    <x-admin.mini-stats :items="[
                        [__('Need support'), $supportTickets['needs_support'], route('admin.tickets.index')],
                        [__('Urgent'), $supportTickets['urgent'], route('admin.tickets.index', ['priority' => 'urgent'])],
                        [__('Awaiting user'), $supportTickets['awaiting_user'], route('admin.tickets.index', ['status' => 'awaiting_reply'])],
                    ]" />
                    @forelse ($supportTickets['tickets'] as $ticket)
                        <a href="{{ route('admin.tickets.show', $ticket) }}" class="flex items-center gap-3 border-b border-gray-100 px-5 py-3 last:border-0 hover:bg-gray-50 dark:border-gray-800 dark:hover:bg-gray-800/50">
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-medium">{{ $ticket->subject }}</p>
                                <p class="truncate text-xs text-gray-500">{{ $ticket->ticket_number }} · {{ $ticket->user?->name }} · {{ __($ticket->category->label()) }} · {{ $ticket->updated_at->diffForHumans() }}</p>
                            </div>
                            <x-admin.status :value="$ticket->priority" />
                        </a>
                    @empty
                        <x-admin.empty :message="__('All caught up – no tickets waiting.')" icon="check-badge" />
                    @endforelse
                </x-admin.card>
            @endif

            @if ($lostItems)
                <x-admin.card :title="__('Lost & Found')" :padding="false">
                    <x-slot:actions><a href="{{ route('admin.lost-items.index') }}" class="text-brand-600 hover:underline dark:text-brand-400">{{ __('View all') }}</a></x-slot:actions>
                    <x-admin.mini-stats :items="[
                        [__('Open reports'), $lostItems['open'], route('admin.lost-items.index')],
                        [__('Found, to return'), $lostItems['found'], route('admin.lost-items.index', ['status' => 'found'])],
                    ]" />
                    @forelse ($lostItems['items'] as $item)
                        <a href="{{ route('admin.lost-items.index') }}" class="flex items-center gap-3 border-b border-gray-100 px-5 py-3 last:border-0 hover:bg-gray-50 dark:border-gray-800 dark:hover:bg-gray-800/50">
                            <div class="min-w-0 flex-1">
                                <p class="truncate text-sm font-medium">{{ $item->item_name }}</p>
                                <p class="truncate text-xs text-gray-500">{{ $item->rider?->name }} · {{ $item->ride?->booking_number }} · {{ $item->created_at->diffForHumans() }}</p>
                            </div>
                            <x-admin.status :value="$item->status" />
                        </a>
                    @empty
                        <x-admin.empty :message="__('No open lost item reports.')" icon="check-badge" />
                    @endforelse
                </x-admin.card>
            @endif
        </div>
    @endif

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <x-admin.card :title="__('Rides – last 14 days')" class="lg:col-span-2">
            @php
                $chartConfig = [
                    'labels' => $chart['labels'],
                    'datasets' => [
                        ['label' => __('Completed'), 'data' => $chart['completed'], 'backgroundColor' => brand_color(), 'borderRadius' => 4],
                        ['label' => __('Cancelled'), 'data' => $chart['cancelled'], 'backgroundColor' => '#f87171', 'borderRadius' => 4],
                    ],
                ];
            @endphp
            <div class="h-72">
                <canvas data-chart="{{ json_encode($chartConfig) }}" aria-label="{{ __('Rides per day') }}" role="img"></canvas>
            </div>
        </x-admin.card>

        <x-admin.card :title="__('Platform')">
            <dl class="space-y-3 text-sm">
                @foreach ([
                    __('Riders') => [$stats['riders'], __('+:n today', ['n' => $stats['riders_new_today']])],
                    __('Drivers') => [$stats['drivers'], __(':n approved', ['n' => $stats['drivers_approved']])],
                    __('Pending documents') => [$stats['documents_pending'], null],
                    __('Active rides') => [$stats['rides_active'], null],
                ] as $label => [$value, $hint])
                    <div class="flex items-center justify-between">
                        <dt class="text-gray-500 dark:text-gray-400">{{ $label }}</dt>
                        <dd class="text-end"><span class="font-semibold tabular-nums">{{ number_format($value) }}</span>
                            @if ($hint)<span class="ms-1 text-xs text-gray-400">{{ $hint }}</span>@endif</dd>
                    </div>
                @endforeach
            </dl>
        </x-admin.card>
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <x-admin.card :title="__('Recent rides')" :padding="false" class="lg:col-span-2">
            @if ($recentRides->isEmpty())
                <x-admin.empty :message="__('No rides yet. They will appear here as soon as riders start booking.')" icon="map-pin" />
            @else
                <div class="overflow-x-auto">
                    <table class="table-base">
                        <thead><tr><th>{{ __('Booking') }}</th><th>{{ __('Rider') }}</th><th>{{ __('Driver') }}</th><th>{{ __('Fare') }}</th><th>{{ __('Status') }}</th></tr></thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                            @foreach ($recentRides as $ride)
                                <tr>
                                    <td><span class="font-medium">{{ $ride->booking_number }}</span><span class="block text-xs text-gray-400">{{ $ride->created_at->diffForHumans() }}</span></td>
                                    <td>{{ $ride->rider?->name ?? '—' }}</td>
                                    <td>{{ $ride->driver?->user?->name ?? '—' }}</td>
                                    <td class="tabular-nums">{{ money($ride->total_fare ?? $ride->estimated_fare) }}</td>
                                    <td><x-admin.status :value="$ride->status" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-admin.card>

        <x-admin.card :title="__('Drivers awaiting review')" :padding="false">
            <x-slot:actions><a href="{{ route('admin.drivers.index', ['approval' => 'under_review']) }}" class="text-brand-600 hover:underline dark:text-brand-400">{{ __('View all') }}</a></x-slot:actions>
            @forelse ($awaitingReview as $driver)
                <a href="{{ route('admin.drivers.show', $driver) }}" class="flex items-center gap-3 border-b border-gray-100 px-5 py-3 last:border-0 hover:bg-gray-50 dark:border-gray-800 dark:hover:bg-gray-800/50">
                    <x-admin.avatar :user="$driver->user" />
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-medium">{{ $driver->user->name ?? __('Unnamed driver') }}</p>
                        <p class="truncate text-xs text-gray-500">{{ $driver->city?->name }} · {{ __('submitted :time', ['time' => $driver->updated_at->diffForHumans()]) }}</p>
                    </div>
                    <x-heroicon-o-chevron-right class="size-4 text-gray-400 rtl:rotate-180" />
                </a>
            @empty
                <x-admin.empty :message="__('All caught up – no drivers waiting.')" icon="check-badge" />
            @endforelse
        </x-admin.card>
    </div>
</x-admin.layout>
