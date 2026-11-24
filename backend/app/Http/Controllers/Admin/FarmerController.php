<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Area;
use App\Models\AuditLog;
use App\Models\District;
use App\Models\Farmer;
use App\Models\FarmerEmployeeMap;
use App\Models\User;
use App\Services\DataScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Yajra\DataTables\Facades\DataTables;

class FarmerController extends Controller
{
    /**
     * Display farmer list with filters.
     */
    public function index(Request $request)
    {
        $this->authorize('viewAny', Farmer::class);

        $visibleIds = DataScope::visibleUserIds('farmers');

        $empQuery = User::with('roles')->where('is_active', true);
        if ($visibleIds !== null) {
            $empQuery->whereIn('id', $visibleIds);
        }
        $employees = $empQuery->orderBy('name')->get();

        $assignableEmployees = DataScope::assignableUsers()
            ->with('roles')
            ->orderBy('name')
            ->get();

        $districts = District::with(['areas' => fn($q) => $q->where('is_active', true)->orderBy('name')])
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $crops = Farmer::query()
            ->whereNotNull('major_crops')
            ->where('major_crops', '!=', '')
            ->distinct()
            ->pluck('major_crops')
            ->flatMap(fn($cropStr) => array_map('trim', explode(',', $cropStr)))
            ->unique()
            ->values()
            ->filter();

        $areas = Area::where('is_active', true)->orderBy('name')->get();

        return view('admin.farmers.index', compact('employees', 'assignableEmployees', 'districts', 'areas', 'crops'));
    }

    /**
     * DataTables AJAX server-side processing for farmer list.
     */
    public function data(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Farmer::class);

        $query = Farmer::query()
            ->with([
                'activeAssignment.employee:id,name,employee_id',
                'submittedBy:id,name',
                'district:id,name',
                'area:id,name'
            ])
            ->select('farmers.*')
            ->orderBy('farmers.id', 'desc');

        // Apply hierarchical data scoping
        DataScope::applyFarmers($query);

