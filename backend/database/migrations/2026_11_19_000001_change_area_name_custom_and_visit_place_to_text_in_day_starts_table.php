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
        Schema::table('day_starts', function (Blueprint $table) {
            $table->text('area_name_custom')->nullable()->change();
            $table->text('visit_place')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('day_starts', function (Blueprint $table) {
            $table->string('area_name_custom', 200)->nullable()->change();
            $table->string('visit_place', 255)->nullable()->change();
        });
    }
};

