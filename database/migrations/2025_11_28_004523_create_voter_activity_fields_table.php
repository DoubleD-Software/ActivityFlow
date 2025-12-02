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
        Schema::create('voter_activity_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('priority_id')->constrained('voter_priorities')->onDelete('cascade');
            $table->foreignId('activity_field_id')->constrained('activity_fields')->onDelete('cascade');
            $table->text('value')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('voter_activity_fields');
    }
};
