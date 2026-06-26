<?php

use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Client;
use App\Models\ClientContact;
use App\Models\Quotation;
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
        'email' => 'quote@test.com',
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
});

it('can create a quotation with items', function () {
    $response = $this->actingAs($this->user)->postJson('/api/quotations', [
        'client_id' => $this->client->id,
        'valid_until' => now()->addDays(30)->format('Y-m-d'),
        'discount_percent' => 10,
        'notes' => 'Cotización de prueba',
        'items' => [
            [
                'asset_id' => $this->asset1->id,
                'starts_at' => '2026-09-01',
                'ends_at' => '2026-09-30',
            ],
            [
                'asset_id' => $this->asset2->id,
                'starts_at' => '2026-09-01',
                'ends_at' => '2026-09-30',
            ],
        ],
    ]);

    $response->assertCreated()
        ->assertJsonPath('status', 'draft')
        ->assertJsonPath('client.id', $this->client->id)
        ->assertJsonPath('currency', 'USD');

    expect($response->json('items'))->toHaveCount(2);
    expect($response->json('number'))->toStartWith('COT-');
    expect((float) $response->json('discount_percent'))->toBe(10.0);
    // subtotal = 1200 + 1500 = 2700, discount = 270, total = 2430
    expect((float) $response->json('subtotal'))->toBe(2700.0);
    expect((float) $response->json('total'))->toBe(2430.0);
});

it('validates required fields', function () {
    $response = $this->actingAs($this->user)->postJson('/api/quotations', []);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['client_id', 'items']);
});

it('can list quotations', function () {
    $this->actingAs($this->user)->postJson('/api/quotations', [
        'client_id' => $this->client->id,
        'items' => [
            ['asset_id' => $this->asset1->id, 'starts_at' => '2025-09-01', 'ends_at' => '2025-09-30'],
        ],
    ]);

    $response = $this->actingAs($this->user)->getJson('/api/quotations');

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(1);
    expect($response->json('data.0.items_count'))->toBe(1);
});

it('can show a quotation with items', function () {
    $createResponse = $this->actingAs($this->user)->postJson('/api/quotations', [
        'client_id' => $this->client->id,
        'items' => [
            ['asset_id' => $this->asset1->id, 'starts_at' => '2025-09-01', 'ends_at' => '2025-09-30'],
        ],
    ]);

    $id = $createResponse->json('id');
    $response = $this->actingAs($this->user)->getJson("/api/quotations/{$id}");

    $response->assertOk()
        ->assertJsonPath('id', $id)
        ->assertJsonPath('items.0.asset.id', $this->asset1->id);
});

it('can transition from draft to sent', function () {
    $createResponse = $this->actingAs($this->user)->postJson('/api/quotations', [
        'client_id' => $this->client->id,
        'items' => [
            ['asset_id' => $this->asset1->id, 'starts_at' => '2025-09-01', 'ends_at' => '2025-09-30'],
        ],
    ]);

    $id = $createResponse->json('id');
    $response = $this->actingAs($this->user)->putJson("/api/quotations/{$id}/transition", [
        'status' => 'sent',
    ]);

    $response->assertOk()
        ->assertJsonPath('status', 'sent');
});

it('can transition from sent to accepted', function () {
    $createResponse = $this->actingAs($this->user)->postJson('/api/quotations', [
        'client_id' => $this->client->id,
        'items' => [
            ['asset_id' => $this->asset1->id, 'starts_at' => '2025-09-01', 'ends_at' => '2025-09-30'],
        ],
    ]);

    $id = $createResponse->json('id');
    $this->actingAs($this->user)->putJson("/api/quotations/{$id}/transition", ['status' => 'sent']);
    $response = $this->actingAs($this->user)->putJson("/api/quotations/{$id}/transition", ['status' => 'accepted']);

    $response->assertOk()
        ->assertJsonPath('status', 'accepted');
});

it('rejects invalid transitions', function () {
    $createResponse = $this->actingAs($this->user)->postJson('/api/quotations', [
        'client_id' => $this->client->id,
        'items' => [
            ['asset_id' => $this->asset1->id, 'starts_at' => '2025-09-01', 'ends_at' => '2025-09-30'],
        ],
    ]);

    $id = $createResponse->json('id');
    // draft -> accepted is invalid (must go through sent)
    $response = $this->actingAs($this->user)->putJson("/api/quotations/{$id}/transition", [
        'status' => 'accepted',
    ]);

    $response->assertStatus(422);
});

it('can convert accepted quotation to reservations', function () {
    $createResponse = $this->actingAs($this->user)->postJson('/api/quotations', [
        'client_id' => $this->client->id,
        'items' => [
            ['asset_id' => $this->asset1->id, 'starts_at' => '2025-09-01', 'ends_at' => '2025-09-30'],
            ['asset_id' => $this->asset2->id, 'starts_at' => '2025-10-01', 'ends_at' => '2025-10-31'],
        ],
    ]);

    $id = $createResponse->json('id');
    $this->actingAs($this->user)->putJson("/api/quotations/{$id}/transition", ['status' => 'sent']);
    $this->actingAs($this->user)->putJson("/api/quotations/{$id}/transition", ['status' => 'accepted']);

    $response = $this->actingAs($this->user)->postJson("/api/quotations/{$id}/convert");

    $response->assertOk()
        ->assertJsonPath('quotation_status', 'converted')
        ->assertJsonPath('reservations_created', 2);

    expect(Reservation::count())->toBe(2);
    expect(Quotation::find($id)->status)->toBe('converted');
});

