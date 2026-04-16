<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        // 1. D'abord le Wallet (Parent)
        Schema::create('wallets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->onDelete('cascade');
            $table->decimal('cash_available', 15, 2)->default(100000.00);
            $table->string('currency')->default('USD');
            $table->timestamps();
        });

        // 2. Ensuite les Positions (Enfant)
        Schema::create('positions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('wallet_id')->constrained()->onDelete('cascade');
            $table->string('ticker')->index();
            $table->decimal('quantity', 15, 8);           // Précision pour fractions d'actions
            $table->decimal('average_purchase_price', 15, 2); // PUMP
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('positions');
        Schema::dropIfExists('wallets');
    }
};
