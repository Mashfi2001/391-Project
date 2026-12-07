<?php

use App\Models\User;
use Laravel\Fortify\Features;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::registration());
});

test('registration screen can be rendered', function () {
    $response = $this->get(route('register'));

    $response->assertOk();
});

test('new customers can register', function () {
    $response = $this->post(route('register.store'), [
        'name' => 'John Doe',
        'email' => 'test@example.com',
        'phone' => '01700000000',
        'role' => 'customer',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertSessionHasNoErrors()
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticated();

    $user = User::where('email', 'test@example.com')->firstOrFail();
    expect($user->full_name)->toBe('John Doe')
        ->and($user->phone)->toBe('01700000000')
        ->and($user->role)->toBe('customer')
        ->and($user->maidProfile)->toBeNull();
});

test('new maids can register and get a maid profile', function () {
    $response = $this->post(route('register.store'), [
        'name' => 'Jane Smith',
        'email' => 'maid@example.com',
        'phone' => '01800000000',
        'role' => 'maid',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertSessionHasNoErrors()
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticated();

    $user = User::where('email', 'maid@example.com')->firstOrFail();
    expect($user->full_name)->toBe('Jane Smith')
        ->and($user->phone)->toBe('01800000000')
        ->and($user->role)->toBe('maid')
        ->and($user->maidProfile)->not->toBeNull()
        ->and($user->maidProfile->is_verified)->toBeFalse()
        ->and($user->maidProfile->background_check_status)->toBe('pending');
});

test('users cannot register with an invalid role', function () {
    $response = $this->post(route('register.store'), [
        'name' => 'Bad Actor',
        'email' => 'admin@example.com',
        'phone' => '01900000000',
        'role' => 'admin',
        'password' => 'password',
        'password_confirmation' => 'password',
    ]);

    $response->assertSessionHasErrors('role');
    $this->assertGuest();
});
