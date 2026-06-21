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
        Schema::create('voter_priorities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('voter_id')->constrained('voters')->onDelete('cascade');
            $table->foreignId('activity_id')->constrained('activities')->onDelete('cascade');
            $table->integer('priority')->default(0);
            $table->boolean('fallback')->default(false);
            $table->timestamps();
        });

        Schema::table('voters', function (Blueprint $table) {
            $table->foreign('priority_id')
                ->references('id')
                ->on('voter_priorities')
                ->nullOnDelete();
        });

    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('voters', function (Blueprint $table) {
            $table->dropForeign(['priority_id']);
        });

        Schema::dropIfExists('voter_priorities');
    }
};
