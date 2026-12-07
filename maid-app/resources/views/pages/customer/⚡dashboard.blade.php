<?php

use App\Models\Address;
use App\Models\Booking;
use App\Models\Service;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::app')] #[Title('Customer Dashboard')] class extends Component {
    public ?int $service_id = null;

    public ?int $address_id = null;

    public string $scheduled_for = '';

    public string $total_price = '';

    public string $tasks_text = '';

    public bool $showAddressForm = false;

    public string $street = '';

    public string $city = '';

    public string $zip_code = '';

    /** @var array<int, string> */
    public array $counterPrices = [];

    public function mount(): void
    {
        $user = Auth::user();
        $firstAddress = $user->addresses()->first();

        if ($firstAddress) {
            $this->address_id = $firstAddress->id;
        } else {
            $this->showAddressForm = true;
        }

        $firstService = Service::orderBy('name')->first();

        if ($firstService) {
            $this->service_id = $firstService->id;
            $this->total_price = (string) $firstService->base_price;
        }

        $this->scheduled_for = now()->addDay()->setTime(10, 0)->format('Y-m-d\TH:i');
    }

    public function updatedServiceId(?int $value): void
    {
        if (! $value) {
            return;
        }

        $service = Service::find($value);

        if ($service) {
            $this->total_price = (string) $service->base_price;
        }
    }

    #[Computed]
    public function services()
    {
        return Service::orderBy('name')->get();
    }

    #[Computed]
    public function addresses()
    {
        return Auth::user()->addresses()->latest()->get();
    }

    #[Computed]
    public function bookings()
    {
        return Auth::user()
            ->bookings()
            ->with(['service', 'address', 'maid.user', 'tasks'])
            ->latest()
            ->get();
    }

    public function saveAddress(): void
    {
        $validated = $this->validate([
            'street' => ['required', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:100'],
            'zip_code' => ['required', 'string', 'max:20'],
        ]);

        $address = Auth::user()->addresses()->create($validated);

        $this->address_id = $address->id;
        $this->reset('street', 'city', 'zip_code');
        $this->showAddressForm = false;
        unset($this->addresses);

        Flux::toast(variant: 'success', text: __('Address saved.'));
    }

    public function createBooking(): void
    {
        $validated = $this->validate([
            'service_id' => ['required', 'integer', 'exists:services,id'],
            'address_id' => ['required', 'integer', 'exists:addresses,id'],
            'scheduled_for' => ['required', 'date', 'after:now'],
            'total_price' => ['required', 'numeric', 'min:1'],
            'tasks_text' => ['nullable', 'string', 'max:1000'],
        ]);

        $address = Auth::user()->addresses()->findOrFail($validated['address_id']);

        DB::transaction(function () use ($validated, $address): void {
            $booking = Auth::user()->bookings()->create([
                'service_id' => $validated['service_id'],
                'address_id' => $address->id,
                'scheduled_for' => $validated['scheduled_for'],
                'status' => 'pending',
                'total_price' => $validated['total_price'],
            ]);

            $lines = preg_split('/\r\n|\r|\n/', (string) ($validated['tasks_text'] ?? ''));

            foreach ($lines as $line) {
                $description = trim($line);

                if ($description !== '') {
                    $booking->tasks()->create([
                        'description' => $description,
                        'is_completed' => false,
                    ]);
                }
            }
        });

        $this->tasks_text = '';
        unset($this->bookings);

        Flux::toast(variant: 'success', text: __('Service offer posted! Maids can now view and respond.'));
    }

    public function acceptCounterOffer(int $bookingId): void
    {
        $booking = Auth::user()->bookings()->where('status', 'counter_offered')->findOrFail($bookingId);
        $booking->update(['status' => 'accepted']);
        unset($this->bookings);

        Flux::toast(variant: 'success', text: __('Counter-offer accepted!'));
    }

    public function counterBack(int $bookingId): void
    {
        $price = $this->counterPrices[$bookingId] ?? null;

        $this->validate([
            "counterPrices.$bookingId" => ['required', 'numeric', 'min:1'],
        ], [], [
            "counterPrices.$bookingId" => 'counter price',
        ]);

        $booking = Auth::user()->bookings()->where('status', 'counter_offered')->findOrFail($bookingId);
        $booking->update([
            'total_price' => $price,
            'status' => 'pending_maid',
        ]);

        unset($this->counterPrices[$bookingId], $this->bookings);

        Flux::toast(variant: 'success', text: __('Counter-offer sent to maid.'));
    }

    public function reopenBooking(int $bookingId): void
    {
        $booking = Auth::user()->bookings()->where('status', 'counter_offered')->findOrFail($bookingId);
        $booking->update([
            'maid_id' => null,
            'status' => 'pending',
        ]);
        unset($this->bookings);

        Flux::toast(variant: 'success', text: __('Offer reopened for all maids.'));
    }

    public function cancelBooking(int $bookingId): void
    {
        $booking = Auth::user()
            ->bookings()
            ->whereIn('status', ['pending', 'counter_offered', 'pending_maid'])
            ->findOrFail($bookingId);

        $booking->update(['status' => 'cancelled']);
        unset($this->bookings);

        Flux::toast(variant: 'success', text: __('Booking cancelled.'));
    }
}; ?>

