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
        Schema::create('orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->onDelete('cascade');
            $table->foreignUuid('wallet_id')->constrained()->onDelete('cascade');
            $table->string('ticker');
            $table->enum('type', ['MARKET', 'LIMIT']);
            $table->enum('side', ['BUY', 'SELL']);
            $table->decimal('quantity', 15, 8);
            $table->decimal('limit_price', 15, 2)->nullable();    // Null pour les ordres MARKET
            $table->enum('status', ['PENDING', 'COMPLETED', 'CANCELLED'])->default('PENDING');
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
        Schema::dropIfExists('orders');
    }
};