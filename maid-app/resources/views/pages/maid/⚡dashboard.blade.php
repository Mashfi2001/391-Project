<?php

use App\Models\Booking;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::app')] #[Title('Maid Dashboard')] class extends Component {
    /** @var array<int, string> */
    public array $counterPrices = [];

    #[Computed]
    public function maidProfile()
    {
        return Auth::user()->maidProfile()->firstOrCreate([], [
            'is_verified' => false,
            'background_check_status' => 'pending',
            'rating' => 0,
        ]);
    }

    #[Computed]
    public function openOffers()
    {
        return Booking::query()
            ->whereNull('maid_id')
            ->where('status', 'pending')
            ->with(['service', 'address', 'customer', 'tasks'])
            ->latest()
            ->get();
    }

    #[Computed]
    public function myJobs()
    {
        return $this->maidProfile
            ->bookings()
            ->with(['service', 'address', 'customer', 'tasks'])
            ->latest()
            ->get();
    }

    public function acceptOffer(int $bookingId): void
    {
        $maidProfile = $this->maidProfile;

        $booking = Booking::query()
            ->where('id', $bookingId)
            ->where(function ($query) use ($maidProfile): void {
                $query->where(function ($q): void {
                    $q->whereNull('maid_id')->where('status', 'pending');
                })->orWhere(function ($q) use ($maidProfile): void {
                    $q->where('maid_id', $maidProfile->id)->where('status', 'pending_maid');
                });
            })
            ->firstOrFail();

        $booking->update([
            'maid_id' => $maidProfile->id,
            'status' => 'accepted',
        ]);

        unset($this->openOffers, $this->myJobs);

        Flux::toast(variant: 'success', text: __('Offer accepted! Full customer address is now visible under My Jobs.'));
    }

    public function counterOffer(int $bookingId): void
    {
        $price = $this->counterPrices[$bookingId] ?? null;

        $this->validate([
            "counterPrices.$bookingId" => ['required', 'numeric', 'min:1'],
        ], [], [
            "counterPrices.$bookingId" => 'counter price',
        ]);

        $maidProfile = $this->maidProfile;

        $booking = Booking::query()
            ->where('id', $bookingId)
            ->where(function ($query) use ($maidProfile): void {
                $query->where(function ($q): void {
                    $q->whereNull('maid_id')->where('status', 'pending');
                })->orWhere(function ($q) use ($maidProfile): void {
                    $q->where('maid_id', $maidProfile->id)->where('status', 'pending_maid');
                });
            })
            ->firstOrFail();

        $booking->update([
            'maid_id' => $maidProfile->id,
            'total_price' => $price,
            'status' => 'counter_offered',
        ]);

        unset($this->counterPrices[$bookingId], $this->openOffers, $this->myJobs);

        Flux::toast(variant: 'success', text: __('Counter-offer sent to customer.'));
    }
}; ?>

