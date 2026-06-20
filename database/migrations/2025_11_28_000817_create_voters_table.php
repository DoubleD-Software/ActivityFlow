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
        Schema::create('voters', function (Blueprint $table) {
            $table->id();
            $table->string("code")->unique();
            $table->foreignId("priority_id")->nullable()->index();
            $table->timestamp("voted_at")->nullable();
            $table->timestamp("paid_at")->nullable();
            $table->timestamp("consent_received_at")->nullable();
            $table->decimal("amount_paid", 10)->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('voters');
    }
};
