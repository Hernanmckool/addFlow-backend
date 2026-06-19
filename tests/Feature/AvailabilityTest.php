<?php

use App\Models\Asset;
use App\Models\AssetType;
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
        'email' => 'avail@test.com',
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
        'name' => 'Valla Norte 01',
        'status' => 'active',
    ]);
});

it('returns available when no reservations exist', function () {
    $response = $this->actingAs($this->user)
        ->getJson("/api/assets/{$this->asset->id}/availability?start_date=2025-08-01&end_date=2025-08-31");

    $response->assertOk()
        ->assertJson([
            'available' => true,
            'asset_status' => 'active',
            'conflicts' => [],
            'checked_range' => [
                'start_date' => '2025-08-01',
                'end_date' => '2025-08-31',
            ],
        ]);
});

it('returns unavailable when a reservation overlaps fully', function () {
    Reservation::create([
        'tenant_id' => $this->tenant->id,
        'asset_id' => $this->asset->id,
        'type' => 'reserved',
        'starts_at' => '2025-08-01',
        'ends_at' => '2025-08-31',
    ]);

    $response = $this->actingAs($this->user)
        ->getJson("/api/assets/{$this->asset->id}/availability?start_date=2025-08-10&end_date=2025-08-20");

    $response->assertOk()
        ->assertJson([
            'available' => false,
            'asset_status' => 'active',
        ]);

    expect($response->json('conflicts'))->toHaveCount(1);
    expect($response->json('conflicts.0.type'))->toBe('reserved');
});

it('returns unavailable when a reservation overlaps partially at the start', function () {
    Reservation::create([
        'tenant_id' => $this->tenant->id,
        'asset_id' => $this->asset->id,
        'type' => 'occupied',
        'starts_at' => '2025-07-20',
        'ends_at' => '2025-08-05',
    ]);

    $response = $this->actingAs($this->user)
        ->getJson("/api/assets/{$this->asset->id}/availability?start_date=2025-08-01&end_date=2025-08-31");

    $response->assertOk()
        ->assertJson(['available' => false]);

    expect($response->json('conflicts'))->toHaveCount(1);
});

it('returns unavailable when a reservation overlaps partially at the end', function () {
    Reservation::create([
        'tenant_id' => $this->tenant->id,
        'asset_id' => $this->asset->id,
        'type' => 'maintenance',
        'starts_at' => '2025-08-25',
        'ends_at' => '2025-09-10',
    ]);

    $response = $this->actingAs($this->user)
        ->getJson("/api/assets/{$this->asset->id}/availability?start_date=2025-08-01&end_date=2025-08-31");

    $response->assertOk()
        ->assertJson(['available' => false]);

    expect($response->json('conflicts'))->toHaveCount(1);
    expect($response->json('conflicts.0.type'))->toBe('maintenance');
});

it('returns available when reservations do not overlap', function () {
    Reservation::create([
        'tenant_id' => $this->tenant->id,
        'asset_id' => $this->asset->id,
        'type' => 'reserved',
        'starts_at' => '2025-07-01',
        'ends_at' => '2025-07-31',
    ]);

    $response = $this->actingAs($this->user)
        ->getJson("/api/assets/{$this->asset->id}/availability?start_date=2025-08-01&end_date=2025-08-31");

    $response->assertOk()
        ->assertJson(['available' => true, 'conflicts' => []]);
});

it('returns unavailable when asset is not in active status', function () {
    $draftAsset = Asset::create([
        'tenant_id' => $this->tenant->id,
        'asset_type_id' => $this->assetType->id,
        'name' => 'Draft Asset',
        'status' => 'draft',
    ]);

    $response = $this->actingAs($this->user)
        ->getJson("/api/assets/{$draftAsset->id}/availability?start_date=2025-08-01&end_date=2025-08-31");

    $response->assertOk()
        ->assertJson([
            'available' => false,
            'asset_status' => 'draft',
            'reason' => 'Asset is not in active status.',
        ]);
});

it('returns unavailable when asset is in maintenance status', function () {
    $maintenanceAsset = Asset::create([
        'tenant_id' => $this->tenant->id,
        'asset_type_id' => $this->assetType->id,
        'name' => 'Maintenance Asset',
        'status' => 'maintenance',
    ]);

    $response = $this->actingAs($this->user)
        ->getJson("/api/assets/{$maintenanceAsset->id}/availability?start_date=2025-08-01&end_date=2025-08-31");

    $response->assertOk()
        ->assertJson([
            'available' => false,
            'asset_status' => 'maintenance',
        ]);
});

it('validates required parameters', function () {
    $response = $this->actingAs($this->user)
        ->getJson("/api/assets/{$this->asset->id}/availability");

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['start_date', 'end_date']);
});

it('validates end_date is after or equal to start_date', function () {
    $response = $this->actingAs($this->user)
        ->getJson("/api/assets/{$this->asset->id}/availability?start_date=2025-08-31&end_date=2025-08-01");

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['end_date']);
});

it('validates date format', function () {
    $response = $this->actingAs($this->user)
        ->getJson("/api/assets/{$this->asset->id}/availability?start_date=01-08-2025&end_date=31-08-2025");

    $response->assertStatus(422);
});

it('does not consider reservations from another tenant', function () {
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
        'name' => 'Other Tenant Asset',
        'status' => 'active',
    ]);

    // Create reservation in OTHER tenant for same dates
    Reservation::withoutGlobalScopes()->create([
        'tenant_id' => $otherTenant->id,
        'asset_id' => $otherAsset->id,
        'type' => 'reserved',
        'starts_at' => '2025-08-01',
        'ends_at' => '2025-08-31',
    ]);

    // Our asset should still be available
    $response = $this->actingAs($this->user)
        ->getJson("/api/assets/{$this->asset->id}/availability?start_date=2025-08-01&end_date=2025-08-31");

    $response->assertOk()
        ->assertJson(['available' => true]);
});

it('detects multiple conflicting reservations', function () {
    Reservation::create([
        'tenant_id' => $this->tenant->id,
        'asset_id' => $this->asset->id,
        'type' => 'reserved',
        'starts_at' => '2025-08-05',
        'ends_at' => '2025-08-10',
    ]);

    Reservation::create([
        'tenant_id' => $this->tenant->id,
        'asset_id' => $this->asset->id,
        'type' => 'blocked',
        'starts_at' => '2025-08-20',
        'ends_at' => '2025-08-25',
    ]);

    $response = $this->actingAs($this->user)
        ->getJson("/api/assets/{$this->asset->id}/availability?start_date=2025-08-01&end_date=2025-08-31");

    $response->assertOk()
        ->assertJson(['available' => false]);

    expect($response->json('conflicts'))->toHaveCount(2);
});
