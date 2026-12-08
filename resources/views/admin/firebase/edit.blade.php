<x-admin.layout :title="__('Firebase Configuration')">
    <x-admin.page-header :title="__('Firebase Configuration')" :subtitle="__('The server uses this service account key to publish live ride updates, send push notifications and sign the apps in to Firebase.')" />

    <div class="grid max-w-5xl grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-admin.card :title="__('Service account key')">
                <x-slot:actions>
                    <x-admin.status :value="$account ? 'active' : 'not_configured'" />
                </x-slot:actions>

                @if ($account)
                    <x-admin.detail-list :items="[
                            __('Project ID') => $account['project_id'] ?? null,
                            __('Service account') => $account['client_email'],
                            __('Key ID') => $account['private_key_id'] ?? null,
                            __('Source') => $isUploaded ? __('Admin upload · :time', ['time' => $uploadedAt?->diffForHumans()]) : __('FIREBASE_CREDENTIALS file (.env)'),
                            __('Realtime Database URL') => $databaseUrl,
                        ]" />

                    @foreach ($warnings as $warning)
                        <div class="mt-5 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800 dark:border-amber-500/20 dark:bg-amber-500/10 dark:text-amber-300">
                            {{ $warning }}
                        </div>
                    @endforeach

                    @if ($isUploaded)
                        <form method="POST" action="{{ route('admin.firebase.destroy') }}" class="mt-5 flex justify-end border-t border-gray-200 pt-5 dark:border-gray-800"
                              data-confirm="{{ __('Remove the uploaded key? Firebase then uses the FIREBASE_CREDENTIALS file if there is one, otherwise live ride updates stop.') }}">
                            @csrf @method('DELETE')
                            <x-admin.button type="submit" size="sm" variant="ghost" icon="trash" class="text-red-600 dark:text-red-400">{{ __('Remove uploaded key') }}</x-admin.button>
                        </form>
                    @endif
                @else
                    <x-admin.empty icon="fire" :message="__('No service account key yet. The apps fall back to polling for live ride updates until one is uploaded.')" />
                @endif
            </x-admin.card>

            @if ($account)
                <x-admin.card :title="__('Connected apps')">
                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('Riders and drivers sign in to Firebase with short-lived tokens from this key. The database rules let each of them read only their own rides and offers.') }}</p>

                    @php($phones = fn (array $app) => trans_choice(':push of :devices signed-in phone|:push of :devices signed-in phones', $app['devices'], $app))
                    <x-admin.detail-list class="mt-5" :items="[
                            __('Rider app · push notifications') => $phones($apps['rider']),
                            __('Driver app · push notifications') => $phones($apps['driver']),
                        ]" />

                    @if (collect($apps)->contains(fn (array $app) => $app['push'] < $app['devices']))
                        <p class="mt-4 text-xs text-gray-500 dark:text-gray-400">{{ __('A phone registers for push after signing in. iPhones only get a push token once an APNs key is added in the Firebase console (Project settings → Cloud Messaging).') }}</p>
                    @endif

                    <div class="mt-5 flex flex-wrap items-center justify-between gap-4 border-t border-gray-200 pt-5 dark:border-gray-800">
                        <div class="min-w-0 flex-1 text-sm">
                            <p class="font-medium">{{ __('Realtime Database rules') }}</p>
                            <p class="mt-1 text-gray-500 dark:text-gray-400">{{ __('Until they are deployed, Firebase refuses the apps’ live listeners and the apps poll instead. Deploy again whenever firebase/database.rules.json changes.') }}</p>
                        </div>
                        <form method="POST" action="{{ route('admin.firebase.rules') }}"
                              data-confirm="{{ __('Replace this database’s security rules with the RideX rules? Any other rules on it are overwritten.') }}">
                            @csrf
                            <x-admin.button type="submit" variant="secondary" icon="cloud-arrow-up" :disabled="! $databaseUrl">{{ __('Deploy rules') }}</x-admin.button>
                        </form>
                    </div>
                </x-admin.card>
            @endif
        </div>

        <x-admin.card :title="$isUploaded ? __('Replace key') : __('Upload key')">
            <form method="POST" action="{{ route('admin.firebase.update') }}" enctype="multipart/form-data" class="space-y-4">
                @csrf @method('PUT')
                <x-admin.input type="file" name="key_file" accept=".json,application/json" required
                               :label="__('Service account key (.json)')"
                               :hint="__('Firebase console → Project settings → Service accounts → Generate new private key.')"
                               class="p-1.5 file:me-3 file:rounded-md file:border-0 file:bg-gray-100 file:px-3 file:py-1.5 file:text-sm file:font-medium file:text-gray-700 hover:file:bg-gray-200 dark:file:bg-gray-800 dark:file:text-gray-200" />
                <x-admin.button type="submit" icon="arrow-up-tray">{{ __('Upload key') }}</x-admin.button>
            </form>

            <p class="mt-5 flex gap-2 border-t border-gray-200 pt-5 text-xs text-gray-500 dark:border-gray-800 dark:text-gray-400">
                <x-heroicon-o-lock-closed class="size-4 shrink-0" />
                {{ __('The file is validated, encrypted with your APP_KEY and never shown again. Upload it again if APP_KEY changes.') }}
            </p>
        </x-admin.card>
    </div>
</x-admin.layout>
