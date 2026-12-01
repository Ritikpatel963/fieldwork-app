<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\User;
use App\Models\Order;
use App\Models\Visit;
use App\Models\Transaction;
use App\Models\PartyEmployeeMap;
use App\Models\AuditLog;
use App\Events\PartyAssigned;
use App\Events\PartyUpdated;
use App\Http\Requests\Admin\Party\PartyUpdateRequest;
use App\Http\Requests\Admin\Party\PartyAssignRequest;
use App\Services\DataScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Barryvdh\DomPDF\Facade\Pdf;
use Yajra\DataTables\Facades\DataTables;

/**
 * PartyController - Full CRUD for Parties (Customers) with assignment management.
 */
class PartyController extends Controller
{
    /**
     * List all parties with search and pagination.
     */
    public function index(Request $request)
    {
        $this->authorize('viewAny', Customer::class);

        // Stats counts & Data Scoping
        $visibleIds = DataScope::visibleUserIds('parties');

        // Scoped employees for filter dropdown
        $empQuery = User::with('roles')->where('is_active', true);
        if ($visibleIds !== null) {
            $empQuery->whereIn('id', $visibleIds);
        }
        $employees = $empQuery->orderBy('name')->get();

        // Scoped employees for assignment modals
        $assignableEmployees = DataScope::assignableUsers()
            ->with('roles')
            ->orderBy('name')
            ->get();

        $partyTypes = ['Retailer', 'Distributor', 'Wholesaler', 'End Customer'];
        $categories = ['A', 'B', 'C', 'D'];
        $districts = \App\Models\District::with(['areas' => fn($q) => $q->where('is_active', true)->orderBy('name')])
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return view('admin.parties.index', compact('employees', 'assignableEmployees', 'partyTypes', 'categories', 'districts'));
    }