<div class="flex h-full w-full flex-1 flex-col gap-6">
    <div class="flex flex-col gap-1">
        <flux:heading size="xl">{{ __('Customer Dashboard') }}</flux:heading>
        <flux:text>{{ __('Welcome back, :name. Request chores, set your location, and negotiate offers.', ['name' => auth()->user()->full_name ?? auth()->user()->name]) }}</flux:text>
    </div>

    <div class="grid gap-4 md:grid-cols-3">
        <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:text class="text-sm">{{ __('Active Bookings') }}</flux:text>
            <flux:heading size="xl" class="mt-2">{{ $this->bookings->whereNotIn('status', ['completed', 'cancelled'])->count() }}</flux:heading>
        </div>

        <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:text class="text-sm">{{ __('Accepted / Confirmed') }}</flux:text>
            <flux:heading size="xl" class="mt-2">{{ $this->bookings->where('status', 'accepted')->count() }}</flux:heading>
        </div>

        <div class="rounded-xl border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:text class="text-sm">{{ __('Saved Addresses') }}</flux:text>
            <flux:heading size="xl" class="mt-2">{{ $this->addresses->count() }}</flux:heading>
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        {{-- Create Service Offer --}}
        <div class="flex flex-col gap-5 rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900">
            <div class="flex items-center justify-between gap-2">
                <div>
                    <flux:heading size="lg">{{ __('Request a Service') }}</flux:heading>
                    <flux:text class="text-sm">{{ __('Choose a service, set your location, and propose your price offer.') }}</flux:text>
                </div>

                <flux:button size="sm" variant="ghost" wire:click="$toggle('showAddressForm')">
                    {{ $showAddressForm ? __('Hide Address Form') : __('+ New Address') }}
                </flux:button>
            </div>

            @if ($showAddressForm)
                <form wire:submit="saveAddress" class="flex flex-col gap-3 rounded-lg border border-zinc-200 bg-zinc-50 p-4 dark:border-zinc-700 dark:bg-zinc-800/60">
                    <flux:heading size="sm">{{ __('Add Service Address') }}</flux:heading>

                    <flux:input wire:model="street" :label="__('Street / House / Flat')" placeholder="House 12, Road 5, Dhanmondi" required />

                    <div class="grid gap-3 sm:grid-cols-2">
                        <flux:input wire:model="city" :label="__('City')" placeholder="Dhaka" required />
                        <flux:input wire:model="zip_code" :label="__('Zip / Postal Code')" placeholder="1205" required />
                    </div>

                    <div class="flex justify-end">
                        <flux:button type="submit" size="sm" variant="primary">{{ __('Save Address') }}</flux:button>
                    </div>
                </form>
            @endif

            <form wire:submit="createBooking" class="flex flex-col gap-4">
                <flux:select wire:model.live="service_id" :label="__('Service')" required>
                    @foreach ($this->services as $service)
                        <flux:select.option value="{{ $service->id }}">
                            {{ $service->name }} ({{ __('Suggested: :price', ['price' => number_format((float) $service->base_price, 2)]) }})
                        </flux:select.option>
                    @endforeach
                </flux:select>

                <flux:select wire:model="address_id" :label="__('Service Address')" required>
                    @forelse ($this->addresses as $address)
                        <flux:select.option value="{{ $address->id }}">
                            {{ $address->street }}, {{ $address->city }} ({{ $address->zip_code }})
                        </flux:select.option>
                    @empty
                        <flux:select.option value="">{{ __('Please add an address above first') }}</flux:select.option>
                    @endforelse
                </flux:select>

                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input wire:model="scheduled_for" type="datetime-local" :label="__('Scheduled For')" required />
                    <flux:input wire:model="total_price" type="number" step="0.01" min="1" :label="__('Your Price Offer')" required />
                </div>

                <flux:textarea
                    wire:model="tasks_text"
                    :label="__('Chore Checklist (optional, one task per line)')"
                    rows="3"
                    placeholder="Mop living room floor&#10;Clean kitchen sink and stove"
                />

                <div class="flex justify-end">
                    <flux:button type="submit" variant="primary" :disabled="$this->addresses->isEmpty()">
                        {{ __('Post Service Offer') }}
                    </flux:button>
                </div>
            </form>
        </div>

        {{-- My Bookings & Haggling --}}
        <div class="flex flex-col gap-4 rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900">
            <div>
                <flux:heading size="lg">{{ __('My Bookings & Offers') }}</flux:heading>
                <flux:text class="text-sm">{{ __('Track offers, respond to maid counter-offers, and manage scheduled jobs.') }}</flux:text>
            </div>

            <div class="flex flex-col gap-3">
                @forelse ($this->bookings as $booking)
                    <div class="flex flex-col gap-3 rounded-lg border border-zinc-200 p-4 dark:border-zinc-700" wire:key="customer-booking-{{ $booking->id }}">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <div>
                                <flux:heading size="sm">{{ $booking->service->name }}</flux:heading>
                                <flux:text class="text-xs">
                                    {{ $booking->address->street }}, {{ $booking->address->city }} ({{ $booking->address->zip_code }})
                                </flux:text>
                                <flux:text class="text-xs">
                                    {{ __('Scheduled:') }} {{ $booking->scheduled_for->format('M d, Y h:i A') }}
                                </flux:text>
                            </div>

                            <div class="flex items-center gap-2">
                                <flux:badge color="zinc">{{ number_format((float) $booking->total_price, 2) }}</flux:badge>
                                <flux:badge color="{{ match ($booking->status) {
                                    'accepted', 'completed' => 'green',
                                    'counter_offered', 'pending_maid' => 'amber',
                                    'cancelled' => 'red',
                                    default => 'zinc',
                                } }}">
                                    {{ str($booking->status)->replace('_', ' ')->title() }}
                                </flux:badge>
                            </div>
                        </div>

                        @if ($booking->tasks->isNotEmpty())
                            <ul class="list-disc space-y-1 ps-5 text-xs text-zinc-600 dark:text-zinc-300">
                                @foreach ($booking->tasks as $task)
                                    <li>{{ $task->description }}</li>
                                @endforeach
                            </ul>
                        @endif

                        @if ($booking->maid?->user)
                            <flux:text class="text-xs">
                                {{ __('Maid:') }} <strong>{{ $booking->maid->user->full_name ?? $booking->maid->user->name }}</strong>
                                @if ($booking->status === 'accepted' && $booking->maid->user->phone)
                                    · {{ $booking->maid->user->phone }}
                                @endif
                            </flux:text>
                        @endif

                        @if ($booking->status === 'counter_offered')
                            <div class="flex flex-wrap items-center gap-2 border-t border-zinc-200 pt-3 dark:border-zinc-700">
                                <flux:button size="sm" variant="primary" wire:click="acceptCounterOffer({{ $booking->id }})">
                                    {{ __('Accept :price', ['price' => number_format((float) $booking->total_price, 2)]) }}
                                </flux:button>

                                <div class="flex items-center gap-2">
                                    <flux:input
                                        wire:model="counterPrices.{{ $booking->id }}"
                                        type="number"
                                        step="0.01"
                                        min="1"
                                        size="sm"
                                        class="w-28"
                                        placeholder="New price"
                                    />
                                    <flux:button size="sm" wire:click="counterBack({{ $booking->id }})">
                                        {{ __('Counter') }}
                                    </flux:button>
                                </div>

                                <flux:button size="sm" variant="ghost" wire:click="reopenBooking({{ $booking->id }})">
                                    {{ __('Reopen') }}
                                </flux:button>
                            </div>
                        @elseif (in_array($booking->status, ['pending', 'pending_maid'], true))
                            <div class="flex justify-end border-t border-zinc-200 pt-2 dark:border-zinc-700">
                                <flux:button size="sm" variant="ghost" wire:click="cancelBooking({{ $booking->id }})">
                                    {{ __('Cancel Offer') }}
                                </flux:button>
                            </div>
                        @endif
                    </div>
                @empty
                    <flux:text class="text-sm text-zinc-500">{{ __('No bookings yet. Create your first service offer on the left!') }}</flux:text>
                @endforelse
            </div>
        </div>
    </div>
</div>
