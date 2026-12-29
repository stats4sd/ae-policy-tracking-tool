<?php

namespace App\Exports\AssessmentDataExport;

use App\Exports\ExportStyles;
use App\Models\Assessment;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class PolicyDocumentExport implements FromCollection, ShouldAutoSize, WithHeadings, WithMapping, WithStyles, WithTitle
{
    use ExportStyles;

    public function __construct(public Assessment $assessment) {}

    /**
     * @return Collection
     */
    public function collection()
    {
        return $this->assessment->policyDocuments()->with('documentType')->get();
    }

    public function map($row): array
    {
        return [
            $this->assessment->id,
            $this->assessment->title,
            $row->name,
            $row->documentType?->name,
            $row->comments,
            $row->extracts()->count(),
            $row->statements()->distinct()->count('statements.id'),
        ];
    }

    public function headings(): array
    {
        return [
            'Assessment ID',
            'Assessment',
            'Name',
            'Document Type',
            'Comments',
            '# Extracts',
            '# Statements',
        ];
    }

    public function title(): string
    {
        return 'Policy Documents';
    }

    public function styles(Worksheet $sheet)
    {
        $sheet->getStyle('1')->applyFromArray($this->headingStyle());
    }
}
