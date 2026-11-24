<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\DayStart;
use App\Models\Order;
use App\Models\Visit;
use App\Services\ActivityNotificationService;
use App\Services\SecureFileUploadService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class VisitController extends Controller
{
    private SecureFileUploadService $uploadService;

    public function __construct(SecureFileUploadService $uploadService)
    {
        $this->uploadService = $uploadService;
    }
    /**
     * Get active visit for the day or list of visits.
     * 
     * PERFORMANCE FIX: Added pagination to handle large daily visit counts
     * - Supports pagination (default 20 visits, max 50)
     * - Optimized with selective column fetching
     * - Handles 100+ daily visits efficiently
     */
    public function index(Request $request)
    {
        $user = $request->user();
        
        // Ensure a day is started
        $dayStart = DayStart::where('user_id', $user->id)
            ->whereDate('date', Carbon::today())
            ->first();

        if (!$dayStart) {
            return response()->json(['success' => false, 'message' => 'Day not started.']);
        }

        // Pagination with reasonable limits (max 50 visits per page)
        $perPage = min(50, max(1, $request->get('per_page', 20)));
        
        // Support for "all visits" if explicitly requested (with safety limit)
        if ($request->get('all') === 'true' || $request->get('all') === '1') {
            // Still enforce a reasonable limit even for "all"
            $visits = Visit::where('day_start_id', $dayStart->id)
                ->with(['party:id,name,mobile,address,city'])
                ->orderByDesc('created_at')
                ->limit(100)
                ->get();

            return response()->json([
                'success' => true,
                'data' => $visits,
                'total' => $visits->count(),
            ]);
        }
        
        // Paginated response (default)
        $visits = Visit::where('day_start_id', $dayStart->id)
            ->with(['party:id,name,mobile,address,city'])
            ->orderByDesc('created_at')
            ->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => $visits->items(),
            'pagination' => [
                'current_page' => $visits->currentPage(),
                'last_page' => $visits->lastPage(),
                'per_page' => $visits->perPage(),
                'total' => $visits->total(),
                'has_more' => $visits->hasMorePages(),
            ],
        ]);
    }

    /**
     * Get active visit for a specific party or farmer.
     */
    public function status(Request $request, $partyId)
    {
        $user = $request->user();
        $dayStart = DayStart::where('user_id', $user->id)
            ->whereDate('date', Carbon::today())
            ->first();

        if (!$dayStart) {
            return response()->json(['success' => false, 'message' => 'Day not started.']);
        }

        $isFarmer = $request->query('visit_type') === 'farmer' || $request->query('type') === 'farmer' || $request->filled('farmer_id');
        $farmerId = $isFarmer ? ($request->query('farmer_id') ?: $partyId) : null;

        if ($isFarmer) {
            // Check if there's an ongoing visit for this farmer
            $activeVisit = Visit::where('day_start_id', $dayStart->id)
                ->where('farmer_id', $farmerId)
                ->where('status', 'pending')
                ->first();

            // Check if there's ANY active visit that is not this farmer
            $otherActiveVisit = Visit::where('day_start_id', $dayStart->id)
                ->where('status', 'pending')
                ->where(function ($q) use ($farmerId) {
                    $q->whereNull('farmer_id')->orWhere('farmer_id', '!=', $farmerId);
                })
                ->first();

            // Recent completed visits with notes for this farmer
            $recentVisitsQuery = Visit::where('farmer_id', $farmerId)
                ->where('status', 'completed')
                ->whereNotNull('notes')
                ->where('notes', '!=', '');

            $totalConsultations = (clone $recentVisitsQuery)->count();

            $recentVisits = $recentVisitsQuery
                ->with('user:id,name')
                ->orderByDesc('check_out_time')
                ->limit(5)
                ->get(['id', 'user_id', 'party_id', 'farmer_id', 'check_in_time', 'check_out_time', 'notes', 'purpose'])
                ->map(function ($v) {
                    $v->source = 'visit';
                    return $v;
                });

            return response()->json([
                'success' => true,
                'active_visit' => $activeVisit,
                'has_other_active_visit' => (bool)$otherActiveVisit,
                'recent_visits' => $recentVisits,
                'total_consultations' => $totalConsultations,
            ]);
        }

        // Check if there's an ongoing visit for this party
        $activeVisit = Visit::where('day_start_id', $dayStart->id)
            ->where('party_id', $partyId)
            ->where('status', 'pending')
            ->first();

        // Check if there's ANY active visit that is not this party
        $otherActiveVisit = Visit::where('day_start_id', $dayStart->id)
            ->where('status', 'pending')
            ->where('party_id', '!=', $partyId)
            ->first();

        // Recent completed visits with notes for this party
        $recentVisitsQuery = Visit::where('party_id', $partyId)
            ->where('status', 'completed')
            ->whereNotNull('notes')
            ->where('notes', '!=', '');

        $totalConsultations = (clone $recentVisitsQuery)->count();

        $recentVisits = $recentVisitsQuery
            ->with('user:id,name')
            ->orderByDesc('check_out_time')
            ->limit(5)
            ->get(['id', 'user_id', 'party_id', 'check_in_time', 'check_out_time', 'notes', 'purpose'])
            ->map(function ($v) {
                $v->source = 'visit';
                return $v;
            });

        // Also fetch recent phone order notes for this party
        $phoneOrdersQuery = Order::where('party_id', $partyId)
            ->where('order_source', 'phone')
            ->whereNotNull('remarks')
            ->where('remarks', '!=', '');

        $phoneOrdersCount = (clone $phoneOrdersQuery)->count();
        $totalConsultations += $phoneOrdersCount;

        $phoneOrders = $phoneOrdersQuery
            ->with('user:id,name')
            ->orderByDesc('created_at')
            ->limit(5)
            ->get(['id', 'user_id', 'party_id', 'created_at', 'remarks', 'order_type', 'total_amount'])
            ->map(function ($o) {
                return (object)[
                    'id'             => 'phone_' . $o->id,
                    'user_id'        => $o->user_id,
                    'party_id'       => $o->party_id,
                    'check_in_time'  => $o->created_at,
                    'check_out_time' => $o->created_at,
                    'notes'          => $o->remarks,
                    'purpose'        => 'Phone Order' . ($o->total_amount > 0 ? ' (₹' . number_format($o->total_amount, 2) . ')' : ''),
                    'source'         => 'phone',
                    'user'           => $o->user,
                ];
            });

        // Merge and sort chronologically descending
        $mergedVisits = $recentVisits->concat($phoneOrders)->sortByDesc(function ($item) {
            return $item->check_out_time ?? $item->check_in_time;
        })->values()->take(5);
                
        return response()->json([
            'success' => true,
            'active_visit' => $activeVisit,
            'has_other_active_visit' => (bool)$otherActiveVisit,
            'recent_visits' => $mergedVisits,
            'total_consultations' => $totalConsultations,
        ]);
    }

    /**
     * Get paginated visit / consultation history for a party or farmer.
     */
    public function partyHistory(Request $request, $partyId)
    {
        $perPage = max(1, min(100, (int) $request->input('per_page', 10)));
        $isFarmer = $request->query('visit_type') === 'farmer' || $request->query('type') === 'farmer' || $request->filled('farmer_id');
        $farmerId = $isFarmer ? ($request->query('farmer_id') ?: $partyId) : null;
        
        $query = $isFarmer
            ? Visit::where('farmer_id', $farmerId)
            : Visit::where('party_id', $partyId);

        $query->where('status', 'completed')
            ->whereNotNull('notes')
            ->where('notes', '!=', '')
            ->with('user:id,name')
            ->orderByDesc('check_out_time');

        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(function ($q) use ($search) {
                $q->where('notes', 'LIKE', "%{$search}%")
                  ->orWhere('purpose', 'LIKE', "%{$search}%");
            });
        }

        $paginated = $query->paginate($perPage, ['id', 'user_id', 'party_id', 'farmer_id', 'check_in_time', 'check_out_time', 'notes', 'purpose']);

        $items = collect($paginated->items())->map(function ($v) {
            $v->source = 'visit';
            return $v;
        });

        return response()->json([
            'success'      => true,
            'data'         => $items,
            'current_page' => $paginated->currentPage(),
            'last_page'    => $paginated->lastPage(),
            'per_page'     => $paginated->perPage(),
            'total'        => $paginated->total(),
            'has_more'     => $paginated->hasMorePages(),
        ]);
    }

    /**
     * Check-in to a party.
     */
    public function checkIn(Request $request)
    {
        $request->validate([
            'visit_type' => 'nullable|string|in:party,farmer',
            'party_id' => 'required_without:farmer_id|nullable|exists:customers,id',
            'farmer_id' => 'required_without:party_id|nullable|exists:farmers,id',
            'lat' => 'nullable|numeric',
            'lng' => 'nullable|numeric',
            'purpose' => 'nullable|string',
            'notes' => 'nullable|string',
            'remarks' => 'nullable|string',
        ]);

        $user = $request->user();
        
        $dayStart = DayStart::where('user_id', $user->id)
            ->whereDate('date', Carbon::today())
            ->first();

        if (!$dayStart) {
            return response()->json(['success' => false, 'message' => 'You must start your day first.'], 400);
        }

        if ($dayStart->day_end_at) {
            return response()->json(['success' => false, 'message' => 'Your day has already ended.'], 400);
        }

        // Ensure user doesn't already have an active visit
        $activeVisit = Visit::where('day_start_id', $dayStart->id)
            ->where('status', 'pending')
            ->first();

        if ($activeVisit) {
            return response()->json(['success' => false, 'message' => 'You already have an ongoing visit.'], 400);
        }

        $visitType = $request->input('visit_type') ?? ($request->filled('farmer_id') ? 'farmer' : 'party');

        if ($visitType === 'farmer') {
            $targetModel = \App\Models\Farmer::findOrFail($request->farmer_id);
            $maxRadius = (int) app(\App\Services\SettingsService::class)->get('farmer_geofence_radius_meters', 1500);
            $targetLabel = 'farmer';
        } else {
            $targetModel = Customer::findOrFail($request->party_id);
            $maxRadius = (int) app(\App\Services\SettingsService::class)->get('geofence_radius_meters', 300);
            $targetLabel = 'party';
        }

        if ($request->lat && $request->lng) {
            $hasCoords = !empty($targetModel->latitude) && !empty($targetModel->longitude) && !((float)$targetModel->latitude == 0.0 && (float)$targetModel->longitude == 0.0);
            if (!$hasCoords) {
                // First visit or after location reset: Auto-capture location
                $targetModel->update([
                    'latitude' => $request->lat,
                    'longitude' => $request->lng,
                ]);
            } else {
                // Enforce configurable geo-fence
                $distance = $this->getDistanceInMeters($request->lat, $request->lng, $targetModel->latitude, $targetModel->longitude);
                if ($distance > $maxRadius) {
                    $metersAway = (int) round($distance);
                    return response()->json([
                        'success'     => false,
                        'message'     => "You are {$metersAway}m away from the {$targetLabel}. You must be within {$maxRadius}m to check in.",
                        'distance'    => $metersAway,
                        'max_allowed' => $maxRadius,
                    ], 403);
                }
            }
        }

        // Handle check_in_photo upload with security validation
        $imagePath = null;
        if ($request->hasFile('check_in_photo')) {
            try {
                $imagePath = $this->uploadService->upload(
                    $request->file('check_in_photo'),
                    'visits/check-in-photos',
                    'image'  // Images only (5MB max)
                );
            } catch (\InvalidArgumentException $e) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage()
                ], 422);
            }
        }

        $visit = Visit::create([
            'user_id' => $user->id,
            'day_start_id' => $dayStart->id,
            'party_id' => $visitType === 'party' ? $request->party_id : null,
            'farmer_id' => $visitType === 'farmer' ? $request->farmer_id : null,
            'visit_type' => $visitType,
            'purpose' => $request->purpose,
            'notes' => $request->notes ?? $request->remarks,
            'check_in_time' => Carbon::now(),
            'check_in_lat' => $request->lat,
            'check_in_lng' => $request->lng,
            'check_in_photo' => $imagePath,
            'status' => 'pending',
        ]);

        ActivityNotificationService::notifyVisitCheckIn($visit);

        return response()->json([
            'success' => true,
            'message' => 'Checked in successfully.',
            'data' => $visit,
        ]);
    }

    /**
     * Check-out from a party.
     */
    public function checkOut(Request $request, $id)
    {
        $request->validate([
            'lat' => 'nullable|numeric',
            'lng' => 'nullable|numeric',
            'remarks' => 'nullable|string',
            'notes' => 'nullable|string',
        ]);

        $user = $request->user();
        
        $visit = Visit::where('id', $id)->where('user_id', $user->id)->firstOrFail();

        if ($visit->status === 'completed') {
            return response()->json(['success' => false, 'message' => 'Visit is already completed.'], 400);
        }

        $notes = $request->filled('notes')
            ? $request->notes
            : ($request->filled('remarks') ? $request->remarks : $visit->notes);

        $visit->update([
            'check_out_time' => Carbon::now(),
            'check_out_lat' => $request->lat,
            'check_out_lng' => $request->lng,
            'notes' => $notes,
            'status' => 'completed',
        ]);

        ActivityNotificationService::notifyVisitCheckOut($visit);

        return response()->json([
            'success' => true,
            'message' => 'Checked out successfully.',
            'data' => $visit,
        ]);
    }

    /**
     * Update consultation notes for an active or completed visit.
     */
    public function updateNotes(Request $request, $id)
    {
        $request->validate([
            'notes' => 'nullable|string',
            'remarks' => 'nullable|string',
        ]);

        $user = $request->user();
        $visit = Visit::where('id', $id)->where('user_id', $user->id)->firstOrFail();

        $oldNotes = $visit->notes;
        $notes = $request->input('notes') ?? $request->input('remarks');

        $visit->update([
            'notes' => $notes,
        ]);

        ActivityNotificationService::notifyVisitNotesUpdated($visit, $oldNotes, $user);

        return response()->json([
            'success' => true,
            'message' => 'Consultation notes updated successfully.',
            'data' => $visit,
        ]);
    }

    /**
     * Calculate distance between two points in meters using Haversine formula.
     */
    private function getDistanceInMeters($lat1, $lon1, $lat2, $lon2)
    {
        $earthRadius = 6371000; // meters

        $latDelta = deg2rad($lat2 - $lat1);
        $lonDelta = deg2rad($lon2 - $lon1);

        $a = sin($latDelta / 2) * sin($latDelta / 2) +
             cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
             sin($lonDelta / 2) * sin($lonDelta / 2);
             
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadius * $c;
    }
}
