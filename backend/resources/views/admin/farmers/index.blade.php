@extends('admin.layouts.app')
@section('title', 'Farmer Master')
@section('breadcrumb', 'ADMIN / FARMERS')
@section('page_title', 'Farmer Master')

@section('content')

    @if(session('status'))
        <div class="mb-5 flex items-center gap-3 rounded-xl border border-green-200 bg-success-bg px-4 py-3">
            <x-lucide-check-circle class="w-5 h-5 text-success-text shrink-0" />
            <p class="text-sm font-medium text-success-text">{{ session('status') }}</p>
        </div>
    @endif

    <div class="panel">
        {{-- Header --}}
        <div class="panel-header">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <h2 class="text-section-title">Manage Farmers</h2>
                    <p class="text-caption mt-1">View, search, filter, and assign farmers to field officers.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    @can('farmers.view')
                        <x-button href="{{ route('admin.farmers.export') }}" variant="secondary"
                            class="border-brand-200 text-brand-700 hover:bg-brand-50">
                            <x-lucide-download class="w-4 h-4" />
                            Export CSV
                        </x-button>
                    @endcan
                    @can('farmers.assign')
                        <x-button x-data @click="$dispatch('open-bulk-assign-modal')" variant="secondary"
                            class="border-brand-200 text-brand-700 hover:bg-brand-50">
                            <x-lucide-users class="w-4 h-4" />
                            Bulk Assign
                        </x-button>
                    @endcan
                    @can('farmers.create')
                        <x-button href="{{ route('admin.farmers.bulk-import') }}" variant="secondary"
                            class="border-brand-200 text-brand-700 hover:bg-brand-50">
                            <x-lucide-upload class="w-4 h-4" />
                            Bulk Import
                        </x-button>
                    @endcan
                    @can('farmers.create')
                        <x-button href="{{ route('admin.farmers.create') }}" variant="primary">
                            <x-lucide-plus class="w-4 h-4" />
                            Add Farmer
                        </x-button>
                    @endcan
                </div>
            </div>

            {{-- Filters Bar (Identical to Parties) --}}
            <div id="farmer-filters" x-data="{
                search: '',
                districtId: '',
                areaId: '',
                employeeId: '',
                crop: '',
                status: '',
                resetFilters() {
                    this.search = '';
                    this.districtId = '';
                    this.areaId = '';
                    this.employeeId = '';
                    this.crop = '';
                    this.status = '';
                    if (window.farmerTable) {
                        window.farmerTable.search('').draw();
                    }
                }
            }" class="mt-4">
                <div class="flex flex-wrap gap-3 items-end">
                    {{-- Search Input --}}
                    <div class="relative flex-1 min-w-[200px]">
                        <x-lucide-search
                            class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-ink-400 pointer-events-none" />
                        <input x-model="search" @input.debounce.500ms="window.farmerTable.search(search).draw()"
                            class="form-input pl-9 pr-8" placeholder="Search name, code, mobile, village, crop…">
                        <button type="button"
                            x-show="search"
                            @click="search = ''; window.farmerTable.search('').draw()"
                            class="absolute right-2.5 top-1/2 -translate-y-1/2 text-ink-400 hover:text-ink-600"
                            style="display: none;"
                            title="Clear search">
                            <x-lucide-x class="w-4 h-4" />
                        </button>
                    </div>

                    {{-- Reset Filters Button --}}
                    <x-button type="button" variant="secondary"
                        @click="resetFilters()"
                        class="py-2 px-3.5 text-xs font-semibold gap-1.5 shrink-0"
                        title="Reset all search and dropdown filters">
                        <x-lucide-rotate-ccw class="w-3.5 h-3.5 text-ink-500" />
                        <span>Reset Filters</span>
                    </x-button>
                </div>

                {{-- Filters Dropdown Grid --}}
                <div class="mt-3 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                    <x-filter-select
                        label="District"
                        placeholder="All Districts"
                        :options="$districts->mapWithKeys(fn($d) => [$d->id => $d->name])"
                        model="districtId"
                        change="window.farmerTable.draw()"
                    />

                    <x-filter-select
                        label="Area / Beat"
                        placeholder="All Areas"
                        :options="$areas->mapWithKeys(fn($a) => [$a->id => $a->name])"
                        model="areaId"
                        change="window.farmerTable.draw()"
                    />

                    <x-filter-select
                        label="Assigned Officer"
                        placeholder="All Officers"
                        :options="$employees->mapWithKeys(fn($emp) => [$emp->id => $emp->name])"
                        model="employeeId"
                        change="window.farmerTable.draw()"
                    />

                    <x-filter-select
                        label="Crop"
                        placeholder="All Crops"
                        :options="collect($crops)->mapWithKeys(fn($c) => [$c => $c])"
                        model="crop"
                        change="window.farmerTable.draw()"
                    />

                    <x-filter-select
                        label="Status"
                        placeholder="All Status"
                        :options="[
                            'active' => 'Active',
                            'inactive' => 'Inactive',
                        ]"
                        model="status"
                        change="window.farmerTable.draw()"
                    />
                </div>
            </div>
        </div>

        {{-- DataTable --}}
        <div class="table-wrap min-h-[280px]">
            <table id="farmers-table" class="data-table">
                <thead>
                    <tr>
                        <th class="w-10">
                            <input type="checkbox" id="select-all" class="rounded border-gray-300">
                        </th>
                        <th>Farmer Info</th>
                        <th>Contact</th>
                        <th>Agriculture Profile</th>
                        <th>Assigned To</th>
                        <th>Status</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    {{-- DataTables will populate this --}}
                </tbody>
            </table>
        </div>
    </div>

    {{-- Bulk Assignment Modal (Identical to Parties) --}}
    <div x-data="{
        open: false,
        selectedFarmers: [],
        selectedEmployee: '',
        employees: {{ Js::from($assignableEmployees->map(fn($e) => ['id' => $e->id, 'name' => $e->name, 'employee_id' => $e->employee_id ?? 'Field Worker'])) }},
        loading: false,
        init() {
            this.$watch('open', value => {
                if (!value) {
                    this.selectedEmployee = '';
                }
            });
            window.addEventListener('open-bulk-assign-modal', () => {
                this.selectedFarmers = window.getSelectedFarmerIds();
                if (this.selectedFarmers.length === 0) {
                    alert('Please select at least one farmer from the checkboxes.');
                    return;
                }
                this.open = true;
            });
        },
        async assignFarmers() {
            if (!this.selectedEmployee) {
                window.toast('Please choose a field officer.', 'warning');
                return;
            }

            this.loading = true;
            try {
                const response = await fetch('{{ route('admin.farmers.assign') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content
                    },
                    body: JSON.stringify({
                        farmer_ids: this.selectedFarmers,
                        employee_id: this.selectedEmployee
                    })
                });

                const data = await response.json();
                if (data.success) {
                    window.farmerTable.draw(false);
                    this.open = false;
                    window.toast(data.message, 'success');
                    const selectAll = document.getElementById('select-all');
                    if (selectAll) selectAll.checked = false;
                } else {
                    window.toast(data.message || 'Assignment failed.', 'error');
                }
            } catch (error) {
                window.toast('An error occurred. Please try again.', 'error');
            } finally {
                this.loading = false;
            }
        }
    }" x-show="open" x-cloak class="fixed inset-0 z-50 overflow-y-auto" @keydown.escape.window="open = false">
        <div class="flex items-center justify-center min-h-screen px-4">
            <div x-show="open" x-transition:enter="ease-out duration-300" x-transition:enter-start="opacity-0"
                x-transition:enter-end="opacity-100" x-transition:leave="ease-in duration-200"
                x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0" @click="open = false"
                class="fixed inset-0 bg-black bg-opacity-50"></div>

            <div x-show="open" x-transition:enter="ease-out duration-300"
                x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100" x-transition:leave="ease-in duration-200"
                x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
                x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                class="relative bg-white rounded-xl shadow-xl max-w-md w-full p-6 z-10">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-lg font-semibold text-slate-900">Bulk Assign Farmers</h3>
                    <button @click="open = false" class="text-slate-400 hover:text-slate-600">
                        <x-lucide-x class="w-5 h-5" />
                    </button>
                </div>

                <p class="text-sm text-slate-600 mb-4">
                    Assigning <span class="font-bold text-slate-900" x-text="selectedFarmers.length"></span> selected farmer(s) to a field officer.
                </p>

                <div class="mb-5">
                    <label class="block text-sm font-medium text-slate-700 mb-1.5">Select Field Officer <span class="text-rose-500">*</span></label>
                    <select x-model="selectedEmployee" class="form-input" :disabled="loading">
                        <option value="">Choose an officer...</option>
                        <template x-for="emp in employees" :key="emp.id">
                            <option :value="emp.id" x-text="`${emp.name} (${emp.employee_id})`"></option>
                        </template>
                    </select>
                </div>

                <div class="flex justify-end gap-2.5">
                    <button type="button" @click="open = false" :disabled="loading" class="btn btn-secondary">
                        Cancel
                    </button>
                    <button type="button" @click="assignFarmers()" :disabled="loading || !selectedEmployee" class="btn btn-primary">
                        <span x-show="!loading">Confirm Assignment</span>
                        <span x-show="loading" class="flex items-center gap-2">
                            <svg class="animate-spin h-4 w-4" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                            Saving...
                        </span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- ═══ AJAX Edit Farmer Modal ═══ --}}
    <div x-data="{
            open: false,
            loading: false,
            saving: false,
            errors: {},
            districts: {{ Js::from($districts ?? []) }},
            assignableEmployees: {{ Js::from($assignableEmployees->map(fn($e) => ['id' => $e->id, 'name' => $e->name, 'employee_id' => $e->employee_id ?? ''])) }},
            form: {
                id: null,
                farmer_code: '',
                name: '',
                mobile: '',
                father_or_husband_name: '',
                district_id: '',
                area_id: '',
                village: '',
                address: '',
                pincode: '',
                total_land_acres: '',
                major_crops: '',
                irrigation_type: '',
                soil_type: '',
                employee_id: '',
                is_active: true
            },
            get availableAreas() {
                if (!this.form.district_id) return [];
                const d = this.districts.find(item => item.id == this.form.district_id);
                return d && d.areas ? d.areas : [];
            },
            onDistrictChange() {
                const areas = this.availableAreas;
                if (!areas.some(a => a.id == this.form.area_id)) {
                    this.form.area_id = '';
                }
            },
            init() {
                window.addEventListener('open-edit-farmer-modal', async (e) => {
                    const farmerId = e.detail.id;
                    this.errors = {};
                    this.loading = true;
                    this.open = true;
                    try {
                        const res = await fetch(`/admin/farmers/${farmerId}/edit`, {
                            headers: {
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest'
                            }
                        });
                        const data = await res.json();
                        if (data.success && data.farmer) {
                            const f = data.farmer;
                            this.form = {
                                id: f.id,
                                farmer_code: f.farmer_code || '',
                                name: f.name || '',
                                mobile: f.mobile || '',
                                father_or_husband_name: f.father_or_husband_name || '',
                                district_id: f.district_id ? String(f.district_id) : '',
                                area_id: f.area_id ? String(f.area_id) : '',
                                village: f.village || '',
                                address: f.address || '',
                                pincode: f.pincode || '',
                                total_land_acres: f.total_land_acres !== null && f.total_land_acres !== undefined ? f.total_land_acres : '',
                                major_crops: f.major_crops || '',
                                irrigation_type: f.irrigation_type || '',
                                soil_type: f.soil_type || '',
                                employee_id: data.assigned_employee_id ? String(data.assigned_employee_id) : '',
                                is_active: Boolean(f.is_active)
                            };
                        } else {
                            if (window.toast) window.toast('Failed to load farmer details.', 'error');
                            this.open = false;
                        }
                    } catch (err) {
                        if (window.toast) window.toast('Error loading farmer details.', 'error');
                        this.open = false;
                    } finally {
                        this.loading = false;
                    }
                });
            },
            async saveFarmer() {
                this.errors = {};
                this.saving = true;
                try {
                    const payload = {
                        ...this.form,
                        district_id: this.form.district_id ? parseInt(this.form.district_id) : null,
                        area_id: this.form.area_id ? parseInt(this.form.area_id) : null,
                        employee_id: this.form.employee_id ? parseInt(this.form.employee_id) : null,
                        total_land_acres: this.form.total_land_acres !== '' && this.form.total_land_acres !== null ? parseFloat(this.form.total_land_acres) : null,
                        is_active: Boolean(this.form.is_active)
                    };
                    const res = await fetch(`/admin/farmers/${this.form.id}`, {
                        method: 'PUT',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        body: JSON.stringify(payload)
                    });
                    const data = await res.json();
                    if (res.ok && data.success) {
                        this.open = false;
                        if (window.farmerTable) {
                            window.farmerTable.draw(false);
                        }
                        if (window.toast) window.toast(data.message || 'Farmer updated successfully!', 'success');
                    } else if (res.status === 422 && data.errors) {
                        this.errors = data.errors;
                        if (window.toast) window.toast(data.message || 'Please fix validation errors.', 'error');
                    } else {
                        if (window.toast) window.toast(data.message || 'Failed to update farmer.', 'error');
                    }
                } catch (err) {
                    if (window.toast) window.toast('An error occurred while saving.', 'error');
                } finally {
                    this.saving = false;
                }
            }
        }"
        x-show="open" x-cloak
        class="fixed inset-0 z-50 overflow-y-auto" @keydown.escape.window="open = false">
        <div class="flex items-center justify-center min-h-screen px-4 py-6">
            {{-- Backdrop --}}
            <div x-show="open" x-transition:enter="ease-out duration-300" x-transition:enter-start="opacity-0"
                x-transition:enter-end="opacity-100" x-transition:leave="ease-in duration-200"
                x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0" @click="open = false"
                class="fixed inset-0 bg-black bg-opacity-50"></div>

            {{-- Modal Content --}}
            <div x-show="open" x-transition:enter="ease-out duration-300"
                x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100" x-transition:leave="ease-in duration-200"
                x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
                x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
                class="relative bg-white rounded-xl shadow-xl max-w-2xl w-full p-6 my-8 max-h-[90vh] flex flex-col z-10">

                {{-- Header --}}
                <div class="flex items-center justify-between pb-4 border-b border-surface-border">
                    <div class="flex items-center gap-3">
                        <div class="p-2.5 bg-emerald-100 rounded-lg text-emerald-700">
                            <x-lucide-tractor class="w-5 h-5" />
                        </div>
                        <div>
                            <div class="flex items-center gap-2">
                                <h3 class="text-lg font-bold text-ink-900">Edit Farmer Profile</h3>
                                <span class="text-xs font-mono font-semibold text-slate-600 bg-slate-100 px-2 py-0.5 rounded" x-text="form.farmer_code"></span>
                            </div>
                            <p class="text-xs text-ink-500">Update agricultural profile, area, and field officer</p>
                        </div>
                    </div>
                    <button @click="open = false" class="text-ink-400 hover:text-ink-600">
                        <x-lucide-x class="w-5 h-5" />
                    </button>
                </div>

                {{-- Loading Skeleton --}}
                <div x-show="loading" class="py-12 flex flex-col items-center justify-center gap-3">
                    <svg class="animate-spin h-8 w-8 text-emerald-600" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                    </svg>
                    <p class="text-sm text-ink-500">Loading farmer information...</p>
                </div>

                {{-- Form Body --}}
                <form x-show="!loading" @submit.prevent="saveFarmer" class="flex-1 overflow-y-auto py-4 space-y-5 pr-1">

                    {{-- 1. Basic & Contact Details --}}
                    <div>
                        <h4 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-3 flex items-center gap-1.5">
                            <x-lucide-user class="w-3.5 h-3.5 text-slate-400" />
                            1. Basic & Contact Details
                        </h4>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-semibold text-ink-700 mb-1">Farmer Full Name <span class="text-danger-text">*</span></label>
                                <input type="text" x-model="form.name" class="form-input w-full" placeholder="e.g. Ramesh Patel" required>
                                <template x-if="errors.name">
                                    <p class="text-xs text-danger-text mt-1" x-text="errors.name[0]"></p>
                                </template>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-ink-700 mb-1">Mobile Number <span class="text-danger-text">*</span></label>
                                <input type="tel" x-model="form.mobile" class="form-input w-full" placeholder="10-digit mobile number" required>
                                <template x-if="errors.mobile">
                                    <p class="text-xs text-danger-text mt-1" x-text="errors.mobile[0]"></p>
                                </template>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-ink-700 mb-1">Father / Husband Name</label>
                                <input type="text" x-model="form.father_or_husband_name" class="form-input w-full" placeholder="Father or Husband Name">
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-ink-700 mb-1">Assigned Field Officer</label>
                                <select x-model="form.employee_id" class="form-input w-full">
                                    <option value="">Unassigned</option>
                                    <template x-for="emp in assignableEmployees" :key="emp.id">
                                        <option :value="String(emp.id)" x-text="`${emp.name} (${emp.employee_id || 'Officer'})`"></option>
                                    </template>
                                </select>
                            </div>
                        </div>
                    </div>

                    {{-- 2. Location & Address --}}
                    <div class="pt-4 border-t border-slate-100">
                        <h4 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-3 flex items-center gap-1.5">
                            <x-lucide-map-pin class="w-3.5 h-3.5 text-slate-400" />
                            2. Location & Address
                        </h4>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div>
                                <label class="block text-xs font-semibold text-ink-700 mb-1">District</label>
                                <select x-model="form.district_id" @change="onDistrictChange()" class="form-input w-full">
                                    <option value="">Select District</option>
                                    <template x-for="d in districts" :key="d.id">
                                        <option :value="String(d.id)" x-text="d.name"></option>
                                    </template>
                                </select>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-ink-700 mb-1">Area / Beat</label>
                                <select x-model="form.area_id" class="form-input w-full" :disabled="!form.district_id">
                                    <option value="">Select Area</option>
                                    <template x-for="a in availableAreas" :key="a.id">
                                        <option :value="String(a.id)" x-text="a.name"></option>
                                    </template>
                                </select>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-ink-700 mb-1">Village / Town</label>
                                <input type="text" x-model="form.village" class="form-input w-full" placeholder="Village / Town">
                            </div>

                            <div class="md:col-span-2">
                                <label class="block text-xs font-semibold text-ink-700 mb-1">Full Address / Landmark</label>
                                <input type="text" x-model="form.address" class="form-input w-full" placeholder="House / street / landmark">
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-ink-700 mb-1">Pincode</label>
                                <input type="text" x-model="form.pincode" maxlength="10" class="form-input w-full" placeholder="e.g. 380001">
                            </div>
                        </div>
                    </div>

                    {{-- 3. Agricultural & Land Profile --}}
                    <div class="pt-4 border-t border-slate-100">
                        <h4 class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-3 flex items-center gap-1.5">
                            <x-lucide-sprout class="w-3.5 h-3.5 text-slate-400" />
                            3. Agricultural & Land Profile
                        </h4>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-semibold text-ink-700 mb-1">Total Farmland (Acres)</label>
                                <input type="number" step="0.1" min="0" x-model="form.total_land_acres" class="form-input w-full" placeholder="e.g. 5.5">
                                <template x-if="errors.total_land_acres">
                                    <p class="text-xs text-danger-text mt-1" x-text="errors.total_land_acres[0]"></p>
                                </template>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-ink-700 mb-1">Major Crops</label>
                                <input type="text" x-model="form.major_crops" class="form-input w-full" placeholder="e.g. Cotton, Groundnut, Wheat">
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-ink-700 mb-1">Irrigation Type</label>
                                <select x-model="form.irrigation_type" class="form-input w-full">
                                    <option value="">Select Irrigation</option>
                                    <option value="Drip Irrigation">Drip Irrigation</option>
                                    <option value="Borewell">Borewell</option>
                                    <option value="Canal">Canal</option>
                                    <option value="Sprinkler">Sprinkler</option>
                                    <option value="Rainfed">Rainfed</option>
                                </select>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-ink-700 mb-1">Soil Type</label>
                                <select x-model="form.soil_type" class="form-input w-full">
                                    <option value="">Select Soil Type</option>
                                    <option value="Black Cotton Soil">Black Cotton Soil</option>
                                    <option value="Loamy Soil">Loamy Soil</option>
                                    <option value="Alluvial Soil">Alluvial Soil</option>
                                    <option value="Sandy Soil">Sandy Soil</option>
                                    <option value="Clay Soil">Clay Soil</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    {{-- 4. Status --}}
                    <div class="pt-4 border-t border-slate-100 flex items-center justify-between">
                        <div>
                            <label class="block text-sm font-semibold text-ink-900">Active Status</label>
                            <p class="text-xs text-ink-500">Active farmers can be assigned and scheduled for field visits</p>
                        </div>
                        <label class="relative inline-flex items-center cursor-pointer">
                            <input type="checkbox" x-model="form.is_active" class="sr-only peer">
                            <div class="w-11 h-6 bg-slate-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-slate-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-emerald-600"></div>
                        </label>
                    </div>

                    {{-- Footer Actions --}}
                    <div class="flex items-center justify-end gap-3 pt-5 border-t border-surface-border">
                        <button type="button" @click="open = false" :disabled="saving" class="btn btn-secondary">
                            Cancel
                        </button>
                        <button type="submit" :disabled="saving" class="btn btn-primary">
                            <span x-show="!saving" class="flex items-center gap-1.5">
                                <x-lucide-check class="w-4 h-4" />
                                Save Changes
                            </span>
                            <span x-show="saving" class="flex items-center gap-2">
                                <svg class="animate-spin h-4 w-4" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                </svg>
                                Saving...
                            </span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        // Initialize Vanilla DataTable
        window.farmerTable = new DataTable('#farmers-table', {
            processing: true,
            serverSide: true,
            ajax: {
                url: '{{ route('admin.farmers.data') }}',
                data: function (d) {
                    const filtersEl = document.getElementById('farmer-filters');
                    const filters = Alpine.$data(filtersEl);
                    if (filters) {
                        d.search = filters.search || '';
                        d.district_id = filters.districtId || '';
                        d.area_id = filters.areaId || '';
                        d.employee_id = filters.employeeId || '';
                        d.crop = filters.crop || '';
                        d.status = filters.status || '';
                    }
                }
            },
            columns: [
                {
                    data: null,
                    orderable: false,
                    searchable: false,
                    render: function (data, type, row) {
                        return `<input type="checkbox" class="farmer-checkbox rounded border-gray-300" value="${row.id}">`;
                    }
                },
                {
                    data: 'farmer_info',
                    name: 'name',
                    render: function (data) {
                        return `
                            <div>
                                <div class="text-body-emphasis">
                                    <a href="/admin/farmers/${data.id}" class="hover:text-brand-600 font-bold text-slate-900">${data.name}</a>
                                </div>
                                <div class="text-caption mt-0.5">
                                    <span class="font-mono bg-slate-100 text-slate-700 px-1 py-0.5 rounded text-[11px] font-semibold">${data.farmer_code}</span>
                                    <span> • ${data.village ? data.village + ', ' : ''}${data.district}</span>
                                </div>
                                ${data.submitted_by ? `
                                    <span class="inline-flex items-center mt-1 px-1.5 py-0.5 rounded text-[10px] font-bold bg-violet-100 text-violet-700">
                                        Added by ${data.submitted_by}
                                    </span>
                                ` : ''}
                            </div>
                        `;
                    }
                },
                {
                    data: 'contact',
                    orderable: false,
                    render: function (data) {
                        const father = data.father && data.father !== '—' ? `<div class="text-caption">S/o: ${data.father}</div>` : '';
                        return `
                            <div class="text-body font-medium">
                                <a href="tel:${data.mobile}" class="hover:text-brand-600">${data.mobile}</a>
                            </div>
                            ${father}
                        `;
                    }
                },
                {
                    data: 'agriculture',
                    orderable: false,
                    render: function (data) {
                        const acres = data.land_acres ? `<span class="inline-flex items-center px-1.5 py-0.5 rounded text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">${data.land_acres} Acres</span>` : '';
                        return `
                            <div class="text-body font-medium text-xs">${data.major_crops}</div>
                            <div class="text-caption flex items-center gap-1.5 mt-0.5">
                                ${acres}
                                <span class="text-slate-400 text-xs">${data.irrigation_type}</span>
                            </div>
                        `;
                    }
                },
                {
                    data: 'assignment',
                    orderable: false,
                    render: function (data) {
                        if (data.assigned) {
                            return `
                                <div class="text-body-emphasis font-medium text-slate-900">${data.name}</div>
                                <div class="text-caption text-xs text-slate-400">Since ${data.assigned_at}</div>
                            `;
                        }
                        return '<span class="text-caption italic text-slate-400">Not assigned</span>';
                    }
                },
                {
                    data: 'status',
                    render: function (data) {
                        if (data === 'active') {
                            return '<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-success-bg text-success-text">Active</span>';
                        }
                        return '<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-600">Inactive</span>';
                    }
                },
                {
                    data: 'actions',
                    orderable: false,
                    searchable: false,
                    className: 'text-right',
                    render: function (data) {
                        return `
                            <div class="relative inline-block text-left" x-data="{
                                open: false,
                                openUp: false,
                                pos: { top: '', bottom: '', right: '' },
                                toggle(e) {
                                    if (!this.open) {
                                        const rect = e.currentTarget.getBoundingClientRect();
                                        const spaceBelow = window.innerHeight - rect.bottom;
                                        this.openUp = spaceBelow < 220;
                                        this.pos = {
                                            top: this.openUp ? '' : ((rect.bottom + 4) + 'px'),
                                            bottom: this.openUp ? ((window.innerHeight - rect.top + 4) + 'px') : '',
                                            right: Math.max(12, window.innerWidth - rect.right) + 'px'
                                        };
                                    }
                                    this.open = !this.open;
                                }
                            }">
                                <button type="button" @click="toggle($event)" @click.stop class="p-1.5 rounded-lg hover:bg-surface-muted transition-colors text-ink-600 hover:text-ink-900 focus:outline-none" title="Actions">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 5v.01M12 12v.01M12 19v.01M12 6a1 1 0 110-2 1 1 0 010 2zm0 7a1 1 0 110-2 1 1 0 010 2zm0 7a1 1 0 110-2 1 1 0 010 2z"/>
                                    </svg>
                                </button>
                                <div x-show="open" 
                                     @click.outside="open = false" 
                                     @scroll.window="open = false"
                                     x-transition:enter="transition ease-out duration-100"
                                     x-transition:enter-start="opacity-0 scale-95"
                                     x-transition:enter-end="opacity-100 scale-100"
                                     x-transition:leave="transition ease-in duration-75"
                                     x-transition:leave-start="opacity-100 scale-100"
                                     x-transition:leave-end="opacity-0 scale-95"
                                     class="fixed w-48 bg-white border border-surface-border rounded-xl shadow-xl z-50 py-1 text-left" 
                                     :style="\`top: \${pos.top}; bottom: \${pos.bottom}; right: \${pos.right};\`"
                                     style="display: none;">
                                    <a href="${data.view}" class="flex items-center gap-2 px-3 py-2 text-sm text-ink-900 hover:bg-surface-muted">
                                        <svg class="w-4 h-4 text-ink-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                        View Profile
                                    </a>
                                    ${data.can_edit ? `
                                    <button type="button" onclick="openEditFarmerModal(${data.id})" @click="open = false" class="flex w-full items-center gap-2 px-3 py-2 text-sm text-ink-900 hover:bg-surface-muted text-left">
                                        <svg class="w-4 h-4 text-ink-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                        Edit Details
                                    </button>
                                    ` : ''}
                                    ${data.can_edit && data.has_location ? `
                                    <button type="button" onclick="resetFarmerLocation('${data.reset_location}')" @click="open = false" class="flex w-full items-center gap-2 px-3 py-2 text-sm text-amber-700 hover:bg-amber-50 text-left">
                                        <svg class="w-4 h-4 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                        Reset GPS Location
                                    </button>
                                    ` : ''}
                                    <a href="${data.history}" class="flex items-center gap-2 px-3 py-2 text-sm text-ink-900 hover:bg-surface-muted">
                                        <svg class="w-4 h-4 text-ink-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                        View History
                                    </a>
                                    ${data.can_assign ? `
                                    <button type="button" onclick="openSingleAssign(${data.id})" @click="open = false" class="flex w-full items-center gap-2 px-3 py-2 text-sm text-ink-900 hover:bg-surface-muted text-left">
                                        <svg class="w-4 h-4 text-ink-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                                        Assign Officer
                                    </button>
                                    ` : ''}
                                    ${data.can_toggle ? `
                                    <button type="button" onclick="toggleFarmerStatus(${data.id})" @click="open = false" class="flex w-full items-center gap-2 px-3 py-2 text-sm ${data.is_active ? 'text-amber-700 hover:bg-amber-50' : 'text-emerald-700 hover:bg-emerald-50'} text-left">
                                        <svg class="w-4 h-4 ${data.is_active ? 'text-amber-500' : 'text-emerald-500'}" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                        ${data.is_active ? 'Deactivate' : 'Activate'}
                                    </button>
                                    ` : ''}
                                    ${data.can_delete ? `
                                    <div class="my-1 border-t border-surface-border"></div>
                                    <button type="button" onclick="deleteFarmer(${data.id})" @click="open = false" class="flex w-full items-center gap-2 px-3 py-2 text-sm text-danger-text hover:bg-danger-bg text-left">
                                        <svg class="w-4 h-4 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                        Delete Farmer
                                    </button>
                                    ` : ''}
                                </div>
                            </div>
                        `;
                    }
                }
            ],
            order: [[1, 'desc']],
            pageLength: 25,
            lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
            dom: 'rt<"flex items-center justify-between px-6 py-3 border-t border-surface-border"<"text-caption text-ink-400"i><""p>>',
            drawCallback: function () {
                if (window.Alpine) {
                    window.Alpine.initTree(document.getElementById('farmers-table'));
                }
            },
            language: {
                emptyTable: "No farmers registered yet."
            }
        });

        // Select All Checkbox Handler
        const selectAll = document.getElementById('select-all');
        if (selectAll) {
            selectAll.addEventListener('change', function () {
                const checkboxes = document.querySelectorAll('.farmer-checkbox');
                checkboxes.forEach(cb => cb.checked = selectAll.checked);
            });
        }
    });

    // Helper to get selected farmer IDs
    window.getSelectedFarmerIds = function () {
        const checkboxes = document.querySelectorAll('.farmer-checkbox:checked');
        return Array.from(checkboxes).map(cb => parseInt(cb.value));
    };

    // Toggle Status AJAX
    async function toggleFarmerStatus(id) {
        try {
            const res = await fetch(`/admin/farmers/${id}/toggle-status`, {
                method: 'PATCH',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content
                }
            });
            const data = await res.json();
            if (res.ok && data.success) {
                if (window.toast) window.toast(data.message, 'success');
                if (window.farmerTable) window.farmerTable.draw(false);
            } else {
                if (window.toast) window.toast(data.message || 'Failed to update status.', 'error');
            }
        } catch (e) {
            if (window.toast) window.toast('Error toggling farmer status.', 'error');
        }
    }

    // Single Assign Modal trigger
    function openSingleAssign(id) {
        const modalScope = Alpine.$data(document.querySelector('[x-data*="selectedFarmers"]'));
        if (modalScope) {
            modalScope.selectedFarmers = [id];
            modalScope.open = true;
        }
    }

    // Delete Farmer AJAX
    async function deleteFarmer(id) {
        if (!confirm('Are you sure you want to remove this farmer?')) return;
        try {
            const res = await fetch(`/admin/farmers/${id}`, {
                method: 'DELETE',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content
                }
            });
            const data = await res.json();
            if (res.ok && data.success) {
                if (window.toast) window.toast(data.message, 'success');
                if (window.farmerTable) window.farmerTable.draw(false);
            } else {
                if (window.toast) window.toast(data.message || 'Failed to delete farmer.', 'error');
            }
        } catch (e) {
            if (window.toast) window.toast('Error deleting farmer.', 'error');
        }
    }

    // Open Edit Farmer Modal
    window.openEditFarmerModal = function (id) {
        window.dispatchEvent(new CustomEvent('open-edit-farmer-modal', { detail: { id } }));
    };

    // Reset Farmer GPS Location AJAX
    window.resetFarmerLocation = async function (url) {
        if (!confirm('Are you sure you want to reset GPS coordinates for this farmer? The next field visit check-in will automatically capture their accurate farm location.')) return;
        try {
            const res = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });
            const data = await res.json();
            if (data.success) {
                if (window.toast) window.toast(data.message || 'GPS coordinates reset successfully.', 'success');
                if (window.farmerTable) window.farmerTable.draw(false);
            } else {
                if (window.toast) window.toast(data.message || 'Failed to reset location.', 'error');
            }
        } catch (error) {
            if (window.toast) window.toast('An error occurred while resetting location.', 'error');
        }
    };
</script>
@endpush
