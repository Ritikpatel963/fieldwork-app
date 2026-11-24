@extends('admin.layouts.app')
@section('title', 'Farmer Profile - ' . $farmer->name)
@section('breadcrumb', 'ADMIN / FARMERS / VIEW')
@section('page_title', $farmer->name)

@section('content')

    <div class="space-y-6">
        {{-- Top Summary Bar --}}
        <div class="panel p-6">
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div class="flex items-start gap-4">
                    <div class="w-14 h-14 rounded-2xl bg-emerald-100 text-emerald-700 flex items-center justify-center font-bold text-2xl shrink-0">
                        🚜
                    </div>
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <h1 class="text-xl font-bold text-slate-900">{{ $farmer->name }}</h1>
                            <span class="text-xs font-mono font-medium text-slate-500 bg-slate-100 px-2 py-0.5 rounded">{{ $farmer->farmer_code }}</span>
                            @if($farmer->is_active)
                                <span class="badge badge-success">Active</span>
                            @else
                                <span class="badge badge-neutral">Inactive</span>
                            @endif
                        </div>
                        <div class="text-sm text-slate-500 mt-1 flex items-center gap-3 flex-wrap">
                            <span>📞 <a href="tel:{{ $farmer->mobile }}" class="text-slate-900 font-semibold hover:text-brand-600">{{ $farmer->mobile }}</a></span>
                            @if($farmer->village)
                                <span>📍 Village: <strong class="text-slate-900">{{ $farmer->village }}</strong></span>
                            @endif
                            @if($farmer->district)
                                <span>Dist: <strong class="text-slate-900">{{ $farmer->district->name }}</strong></span>
                            @endif
                        </div>
                    </div>
                </div>

                <div class="flex items-center gap-2 flex-wrap">
                    @can('farmers.edit')
                        <x-button href="{{ route('admin.farmers.edit', $farmer->id) }}" variant="secondary">
                            <x-lucide-edit class="w-4 h-4" />
                            Edit Profile
                        </x-button>
                        @if($farmer->latitude && $farmer->longitude)
                            <form action="{{ route('admin.farmers.reset-location', $farmer->id) }}" method="POST" onsubmit="return confirm('Are you sure you want to reset GPS coordinates for this farmer? The next visit check-in will auto-capture their accurate farm location.');" class="inline">
                                @csrf
                                <x-button type="submit" variant="secondary" class="border-amber-200 text-amber-700 hover:bg-amber-50">
                                    <x-lucide-rotate-ccw class="w-4 h-4 text-amber-500" />
                                    Reset GPS
                                </x-button>
                            </form>
                        @endif
                    @endcan
                    <x-button href="{{ route('admin.farmers.assignment-history', $farmer->id) }}" variant="secondary">
                        <x-lucide-history class="w-4 h-4" />
                        Assignment History
                    </x-button>
                    <x-button href="{{ route('admin.farmers.index') }}" variant="secondary">
                        <x-lucide-arrow-left class="w-4 h-4" />
                        Back to List
                    </x-button>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            {{-- Left Column: Farm & Contact Information --}}
            <div class="space-y-6">
                {{-- Agriculture Profile Card --}}
                <div class="panel p-5">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-4">Agricultural Profile</h3>
                    <div class="space-y-3.5">
                        <div class="flex justify-between items-center py-2 border-b border-slate-100">
                            <span class="text-sm text-slate-500">Total Farmland</span>
                            <span class="text-sm font-bold text-emerald-700 bg-emerald-50 px-2.5 py-0.5 rounded-full border border-emerald-200">
                                {{ $farmer->total_land_acres ? $farmer->total_land_acres . ' Acres' : 'Not Specified' }}
                            </span>
                        </div>
                        <div class="flex justify-between items-start py-2 border-b border-slate-100">
                            <span class="text-sm text-slate-500">Major Crops</span>
                            <span class="text-sm font-semibold text-slate-900 text-right">{{ $farmer->major_crops ?: '—' }}</span>
                        </div>
                        <div class="flex justify-between items-center py-2 border-b border-slate-100">
                            <span class="text-sm text-slate-500">Irrigation</span>
                            <span class="text-sm font-medium text-slate-800">{{ $farmer->irrigation_type ?: '—' }}</span>
                        </div>
                        <div class="flex justify-between items-center py-2">
                            <span class="text-sm text-slate-500">Soil Type</span>
                            <span class="text-sm font-medium text-slate-800">{{ $farmer->soil_type ?: '—' }}</span>
                        </div>
                    </div>
                </div>

                {{-- Contact & Location Card --}}
                <div class="panel p-5">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-4">Personal & Address Details</h3>
                    <div class="space-y-3 text-sm">
                        @if($farmer->father_or_husband_name)
                            <div>
                                <span class="text-slate-400 text-xs uppercase block">Father / Husband</span>
                                <span class="font-medium text-slate-800">{{ $farmer->father_or_husband_name }}</span>
                            </div>
                        @endif
                        <div>
                            <span class="text-slate-400 text-xs uppercase block">District & Area</span>
                            <span class="font-medium text-slate-800">{{ $farmer->district?->name ?? '—' }} {{ $farmer->area ? '• ' . $farmer->area->name : '' }}</span>
                        </div>
                        <div>
                            <span class="text-slate-400 text-xs uppercase block">Village / Town</span>
                            <span class="font-medium text-slate-800">{{ $farmer->village ?: '—' }}</span>
                        </div>
                        @if($farmer->address)
                            <div>
                                <span class="text-slate-400 text-xs uppercase block">Address</span>
                                <span class="font-medium text-slate-800">{{ $farmer->address }}</span>
                            </div>
                        @endif
                        @if($farmer->latitude && $farmer->longitude)
                            <div class="pt-2">
                                <span class="text-slate-400 text-xs uppercase block">GPS Location</span>
                                <a href="https://maps.google.com/?q={{ $farmer->latitude }},{{ $farmer->longitude }}" target="_blank" class="inline-flex items-center gap-1 text-xs text-brand-600 font-semibold mt-0.5 hover:underline">
                                    <x-lucide-map-pin class="w-3.5 h-3.5" />
                                    {{ $farmer->latitude }}, {{ $farmer->longitude }} (View Map)
                                </a>
                            </div>
                        @endif
                    </div>
                </div>

                {{-- Assigned Officer Card --}}
                <div class="panel p-5">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-4">Assigned Field Officer</h3>
                    @if($farmer->activeAssignment && $farmer->activeAssignment->employee)
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-full bg-indigo-100 text-indigo-700 font-bold flex items-center justify-center shrink-0">
                                {{ substr($farmer->activeAssignment->employee->name, 0, 1) }}
                            </div>
                            <div>
                                <div class="font-semibold text-slate-900">{{ $farmer->activeAssignment->employee->name }}</div>
                                <div class="text-xs text-slate-500">ID: {{ $farmer->activeAssignment->employee->employee_id ?? 'N/A' }} • Assigned on {{ $farmer->activeAssignment->assigned_at?->format('d M Y') }}</div>
                            </div>
                        </div>
                    @else
                        <div class="text-sm text-amber-700 bg-amber-50 p-3 rounded-lg border border-amber-200">
                            Currently unassigned to any field officer.
                        </div>
                    @endif
                </div>
            </div>

            {{-- Right Column: Visits Timeline & Assignment History --}}
            <div class="lg:col-span-2 space-y-6">
                {{-- Visits Timeline --}}
                <div class="panel">
                    <div class="panel-header border-b border-slate-100 p-5">
                        <div class="flex items-center justify-between">
                            <h3 class="font-semibold text-slate-950 flex items-center gap-2">
                                <span>Field Visits</span>
                                <span class="badge badge-neutral text-xs">{{ count($farmer->visits) }}</span>
                            </h3>
                        </div>
                    </div>

                    <div class="p-5">
                        @if(count($farmer->visits) > 0)
                            <div class="space-y-4">
                                @foreach ($farmer->visits as $v)
                                    <div class="p-4 rounded-xl border border-slate-200 bg-slate-50/50 hover:bg-white transition-colors">
                                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-slate-200/60 pb-2.5 mb-2.5">
                                            <div class="flex items-center gap-2">
                                                <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                                                <span class="font-semibold text-sm text-slate-900">{{ $v->user?->name ?? 'Field Worker' }}</span>
                                                <span class="text-xs text-slate-400">• {{ $v->check_in_time?->format('d M Y, h:i A') }}</span>
                                            </div>
                                            <span class="badge badge-success text-xs">{{ ucfirst($v->status) }}</span>
                                        </div>

                                        @if($v->notes)
                                            <p class="text-sm text-slate-700 bg-white p-3 rounded-lg border border-slate-200">
                                                {{ $v->notes }}
                                            </p>
                                        @endif

                                        @if($v->check_in_photo)
                                            <div class="mt-3">
                                                <a href="{{ asset('storage/' . ltrim($v->check_in_photo, '/')) }}" target="_blank" class="inline-flex items-center gap-1.5 text-xs text-brand-600 font-semibold hover:underline">
                                                    <x-lucide-image class="w-3.5 h-3.5" />
                                                    View Field Visit Photo
                                                </a>
                                            </div>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <div class="text-center py-8 text-slate-400 text-sm">
                                No field visits recorded for this farmer yet.
                            </div>
                        @endif
                    </div>
                </div>

                {{-- Assignment History --}}
                @if(count($farmer->assignments) > 1)
                <div class="panel p-5">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-3">Officer Assignment History</h3>
                    <div class="space-y-2">
                        @foreach ($farmer->assignments as $map)
                            <div class="flex items-center justify-between text-xs py-2 border-b border-slate-100 last:border-0">
                                <div class="flex items-center gap-2">
                                    <span class="font-medium text-slate-800">{{ $map->employee?->name ?? 'Unknown' }}</span>
                                    @if($map->is_active)
                                        <span class="badge badge-success text-[10px] px-1.5 py-0">Current</span>
                                    @endif
                                </div>
                                <span class="text-slate-400">{{ $map->assigned_at?->format('d M Y') }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
                @endif
            </div>
        </div>
    </div>

@endsection

