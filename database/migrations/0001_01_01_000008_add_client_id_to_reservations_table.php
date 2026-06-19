<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->foreignUuid('client_id')->nullable()->after('asset_id')->constrained()->nullOnDelete();
            $table->string('status')->default('confirmed')->after('type');
            $table->decimal('total_amount', 12, 2)->nullable()->after('ends_at');
            $table->string('currency', 3)->nullable()->after('total_amount');
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropForeign(['client_id']);
            $table->dropColumn(['client_id', 'status', 'total_amount', 'currency']);
        });
    }
};
