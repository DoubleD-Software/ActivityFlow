<?php

use App\Enums\ActivityFieldType;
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
        Schema::create('activity_fields', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_id')->constrained('activities')->onDelete('cascade');
            $table->string('label');
            $table->enum('type', array_column(ActivityFieldType::cases(), 'value'));
            $table->text('options')->nullable();
            $table->text('default_value')->nullable();
            $table->boolean('required')->default(false);
            $table->decimal('price_modifier', 10)->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('activity_fields');
    }
};
