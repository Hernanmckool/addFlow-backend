<?php

use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Client;
use App\Models\ClientContact;
use App\Models\Reservation;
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
        'email' => 'reserv@test.com',
        'password' => bcrypt('password'),
        'role' => 'admin',
        'status' => 'active',
    ]);

    app()->instance('current_tenant_id', $this->tenant->id);

    $this->assetType = AssetType::create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Valla',
    ]);

    $this->asset = Asset::create([
        'tenant_id' => $this->tenant->id,
        'asset_type_id' => $this->assetType->id,
        'name' => 'Valla Test',
        'status' => 'active',
        'monthly_rate_amount' => 1200,
        'monthly_rate_currency' => 'USD',
    ]);

    $this->client = Client::create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Cliente Test',
        'tax_id' => 'J-11111111-0',
        'type' => 'direct',
        'status' => 'active',
    ]);

    ClientContact::create([
        'client_id' => $this->client->id,
        'tenant_id' => $this->tenant->id,
        'name' => 'Contacto Test',
        'email' => 'contacto@test.com',
        'is_primary' => true,
    ]);
});

it('can create a reservation successfully', function () {
    $response = $this->actingAs($this->user)->postJson('/api/reservations', [
        'asset_id' => $this->asset->id,
        'client_id' => $this->client->id,
        'starts_at' => '2025-09-01',
        'ends_at' => '2025-09-30',
        'notes' => 'Campaña test',
    ]);

    $response->assertCreated()
        ->assertJsonPath('type', 'reserved')
        ->assertJsonPath('status', 'confirmed')
        ->assertJsonPath('asset.id', $this->asset->id)
        ->assertJsonPath('client.id', $this->client->id)
        ->assertJsonPath('currency', 'USD');

    expect($response->json('total_amount'))->not->toBeNull();
    expect(Reservation::count())->toBe(1);
});

it('calculates total amount based on monthly rate and days', function () {
    $response = $this->actingAs($this->user)->postJson('/api/reservations', [
        'asset_id' => $this->asset->id,
        'client_id' => $this->client->id,
        'starts_at' => '2025-09-01',
        'ends_at' => '2025-09-30',
    ]);

    $response->assertCreated();
    // 30 days / 30 = 1 month, so total = 1200
    $total = (float) $response->json('total_amount');
    expect($total)->toBe(1200.0);
});

it('rejects reservation when asset has overlapping reservation', function () {
    // Create existing reservation
    Reservation::create([
        'tenant_id' => $this->tenant->id,
        'asset_id' => $this->asset->id,
        'client_id' => $this->client->id,
        'type' => 'reserved',
        'status' => 'confirmed',
        'starts_at' => '2025-09-01',
        'ends_at' => '2025-09-30',
    ]);

    // Try to reserve overlapping dates
    $response = $this->actingAs($this->user)->postJson('/api/reservations', [
        'asset_id' => $this->asset->id,
        'client_id' => $this->client->id,
        'starts_at' => '2025-09-15',
        'ends_at' => '2025-10-15',
    ]);

    $response->assertStatus(422)
        ->assertJsonPath('message', 'El activo no está disponible para el rango seleccionado.');

    expect(Reservation::count())->toBe(1);
});

it('rejects reservation when asset is not active', function () {
    $draftAsset = Asset::create([
        'tenant_id' => $this->tenant->id,
        'asset_type_id' => $this->assetType->id,
        'name' => 'Draft Asset',
        'status' => 'draft',
    ]);

    $response = $this->actingAs($this->user)->postJson('/api/reservations', [
        'asset_id' => $draftAsset->id,
        'client_id' => $this->client->id,
        'starts_at' => '2025-09-01',
        'ends_at' => '2025-09-30',
    ]);

    $response->assertStatus(422)
        ->assertJsonPath('message', 'El activo no está disponible para reservas.');
});

it('validates required fields', function () {
    $response = $this->actingAs($this->user)->postJson('/api/reservations', []);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['asset_id', 'client_id', 'starts_at', 'ends_at']);
});

