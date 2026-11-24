<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Farmer;
use App\Models\FarmerEmployeeMap;
use App\Models\Visit;
use App\Services\DataScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class FarmerController extends Controller
{
    /**
     * GET /api/farmers
     * List farmers assigned to the logged-in fieldworker or their team.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $query = Farmer::query()
            ->with(['district:id,name', 'area:id,name'])
            ->where('is_active', true)
            ->orderBy('name');

        // Apply DataScope: only show farmers assigned to user (or team)
        DataScope::applyFarmers($query);

        // Search
        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('mobile', 'like', "%{$search}%")
                  ->orWhere('village', 'like', "%{$search}%")
                  ->orWhere('major_crops', 'like', "%{$search}%");
            });
        }

        // Filter: District
        if ($request->filled('district_ids')) {
            $dIds = is_array($request->district_ids) ? $request->district_ids : explode(',', $request->district_ids);
            $query->whereIn('farmers.district_id', array_filter($dIds));
        } elseif ($request->filled('district_id')) {
            $query->where('farmers.district_id', $request->district_id);
        }

        // Filter: Area
        if ($request->filled('area_ids')) {
            $aIds = is_array($request->area_ids) ? $request->area_ids : explode(',', $request->area_ids);
            $query->whereIn('farmers.area_id', array_filter($aIds));
        } elseif ($request->filled('area_id')) {
            $query->where('farmers.area_id', $request->area_id);
        }

        $perPage = max(1, min(50, (int) $request->input('per_page', 20)));
        $paginated = $query->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => $paginated->items(),
            'pagination' => [
                'current_page' => $paginated->currentPage(),
                'last_page'    => $paginated->lastPage(),
                'per_page'     => $paginated->perPage(),
                'total'        => $paginated->total(),
                'has_more'     => $paginated->hasMorePages(),
            ],
        ]);
    }

    /**
     * POST /api/farmers
     * Field worker registers a new farmer — auto-assigned to creator.
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        $validator = Validator::make($request->all(), [
            'name'                   => 'required|string|max:255',
            'mobile'                 => 'required|string|max:20',
            'father_or_husband_name' => 'nullable|string|max:255',
            'state'                  => 'nullable|string|max:100',
            'district_id'            => 'nullable|exists:districts,id',
            'district'               => 'nullable|string|max:100',
            'area_id'                => 'nullable|exists:areas,id',
            'area'                   => 'nullable|string|max:150',
            'village'                => 'nullable|string|max:150',
            'address'                => 'nullable|string',
            'pincode'                => 'nullable|string|max:10',
            'total_land_acres'       => 'nullable|numeric|min:0|max:9999',
            'major_crops'            => 'nullable|string|max:255',
            'irrigation_type'        => 'nullable|string|max:100',
            'soil_type'              => 'nullable|string|max:100',
            'latitude'               => 'nullable|numeric',
            'longitude'              => 'nullable|numeric',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ], 422);
        }

        // Resolve District & State (exact same pattern as PartyController)
        $districtId = $request->input('district_id');
        $districtName = trim($request->input('district') ?? '');
        $state = trim($request->input('state') ?? 'Gujarat');

        if ($districtId) {
            $district = \App\Models\District::find($districtId);
            if ($district) {
                $districtName = $district->name;
                $state = $state ?: $district->state;
            }
        } elseif (!empty($districtName)) {
            $district = \App\Models\District::firstOrCreate(
                ['name' => $districtName, 'state' => $state ?: 'Gujarat'],
                ['is_active' => true]
            );
            $districtId = $district->id;
            $state = $state ?: $district->state;
        }

        // Resolve Area (exact same pattern as PartyController)
        $areaName = trim($request->input('area') ?: $request->input('new_area') ?: $request->input('village') ?: '');
        $areaId = $request->input('area_id');

        if ($areaId) {
            $area = \App\Models\Area::find($areaId);
        } elseif (!empty($areaName) && $districtId) {
            $area = \App\Models\Area::firstOrCreate([
                'name' => $areaName,
                'district_id' => $districtId,
            ]);
            $areaId = $area->id;
        }

        DB::beginTransaction();
        try {
            $nextId = (Farmer::max('id') ?? 0) + 1;
            $farmerCode = 'FRM-' . str_pad($nextId, 4, '0', STR_PAD_LEFT);

            $farmer = Farmer::create([
                'farmer_code'            => $farmerCode,
                'name'                   => trim($request->name),
                'mobile'                 => trim($request->mobile),
                'father_or_husband_name' => $request->father_or_husband_name ? trim($request->father_or_husband_name) : null,
                'state'                  => $state ?: 'Gujarat',
                'district_id'            => $districtId,
                'area_id'                => $areaId,
                'village'                => null, // Deprecated: standardized to Area / Beat like Party
                'address'                => $request->address ? trim($request->address) : null,
                'pincode'                => $request->pincode ? trim($request->pincode) : null,
                'total_land_acres'       => $request->total_land_acres,
                'major_crops'            => $request->major_crops ? trim($request->major_crops) : null,
                'irrigation_type'        => $request->irrigation_type,
                'soil_type'              => $request->soil_type,
                'latitude'               => $request->latitude,
                'longitude'              => $request->longitude,
                'is_active'              => true,
                'submitted_by'           => $user->id,
            ]);

            // Directly assign to the creator with active status
            FarmerEmployeeMap::create([
                'farmer_id'   => $farmer->id,
                'employee_id' => $user->id,
                'assigned_by' => $user->id,
                'assigned_at' => now(),
                'is_active'   => true,
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Farmer registered and assigned successfully.',
                'data'    => $farmer->load(['district:id,name', 'area:id,name']),
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to register farmer: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * GET /api/farmers/{id}
     * Get single farmer details and recent visit history.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $farmer = Farmer::with([
            'district:id,name',
            'area:id,name',
            'activeAssignment.employee:id,name',
            'visits' => function ($q) {
                $q->with('user:id,name')
                  ->where('status', 'completed')
                  ->orderByDesc('check_in_time')
                  ->limit(10);
            }
        ])->findOrFail($id);

        return response()->json([
            'success' => true,
            'data'    => $farmer,
        ]);
    }
}

