@extends('admin.layouts.app')

@section('title', 'Preview Bulk Import')
@section('breadcrumb', 'ADMIN / PARTIES / BULK IMPORT / PREVIEW')
@section('page_title', 'Preview & Review Column Mapping')

@section('content')

{{-- Back --}}
<div class="mb-5">
    <a href="{{ route('admin.parties.bulk-import') }}"
       class="inline-flex items-center gap-2 text-sm font-bold text-slate-600 hover:text-slate-950 transition">
        <x-lucide-arrow-left class="w-4 h-4" />
        Back to Upload
    </a>
</div>

    <form method="POST" action="{{ route('admin.parties.bulk-import.process') }}" id="confirmForm">
        @csrf
        <input type="hidden" name="temp_file_path" value="{{ $tempPath }}">

        <div class="space-y-5">

            {{-- Column Mapping Summary --}}
            <section class="panel">
                <div class="panel-header">
                    <div class="flex flex-col gap-4">
                        <div class="flex items-start gap-3">
                            <x-lucide-git-compare class="w-5 h-5 text-brand-600 shrink-0 mt-0.5" />
                            <div class="flex-1 min-w-0">
                                <h2 class="text-section-title">Column Mapping</h2>
                                <p class="text-caption mt-1">
                                    Total rows to import: <strong class="text-brand-600">{{ number_format($totalRows) }}</strong>
                                </p>
                            </div>
                        </div>
                        
                        @php
                            $mappedCount = count($columnMapping);
                            $totalFields = 21;
                        @endphp
                        
                        {{-- Stats Row - Three Boxes --}}
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            {{-- Box 1: Detected Columns --}}
                            <div class="p-4 rounded-lg bg-brand-50 border-2 border-brand-200">
                                <div class="flex items-center gap-2 mb-1">
                                    <x-lucide-columns class="w-5 h-5 text-brand-600 shrink-0" />
                                    <span class="text-xs font-bold text-brand-900 uppercase tracking-wide">Detected Columns</span>
                                </div>
                                <div class="text-3xl font-bold text-brand-700">19</div>
                                <p class="text-xs text-brand-600 mt-1">Found in your file</p>
                            </div>
                            
                            {{-- Box 2: Mapped Fields --}}
                            <div class="p-4 rounded-lg bg-green-50 border-2 border-green-200">
                                <div class="flex items-center gap-2 mb-1">
                                    <x-lucide-check-circle class="w-5 h-5 text-green-600 shrink-0" />
                                    <span class="text-xs font-bold text-green-900 uppercase tracking-wide">Mapped</span>
                                </div>
                                <div class="text-3xl font-bold text-green-700">{{ $mappedCount }}</div>
                                <p class="text-xs text-green-600 mt-1">Successfully matched</p>
                            </div>
                            
                            {{-- Box 3: Optional Fields --}}
                            <div class="p-4 rounded-lg bg-slate-50 border-2 border-slate-200">
                                <div class="flex items-center gap-2 mb-1">
                                    <x-lucide-minus-circle class="w-5 h-5 text-slate-500 shrink-0" />
                                    <span class="text-xs font-bold text-slate-900 uppercase tracking-wide">Not Found</span>
                                </div>
                                <div class="text-3xl font-bold text-slate-700">{{ $totalFields - $mappedCount }}</div>
                                <p class="text-xs text-slate-600 mt-1">Optional fields</p>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="p-5">
                    @php
                        $standardFields = [
                            'party_code' => 'Party Code',
                            'name' => 'Name',
                            'owner_name' => 'Owner Name',
                            'mobile' => 'Mobile',
                            'email' => 'Email',
                            'address' => 'Address',
                            'district' => 'District',
                            'area' => 'Area',
                            'city' => 'City',
                            'state' => 'State',
                            'pincode' => 'Pincode',
                            'party_type' => 'Party Type',
                            'category' => 'Category',
                            'credit_limit' => 'Credit Limit',
                            'credit_days' => 'Credit Days',
                            'opening_balance' => 'Opening Balance',
                            'is_active' => 'Is Active',
                            'land_area' => 'Land Area',
                            'latitude' => 'Latitude',
                            'longitude' => 'Longitude',
                            'employee_email' => 'Employee Email',
                        ];
                        
                        // Separate mapped and unmapped fields
                        $mappedFields = [];
                        $unmappedFields = [];
                        foreach ($standardFields as $field => $label) {
                            if (isset($columnMapping[$field])) {
                                $mappedFields[$field] = $label;
                            } else {
                                $unmappedFields[$field] = $label;
                            }
                        }
                    @endphp

                    {{-- Mapped Fields (Show First) --}}
                    @if(count($mappedFields) > 0)
                        <div class="mb-4">
                            <h3 class="text-xs font-bold text-green-700 uppercase tracking-wide mb-3 flex items-center gap-1.5">
                                <x-lucide-check-circle class="w-3.5 h-3.5" />
                                Detected Columns ({{ count($mappedFields) }})
                            </h3>
                            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3">
                                @foreach($mappedFields as $field => $label)
                                    <div class="flex items-center gap-2.5 p-3 rounded-lg border border-green-200 bg-green-50 shadow-sm">
                                        <x-lucide-check-circle class="w-4 h-4 text-green-600 shrink-0" />
                                        <div class="flex-1 min-w-0">
                                            <div class="text-xs font-bold text-green-800 truncate mb-0.5">
                                                {{ $label }}
                                                @if($field === 'name')
                                                    <span class="text-red-600">*</span>
                                                @endif
                                            </div>
                                            <div class="text-xs text-green-600 truncate" title="{{ $rawHeader[$columnMapping[$field]] }}">
                                                {{ $rawHeader[$columnMapping[$field]] }}
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    {{-- Unmapped Fields (Collapsible) --}}
                    @if(count($unmappedFields) > 0)
                        <div x-data="{ showUnmapped: false }">
                            <button type="button" 
                                    @click="showUnmapped = !showUnmapped"
                                    class="text-xs font-semibold text-slate-600 hover:text-slate-800 flex items-center gap-1.5 mb-3">
                                <x-lucide-chevron-right class="w-3.5 h-3.5 transition-transform" x-bind:class="showUnmapped ? 'rotate-90' : ''" />
                                <span>Not Found in File ({{ count($unmappedFields) }} optional fields)</span>
                            </button>
                            <div x-show="showUnmapped" 
                                 x-collapse
                                 class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-4 gap-3">
                                @foreach($unmappedFields as $field => $label)
                                    <div class="flex items-center gap-1.5 p-2.5 rounded-lg border border-slate-200 bg-slate-50">
                                        <x-lucide-minus-circle class="w-3.5 h-3.5 text-slate-400 shrink-0" />
                                        <span class="text-xs text-slate-600 truncate" title="{{ $label }}">{{ $label }}</span>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    @if(!isset($columnMapping['name']))
                        <div class="mt-4 rounded-lg border-2 border-red-200 bg-red-50 p-3">
                            <div class="flex items-start gap-2">
                                <x-lucide-x-circle class="w-5 h-5 text-red-600 shrink-0 mt-0.5" />
                                <div>
                                    <p class="font-bold text-red-800 text-sm">Missing Required Field</p>
                                    <p class="mt-1 text-xs text-red-700">
                                        Your file must contain a <strong>"Name"</strong> column. Please go back and upload a valid file.
                                    </p>
                                </div>
                            </div>
                        </div>
                    @endif
                </div>
            </section>

            {{-- District Validation Section --}}
            @if(isset($validation) && $validation['invalidCount'] > 0)
            <section class="panel border-amber-200">
                <div class="panel-header bg-amber-50 border-b border-amber-200">
                    <div class="flex items-start gap-3">
                        <x-lucide-alert-triangle class="w-5 h-5 text-amber-600 shrink-0 mt-0.5" />
                        <div class="flex-1">
                            <h2 class="text-section-title text-amber-800">
                                District Spelling Issues Found
                            </h2>
                            <p class="text-caption text-amber-700 mt-1">
                                Found {{ $validation['invalidCount'] }} rows with districts not in official list.
                                Review suggestions below and click "Auto-fix All" to correct them.
                            </p>
                        </div>
                    </div>
                </div>

                <div class="p-5">
                    <div class="mb-4 p-4 bg-blue-50 border border-blue-200 rounded-lg">
                        <div class="flex items-center gap-2">
                            <x-lucide-info class="w-5 h-5 text-blue-600 shrink-0" />
                            <div class="text-sm">
                                <span class="font-semibold text-blue-800">
                                    <x-lucide-check class="w-4 h-4 inline" /> {{ $validation['validCount'] }} rows valid • 
                                    <x-lucide-alert-circle class="w-4 h-4 inline" /> {{ $validation['invalidCount'] }} rows need correction
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="space-y-2 max-h-96 overflow-y-auto pr-1">
                        @foreach($validation['invalidRows'] as $issue)
                        <div class="flex items-start gap-3 p-3 bg-white border border-amber-200 rounded-lg hover:border-amber-400 transition">
                            <div class="flex-1 min-w-0">
                                <span class="text-xs text-slate-500">Row {{ $issue['row_number'] }}:</span>
                                <div class="mt-1 flex items-center gap-2 flex-wrap">
                                    <span class="font-mono text-sm text-red-600 bg-red-50 px-2 py-1 rounded break-words">{{ $issue['original_district'] }}</span>
                                    <x-lucide-arrow-right class="w-4 h-4 text-slate-400 shrink-0" />
                                    @if($issue['suggested_district'])
                                        <span class="font-mono text-sm text-green-600 bg-green-50 px-2 py-1 rounded break-words">{{ $issue['suggested_district'] }}</span>
                                        @if($issue['suggested_state'])
                                            <span class="text-xs text-slate-500 break-words">({{ $issue['suggested_state'] }})</span>
                                        @endif
                                    @else
                                        <span class="text-sm text-red-600 italic">No suggestion found</span>
                                    @endif
                                </div>
                                @if($issue['confidence'] >= 0.9)
                                    <span class="inline-block mt-1 text-xs bg-green-100 text-green-700 px-2 py-0.5 rounded">
                                        {{ number_format($issue['confidence'] * 100) }}% confidence
                                    </span>
                                @elseif($issue['confidence'] >= 0.7)
                                    <span class="inline-block mt-1 text-xs bg-amber-100 text-amber-700 px-2 py-0.5 rounded">
                                        {{ number_format($issue['confidence'] * 100) }}% confidence
                                    </span>
                                @elseif($issue['confidence'] > 0)
                                    <span class="inline-block mt-1 text-xs bg-red-100 text-red-700 px-2 py-0.5 rounded">
                                        {{ number_format($issue['confidence'] * 100) }}% confidence - low
                                    </span>
                                @endif
                            </div>
                        </div>
                        @endforeach
                    </div>

                    <div class="mt-5 flex flex-wrap items-center gap-3">
                        <button type="button" 
                                id="autoFixAllBtn"
                                class="btn-primary gap-2">
                            <x-lucide-wand-2 class="w-4 h-4" />
                            Auto-fix All Spelling Mistakes ({{ $validation['invalidCount'] }})
                        </button>
                        
                        <a href="{{ route('admin.parties.bulk-import') }}" class="btn-secondary gap-2">
                            <x-lucide-arrow-left class="w-4 h-4" />
                            Cancel & Fix Excel File
                        </a>
                    </div>
                </div>
            </section>
            @endif

            {{-- Import Settings --}}
            <section class="panel">
                <div class="panel-header">
                    <div class="flex items-start gap-3">
                        <x-lucide-settings class="w-5 h-5 text-brand-600 shrink-0 mt-0.5" />
                        <h2 class="text-section-title">Import Settings</h2>
                    </div>
                </div>

                <div class="p-5 space-y-5">

                    {{-- Duplicate Handling --}}
                    <div>
                        <label class="form-label">When a party with the same name already exists</label>
                        <div class="mt-2 flex flex-col sm:flex-row gap-3">
                            <label class="flex items-start gap-2 cursor-pointer">
                                <input type="radio" name="duplicate_handling" value="skip" checked
                                       class="mt-0.5 text-brand-600 focus:ring-brand-500">
                                <span class="text-sm">
                                    <span class="font-bold text-slate-800">Skip</span>
                                    <span class="text-slate-500 block sm:inline"> — keep existing record, only update employee assignment</span>
                                </span>
                            </label>
                            <label class="flex items-start gap-2 cursor-pointer">
                                <input type="radio" name="duplicate_handling" value="update"
                                       class="mt-0.5 text-brand-600 focus:ring-brand-500">
                                <span class="text-sm">
                                    <span class="font-bold text-slate-800">Update</span>
                                    <span class="text-slate-500 block sm:inline"> — overwrite mobile, email, address</span>
                                </span>
                            </label>
                        </div>
                    </div>

                    {{-- Assign All to Employee --}}
                    <div>
                        <label class="form-label" for="assign_employee_id">
                            Assign All Imported Parties to Employee
                            <span class="ml-1 text-slate-400 font-normal">(optional)</span>
                        </label>
                        <select name="assign_employee_id" id="assign_employee_id" class="form-input mt-1">
                            <option value="">— Do not assign globally —</option>
                            @foreach($employees as $emp)
                                <option value="{{ $emp->id }}">{{ $emp->name }} ({{ $emp->email }})</option>
                            @endforeach
                        </select>
                        <p class="mt-1.5 text-xs text-slate-400">
                            This assigns every imported party to the selected employee.
                            Rows with <code class="bg-slate-100 px-1 rounded">employee_email</code> column will override this.
                        </p>
                    </div>

                </div>
            </section>

            {{-- Action Buttons --}}
            <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-4 p-5 bg-slate-50 rounded-lg border-2 border-slate-200">
                <div class="flex-1">
                    <p class="font-bold text-slate-800">Ready to import <span class="text-brand-600">{{ number_format($totalRows) }}</span> parties?</p>
                    <p class="text-sm text-slate-500 mt-1">
                        @if(isset($columnMapping['name']))
                            All columns mapped correctly. Click confirm to proceed.
                        @else
                            <x-lucide-alert-triangle class="w-4 h-4 inline text-red-600" /> Cannot import - missing required "Name" column.
                        @endif
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-3">
                    <a href="{{ route('admin.parties.bulk-import') }}" class="btn-secondary gap-2">
                        <x-lucide-arrow-left class="w-4 h-4" />
                        Back to Upload
                    </a>
                    <button type="submit" 
                            id="confirmBtn"
                            @if(!isset($columnMapping['name'])) disabled @endif
                            class="btn-primary gap-2 {{ !isset($columnMapping['name']) ? 'opacity-50 cursor-not-allowed' : '' }}">
                        <x-lucide-check-circle class="w-4 h-4" />
                        <span id="confirmLabel">Confirm & Import</span>
                    </button>
                </div>
            </div>

        </div>
    </form>

