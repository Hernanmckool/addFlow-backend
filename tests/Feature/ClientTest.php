<?php

use App\Models\Client;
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

    app()->instance('current_tenant_id', $this->tenant->id);
});

it('can create a client with contact', function () {
    $response = $this->actingAs($this->user)->postJson('/api/clients', [
        'name' => 'MediaPlus',
        'type' => 'agency',
        'contact_name' => 'Juan Rodríguez',
        'contact_email' => 'juan@mediaplus.com',
        'contact_phone' => '+58 412-555-0101',
    ]);

    $response->assertCreated()
        ->assertJsonPath('name', 'MediaPlus')
        ->assertJsonPath('type', 'agency')
        ->assertJsonPath('status', 'prospect')
        ->assertJsonCount(1, 'contacts');
});

it('can list clients', function () {
    Client::create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Test Client',
        'type' => 'direct',
        'status' => 'active',
    ]);

    $response = $this->actingAs($this->user)->getJson('/api/clients');

    $response->assertOk()
        ->assertJsonPath('data.0.name', 'Test Client');
});

it('can update a client', function () {
    $client = Client::create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Old Name',
        'type' => 'direct',
        'status' => 'prospect',
    ]);

    $response = $this->actingAs($this->user)->putJson("/api/clients/{$client->id}", [
        'name' => 'New Name',
        'status' => 'active',
    ]);

    $response->assertOk()
        ->assertJsonPath('name', 'New Name')
        ->assertJsonPath('status', 'active');
});

it('isolates clients between tenants', function () {
    $otherTenant = Tenant::create([
        'name' => 'Other',
        'tax_id' => 'J-88888888-0',
        'country' => 'VEN',
        'currency' => 'USD',
        'timezone' => 'America/Caracas',
        'locale' => 'es',
        'status' => 'active',
    ]);

    Client::withoutGlobalScopes()->create([
        'tenant_id' => $otherTenant->id,
        'name' => 'Secret Client',
        'type' => 'direct',
        'status' => 'active',
    ]);

    $response = $this->actingAs($this->user)->getJson('/api/clients');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(0);
});

it('requires contact when creating client', function () {
    $response = $this->actingAs($this->user)->postJson('/api/clients', [
        'name' => 'No Contact Client',
        'type' => 'direct',
    ]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors('contact_name');
});
