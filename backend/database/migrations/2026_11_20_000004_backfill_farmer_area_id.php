<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $farmers = DB::table('farmers')
            ->whereNull('area_id')
            ->whereNotNull('district_id')
            ->get();

        foreach ($farmers as $farmer) {
            $areaName = trim($farmer->village ?: 'Main Area');
            if (!empty($areaName) && $farmer->district_id) {
                $existingArea = DB::table('areas')
                    ->where('district_id', $farmer->district_id)
                    ->where('name', $areaName)
                    ->first();

                if ($existingArea) {
                    $areaId = $existingArea->id;
                } else {
                    $areaId = DB::table('areas')->insertGetId([
                        'name' => $areaName,
                        'district_id' => $farmer->district_id,
                        'is_active' => true,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                DB::table('farmers')->where('id', $farmer->id)->update([
                    'area_id' => $areaId,
                ]);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // No-op
    }
};

