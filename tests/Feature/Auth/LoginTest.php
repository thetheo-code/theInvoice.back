<?php

use App\Models\User;

it('issues a token for valid credentials', function () {
    $user = User::factory()->create(['password' => 'secret-pass']);

    $this->postJson(route('login'), [
        'email' => $user->email,
        'password' => 'secret-pass',
        'device_name' => 'phpunit',
    ])
        ->assertOk()
        ->assertJsonStructure(['token', 'user' => ['id', 'name', 'email']]);

    expect($user->tokens()->count())->toBe(1);
});

it('rejects invalid credentials', function () {
    $user = User::factory()->create();

    $this->postJson(route('login'), [
        'email' => $user->email,
        'password' => 'wrong',
        'device_name' => 'phpunit',
    ])->assertUnprocessable()->assertJsonValidationErrors('email');
});

it('requires all fields', function () {
    $this->postJson(route('login'))->assertJsonValidationErrors(['email', 'password', 'device_name']);
});

it('revokes the current token on logout', function () {
    $user = User::factory()->create();
    $token = $user->createToken('phpunit')->plainTextToken;

    $this->withToken($token)->postJson(route('logout'))->assertNoContent();

    expect($user->tokens()->count())->toBe(0);
});
