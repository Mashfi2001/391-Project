<?php

use App\Models\User;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('customers are redirected to the customer dashboard', function () {
    $customer = User::factory()->create(['role' => 'customer']);
    $this->actingAs($customer);

    $this->get(route('dashboard'))
        ->assertRedirect(route('customer.dashboard'));

    $this->get(route('customer.dashboard'))
        ->assertOk()
        ->assertSee('Customer Dashboard');
});

test('maids are redirected to the maid dashboard', function () {
    $maid = User::factory()->create(['role' => 'maid']);
    $maid->maidProfile()->create([
        'is_verified' => false,
        'background_check_status' => 'pending',
        'rating' => 0,
    ]);
    $this->actingAs($maid);

    $this->get(route('dashboard'))
        ->assertRedirect(route('maid.dashboard'));

    $this->get(route('maid.dashboard'))
        ->assertOk()
        ->assertSee('Maid Dashboard');
});

test('admins are redirected to the admin dashboard', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $this->actingAs($admin);

    $this->get(route('dashboard'))
        ->assertRedirect(route('admin.dashboard'));

    $this->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('Admin Dashboard');
});

test('users cannot access another role dashboard', function () {
    $customer = User::factory()->create(['role' => 'customer']);
    $this->actingAs($customer);

    $this->get(route('maid.dashboard'))->assertForbidden();
    $this->get(route('admin.dashboard'))->assertForbidden();
});
