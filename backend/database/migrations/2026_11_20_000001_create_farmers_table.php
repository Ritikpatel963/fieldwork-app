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
        Schema::create('farmers', function (Blueprint $table) {
            $table->id();
            $table->string('farmer_code', 50)->nullable()->unique();
            $table->string('name', 255);
            $table->string('mobile', 20)->index();
            $table->string('father_or_husband_name', 255)->nullable();
            $table->string('state', 100)->default('Gujarat');
            $table->foreignId('district_id')->nullable()->constrained('districts')->nullOnDelete();
            $table->foreignId('area_id')->nullable()->constrained('areas')->nullOnDelete();
            $table->string('village', 150)->nullable()->index();
            $table->text('address')->nullable();
            $table->string('pincode', 10)->nullable();
            $table->decimal('total_land_acres', 8, 2)->nullable();
            $table->string('major_crops', 255)->nullable();
            $table->string('irrigation_type', 100)->nullable();
            $table->string('soil_type', 100)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['district_id', 'area_id', 'is_active']);
            $table->index(['is_active', 'name']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('farmers');
    }
};

