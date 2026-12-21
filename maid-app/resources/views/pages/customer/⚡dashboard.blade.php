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
    /** @var array<int, array{service_id: int, name: string, unit_price: float, quantity: int}> */
    public array $cart = [];

    public ?int $address_id = null;

    public string $scheduled_for = '';

    public string $total_price = '';

    public string $tasks_text = '';

    public bool $showAddressForm = false;

    public string $street = '';

    public ?string $latitude = null;

    public ?string $longitude = null;

    /** @var array<int, string> */
    public array $counterPrices = [];

    /** @var array<int, int|string> */
    public array $reviewRatings = [];

    /** @var array<int, string> */
    public array $reviewComments = [];

    public function mount(): void
    {
        $user = Auth::user();
        $firstAddress = $user->addresses()->first();

        if ($firstAddress) {
            $this->address_id = $firstAddress->id;
        } else {
            $this->showAddressForm = true;
        }

        $this->scheduled_for = now()->addDay()->setTime(10, 0)->format('Y-m-d\TH:i');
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
        $bookings = Auth::user()
            ->bookings()
            ->with(['service', 'services', 'address', 'maid.user', 'tasks', 'payment', 'review', 'reports'])
            ->latest()
            ->get();

        foreach ($bookings as $booking) {
            if ($booking->status === 'accepted' && ! $booking->start_otp) {
                $booking->update([
                    'start_otp' => str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT),
                ]);
            } elseif ($booking->status === 'in_progress' && ! $booking->completion_otp) {
                $booking->update([
                    'completion_otp' => str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT),
                ]);
            }
        }

        return $bookings;
    }

    #[Computed]
    public function hasActiveBooking(): bool
    {
        return Auth::user()
            ->bookings()
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->exists();
    }

    #[Computed]
    public function cartSuggestedTotal(): float
    {
        $total = 0.0;

        foreach ($this->cart as $item) {
            $total += $item['unit_price'] * $item['quantity'];
        }

        return $total;
    }

    public function addToCart(int $serviceId): void
    {
        $service = Service::findOrFail($serviceId);

        if (isset($this->cart[$serviceId])) {
            $this->cart[$serviceId]['quantity']++;
        } else {
            $this->cart[$serviceId] = [
                'service_id' => $service->id,
                'name' => $service->name,
                'unit_price' => (float) $service->base_price,
                'quantity' => 1,
            ];
        }

        $this->syncSuggestedPrice();
    }

    public function incrementCartItem(int $serviceId): void
    {
        if (! isset($this->cart[$serviceId])) {
            return;
        }

        $this->cart[$serviceId]['quantity']++;
        $this->syncSuggestedPrice();
    }

    public function decrementCartItem(int $serviceId): void
    {
        if (! isset($this->cart[$serviceId])) {
            return;
        }

        if ($this->cart[$serviceId]['quantity'] <= 1) {
            unset($this->cart[$serviceId]);
        } else {
            $this->cart[$serviceId]['quantity']--;
        }

        $this->syncSuggestedPrice();
    }

    public function removeFromCart(int $serviceId): void
    {
        unset($this->cart[$serviceId]);
        $this->syncSuggestedPrice();
    }

    protected function syncSuggestedPrice(): void
    {
        unset($this->cartSuggestedTotal);
        $suggested = $this->cartSuggestedTotal;
        $this->total_price = $suggested > 0 ? number_format($suggested, 2, '.', '') : '';
    }

    public function saveAddress(): void
    {
        $validated = $this->validate([
            'street' => ['required', 'string', 'max:255'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        $address = Auth::user()->addresses()->create([
            'street' => $validated['street'],
            'latitude' => $validated['latitude'] !== '' ? $validated['latitude'] : null,
            'longitude' => $validated['longitude'] !== '' ? $validated['longitude'] : null,
        ]);

        $this->address_id = $address->id;
        $this->reset('street', 'latitude', 'longitude');
        $this->showAddressForm = false;
        unset($this->addresses);

        Flux::toast(variant: 'success', text: __('Address saved.'));
    }

    public function createBooking(): void
    {
        if ($this->hasActiveBooking) {
            $this->addError('activeBooking', __('You already have an active service request. Please complete or cancel it first.'));

            return;
        }

        $validated = $this->validate([
            'cart' => ['required', 'array', 'min:1'],
            'address_id' => ['required', 'integer', 'exists:addresses,id'],
            'scheduled_for' => ['required', 'date', 'after:now'],
            'total_price' => ['required', 'numeric', 'min:1'],
            'tasks_text' => ['nullable', 'string', 'max:1000'],
        ], [
            'cart.required' => __('Please add at least one service to your cart.'),
            'cart.min' => __('Please add at least one service to your cart.'),
        ]);

        $address = Auth::user()->addresses()->findOrFail($validated['address_id']);
        $firstItem = reset($this->cart);

        DB::transaction(function () use ($validated, $address, $firstItem): void {
            $booking = Auth::user()->bookings()->create([
                'service_id' => $firstItem['service_id'],
                'address_id' => $address->id,
                'scheduled_for' => $validated['scheduled_for'],
                'status' => 'pending',
                'total_price' => $validated['total_price'],
            ]);

            $attachData = [];
            foreach ($this->cart as $item) {
                $attachData[$item['service_id']] = [
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                ];

                $booking->tasks()->create([
                    'description' => $item['name'].' (×'.$item['quantity'].')',
                    'is_completed' => false,
                ]);
            }
            $booking->services()->attach($attachData);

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

        $this->cart = [];
        $this->total_price = '';
        $this->tasks_text = '';
        unset($this->bookings, $this->cartSuggestedTotal, $this->hasActiveBooking);

        Flux::toast(variant: 'success', text: __('Service offer posted! Maids can now view and respond.'));
    }

    public function acceptCounterOffer(int $bookingId): void
    {
        $booking = Auth::user()->bookings()->where('status', 'counter_offered')->findOrFail($bookingId);
        $booking->update([
            'status' => 'accepted',
            'start_otp' => str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT),
        ]);
        unset($this->bookings);

        Flux::toast(variant: 'success', text: __('Counter-offer accepted! Share the Start OTP when the maid arrives.'));
    }

    public function payBooking(int $bookingId, string $method): void
    {
        if (! in_array($method, ['cash', 'online'], true)) {
            abort(422, 'Invalid payment method.');
        }

        $booking = Auth::user()->bookings()->where('status', 'payment_pending')->findOrFail($bookingId);

        DB::transaction(function () use ($booking, $method): void {
            $booking->payment()->updateOrCreate(
                ['booking_id' => $booking->id],
                [
                    'amount' => $booking->total_price,
                    'status' => 'paid',
                    'payment_method' => $method,
                ]
            );

            $booking->update(['status' => 'completed']);
        });

        unset($this->bookings);

        Flux::toast(variant: 'success', text: __('Payment recorded (:method). Booking completed!', ['method' => ucfirst($method)]));
    }

    public function submitReview(int $bookingId): void
    {
        $this->validate([
            "reviewRatings.$bookingId" => ['required', 'integer', 'between:1,5'],
            "reviewComments.$bookingId" => ['nullable', 'string', 'max:1000'],
        ], [], [
            "reviewRatings.$bookingId" => 'rating',
            "reviewComments.$bookingId" => 'comment',
        ]);

        $booking = Auth::user()
            ->bookings()
            ->where('status', 'completed')
            ->whereNotNull('maid_id')
            ->doesntHave('review')
            ->findOrFail($bookingId);

        DB::transaction(function () use ($booking, $bookingId): void {
            $booking->review()->create([
                'reviewer_id' => Auth::id(),
                'rating' => (int) $this->reviewRatings[$bookingId],
                'comment' => trim((string) ($this->reviewComments[$bookingId] ?? '')) ?: null,
            ]);

            $booking->maid->refreshRating();
        });

        unset($this->reviewRatings[$bookingId], $this->reviewComments[$bookingId], $this->bookings);

        Flux::toast(variant: 'success', text: __('Thanks for your review!'));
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
        unset($this->bookings, $this->hasActiveBooking);

        Flux::toast(variant: 'success', text: __('Booking cancelled.'));
    }
}; ?>

@assets
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="" />
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>
@endassets

<div class="flex h-full w-full flex-1 flex-col gap-6">
    <div class="flex flex-col gap-1">
        <flux:heading size="xl">{{ __('Customer Dashboard') }}</flux:heading>
        <flux:text>{{ __('Welcome back, :name. Add services to your cart, set your location, and negotiate offers.', ['name' => auth()->user()->full_name ?? auth()->user()->name]) }}</flux:text>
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
        {{-- Service Catalog + Cart + Booking Form --}}
        <div class="flex flex-col gap-5 rounded-xl border border-zinc-200 bg-white p-6 dark:border-zinc-700 dark:bg-zinc-900">
            <div class="flex items-center justify-between gap-2">
                <div>
                    <flux:heading size="lg">{{ __('Book Services') }}</flux:heading>
                    <flux:text class="text-sm">{{ __('Add one or more services to your cart and propose your price offer.') }}</flux:text>
                </div>

                <flux:button size="sm" variant="ghost" wire:click="$toggle('showAddressForm')">
                    {{ $showAddressForm ? __('Hide Address Form') : __('+ New Address') }}
                </flux:button>
            </div>

            @if ($showAddressForm)
                <form wire:submit="saveAddress" class="flex flex-col gap-3 rounded-lg border border-zinc-200 bg-zinc-50 p-4 dark:border-zinc-700 dark:bg-zinc-800/60">
                    <flux:heading size="sm">{{ __('Add Service Location') }}</flux:heading>

                    <div
                        class="flex flex-col gap-3"
                        x-data="{
                            map: null,
                            marker: null,
                            searchQuery: $wire.street || '',
                            geoStatus: '',
                            suggestions: [],
                            showDropdown: false,
                            isSearching: false,
                            searchTimer: null,
                            abortController: null,
                            initMap() {
                                if (this.map || typeof L === 'undefined') return;
                                const lat = parseFloat($wire.latitude) || 23.8103;
                                const lng = parseFloat($wire.longitude) || 90.4125;
                                this.map = L.map(this.$refs.mapContainer).setView([lat, lng], 13);
                                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                                    attribution: '&copy; OpenStreetMap contributors'
                                }).addTo(this.map);
                                if ($wire.latitude && $wire.longitude) {
                                    this.setPin(lat, lng, false);
                                }
                                this.map.on('click', (e) => {
                                    this.setPin(e.latlng.lat, e.latlng.lng, true);
                                });
                            },
                            async setPin(lat, lng, reverseLookup = false) {
                                const fixedLat = Number(lat).toFixed(6);
                                const fixedLng = Number(lng).toFixed(6);
                                $wire.set('latitude', fixedLat, false);
                                $wire.set('longitude', fixedLng, false);
                                if (this.marker) {
                                    this.marker.setLatLng([lat, lng]);
                                } else {
                                    this.marker = L.marker([lat, lng], { draggable: true }).addTo(this.map);
                                    this.marker.on('dragend', (e) => {
                                        const pos = e.target.getLatLng();
                                        this.setPin(pos.lat, pos.lng, true);
                                    });
                                }
                                this.map.setView([lat, lng], 15);
                                if (reverseLookup) {
                                    try {
                                        const res = await fetch(`https://nominatim.openstreetmap.org/reverse?format=json&lat=${lat}&lon=${lng}`);
                                        const data = await res.json();
                                        if (data.display_name) {
                                            this.searchQuery = data.display_name.slice(0, 250);
                                            $wire.set('street', this.searchQuery, false);
                                        }
                                    } catch (e) {}
                                }
                            },
                            locateMe() {
                                if (!navigator.geolocation) return;
                                this.geoStatus = 'Detecting GPS location...';
                                navigator.geolocation.getCurrentPosition((pos) => {
                                    this.setPin(pos.coords.latitude, pos.coords.longitude, true);
                                    this.geoStatus = 'Pinned using current GPS location.';
                                });
                            },
                            onSearchInput() {
                                $wire.set('street', this.searchQuery, false);
                                clearTimeout(this.searchTimer);
                                const q = this.searchQuery.trim();
                                if (q.length < 2) {
                                    this.suggestions = [];
                                    this.showDropdown = false;
                                    this.geoStatus = '';
                                    return;
                                }
                                this.searchTimer = setTimeout(() => this.searchLocations(q), 250);
                            },
                            formatPhotonLabel(props) {
                                const parts = [props.name, props.street, props.district || props.suburb, props.city, props.state, props.country]
                                    .filter(Boolean);
                                return [...new Set(parts)].join(', ');
                            },
                            async searchLocations(query = null) {
                                const q = (query ?? this.searchQuery ?? '').trim();
                                if (!q) return;

                                if (this.abortController) {
                                    this.abortController.abort();
                                }
                                this.abortController = new AbortController();
                                this.isSearching = true;
                                this.geoStatus = 'Searching...';

                                try {
                                    const center = this.map ? this.map.getCenter() : { lat: 23.8103, lng: 90.4125 };
                                    const photonUrl = `https://photon.komoot.io/api/?q=${encodeURIComponent(q)}&limit=6&lat=${center.lat}&lon=${center.lng}`;
                                    const res = await fetch(photonUrl, { signal: this.abortController.signal });
                                    const data = await res.json();

                                    let items = (data.features || []).map((f, idx) => ({
                                        id: f.properties.osm_id || idx,
                                        label: this.formatPhotonLabel(f.properties),
                                        lat: f.geometry.coordinates[1],
                                        lon: f.geometry.coordinates[0],
                                    })).filter((item) => item.label);

                                    if (!items.length) {
                                        const nomRes = await fetch(`https://nominatim.openstreetmap.org/search?format=json&limit=5&q=${encodeURIComponent(q)}`, { signal: this.abortController.signal });
                                        const nomData = await nomRes.json();
                                        items = nomData.map((n) => ({
                                            id: n.place_id,
                                            label: n.display_name,
                                            lat: parseFloat(n.lat),
                                            lon: parseFloat(n.lon),
                                        }));
                                    }

                                    this.suggestions = items;
                                    this.showDropdown = items.length > 0;
                                    this.geoStatus = items.length ? '' : 'No matching locations found — click the map to pin manually.';
                                } catch (e) {
                                    if (e.name !== 'AbortError') {
                                        this.geoStatus = 'Search unavailable — click the map to pin manually.';
                                    }
                                } finally {
                                    this.isSearching = false;
                                }
                            },
                            selectSuggestion(item) {
                                this.searchQuery = item.label.slice(0, 250);
                                $wire.set('street', this.searchQuery, false);
                                this.setPin(item.lat, item.lon, false);
                                this.showDropdown = false;
                                this.suggestions = [];
                                this.geoStatus = 'Location pinned on map.';
                            }
                        }"
                        x-init="$nextTick(() => initMap())"
                        @click.outside="showDropdown = false"
                    >
                        <div class="relative flex flex-col gap-1">
                            <div class="flex items-end gap-2">
                                <div class="flex-1">
                                    <flux:input
                                        x-model="searchQuery"
                                        wire:model="street"
                                        :label="__('Search or Enter Location')"
                                        placeholder="Search Dhanmondi, Gulshan, Banani..."
                                        required
                                        autocomplete="off"
                                        @input="onSearchInput()"
                                        @keydown.enter.prevent="searchLocations()"
                                        @focus="if (suggestions.length) showDropdown = true"
                                    />
                                </div>
                                <flux:button type="button" size="sm" @click="searchLocations()">
                                    {{ __('Search') }}
                                </flux:button>
                                <flux:button type="button" size="sm" variant="ghost" @click="locateMe()">
                                    {{ __('GPS') }}
                                </flux:button>
                            </div>

                            <div
                                x-show="showDropdown && suggestions.length > 0"
                                style="display: none;"
                                class="absolute top-full right-0 left-0 z-[1000] mt-1 max-h-52 overflow-y-auto rounded-lg border border-zinc-200 bg-white shadow-lg dark:border-zinc-700 dark:bg-zinc-900"
                            >
                                <template x-for="item in suggestions" :key="item.id">
                                    <button
                                        type="button"
                                        @click="selectSuggestion(item)"
                                        class="block w-full border-b border-zinc-100 px-3 py-2 text-left text-xs hover:bg-zinc-100 last:border-b-0 dark:border-zinc-800 dark:hover:bg-zinc-800"
                                        x-text="item.label"
                                    ></button>
                                </template>
                            </div>
                        </div>

                        <p x-show="geoStatus" x-text="geoStatus" class="text-xs text-zinc-500"></p>

                        <div wire:ignore x-ref="mapContainer" class="h-52 w-full rounded-lg border border-zinc-200 dark:border-zinc-700"></div>
                    </div>

                    <div class="flex justify-end">
                        <flux:button type="submit" size="sm" variant="primary">{{ __('Save Location') }}</flux:button>
                    </div>
                </form>
            @endif

            {{-- Service Catalog --}}
            <div class="flex flex-col gap-2">
                <flux:heading size="sm">{{ __('Available Services') }}</flux:heading>
                <div class="grid gap-2 sm:grid-cols-2">
                    @foreach ($this->services as $service)
                        <div class="flex items-center justify-between gap-2 rounded-lg border border-zinc-200 p-3 dark:border-zinc-700" wire:key="catalog-service-{{ $service->id }}">
                            <div class="min-w-0">
                                <div class="truncate text-sm font-medium">{{ $service->name }}</div>
                                <div class="text-xs text-zinc-500">{{ number_format((float) $service->base_price, 2) }}</div>
                            </div>
                            <flux:button size="xs" wire:click="addToCart({{ $service->id }})">
                                {{ __('+ Add') }}
                            </flux:button>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- Service Cart --}}
            <div class="flex flex-col gap-3 rounded-lg border border-zinc-200 bg-zinc-50 p-4 dark:border-zinc-700 dark:bg-zinc-800/60">
                <div class="flex items-center justify-between">
                    <flux:heading size="sm">{{ __('Your Service Cart') }}</flux:heading>
                    <flux:badge color="zinc">{{ collect($cart)->sum('quantity') }} {{ __('items') }}</flux:badge>
                </div>

                @forelse ($cart as $serviceId => $item)
                    <div class="flex items-center justify-between gap-2 border-b border-zinc-200 pb-2 last:border-b-0 last:pb-0 dark:border-zinc-700" wire:key="cart-item-{{ $serviceId }}">
                        <div class="min-w-0">
                            <div class="truncate text-sm font-medium">{{ $item['name'] }}</div>
                            <div class="text-xs text-zinc-500">
                                {{ number_format($item['unit_price'], 2) }} × {{ $item['quantity'] }} = {{ number_format($item['unit_price'] * $item['quantity'], 2) }}
                            </div>
                        </div>

                        <div class="flex items-center gap-1">
                            <flux:button size="xs" variant="ghost" wire:click="decrementCartItem({{ $serviceId }})">-</flux:button>
                            <span class="w-6 text-center text-xs font-medium">{{ $item['quantity'] }}</span>
                            <flux:button size="xs" variant="ghost" wire:click="incrementCartItem({{ $serviceId }})">+</flux:button>
                            <flux:button size="xs" variant="ghost" wire:click="removeFromCart({{ $serviceId }})">×</flux:button>
                        </div>
                    </div>
                @empty
                    <flux:text class="text-xs text-zinc-500">{{ __('Cart is empty. Click "+ Add" on any services above.') }}</flux:text>
                @endforelse

                @if (! empty($cart))
                    <div class="flex items-center justify-between border-t border-zinc-200 pt-2 text-sm font-medium dark:border-zinc-700">
                        <span>{{ __('Suggested Total') }}</span>
                        <span>{{ number_format($this->cartSuggestedTotal, 2) }}</span>
                    </div>
                @endif

                @error('cart')
                    <flux:text class="text-xs text-red-500">{{ $message }}</flux:text>
                @enderror
            </div>

            <form wire:submit="createBooking" class="flex flex-col gap-4">
                <flux:select wire:model="address_id" :label="__('Service Location')" required>
                    @forelse ($this->addresses as $address)
                        <flux:select.option value="{{ $address->id }}">
                            {{ $address->street }}
                        </flux:select.option>
                    @empty
                        <flux:select.option value="">{{ __('Please add a location above first') }}</flux:select.option>
                    @endforelse
                </flux:select>

                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input wire:model="scheduled_for" type="datetime-local" :label="__('Scheduled For')" required />
                    <flux:input wire:model="total_price" type="number" step="0.01" min="1" :label="__('Your Price Offer')" required />
                </div>

                <flux:textarea
                    wire:model="tasks_text"
                    :label="__('Extra Chore Notes / Checklist (optional, one per line)')"
                    rows="3"
                    placeholder="Mop living room floor&#10;Clean kitchen sink and stove"
                />

                <div class="flex flex-col items-end gap-2">
                    @if ($this->hasActiveBooking)
                        <flux:text class="text-xs text-amber-600 dark:text-amber-400">
                            {{ __('You already have an active request. Complete or cancel it before creating another.') }}
                        </flux:text>
                    @endif
                    @error('activeBooking')
                        <flux:text class="text-xs text-red-500">{{ $message }}</flux:text>
                    @enderror
                    <flux:button type="submit" variant="primary" :disabled="$this->addresses->isEmpty() || empty($cart) || $this->hasActiveBooking">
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
                                <flux:heading size="sm">
                                    @if ($booking->services->isNotEmpty())
                                        {{ $booking->services->map(fn ($s) => $s->name.' ×'.$s->pivot->quantity)->implode(', ') }}
                                    @else
                                        {{ $booking->service->name }}
                                    @endif
                                </flux:heading>
                                <flux:text class="text-xs">
                                    {{ $booking->address->street }}
                                </flux:text>
                                <flux:text class="text-xs">
                                    {{ __('Scheduled:') }} {{ $booking->scheduled_for->format('M d, Y h:i A') }}
                                </flux:text>
                            </div>

                            <div class="flex items-center gap-2">
                                <flux:badge color="zinc">{{ number_format((float) $booking->total_price, 2) }}</flux:badge>
                                <flux:badge color="{{ match ($booking->status) {
                                    'accepted', 'completed' => 'green',
                                    'counter_offered', 'pending_maid', 'in_progress', 'payment_pending' => 'amber',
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

                        @if ($booking->status === 'accepted' && $booking->start_otp)
                            <div class="rounded-md border border-emerald-200 bg-emerald-50 p-3 text-xs text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-200">
                                <div>{{ __('Share this Start OTP when the maid arrives at your location:') }}</div>
                                <div class="mt-1 font-mono text-base font-bold tracking-widest">{{ $booking->start_otp }}</div>
                            </div>
                        @elseif ($booking->status === 'in_progress' && $booking->completion_otp)
                            <div class="rounded-md border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200">
                                <div>{{ __('Work in progress. Share this Completion OTP once the maid finishes:') }}</div>
                                <div class="mt-1 font-mono text-base font-bold tracking-widest">{{ $booking->completion_otp }}</div>
                            </div>
                        @elseif ($booking->status === 'payment_pending')
                            <div class="flex flex-col gap-2 rounded-md border border-zinc-200 bg-zinc-50 p-3 dark:border-zinc-700 dark:bg-zinc-800/60">
                                <flux:text class="text-xs font-medium">
                                    {{ __('Work confirmed! Please complete payment of :amount:', ['amount' => number_format((float) $booking->total_price, 2)]) }}
                                </flux:text>
                                <div class="flex flex-wrap items-center gap-2">
                                    <flux:button size="sm" variant="primary" wire:click="payBooking({{ $booking->id }}, 'cash')">
                                        {{ __('Pay with Cash') }}
                                    </flux:button>
                                    <flux:button size="sm" wire:click="payBooking({{ $booking->id }}, 'online')">
                                        {{ __('Online Pay') }}
                                    </flux:button>
                                </div>
                            </div>
                        @elseif ($booking->status === 'completed' && $booking->payment)
                            <flux:text class="text-xs text-emerald-600 dark:text-emerald-400">
                                {{ __('Paid :amount via :method', [
                                    'amount' => number_format((float) $booking->payment->amount, 2),
                                    'method' => ucfirst($booking->payment->payment_method),
                                ]) }}
                            </flux:text>
                        @endif

                        @if ($booking->status === 'completed' && $booking->maid_id)
                            @if ($booking->review)
                                <div class="rounded-md border border-zinc-200 bg-zinc-50 p-3 text-xs dark:border-zinc-700 dark:bg-zinc-800/60">
                                    <div>
                                        <strong>{{ __('Your review:') }}</strong>
                                        <span class="text-amber-500">{{ str_repeat('★', $booking->review->rating) }}</span><span class="text-zinc-300 dark:text-zinc-600">{{ str_repeat('★', 5 - $booking->review->rating) }}</span>
                                    </div>
                                    @if ($booking->review->comment)
                                        <div class="mt-1 whitespace-pre-line text-zinc-600 dark:text-zinc-300">{{ $booking->review->comment }}</div>
                                    @endif
                                </div>
                            @else
                                <form wire:submit="submitReview({{ $booking->id }})" class="flex flex-col gap-2 rounded-md border border-zinc-200 bg-zinc-50 p-3 dark:border-zinc-700 dark:bg-zinc-800/60">
                                    <flux:text class="text-xs font-medium">{{ __('How did :name do? Leave a review:', ['name' => $booking->maid->user->full_name ?? $booking->maid->user->name]) }}</flux:text>
                                    <flux:select wire:model="reviewRatings.{{ $booking->id }}" size="sm" class="max-w-40">
                                        <flux:select.option value="">{{ __('Choose stars...') }}</flux:select.option>
                                        <flux:select.option value="5">★★★★★ (5)</flux:select.option>
                                        <flux:select.option value="4">★★★★ (4)</flux:select.option>
                                        <flux:select.option value="3">★★★ (3)</flux:select.option>
                                        <flux:select.option value="2">★★ (2)</flux:select.option>
                                        <flux:select.option value="1">★ (1)</flux:select.option>
                                    </flux:select>
                                    <flux:error name="reviewRatings.{{ $booking->id }}" />
                                    <flux:textarea wire:model="reviewComments.{{ $booking->id }}" rows="2" placeholder="{{ __('Optional comment...') }}" />
                                    <flux:error name="reviewComments.{{ $booking->id }}" />
                                    <div class="flex justify-end">
                                        <flux:button type="submit" size="sm" variant="primary">{{ __('Submit Review') }}</flux:button>
                                    </div>
                                </form>
                            @endif
                        @endif

                        @if ($booking->status === 'counter_offered')
                            <div class="flex flex-wrap items-center gap-2 border-t border-zinc-200 pt-3 dark:border-zinc-700">
                                <flux:button size="sm" variant="primary" wire:click="acceptCounterOffer({{ $booking->id }})">
                                    {{ __('Accept :price', ['price' => number_format((float) $booking->total_price, 2)]) }}
                                </flux:button>

                                <form wire:submit="counterBack({{ $booking->id }})" class="flex flex-col gap-1">
                                    <div class="flex items-center gap-2">
                                        <flux:input
                                            wire:model="counterPrices.{{ $booking->id }}"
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
                                    <flux:error name="counterPrices.{{ $booking->id }}" />
                                </form>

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

                        @if ($booking->maid_id && (in_array($booking->status, ['accepted', 'in_progress', 'payment_pending', 'completed'], true) || $booking->reports->isNotEmpty()))
                            <livewire:booking-report :booking-id="$booking->id" :key="'customer-report-'.$booking->id" />
                        @endif

                        @if ($booking->maid_id)
                            <livewire:booking-chat :booking-id="$booking->id" :key="'customer-chat-'.$booking->id" />
                        @endif
                    </div>
                @empty
                    <flux:text class="text-sm text-zinc-500">{{ __('No bookings yet. Add services to your cart and post an offer!') }}</flux:text>
                @endforelse
            </div>
        </div>
    </div>
</div>
