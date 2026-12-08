<x-admin.layout :title="__('No-shows')">
    <x-admin.page-header :title="__('No-shows')" :subtitle="__('Rider no-shows reported by drivers and driver no-shows reported by riders. Reversing returns the fee or penalty once.')" />

    <x-admin.card :padding="false">
        <div class="flex flex-wrap gap-2 border-b border-gray-200 p-4 dark:border-gray-800">
            @foreach (['pending' => __('Waiting for review'), 'disputed' => __('Disputed'), 'upheld' => __('Upheld'), 'reversed' => __('Reversed'), 'all' => __('All')] as $key => $label)
                <a href="{{ route('admin.no-shows.index', ['status' => $key]) }}" @class(['pill', 'pill-active' => $status === $key, 'pill-idle' => $status !== $key])>{{ $label }}</a>
            @endforeach
        </div>
        @if ($reports->isEmpty())
            <x-admin.empty :message="__('No no-shows here.')" icon="user-minus" />
        @else
            <div class="overflow-x-auto">
                <table class="table-base">
                    <thead><tr><th>{{ __('Ride') }}</th><th>{{ __('Type') }}</th><th>{{ __('Rider') }} / {{ __('Driver') }}</th><th class="!text-end">{{ __('Amount') }}</th><th>{{ __('Evidence') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($reports as $report)
                            <tr class="align-top">
                                <td><a href="{{ route('admin.rides.show', $report->ride_id) }}" class="font-medium text-brand-600 hover:underline dark:text-brand-400">{{ $report->ride?->booking_number }}</a>
                                    <span class="block text-xs text-gray-500">{{ $report->created_at->format('M j, H:i') }}</span></td>
                                <td class="text-sm">{{ $report->type->title() }}</td>
                                <td class="text-sm">{{ $report->ride?->rider?->name ?? '—' }}<span class="block text-gray-500">{{ $report->driver?->user?->name ?? '—' }}</span></td>
                                <td class="text-end tabular-nums">{{ money($report->type === \App\Enums\NoShowType::Rider ? $report->fee_amount : $report->penalty_amount) }}</td>
                                <td class="min-w-56 max-w-xs whitespace-normal text-xs text-gray-600 dark:text-gray-400">
                                    @if ($report->waited_seconds !== null){{ __('Waited :min min', ['min' => intdiv($report->waited_seconds, 60)]) }}<br>@endif
                                    @if ($report->distance_to_pickup_m !== null){{ __(':m m from the pickup', ['m' => $report->distance_to_pickup_m]) }}<br>@endif
                                    @if ($report->gps_age_seconds !== null){{ __('GPS :s s old', ['s' => $report->gps_age_seconds]) }}@elseif ($report->type === \App\Enums\NoShowType::Rider){{ __('No GPS fix') }}@endif
                                    @if ($report->dispute_reason)<p class="mt-1 text-amber-700 dark:text-amber-300">“{{ $report->dispute_reason }}”</p>@endif
                                </td>
                                <td><x-admin.status :value="$report->status" />
                                    @if ($report->reviewed_at)<span class="block text-xs text-gray-500">{{ $report->reviewer?->name }} · {{ $report->reviewed_at->format('M j') }}</span>@endif
                                    @if ($report->admin_note)<span class="block text-xs text-gray-500">“{{ $report->admin_note }}”</span>@endif</td>
                                <td class="text-end">
                                    @if ($report->status->isPending())
                                        @can('no_shows.review')
                                            <div x-data="{ note: '' }" class="flex flex-col items-end gap-2">
                                                <input type="text" x-model="note" maxlength="500" class="form-control w-48 text-sm" placeholder="{{ __('Note (optional)') }}" aria-label="{{ __('Note (optional)') }}">
                                                <div class="flex gap-1">
                                                    <form method="POST" action="{{ route('admin.no-shows.review', $report) }}">
                                                        @csrf
                                                        <input type="hidden" name="decision" value="uphold"><input type="hidden" name="note" :value="note">
                                                        <x-admin.button size="sm" variant="secondary" type="submit">{{ __('Uphold') }}</x-admin.button>
                                                    </form>
                                                    <form method="POST" action="{{ route('admin.no-shows.review', $report) }}" data-confirm="{{ __('Reverse this no-show and return the money?') }}">
                                                        @csrf
                                                        <input type="hidden" name="decision" value="reverse"><input type="hidden" name="note" :value="note">
                                                        <x-admin.button size="sm" variant="danger" type="submit">{{ __('Reverse') }}</x-admin.button>
                                                    </form>
                                                </div>
                                            </div>
                                        @endcan
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-gray-200 p-4 dark:border-gray-800">{{ $reports->links() }}</div>
        @endif
    </x-admin.card>
</x-admin.layout>
