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
        Schema::table('visits', function (Blueprint $table) {
            $table->foreignId('party_id')->nullable()->change();
            $table->foreignId('farmer_id')->nullable()->after('party_id')->constrained('farmers')->nullOnDelete();
            $table->string('visit_type', 20)->default('party')->after('farmer_id')->index();

            $table->index(['visit_type', 'day_start_id']);
            $table->index(['farmer_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->dropForeign(['farmer_id']);
            $table->dropIndex(['visit_type', 'day_start_id']);
            $table->dropIndex(['farmer_id', 'status']);
            $table->dropColumn(['farmer_id', 'visit_type']);
        });
    }
};

