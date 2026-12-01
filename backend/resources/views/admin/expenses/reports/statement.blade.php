@extends('admin.layouts.app')

@section('title', 'Expense Statement - ' . $user->name . ' (' . $month->format('M Y') . ')')
@section('breadcrumb', 'Admin / Expenses / Statement')
@section('page_title', 'Expense Statement')

@section('content')
    <div class="mb-4 no-print flex justify-between items-center">
        <a href="{{ route('admin.expenses.reports.monthly') }}"
            class="btn-secondary text-sm px-3 py-1.5 inline-flex items-center gap-2">
            <x-lucide-arrow-left class="w-4 h-4" /> Back to Monthly Summary
        </a>
        <button onclick="window.print()" class="btn-primary text-sm px-4 py-2 inline-flex items-center gap-2 shadow font-bold">
            <x-lucide-printer class="w-4 h-4" /> Print Statement
        </button>
    </div>

    {{-- Printable Area --}}
    <div class="panel p-8 bg-white" id="printable-statement">

        {{-- 1. Screen Header (Normal Web Browser View Only) --}}
        <div class="flex justify-between items-start mb-8 pb-6 border-b-2 border-slate-200 no-print">
            <div>
                <h1 class="text-3xl font-black text-slate-900 tracking-tight">Expense Statement</h1>
                <p class="text-slate-500 mt-1 font-medium">Reimbursement Report</p>
            </div>
            <div class="text-right">
                <h2 class="text-xl font-bold text-slate-800">{{ $user->name }}</h2>
                <p class="text-slate-500">Employee ID: #{{ $user->id }}</p>
                <p class="text-brand-600 font-bold mt-2 bg-brand-50 px-3 py-1 rounded-md inline-block">Period:
                    {{ $month->format('F Y') }}</p>
            </div>
        </div>

        {{-- 2. Print-Only Corporate Header (Appears only on Printed A4 Paper) --}}
        <div class="print-only text-center border-b border-slate-800 pb-2 mb-2">
            <h1 class="text-base font-black tracking-wider uppercase text-black font-serif">KONICHIWA CHEMICAL PRIVATE LIMITED</h1>
            <p class="text-[11px] font-bold text-slate-700 uppercase tracking-wide mt-0.5">Monthly Expense Reimbursement Statement</p>
            <div class="flex justify-between items-center text-[10px] text-slate-800 mt-1.5 pt-1 border-t border-slate-300">
                <span><strong>Employee:</strong> {{ $user->name }} (ID: {{ $user->employee_id ?: '#' . $user->id }})</span>
                <span><strong>Department:</strong> {{ $user->department ?: 'Field Operations' }}</span>
                <span><strong>Period:</strong> {{ $month->format('F Y') }}</span>
                <span><strong>Print Date:</strong> {{ now()->format('d/m/Y') }}</span>
            </div>
        </div>

        {{-- Details Table --}}
        <div class="mb-4">
            <table class="statement-table w-full text-left border-collapse border border-slate-300">
                <thead>
                    <tr class="bg-slate-100 text-slate-700 text-xs uppercase tracking-wider">
                        <th class="p-3 border border-slate-300 font-bold">Date</th>
                        <th class="p-3 border border-slate-300 font-bold text-right">Food</th>
                        <th class="p-3 border border-slate-300 font-bold text-right">Hotel</th>
                        <th class="p-3 border border-slate-300 font-bold text-right">Travel</th>
                        <th class="p-3 border border-slate-300 font-bold text-right">Stationery</th>
                        <th class="p-3 border border-slate-300 font-bold text-right">Misc</th>
                        <th class="p-3 border border-slate-300 font-bold text-right">Other</th>
                        <th class="p-3 border border-slate-300 font-bold text-right text-brand-700 bg-brand-50">Auto Travel</th>
                        <th class="p-3 border border-slate-300 font-black text-right text-slate-900">Day Total</th>
                    </tr>
                </thead>
                <tbody class="text-sm">
                    @forelse($statementData as $data)
                        <tr class="hover:bg-slate-50 transition border-b border-slate-200">
                            <td class="p-3 border border-slate-300 font-semibold text-slate-800 whitespace-nowrap">{{ $data['date_formatted'] }}</td>
                            <td class="p-3 border border-slate-300 text-right text-slate-600">
                                {{ $data['food'] > 0 ? '₹' . number_format($data['food'], 2) : '-' }}</td>
                            <td class="p-3 border border-slate-300 text-right text-slate-600">
                                {{ $data['hotel'] > 0 ? '₹' . number_format($data['hotel'], 2) : '-' }}</td>
                            <td class="p-3 border border-slate-300 text-right text-slate-600">
                                {{ $data['travel'] > 0 ? '₹' . number_format($data['travel'], 2) : '-' }}</td>
                            <td class="p-3 border border-slate-300 text-right text-slate-600">
                                {{ $data['stationery'] > 0 ? '₹' . number_format($data['stationery'], 2) : '-' }}</td>
                            <td class="p-3 border border-slate-300 text-right text-slate-600">
                                {{ $data['misc'] > 0 ? '₹' . number_format($data['misc'], 2) : '-' }}</td>
                            <td class="p-3 border border-slate-300 text-right text-slate-600">
                                {{ $data['other'] > 0 ? '₹' . number_format($data['other'], 2) : '-' }}</td>
                            <td class="p-3 border border-slate-300 text-right font-medium text-brand-600 bg-brand-50/50">
                                {{ $data['system_travel'] > 0 ? '₹' . number_format($data['system_travel'], 2) : '-' }}</td>
                            <td class="p-3 border border-slate-300 text-right font-bold text-slate-900">₹{{ number_format($data['day_total'], 2) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="p-6 text-center text-slate-500 italic border border-slate-300">No approved expenses recorded for this month.</td>
                        </tr>
                    @endforelse
                </tbody>
                <tfoot>
                    <tr class="bg-slate-200 text-slate-900 font-bold border-t-2 border-slate-400">
                        <td class="p-2 sm:p-3 border border-slate-300 uppercase font-black">TOTALS (₹)</td>
                        <td class="p-2 sm:p-3 border border-slate-300 text-right font-bold">{{ $totals['food'] > 0 ? number_format($totals['food'], 2) : '-' }}</td>
                        <td class="p-2 sm:p-3 border border-slate-300 text-right font-bold">{{ $totals['hotel'] > 0 ? number_format($totals['hotel'], 2) : '-' }}</td>
                        <td class="p-2 sm:p-3 border border-slate-300 text-right font-bold">{{ $totals['travel'] > 0 ? number_format($totals['travel'], 2) : '-' }}</td>
                        <td class="p-2 sm:p-3 border border-slate-300 text-right font-bold">{{ $totals['stationery'] > 0 ? number_format($totals['stationery'], 2) : '-' }}</td>
                        <td class="p-2 sm:p-3 border border-slate-300 text-right font-bold">{{ $totals['misc'] > 0 ? number_format($totals['misc'], 2) : '-' }}</td>
                        <td class="p-2 sm:p-3 border border-slate-300 text-right font-bold">{{ $totals['other'] > 0 ? number_format($totals['other'], 2) : '-' }}</td>
                        <td class="p-2 sm:p-3 border border-slate-300 text-right font-black bg-slate-100">{{ $totals['system_travel'] > 0 ? number_format($totals['system_travel'], 2) : '-' }}</td>
                        <td class="p-2 sm:p-3 border border-slate-300 text-right font-black text-slate-900 bg-slate-300/80">₹{{ number_format($totals['grand_total'], 2) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>

        {{-- 3. On-Screen Summary Card (Normal Web Browser View Only) --}}
        @if($statementData->count() > 0)
            <div class="flex justify-end mt-8 no-print">
                <div class="w-full max-w-sm bg-slate-50 rounded-xl p-6 border border-slate-200">
                    <h3 class="font-bold text-slate-800 uppercase tracking-widest text-xs mb-4 border-b border-slate-200 pb-2">
                        Category Summary</h3>

                    <div class="space-y-3 text-sm">
                        <div class="flex justify-between items-center">
                            <span class="text-slate-600">Total Food</span>
                            <span class="font-medium text-slate-900">₹{{ number_format($totals['food'], 2) }}</span>
                        </div>
                        <div class="flex justify-between items-center">
                            <span class="text-slate-600">Total Hotel</span>
                            <span class="font-medium text-slate-900">₹{{ number_format($totals['hotel'], 2) }}</span>
                        </div>
                        <div class="flex justify-between items-center">
                            <span class="text-slate-600">Total Manual Travel</span>
                            <span class="font-medium text-slate-900">₹{{ number_format($totals['travel'], 2) }}</span>
                        </div>
                        <div class="flex justify-between items-center">
                            <span class="text-slate-600">Total Stationery</span>
                            <span class="font-medium text-slate-900">₹{{ number_format($totals['stationery'], 2) }}</span>
                        </div>
                        <div class="flex justify-between items-center">
                            <span class="text-slate-600">Total Misc</span>
                            <span class="font-medium text-slate-900">₹{{ number_format($totals['misc'], 2) }}</span>
                        </div>
                        <div class="flex justify-between items-center">
                            <span class="text-slate-600">Total Other</span>
                            <span class="font-medium text-slate-900">₹{{ number_format($totals['other'], 2) }}</span>
                        </div>
                        <div class="flex justify-between items-center pt-2 border-t border-slate-200">
                            <span class="text-brand-600 font-bold">Total Auto Travel</span>
                            <span class="font-bold text-brand-600">₹{{ number_format($totals['system_travel'], 2) }}</span>
                        </div>

                        <div class="flex justify-between items-center pt-4 mt-2 border-t-2 border-slate-300">
                            <span class="text-lg font-black text-slate-900">Grand Total</span>
                            <span class="text-2xl font-black text-slate-900">₹{{ number_format($totals['grand_total'], 2) }}</span>
                        </div>
                    </div>
                </div>
            </div>
        @endif

        {{-- 4. Print-Only Signatures & Net Payable Footer (Appears only on Printed A4 Paper) --}}
        <div class="print-only mt-3 pt-2">
            <div class="flex justify-between items-center text-[10px] text-slate-800 bg-slate-100 border border-slate-300 px-3 py-1 mb-8">
                <span><strong>Manual Total:</strong> ₹{{ number_format($totals['food'] + $totals['hotel'] + $totals['travel'] + $totals['stationery'] + $totals['misc'] + $totals['other'], 2) }}</span>
                <span>•</span>
                <span><strong>Auto Travel Total:</strong> ₹{{ number_format($totals['system_travel'], 2) }}</span>
                <span>•</span>
                <span class="font-bold"><strong>Net Payable Amount:</strong> ₹{{ number_format($totals['grand_total'], 2) }}</span>
            </div>

            <div class="grid grid-cols-2 gap-12 text-center text-[10.5px] pt-4">
                <div>
                    <div class="border-b border-black pb-1 mb-1 mx-12"></div>
                    <span class="font-bold uppercase tracking-wider text-black">Employee Signature</span>
                </div>
                <div>
                    <div class="border-b border-black pb-1 mb-1 mx-12"></div>
                    <span class="font-bold uppercase tracking-wider text-black">Approved By</span>
                </div>
            </div>
        </div>

        {{-- On-Screen Disclaimer (Hidden on Print) --}}
        <div class="mt-16 text-center text-sm text-slate-400 no-print">
            <p>This statement only includes <strong class="text-slate-600">Final Approved</strong> expenses (status:
                approved) and System-generated travel calculations.</p>
            <p class="text-xs mt-1">Expenses with status "temp_approved" (verified by manager) are <strong
                    class="text-slate-600">NOT</strong> included until final HR approval.</p>
        </div>
    </div>

    <style>
        .print-only {
            display: none;
        }

        @page {
            size: A4 portrait;
            margin: 6mm 8mm;
        }

        @media print {
            html, body {
                margin: 0 !important;
                padding: 0 !important;
                background: #fff !important;
                color: #000 !important;
                font-size: 10px !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }

            .no-print {
                display: none !important;
            }

            .print-only {
                display: block !important;
            }

            body * {
                visibility: hidden;
            }

            #printable-statement,
            #printable-statement * {
                visibility: visible;
            }

            #printable-statement {
                position: absolute !important;
                left: 0 !important;
                top: 0 !important;
                width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
                box-shadow: none !important;
                border: none !important;
            }

            .statement-table {
                font-size: 9px !important;
                border-collapse: collapse !important;
                width: 100% !important;
            }

            .statement-table th {
                padding: 2.5px 3px !important;
                font-size: 9px !important;
                background-color: #e2e8f0 !important;
                color: #000 !important;
                border: 1px solid #94a3b8 !important;
            }

            .statement-table td {
                padding: 1.5px 3px !important;
                font-size: 8.5px !important;
                line-height: 1.15 !important;
                border: 1px solid #cbd5e1 !important;
            }

            .statement-table tfoot td {
                padding: 2.5px 3px !important;
                font-size: 9px !important;
                font-weight: 800 !important;
                background-color: #cbd5e1 !important;
                border: 1px solid #94a3b8 !important;
            }
        }
    </style>
@endsection