        // Search
        $search = $request->input('search.value');
        if (empty($search) && is_string($request->input('search'))) {
            $search = $request->input('search');
        }
        if (!empty($search) && is_string($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('farmer_code', 'like', "%{$search}%")
                  ->orWhere('mobile', 'like', "%{$search}%")
                  ->orWhere('village', 'like', "%{$search}%")
                  ->orWhere('major_crops', 'like', "%{$search}%");
            });
        }

        // Filter: Employee assignment
        if ($request->filled('employee_id')) {
            $empId = $request->employee_id;
            $query->where(function ($q) use ($empId) {
                $q->whereHas('assignments', function ($sq) use ($empId) {
                    $sq->where('employee_id', $empId)->where('is_active', true);
                })->orWhere('submitted_by', $empId);
            });
        }

        // Filter: District & Area
        if ($request->filled('district_id')) {
            $query->where('district_id', $request->district_id);
        }
        if ($request->filled('area_id')) {
            $query->where('area_id', $request->area_id);
        }

        // Filter: Status (Active / Inactive)
        if ($request->filled('status')) {
            if ($request->status === 'active') {
                $query->where('is_active', true);
            } elseif ($request->status === 'inactive') {
                $query->where('is_active', false);
            }
        }

        // Filter: Crop
        if ($request->filled('crop')) {
            $query->where('major_crops', 'like', "%{$request->crop}%");
        }

        return DataTables::of($query)
            ->addColumn('farmer_info', function ($farmer) {
                $hasLocation = !empty($farmer->latitude) && !empty($farmer->longitude) && !((float)$farmer->latitude == 0.0 && (float)$farmer->longitude == 0.0);
                return [
                    'id'          => $farmer->id,
                    'farmer_code' => $farmer->farmer_code ?? '—',
                    'name'        => $farmer->name,
                    'village'     => $farmer->village ?? '—',
                    'district'    => $farmer->district?->name ?? '—',
                    'area'        => $farmer->area?->name ?? '—',
                    'submitted_by'=> $farmer->submittedBy?->name ?? null,
                    'has_location'=> $hasLocation,
                    'latitude'    => $farmer->latitude,
                    'longitude'   => $farmer->longitude,
                ];
            })
            ->addColumn('contact', function ($farmer) {
                return [
                    'mobile' => $farmer->mobile ?? '—',
                    'father' => $farmer->father_or_husband_name ?? '—',
                ];
            })
            ->addColumn('agriculture', function ($farmer) {
                return [
                    'land_acres'      => $farmer->total_land_acres ? (float)$farmer->total_land_acres : null,
                    'major_crops'     => $farmer->major_crops ?? '—',
                    'irrigation_type' => $farmer->irrigation_type ?? '—',
                ];
            })
            ->addColumn('assignment', function ($farmer) {
                $active = $farmer->activeAssignment;
                if ($active && $active->employee) {
                    return [
                        'assigned'    => true,
                        'employee_id' => $active->employee->id,
                        'name'        => $active->employee->name,
                        'code'        => $active->employee->employee_id ?? '',
                        'assigned_at' => $active->assigned_at?->format('d M Y') ?? '—',
                    ];
                }
                return [
                    'assigned' => false,
                    'name'     => 'Unassigned',
                ];
            })
            ->addColumn('status', function ($farmer) {
                return $farmer->is_active ? 'active' : 'inactive';
            })
            ->addColumn('actions', function ($farmer) {
                $user = auth()->user();
                $isSuperOrAdmin = $user && ($user->hasRole(['Super Admin', 'Admin', 'MD']) || $user->can('farmers.manage'));
                $canEdit = $isSuperOrAdmin || $user?->can('farmers.edit');
                $hasLocation = !empty($farmer->latitude) && !empty($farmer->longitude) && !((float)$farmer->latitude == 0.0 && (float)$farmer->longitude == 0.0);
                return [
                    'id'             => $farmer->id,
                    'view'           => route('admin.farmers.show', $farmer->id),
                    'edit'           => route('admin.farmers.edit', $farmer->id),
                    'history'        => route('admin.farmers.assignment-history', $farmer->id),
                    'reset_location' => route('admin.farmers.reset-location', $farmer->id),
                    'has_location'   => $hasLocation,
                    'can_edit'       => $canEdit,
                    'can_toggle'     => $isSuperOrAdmin || $user?->can('farmers.toggle-status'),
                    'can_delete'     => $isSuperOrAdmin || $user?->can('farmers.delete'),
                    'can_assign'     => $isSuperOrAdmin || $user?->can('farmers.assign'),
                    'is_active'      => (bool) $farmer->is_active,
                ];
            })
            ->make(true);
    }

    /**
     * Show form to create a new farmer.
     */
    public function create()
    {
        $this->authorize('create', Farmer::class);

        $districts = District::where('is_active', true)->orderBy('name')->get();
        $employees = DataScope::assignableUsers()->orderBy('name')->get(['id', 'name']);

        return view('admin.farmers.create', compact('districts', 'employees'));
    }

    /**
     * Store a newly created farmer.
     */
    public function store(Request $request)
    {
        $this->authorize('create', Farmer::class);

        $validated = $request->validate([
            'name'                   => 'required|string|max:255',
            'mobile'                 => 'required|string|max:20',
            'father_or_husband_name' => 'nullable|string|max:255',
            'district_id'            => 'nullable|exists:districts,id',
            'area_id'                => 'nullable|exists:areas,id',
            'village'                => 'nullable|string|max:150',
            'address'                => 'nullable|string',
            'pincode'                => 'nullable|string|max:10',
            'total_land_acres'       => 'nullable|numeric|min:0|max:9999',
            'major_crops'            => 'nullable|string|max:255',
            'irrigation_type'        => 'nullable|string|max:100',
            'soil_type'              => 'nullable|string|max:100',
            'employee_id'            => 'nullable|exists:users,id',
        ]);

        DB::beginTransaction();
        try {
            // Auto generate farmer code
            $nextId = (Farmer::max('id') ?? 0) + 1;
            $farmerCode = 'FRM-' . str_pad($nextId, 4, '0', STR_PAD_LEFT);

            $farmer = Farmer::create([
                'farmer_code'            => $farmerCode,
                'name'                   => $validated['name'],
                'mobile'                 => $validated['mobile'],
                'father_or_husband_name' => $validated['father_or_husband_name'] ?? null,
                'state'                  => 'Gujarat',
                'district_id'            => $validated['district_id'] ?? null,
                'area_id'                => $validated['area_id'] ?? null,
                'village'                => $validated['village'] ?? null,
                'address'                => $validated['address'] ?? null,
                'pincode'                => $validated['pincode'] ?? null,
                'total_land_acres'       => $validated['total_land_acres'] ?? null,
                'major_crops'            => $validated['major_crops'] ?? null,
                'irrigation_type'        => $validated['irrigation_type'] ?? null,
                'soil_type'              => $validated['soil_type'] ?? null,
                'is_active'              => true,
                'submitted_by'           => auth()->id(),
            ]);

            // Assign to employee if provided, else assign to creator
            $assigneeId = $request->filled('employee_id') ? $request->employee_id : auth()->id();
            if ($assigneeId) {
                FarmerEmployeeMap::create([
                    'farmer_id'   => $farmer->id,
                    'employee_id' => $assigneeId,
                    'assigned_by' => auth()->id(),
                    'assigned_at' => now(),
                    'is_active'   => true,
                ]);
            }

            DB::commit();

            if ($request->wantsJson()) {
                return response()->json(['success' => true, 'message' => 'Farmer registered successfully.', 'data' => $farmer]);
            }

            return redirect()->route('admin.farmers.index')->with('status', 'Farmer registered successfully.');
        } catch (\Exception $e) {
            DB::rollBack();
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
            }
            return back()->withInput()->withErrors(['error' => 'Failed to save farmer: ' . $e->getMessage()]);
        }
    }

    /**
     * Show farmer details, visits and assignments.
     */
    public function show(int $id)
    {
        $farmer = Farmer::with([
            'district',
            'area',
            'submittedBy',
            'activeAssignment.employee',
            'assignments.employee',
            'assignments.assignedBy',
            'visits' => fn($q) => $q->with('user:id,name')->orderBy('check_in_time', 'desc')->limit(20)
        ])->findOrFail($id);

        $this->authorize('view', $farmer);

        return view('admin.farmers.show', compact('farmer'));
    }

    /**
     * Show edit form or return farmer JSON for AJAX modal.
     */
    public function edit(Request $request, int $id)
    {
        $farmer = Farmer::with(['district', 'area', 'activeAssignment.employee'])->findOrFail($id);
        $this->authorize('update', $farmer);

        $districts = District::where('is_active', true)->orderBy('name')->get();
        $areas = $farmer->district_id ? Area::where('district_id', $farmer->district_id)->where('is_active', true)->orderBy('name')->get() : collect();
        $employees = DataScope::assignableUsers()->orderBy('name')->get(['id', 'name']);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success'              => true,
                'farmer'               => $farmer,
                'assigned_employee_id' => $farmer->activeAssignment?->employee_id,
                'updateUrl'            => route('admin.farmers.update', $farmer->id),
            ]);
        }

        return view('admin.farmers.edit', compact('farmer', 'districts', 'areas', 'employees'));
    }

    /**
     * Update farmer details.
     */
    public function update(Request $request, int $id)
    {
        $farmer = Farmer::findOrFail($id);
        $this->authorize('update', $farmer);

        $validated = $request->validate([
            'name'                   => 'required|string|max:255',
            'mobile'                 => 'required|string|max:20',
            'father_or_husband_name' => 'nullable|string|max:255',
            'district_id'            => 'nullable|exists:districts,id',
            'area_id'                => 'nullable|exists:areas,id',
            'village'                => 'nullable|string|max:150',
            'address'                => 'nullable|string',
            'pincode'                => 'nullable|string|max:10',
            'total_land_acres'       => 'nullable|numeric|min:0|max:9999',
            'major_crops'            => 'nullable|string|max:255',
            'irrigation_type'        => 'nullable|string|max:100',
            'soil_type'              => 'nullable|string|max:100',
            'employee_id'            => 'nullable|exists:users,id',
            'is_active'              => 'nullable|boolean',
        ]);

        DB::beginTransaction();
        try {
            $farmer->update([
                'name'                   => $validated['name'],
                'mobile'                 => $validated['mobile'],
                'father_or_husband_name' => $validated['father_or_husband_name'] ?? null,
                'district_id'            => $validated['district_id'] ?? null,
                'area_id'                => $validated['area_id'] ?? null,
                'village'                => $validated['village'] ?? null,
                'address'                => $validated['address'] ?? null,
                'pincode'                => $validated['pincode'] ?? null,
                'total_land_acres'       => $validated['total_land_acres'] ?? null,
                'major_crops'            => $validated['major_crops'] ?? null,
                'irrigation_type'        => $validated['irrigation_type'] ?? null,
                'soil_type'              => $validated['soil_type'] ?? null,
                'is_active'              => $request->has('is_active') ? (bool)$request->is_active : $farmer->is_active,
            ]);

            // If reassigned to a different employee or unassigned
            if ($request->has('employee_id')) {
                $newEmpId = $request->filled('employee_id') ? (int)$request->employee_id : null;
                $currentActive = $farmer->activeAssignment;

                if ($newEmpId === null && $currentActive) {
                    FarmerEmployeeMap::where('farmer_id', $farmer->id)->update(['is_active' => false]);
                } elseif ($newEmpId !== null && (!$currentActive || $currentActive->employee_id !== $newEmpId)) {
                    FarmerEmployeeMap::where('farmer_id', $farmer->id)->update(['is_active' => false]);

                    FarmerEmployeeMap::create([
                        'farmer_id'   => $farmer->id,
                        'employee_id' => $newEmpId,
                        'assigned_by' => auth()->id(),
                        'assigned_at' => now(),
                        'is_active'   => true,
                    ]);
                }
            }

            DB::commit();

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Farmer profile updated successfully.',
                    'farmer'  => $farmer->fresh(['district', 'area', 'activeAssignment.employee']),
                ]);
            }

            return redirect()->route('admin.farmers.index')->with('status', 'Farmer updated successfully.');
        } catch (\Exception $e) {
            DB::rollBack();
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Failed to update farmer: ' . $e->getMessage(),
                ], 500);
            }
            return back()->withInput()->withErrors(['error' => 'Failed to update farmer: ' . $e->getMessage()]);
        }
    }

    /**
     * Delete farmer (soft delete).
     */
    public function destroy(int $id)
    {
        $farmer = Farmer::findOrFail($id);
        $this->authorize('delete', $farmer);

        $farmer->delete();

        return response()->json([
            'success' => true,
            'message' => 'Farmer removed successfully.'
        ]);
    }

    /**
     * AJAX Toggle Active / Inactive status.
     */
    public function toggleStatus(int $id): JsonResponse
    {
        $farmer = Farmer::findOrFail($id);
        $this->authorize('toggleStatus', $farmer);

        $farmer->is_active = !$farmer->is_active;
        $farmer->save();

        return response()->json([
            'success'   => true,
            'is_active' => $farmer->is_active,
            'message'   => "Farmer marked as " . ($farmer->is_active ? 'Active' : 'Inactive') . " successfully."
        ]);
    }

    /**
     * Single or Bulk assign farmers to a fieldworker.
     */
    public function assign(Request $request): JsonResponse
    {
        $this->authorize('assign', Farmer::class);

        $request->validate([
            'farmer_ids'  => 'required|array|min:1',
            'farmer_ids.*'=> 'exists:farmers,id',
            'employee_id' => 'required|exists:users,id',
        ]);

        $employeeId = $request->employee_id;
        $farmerIds = $request->farmer_ids;

        DB::beginTransaction();
        try {
            foreach ($farmerIds as $fId) {
                $currentAssignment = FarmerEmployeeMap::where('farmer_id', $fId)
                    ->where('is_active', true)
                    ->first();

                if (!$currentAssignment || $currentAssignment->employee_id !== (int)$employeeId) {
                    FarmerEmployeeMap::where('farmer_id', $fId)->update(['is_active' => false]);

                    FarmerEmployeeMap::create([
                        'farmer_id'   => $fId,
                        'employee_id' => $employeeId,
                        'assigned_by' => auth()->id(),
                        'assigned_at' => now(),
                        'is_active'   => true,
                    ]);
                }
            }
            DB::commit();

            return response()->json([
                'success' => true,
                'message' => count($farmerIds) . ' farmer(s) successfully assigned.'
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Streamed memory-safe CSV export.
     */
    public function exportCsv(Request $request): StreamedResponse
    {
        $this->authorize('viewAny', Farmer::class);

        $query = Farmer::query()
            ->with(['activeAssignment.employee', 'district', 'area'])
            ->orderBy('id', 'desc');

        DataScope::applyFarmers($query);

        $filename = 'farmers_export_' . now()->format('Y_m_d_His') . '.csv';

        $headers = [
            'Content-Type'        => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Pragma'              => 'no-cache',
            'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
            'Expires'             => '0',
        ];

        $callback = function () use ($query) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'Farmer Code',
                'Name',
                'Mobile',
                'Father/Husband Name',
                'District',
                'Area',
                'Village',
                'Total Land (Acres)',
                'Major Crops',
                'Irrigation Type',
                'Soil Type',
                'Assigned Employee',
                'Status',
                'Created At',
            ]);

            $query->chunk(500, function ($farmers) use ($handle) {
                foreach ($farmers as $farmer) {
                    fputcsv($handle, [
                        $farmer->farmer_code ?? '',
                        $farmer->name,
                        $farmer->mobile,
                        $farmer->father_or_husband_name ?? '',
                        $farmer->district?->name ?? '',
                        $farmer->area?->name ?? '',
                        $farmer->village ?? '',
                        $farmer->total_land_acres ?? '',
                        $farmer->major_crops ?? '',
                        $farmer->irrigation_type ?? '',
                        $farmer->soil_type ?? '',
                        $farmer->activeAssignment?->employee?->name ?? 'Unassigned',
                        $farmer->is_active ? 'Active' : 'Inactive',
                        $farmer->created_at?->format('Y-m-d H:i') ?? '',
                    ]);
                }
            });

            fclose($handle);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Get assignment history for a farmer.
     */
    public function assignmentHistory(int $id)
    {
        $farmer = Farmer::with(['district', 'area'])->findOrFail($id);
        $this->authorize('view', $farmer);

        $history = FarmerEmployeeMap::where('farmer_id', $id)
            ->with(['employee.roles', 'assignedBy.roles'])
            ->orderBy('assigned_at', 'desc')
            ->get();

        if (request()->ajax() || request()->wantsJson()) {
            return response()->json([
                'success' => true,
                'farmer'  => $farmer,
                'history' => $history->map(function ($record) {
                    return [
                        'id'            => $record->id,
                        'employee_name' => $record->employee->name ?? 'Unknown',
                        'employee_role' => $record->employee?->role_name ?? 'Field Officer',
                        'assigned_by'   => $record->assignedBy->name ?? 'System',
                        'assigned_at'   => $record->assigned_at ? $record->assigned_at->format('d M Y, h:i A') : '—',
                        'is_active'     => (bool)$record->is_active,
                        'duration'      => $record->assigned_at ? $record->assigned_at->diffForHumans(now(), true) : '—',
                    ];
                })
            ]);
        }

        return view('admin.farmers.assignment-history', compact('farmer', 'history'));
    }

    /**
     * Reset / clear farmer GPS location coordinates so the next check-in auto-captures the accurate farm location.
     */
    public function resetLocation(int $id)
    {
        $farmer = Farmer::findOrFail($id);
        $this->authorize('update', $farmer);

        $oldLat = $farmer->latitude;
        $oldLng = $farmer->longitude;

        $farmer->update([
            'latitude'  => null,
            'longitude' => null,
        ]);

        AuditLog::logEvent(
            'farmer.location_reset',
            $farmer,
            ['latitude' => $oldLat, 'longitude' => $oldLng],
            ['latitude' => null, 'longitude' => null],
            "Reset GPS coordinates for farmer {$farmer->name} to allow fresh auto-capture."
        );

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json([
                'success' => true,
                'message' => "GPS coordinates for {$farmer->name} have been reset successfully. The next visit check-in will auto-capture the new farm location.",
            ]);
        }

        return back()->with('status', "GPS coordinates for {$farmer->name} have been reset successfully.");
    }
}

