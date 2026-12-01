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
        Schema::create('request_donors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_id')->constrained('blood_requests')->cascadeOnDelete();
            $table->foreignId('donor_id')->constrained('users')->cascadeOnDelete();
            $table->string('status')->default('sent');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('otw_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('arrived_at')->nullable();
            $table->text('arrival_code')->nullable();
            $table->char('arrival_code_hash', 64)->nullable()->unique();
            $table->unique(['request_id', 'donor_id']);
            $table->index(['request_id', 'status']);
            $table->index(['donor_id', 'status']);
            $table->index(['status', 'expires_at']);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('request_donors');
    }
};