    /**
     * DataTables server-side processing for party list.
     */
    public function data(Request $request)
    {
        $this->authorize('viewAny', Customer::class);

        $query = Customer::query()
            ->with(['activeAssignment.employee', 'submittedBy', 'auditLogs' => function($q) {
                $q->latest()->limit(1);
            }])
            ->select('customers.*')
            ->orderBy('customers.id', 'desc');

        // Data scoping: strictly restrict party list to parties actively assigned to visible users (hide unassigned parties)
        DataScope::applyParties($query);

        // Filters
        $search = $request->input('search.value');
        if (empty($search) && is_string($request->input('search'))) {
            $search = $request->input('search');
        }
        if (!empty($search) && is_string($search)) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('party_code', 'like', "%{$search}%")
                  ->orWhere('mobile', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('city', 'like', "%{$search}%");
            });
        }

        if ($request->filled('employee_id')) {
            $empId = $request->employee_id;
            $query->where(function ($q) use ($empId) {
                $q->whereHas('assignments', function ($sq) use ($empId) {
                    $sq->where('employee_id', $empId)->where('is_active', true);
                })->orWhere(function ($sq) use ($empId) {
                    $sq->where('submitted_by', $empId)->where('approval_status', 'pending');
                });
            });
        }

        if ($request->filled('party_type')) {
            $query->where('party_type', $request->party_type);
        }

        if ($request->filled('category')) {
            $query->where('category', $request->category);
        }

        if ($request->filled('status')) {
            if ($request->status === 'pending') {
                $query->where('approval_status', 'pending');
            } elseif ($request->status === 'rejected') {
                $query->where('approval_status', 'rejected');
            } elseif ($request->status === 'active') {
                $query->where('approval_status', 'approved')->where('is_active', true);
            } elseif ($request->status === 'inactive') {
                $query->where('approval_status', 'approved')->where('is_active', false);
            }
        }

        return DataTables::of($query)
            ->orderColumn('party_info', function ($q, $order) {
                $q->orderBy('customers.id', $order);
            })
            ->addColumn('party_info', function ($party) {
                return [
                    'id' => $party->id,
                    'party_code' => $party->party_code ?? '—',
                    'name' => $party->name,
                    'city' => $party->city ?? '—',
                    'submitted_by_name' => $party->submittedBy ? $party->submittedBy->name_with_role : null,
                ];
            })
            ->addColumn('contact', function ($party) {
                return [
                    'mobile' => $party->mobile ?? '—',
                    'email' => $party->email ?? '—',
                ];
            })
            ->addColumn('classification', function ($party) {
                return [
                    'type' => $party->party_type ?? '—',
                    'category' => $party->category ?? '—',
                ];
            })
            ->addColumn('assignment', function ($party) {
                $active = $party->activeAssignment;
                return [
                    'employee_name' => $active ? $active->employee->name_with_role : null,
                    'assigned_at' => $active ? $active->assigned_at->format('M d, Y') : null,
                ];
            })
            ->addColumn('status', function ($party) {
                if ($party->approval_status === 'pending') {
                    return 'pending';
                }
                if ($party->approval_status === 'rejected') {
                    return 'rejected';
                }
                return $party->is_active ? 'active' : 'inactive';
            })
            ->addColumn('actions', function ($party) {
                return [
                    'id' => $party->id,
                    'view' => route('admin.parties.show', $party->id),
                    'edit' => route('admin.parties.edit', $party->id),
                    'history' => route('admin.parties.assignment-history', $party->id),
                    'delete' => route('admin.parties.destroy', $party->id),
                    'approve' => route('admin.parties.approve', $party->id),
                    'reject' => route('admin.parties.reject', $party->id),
                    'reset_location' => route('admin.parties.reset-location', $party->id),
                    'has_location' => !empty($party->latitude) && !empty($party->longitude) && !((float)$party->latitude == 0.0 && (float)$party->longitude == 0.0),
                    'approval_status' => $party->approval_status,
                    'can_edit' => auth()->user()->can('update', $party),
                    'can_delete' => auth()->user()->can('delete', $party),
                ];
            })
            ->rawColumns(['actions'])
            ->make(true);
    }

    /**
     * Show Party Profile Dashboard
     */
    public function show($id)
    {
        // Load only summary data on initial page paint — tabs load via AJAX
        $party = Customer::with([
            'activeAssignment.employee',
            'orders' => fn($q) => $q->latest()->limit(5),
        ])->findOrFail($id);

        $purchasedProducts = Order::where('party_id', $id)
            ->with('items.product')
            ->latest()
            ->limit(100)
            ->get()
            ->flatMap->items
            ->groupBy('product_id')
            ->map(function ($items) {
                return (object)[
                    'product'        => $items->first()->product,
                    'total_quantity' => $items->sum('quantity'),
                    'total_spent'    => $items->sum('total'),
                    'times_bought'   => $items->count(),
                    'last_purchased' => $items->sortByDesc(fn($i) => $i->order?->created_at ?? $i->created_at)->first()->order?->created_at,
                ];
            })
            ->sortByDesc('total_quantity');

        return view('admin.parties.show', compact('party', 'purchasedProducts'));
    }

    /**
     * AJAX: GET /admin/parties/{id}/tab-data?tab=visits|orders|transactions
     * Serves paginated tab data for the party profile page.
     */
    public function tabData(Request $request, $id): JsonResponse
    {
        $party = Customer::findOrFail($id);
        $this->authorize('view', $party);

        $tab  = $request->input('tab', 'orders');
        $page = max(1, (int) $request->input('page', 1));

        match ($tab) {
            'visits' => $data = Visit::where('party_id', $id)
                ->with('user:id,name,employee_id')
                ->latest('check_in_time')
                ->paginate(15),
            'transactions' => $data = Transaction::where('party_id', $id)
                ->latest()
                ->paginate(15),
            default => $data = Order::where('party_id', $id)
                ->with(['user:id,name', 'items.product'])
                ->latest('order_date')
                ->paginate(15),
        };

        return response()->json($data);
    }

    /**
     * Export parties to CSV.
     */
    public function export(Request $request)
    {
        $search     = $request->input('q');
        $employeeId = $request->input('employee_id');

        $query = Customer::query()->with('activeAssignment.employee');
        DataScope::applyParties($query);

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('name',    'like', "%{$search}%")
                  ->orWhere('mobile', 'like', "%{$search}%")
                  ->orWhere('email',  'like', "%{$search}%");
            });
        }

        if ($employeeId) {
            $query->whereHas('assignments', function ($sq) use ($employeeId) {
                $sq->where('employee_id', $employeeId)->where('is_active', true);
            });
        }

        $headers = [
            'Content-Type'        => 'text/csv',
            'Content-Disposition' => 'attachment; filename="parties_export_' . date('Y-m-d_His') . '.csv"',
            'Pragma'              => 'no-cache',
            'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
            'Expires'             => '0',
        ];

        $callback = function() use ($query) {
            $file = fopen('php://output', 'w');
            
            fputs($file, "\xEF\xBB\xBF");
            fputcsv($file, ['ID', 'Party Name', 'Mobile', 'Email', 'Address', 'Land Area', 'Latitude', 'Longitude', 'Assigned Employee']);

            $query->orderBy('id')->chunk(500, function ($parties) use ($file) {
                foreach ($parties as $party) {
                    fputcsv($file, [
                        $party->id,
                        $party->name,
                        $party->mobile ?? '',
                        $party->email ?? '',
                        $party->address ?? '',
                        $party->land_area ?? '',
                        $party->latitude ?? '',
                        $party->longitude ?? '',
                        $party->activeAssignment?->employee?->name_with_role ?? '—'
                    ]);
                }
            });

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Export parties to PDF.
     */
    public function exportPdf(Request $request)
    {
        $search     = $request->input('q');
        $employeeId = $request->input('employee_id');

        $query = Customer::query()->with('activeAssignment.employee');
        DataScope::applyParties($query);

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('name',    'like', "%{$search}%")
                  ->orWhere('mobile', 'like', "%{$search}%")
                  ->orWhere('email',  'like', "%{$search}%");
            });
        }

        if ($employeeId) {
            $query->whereHas('assignments', function ($sq) use ($employeeId) {
                $sq->where('employee_id', $employeeId)->where('is_active', true);
            });
        }

        $parties = $query->orderBy('name')->take(500)->get();

        $pdf = Pdf::loadView('admin.parties.pdf', compact('parties'));
        
        return $pdf->download('parties_export_' . date('Y-m-d_His') . '.pdf');
    }

    /**
     * Export a single party profile to PDF.
     */
    public function exportSinglePdf($id)
    {
        $party = Customer::with(['user', 'transactions', 'visits.user', 'orders.items.product'])->findOrFail($id);
        
        $purchasedProducts = $party->orders->flatMap->items
            ->groupBy('product_id')
            ->map(function ($items) {
                return (object)[
                    'product' => $items->first()->product,
                    'total_quantity' => $items->sum('quantity'),
                    'total_spent' => $items->sum('total'),
                    'times_bought' => $items->count(),
                    'last_purchased' => $items->sortByDesc(fn($item) => $item->order->created_at ?? $item->created_at)->first()->order->created_at ?? null,
                ];
            })
            ->sortByDesc('total_quantity');

        $pdf = Pdf::loadView('admin.parties.single_pdf', compact('party', 'purchasedProducts'));
        return $pdf->download('party_' . str_replace(' ', '_', strtolower($party->name)) . '_' . date('Y-m-d_His') . '.pdf');
    }

    /**
     * Export a single party profile to Excel (CSV).
     */
    public function exportSingleExcel($id)
    {
        $party = Customer::with(['user', 'transactions', 'visits.user', 'orders.items.product'])->findOrFail($id);

        $headers = [
            'Content-Type'        => 'text/csv',
            'Content-Disposition' => 'attachment; filename="party_' . str_replace(' ', '_', strtolower($party->name)) . '_' . date('Y-m-d_His') . '.csv"',
            'Pragma'              => 'no-cache',
            'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
            'Expires'             => '0',
        ];

        $callback = function() use ($party) {
            $file = fopen('php://output', 'w');
            fputs($file, "\xEF\xBB\xBF"); // BOM for UTF-8 in Excel

            // Customer Details Section
            fputcsv($file, ['CUSTOMER DETAILS']);
            fputcsv($file, ['Customer ID', 'Name', 'Email', 'Phone', 'Address', 'Assigned To']);
            fputcsv($file, [
                $party->id,
                $party->name,
                $party->email ?? 'N/A',
                $party->phone ?? 'N/A',
                $party->address ?? 'N/A',
                $party->user->name ?? 'Unassigned'
            ]);
            fputcsv($file, []);

            // KPI Summary Section
            fputcsv($file, ['KPI SUMMARY']);
            fputcsv($file, ['Total Visits', 'Total Orders', 'Total Transactions', 'Lifetime Revenue']);
            fputcsv($file, [
                $party->visits->count(),
                $party->orders->count(),
                $party->transactions->count(),
                '$' . number_format($party->orders->where('status', '!=', 'cancelled')->sum('total_amount'), 2)
            ]);
            fputcsv($file, []);

            // Products Section
            $purchasedProducts = $party->orders->flatMap->items
                ->groupBy('product_id')
                ->map(function ($items) {
                    return (object)[
                        'product' => $items->first()->product,
                        'total_quantity' => $items->sum('quantity'),
                        'total_spent' => $items->sum('total'),
                        'times_bought' => $items->count(),
                        'last_purchased' => $items->sortByDesc(fn($item) => $item->order->created_at ?? $item->created_at)->first()->order->created_at ?? null,
                    ];
                })
                ->sortByDesc('total_quantity');

            fputcsv($file, ['TOP PRODUCTS PURCHASED']);
            fputcsv($file, ['Product Name', 'SKU', 'Times Bought', 'Total Qty', 'Total Spent', 'Last Purchased']);
            foreach ($purchasedProducts as $item) {
                fputcsv($file, [
                    $item->product->name ?? 'Unknown',
                    $item->product->code ?? 'N/A',
                    $item->times_bought,
                    $item->total_quantity,
                    '$' . number_format($item->total_spent, 2),
                    $item->last_purchased ? $item->last_purchased->format('Y-m-d h:i A') : 'N/A'
                ]);
            }
            fputcsv($file, []);

            // Recent Orders Section
            fputcsv($file, ['RECENT ORDERS']);
            fputcsv($file, ['Date', 'Type', 'Status', 'Amount']);
            foreach ($party->orders->sortByDesc('created_at') as $order) {
                fputcsv($file, [
                    $order->created_at->format('Y-m-d'),
                    $order->order_type ?? 'Standard',
                    ucfirst($order->status),
                    '$' . number_format($order->total_amount, 2)
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $employees = DataScope::assignableUsers()->orderBy('name')->get(['id', 'name']);
        $jsonPath = resource_path('data/india_states_districts.json');
        $indiaLocations = file_exists($jsonPath) ? json_decode(file_get_contents($jsonPath), true) : [];
        $categories = ['A', 'B', 'C', 'D'];
        $partyTypes = ['Retailer', 'Distributor', 'Wholesaler', 'End Customer'];

        return view('admin.parties.create', compact('employees', 'indiaLocations', 'categories', 'partyTypes'));
    }

    /**
     * Store a new party.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name'         => ['required', 'string', 'max:255'],
            'mobile'       => ['nullable', 'string', 'max:20'],
            'email'        => ['nullable', 'email', 'max:255'],
            'party_type'   => ['nullable', 'string', 'max:50'],
            'category'     => ['nullable', 'string', 'in:A,B,C,D'],
            'address'      => ['nullable', 'string', 'max:1000'],
            'state'        => ['nullable', 'string', 'max:100'],
            'district'     => ['nullable', 'string', 'max:100'],
            'district_id'  => ['nullable', 'exists:districts,id'],
            'area'         => ['nullable', 'string', 'max:150'],
            'area_id'      => ['nullable', 'exists:areas,id'],
            'user_id'      => ['nullable', 'integer', 'exists:users,id'],
            'land_area'    => ['nullable', 'string', 'max:100'],
            'latitude'     => ['nullable', 'numeric', 'between:-90,90'],
            'longitude'    => ['nullable', 'numeric', 'between:-180,180'],
            'is_active'    => ['nullable', 'boolean'],
            'employee_ids' => ['nullable', 'array'],
            'employee_ids.*' => ['exists:users,id'],
        ]);

        $state = $request->input('state');
        $districtName = $request->input('district');
        $districtId = $request->input('district_id');

        if ($districtId) {
            $district = \App\Models\District::find($districtId);
            if ($district) {
                $districtName = $district->name;
                $state = $state ?: $district->state;
            }
        } elseif (!empty($districtName)) {
            $district = \App\Models\District::firstOrCreate(
                ['name' => trim($districtName), 'state' => $state ?: 'Gujarat'],
                ['is_active' => true]
            );
            $districtId = $district->id;
            $state = $state ?: $district->state;
        }

        $areaName = trim($request->input('area') ?: '');
        $areaId = $request->input('area_id');
        if (!empty($areaName) && $districtId) {
            $area = \App\Models\Area::firstOrCreate([
                'name' => $areaName,
                'district_id' => $districtId,
            ]);
            $areaId = $area->id;
        }

        $validated['state'] = $state;
        $validated['city'] = $districtName;
        $validated['district_id'] = $districtId;
        $validated['area_id'] = $areaId;
        $validated['is_active'] = $request->boolean('is_active', true);
        $validated['approval_status'] = 'approved';
        $validated['submitted_by'] = auth()->id() ?? 1;

        $party = Customer::create(array_filter($validated, function ($k) {
            return !in_array($k, ['employee_ids', 'district', 'area']);
        }, ARRAY_FILTER_USE_KEY));

        // Sync employee assignments, fallback to creator if none specified
        $employeeIds = $request->input('employee_ids', []);
        if (empty($employeeIds) && auth()->id()) {
            $employeeIds = [auth()->id()];
        }
        foreach ($employeeIds as $empId) {
            $assignment = PartyEmployeeMap::create([
                'party_id' => $party->id,
                'employee_id' => $empId,
                'assigned_by' => auth()->id() ?? 1,
                'assigned_at' => now(),
                'is_active' => true,
            ]);
            event(new PartyAssigned($party, $assignment, auth()->user()));
        }

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Party "' . $party->name . '" created successfully!',
                'party' => $party,
                'redirect_url' => route('admin.parties.index'),
            ]);
        }

        return redirect()->route('admin.parties.index')
            ->with('status', 'Party "' . $party->name . '" created successfully!');
    }

    /**
     * Show edit party form.
     */
    public function edit(Request $request, $id)
    {
        $party     = Customer::findOrFail($id);
        $employees = DataScope::assignableUsers()->with('roles')->orderBy('name')->get();

        // Get currently assigned employee IDs
        $assignedEmployeeIds = $party->assignments()
            ->where('is_active', true)
            ->pluck('employee_id')
            ->toArray();

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success'             => true,
                'party'               => $party,
                'assignedEmployeeIds' => $assignedEmployeeIds,
                'employees'           => $employees->map(fn($e) => [
                    'id'        => $e->id,
                    'name'      => $e->name,
                    'role_name' => $e->role_name,
                    'name_with_role' => $e->name_with_role,
                ]),
                'updateUrl'           => route('admin.parties.update', $party->id),
            ]);
        }

        return redirect()->route('admin.parties.index');
    }

    /**
     * Update a party.
     */
    public function update(PartyUpdateRequest $request, $id)
    {
        $party = Customer::findOrFail($id);
        $this->authorize('update', $party);

        $oldValues = $party->only([
            'party_code', 'name', 'owner_name', 'mobile', 'email', 'address',
            'city', 'state', 'pincode', 'party_type', 'category',
            'credit_limit', 'credit_days', 'opening_balance', 'is_active'
        ]);

        $validated = $request->validated();
        if (array_key_exists('credit_days', $validated) && is_null($validated['credit_days'])) {
            $validated['credit_days'] = 0;
        }
        if (array_key_exists('credit_limit', $validated) && is_null($validated['credit_limit'])) {
            $validated['credit_limit'] = 0;
        }

        $party->update($validated);

        // If it was pending, auto-approve it upon saving
        if ($party->approval_status === 'pending') {
            $party->update([
                'approval_status' => 'approved',
                'is_active' => true,
            ]);

            // Activate their assignment to the worker who submitted it
            PartyEmployeeMap::where('party_id', $party->id)
                ->where('employee_id', $party->submitted_by)
                ->update([
                    'is_active' => true,
                    'assigned_by' => auth()->id() ?? 1,
                    'assigned_at' => now(),
                ]);
        }

        // Sync employee assignments
        $newEmployeeIds = $request->input('employee_ids', []);
        
        // Deactivate assignments that are no longer selected
        PartyEmployeeMap::where('party_id', $party->id)
            ->where('is_active', true)
            ->whereNotIn('employee_id', $newEmployeeIds)
            ->update([
                'is_active' => false,
                'unassigned_at' => now(),
            ]);

        // Get currently active employee IDs to avoid creating duplicates
        $currentEmployeeIds = PartyEmployeeMap::where('party_id', $party->id)
            ->where('is_active', true)
            ->pluck('employee_id')
            ->toArray();

        // Create new assignments for newly selected employees
        $employeesToAdd = array_diff($newEmployeeIds, $currentEmployeeIds);
        
        foreach ($employeesToAdd as $empId) {
            $assignment = PartyEmployeeMap::create([
                'party_id' => $party->id,
                'employee_id' => $empId,
                'assigned_by' => auth()->id() ?? 1,
                'assigned_at' => now(),
                'is_active' => true,
            ]);
            event(new PartyAssigned($party, $assignment, auth()->user()));
        }

        $newValues = $party->only([
            'party_code', 'name', 'owner_name', 'mobile', 'email', 'address',
            'city', 'state', 'pincode', 'party_type', 'category',
            'credit_limit', 'credit_days', 'opening_balance', 'is_active'
        ]);

        event(new PartyUpdated($party, $oldValues, $newValues, auth()->user()));

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Party updated successfully',
                'party' => $party->fresh(['activeAssignment.employee']),
            ]);
        }

        return redirect()->route('admin.parties.index')
            ->with('status', 'Party "' . $party->name . '" updated successfully!');
    }

    /**
     * Delete a party.
     */
    public function destroy(Request $request, $id)
    {
        $party = Customer::findOrFail($id);
        $this->authorize('delete', $party);

        $name = $party->name;

        DB::beginTransaction();
        try {
            PartyEmployeeMap::where('party_id', $party->id)->delete();
            $party->delete();
            DB::commit();

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => "Party \"{$name}\" deleted successfully.",
                ]);
            }

            return redirect()->route('admin.parties.index')
                ->with('status', "Party \"{$name}\" deleted successfully!");
        } catch (\Exception $e) {
            DB::rollBack();
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Failed to delete party: ' . $e->getMessage(),
                ], 500);
            }
            return back()->withErrors(['error' => 'Failed to delete party.']);
        }
    }


    /**
     * Bulk assign parties to a field worker.
     */
    public function bulkAssign(PartyAssignRequest $request)
    {
        $this->authorize('assign', Customer::class);

        $validated = $request->validated();
        $partyIds   = $validated['party_ids'];
        $employeeId = $validated['employee_id'];
        $assignedBy = auth()->id();

        // Scope check: ensure target employee is within assignable scope
        $assignable = DataScope::assignableUsers()->pluck('id')->toArray();
        if (!empty($assignable) && !in_array($employeeId, $assignable)) {
            abort(403, 'You cannot assign parties to this employee.');
        }

        DB::beginTransaction();
        try {
            $assignedCount = 0;
            $skippedCount = 0;

            foreach ($partyIds as $partyId) {
                $party = Customer::find($partyId);
                if (!$party) {
                    $skippedCount++;
                    continue;
                }

                // Check if already assigned to same employee
                $existingAssignment = PartyEmployeeMap::where('party_id', $partyId)
                    ->where('employee_id', $employeeId)
                    ->where('is_active', true)
                    ->first();

                if ($existingAssignment) {
                    $skippedCount++;
                    continue;
                }

                // Deactivate current assignment
                PartyEmployeeMap::where('party_id', $partyId)
                    ->where('is_active', true)
                    ->update([
                        'is_active' => false,
                        'unassigned_at' => now(),
                    ]);

                // Create new assignment
                $assignment = PartyEmployeeMap::create([
                    'party_id' => $partyId,
                    'employee_id' => $employeeId,
                    'assigned_by' => $assignedBy,
                    'assigned_at' => now(),
                    'is_active' => true,
                ]);

                event(new PartyAssigned($party, $assignment, auth()->user()));
                $assignedCount++;
            }

            DB::commit();

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => "Successfully assigned {$assignedCount} parties. Skipped {$skippedCount}.",
                    'assigned' => $assignedCount,
                    'skipped' => $skippedCount,
                ]);
            }

            return redirect()->back()
                ->with('status', "Successfully assigned {$assignedCount} parties. Skipped {$skippedCount}.");

        } catch (\Exception $e) {
            DB::rollBack();
            
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Assignment failed: ' . $e->getMessage(),
                ], 500);
            }

            return redirect()->back()
                ->withErrors(['error' => 'Assignment failed: ' . $e->getMessage()]);
        }
    }

    /**
     * Get assignment history for a party.
     */
    public function assignmentHistory($id)
    {
        $party = Customer::findOrFail($id);
        $this->authorize('view', $party);

        $history = PartyEmployeeMap::where('party_id', $id)
            ->with(['employee', 'assignedBy'])
            ->orderBy('assigned_at', 'desc')
            ->get();

        if (request()->expectsJson()) {
            return response()->json([
                'success' => true,
                'party' => $party,
                'history' => $history->map(function ($record) {
                    return [
                        'id' => $record->id,
                        'employee' => [
                            'id' => $record->employee->id,
                            'name' => $record->employee->name,
                            'employee_id' => $record->employee->employee_id,
                        ],
                        'assigned_by' => $record->assignedBy ? $record->assignedBy->name : 'System',
                        'assigned_at' => $record->assigned_at->format('M d, Y h:i A'),
                        'unassigned_at' => $record->unassigned_at ? $record->unassigned_at->format('M d, Y h:i A') : null,
                        'is_active' => $record->is_active,
                        'duration_days' => $record->unassigned_at ? $record->assigned_at->diffInDays($record->unassigned_at) : $record->assigned_at->diffInDays(now()),
                    ];
                }),
            ]);
        }

        return view('admin.parties.assignment-history', compact('party', 'history'));
    }

    // ─── BULK IMPORT (Original CSV - PRESERVED) ────────────────────────────────

    public function downloadTemplate()
    {
        // ✨ ENHANCED: Support both CSV and Excel download
        $format = request()->get('format', 'csv'); // Default to CSV for backward compatibility
        
        if ($format === 'excel' || $format === 'xlsx') {
            return $this->downloadExcelTemplate();
        }
        
        // Original CSV template (preserved for backward compatibility)
        $headers = [
            'Content-Type'        => 'text/csv',
            'Content-Disposition' => 'attachment; filename="parties_import_template.csv"',
            'Pragma'              => 'no-cache',
            'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
            'Expires'             => '0',
        ];

        $rows = [
            ['party_code', 'name', 'owner_name', 'mobile', 'email', 'address', 'district', 'area', 'city', 'state', 'pincode', 'party_type', 'category', 'credit_limit', 'credit_days', 'opening_balance', 'is_active', 'land_area', 'latitude', 'longitude', 'employee_email'],
            ['PTY-001', 'ABC Traders', 'John Doe', '9876543210', 'abc@example.com', '123 MG Road', 'Ahmedabad', 'Sanand GIDC', 'Sanand', 'Gujarat', '382110', 'Retailer', 'A', '50000', '30', '1500', '1', '500 sqft', '19.0760', '72.8777', 'employee@company.com'],
        ];

        $callback = function () use ($rows) {
            $handle = fopen('php://output', 'w');
            foreach ($rows as $row) {
                fputcsv($handle, $row);
            }
            fclose($handle);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * ✨ NEW: Download Excel template with better formatting.
     */
    protected function downloadExcelTemplate()
    {
        try {
            return \Maatwebsite\Excel\Facades\Excel::download(
                new \App\Exports\PartiesTemplateExport(),
                'parties_import_template.xlsx'
            );
        } catch (\Exception $e) {
            // Fallback to CSV if Excel generation fails
            return redirect()->route('admin.parties.download-template', ['format' => 'csv'])
                ->with('warning', 'Excel template generation failed. Downloaded CSV instead.');
        }
    }

    public function bulkImportForm()
    {
        $employees = DataScope::assignableUsers()->with('roles')->orderBy('name')->get();
        return view('admin.parties.bulk-import', compact('employees'));
    }

    /**
     * Preview bulk import - shows column mapping and first 10 rows
     */
    public function bulkImportPreview(Request $request)
    {
        $request->validate([
            'csv_file' => ['required', 'file', 'mimes:csv,txt,xlsx,xls', 'max:10240'],
        ]);

        $file = $request->file('csv_file');
        $extension = strtolower($file->getClientOriginalExtension());

        // Read file
        $allRows = [];
        if (in_array($extension, ['xlsx', 'xls'])) {
            try {
                $allRows = \Maatwebsite\Excel\Facades\Excel::toArray(new \Maatwebsite\Excel\Concerns\ToArray(), $file)[0] ?? [];
            } catch (\Exception $e) {
                return back()->withErrors(['csv_file' => 'Failed to read Excel file: ' . $e->getMessage()]);
            }
        } else {
            $handle = fopen($file->getRealPath(), 'r');
            if (!$handle) {
                return back()->withErrors(['csv_file' => 'Failed to open CSV file.']);
            }
            while (($row = fgetcsv($handle)) !== false) {
                $allRows[] = $row;
            }
            fclose($handle);
        }

        if (empty($allRows)) {
            return back()->withErrors(['csv_file' => 'The uploaded file appears to be empty.']);
        }

        // Extract header
        $rawHeader = $allRows[0];
        $header = array_map(
            fn($h) => strtolower(trim(str_replace(["\xEF\xBB\xBF", "\r", "\n", ' ', '_', '-'], '', $h))),
            $rawHeader
        );

        // Detect column mapping
        $columnMapping = $this->detectColumnMapping($header);

        // Load JSON and validate districts
        $jsonData = $this->loadJsonData();
        $validation = $this->validateDistricts($allRows, $columnMapping, $jsonData);

        // Store file temporarily and return preview
        $tempPath = $file->store('temp-imports');
        
        // Get first 10 data rows for preview
        $previewRows = array_slice($allRows, 1, 10);

        $employees = \App\Models\User::where('is_active', true)->orderBy('name')->get(['id', 'name', 'email']);

        return view('admin.parties.bulk-import-preview', [
            'rawHeader' => $rawHeader,
            'columnMapping' => $columnMapping,
            'previewRows' => $previewRows,
            'totalRows' => count($allRows) - 1,
            'tempPath' => $tempPath,
            'employees' => $employees,
            'validation' => $validation,  // Add validation results
        ]);
    }

    public function bulkImport(Request $request)
    {
        $request->validate([
            'temp_file_path'     => ['required', 'string'],
            'assign_employee_id' => ['nullable', 'integer', 'exists:users,id'],
            'duplicate_handling' => ['required', 'in:skip,update'],
        ]);

        // Get file from temp storage
        $tempPath = $request->input('temp_file_path');
        if (!Storage::exists($tempPath)) {
            return back()->withErrors(['error' => 'Temporary file not found. Please upload again.']);
        }

        $file = Storage::path($tempPath);
        $extension = pathinfo($tempPath, PATHINFO_EXTENSION);
        
        $globalEmployeeId  = $request->input('assign_employee_id');
        $duplicateHandling = $request->input('duplicate_handling', 'skip');

        $emailToId = User::pluck('id', 'email')->toArray();
        $districts = \App\Models\District::all();
        $districtByName = $districts->keyBy(fn($d) => strtolower(trim($d->name)));
        $districtByCode = $districts->whereNotNull('code')->keyBy(fn($d) => strtolower(trim($d->code)));

        // Load All-India official states and districts for auto-linking
        $jsonPath = resource_path('data/india_states_districts.json');
        $indiaLocations = file_exists($jsonPath) ? json_decode(file_get_contents($jsonPath), true) : [];
        $officialDistrictsMap = [];
        foreach ($indiaLocations as $loc) {
            $stateName = $loc['state'];
            foreach ($loc['districts'] as $distName) {
                $officialDistrictsMap[strtolower(trim($distName))] = [
                    'district' => $distName,
                    'state'    => $stateName,
                ];
            }
        }

        // ═══════════════════════════════════════════════════════════════════════════
        // ✨ ENHANCED: Support both CSV and Excel with flexible column mapping
        // ═══════════════════════════════════════════════════════════════════════════
        $allRows = [];
        
        if (in_array($extension, ['xlsx', 'xls'])) {
            // Excel file - use Laravel Excel package
            try {
                $allRows = \Maatwebsite\Excel\Facades\Excel::toArray(new \Maatwebsite\Excel\Concerns\ToArray(), $file)[0] ?? [];
            } catch (\Exception $e) {
                Storage::delete($tempPath);
                return back()->withErrors(['csv_file' => 'Failed to read Excel file: ' . $e->getMessage()]);
            }
        } else {
            // CSV file - use original logic
            $handle = fopen($file, 'r');
            if (!$handle) {
                Storage::delete($tempPath);
                return back()->withErrors(['csv_file' => 'Failed to open CSV file.']);
            }
            while (($row = fgetcsv($handle)) !== false) {
                $allRows[] = $row;
            }
            fclose($handle);
        }

        if (empty($allRows)) {
            return back()->withErrors(['csv_file' => 'The uploaded file appears to be empty.']);
        }

        // Extract and normalize header row
        $rawHeader = $allRows[0];
        $header = array_map(
            fn($h) => strtolower(trim(str_replace(["\xEF\xBB\xBF", "\r", "\n", ' ', '_', '-'], '', $h))),
            $rawHeader
        );

        // ✨ SMART COLUMN MAPPING: Detect column names flexibly (not by position)
        $columnMapping = $this->detectColumnMapping($header);
        
        // Validate required fields exist
        if (!isset($columnMapping['name'])) {
            return back()->withErrors(['csv_file' => 'CSV/Excel must contain a "Name" column (or similar: Party Name, Dealer Name, Customer Name).']);
        }

        // ✨ AUTO-FIX DISTRICT SPELLINGS: Apply corrections if user clicked "Auto-fix All"
        if ($request->input('apply_corrections')) {
            $jsonData = $this->loadJsonData();
            $validation = $this->validateDistricts($allRows, $columnMapping, $jsonData);
            
            // Apply corrections to invalid rows
            if (isset($columnMapping['district'])) {
                $districtColumnIndex = $columnMapping['district'];
                
                foreach ($validation['invalidRows'] as $issue) {
                    $rowIndex = $issue['row_number'] - 1; // Convert to 0-based index
                    
                    // Replace wrong district with suggested one
                    if (isset($allRows[$rowIndex]) && $issue['suggested_district']) {
                        $allRows[$rowIndex][$districtColumnIndex] = $issue['suggested_district'];
                    }
                }
            }
        }

        $created = 0; $updated = 0; $skipped = 0;
        $rowErrors = []; $rowNum = 1;

        DB::beginTransaction();
        try {
            // Skip header row and process data rows
            foreach (array_slice($allRows, 1) as $row) {
                $rowNum++;
                
                // Map row data to standardized field names using detected column mapping
                $data = [];
                foreach ($columnMapping as $standardField => $excelColumnIndex) {
                    $data[$standardField] = isset($row[$excelColumnIndex]) ? trim($row[$excelColumnIndex]) : '';
                }

                $name = $data['name'] ?? '';
                if ($name === '') continue;

                $districtInput = trim($data['district'] ?? '');
                $cityInput     = trim($data['city'] ?? '');
                $areaInput     = trim($data['area'] ?? '');
                $stateVal      = ($data['state'] ?? '') !== '' ? trim($data['state']) : null;
                $pincodeVal    = ($data['pincode'] ?? '') !== '' ? trim($data['pincode']) : null;

                // 1. Try to match against existing DB districts first
                $matchedDistrict = null;
                if ($districtInput !== '') {
                    $matchedDistrict = $districtByName->get(strtolower($districtInput))
                        ?? $districtByCode->get(strtolower($districtInput));
                }
                if (!$matchedDistrict && $cityInput !== '') {
                    $matchedDistrict = $districtByName->get(strtolower($cityInput));
                }

                // 2. If not yet in DB, auto-match from official india_states_districts.json
                if (!$matchedDistrict) {
                    $candidateKey = strtolower($districtInput ?: $cityInput);
                    if ($candidateKey !== '' && isset($officialDistrictsMap[$candidateKey])) {
                        $matchedOfficial = $officialDistrictsMap[$candidateKey];
                        $matchedState = $stateVal ?: $matchedOfficial['state'];
                        $matchedDistrict = \App\Models\District::firstOrCreate(
                            ['name' => $matchedOfficial['district'], 'state' => $matchedState],
                            ['is_active' => true]
                        );
                        $districtByName->put(strtolower($matchedDistrict->name), $matchedDistrict);
                    }
                }

                // 3. Fallback: if district/city is provided but not in JSON list, auto-create so district_id is NEVER null
                if (!$matchedDistrict && ($districtInput !== '' || $cityInput !== '')) {
                    $customDistName = $districtInput ?: $cityInput;
                    $matchedDistrict = \App\Models\District::firstOrCreate(
                        ['name' => $customDistName, 'state' => $stateVal ?: 'Gujarat'],
                        ['is_active' => true]
                    );
                    $districtByName->put(strtolower($matchedDistrict->name), $matchedDistrict);
                }

                $districtId = null;
                $areaId = null;

                if ($matchedDistrict) {
                    $districtId = $matchedDistrict->id;
                    if (empty($stateVal)) {
                        $stateVal = $matchedDistrict->state;
                    }
                    if ($areaInput !== '') {
                        $matchedArea = \App\Models\Area::firstOrCreate([
                            'name'        => $areaInput,
                            'district_id' => $matchedDistrict->id,
                        ], [
                            'pincode'   => $pincodeVal,
                            'is_active' => true,
                        ]);
                        $areaId = $matchedArea->id;
                        if (empty($pincodeVal) && !empty($matchedArea->pincode)) {
                            $pincodeVal = $matchedArea->pincode;
                        }
                    }
                }

                $attributes = [
                    'party_code'      => ($data['party_code'] ?? '') !== '' ? $data['party_code'] : null,
                    'name'            => $name,
                    'owner_name'      => ($data['owner_name'] ?? '') !== '' ? $data['owner_name'] : null,
                    'mobile'          => ($data['mobile'] ?? '') !== '' ? $data['mobile'] : null,
                    'email'           => ($data['email'] ?? '') !== '' ? $data['email'] : null,
                    'address'         => ($data['address'] ?? '') !== '' ? $data['address'] : null,
                    'district_id'     => $districtId,
                    'area_id'         => $areaId,
                    'city'            => $cityInput !== '' ? $cityInput : ($matchedDistrict ? $matchedDistrict->name : null),
                    'state'           => $stateVal,
                    'pincode'         => $pincodeVal,
                    'party_type'      => ($data['party_type'] ?? '') !== '' ? $data['party_type'] : 'Retailer',
                    'category'        => ($data['category'] ?? '') !== '' ? $data['category'] : null,
                    'credit_limit'    => ($data['credit_limit'] ?? '') !== '' ? (float) $data['credit_limit'] : 0,
                    'credit_days'     => ($data['credit_days'] ?? '') !== '' ? (int) $data['credit_days'] : 0,
                    'opening_balance' => ($data['opening_balance'] ?? '') !== '' ? (float) $data['opening_balance'] : 0,
                    'is_active'       => ($data['is_active'] ?? '') !== '' ? (bool) $data['is_active'] : true,
                    'approval_status' => 'approved',
                    'submitted_by'    => auth()->id() ?? 1,
                    'land_area'       => ($data['land_area'] ?? '') !== '' ? $data['land_area'] : null,
                    'latitude'        => ($data['latitude'] ?? '') !== '' ? (float) $data['latitude'] : null,
                    'longitude'       => ($data['longitude'] ?? '') !== '' ? (float) $data['longitude'] : null,
                ];

                $userId = $globalEmployeeId;
                if (!empty($data['employee_email'])) {
                    $empEmail = trim($data['employee_email']);
                    if (isset($emailToId[$empEmail])) {
                        $userId = $emailToId[$empEmail];
                    } else {
                        $rowErrors[] = "Row {$rowNum}: employee email \"{$empEmail}\" not found.";
                    }
                }
                
                if ($userId) {
                    $attributes['user_id'] = $userId;
                }

                $existing = Customer::where('name', $name)->first();

                if ($existing) {
                    if ($duplicateHandling === 'skip') {
                        $skipped++;
                        continue;
                    }
                    $existing->update($attributes);
                    $partyId = $existing->id;
                    $updated++;
                } else {
                    $newParty = Customer::create($attributes);
                    $partyId = $newParty->id;
                    $created++;
                }

                if ($userId) {
                    $currentAssignment = PartyEmployeeMap::where('party_id', $partyId)
                        ->where('is_active', true)
                        ->first();
                        
                    if (!$currentAssignment || $currentAssignment->employee_id !== $userId) {
                        PartyEmployeeMap::where('party_id', $partyId)->update(['is_active' => false]);
                        PartyEmployeeMap::create([
                            'party_id' => $partyId,
                            'employee_id' => $userId,
                            'assigned_by' => auth()->id() ?? 1,
                            'assigned_at' => now(),
                            'is_active' => true,
                        ]);
                    }
                }
            }
            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            Storage::delete($tempPath);
            return back()->withErrors(['csv_file' => 'Import failed: ' . $e->getMessage()]);
        }
        
        // Clean up temp file
        Storage::delete($tempPath);
        
        return redirect()->route('admin.parties.bulk-import')
            ->with('import_result', ['created' => $created, 'updated' => $updated, 'skipped' => $skipped, 'errors' => $rowErrors])
            ->with('status', "Import complete — {$created} created, {$updated} updated, {$skipped} skipped.");
    }

    /**
     * ✨ SMART COLUMN DETECTION: Maps flexible Excel/CSV column names to database fields.
     * Supports aliases and variations (e.g., "Mobile", "Phone", "Contact Number" all map to "mobile").
     */
    protected function detectColumnMapping(array $normalizedHeaders): array
    {
        // Define field aliases (case-insensitive, space/underscore-insensitive)
        $fieldAliases = [
            'party_code' => ['partycode', 'code', 'partyid', 'dealercode', 'customercode', 'pty'],
            'name' => ['name', 'partyname', 'dealername', 'customername', 'party', 'dealer', 'customer'],
            'owner_name' => ['ownername', 'owner', 'proprietor', 'contactperson'],
            'mobile' => ['mobile', 'phone', 'contact', 'mobilenumber', 'phonenumber', 'contactnumber', 'cellphone'],
            'email' => ['email', 'emailaddress', 'e-mail', 'mail'],
            'address' => ['address', 'fulladdress', 'location', 'addr'],
            'district' => ['district', 'districtname', 'dist'],
            'area' => ['area', 'areaname', 'beat', 'territory'],
            'city' => ['city', 'town', 'cityname'],
            'state' => ['state', 'province', 'statename'],
            'pincode' => ['pincode', 'pin', 'postalcode', 'zip', 'zipcode'],
            'party_type' => ['partytype', 'type', 'customertype', 'dealertype'],
            'category' => ['category', 'grade', 'class', 'cat'],
            'credit_limit' => ['creditlimit', 'credit', 'limit', 'creditamt'],
            'credit_days' => ['creditdays', 'days', 'paymentterms', 'terms'],
            'opening_balance' => ['openingbalance', 'balance', 'openbal', 'opening'],
            'is_active' => ['isactive', 'active', 'status', 'enabled'],
            'land_area' => ['landarea', 'area', 'size', 'sqft'],
            'latitude' => ['latitude', 'lat'],
            'longitude' => ['longitude', 'long', 'lng', 'lon'],
            'employee_email' => ['employeeemail', 'assignedto', 'salesperson', 'repemail', 'employeemail', 'empemail', 'emplemail'],
        ];

        $mapping = [];

        foreach ($normalizedHeaders as $index => $normalizedHeader) {
            foreach ($fieldAliases as $standardField => $aliases) {
                foreach ($aliases as $alias) {
                    // Exact match or contains match
                    if ($normalizedHeader === $alias || str_contains($normalizedHeader, $alias) || str_contains($alias, $normalizedHeader)) {
                        // Store the column INDEX (not name) for quick row access
                        if (!isset($mapping[$standardField])) {
                            $mapping[$standardField] = $index;
                            break 2;
                        }
                    }
                }
            }
        }

        return $mapping;
    }

    /**
     * Approve a pending party submitted by a field worker.
     */
    public function approve($id)
    {
        $party = Customer::findOrFail($id);
        $this->authorize('update', $party);

        if ($party->approval_status !== 'pending') {
            return response()->json(['success' => false, 'message' => 'This party is not pending approval.'], 400);
        }

        // Conflict of Interest: Users cannot approve parties they submitted themselves (unless Super Admin)
        $user = auth()->user();
        $isSuperAdmin = $user->hasRole(['Super Admin', 'super_admin']);
        if (!$isSuperAdmin && $party->submitted_by === $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Conflict of Interest: You cannot approve a party that you submitted yourself.',
            ], 403);
        }

        DB::beginTransaction();
        try {
            // Update party status
            $party->update([
                'approval_status' => 'approved',
                'is_active' => true,
            ]);

            // Activate their assignment to the worker who submitted it
            PartyEmployeeMap::where('party_id', $party->id)
                ->where('employee_id', $party->submitted_by)
                ->update([
                    'is_active' => true,
                    'assigned_by' => auth()->id() ?? 1,
                    'assigned_at' => now(),
                ]);

            DB::commit();

            return response()->json(['success' => true, 'message' => 'Party approved successfully.']);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => 'Failed to approve party.'], 500);
        }
    }

    /**
     * Reject a pending party submitted by a field worker.
     */
    public function reject($id)
    {
        $party = Customer::findOrFail($id);
        $this->authorize('update', $party);

        if ($party->approval_status !== 'pending') {
            return response()->json(['success' => false, 'message' => 'This party is not pending approval.'], 400);
        }

        // Conflict of Interest: Users cannot reject parties they submitted themselves (unless Super Admin)
        $user = auth()->user();
        $isSuperAdmin = $user->hasRole(['Super Admin', 'super_admin']);
        if (!$isSuperAdmin && $party->submitted_by === $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'Conflict of Interest: You cannot reject a party that you submitted yourself.',
            ], 403);
        }

        DB::beginTransaction();
        try {
            // Update party status
            $party->update([
                'approval_status' => 'rejected',
                'is_active' => false,
            ]);

            // Deactivate assignment
            PartyEmployeeMap::where('party_id', $party->id)
                ->where('employee_id', $party->submitted_by)
                ->update([
                    'is_active' => false,
                    'unassigned_at' => now(),
                ]);

            DB::commit();

            return response()->json(['success' => true, 'message' => 'Party rejected successfully.']);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => 'Failed to reject party.'], 500);
        }
    }

    /**
     * Reset / clear party GPS location coordinates so the next check-in auto-captures the correct location.
     */
    public function resetLocation($id)
    {
        $party = Customer::findOrFail($id);
        $this->authorize('update', $party);

        $oldLat = $party->latitude;
        $oldLng = $party->longitude;

        $party->update([
            'latitude' => null,
            'longitude' => null,
        ]);

        AuditLog::logEvent(
            'customer.location_reset',
            $party,
            ['latitude' => $oldLat, 'longitude' => $oldLng],
            ['latitude' => null, 'longitude' => null],
            "Reset GPS coordinates for party {$party->name} to allow fresh auto-capture."
        );

        if (request()->ajax() || request()->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "GPS coordinates for {$party->name} have been reset successfully. The next visit check-in will auto-capture the new location.",
            ]);
        }

        return back()->with('success', "GPS coordinates for {$party->name} have been reset successfully.");
    }

    /**
     * Load JSON data with India states and districts
     */
    protected function loadJsonData()
    {
        $jsonPath = resource_path('data/india_states_districts.json');
        if (file_exists($jsonPath)) {
            return json_decode(file_get_contents($jsonPath), true);
        }
        return [];
    }

    /**
     * Validate districts against JSON and suggest corrections using fuzzy matching
     */
    protected function validateDistricts($allRows, $columnMapping, $jsonData)
    {
        $validRows = [];
        $invalidRows = [];
        
        // Build list of all valid districts from JSON
        $validDistricts = [];
        $districtToState = [];
        foreach ($jsonData as $stateData) {
            foreach ($stateData['districts'] as $district) {
                $validDistricts[] = $district;
                $districtToState[strtolower($district)] = $stateData['state'];
            }
        }
        
        // Skip header row
        $dataRows = array_slice($allRows, 1);
        
        foreach ($dataRows as $index => $row) {
            $districtIndex = $columnMapping['district'] ?? null;
            
            if ($districtIndex === null) {
                $validRows[] = ['row' => $row, 'row_number' => $index + 2];
                continue;
            }
            
            $district = trim($row[$districtIndex] ?? '');
            
            if (empty($district)) {
                $validRows[] = ['row' => $row, 'row_number' => $index + 2];
                continue;
            }
            
            // Check exact match
            if (\App\Helpers\FuzzyMatcher::exactMatch($district, $validDistricts)) {
                $validRows[] = [
                    'row' => $row,
                    'row_number' => $index + 2,
                    'district' => $district,
                    'state' => $districtToState[strtolower($district)] ?? null
                ];
            } else {
                // Find closest match using fuzzy matching
                $match = \App\Helpers\FuzzyMatcher::findClosest($district, $validDistricts, 0.6);
                
                $invalidRows[] = [
                    'row' => $row,
                    'row_number' => $index + 2,
                    'original_district' => $district,
                    'suggested_district' => $match['match'],
                    'suggested_state' => $match['match'] ? ($districtToState[strtolower($match['match'])] ?? null) : null,
                    'confidence' => $match['confidence']
                ];
            }
        }
        
        return [
            'validRows' => $validRows,
            'invalidRows' => $invalidRows,
            'validCount' => count($validRows),
            'invalidCount' => count($invalidRows),
            'allDistricts' => $validDistricts,
            'districtToState' => $districtToState
        ];
    }
}


