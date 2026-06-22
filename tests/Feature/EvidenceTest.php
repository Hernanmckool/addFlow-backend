<?php

use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Campaign;
use App\Models\CampaignAsset;
use App\Models\Client;
use App\Models\ClientContact;
use App\Models\Evidence;
use App\Models\Reservation;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderAsset;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('s3');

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
        'email' => 'evidence@test.com',
        'password' => bcrypt('password'),
        'role' => 'admin',
        'status' => 'active',
    ]);

    app()->instance('current_tenant_id', $this->tenant->id);

    $assetType = AssetType::create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Valla',
    ]);

    $this->asset = Asset::create([
        'tenant_id' => $this->tenant->id,
        'asset_type_id' => $assetType->id,
        'name' => 'Valla Test',
        'status' => 'active',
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

    $campaign = Campaign::create([
        'tenant_id' => $this->tenant->id,
        'client_id' => $this->client->id,
        'created_by' => $this->user->id,
        'name' => 'Campaña Test',
        'status' => 'active',
        'starts_at' => '2026-09-01',
        'ends_at' => '2026-09-30',
    ]);

    $this->campaignAsset = CampaignAsset::create([
        'campaign_id' => $campaign->id,
        'asset_id' => $this->asset->id,
        'reservation_id' => $reservation->id,
        'starts_at' => '2026-09-01',
        'ends_at' => '2026-09-30',
    ]);

    $this->workOrder = WorkOrder::create([
        'tenant_id' => $this->tenant->id,
        'campaign_id' => $campaign->id,
        'assigned_to' => $this->user->id,
        'created_by' => $this->user->id,
        'type' => 'instalacion',
        'status' => 'in_progress',
        'scheduled_date' => '2026-09-01',
    ]);

    WorkOrderAsset::create([
        'work_order_id' => $this->workOrder->id,
        'campaign_asset_id' => $this->campaignAsset->id,
    ]);
});

it('can upload evidence photos', function () {
    $response = $this->actingAs($this->user)->postJson(
        "/api/work-orders/{$this->workOrder->id}/evidences",
        [
            'photos' => [
                UploadedFile::fake()->create('photo1.jpg', 100, 'image/jpeg'),
                UploadedFile::fake()->create('photo2.png', 200, 'image/png'),
            ],
            'type' => 'before',
            'campaign_asset_id' => $this->campaignAsset->id,
            'notes' => 'Fotos antes de instalación',
        ]
    );

    $response->assertCreated();
    expect($response->json('data'))->toHaveCount(2);
    expect($response->json('data.0.type'))->toBe('before');
    expect($response->json('data.0.file_name'))->toBe('photo1.jpg');
    expect($response->json('data.0.uploaded_by.id'))->toBe($this->user->id);
    expect(Evidence::count())->toBe(2);

    // Verify files stored
    Storage::disk('s3')->assertExists($response->json('data.0.file_path'));
    Storage::disk('s3')->assertExists($response->json('data.1.file_path'));
});

it('can upload single evidence photo', function () {
    $response = $this->actingAs($this->user)->postJson(
        "/api/work-orders/{$this->workOrder->id}/evidences",
        [
            'photos' => [
                UploadedFile::fake()->create('proof.jpg', 100, 'image/jpeg'),
            ],
            'type' => 'proof',
        ]
    );

    $response->assertCreated();
    expect($response->json('data'))->toHaveCount(1);
    expect($response->json('data.0.type'))->toBe('proof');
});

it('validates evidence type', function () {
    $response = $this->actingAs($this->user)->postJson(
        "/api/work-orders/{$this->workOrder->id}/evidences",
        [
            'photos' => [UploadedFile::fake()->create('photo.jpg', 100, 'image/jpeg')],
            'type' => 'invalid',
        ]
    );

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['type']);
});

it('validates photos are required', function () {
    $response = $this->actingAs($this->user)->postJson(
        "/api/work-orders/{$this->workOrder->id}/evidences",
        [
            'type' => 'before',
        ]
    );

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['photos']);
});

