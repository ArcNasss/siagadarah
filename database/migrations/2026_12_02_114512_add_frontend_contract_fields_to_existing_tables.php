<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('districts', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('city')->default('Kota Bandung');
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 30)->nullable()->unique();
        });

        Schema::table('donor_profiles', function (Blueprint $table) {
            $table->string('blood_type', 2)->nullable()->change();
            $table->string('rhesus', 8)->nullable()->change();
            $table->string('gender', 1)->nullable();
            $table->decimal('weight_kg', 5, 2)->nullable();
            $table->boolean('is_available')->default(true);
            $table->string('onboarding_step')->default('profile');
            $table->string('notif_permission')->nullable();
            $table->unsignedSmallInteger('trust_score')->default(100);
            $table->foreignId('district_id')->nullable()->constrained()->nullOnDelete();
            $table->index(['is_available', 'blood_type', 'rhesus', 'cooldown_until'], 'donor_profiles_matching_index');
        });

        Schema::table('blood_requests', function (Blueprint $table) {
            $table->string('component', 3)->default('PRC');
            $table->unsignedSmallInteger('stock_remaining')->nullable();
            $table->string('hospital_name')->nullable();
            $table->string('hospital_phone', 30)->nullable();
        });

        Schema::table('request_donors', function (Blueprint $table) {
            $table->unsignedSmallInteger('wave_number')->default(1);
            $table->decimal('distance_km', 7, 2)->nullable();
            $table->timestamp('response_deadline')->nullable();
            $table->string('screening_result', 8)->nullable();
            $table->string('screening_version', 40)->nullable();
            $table->timestamp('screened_at')->nullable();
            $table->string('cancelled_by', 16)->nullable();
            $table->string('cancellation_reason')->nullable();
            $table->index(['donor_id', 'status', 'sent_at'], 'request_donors_history_index');
            $table->index(['status', 'response_deadline'], 'request_donors_response_expiry_index');
        });

        Schema::create('trust_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('donor_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('request_id')->nullable()->constrained('blood_requests')->nullOnDelete();
            $table->smallInteger('delta');
            $table->string('reason', 32);
            $table->string('note')->nullable();
            $table->timestamps();
            $table->index(['donor_id', 'created_at']);
        });

        Schema::create('user_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 32);
            $table->string('title');
            $table->text('body');
            $table->json('payload')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'read_at', 'created_at']);
        });
    }

    public function down(): void
    {
        $hasIncompleteDonorProfiles = DB::table('donor_profiles')
            ->whereNull('blood_type')
            ->orWhereNull('rhesus')
            ->exists();

        if ($hasIncompleteDonorProfiles) {
            throw new RuntimeException(
                'Complete donor blood type and rhesus profiles before rolling back this migration.',
            );
        }

        Schema::dropIfExists('user_notifications');
        Schema::dropIfExists('trust_events');

        Schema::table('request_donors', function (Blueprint $table) {
            $table->dropIndex('request_donors_history_index');
            $table->dropIndex('request_donors_response_expiry_index');
            $table->dropColumn([
                'wave_number',
                'distance_km',
                'response_deadline',
                'screening_result',
                'screening_version',
                'screened_at',
                'cancelled_by',
                'cancellation_reason',
            ]);
        });

        Schema::table('blood_requests', function (Blueprint $table) {
            $table->dropColumn(['component', 'stock_remaining', 'hospital_name', 'hospital_phone']);
        });

        Schema::table('donor_profiles', function (Blueprint $table) {
            $table->dropForeign(['district_id']);
            $table->dropIndex('donor_profiles_matching_index');
            $table->dropColumn([
                'gender',
                'weight_kg',
                'is_available',
                'onboarding_step',
                'notif_permission',
                'trust_score',
                'district_id',
            ]);
            $table->string('blood_type', 2)->nullable(false)->change();
            $table->string('rhesus', 8)->nullable(false)->change();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['phone']);
            $table->dropColumn('phone');
        });

        Schema::dropIfExists('districts');
    }
};
