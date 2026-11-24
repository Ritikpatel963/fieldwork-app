@extends('admin.layouts.app')
@section('title', 'Add Farmer')
@section('breadcrumb', 'ADMIN / FARMERS / CREATE')
@section('page_title', 'Register New Farmer')

@section('content')

    <div class="max-w-4xl mx-auto">
        <div class="panel">
            <div class="panel-header border-b border-slate-100 pb-4">
                <div class="flex items-center justify-between">
                    <div>
                        <h2 class="text-section-title">New Farmer Registration</h2>
                        <p class="text-caption mt-1">Add agricultural details, contact info, and assign an officer.</p>
                    </div>
                    <x-button href="{{ route('admin.farmers.index') }}" variant="secondary">
                        <x-lucide-arrow-left class="w-4 h-4" />
                        Back to List
                    </x-button>
                </div>
            </div>

            <form action="{{ route('admin.farmers.store') }}" method="POST" class="p-6 space-y-6" x-data="farmerCreateForm()">
                @csrf

                @if($errors->any())
                    <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-sm">
                        <p class="font-semibold mb-1">Please correct the following errors:</p>
                        <ul class="list-disc pl-5 space-y-0.5">
                            @foreach ($errors->all() as $err)
                                <li>{{ $err }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                {{-- Basic & Contact Details --}}
                <div>
                    <h3 class="text-sm font-bold uppercase tracking-wider text-slate-500 mb-3">1. Basic & Contact Details</h3>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="form-label">Farmer Full Name <span class="text-rose-500">*</span></label>
                            <input type="text" name="name" value="{{ old('name') }}" required class="form-input" placeholder="e.g. Ramesh Patel">
                        </div>
                        <div>
                            <label class="form-label">Mobile Number <span class="text-rose-500">*</span></label>
                            <input type="tel" name="mobile" value="{{ old('mobile') }}" required class="form-input" placeholder="e.g. 9876543210">
                        </div>
                        <div>
                            <label class="form-label">Father / Husband Name</label>
                            <input type="text" name="father_or_husband_name" value="{{ old('father_or_husband_name') }}" class="form-input" placeholder="e.g. Manilal Patel">
                        </div>
                        <div>
                            <label class="form-label">Assign Field Officer</label>
                            <select name="employee_id" class="form-input">
                                <option value="">Assign to Me (Default)</option>
                                @foreach ($employees as $emp)
                                    <option value="{{ $emp->id }}" {{ old('employee_id') == $emp->id ? 'selected' : '' }}>
                                        {{ $emp->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>

                {{-- Location Details --}}
                <div class="pt-4 border-t border-slate-100">
                    <h3 class="text-sm font-bold uppercase tracking-wider text-slate-500 mb-3">2. Location & Address</h3>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label class="form-label">District</label>
                            <select name="district_id" x-model="selectedDistrict" @change="onDistrictChange()" class="form-input">
                                <option value="">Select District</option>
                                @foreach ($districts as $d)
                                    <option value="{{ $d->id }}">{{ $d->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="form-label">Area / Beat</label>
                            <select name="area_id" class="form-input">
                                <option value="">Select Area</option>
                                <template x-for="a in availableAreas" :key="a.id">
                                    <option :value="a.id" x-text="a.name"></option>
                                </template>
                            </select>
                        </div>
                        <div>
                            <label class="form-label">Village / Town</label>
                            <input type="text" name="village" value="{{ old('village') }}" class="form-input" placeholder="e.g. Bodeli">
                        </div>
                        <div class="md:col-span-2">
                            <label class="form-label">Full Address / Landmark</label>
                            <input type="text" name="address" value="{{ old('address') }}" class="form-input" placeholder="Plot / Farm address">
                        </div>
                        <div>
                            <label class="form-label">Pincode</label>
                            <input type="text" name="pincode" value="{{ old('pincode') }}" maxlength="10" class="form-input" placeholder="e.g. 391135">
                        </div>
                    </div>
                </div>

                {{-- Agriculture & Farm Profile --}}
                <div class="pt-4 border-t border-slate-100">
                    <h3 class="text-sm font-bold uppercase tracking-wider text-slate-500 mb-3">3. Agricultural & Land Profile</h3>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="form-label">Total Land Size (Acres)</label>
                            <input type="number" step="0.1" min="0" name="total_land_acres" value="{{ old('total_land_acres') }}" class="form-input" placeholder="e.g. 10.5">
                        </div>
                        <div>
                            <label class="form-label">Major Crops</label>
                            <input type="text" name="major_crops" value="{{ old('major_crops') }}" class="form-input" placeholder="e.g. Cotton, Groundnut, Wheat">
                        </div>
                        <div>
                            <label class="form-label">Irrigation Type</label>
                            <select name="irrigation_type" class="form-input">
                                <option value="">Select Irrigation</option>
                                <option value="Drip Irrigation" {{ old('irrigation_type') == 'Drip Irrigation' ? 'selected' : '' }}>Drip Irrigation</option>
                                <option value="Borewell" {{ old('irrigation_type') == 'Borewell' ? 'selected' : '' }}>Borewell</option>
                                <option value="Canal" {{ old('irrigation_type') == 'Canal' ? 'selected' : '' }}>Canal</option>
                                <option value="Sprinkler" {{ old('irrigation_type') == 'Sprinkler' ? 'selected' : '' }}>Sprinkler</option>
                                <option value="Rainfed" {{ old('irrigation_type') == 'Rainfed' ? 'selected' : '' }}>Rainfed (Dryland)</option>
                            </select>
                        </div>
                        <div>
                            <label class="form-label">Soil Type</label>
                            <select name="soil_type" class="form-input">
                                <option value="">Select Soil Type</option>
                                <option value="Black Cotton Soil" {{ old('soil_type') == 'Black Cotton Soil' ? 'selected' : '' }}>Black Cotton Soil</option>
                                <option value="Loamy Soil" {{ old('soil_type') == 'Loamy Soil' ? 'selected' : '' }}>Loamy Soil</option>
                                <option value="Alluvial Soil" {{ old('soil_type') == 'Alluvial Soil' ? 'selected' : '' }}>Alluvial Soil</option>
                                <option value="Sandy Soil" {{ old('soil_type') == 'Sandy Soil' ? 'selected' : '' }}>Sandy Soil</option>
                                <option value="Clay Soil" {{ old('soil_type') == 'Clay Soil' ? 'selected' : '' }}>Clay Soil</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-3 pt-6 border-t border-slate-100">
                    <x-button href="{{ route('admin.farmers.index') }}" variant="secondary">Cancel</x-button>
                    <x-button type="submit" variant="primary">
                        <x-lucide-check class="w-4 h-4" />
                        Save & Register Farmer
                    </x-button>
                </div>
            </form>
        </div>
    </div>

@endsection

@push('scripts')
<script>
function farmerCreateForm() {
    return {
        districtsData: @json($districts),
        selectedDistrict: '{{ old('district_id') }}',
        availableAreas: [],
        init() {
            if (this.selectedDistrict) {
                this.onDistrictChange();
            }
        },
        async onDistrictChange() {
            if (!this.selectedDistrict) {
                this.availableAreas = [];
                return;
            }
            try {
                const res = await fetch(`/admin/locations/areas-by-district/${this.selectedDistrict}`);
                const data = await res.json();
                this.availableAreas = data.areas || data.data || [];
            } catch (e) {
                this.availableAreas = [];
            }
        }
    };
}
</script>
@endpush

