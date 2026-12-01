<?php

use App\Models\VehicleType;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Set 'Other' vehicle type requires_vehicle_no to false
        VehicleType::where('slug', 'other')
            ->orWhereRaw('LOWER(name) = ?', ['other'])
            ->update(['requires_vehicle_no' => false]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        VehicleType::where('slug', 'other')
            ->orWhereRaw('LOWER(name) = ?', ['other'])
            ->update(['requires_vehicle_no' => true]);
    }
};
