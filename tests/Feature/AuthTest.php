<?php

use App\Models\Tenant;
use App\Models\User;

beforeEach(function () {
    $this->tenant = Tenant::create([
        'name' => 'Test Company',
        'tax_id' => 'J-99999999-0',
        'country' => 'VEN',
        'currency' => 'USD',
        'timezone' => 'America/Caracas',
        'locale' => 'es',
        'status' => 'active',
    ]);

    $this->user = User::create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Test Admin',
        'email' => 'test@test.com',
        'password' => 'password',
        'role' => 'admin',
        'status' => 'active',
    ]);
});

it('can login with valid credentials', function () {
    $response = $this->postJson('/api/login', [
        'email' => 'test@test.com',
        'password' => 'password',
    ]);

    $response->assertOk()
        ->assertJsonPath('user.email', 'test@test.com')
        ->assertJsonPath('user.role', 'admin');
});

it('rejects invalid credentials', function () {
    $response = $this->postJson('/api/login', [
        'email' => 'test@test.com',
        'password' => 'wrong-password',
    ]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors('email');
});

it('can get authenticated user info', function () {
    $response = $this->actingAs($this->user)->getJson('/api/user');

    $response->assertOk()
        ->assertJsonPath('user.email', 'test@test.com');
});

it('returns 401 for unauthenticated requests', function () {
    $response = $this->getJson('/api/user');

    $response->assertUnauthorized();
});
