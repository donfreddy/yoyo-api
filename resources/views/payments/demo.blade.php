<x-payments.page :title="__('Demo payment')">
    <p class="inline-flex items-center rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-700 ring-1 ring-inset ring-amber-600/20 dark:bg-amber-500/10 dark:text-amber-300">{{ __('Test mode · no real money') }}</p>
    <h1 class="mt-4 text-sm text-gray-500 dark:text-gray-400">{{ $title }}</h1>
    <p class="mt-1 text-3xl font-bold">{{ money($payment->amount) }}</p>

    <form method="POST" action="{{ request()->fullUrl() }}" class="mt-6 grid gap-3">
        @csrf
        <button name="result" value="paid" class="rounded-xl bg-brand-600 px-4 py-3 font-semibold text-white hover:bg-brand-700">{{ __('Pay :amount', ['amount' => money($payment->amount)]) }}</button>
        <button name="result" value="declined" class="rounded-xl border border-gray-300 px-4 py-3 font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:text-gray-200 dark:hover:bg-gray-800">{{ __('Decline') }}</button>
    </form>
</x-payments.page>