it('rejects non-image files', function () {
    $response = $this->actingAs($this->user)->postJson(
        "/api/work-orders/{$this->workOrder->id}/evidences",
        [
            'photos' => [
                UploadedFile::fake()->create('document.pdf', 500, 'application/pdf'),
            ],
            'type' => 'before',
        ]
    );

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['photos.0']);
});

it('rejects upload for pending work order', function () {
    $this->workOrder->update(['status' => 'pending']);

    $response = $this->actingAs($this->user)->postJson(
        "/api/work-orders/{$this->workOrder->id}/evidences",
        [
            'photos' => [UploadedFile::fake()->create('photo.jpg', 100, 'image/jpeg')],
            'type' => 'before',
        ]
    );

    $response->assertStatus(422)
        ->assertJsonPath('message', 'Solo se pueden cargar evidencias en OTs en progreso o completadas.');
});

it('allows upload for completed work order', function () {
    $this->workOrder->update(['status' => 'completed', 'completed_date' => now()]);

    $response = $this->actingAs($this->user)->postJson(
        "/api/work-orders/{$this->workOrder->id}/evidences",
        [
            'photos' => [UploadedFile::fake()->create('after.jpg', 100, 'image/jpeg')],
            'type' => 'after',
        ]
    );

    $response->assertCreated();
    expect($response->json('data'))->toHaveCount(1);
});

it('can list evidences for a work order', function () {
    Evidence::create([
        'tenant_id' => $this->tenant->id,
        'work_order_id' => $this->workOrder->id,
        'campaign_asset_id' => $this->campaignAsset->id,
        'uploaded_by' => $this->user->id,
        'type' => 'before',
        'file_path' => 'evidences/test/photo1.jpg',
        'file_name' => 'photo1.jpg',
        'mime_type' => 'image/jpeg',
        'file_size' => 12345,
        'notes' => 'Test note',
    ]);

    $response = $this->actingAs($this->user)
        ->getJson("/api/work-orders/{$this->workOrder->id}/evidences");

    $response->assertOk();
    expect($response->json('data'))->toHaveCount(1);
    expect($response->json('data.0.type'))->toBe('before');
    expect($response->json('data.0.file_name'))->toBe('photo1.jpg');
});

it('can delete an evidence', function () {
    $evidence = Evidence::create([
        'tenant_id' => $this->tenant->id,
        'work_order_id' => $this->workOrder->id,
        'uploaded_by' => $this->user->id,
        'type' => 'before',
        'file_path' => 'evidences/test/photo1.jpg',
        'file_name' => 'photo1.jpg',
        'mime_type' => 'image/jpeg',
        'file_size' => 12345,
    ]);

    Storage::disk('s3')->put('evidences/test/photo1.jpg', 'fake content');

    $response = $this->actingAs($this->user)
        ->deleteJson("/api/work-orders/{$this->workOrder->id}/evidences/{$evidence->id}");

    $response->assertOk()
        ->assertJsonPath('message', 'Evidencia eliminada.');

    expect(Evidence::count())->toBe(0);
    Storage::disk('s3')->assertMissing('evidences/test/photo1.jpg');
});

it('includes evidence KPIs in dashboard', function () {
    Evidence::create([
        'tenant_id' => $this->tenant->id,
        'work_order_id' => $this->workOrder->id,
        'uploaded_by' => $this->user->id,
        'type' => 'before',
        'file_path' => 'evidences/test/photo1.jpg',
        'file_name' => 'photo1.jpg',
        'mime_type' => 'image/jpeg',
        'file_size' => 12345,
    ]);

    $response = $this->actingAs($this->user)->getJson('/api/dashboard');

    $response->assertOk()
        ->assertJsonPath('total_evidences', 1)
        ->assertJsonPath('work_orders_with_evidence', 1);
});
