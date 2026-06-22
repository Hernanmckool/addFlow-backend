<?php

use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Campaign;
use App\Models\CampaignAsset;
use App\Models\Client;
use App\Models\ClientContact;
use App\Models\Reservation;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkOrder;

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
        'email' => 'wo@test.com',
        'password' => bcrypt('password'),
        'role' => 'admin',
        'status' => 'active',
    ]);

    $this->techUser = User::create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Técnico Campo',
        'email' => 'tech@test.com',
        'password' => bcrypt('password'),
        'role' => 'field_tech',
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
        'name' => 'Contacto',
        'email' => 'c@test.com',
        'is_primary' => true,
    ]);

    $reservation = Reservation::create([
        'tenant_id' => $this->tenant->id,
        'asset_id' => $this->asset->id,
        'client_id' => $this->client->id,
        'type' => 'reserved',
        'status' => 'confirmed',
        'starts_at' => '2026-09-01',
        'ends_at' => '2026-09-30',
    ]);

    $this->campaign = Campaign::create([
        'tenant_id' => $this->tenant->id,
        'client_id' => $this->client->id,
        'created_by' => $this->user->id,
        'name' => 'Campaña Test',
        'status' => 'planning',
        'starts_at' => '2026-09-01',
        'ends_at' => '2026-09-30',
    ]);

    $this->campaignAsset = CampaignAsset::create([
        'campaign_id' => $this->campaign->id,
        'asset_id' => $this->asset->id,
        'reservation_id' => $reservation->id,
        'starts_at' => '2026-09-01',
        'ends_at' => '2026-09-30',
    ]);
});

it('can create a work order', function () {
    $response = $this->actingAs($this->user)->postJson('/api/work-orders', [
        'campaign_id' => $this->campaign->id,
        'type' => 'instalacion',
        'scheduled_date' => '2026-08-28',
        'assigned_to' => $this->techUser->id,
        'description' => 'Instalar arte en valla',
        'campaign_asset_ids' => [$this->campaignAsset->id],
    ]);

    $response->assertCreated()
        ->assertJsonPath('type', 'instalacion')
        ->assertJsonPath('status', 'assigned')
        ->assertJsonPath('campaign.id', $this->campaign->id);

    expect($response->json('work_order_assets'))->toHaveCount(1);
});

it('creates with pending status when no assignee', function () {
    $response = $this->actingAs($this->user)->postJson('/api/work-orders', [
        'campaign_id' => $this->campaign->id,
        'type' => 'inspeccion',
        'scheduled_date' => '2026-09-15',
        'campaign_asset_ids' => [$this->campaignAsset->id],
    ]);

    $response->assertCreated()
        ->assertJsonPath('status', 'pending');
});

it('validates required fields', function () {
    $response = $this->actingAs($this->user)->postJson('/api/work-orders', []);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['campaign_id', 'type', 'scheduled_date', 'campaign_asset_ids']);
});

it('validates work order type', function () {
    $response = $this->actingAs($this->user)->postJson('/api/work-orders', [
        'campaign_id' => $this->campaign->id,
        'type' => 'invalid_type',
        'scheduled_date' => '2026-09-01',
        'campaign_asset_ids' => [$this->campaignAsset->id],
    ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['type']);
});

it('rejects work order for finished campaign', function () {
    $this->campaign->update(['status' => 'finished']);

    $response = $this->actingAs($this->user)->postJson('/api/work-orders', [
        'campaign_id' => $this->campaign->id,
        'type' => 'retiro',
        'scheduled_date' => '2026-10-01',
        'campaign_asset_ids' => [$this->campaignAsset->id],
    ]);

    $response->assertStatus(422)
        ->assertJsonPath('message', 'Solo se pueden crear OTs para campañas en planificación o activas.');
});

it('can list work orders', function () {
    $this->actingAs($this->user)->postJson('/api/work-orders', [
        'campaign_id' => $this->campaign->id,
        'type' => 'instalacion',
        'scheduled_date' => '2026-08-28',
        'campaign_asset_ids' => [$this->campaignAsset->id],
    ]);

    $response = $this->actingAs($this->user)->getJson('/api/work-orders');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(1);
    expect($response->json('data.0.work_order_assets_count'))->toBe(1);
});

it('can show work order detail', function () {
    $createResponse = $this->actingAs($this->user)->postJson('/api/work-orders', [
        'campaign_id' => $this->campaign->id,
        'type' => 'instalacion',
        'scheduled_date' => '2026-08-28',
        'assigned_to' => $this->techUser->id,
        'campaign_asset_ids' => [$this->campaignAsset->id],
    ]);

    $id = $createResponse->json('id');
    $response = $this->actingAs($this->user)->getJson("/api/work-orders/{$id}");

    $response->assertOk()
        ->assertJsonPath('type', 'instalacion')
        ->assertJsonPath('assigned_to.name', 'Técnico Campo');
});

it('can transition assigned to in_progress', function () {
    $createResponse = $this->actingAs($this->user)->postJson('/api/work-orders', [
        'campaign_id' => $this->campaign->id,
        'type' => 'instalacion',
        'scheduled_date' => '2026-08-28',
        'assigned_to' => $this->techUser->id,
        'campaign_asset_ids' => [$this->campaignAsset->id],
    ]);

    $id = $createResponse->json('id');
    $response = $this->actingAs($this->user)->putJson("/api/work-orders/{$id}/transition", [
        'status' => 'in_progress',
    ]);

    $response->assertOk()
        ->assertJsonPath('status', 'in_progress');
});

it('can transition in_progress to completed', function () {
    $createResponse = $this->actingAs($this->user)->postJson('/api/work-orders', [
        'campaign_id' => $this->campaign->id,
        'type' => 'instalacion',
        'scheduled_date' => '2026-08-28',
        'assigned_to' => $this->techUser->id,
        'campaign_asset_ids' => [$this->campaignAsset->id],
    ]);

    $id = $createResponse->json('id');
    $this->actingAs($this->user)->putJson("/api/work-orders/{$id}/transition", ['status' => 'in_progress']);
    $response = $this->actingAs($this->user)->putJson("/api/work-orders/{$id}/transition", ['status' => 'completed']);

    $response->assertOk()
        ->assertJsonPath('status', 'completed');

    expect($response->json('completed_date'))->not->toBeNull();
});

it('rejects invalid transitions', function () {
    $createResponse = $this->actingAs($this->user)->postJson('/api/work-orders', [
        'campaign_id' => $this->campaign->id,
        'type' => 'instalacion',
        'scheduled_date' => '2026-08-28',
        'campaign_asset_ids' => [$this->campaignAsset->id],
    ]);

    $id = $createResponse->json('id');
    // pending -> completed is invalid
    $response = $this->actingAs($this->user)->putJson("/api/work-orders/{$id}/transition", [
        'status' => 'completed',
    ]);

    $response->assertStatus(422);
});

it('includes work order KPIs in dashboard', function () {
    $this->actingAs($this->user)->postJson('/api/work-orders', [
        'campaign_id' => $this->campaign->id,
        'type' => 'instalacion',
        'scheduled_date' => '2026-08-28',
        'campaign_asset_ids' => [$this->campaignAsset->id],
    ]);

    $response = $this->actingAs($this->user)->getJson('/api/dashboard');

    $response->assertOk()
        ->assertJsonPath('pending_work_orders', 1)
        ->assertJsonPath('completed_work_orders', 0);
});
