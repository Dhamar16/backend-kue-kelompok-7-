<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->enum('fulfillment_method', ['ambil_sendiri', 'diantar'])
            ->default('ambil_sendiri')
            ->after('pickup_date');

            $table->text('delivery_address')
            ->nullable()
            ->after('fulfillment_method');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn([
                'fulfillment_method',
                'delivery_address',
            ]);
        });
    }
};
