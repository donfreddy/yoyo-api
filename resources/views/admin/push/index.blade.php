<x-admin.layout :title="__('Push Notifications')">
    <x-admin.page-header :title="__('Push Notifications')" :subtitle="__('Announcements and offers sent to the apps. Each message also lands in the users\' notification inbox.')">
        @can('notifications.send')
            <x-admin.button icon="megaphone" :href="route('admin.push.create')">{{ __('New campaign') }}</x-admin.button>
        @endcan
    </x-admin.page-header>

    @unless ($pushConfigured)
        @include('admin.push.partials.not-configured')
    @endunless

    <x-admin.card :padding="false">
        @if ($campaigns->isEmpty())
            <x-admin.empty :message="__('No campaigns yet.')" icon="megaphone" />
        @else
            <div class="overflow-x-auto">
                <table class="table-base">
                    <thead><tr><th>{{ __('Message') }}</th><th>{{ __('Audience') }}</th><th>{{ __('Send time') }}</th><th class="!text-end">{{ __('Recipients') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach ($campaigns as $campaign)
                            <tr>
                                <td class="max-w-md">
                                    <div class="flex items-start gap-3">
                                        @if ($campaign->image)
                                            <img src="{{ $campaign->image_url }}" alt="" class="size-10 shrink-0 rounded-lg bg-gray-100 object-cover dark:bg-gray-800">
                                        @endif
                                        <div class="min-w-0">
                                            <p class="font-medium text-gray-900 dark:text-gray-100">{{ $campaign->title }}</p>
                                            <p class="line-clamp-2 text-xs text-gray-500">{{ $campaign->body }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td class="text-sm">
                                    {{ __($campaign->audience->label()) }}
                                    <span class="block text-xs text-gray-500">{{ $campaign->zone?->name ?? __('All zones') }}</span>
                                </td>
                                <td class="whitespace-nowrap text-sm">
                                    {{ ($campaign->sent_at ?? $campaign->scheduled_at)?->toDayDateTimeString() }}
                                    @if ($campaign->creator)<span class="block text-xs text-gray-500">{{ __('by :name', ['name' => $campaign->creator->name]) }}</span>@endif
                                </td>
                                <td class="text-end tabular-nums">{{ number_format($campaign->recipients_count) }}</td>
                                <td><x-admin.status :value="$campaign->status" :color="$campaign->status->value === 'sending' ? 'blue' : null" /></td>
                                <td class="text-end">
                                    @if ($campaign->status->value === 'scheduled')
                                        @can('notifications.send')
                                            <form method="POST" action="{{ route('admin.push.destroy', $campaign) }}" data-confirm="{{ __('Cancel the campaign “:name”? It will not be sent.', ['name' => $campaign->title]) }}">
                                                @csrf @method('DELETE')
                                                <x-admin.button type="submit" size="sm" variant="ghost" icon="x-mark" class="text-red-600 dark:text-red-400">{{ __('Cancel') }}</x-admin.button>
                                            </form>
                                        @endcan
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-gray-200 px-4 py-3 dark:border-gray-800">{{ $campaigns->links() }}</div>
        @endif
    </x-admin.card>
</x-admin.layout>
