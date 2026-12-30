<?php

namespace App\Exports\AssessmentDataExport;

use App\Exports\ExportStyles;
use App\Models\Assessment;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class PriorityActionExport implements FromCollection, WithColumnWidths, WithHeadings, WithMapping, WithStyles, WithTitle
{
    use ExportStyles;

    public function __construct(public Assessment $assessment) {}

    /**
     * @return Collection
     */
    public function collection()
    {
        // Only this assessment's own priority actions, and the counts below are this assessment's.
        return $this->assessment->priorityActions()->ordered()->with(['statements', 'extracts', 'themes'])->get();
    }

    public function headings(): array
    {
        return [
            'Assessment ID',
            'Assessment',
            'Priority Action',
            'Priority Action Text',
            '# Themes',
            '# Statements',
            '# Extracts',
        ];
    }

    public function map($row): array
    {
        return [
            $this->assessment->id,
            $this->assessment->id,
            $row->code,
            $row->name,
            $row->themes()->count(),
            $row->statements()->count(),
            $row->extracts()->count(),
        ];
    }

    public function title(): string
    {
        return 'Priority Actions';
    }

    public function styles(Worksheet $sheet)
    {
        $sheet->getStyle('1')->applyFromArray($this->headingStyle());
    }

    public function columnWidths(): array
    {
        return [
            'A' => 12,
            'B' => 12,
            'C' => 15,
            'D' => 30,
            'E' => 10,
            'F' => 10,
            'G' => 10,
        ];
    }
}