it('validates end_date after or equal to start_date', function () {
    $response = $this->actingAs($this->user)->postJson('/api/reservations', [
        'asset_id' => $this->asset->id,
        'client_id' => $this->client->id,
        'starts_at' => '2025-09-30',
        'ends_at' => '2025-09-01',
    ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['ends_at']);
});

it('can list reservations', function () {
    Reservation::create([
        'tenant_id' => $this->tenant->id,
        'asset_id' => $this->asset->id,
        'client_id' => $this->client->id,
        'type' => 'reserved',
        'status' => 'confirmed',
        'starts_at' => '2025-09-01',
        'ends_at' => '2025-09-30',
        'total_amount' => 1200,
        'currency' => 'USD',
    ]);

    $response = $this->actingAs($this->user)->getJson('/api/reservations');

    $response->assertOk()
        ->assertJsonPath('data.0.type', 'reserved')
        ->assertJsonPath('data.0.status', 'confirmed')
        ->assertJsonPath('data.0.asset.id', $this->asset->id)
        ->assertJsonPath('data.0.client.id', $this->client->id);
});

it('isolates reservations between tenants', function () {
    $otherTenant = Tenant::create([
        'name' => 'Other Company',
        'tax_id' => 'J-88888888-0',
        'country' => 'VEN',
        'currency' => 'USD',
        'timezone' => 'America/Caracas',
        'locale' => 'es',
        'status' => 'active',
    ]);

    $otherType = AssetType::withoutGlobalScopes()->create([
        'tenant_id' => $otherTenant->id,
        'name' => 'Other Type',
    ]);

    $otherAsset = Asset::withoutGlobalScopes()->create([
        'tenant_id' => $otherTenant->id,
        'asset_type_id' => $otherType->id,
        'name' => 'Other Asset',
        'status' => 'active',
    ]);

    $otherClient = Client::withoutGlobalScopes()->create([
        'tenant_id' => $otherTenant->id,
        'name' => 'Other Client',
        'tax_id' => 'J-77777777-0',
        'type' => 'direct',
        'status' => 'active',
    ]);

    Reservation::withoutGlobalScopes()->create([
        'tenant_id' => $otherTenant->id,
        'asset_id' => $otherAsset->id,
        'client_id' => $otherClient->id,
        'type' => 'reserved',
        'status' => 'confirmed',
        'starts_at' => '2025-09-01',
        'ends_at' => '2025-09-30',
    ]);

    $response = $this->actingAs($this->user)->getJson('/api/reservations');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(0);
});

it('confirms reservation impacts availability check', function () {
    // Create reservation
    $this->actingAs($this->user)->postJson('/api/reservations', [
        'asset_id' => $this->asset->id,
        'client_id' => $this->client->id,
        'starts_at' => '2025-09-01',
        'ends_at' => '2025-09-30',
    ])->assertCreated();

    // Check availability - should be unavailable
    $response = $this->actingAs($this->user)
        ->getJson("/api/assets/{$this->asset->id}/availability?start_date=2025-09-15&end_date=2025-09-20");

    $response->assertOk()
        ->assertJson(['available' => false]);

    expect($response->json('conflicts'))->toHaveCount(1);
});

it('includes reservation KPIs in dashboard', function () {
    Reservation::create([
        'tenant_id' => $this->tenant->id,
        'asset_id' => $this->asset->id,
        'client_id' => $this->client->id,
        'type' => 'reserved',
        'status' => 'confirmed',
        'starts_at' => now()->subDays(5)->format('Y-m-d'),
        'ends_at' => now()->addDays(25)->format('Y-m-d'),
        'total_amount' => 1200,
        'currency' => 'USD',
    ]);

    $response = $this->actingAs($this->user)->getJson('/api/dashboard');

    $response->assertOk()
        ->assertJsonPath('total_reservations', 1)
        ->assertJsonPath('active_reservations', 1);

    expect((float) $response->json('reserved_revenue'))->toBe(1200.0);
});
