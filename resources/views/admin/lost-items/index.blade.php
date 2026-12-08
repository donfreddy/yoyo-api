<x-admin.layout :title="__('Lost & Found')">
    <x-admin.page-header :title="__('Lost & Found')" :subtitle="__('Items riders left in a car. The driver answers in the driver app; follow up here when needed.')" />

    <x-admin.tabs :tabs="$tabs" :current="$tab" />

    <x-admin.card :padding="false">
        @if ($items->isEmpty())
            <x-admin.empty :message="__('No lost items here.')" icon="magnifying-glass" />
        @else
            <div class="overflow-x-auto">
                <table class="table-base">
                    <thead><tr><th>{{ __('Reported') }}</th><th>{{ __('Item') }}</th><th>{{ __('Rider') }}</th><th>{{ __('Driver') }}</th><th>{{ __('Ride') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($items as $item)
                            <tr>
                                <td class="whitespace-nowrap text-sm">{{ $item->created_at->toDayDateTimeString() }}</td>
                                <td class="max-w-64">
                                    <span class="font-medium">{{ $item->item_name }}</span>
                                    @if ($item->description)<span class="block truncate text-xs text-gray-500" title="{{ $item->description }}">{{ $item->description }}</span>@endif
                                </td>
                                <td>
                                    @if ($item->rider)<a href="{{ route('admin.riders.show', $item->rider) }}" class="font-medium text-brand-600 hover:underline dark:text-brand-400">{{ $item->rider->name }}</a>@else — @endif
                                    <span class="block text-xs text-gray-400">{{ $item->contact_phone ?? $item->rider?->full_phone }}</span>
                                </td>
                                <td>
                                    @if ($item->driver)<a href="{{ route('admin.drivers.show', $item->driver) }}" class="font-medium text-brand-600 hover:underline dark:text-brand-400">{{ $item->driver->user?->name }}</a>@else — @endif
                                    <span class="block text-xs text-gray-400">{{ $item->driver?->user?->full_phone }}</span>
                                </td>
                                <td class="text-sm">
                                    @if ($item->ride)<a href="{{ route('admin.rides.show', $item->ride) }}" class="text-brand-600 hover:underline dark:text-brand-400">{{ $item->ride->booking_number }}</a>
                                        <span class="block text-xs text-gray-400">{{ $item->ride->completed_at?->toFormattedDateString() }}</span>@endif
                                </td>
                                <td class="max-w-64">
                                    <x-admin.status :value="$item->status" />
                                    @if ($item->driver_response)<span class="block truncate text-xs text-gray-500" title="{{ $item->driver_response }}">“{{ $item->driver_response }}”</span>@endif
                                    @if ($item->admin_notes)<span class="block truncate text-xs text-gray-400" title="{{ $item->admin_notes }}">{{ $item->admin_notes }}</span>@endif
                                </td>
                                <td class="text-end">
                                    @can('lost_items.manage')
                                        <x-admin.button size="sm" variant="ghost" icon="pencil-square" @click="$dispatch('open-modal', 'lost-item-{{ $item->id }}')">{{ __('Update') }}</x-admin.button>
                                        <x-admin.modal :name="'lost-item-'.$item->id" :title="__('Update :item', ['item' => $item->item_name])">
                                            <form method="POST" action="{{ route('admin.lost-items.update', $item) }}" class="space-y-4 text-start">
                                                @csrf @method('PUT')
                                                <input type="hidden" name="_modal" value="lost-item-{{ $item->id }}">
                                                <x-admin.select name="status" :id="'status-'.$item->id" :label="__('Status')" :options="$statuses" :value="$item->status" required />
                                                <x-admin.textarea name="admin_notes" :id="'admin-notes-'.$item->id" :label="__('Internal notes')" :value="$item->admin_notes" rows="3" maxlength="1000" />
                                                <p class="text-xs text-gray-500">{{ __('The rider is notified when the status changes.') }}</p>
                                                <div class="flex justify-end gap-2">
                                                    <x-admin.button variant="secondary" @click="open = false">{{ __('Cancel') }}</x-admin.button>
                                                    <x-admin.button type="submit">{{ __('Save') }}</x-admin.button>
                                                </div>
                                            </form>
                                        </x-admin.modal>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-gray-200 px-4 py-3 dark:border-gray-800">{{ $items->links() }}</div>
        @endif
    </x-admin.card>
</x-admin.layout>
