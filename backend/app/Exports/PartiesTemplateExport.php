<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class PartiesTemplateExport implements FromArray, WithHeadings, WithStyles, WithColumnWidths
{
    public function array(): array
    {
        // Sample data rows
        return [
            [
                'PTY-001',
                'ABC Traders',
                'John Doe',
                '9876543210',
                'abc@example.com',
                '123 MG Road',
                'Ahmedabad',
                'Sanand GIDC',
                'Sanand',
                'Gujarat',
                '382110',
                'Retailer',
                'A',
                '50000',
                '30',
                '1500',
                '1',
                '500 sqft',
                '23.0225',
                '72.5714',
                'employee@company.com',
            ],
            [
                'PTY-002',
                'XYZ Distributors',
                'Jane Smith',
                '9876543211',
                'xyz@example.com',
                '456 Park Avenue',
                'Mumbai',
                'Andheri West',
                'Mumbai',
                'Maharashtra',
                '400058',
                'Distributor',
                'B',
                '100000',
                '45',
                '2000',
                '1',
                '1000 sqft',
                '19.0760',
                '72.8777',
                'sales@company.com',
            ],
        ];
    }

    public function headings(): array
    {
        return [
            'Party Code',
            'Name *',
            'Owner Name',
            'Mobile *',
            'Email',
            'Address',
            'District',
            'Area',
            'City',
            'State',
            'Pincode',
            'Party Type',
            'Category',
            'Credit Limit',
            'Credit Days',
            'Opening Balance',
            'Is Active',
            'Land Area',
            'Latitude',
            'Longitude',
            'Employee Email',
        ];
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => [
                'font' => [
                    'bold' => true,
                    'color' => ['rgb' => 'FFFFFF'],
                ],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '7367F0'],
                ],
            ],
            2 => [
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'FFF9C4'],
                ],
            ],
            3 => [
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'FFF9C4'],
                ],
            ],
        ];
    }

    public function columnWidths(): array
    {
        return [
            'A' => 12,
            'B' => 25,
            'C' => 18,
            'D' => 15,
            'E' => 25,
            'F' => 30,
            'G' => 15,
            'H' => 15,
            'I' => 15,
            'J' => 15,
            'K' => 10,
            'L' => 15,
            'M' => 10,
            'N' => 12,
            'O' => 12,
            'P' => 15,
            'Q' => 10,
            'R' => 15,
            'S' => 10,
            'T' => 10,
            'U' => 25,
        ];
    }
}