@endsection

@push('styles')
<style>
    /* Prevent page-level horizontal scroll */
    body {
        overflow-x: hidden;
    }
</style>
@endpush

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const confirmBtn = document.getElementById('confirmBtn');
    const confirmLbl = document.getElementById('confirmLabel');
    const confirmForm = document.getElementById('confirmForm');
    const autoFixBtn = document.getElementById('autoFixAllBtn');

    // Auto-fix all spelling mistakes
    if (autoFixBtn) {
        autoFixBtn.addEventListener('click', function() {
            if (confirm('Apply all suggested corrections? This will fix {{ $validation['invalidCount'] ?? 0 }} spelling mistakes.')) {
                // Add hidden input to signal corrections should be applied
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'apply_corrections';
                input.value = '1';
                confirmForm.appendChild(input);
                
                // Update button state
                this.disabled = true;
                this.innerHTML = '<svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg> Corrections Applied - Ready to Import';
                this.classList.remove('btn-primary');
                this.classList.add('bg-green-600', 'text-white', 'cursor-not-allowed', 'hover:bg-green-600');
                
                // Update section styling
                const section = this.closest('section');
                if (section) {
                    section.classList.remove('border-amber-200');
                    section.classList.add('border-green-200');
                    
                    const header = section.querySelector('.panel-header');
                    if (header) {
                        header.classList.remove('bg-amber-50', 'border-amber-200');
                        header.classList.add('bg-green-50', 'border-green-200');
                        
                        const title = header.querySelector('h2');
                        if (title) {
                            title.className = 'text-section-title text-green-800';
                            title.innerHTML = '<svg class="w-5 h-5 text-green-600 inline" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg> Corrections Applied';
                        }
                        
                        const desc = header.querySelector('p');
                        if (desc) {
                            desc.className = 'text-caption text-green-700 mt-1';
                            desc.textContent = 'All {{ $validation['invalidCount'] ?? 0 }} spelling mistakes will be auto-corrected during import.';
                        }
                    }
                }
                
                // Show success message
                const successMsg = document.createElement('div');
                successMsg.className = 'mt-4 p-4 bg-green-50 border border-green-200 rounded-lg';
                successMsg.innerHTML = `
                    <div class="flex items-start gap-3">
                        <svg class="w-5 h-5 text-green-600 shrink-0" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>
                        <div>
                            <p class="font-semibold text-green-800 text-sm">Ready to Import with Clean Data</p>
                            <p class="text-sm text-green-700 mt-1">All district spellings will be corrected automatically. Click "Confirm & Import" below to proceed.</p>
                        </div>
                    </div>
                `;
                this.parentElement.appendChild(successMsg);
            }
        });
    }

    // Show spinner on submit
    if (confirmForm) {
        confirmForm.addEventListener('submit', function () {
            if (confirmBtn && !confirmBtn.disabled) {
                confirmBtn.disabled = true;
                confirmLbl.textContent = 'Importing… please wait';
                confirmBtn.classList.add('opacity-60', 'cursor-not-allowed');
            }
        });
    }
});
</script>
@endpush
