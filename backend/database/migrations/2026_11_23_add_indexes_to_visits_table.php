<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add performance indexes to visits table for report filtering
     * 
     * PERFORMANCE OPTIMIZATION:
     * - created_at: Date range filtering in reports
     * - check_in_time: Time-based queries
     * - status: Completed visits filter
     * - Composite (user_id, created_at): Optimized user + date filtering
     */
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            // Date filtering (most common query)
            $table->index('created_at', 'idx_visits_created_at');
            
            // Check-in time queries
            $table->index('check_in_time', 'idx_visits_check_in_time');
            
            // Status filtering
            $table->index('status', 'idx_visits_status');
            
            // Composite index for user + date range queries (most efficient)
            $table->index(['user_id', 'created_at'], 'idx_visits_user_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->dropIndex('idx_visits_created_at');
            $table->dropIndex('idx_visits_check_in_time');
            $table->dropIndex('idx_visits_status');
            $table->dropIndex('idx_visits_user_date');
        });
    }
};
