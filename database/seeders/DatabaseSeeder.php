<?php

namespace Database\Seeders;

use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Create demo tenant
        $tenant = Tenant::create([
            'name' => 'Publicidad Express',
            'legal_name' => 'Publicidad Express C.A.',
            'tax_id' => 'J-12345678-9',
            'country' => 'VEN',
            'currency' => 'USD',
            'timezone' => 'America/Caracas',
            'locale' => 'es',
            'status' => 'active',
            'settings' => [
                'min_reservation_days' => 7,
                'max_reservation_days' => 365,
                'reservation_expiry_hours' => 72,
                'quote_validity_days' => 15,
                'max_discount_percent' => 20,
            ],
        ]);

        // Create admin user
        User::create([
            'tenant_id' => $tenant->id,
            'name' => 'Admin AdFlow',
            'email' => 'admin@adflow.io',
            'password' => 'password',
            'role' => 'admin',
            'status' => 'active',
        ]);

        // Bind tenant for seeding
        app()->instance('current_tenant_id', $tenant->id);

        // Create asset types
        $valla = AssetType::create(['tenant_id' => $tenant->id, 'name' => 'Valla unipolar', 'description' => 'Valla de una cara en poste']);
        $espectacular = AssetType::create(['tenant_id' => $tenant->id, 'name' => 'Valla espectacular', 'description' => 'Valla de gran formato']);
        $pantalla = AssetType::create(['tenant_id' => $tenant->id, 'name' => 'Pantalla LED', 'description' => 'Pantalla digital de alta resolución']);
        $mupi = AssetType::create(['tenant_id' => $tenant->id, 'name' => 'Mupi', 'description' => 'Mobiliario urbano para publicidad']);

        // Create zones
        $norte = Zone::create(['tenant_id' => $tenant->id, 'name' => 'Zona Norte', 'description' => 'Área norte de la ciudad']);
        $sur = Zone::create(['tenant_id' => $tenant->id, 'name' => 'Zona Sur', 'description' => 'Área sur de la ciudad']);
        $centro = Zone::create(['tenant_id' => $tenant->id, 'name' => 'Centro', 'description' => 'Casco central']);
        $este = Zone::create(['tenant_id' => $tenant->id, 'name' => 'Zona Este', 'description' => 'Área este de la ciudad']);

        // Create sample assets
        $assets = [
            ['name' => 'Av. Libertador Norte I', 'code' => 'VN-001', 'asset_type_id' => $valla->id, 'zone_id' => $norte->id, 'address' => 'Av. Libertador, frente al C.C. Norte', 'width' => 8, 'height' => 4, 'has_illumination' => true, 'monthly_rate_amount' => 1200, 'status' => 'active'],
            ['name' => 'Autopista Norte Km 5', 'code' => 'VN-002', 'asset_type_id' => $valla->id, 'zone_id' => $norte->id, 'address' => 'Autopista Norte, Km 5', 'width' => 8, 'height' => 4, 'has_illumination' => true, 'monthly_rate_amount' => 1500, 'status' => 'active'],
            ['name' => 'Av. Principal esq. 3ra', 'code' => 'VN-003', 'asset_type_id' => $espectacular->id, 'zone_id' => $norte->id, 'address' => 'Av. Principal esquina 3ra transversal', 'width' => 12, 'height' => 6, 'has_illumination' => true, 'monthly_rate_amount' => 2800, 'status' => 'occupied'],
            ['name' => 'Calle 42 con Av. Bolívar', 'code' => 'VN-004', 'asset_type_id' => $valla->id, 'zone_id' => $norte->id, 'address' => 'Calle 42 con Av. Bolívar', 'width' => 8, 'height' => 4, 'has_illumination' => false, 'monthly_rate_amount' => 1100, 'status' => 'active'],
            ['name' => 'Distribuidor Norte', 'code' => 'VN-005', 'asset_type_id' => $valla->id, 'zone_id' => $norte->id, 'address' => 'Distribuidor vial Norte', 'width' => 10, 'height' => 5, 'has_illumination' => true, 'monthly_rate_amount' => 1800, 'status' => 'active'],
            ['name' => 'Av. Sur Industrial', 'code' => 'VS-001', 'asset_type_id' => $valla->id, 'zone_id' => $sur->id, 'address' => 'Av. Industrial Sur', 'width' => 8, 'height' => 4, 'has_illumination' => true, 'monthly_rate_amount' => 900, 'status' => 'active'],
            ['name' => 'Plaza Central Digital', 'code' => 'LED-001', 'asset_type_id' => $pantalla->id, 'zone_id' => $centro->id, 'address' => 'Plaza Central, frente a Banesco', 'width' => 5, 'height' => 3, 'has_illumination' => true, 'monthly_rate_amount' => 3500, 'status' => 'occupied'],
            ['name' => 'Av. Norte Digital', 'code' => 'LED-002', 'asset_type_id' => $pantalla->id, 'zone_id' => $norte->id, 'address' => 'Av. Norte frente al parque', 'width' => 4, 'height' => 3, 'has_illumination' => true, 'monthly_rate_amount' => 3200, 'status' => 'active'],
            ['name' => 'Parada Av. Central', 'code' => 'MU-001', 'asset_type_id' => $mupi->id, 'zone_id' => $centro->id, 'address' => 'Parada de bus Av. Central', 'width' => 1.2, 'height' => 1.8, 'has_illumination' => true, 'monthly_rate_amount' => 450, 'status' => 'active'],
            ['name' => 'Parada Calle 50', 'code' => 'MU-002', 'asset_type_id' => $mupi->id, 'zone_id' => $sur->id, 'address' => 'Parada de bus Calle 50', 'width' => 1.2, 'height' => 1.8, 'has_illumination' => true, 'monthly_rate_amount' => 420, 'status' => 'maintenance'],
        ];

        foreach ($assets as $assetData) {
            Asset::create(array_merge($assetData, [
                'tenant_id' => $tenant->id,
                'monthly_rate_currency' => 'USD',
            ]));
        }
    }
}
