@php
    $user = auth()->user();
    $activeBookingsCount = $user->bookings()->whereNotIn('status', ['completed', 'cancelled'])->count();
    $completedBookingsCount = $user->bookings()->where('status', 'completed')->count();
    $addressesCount = $user->addresses()->count();
@endphp

<x-layouts::app :title="__('Customer Dashboard')">
    <div class="flex h-full w-full flex-1 flex-col gap-6">
        <div class="flex flex-col gap-1">
            <flux:heading size="xl">{{ __('Customer Dashboard') }}</flux:heading>
            <flux:text>{{ __('Welcome back, :name. Request chores, manage offers, and track your bookings.', ['name' => $user->full_name ?? $user->name]) }}</flux:text>
        </div>

        <div class="grid gap-4 md:grid-cols-3">
            <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                <flux:text class="text-sm">{{ __('Active Bookings') }}</flux:text>
                <flux:heading size="xl" class="mt-2">{{ $activeBookingsCount }}</flux:heading>
            </div>

            <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                <flux:text class="text-sm">{{ __('Completed Jobs') }}</flux:text>
                <flux:heading size="xl" class="mt-2">{{ $completedBookingsCount }}</flux:heading>
            </div>

            <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                <flux:text class="text-sm">{{ __('Saved Addresses') }}</flux:text>
                <flux:heading size="xl" class="mt-2">{{ $addressesCount }}</flux:heading>
            </div>
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            <div class="rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900">
                <flux:heading size="lg">{{ __('Request a Service') }}</flux:heading>
                <flux:text class="mt-1">{{ __('Select chores (floors, kitchen, washroom, laundry, dishes), set your location, and make a price offer.') }}</flux:text>
            </div>

            <div class="rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900">
                <flux:heading size="lg">{{ __('My Bookings & Haggling') }}</flux:heading>
                <flux:text class="mt-1">{{ __('Chat with maids, negotiate prices, approve arrival, mark tasks done, pay, and leave reviews.') }}</flux:text>
            </div>
        </div>
    </div>
</x-layouts::app>
