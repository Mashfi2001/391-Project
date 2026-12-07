@php
    $customersCount = \App\Models\User::where('role', 'customer')->count();
    $maidsCount = \App\Models\User::where('role', 'maid')->count();
    $pendingVerificationsCount = \App\Models\MaidProfile::where('is_verified', false)->count();
    $totalBookingsCount = \App\Models\Booking::count();
@endphp

<x-layouts::app :title="__('Admin Dashboard')">
    <div class="flex h-full w-full flex-1 flex-col gap-6">
        <div class="flex flex-col gap-1">
            <flux:heading size="xl">{{ __('Admin Dashboard') }}</flux:heading>
            <flux:text>{{ __('Monitor users, verify maid profiles, and review bookings and reports.') }}</flux:text>
        </div>

        <div class="grid gap-4 md:grid-cols-4">
            <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                <flux:text class="text-sm">{{ __('Customers') }}</flux:text>
                <flux:heading size="xl" class="mt-2">{{ $customersCount }}</flux:heading>
            </div>

            <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                <flux:text class="text-sm">{{ __('Maids') }}</flux:text>
                <flux:heading size="xl" class="mt-2">{{ $maidsCount }}</flux:heading>
            </div>

            <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                <flux:text class="text-sm">{{ __('Pending Verifications') }}</flux:text>
                <flux:heading size="xl" class="mt-2">{{ $pendingVerificationsCount }}</flux:heading>
            </div>

            <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                <flux:text class="text-sm">{{ __('Total Bookings') }}</flux:text>
                <flux:heading size="xl" class="mt-2">{{ $totalBookingsCount }}</flux:heading>
            </div>
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            <div class="rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900">
                <flux:heading size="lg">{{ __('User & Booking History') }}</flux:heading>
                <flux:text class="mt-1">{{ __('Inspect customer and maid accounts, background check statuses, and past booking records.') }}</flux:text>
            </div>

            <div class="rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900">
                <flux:heading size="lg">{{ __('Report & Dispute Review') }}</flux:heading>
                <flux:text class="mt-1">{{ __('Review task completion evidence and resolve disputes between customers and service providers.') }}</flux:text>
            </div>
        </div>
    </div>
</x-layouts::app>
