<x-admin.layout :title="__('New campaign')">
    <x-admin.page-header :title="__('New campaign')" :back="route('admin.push.index')" />

    @unless ($pushConfigured)
        @include('admin.push.partials.not-configured')
    @endunless

    <form method="POST" action="{{ route('admin.push.store') }}" enctype="multipart/form-data"
          x-data="{ title: @js(old('title', '')), body: @js(old('body', '')), later: @js((bool) old('send_later')) }"
          class="grid max-w-5xl grid-cols-1 gap-6 lg:grid-cols-5">
        @csrf
        <x-admin.card class="lg:col-span-3">
            <div class="space-y-4">
                <x-admin.input name="title" :label="__('Title')" x-model="title" required maxlength="65" />
                <x-admin.textarea name="body" :label="__('Message')" x-model="body" rows="3" required maxlength="240" />
                <x-admin.file-input name="image" :label="__('Image (optional)')" accept="image/png,image/jpeg,image/webp"
                                    :hint="__('Wide picture, e.g. 1024 × 512 px. Shown on Android; iOS shows the text only.')" />
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <x-admin.select name="audience" :label="__('Send to')" required
                                    :options="collect($audiences)->map(fn ($label, $value) => __($label).' ('.number_format($audienceSizes[$value]).')')->all()" />
                    <x-admin.select name="zone_id" :label="__('Zone')" :options="$zones" :placeholder="__('All zones')"
                                    :hint="__('Drivers based in the zone and riders who have ridden there.')" />
                </div>
                <div class="space-y-3 border-t border-gray-200 pt-4 dark:border-gray-800">
                    <x-admin.toggle name="send_later" :label="__('Schedule for later')" :checked="(bool) old('send_later')" x-model="later" />
                    <div x-show="later" x-cloak>
                        <x-admin.input name="scheduled_at" type="datetime-local" :label="__('Send at')" :value="old('scheduled_at')"
                                       :hint="__('Time zone: :tz', ['tz' => config('app.timezone')])" />
                    </div>
                </div>
            </div>
            <div class="mt-6 flex justify-end gap-2 border-t border-gray-200 pt-5 dark:border-gray-800">
                <x-admin.button variant="secondary" :href="route('admin.push.index')">{{ __('Cancel') }}</x-admin.button>
                <x-admin.button type="submit" icon="paper-airplane">
                    <span x-text="later ? @js(__('Schedule')) : @js(__('Send now'))">{{ __('Send now') }}</span>
                </x-admin.button>
            </div>
        </x-admin.card>

        {{-- Live preview of the lock-screen notification --}}
        <div class="lg:col-span-2">
            <p class="form-label">{{ __('Preview') }}</p>
            <div class="rounded-2xl bg-gray-100 p-4 dark:bg-gray-800/60">
                <div class="flex gap-3 rounded-xl bg-white p-3 shadow-sm dark:bg-gray-900">
                    <img src="{{ setting_file_url('branding.logo') }}" alt="" class="size-8 shrink-0 rounded-lg object-contain">
                    <div class="min-w-0 text-sm">
                        <p class="text-xs text-gray-400">{{ setting('branding.rider_app_name') }} · {{ __('now') }}</p>
                        <p class="truncate font-semibold" x-text="title || @js(__('Title'))"></p>
                        <p class="line-clamp-3 text-gray-600 dark:text-gray-300" x-text="body || @js(__('Your message'))"></p>
                    </div>
                </div>
            </div>
        </div>
    </form>
</x-admin.layout>
