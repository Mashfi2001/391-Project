@php
    $user = auth()->user();
    $maidProfile = $user->maidProfile;
    $activeJobsCount = $maidProfile ? $maidProfile->bookings()->whereNotIn('status', ['completed', 'cancelled'])->count() : 0;
    $completedJobsCount = $maidProfile ? $maidProfile->bookings()->where('status', 'completed')->count() : 0;
    $openOffersCount = \App\Models\Booking::whereNull('maid_id')->where('status', 'pending')->count();
@endphp

<x-layouts::app :title="__('Maid Dashboard')">
    <div class="flex h-full w-full flex-1 flex-col gap-6">
        <div class="flex flex-col justify-between gap-2 sm:flex-row sm:items-center">
            <div>
                <flux:heading size="xl">{{ __('Maid Dashboard') }}</flux:heading>
                <flux:text>{{ __('Welcome back, :name. Browse customer requests, negotiate offers, and manage your jobs.', ['name' => $user->full_name ?? $user->name]) }}</flux:text>
            </div>

            <div class="flex items-center gap-2">
                <flux:badge color="{{ $maidProfile?->is_verified ? 'green' : 'amber' }}">
                    {{ $maidProfile?->is_verified ? __('Verified') : __('Verification Pending') }}
                </flux:badge>
                <flux:badge color="zinc">
                    {{ __('Background: :status', ['status' => ucfirst($maidProfile?->background_check_status ?? 'pending')]) }}
                </flux:badge>
            </div>
        </div>

        <div class="grid gap-4 md:grid-cols-3">
            <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                <flux:text class="text-sm">{{ __('Open Customer Offers') }}</flux:text>
                <flux:heading size="xl" class="mt-2">{{ $openOffersCount }}</flux:heading>
            </div>

            <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                <flux:text class="text-sm">{{ __('Active Jobs') }}</flux:text>
                <flux:heading size="xl" class="mt-2">{{ $activeJobsCount }}</flux:heading>
            </div>

            <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
                <flux:text class="text-sm">{{ __('Rating (:count completed)', ['count' => $completedJobsCount]) }}</flux:text>
                <flux:heading size="xl" class="mt-2">{{ number_format((float) ($maidProfile?->rating ?? 0), 2) }}</flux:heading>
            </div>
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            <div class="rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900">
                <flux:heading size="lg">{{ __('Available Requests') }}</flux:heading>
                <flux:text class="mt-1">{{ __('Review customer offers by area, price, and schedule, chat to discuss scope, and haggle before accepting.') }}</flux:text>
            </div>

            <div class="rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900">
                <flux:heading size="lg">{{ __('Active Jobs & Proof') }}</flux:heading>
                <flux:text class="mt-1">{{ __('Confirm arrival at the customer location, upload proof photos, and mark tasks as completed.') }}</flux:text>
            </div>
        </div>
    </div>
</x-layouts::app>