it('cannot convert non-accepted quotation', function () {
    $createResponse = $this->actingAs($this->user)->postJson('/api/quotations', [
        'client_id' => $this->client->id,
        'items' => [
            ['asset_id' => $this->asset1->id, 'starts_at' => '2025-09-01', 'ends_at' => '2025-09-30'],
        ],
    ]);

    $id = $createResponse->json('id');
    $response = $this->actingAs($this->user)->postJson("/api/quotations/{$id}/convert");

    $response->assertStatus(422)
        ->assertJsonPath('message', 'Solo se pueden convertir cotizaciones aceptadas.');
});

it('cannot convert when asset has conflicting reservation', function () {
    // Create a reservation that blocks the dates
    Reservation::create([
        'tenant_id' => $this->tenant->id,
        'asset_id' => $this->asset1->id,
        'client_id' => $this->client->id,
        'type' => 'reserved',
        'status' => 'confirmed',
        'starts_at' => '2025-09-01',
        'ends_at' => '2025-09-30',
    ]);

    $createResponse = $this->actingAs($this->user)->postJson('/api/quotations', [
        'client_id' => $this->client->id,
        'items' => [
            ['asset_id' => $this->asset1->id, 'starts_at' => '2025-09-15', 'ends_at' => '2025-10-15'],
        ],
    ]);

    $id = $createResponse->json('id');
    $this->actingAs($this->user)->putJson("/api/quotations/{$id}/transition", ['status' => 'sent']);
    $this->actingAs($this->user)->putJson("/api/quotations/{$id}/transition", ['status' => 'accepted']);

    $response = $this->actingAs($this->user)->postJson("/api/quotations/{$id}/convert");

    $response->assertStatus(422)
        ->assertJsonPath('message', 'No se puede convertir: algunos activos no están disponibles.');

    expect($response->json('conflicts'))->toHaveCount(1);
    expect(Reservation::count())->toBe(1); // only the original
});

it('generates sequential quotation numbers', function () {
    $this->actingAs($this->user)->postJson('/api/quotations', [
        'client_id' => $this->client->id,
        'items' => [
            ['asset_id' => $this->asset1->id, 'starts_at' => '2025-09-01', 'ends_at' => '2025-09-30'],
        ],
    ]);

    $second = $this->actingAs($this->user)->postJson('/api/quotations', [
        'client_id' => $this->client->id,
        'items' => [
            ['asset_id' => $this->asset2->id, 'starts_at' => '2025-10-01', 'ends_at' => '2025-10-31'],
        ],
    ]);

    $year = now()->format('Y');
    expect($second->json('number'))->toBe("COT-{$year}-0002");
});

it('can update a draft quotation and recalculates totals', function () {
    $createResponse = $this->actingAs($this->user)->postJson('/api/quotations', [
        'client_id' => $this->client->id,
        'discount_percent' => 0,
        'items' => [
            ['asset_id' => $this->asset1->id, 'starts_at' => '2026-09-01', 'ends_at' => '2026-09-30'],
        ],
    ]);
    $id = $createResponse->json('id');

    $response = $this->actingAs($this->user)->putJson("/api/quotations/{$id}", [
        'client_id' => $this->client->id,
        'discount_percent' => 10,
        'notes' => 'Actualizada',
        'items' => [
            ['asset_id' => $this->asset1->id, 'starts_at' => '2026-09-01', 'ends_at' => '2026-09-30'],
            ['asset_id' => $this->asset2->id, 'starts_at' => '2026-09-01', 'ends_at' => '2026-09-30'],
        ],
    ]);

    $response->assertOk()
        ->assertJsonPath('status', 'draft')
        ->assertJsonPath('notes', 'Actualizada');

    expect($response->json('items'))->toHaveCount(2);
    // subtotal = 1200 + 1500 = 2700, discount 10% = 270, total = 2430
    expect((float) $response->json('subtotal'))->toBe(2700.0);
    expect((float) $response->json('discount_percent'))->toBe(10.0);
    expect((float) $response->json('total'))->toBe(2430.0);
});

it('cannot update a non-draft quotation', function () {
    $createResponse = $this->actingAs($this->user)->postJson('/api/quotations', [
        'client_id' => $this->client->id,
        'items' => [
            ['asset_id' => $this->asset1->id, 'starts_at' => '2026-09-01', 'ends_at' => '2026-09-30'],
        ],
    ]);
    $id = $createResponse->json('id');
    $this->actingAs($this->user)->putJson("/api/quotations/{$id}/transition", ['status' => 'sent']);

    $response = $this->actingAs($this->user)->putJson("/api/quotations/{$id}", [
        'client_id' => $this->client->id,
        'items' => [
            ['asset_id' => $this->asset2->id, 'starts_at' => '2026-09-01', 'ends_at' => '2026-09-30'],
        ],
    ]);

    $response->assertStatus(422)
        ->assertJsonPath('message', 'Solo se pueden editar cotizaciones en estado borrador.');

    // Items must remain unchanged (still the original asset1, count 1).
    $quotation = Quotation::find($id);
    expect($quotation->items()->count())->toBe(1);
    expect($quotation->items()->first()->asset_id)->toBe($this->asset1->id);
});

it('validates required fields on update', function () {
    $createResponse = $this->actingAs($this->user)->postJson('/api/quotations', [
        'client_id' => $this->client->id,
        'items' => [
            ['asset_id' => $this->asset1->id, 'starts_at' => '2026-09-01', 'ends_at' => '2026-09-30'],
        ],
    ]);
    $id = $createResponse->json('id');

    $response = $this->actingAs($this->user)->putJson("/api/quotations/{$id}", []);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['client_id', 'items']);
});
