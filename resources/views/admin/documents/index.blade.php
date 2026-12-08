<x-admin.layout :title="__('KYC Documents')">
    <x-admin.page-header :title="__('KYC Documents')" :subtitle="__('Review driver documents. Oldest submissions first.')" />

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex gap-1 rounded-lg bg-gray-100 p-1 text-sm dark:bg-gray-800">
            @foreach (['pending' => __('Pending').' ('.$pendingCount.')', 'expiring' => __('Expiring in :days days', ['days' => config('ridex.documents.expiry_warning_days')]), 'expired' => __('Expired'), 'rejected' => __('Rejected')] as $key => $label)
                <a href="{{ route('admin.documents.index', ['filter' => $key] + request()->only('type')) }}"
                   @class(['rounded-md px-3 py-1.5 font-medium',
                           'bg-white shadow-xs dark:bg-gray-900' => $filter === $key,
                           'text-gray-500 hover:text-gray-700 dark:hover:text-gray-300' => $filter !== $key])>{{ $label }}</a>
            @endforeach
        </div>
        <form method="GET" class="flex gap-2">
            <input type="hidden" name="filter" value="{{ $filter }}">
            <x-admin.select name="type" :options="$types" :value="request('type')" :placeholder="__('All document types')" onchange="this.form.submit()" />
        </form>
    </div>

    @if ($documents->isEmpty())
        <x-admin.card><x-admin.empty :message="$filter === 'pending' ? __('Inbox zero – no documents waiting for review.') : __('Nothing here.')" icon="document-check" /></x-admin.card>
    @else
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
            @foreach ($documents as $document)
                <div>
                    <x-admin.document-card :document="$document" :show-driver="true" />
                    @if ($document->vehicle)
                        <p class="mt-1 px-1 text-xs text-gray-500">{{ $document->vehicle->make }} {{ $document->vehicle->model }} · {{ $document->vehicle->plate_number }}</p>
                    @endif
                </div>
            @endforeach
        </div>
        <div class="mt-6">{{ $documents->links() }}</div>
    @endif
</x-admin.layout>
