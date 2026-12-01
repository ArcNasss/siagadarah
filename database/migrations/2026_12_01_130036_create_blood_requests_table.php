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
        Schema::create('blood_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('nakes_id')->constrained('users')->restrictOnDelete();
            $table->string('blood_type', 2);
            $table->string('rhesus', 8);
            $table->unsignedSmallInteger('requested_units');
            $table->unsignedSmallInteger('reserved_units')->default(0);
            $table->unsignedSmallInteger('arrived_units')->default(0);
            $table->string('urgency')->default('normal');
            $table->string('hospital_location_text');
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->string('status')->default('active');
            $table->index(['nakes_id', 'status', 'created_at']);
            $table->index(['status', 'urgency', 'created_at']);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('blood_requests');
    }
};
