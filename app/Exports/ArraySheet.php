<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ArraySheet implements FromCollection, WithHeadings, WithTitle, WithStyles
{
    public function __construct(
        protected Collection $rows,
        protected array $headings,
        protected string $title,
    ) {}

    public function collection(): Collection
    {
        return $this->rows->map(function ($row) {
            if ($row instanceof Collection) {
                return $row->map(fn ($value) => $this->normalizeValue($value));
            }

            if (is_array($row)) {
                return collect($row)->map(fn ($value) => $this->normalizeValue($value));
            }

            return $this->normalizeValue($row);
        });
    }

    protected function normalizeValue(mixed $value): mixed
    {
        if ($value instanceof \BackedEnum) {
            return $value->value;
        }

        if ($value instanceof \UnitEnum) {
            return $value->name;
        }

        return $value;
    }

    public function headings(): array
    {
        return $this->headings;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true, 'size' => 12]],
        ];
    }
}
