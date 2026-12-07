<?php

use App\Models\Booking;
use App\Models\Service;
use App\Models\User;
use Livewire\Livewire;

test('customer can save an address and post a service offer with tasks', function () {
    $customer = User::factory()->create(['role' => 'customer']);
    $service = Service::create([
        'name' => 'Floor Cleaning',
        'description' => 'Sweep and mop',
        'base_price' => 500,
    ]);

    $this->actingAs($customer);

    Livewire::test('pages::customer.dashboard')
        ->set('street', 'House 12, Road 5')
        ->set('city', 'Dhaka')
        ->set('zip_code', '1205')
        ->call('saveAddress')
        ->assertHasNoErrors()
        ->set('service_id', $service->id)
        ->set('scheduled_for', now()->addDay()->format('Y-m-d\TH:i'))
        ->set('total_price', '450')
        ->set('tasks_text', "Mop living room\nClean hallway")
        ->call('createBooking')
        ->assertHasNoErrors();

    $booking = Booking::where('customer_id', $customer->id)->firstOrFail();

    expect((float) $booking->total_price)->toBe(450.0)
        ->and($booking->status)->toBe('pending')
        ->and($booking->maid_id)->toBeNull()
        ->and($booking->tasks)->toHaveCount(2);
});

test('maid sees area without street until offer is accepted and can haggle', function () {
    $customer = User::factory()->create([
        'role' => 'customer',
        'full_name' => 'Alice Customer',
        'phone' => '01711111111',
    ]);
    $address = $customer->addresses()->create([
        'street' => 'Secret Street 99',
        'city' => 'Dhaka',
        'zip_code' => '1205',
    ]);
    $service = Service::create([
        'name' => 'Kitchen Cleaning',
        'description' => 'Deep kitchen clean',
        'base_price' => 650,
    ]);
    $booking = $customer->bookings()->create([
        'service_id' => $service->id,
        'address_id' => $address->id,
        'scheduled_for' => now()->addDay(),
        'status' => 'pending',
        'total_price' => 500,
    ]);

    $maid = User::factory()->create(['role' => 'maid', 'full_name' => 'Bob Maid']);
    $maidProfile = $maid->maidProfile()->create([
        'is_verified' => true,
        'background_check_status' => 'approved',
        'rating' => 4.8,
    ]);

    // Maid sees city/zip, not secret street
    $this->actingAs($maid);
    Livewire::test('pages::maid.dashboard')
        ->assertSee('Dhaka (1205)')
        ->assertDontSee('Secret Street 99')
        ->set("counterPrices.{$booking->id}", '600')
        ->call('counterOffer', $booking->id)
        ->assertHasNoErrors();

    $booking->refresh();
    expect($booking->status)->toBe('counter_offered')
        ->and((float) $booking->total_price)->toBe(600.0)
        ->and($booking->maid_id)->toBe($maidProfile->id);

    // Customer accepts counter-offer
    $this->actingAs($customer);
    Livewire::test('pages::customer.dashboard')
        ->call('acceptCounterOffer', $booking->id)
        ->assertHasNoErrors();

    expect($booking->refresh()->status)->toBe('accepted');

    // Maid now sees full street address and customer phone
    $this->actingAs($maid);
    Livewire::test('pages::maid.dashboard')
        ->assertSee('Secret Street 99')
        ->assertSee('01711111111');
});
