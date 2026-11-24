@extends('admin.layouts.app')

@section('title', 'Assignment History - ' . $farmer->name)

@section('content')
<div class="min-h-screen bg-gradient-to-br from-slate-50 to-slate-100 p-6">
    <div class="max-w-6xl mx-auto">

        <!-- Header Section -->
        <div class="mb-8">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 mb-6">
                <div class="flex items-center gap-4">
                    <div class="p-4 bg-emerald-100 rounded-lg shrink-0">
                        <x-lucide-tractor class="w-8 h-8 text-emerald-600" />
                    </div>
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <h1 class="text-3xl font-bold text-slate-900">{{ $farmer->name }}</h1>
                            <span class="font-mono bg-slate-100 text-slate-700 px-2 py-0.5 rounded text-xs font-semibold">{{ $farmer->farmer_code ?? 'N/A' }}</span>
                        </div>
                        <p class="text-slate-600 mt-1 flex items-center gap-3 text-sm flex-wrap">
                            @if($farmer->mobile)
                                <span>📞 <a href="tel:{{ $farmer->mobile }}" class="font-semibold text-slate-800 hover:text-brand-600">{{ $farmer->mobile }}</a></span>
                            @endif
                            @if($farmer->father_or_husband_name)
                                <span>• S/o: <strong class="text-slate-800">{{ $farmer->father_or_husband_name }}</strong></span>
                            @endif
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2 flex-wrap">
                    @can('farmers.edit')
                        <x-button href="{{ route('admin.farmers.edit', $farmer->id) }}" variant="secondary">
                            <x-lucide-edit class="w-4 h-4" />
                            Edit Farmer
                        </x-button>
                    @endcan
                    <x-button href="{{ route('admin.farmers.index') }}" variant="secondary">
                        <x-lucide-arrow-left class="w-4 h-4" />
                        Back to Farmers
                    </x-button>
                </div>
            </div>

            <!-- Farmer Info Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-4 mb-6">
                <div class="bg-white rounded-lg p-4 shadow-sm border border-slate-200">
                    <p class="text-xs uppercase tracking-wider text-slate-500 mb-1 font-semibold">Total Farmland</p>
                    <p class="font-bold text-slate-900 text-lg">
                        {{ $farmer->total_land_acres ? $farmer->total_land_acres . ' Acres' : '—' }}
                    </p>
                </div>
                <div class="bg-white rounded-lg p-4 shadow-sm border border-slate-200">
                    <p class="text-xs uppercase tracking-wider text-slate-500 mb-1 font-semibold">Major Crops</p>
                    <p class="font-semibold text-slate-900 truncate" title="{{ $farmer->major_crops ?? '—' }}">
                        {{ $farmer->major_crops ?? '—' }}
                    </p>
                </div>
                <div class="bg-white rounded-lg p-4 shadow-sm border border-slate-200">
                    <p class="text-xs uppercase tracking-wider text-slate-500 mb-1 font-semibold">Location / Area</p>
                    <p class="font-semibold text-slate-900 truncate">
                        {{ $farmer->area?->name ? $farmer->area->name . ', ' : '' }}{{ $farmer->district?->name ?? '—' }}
                    </p>
                </div>
                <div class="bg-white rounded-lg p-4 shadow-sm border border-slate-200">
                    <p class="text-xs uppercase tracking-wider text-slate-500 mb-1 font-semibold">Status</p>
                    <p>
                        <span class="inline-block px-3 py-1 rounded-full text-xs font-semibold {{ $farmer->is_active ? 'bg-green-100 text-green-700' : 'bg-slate-100 text-slate-700' }}">
                            {{ $farmer->is_active ? 'Active' : 'Inactive' }}
                        </span>
                    </p>
                </div>
            </div>
        </div>

        <!-- Current Assignment Section -->
        @php
            $current = $history->where('is_active', true)->first();
        @endphp

        @if($current && $current->employee)
            <div class="mb-8">
                <div class="bg-white rounded-lg shadow-md border-l-4 border-emerald-500 overflow-hidden">
                    <div class="bg-gradient-to-r from-emerald-50 to-teal-50 px-6 py-4 border-b border-emerald-100">
                        <div class="flex items-center gap-3">
                            <x-lucide-check-circle class="w-6 h-6 text-emerald-600" />
                            <h2 class="text-xl font-bold text-emerald-900">Current Field Officer Assignment</h2>
                        </div>
                    </div>
                    
                    <div class="p-6">
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                            <!-- Employee Info -->
                            <div>
                                <p class="text-xs uppercase tracking-wider text-slate-500 mb-2 font-semibold">Assigned Officer</p>
                                <div class="flex items-center gap-3">
                                    <div class="w-12 h-12 rounded-full bg-gradient-to-br from-emerald-500 to-teal-600 flex items-center justify-center text-white font-bold text-lg shadow-sm">
                                        {{ strtoupper(substr($current->employee->name, 0, 1)) }}
                                    </div>
                                    <div>
                                        <p class="font-bold text-slate-900">{{ $current->employee->name }}</p>
                                        <p class="text-xs text-slate-500 font-mono">{{ $current->employee->employee_id ?? 'Field Officer' }}</p>
                                    </div>
                                </div>
                            </div>

                            <!-- Assignment Date -->
                            <div>
                                <p class="text-xs uppercase tracking-wider text-slate-500 mb-2 font-semibold">Assigned On</p>
                                <p class="font-semibold text-slate-900">{{ $current->assigned_at ? $current->assigned_at->format('M d, Y') : '—' }}</p>
                                <p class="text-sm text-slate-500">{{ $current->assigned_at ? $current->assigned_at->format('h:i A') : '' }}</p>
                            </div>

                            <!-- Duration -->
                            <div>
                                <p class="text-xs uppercase tracking-wider text-slate-500 mb-2 font-semibold">Active Duration</p>
                                <div class="flex items-baseline gap-2">
                                    <p class="text-2xl font-bold text-emerald-600">{{ $current->assigned_at ? $current->assigned_at->diffInDays(now()) : 0 }}</p>
                                    <p class="text-slate-600 text-sm">days (Active)</p>
                                </div>
                            </div>
                        </div>

                        <!-- Assigned By -->
                        <div class="mt-6 pt-6 border-t border-slate-200">
                            <p class="text-xs uppercase tracking-wider text-slate-500 mb-1 font-semibold">Assigned By</p>
                            <p class="font-semibold text-slate-900">{{ $current->assignedBy ? $current->assignedBy->name : 'System' }}</p>
                        </div>
                    </div>
                </div>
            </div>
        @else
            <div class="mb-8 bg-amber-50 border border-amber-200 rounded-lg p-5 flex items-center justify-between gap-4">
                <div class="flex items-center gap-3">
                    <x-lucide-alert-circle class="w-6 h-6 text-amber-600 shrink-0" />
                    <div>
                        <p class="font-bold text-amber-900">Farmer is currently unassigned</p>
                        <p class="text-xs text-amber-700">No field officer is currently assigned to this farmer.</p>
                    </div>
                </div>
            </div>
        @endif

        <!-- Assignment History Timeline -->
        <div class="mb-8">
            <h2 class="text-2xl font-bold text-slate-900 mb-6 flex items-center gap-3">
                <x-lucide-history class="w-6 h-6 text-slate-600" />
                Assignment Timeline
            </h2>

            @if($history->count() > 0)
                <div class="space-y-0">
                    @foreach($history as $index => $assignment)
                        <div class="bg-white border border-slate-200 @if($index === 0) rounded-t-lg @elseif($loop->last) rounded-b-lg border-t-0 @else border-t-0 @endif overflow-hidden hover:shadow-md transition-shadow">
                            <div class="p-6 border-l-4 @class([
                                'border-emerald-500 bg-emerald-50/40' => $assignment->is_active,
                                'border-slate-300 hover:bg-slate-50' => !$assignment->is_active,
                            ])">
                                <div class="flex items-start justify-between mb-4">
                                    <!-- Assignment Info -->
                                    <div class="flex-1">
                                        <div class="flex items-center gap-3 mb-4">
                                            <div class="w-10 h-10 rounded-full @class([
                                                'bg-emerald-100 text-emerald-700' => $assignment->is_active,
                                                'bg-slate-100 text-slate-600' => !$assignment->is_active,
                                            ]) flex items-center justify-center font-bold text-sm">
                                                {{ strtoupper(substr($assignment->employee?->name ?? 'U', 0, 1)) }}
                                            </div>
                                            <div>
                                                <p class="font-bold text-slate-900">{{ $assignment->employee?->name ?? 'Unknown Officer' }}</p>
                                                <p class="text-xs text-slate-500 font-mono">{{ $assignment->employee?->employee_id ?? '' }}</p>
                                            </div>
                                            @if($assignment->is_active)
                                                <span class="inline-flex items-center gap-1 ml-auto px-3 py-1 rounded-full bg-emerald-100 text-emerald-700 text-xs font-semibold">
                                                    <x-lucide-circle-check-big class="w-3.5 h-3.5" />
                                                    Current Active
                                                </span>
                                            @else
                                                <span class="inline-flex items-center gap-1 ml-auto px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-600 text-xs font-medium">
                                                    Completed
                                                </span>
                                            @endif
                                        </div>

                                        <!-- Timeline -->
                                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 ml-13">
                                            <!-- Assigned Date -->
                                            <div>
                                                <p class="text-xs text-slate-500 mb-1 font-semibold uppercase">Assigned On</p>
                                                <p class="font-semibold text-slate-900">{{ $assignment->assigned_at ? $assignment->assigned_at->format('M d, Y') : '—' }}</p>
                                                <p class="text-xs text-slate-500">{{ $assignment->assigned_at ? $assignment->assigned_at->format('h:i A') : '' }}</p>
                                            </div>

                                            <!-- Status / End Date -->
                                            <div>
                                                <p class="text-xs text-slate-500 mb-1 font-semibold uppercase">Assignment State</p>
                                                @if($assignment->is_active)
                                                    <p class="font-semibold text-emerald-700">Currently Active</p>
                                                    <p class="text-xs text-slate-500">Ongoing assignment</p>
                                                @else
                                                    <p class="font-semibold text-slate-700">Reassigned</p>
                                                    <p class="text-xs text-slate-500">Superseded by newer assignment</p>
                                                @endif
                                            </div>

                                            <!-- Duration -->
                                            <div>
                                                <p class="text-xs text-slate-500 mb-1 font-semibold uppercase">Duration</p>
                                                <p class="font-semibold text-slate-900">
                                                    {{ $assignment->assigned_at ? $assignment->assigned_at->diffForHumans(now(), true) : '—' }}
                                                </p>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Assigned By Section -->
                                <div class="ml-13 pt-4 border-t border-slate-200">
                                    <p class="text-xs text-slate-500 mb-1 font-semibold uppercase">Assigned By</p>
                                    <p class="font-semibold text-slate-900">
                                        {{ $assignment->assignedBy ? $assignment->assignedBy->name : 'System' }}
                                    </p>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="bg-white rounded-lg border border-slate-200 p-12 text-center">
                    <x-lucide-inbox class="w-12 h-12 text-slate-400 mx-auto mb-3" />
                    <p class="text-slate-600 font-medium">No assignment history recorded yet.</p>
                    <p class="text-xs text-slate-400 mt-1">When officers are assigned or transferred, their assignment records will appear here.</p>
                </div>
            @endif
        </div>

    </div>
</div>
@endsection

