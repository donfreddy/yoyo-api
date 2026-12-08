<x-admin.layout :title="__('Vehicle Types')">
    <x-admin.page-header :title="__('Vehicle Types')" :subtitle="__('Categories riders choose from. Order here is the order in the app.')">
        @can('vehicle_types.create')
            <x-admin.button icon="plus" :href="route('admin.vehicle-types.create')">{{ __('Add vehicle type') }}</x-admin.button>
        @endcan
    </x-admin.page-header>

    <x-admin.card :padding="false">
        @if ($types->isEmpty())
            <x-admin.empty :message="__('No vehicle types yet.')" icon="truck" />
        @else
            <div class="overflow-x-auto">
                <table class="table-base">
                    <thead><tr><th>{{ __('Type') }}</th><th>{{ __('Seats') }}</th><th>{{ __('Services') }}</th><th>{{ __('Fare plans') }}</th><th>{{ __('Vehicles') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($types as $type)
                            <tr>
                                <td>
                                    <div class="flex items-center gap-3">
                                        @if ($type->icon && Storage::disk(config('ridex.uploads.disk'))->exists($type->icon))
                                            <img src="{{ $type->icon_url }}" alt="" class="size-10 rounded-lg bg-gray-100 object-contain p-1 dark:bg-gray-800">
                                        @else
                                            <span class="flex size-10 items-center justify-center rounded-lg bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-400"><x-heroicon-o-truck class="size-5" /></span>
                                        @endif
                                        <div>
                                            <p class="font-medium text-gray-900 dark:text-gray-100">{{ $type->name }}</p>
                                            <p class="max-w-64 truncate text-xs text-gray-500">{{ $type->description }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td class="tabular-nums">{{ $type->capacity }}</td>
                                <td><div class="flex flex-wrap gap-1">@foreach ($type->service_types as $service)<x-admin.status :value="$service" />@endforeach</div></td>
                                <td>
                                    <a href="{{ route('admin.fare-plans.index', ['vehicle_type' => $type->id]) }}" class="text-brand-600 hover:underline dark:text-brand-400">{{ trans_choice(':count plan|:count plans', $type->fare_plans_count) }}</a>
                                    @if ($type->fare_plans_count === 0)<span class="ms-1 text-xs text-amber-600">({{ __('not bookable') }})</span>@endif
                                </td>
                                <td class="tabular-nums">{{ $type->vehicles_count }}</td>
                                <td><x-admin.status :value="$type->is_active ? 'active' : 'inactive'" /></td>
                                <td class="text-end">
                                    <div class="flex justify-end gap-1">
                                        @can('vehicle_types.edit')<x-admin.button size="sm" variant="ghost" icon="pencil-square" :href="route('admin.vehicle-types.edit', $type)">{{ __('Edit') }}</x-admin.button>@endcan
                                        @can('vehicle_types.delete')
                                            <form method="POST" action="{{ route('admin.vehicle-types.destroy', $type) }}" data-confirm="{{ __('Delete :name and its fare plans?', ['name' => $type->name]) }}">
                                                @csrf @method('DELETE')
                                                <x-admin.button type="submit" size="sm" variant="ghost" icon="trash" class="text-red-600 dark:text-red-400">{{ __('Delete') }}</x-admin.button>
                                            </form>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-admin.card>
</x-admin.layout>
