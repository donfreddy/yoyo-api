<x-admin.layout :title="$rider->name ?? __('Rider')">
    <x-admin.page-header :title="$rider->name ?? __('No name yet')" :subtitle="__('Rider #:id · joined :date', ['id' => $rider->id, 'date' => $rider->created_at->toFormattedDateString()])" :back="route('admin.riders.index')">
        @if ($rider->trashed())
            <x-admin.status value="deleted" />
        @else
            @can('riders.edit')
                <x-admin.button variant="secondary" icon="pencil-square" :href="route('admin.riders.edit', $rider)">{{ __('Edit') }}</x-admin.button>
            @endcan
            @can('riders.suspend')
                <x-admin.button variant="secondary" icon="no-symbol" @click="$dispatch('open-modal', 'rider-status')">{{ __('Change status') }}</x-admin.button>
            @endcan
            @can('riders.delete')
                <form method="POST" action="{{ route('admin.riders.destroy', $rider) }}" data-confirm="{{ __('Delete this rider account? Personal data is erased; ride history is kept.') }}">
                    @csrf @method('DELETE')
                    <x-admin.button type="submit" variant="danger" icon="trash">{{ __('Delete') }}</x-admin.button>
                </form>
            @endcan
        @endif
    </x-admin.page-header>

    <div class="grid gap-6 grid-cols-1 lg:grid-cols-3">
        <div class="space-y-6">
            <x-admin.card>
                <div class="flex items-center gap-4">
                    <x-admin.avatar :user="$rider" size="size-16" />
                    <div class="min-w-0">
                        <p class="truncate text-lg font-semibold">{{ $rider->name ?? '—' }}</p>
                        <x-admin.status :value="$rider->status" />
                    </div>
                </div>
                <x-admin.detail-list class="mt-5" :items="[
                        __('Phone') => $rider->full_phone.($rider->phone_verified_at ? ' ✓' : ''),
                        __('Email') => $rider->email,
                        __('Gender') => $rider->gender ? __(ucfirst($rider->gender)) : null,
                        __('Date of birth') => $rider->date_of_birth?->toFormattedDateString(),
                        __('Address') => $rider->address,
                        __('Language') => strtoupper($rider->language),
                        __('Sign-in method') => $rider->social_provider ? ucfirst($rider->social_provider) : __('Phone OTP'),
                        __('Referral code') => $rider->referral_code,
                        __('Referred by') => $rider->referrer?->name,
                        __('Last login') => $rider->last_login_at?->diffForHumans(),
                        __('Device') => $rider->device_type ? ucfirst($rider->device_type).' · v'.$rider->app_version : null,
                        __('Device security') => $rider->deviceSecuritySummary(),
                    ]" />
            </x-admin.card>

            <x-admin.card :title="__('Emergency contacts')" :padding="false">
                @forelse ($rider->emergencyContacts as $contact)
                    <div class="border-b border-gray-100 px-5 py-3 text-sm last:border-0 dark:border-gray-800">
                        <p class="font-medium">{{ $contact->name }} <span class="text-gray-400">· {{ $contact->relationship }}</span></p>
                        <p class="text-gray-500">{{ full_phone($contact->country_code, $contact->phone) }}</p>
                    </div>
                @empty
                    <x-admin.empty :message="__('None added')" icon="phone" />
                @endforelse
            </x-admin.card>
        </div>

        <div class="space-y-6 lg:col-span-2">
            <div class="grid gap-4 sm:grid-cols-4">
                <x-admin.stat :label="__('Rides')" :value="(int) $summary->total" icon="map-pin" />
                <x-admin.stat :label="__('Completed')" :value="(int) $summary->completed" icon="check-circle" tone="blue" />
                <x-admin.stat :label="__('Total spent')" :value="money($summary->spent)" icon="banknotes" tone="violet" />
                <x-admin.stat :label="__('Wallet')" :value="money($rider->wallet_balance)" icon="wallet" tone="amber" />
            </div>

            <x-admin.card :title="__('Recent rides')" :padding="false">
                @if ($rides->isEmpty())
                    <x-admin.empty :message="__('No rides yet.')" icon="map-pin" />
                @else
                    <div class="overflow-x-auto">
                        <table class="table-base">
                            <thead><tr><th>{{ __('Booking') }}</th><th>{{ __('Route') }}</th><th>{{ __('Driver') }}</th><th>{{ __('Fare') }}</th><th>{{ __('Status') }}</th></tr></thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                                @foreach ($rides as $ride)
                                    <tr>
                                        <td><span class="font-medium">{{ $ride->booking_number }}</span><span class="block text-xs text-gray-400">{{ $ride->created_at->toDayDateTimeString() }}</span></td>
                                        <td class="max-w-64"><span class="block truncate">{{ $ride->pickup_address }}</span><span class="block truncate text-xs text-gray-400">→ {{ $ride->drop_address ?? __('Open-ended') }}</span></td>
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

            @include('admin.partials.wallet-card', ['walletUser' => $rider])

            <div class="grid gap-6 md:grid-cols-2">
                <x-admin.card :title="__('Saved places')" :padding="false">
                    @forelse ($rider->savedPlaces as $place)
                        <div class="flex gap-3 border-b border-gray-100 px-5 py-3 text-sm last:border-0 dark:border-gray-800">
                            <x-heroicon-o-map-pin class="mt-0.5 size-4 shrink-0 text-gray-400" />
                            <div class="min-w-0"><p class="font-medium">{{ $place->name }}</p><p class="truncate text-gray-500">{{ $place->address }}</p></div>
                        </div>
                    @empty
                        <x-admin.empty :message="__('None saved')" icon="map-pin" />
                    @endforelse
                </x-admin.card>

                @include('admin.partials.activity-list')
            </div>
        </div>
    </div>

    @can('riders.suspend')
        @include('admin.partials.status-modal', ['action' => route('admin.riders.status', $rider), 'current' => $rider->status])
    @endcan
</x-admin.layout>
