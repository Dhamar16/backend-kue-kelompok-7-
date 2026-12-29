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
            $table->string('payment_method')->nullable()->after('total_price');
            $table->string('payment_scheme')->default('full')->after('payment_method');
            $table->string('payment_status')->default('unpaid')->after('payment_scheme');
            $table->unsignedBigInteger('dp_amount')->default(0)->payment('payment_status');
            $table->unsignedBigInteger('remaining_amount')->default(0)->after('dp_amount');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn([
                'payment_method',
                'payment_scheme',
                'payment_status',
                'dp_amount',
                'reamining_amount',
            ]);
        });
    }
};
