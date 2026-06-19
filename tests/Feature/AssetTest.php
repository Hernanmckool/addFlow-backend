<?php

use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Zone;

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
        'password' => bcrypt('password'),
        'role' => 'admin',
        'status' => 'active',
    ]);

    app()->instance('current_tenant_id', $this->tenant->id);

    $this->assetType = AssetType::create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Valla',
    ]);

    $this->zone = Zone::create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Zona Norte',
    ]);
});

it('can list assets', function () {
    Asset::create([
        'tenant_id' => $this->tenant->id,
        'asset_type_id' => $this->assetType->id,
        'name' => 'Test Asset',
        'status' => 'active',
    ]);

    $response = $this->actingAs($this->user)->getJson('/api/assets');

    $response->assertOk()
        ->assertJsonPath('data.0.name', 'Test Asset');
});

it('can create an asset', function () {
    $response = $this->actingAs($this->user)->postJson('/api/assets', [
        'name' => 'New Asset',
        'asset_type_id' => $this->assetType->id,
        'zone_id' => $this->zone->id,
        'address' => 'Av. Principal',
        'monthly_rate_amount' => 1500,
        'monthly_rate_currency' => 'USD',
    ]);

    $response->assertCreated()
        ->assertJsonPath('name', 'New Asset')
        ->assertJsonPath('status', 'draft');
});

it('cannot delete a non-draft asset', function () {
    $asset = Asset::create([
        'tenant_id' => $this->tenant->id,
        'asset_type_id' => $this->assetType->id,
        'name' => 'Active Asset',
        'status' => 'active',
    ]);

    $response = $this->actingAs($this->user)->deleteJson("/api/assets/{$asset->id}");

    $response->assertStatus(422);
});

it('validates state transitions', function () {
    $asset = Asset::create([
        'tenant_id' => $this->tenant->id,
        'asset_type_id' => $this->assetType->id,
        'name' => 'Draft Asset',
        'status' => 'draft',
    ]);

    // Draft -> occupied is invalid
    $response = $this->actingAs($this->user)->putJson("/api/assets/{$asset->id}", [
        'status' => 'occupied',
    ]);

    $response->assertStatus(422);
});

it('isolates data between tenants', function () {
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

    Asset::withoutGlobalScopes()->create([
        'tenant_id' => $otherTenant->id,
        'asset_type_id' => $otherType->id,
        'name' => 'Other Tenant Asset',
        'status' => 'active',
    ]);

    $response = $this->actingAs($this->user)->getJson('/api/assets');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(0);
});
