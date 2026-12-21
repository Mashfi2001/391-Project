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
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('start_otp', 6)->nullable()->after('total_price');
            $table->timestamp('started_at')->nullable()->after('start_otp');
            $table->string('completion_otp', 6)->nullable()->after('started_at');
            $table->timestamp('completed_at')->nullable()->after('completion_otp');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn(['start_otp', 'started_at', 'completion_otp', 'completed_at']);
        });
    }
};