<div class="flex h-full w-full flex-1 flex-col gap-6">
    <div class="flex flex-col justify-between gap-2 sm:flex-row sm:items-center">
        <div>
            <flux:heading size="xl">{{ __('Maid Dashboard') }}</flux:heading>
            <flux:text>{{ __('Welcome back, :name. Browse customer offers, negotiate prices, and manage your jobs.', ['name' => auth()->user()->full_name ?? auth()->user()->name]) }}</flux:text>
        </div>

        <div class="flex items-center gap-2">
            <flux:badge color="{{ $this->maidProfile->is_verified ? 'green' : 'amber' }}">
                {{ $this->maidProfile->is_verified ? __('Verified') : __('Verification Pending') }}
            </flux:badge>
            <flux:badge color="zinc">
                {{ __('Background: :status', ['status' => ucfirst($this->maidProfile->background_check_status)]) }}
            </flux:badge>
        </div>
    </div>

    <div class="grid gap-4 md:grid-cols-3">
        <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:text class="text-sm">{{ __('Open Customer Offers') }}</flux:text>
            <flux:heading size="xl" class="mt-2">{{ $this->openOffers->count() }}</flux:heading>
        </div>

        <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:text class="text-sm">{{ __('Active / Negotiating Jobs') }}</flux:text>
            <flux:heading size="xl" class="mt-2">{{ $this->myJobs->whereNotIn('status', ['completed', 'cancelled'])->count() }}</flux:heading>
        </div>

        <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:text class="text-sm">{{ __('Rating (:count completed)', ['count' => $this->myJobs->where('status', 'completed')->count()]) }}</flux:text>
            <flux:heading size="xl" class="mt-2">{{ number_format((float) $this->maidProfile->rating, 2) }}</flux:heading>
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        {{-- Open Customer Offers --}}
        <div class="flex flex-col gap-4 rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900">
            <div>
                <flux:heading size="lg">{{ __('Open Customer Offers') }}</flux:heading>
                <flux:text class="text-sm">{{ __('Exact street address is hidden until you accept an offer.') }}</flux:text>
            </div>

            <div class="flex flex-col gap-3">
                @forelse ($this->openOffers as $booking)
                    <div class="flex flex-col gap-3 rounded-lg border border-zinc-200 p-4 dark:border-zinc-700" wire:key="open-offer-{{ $booking->id }}">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <div>
                                <flux:heading size="sm">{{ $booking->service->name }}</flux:heading>
                                <flux:text class="text-xs">
                                    {{ __('Area:') }} {{ $booking->address->city }} ({{ $booking->address->zip_code }})
                                </flux:text>
                                <flux:text class="text-xs">
                                    {{ __('Scheduled:') }} {{ $booking->scheduled_for->format('M d, Y h:i A') }}
                                </flux:text>
                            </div>

                            <flux:badge color="green">{{ number_format((float) $booking->total_price, 2) }}</flux:badge>
                        </div>

                        @if ($booking->tasks->isNotEmpty())
                            <ul class="list-disc space-y-1 ps-5 text-xs text-zinc-600 dark:text-zinc-300">
                                @foreach ($booking->tasks as $task)
                                    <li>{{ $task->description }}</li>
                                @endforeach
                            </ul>
                        @endif

                        <div class="flex flex-wrap items-center gap-2 border-t border-zinc-200 pt-3 dark:border-zinc-700">
                            <flux:button size="sm" variant="primary" wire:click="acceptOffer({{ $booking->id }})">
                                {{ __('Accept Offer') }}
                            </flux:button>

                            <div class="flex items-center gap-2">
                                <flux:input
                                    wire:model="counterPrices.{{ $booking->id }}"
                                    type="number"
                                    step="0.01"
                                    min="1"
                                    size="sm"
                                    class="w-28"
                                    placeholder="Counter price"
                                />
                                <flux:button size="sm" wire:click="counterOffer({{ $booking->id }})">
                                    {{ __('Counter-Offer') }}
                                </flux:button>
                            </div>
                        </div>
                    </div>
                @empty
                    <flux:text class="text-sm text-zinc-500">{{ __('No open offers available right now.') }}</flux:text>
                @endforelse
            </div>
        </div>

        {{-- My Jobs & Negotiations --}}
        <div class="flex flex-col gap-4 rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900">
            <div>
                <flux:heading size="lg">{{ __('My Jobs & Negotiations') }}</flux:heading>
                <flux:text class="text-sm">{{ __('Accepted bookings reveal the customer\'s full address and phone.') }}</flux:text>
            </div>

            <div class="flex flex-col gap-3">
                @forelse ($this->myJobs as $job)
                    <div class="flex flex-col gap-3 rounded-lg border border-zinc-200 p-4 dark:border-zinc-700" wire:key="maid-job-{{ $job->id }}">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <div>
                                <flux:heading size="sm">{{ $job->service->name }}</flux:heading>
                                <flux:text class="text-xs">
                                    {{ __('Scheduled:') }} {{ $job->scheduled_for->format('M d, Y h:i A') }}
                                </flux:text>
                            </div>

                            <div class="flex items-center gap-2">
                                <flux:badge color="zinc">{{ number_format((float) $job->total_price, 2) }}</flux:badge>
                                <flux:badge color="{{ match ($job->status) {
                                    'accepted', 'completed' => 'green',
                                    'counter_offered', 'pending_maid' => 'amber',
                                    'cancelled' => 'red',
                                    default => 'zinc',
                                } }}">
                                    {{ str($job->status)->replace('_', ' ')->title() }}
                                </flux:badge>
                            </div>
                        </div>

                        @if (in_array($job->status, ['accepted', 'completed'], true))
                            <div class="rounded-md bg-zinc-50 p-3 text-xs dark:bg-zinc-800/60">
                                <div><strong>{{ __('Customer:') }}</strong> {{ $job->customer->full_name ?? $job->customer->name }} @if ($job->customer->phone) ({{ $job->customer->phone }}) @endif</div>
                                <div><strong>{{ __('Full Address:') }}</strong> {{ $job->address->street }}, {{ $job->address->city }} ({{ $job->address->zip_code }})</div>
                            </div>
                        @else
                            <flux:text class="text-xs">
                                {{ __('Area:') }} {{ $job->address->city }} ({{ $job->address->zip_code }}) — {{ __('Full address unlocks after acceptance.') }}
                            </flux:text>
                        @endif

                        @if ($job->status === 'pending_maid')
                            <div class="flex flex-wrap items-center gap-2 border-t border-zinc-200 pt-3 dark:border-zinc-700">
                                <flux:button size="sm" variant="primary" wire:click="acceptOffer({{ $job->id }})">
                                    {{ __('Accept :price', ['price' => number_format((float) $job->total_price, 2)]) }}
                                </flux:button>

                                <div class="flex items-center gap-2">
                                    <flux:input
                                        wire:model="counterPrices.{{ $job->id }}"
                                        type="number"
                                        step="0.01"
                                        min="1"
                                        size="sm"
                                        class="w-28"
                                        placeholder="New price"
                                    />
                                    <flux:button size="sm" wire:click="counterOffer({{ $job->id }})">
                                        {{ __('Counter') }}
                                    </flux:button>
                                </div>
                            </div>
                        @endif
                    </div>
                @empty
                    <flux:text class="text-sm text-zinc-500">{{ __('You have not accepted or countered any offers yet.') }}</flux:text>
                @endforelse
            </div>
        </div>
    </div>
</div>
