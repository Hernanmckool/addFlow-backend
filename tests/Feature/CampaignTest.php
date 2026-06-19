<?php

use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Campaign;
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
        'email' => 'campaign@test.com',
        'password' => bcrypt('password'),
        'role' => 'admin',
        'status' => 'active',
    ]);

    app()->instance('current_tenant_id', $this->tenant->id);

    $this->assetType = AssetType::create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Valla',
    ]);

    $this->asset1 = Asset::create([
        'tenant_id' => $this->tenant->id,
        'asset_type_id' => $this->assetType->id,
        'name' => 'Valla 1',
        'status' => 'active',
        'monthly_rate_amount' => 1200,
        'monthly_rate_currency' => 'USD',
    ]);

    $this->asset2 = Asset::create([
        'tenant_id' => $this->tenant->id,
        'asset_type_id' => $this->assetType->id,
        'name' => 'Valla 2',
        'status' => 'active',
        'monthly_rate_amount' => 1500,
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
        'name' => 'Contacto Test',
        'email' => 'contacto@test.com',
        'is_primary' => true,
    ]);

    $this->reservation1 = Reservation::create([
        'tenant_id' => $this->tenant->id,
        'asset_id' => $this->asset1->id,
        'client_id' => $this->client->id,
        'type' => 'reserved',
        'status' => 'confirmed',
        'starts_at' => '2026-09-01',
        'ends_at' => '2026-09-30',
        'total_amount' => 1200,
        'currency' => 'USD',
    ]);

    $this->reservation2 = Reservation::create([
        'tenant_id' => $this->tenant->id,
        'asset_id' => $this->asset2->id,
        'client_id' => $this->client->id,
        'type' => 'reserved',
        'status' => 'confirmed',
        'starts_at' => '2026-09-01',
        'ends_at' => '2026-09-30',
        'total_amount' => 1500,
        'currency' => 'USD',
    ]);
});

it('can create a campaign from confirmed reservations', function () {
    $response = $this->actingAs($this->user)->postJson('/api/campaigns', [
        'name' => 'Campaña Navidad 2026',
        'client_id' => $this->client->id,
        'starts_at' => '2026-09-01',
        'ends_at' => '2026-09-30',
        'notes' => 'Campaña de temporada',
        'reservation_ids' => [$this->reservation1->id, $this->reservation2->id],
    ]);

    $response->assertCreated()
        ->assertJsonPath('name', 'Campaña Navidad 2026')
        ->assertJsonPath('status', 'planning')
        ->assertJsonPath('client.id', $this->client->id);

    expect($response->json('campaign_assets'))->toHaveCount(2);
    expect(Campaign::count())->toBe(1);
});

it('validates required fields', function () {
    $response = $this->actingAs($this->user)->postJson('/api/campaigns', []);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['name', 'client_id', 'starts_at', 'ends_at', 'reservation_ids']);
});

it('rejects non-confirmed reservations', function () {
    $cancelledReservation = Reservation::create([
        'tenant_id' => $this->tenant->id,
        'asset_id' => $this->asset1->id,
        'client_id' => $this->client->id,
        'type' => 'reserved',
        'status' => 'cancelled',
        'starts_at' => '2026-10-01',
        'ends_at' => '2026-10-31',
    ]);

    $response = $this->actingAs($this->user)->postJson('/api/campaigns', [
        'name' => 'Campaña Test',
        'client_id' => $this->client->id,
        'starts_at' => '2026-10-01',
        'ends_at' => '2026-10-31',
        'reservation_ids' => [$cancelledReservation->id],
    ]);

    $response->assertStatus(422)
        ->assertJsonPath('message', 'Todas las reservas deben estar confirmadas.');
});

it('rejects reservations from different client', function () {
    $otherClient = Client::create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Otro Cliente',
        'tax_id' => 'J-22222222-0',
        'type' => 'direct',
        'status' => 'active',
    ]);

    $otherReservation = Reservation::create([
        'tenant_id' => $this->tenant->id,
        'asset_id' => $this->asset1->id,
        'client_id' => $otherClient->id,
        'type' => 'reserved',
        'status' => 'confirmed',
        'starts_at' => '2026-11-01',
        'ends_at' => '2026-11-30',
    ]);

    $response = $this->actingAs($this->user)->postJson('/api/campaigns', [
        'name' => 'Campaña Test',
        'client_id' => $this->client->id,
        'starts_at' => '2026-11-01',
        'ends_at' => '2026-11-30',
        'reservation_ids' => [$otherReservation->id],
    ]);

    $response->assertStatus(422)
        ->assertJsonPath('message', 'Todas las reservas deben pertenecer al mismo cliente seleccionado.');
});

