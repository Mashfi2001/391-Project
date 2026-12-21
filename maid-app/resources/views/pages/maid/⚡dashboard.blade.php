<?php

use App\Models\Booking;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::app')] #[Title('Maid Dashboard')] class extends Component {
    /** @var array<int, string> */
    public array $counterPrices = [];

    /** @var array<int, string> */
    public array $startOtps = [];

    /** @var array<int, string> */
    public array $completionOtps = [];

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
            ->with(['service', 'services', 'address', 'customer', 'tasks'])
            ->latest()
            ->get();
    }

    #[Computed]
    public function hasActiveJob(): bool
    {
        return $this->maidProfile
            ->bookings()
            ->whereIn('status', ['accepted', 'in_progress', 'payment_pending'])
            ->exists();
    }

    #[Computed]
    public function myJobs()
    {
        $jobs = $this->maidProfile
            ->bookings()
            ->with(['service', 'services', 'address', 'customer', 'tasks', 'payment', 'review', 'reports'])
            ->latest()
            ->get();

        foreach ($jobs as $job) {
            if (in_array($job->status, ['accepted', 'in_progress'], true) && $job->tasks->isEmpty()) {
                if ($job->services->isNotEmpty()) {
                    foreach ($job->services as $service) {
                        $job->tasks()->create([
                            'description' => $service->name.' (×'.$service->pivot->quantity.')',
                            'is_completed' => false,
                        ]);
                    }
                } elseif ($job->service) {
                    $job->tasks()->create([
                        'description' => $job->service->name,
                        'is_completed' => false,
                    ]);
                }

                $job->load('tasks');
            }
        }

        return $jobs;
    }

    /**
     * Unverified maids may browse offers but cannot take or negotiate jobs.
     */
    protected function ensureVerified(): bool
    {
        if (! $this->maidProfile->is_verified) {
            $this->addError('verification', __('Your profile is awaiting admin verification. You can accept or counter offers once verified.'));

            return false;
        }

        return true;
    }

    public function acceptOffer(int $bookingId): void
    {
        if (! $this->ensureVerified()) {
            return;
        }

        if ($this->hasActiveJob) {
            $this->addError('activeJob', __('You already have an active job. Complete it before accepting another offer.'));

            return;
        }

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
            'start_otp' => str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT),
        ]);

        unset($this->openOffers, $this->myJobs, $this->hasActiveJob);

        Flux::toast(variant: 'success', text: __('Offer accepted! Full customer address is now visible under My Jobs.'));
    }

    public function verifyStartOtp(int $bookingId): void
    {
        $this->validate([
            "startOtps.$bookingId" => ['required', 'digits:6'],
        ], [], [
            "startOtps.$bookingId" => 'Start OTP',
        ]);

        $booking = $this->maidProfile
            ->bookings()
            ->where('status', 'accepted')
            ->findOrFail($bookingId);

        if (trim((string) $this->startOtps[$bookingId]) !== (string) $booking->start_otp) {
            throw ValidationException::withMessages([
                "startOtps.$bookingId" => __('Invalid Start OTP. Please ask the customer for the 6-digit code.'),
            ]);
        }

        $booking->update([
            'status' => 'in_progress',
            'started_at' => now(),
            'completion_otp' => str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT),
        ]);

        unset($this->startOtps[$bookingId], $this->myJobs);

        Flux::toast(variant: 'success', text: __('Arrival confirmed! Work started.'));
    }

    public function toggleTask(int $bookingId, int $taskId): void
    {
        $booking = $this->maidProfile
            ->bookings()
            ->where('status', 'in_progress')
            ->findOrFail($bookingId);

        $task = $booking->tasks()->findOrFail($taskId);
        $task->update(['is_completed' => ! $task->is_completed]);

        unset($this->myJobs);
    }

    public function verifyCompletionOtp(int $bookingId): void
    {
        $this->validate([
            "completionOtps.$bookingId" => ['required', 'digits:6'],
        ], [], [
            "completionOtps.$bookingId" => 'Completion OTP',
        ]);

        $booking = $this->maidProfile
            ->bookings()
            ->where('status', 'in_progress')
            ->findOrFail($bookingId);

        if (trim((string) $this->completionOtps[$bookingId]) !== (string) $booking->completion_otp) {
            throw ValidationException::withMessages([
                "completionOtps.$bookingId" => __('Invalid Completion OTP. Please ask the customer for the 6-digit code.'),
            ]);
        }

        $booking->update([
            'status' => 'payment_pending',
            'completed_at' => now(),
        ]);

        unset($this->completionOtps[$bookingId], $this->myJobs);

        Flux::toast(variant: 'success', text: __('Work completion confirmed! Waiting for customer payment.'));
    }

    public function counterOffer(int $bookingId): void
    {
        if (! $this->ensureVerified()) {
            return;
        }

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

@assets
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="" />
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
@endassets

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
                @if ($this->hasActiveJob)
                    <flux:text class="mt-1 text-xs text-amber-600 dark:text-amber-400">
                        {{ __('You already have an active job. Complete it before accepting another offer.') }}
                    </flux:text>
                @endif
                @error('activeJob')
                    <flux:text class="mt-1 text-xs text-red-500">{{ $message }}</flux:text>
                @enderror
                @if (! $this->maidProfile->is_verified)
                    <flux:text class="mt-1 text-xs text-amber-600 dark:text-amber-400">
                        {{ __('Your profile is awaiting admin verification. You can browse offers, but accepting and countering unlock once an admin verifies you.') }}
                    </flux:text>
                @endif
                @error('verification')
                    <flux:text class="mt-1 text-xs text-red-500">{{ $message }}</flux:text>
                @enderror
            </div>

            <div class="flex flex-col gap-3">
                @forelse ($this->openOffers as $booking)
                    <div class="flex flex-col gap-3 rounded-lg border border-zinc-200 p-4 dark:border-zinc-700" wire:key="open-offer-{{ $booking->id }}">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <div>
                                <flux:heading size="sm">
                                    @if ($booking->services->isNotEmpty())
                                        {{ $booking->services->map(fn ($s) => $s->name.' ×'.$s->pivot->quantity)->implode(', ') }}
                                    @else
                                        {{ $booking->service->name }}
                                    @endif
                                </flux:heading>
                                <flux:text class="text-xs">
                                    {{ __('Location:') }} {{ $booking->address->city ?: __('Hidden until accepted') }}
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
                            <flux:button size="sm" variant="primary" wire:click="acceptOffer({{ $booking->id }})" :disabled="$this->hasActiveJob || ! $this->maidProfile->is_verified">
                                {{ __('Accept Offer') }}
                            </flux:button>

                            <form wire:submit="counterOffer({{ $booking->id }})" class="flex flex-col gap-1">
                                <div class="flex items-center gap-2">
                                    <flux:input
                                        wire:model="counterPrices.{{ $booking->id }}"
                                        type="number"
                                        step="0.01"
                                        min="1"
                                        required
                                        size="sm"
                                        class="w-28"
                                        placeholder="Counter price"
                                    />
                                    <flux:button type="submit" size="sm">
                                        {{ __('Counter-Offer') }}
                                    </flux:button>
                                </div>
                                <flux:error name="counterPrices.{{ $booking->id }}" />
                            </form>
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
                                <flux:heading size="sm">
                                    @if ($job->services->isNotEmpty())
                                        {{ $job->services->map(fn ($s) => $s->name.' ×'.$s->pivot->quantity)->implode(', ') }}
                                    @else
                                        {{ $job->service->name }}
                                    @endif
                                </flux:heading>
                                <flux:text class="text-xs">
                                    {{ __('Scheduled:') }} {{ $job->scheduled_for->format('M d, Y h:i A') }}
                                </flux:text>
                            </div>

                            <div class="flex items-center gap-2">
                                <flux:badge color="zinc">{{ number_format((float) $job->total_price, 2) }}</flux:badge>
                                <flux:badge color="{{ match ($job->status) {
                                    'accepted', 'completed' => 'green',
                                    'counter_offered', 'pending_maid', 'in_progress', 'payment_pending' => 'amber',
                                    'cancelled' => 'red',
                                    default => 'zinc',
                                } }}">
                                    {{ str($job->status)->replace('_', ' ')->title() }}
                                </flux:badge>
                            </div>
                        </div>

                        {{-- Customer contact, address and map are only shown while the job is ongoing --}}
                        @if (in_array($job->status, ['accepted', 'in_progress', 'payment_pending'], true))
                            @php
                                $hasCoords = $job->address->latitude !== null && $job->address->longitude !== null;
                                $destination = $hasCoords
                                    ? $job->address->latitude.','.$job->address->longitude
                                    : urlencode($job->address->street);
                            @endphp
                            <div class="flex flex-col gap-3 rounded-md bg-zinc-50 p-3 text-xs dark:bg-zinc-800/60">
                                <div class="flex flex-wrap items-start justify-between gap-2">
                                    <div>
                                        <div><strong>{{ __('Customer:') }}</strong> {{ $job->customer->full_name ?? $job->customer->name }} @if ($job->customer->phone) ({{ $job->customer->phone }}) @endif</div>
                                        <div><strong>{{ __('Location:') }}</strong> {{ $job->address->street }}</div>
                                    </div>

                                    <a
                                        href="https://www.google.com/maps/dir/?api=1&destination={{ $destination }}"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="inline-flex items-center rounded-md border border-zinc-300 bg-white px-2.5 py-1 text-xs font-medium text-zinc-800 hover:bg-zinc-100 dark:border-zinc-600 dark:bg-zinc-900 dark:text-zinc-100 dark:hover:bg-zinc-700"
                                    >
                                        {{ __('Open Directions') }}
                                    </a>
                                </div>

                                <div
                                    wire:ignore
                                    x-data="{
                                        async init() {
                                            if (typeof L === 'undefined') return;
                                            let lat = {{ $hasCoords ? (float) $job->address->latitude : 'null' }};
                                            let lng = {{ $hasCoords ? (float) $job->address->longitude : 'null' }};
                                            if (lat === null || lng === null) {
                                                try {
                                                    const q = @js($job->address->street);
                                                    const res = await fetch('https://nominatim.openstreetmap.org/search?format=json&limit=1&q=' + encodeURIComponent(q));
                                                    const data = await res.json();
                                                    if (data.length) {
                                                        lat = parseFloat(data[0].lat);
                                                        lng = parseFloat(data[0].lon);
                                                    }
                                                } catch (e) {}
                                            }
                                            if (lat === null || lng === null) return;
                                            const map = L.map(this.$refs.jobMap).setView([lat, lng], 15);
                                            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                                                attribution: '&copy; OpenStreetMap contributors'
                                            }).addTo(map);
                                            L.marker([lat, lng])
                                                .addTo(map)
                                                .bindPopup(@js($job->address->street))
                                                .openPopup();
                                        }
                                    }"
                                    x-init="$nextTick(() => init())"
                                >
                                    <div x-ref="jobMap" class="h-48 w-full rounded-lg border border-zinc-200 dark:border-zinc-700"></div>
                                </div>
                            </div>
                        @elseif ($job->status === 'completed')
                            <div class="rounded-md border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200">
                                {{ __('You earned') }} <strong>{{ number_format((float) ($job->payment->amount ?? $job->total_price), 2) }}</strong>
                                @if ($job->payment)
                                    <span class="text-xs">({{ __('paid via :method', ['method' => ucfirst($job->payment->payment_method)]) }})</span>
                                @endif
                            </div>
                        @elseif ($job->status === 'cancelled')
                            <flux:text class="text-xs text-red-500">
                                {{ __('This booking was cancelled.') }}
                            </flux:text>
                        @else
                            <flux:text class="text-xs">
                                {{ __('Exact location unlocks after acceptance.') }}
                            </flux:text>
                        @endif

                        @if (in_array($job->status, ['accepted', 'in_progress', 'payment_pending', 'completed'], true) && $job->tasks->isNotEmpty())
                            <div class="flex flex-col gap-1 border-t border-zinc-200 pt-3 dark:border-zinc-700">
                                <flux:text class="text-xs font-medium">{{ __('Chore Checklist:') }}</flux:text>
                                @if ($job->status === 'in_progress')
                                    @foreach ($job->tasks as $task)
                                        <label class="flex cursor-pointer items-center gap-2 text-xs" wire:key="maid-task-{{ $task->id }}">
                                            <input
                                                type="checkbox"
                                                @checked($task->is_completed)
                                                wire:click="toggleTask({{ $job->id }}, {{ $task->id }})"
                                                class="rounded border-zinc-300"
                                            >
                                            <span @class(['line-through text-zinc-400' => $task->is_completed])>{{ $task->description }}</span>
                                        </label>
                                    @endforeach
                                @else
                                    <ul class="list-disc space-y-1 ps-5 text-xs text-zinc-600 dark:text-zinc-300">
                                        @foreach ($job->tasks as $task)
                                            <li @class(['line-through text-zinc-400' => $task->is_completed])>{{ $task->description }}</li>
                                        @endforeach
                                    </ul>
                                @endif
                            </div>
                        @endif

                        @if ($job->status === 'accepted')
                            <form wire:submit="verifyStartOtp({{ $job->id }})" class="flex flex-col gap-2 border-t border-zinc-200 pt-3 dark:border-zinc-700">
                                <flux:text class="text-xs font-medium">{{ __('Arrived at location? Enter the customer\'s 6-digit Start OTP to begin work:') }}</flux:text>
                                <div class="flex flex-wrap items-center gap-2">
                                    <flux:input
                                        wire:model="startOtps.{{ $job->id }}"
                                        type="text"
                                        inputmode="numeric"
                                        maxlength="6"
                                        required
                                        size="sm"
                                        class="w-36 font-mono tracking-widest"
                                        placeholder="6-digit OTP"
                                    />
                                    <flux:button type="submit" size="sm" variant="primary">
                                        {{ __('Verify & Start Work') }}
                                    </flux:button>
                                </div>
                                <flux:error name="startOtps.{{ $job->id }}" />
                            </form>
                        @elseif ($job->status === 'in_progress')
                            <form wire:submit="verifyCompletionOtp({{ $job->id }})" class="flex flex-col gap-2 border-t border-zinc-200 pt-3 dark:border-zinc-700">
                                <flux:text class="text-xs font-medium">{{ __('Finished all chores? Enter the customer\'s 6-digit Completion OTP:') }}</flux:text>
                                <div class="flex flex-wrap items-center gap-2">
                                    <flux:input
                                        wire:model="completionOtps.{{ $job->id }}"
                                        type="text"
                                        inputmode="numeric"
                                        maxlength="6"
                                        required
                                        size="sm"
                                        class="w-36 font-mono tracking-widest"
                                        placeholder="6-digit OTP"
                                    />
                                    <flux:button type="submit" size="sm" variant="primary">
                                        {{ __('Confirm Work Done') }}
                                    </flux:button>
                                </div>
                                <flux:error name="completionOtps.{{ $job->id }}" />
                            </form>
                        @elseif ($job->status === 'payment_pending')
                            <flux:text class="border-t border-zinc-200 pt-2 text-xs text-amber-600 dark:border-zinc-700 dark:text-amber-400">
                                {{ __('Work confirmed! Waiting for customer payment (:amount).', ['amount' => number_format((float) $job->total_price, 2)]) }}
                            </flux:text>
                        @elseif ($job->status === 'pending_maid')
                            <div class="flex flex-wrap items-center gap-2 border-t border-zinc-200 pt-3 dark:border-zinc-700">
                                <flux:button size="sm" variant="primary" wire:click="acceptOffer({{ $job->id }})" :disabled="$this->hasActiveJob || ! $this->maidProfile->is_verified">
                                    {{ __('Accept :price', ['price' => number_format((float) $job->total_price, 2)]) }}
                                </flux:button>

                                <form wire:submit="counterOffer({{ $job->id }})" class="flex flex-col gap-1">
                                    <div class="flex items-center gap-2">
                                        <flux:input
                                            wire:model="counterPrices.{{ $job->id }}"
                                            type="number"
                                            step="0.01"
                                            min="1"
                                            required
                                            size="sm"
                                            class="w-28"
                                            placeholder="New price"
                                        />
                                        <flux:button type="submit" size="sm">
                                            {{ __('Counter') }}
                                        </flux:button>
                                    </div>
                                    <flux:error name="counterPrices.{{ $job->id }}" />
                                </form>
                            </div>
                        @endif

                        @if ($job->status === 'completed')
                            @if ($job->review)
                                <div class="rounded-md border border-zinc-200 bg-zinc-50 p-3 text-xs dark:border-zinc-700 dark:bg-zinc-800/60">
                                    <div>
                                        <strong>{{ __('Customer review:') }}</strong>
                                        <span class="text-amber-500">{{ str_repeat('★', $job->review->rating) }}</span><span class="text-zinc-300 dark:text-zinc-600">{{ str_repeat('★', 5 - $job->review->rating) }}</span>
                                    </div>
                                    @if ($job->review->comment)
                                        <div class="mt-1 whitespace-pre-line text-zinc-600 dark:text-zinc-300">{{ $job->review->comment }}</div>
                                    @endif
                                </div>
                            @else
                                <flux:text class="text-xs text-zinc-500">{{ __('The customer has not left a review yet.') }}</flux:text>
                            @endif
                        @endif

                        @if (in_array($job->status, ['accepted', 'in_progress', 'payment_pending', 'completed'], true) || $job->reports->isNotEmpty())
                            <livewire:booking-report :booking-id="$job->id" :key="'maid-report-'.$job->id" />
                        @endif

                        <livewire:booking-chat :booking-id="$job->id" :key="'maid-chat-'.$job->id" />
                    </div>
                @empty
                    <flux:text class="text-sm text-zinc-500">{{ __('You have not accepted or countered any offers yet.') }}</flux:text>
                @endforelse
            </div>
        </div>
    </div>
</div>
