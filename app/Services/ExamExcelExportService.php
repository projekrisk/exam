<?php

namespace App\Services;

use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ExamExcelExportService
{
    /**
     * Build a multi-sheet (one sheet per class) Excel workbook with per-type
     * score breakdown, editable essay score column, and automatic Excel formula.
     *
     * @param  array<string, mixed>  $meta
     * @param  Collection<int, array<string, mixed>>  $rows
     */
    public function buildWorkbook(array $meta, Collection $rows): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->removeSheetByIndex(0);

        $grouped = $rows->groupBy(fn (array $row) => trim((string) ($row['kelas'] ?? '')) !== '' ? (string) $row['kelas'] : 'Tanpa Kelas');
        if ($grouped->isEmpty()) {
            $grouped = collect(['Rekap Nilai' => collect()]);
        }

        $sortedClasses = $grouped->keys()->sort(fn (string $a, string $b) => $this->compareClassNames($a, $b))->values();
        $usedTitles = [];

        foreach ($sortedClasses as $className) {
            $sheet = new Worksheet($spreadsheet, $this->uniqueSheetTitle($className, $usedTitles));
            $spreadsheet->addSheet($sheet);

            $classRows = $grouped->get($className, collect())->values();
            $this->populateClassSheet($sheet, $meta, $className, $classRows);
        }

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    private function populateClassSheet(Worksheet $sheet, array $meta, string $className, Collection $rows): void
    {
        $hasBreakdown = ! empty($meta['has_type_breakdown']);
        $lastCol = $hasBreakdown ? 'P' : 'N';

        $sheet->setCellValue('A1', 'REKAP NILAI UJIAN - ' . strtoupper((string) $meta['title']));
        $sheet->mergeCells("A1:{$lastCol}1");
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);

        $sheet->setCellValue(
            'A2',
            'Kelas: ' . $className
            . '  |  Mata Pelajaran: ' . $meta['subject']
            . '  |  Mode: ' . $meta['mode']
            . '  |  Jadwal: ' . $meta['schedule']
        );
        $sheet->mergeCells("A2:{$lastCol}2");
        $sheet->getStyle('A2')->getFont()->setSize(10)->getColor()->setRGB('475569');

        $sheet->setCellValue(
            'A3',
            "Total Soal: {$meta['total_questions']} (Objektif: {$meta['objective_count']}, Uraian: {$meta['essay_count']})  |  Peserta Kelas Ini: " . $rows->count()
            . '  |  Catatan: Isi/ubah kolom Skor Uraian (kuning), Nilai Akhir terhitung otomatis dengan rumus Excel.'
        );
        $sheet->mergeCells("A3:{$lastCol}3");
        $sheet->getStyle('A3')->getFont()->setSize(10)->getColor()->setRGB('475569');

        $headerRow = 5;
        if ($hasBreakdown) {
            $w = $meta['type_weights'] ?? [];
            $fmtW = fn (string $k) => $this->formatNum($w[$k] ?? 0);
            $pgCount = (int) ($meta['pg_count'] ?? 0);

            $headers = [
                'No',
                'NIS',
                'Nama Siswa',
                'Kelas',
                'Ruang',
                'Dijawab',
                "PG Benar (/{$pgCount})",
                'Skor PG (Maks ' . $fmtW('pg') . ')',
                'PG Kompleks (Maks ' . $fmtW('pg_kompleks') . ')',
                'Menjodohkan (Maks ' . $fmtW('menjodohkan') . ')',
                'Benar/Salah (Maks ' . $fmtW('benar_salah') . ')',
                'Uraian / Manual (Maks ' . $fmtW('uraian') . ')',
                'Nilai Akhir (Rumus)',
                'Pelanggaran',
                'Status Ujian',
                'Status Koreksi',
            ];
            $editableCol = 'L';
            $scoreStartCol = 'H';
            $scoreEndCol = 'M';
            $finalCol = 'M';
            $violCol = 'N';
        } else {
            $headers = [
                'No',
                'NIS',
                'Nama Siswa',
                'Kelas',
                'Ruang',
                'Dijawab',
                'Benar Objektif',
                'Salah / Kurang',
                'Skor Objektif',
                'Skor Uraian (Manual)',
                'Nilai Akhir (Rumus)',
                'Pelanggaran',
                'Status Ujian',
                'Status Koreksi',
            ];
            $editableCol = 'J';
            $scoreStartCol = 'I';
            $scoreEndCol = 'K';
            $finalCol = 'K';
            $violCol = 'L';
        }

        $sheet->fromArray($headers, null, "A{$headerRow}");
        $sheet->getRowDimension($headerRow)->setRowHeight(26);
        $sheet->getStyle("A{$headerRow}:{$lastCol}{$headerRow}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => '1E293B']],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'EFF6FF'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getStyle("{$editableCol}{$headerRow}")->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()->setRGB('FEF9C3');

        $rowIndex = $headerRow + 1;
        foreach ($rows as $idx => $row) {
            if ($hasBreakdown) {
                $pgCount = (int) ($meta['pg_count'] ?? 0);
                $dataRow = [
                    $idx + 1,
                    $row['nis'],
                    $row['name'],
                    $row['kelas'],
                    $row['ruang'],
                    "{$row['answered_count']} / {$meta['total_questions']}",
                    "{$row['pg_correct']} / {$pgCount}",
                    round((float) ($row['pg_score'] ?? 0), 2),
                    round((float) ($row['pgk_score'] ?? 0), 2),
                    round((float) ($row['match_score'] ?? 0), 2),
                    round((float) ($row['bs_score'] ?? 0), 2),
                    round((float) ($row['essay_score'] ?? 0), 2),
                    "=SUM(H{$rowIndex}:L{$rowIndex})",
                    "{$row['violation_count']} / {$meta['max_violations']}",
                    $row['status_label'],
                    $row['grading_label'],
                ];
            } else {
                $dataRow = [
                    $idx + 1,
                    $row['nis'],
                    $row['name'],
                    $row['kelas'],
                    $row['ruang'],
                    "{$row['answered_count']} / {$meta['total_questions']}",
                    "{$row['objective_correct']} / {$meta['objective_count']}",
                    (int) $row['objective_wrong'],
                    (int) round((float) $row['objective_score']),
                    (int) round((float) $row['essay_score']),
                    "=I{$rowIndex}+J{$rowIndex}",
                    "{$row['violation_count']} / {$meta['max_violations']}",
                    $row['status_label'],
                    $row['grading_label'],
                ];
            }

            $sheet->fromArray($dataRow, null, "A{$rowIndex}");

            if ($idx % 2 === 1) {
                $sheet->getStyle("A{$rowIndex}:{$lastCol}{$rowIndex}")->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()->setRGB('F8FAFC');
            }

            $sheet->getStyle("{$editableCol}{$rowIndex}")->getFill()
                ->setFillType(Fill::FILL_SOLID)
                ->getStartColor()->setRGB('FEFCE8');

            $rowIndex++;
        }

        $lastRow = max($headerRow, $rowIndex - 1);

        $sheet->getStyle("A{$headerRow}:{$lastCol}{$lastRow}")->applyFromArray([
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => 'CBD5E1'],
                ],
                'outline' => [
                    'borderStyle' => Border::BORDER_MEDIUM,
                    'color' => ['rgb' => '94A3B8'],
                ],
            ],
            'alignment' => [
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);

        if ($lastRow > $headerRow) {
            $dataStart = $headerRow + 1;
            $sheet->getStyle("A{$dataStart}:B{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("D{$dataStart}:G{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("{$violCol}{$dataStart}:{$violCol}{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("{$scoreStartCol}{$dataStart}:{$scoreEndCol}{$lastRow}")->getNumberFormat()->setFormatCode('0.##');
            $sheet->getStyle("{$scoreStartCol}{$dataStart}:{$scoreEndCol}{$lastRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle("{$finalCol}{$dataStart}:{$finalCol}{$lastRow}")->getFont()->setBold(true);
        }

        foreach (range('A', $lastCol) as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
    }

    private function formatNum(float|int $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    }

    private function uniqueSheetTitle(string $rawTitle, array &$usedTitles): string
    {
        $clean = preg_replace('/[\\\\\/\?\*\[\]:]/', '-', trim($rawTitle)) ?: 'Rekap';
        $base = mb_substr($clean, 0, 31);
        $candidate = $base;
        $counter = 2;

        while (in_array(mb_strtolower($candidate), $usedTitles, true)) {
            $suffix = " ({$counter})";
            $candidate = mb_substr($base, 0, 31 - mb_strlen($suffix)) . $suffix;
            $counter++;
        }

        $usedTitles[] = mb_strtolower($candidate);

        return $candidate;
    }

    private function compareClassNames(string $a, string $b): int
    {
        $rank = fn (string $k): int => match (true) {
            preg_match('/^XII(?![I])/i', $k) === 1 => 12,
            preg_match('/^XI(?![I])/i', $k) === 1 => 11,
            preg_match('/^X(?![IV])/i', $k) === 1 => 10,
            default => 99,
        };
        $ra = $rank($a);
        $rb = $rank($b);

        return $ra !== $rb ? $ra <=> $rb : strnatcasecmp($a, $b);
    }
}