it('can list campaigns', function () {
    $this->actingAs($this->user)->postJson('/api/campaigns', [
        'name' => 'Campaña Test',
        'client_id' => $this->client->id,
        'starts_at' => '2026-09-01',
        'ends_at' => '2026-09-30',
        'reservation_ids' => [$this->reservation1->id],
    ]);

    $response = $this->actingAs($this->user)->getJson('/api/campaigns');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(1);
    expect($response->json('data.0.campaign_assets_count'))->toBe(1);
});

it('can show a campaign with assets', function () {
    $createResponse = $this->actingAs($this->user)->postJson('/api/campaigns', [
        'name' => 'Campaña Detail',
        'client_id' => $this->client->id,
        'starts_at' => '2026-09-01',
        'ends_at' => '2026-09-30',
        'reservation_ids' => [$this->reservation1->id, $this->reservation2->id],
    ]);

    $id = $createResponse->json('id');
    $response = $this->actingAs($this->user)->getJson("/api/campaigns/{$id}");

    $response->assertOk()
        ->assertJsonPath('name', 'Campaña Detail')
        ->assertJsonPath('campaign_assets.0.asset.id', $this->asset1->id);

    expect($response->json('campaign_assets'))->toHaveCount(2);
});

it('can transition from planning to active', function () {
    $createResponse = $this->actingAs($this->user)->postJson('/api/campaigns', [
        'name' => 'Campaña Transition',
        'client_id' => $this->client->id,
        'starts_at' => '2026-09-01',
        'ends_at' => '2026-09-30',
        'reservation_ids' => [$this->reservation1->id],
    ]);

    $id = $createResponse->json('id');
    $response = $this->actingAs($this->user)->putJson("/api/campaigns/{$id}/transition", [
        'status' => 'active',
    ]);

    $response->assertOk()
        ->assertJsonPath('status', 'active');
});

it('can transition from active to finished', function () {
    $createResponse = $this->actingAs($this->user)->postJson('/api/campaigns', [
        'name' => 'Campaña Finish',
        'client_id' => $this->client->id,
        'starts_at' => '2026-09-01',
        'ends_at' => '2026-09-30',
        'reservation_ids' => [$this->reservation1->id],
    ]);

    $id = $createResponse->json('id');
    $this->actingAs($this->user)->putJson("/api/campaigns/{$id}/transition", ['status' => 'active']);
    $response = $this->actingAs($this->user)->putJson("/api/campaigns/{$id}/transition", ['status' => 'finished']);

    $response->assertOk()
        ->assertJsonPath('status', 'finished');
});

it('rejects invalid transitions', function () {
    $createResponse = $this->actingAs($this->user)->postJson('/api/campaigns', [
        'name' => 'Campaña Invalid',
        'client_id' => $this->client->id,
        'starts_at' => '2026-09-01',
        'ends_at' => '2026-09-30',
        'reservation_ids' => [$this->reservation1->id],
    ]);

    $id = $createResponse->json('id');
    // planning -> finished is invalid
    $response = $this->actingAs($this->user)->putJson("/api/campaigns/{$id}/transition", [
        'status' => 'finished',
    ]);

    $response->assertStatus(422);
});

it('includes campaign KPIs in dashboard', function () {
    $this->actingAs($this->user)->postJson('/api/campaigns', [
        'name' => 'Campaña KPI',
        'client_id' => $this->client->id,
        'starts_at' => '2026-09-01',
        'ends_at' => '2026-09-30',
        'reservation_ids' => [$this->reservation1->id],
    ]);

    $response = $this->actingAs($this->user)->getJson('/api/dashboard');

    $response->assertOk()
        ->assertJsonPath('total_campaigns', 1)
        ->assertJsonPath('planning_campaigns', 1)
        ->assertJsonPath('active_campaigns', 0);
});
