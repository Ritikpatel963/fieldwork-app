@extends('admin.layouts.app')
@section('title', 'Edit Farmer - ' . $farmer->name)
@section('breadcrumb', 'ADMIN / FARMERS / EDIT')
@section('page_title', 'Edit Farmer Profile')

@section('content')

    <div class="max-w-4xl mx-auto">
        <div class="panel">
            <div class="panel-header border-b border-slate-100 pb-4">
                <div class="flex items-center justify-between">
                    <div>
                        <div class="flex items-center gap-2">
                            <h2 class="text-section-title">Edit Farmer: {{ $farmer->name }}</h2>
                            <span class="text-xs font-mono font-medium text-slate-500 bg-slate-100 px-2 py-0.5 rounded">{{ $farmer->farmer_code }}</span>
                        </div>
                        <p class="text-caption mt-1">Update agricultural info, assigned officer, and contacts.</p>
                    </div>
                    <x-button href="{{ route('admin.farmers.index') }}" variant="secondary">
                        <x-lucide-arrow-left class="w-4 h-4" />
                        Back to List
                    </x-button>
                </div>
            </div>

            <form action="{{ route('admin.farmers.update', $farmer->id) }}" method="POST" class="p-6 space-y-6" x-data="farmerEditForm()">
                @csrf
                @method('PUT')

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
                            <input type="text" name="name" value="{{ old('name', $farmer->name) }}" required class="form-input">
                        </div>
                        <div>
                            <label class="form-label">Mobile Number <span class="text-rose-500">*</span></label>
                            <input type="tel" name="mobile" value="{{ old('mobile', $farmer->mobile) }}" required class="form-input">
                        </div>
                        <div>
                            <label class="form-label">Father / Husband Name</label>
                            <input type="text" name="father_or_husband_name" value="{{ old('father_or_husband_name', $farmer->father_or_husband_name) }}" class="form-input">
                        </div>
                        <div>
                            <label class="form-label">Assigned Field Officer</label>
                            <select name="employee_id" class="form-input">
                                <option value="">Unassigned</option>
                                @foreach ($employees as $emp)
                                    <option value="{{ $emp->id }}" {{ (old('employee_id', $farmer->activeAssignment?->employee_id) == $emp->id) ? 'selected' : '' }}>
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
                                    <option value="{{ $d->id }}" {{ $farmer->district_id == $d->id ? 'selected' : '' }}>{{ $d->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="form-label">Area / Beat</label>
                            <select name="area_id" class="form-input" x-model="selectedArea">
                                <option value="">Select Area</option>
                                <template x-for="a in availableAreas" :key="a.id">
                                    <option :value="a.id" x-text="a.name" :selected="a.id == selectedArea"></option>
                                </template>
                            </select>
                        </div>
                        <div>
                            <label class="form-label">Village / Town</label>
                            <input type="text" name="village" value="{{ old('village', $farmer->village) }}" class="form-input">
                        </div>
                        <div class="md:col-span-2">
                            <label class="form-label">Full Address / Landmark</label>
                            <input type="text" name="address" value="{{ old('address', $farmer->address) }}" class="form-input">
                        </div>
                        <div>
                            <label class="form-label">Pincode</label>
                            <input type="text" name="pincode" value="{{ old('pincode', $farmer->pincode) }}" maxlength="10" class="form-input">
                        </div>
                    </div>
                </div>

                {{-- Agriculture & Farm Profile --}}
                <div class="pt-4 border-t border-slate-100">
                    <h3 class="text-sm font-bold uppercase tracking-wider text-slate-500 mb-3">3. Agricultural & Land Profile</h3>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="form-label">Total Land Size (Acres)</label>
                            <input type="number" step="0.1" min="0" name="total_land_acres" value="{{ old('total_land_acres', $farmer->total_land_acres) }}" class="form-input">
                        </div>
                        <div>
                            <label class="form-label">Major Crops</label>
                            <input type="text" name="major_crops" value="{{ old('major_crops', $farmer->major_crops) }}" class="form-input">
                        </div>
                        <div>
                            <label class="form-label">Irrigation Type</label>
                            <select name="irrigation_type" class="form-input">
                                <option value="">Select Irrigation</option>
                                @foreach (['Drip Irrigation', 'Borewell', 'Canal', 'Sprinkler', 'Rainfed'] as $irr)
                                    <option value="{{ $irr }}" {{ old('irrigation_type', $farmer->irrigation_type) == $irr ? 'selected' : '' }}>{{ $irr }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="form-label">Soil Type</label>
                            <select name="soil_type" class="form-input">
                                <option value="">Select Soil Type</option>
                                @foreach (['Black Cotton Soil', 'Loamy Soil', 'Alluvial Soil', 'Sandy Soil', 'Clay Soil'] as $soil)
                                    <option value="{{ $soil }}" {{ old('soil_type', $farmer->soil_type) == $soil ? 'selected' : '' }}>{{ $soil }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-3 pt-6 border-t border-slate-100">
                    <x-button href="{{ route('admin.farmers.index') }}" variant="secondary">Cancel</x-button>
                    <x-button type="submit" variant="primary">
                        <x-lucide-check class="w-4 h-4" />
                        Update Farmer Profile
                    </x-button>
                </div>
            </form>
        </div>
    </div>

@endsection

@push('scripts')
<script>
function farmerEditForm() {
    return {
        selectedDistrict: '{{ old('district_id', $farmer->district_id) }}',
        selectedArea: '{{ old('area_id', $farmer->area_id) }}',
        availableAreas: @json($areas),
        async onDistrictChange() {
            if (!this.selectedDistrict) {
                this.availableAreas = [];
                this.selectedArea = '';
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

