<?php

namespace App\Exports;

use App\Models\Claim;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

/** Sheet 2: trip details of approved claims that have them, for the chosen month. */
class TripDetailsSheet implements FromArray, WithEvents, WithTitle
{
    public function __construct(private int $month, private int $year) {}

    public function title(): string
    {
        return 'Travel Description';
    }

    public function array(): array
    {
        return [];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();

                $claims = Claim::query()
                    ->fullyApproved()
                    ->forPeriod($this->month, $this->year)
                    ->where(fn ($q) => $q->whereNotNull('trip_from')->orWhereNotNull('trip_to')->orWhereNotNull('trip_date')->orWhereNotNull('trip_job'))
                    ->orderBy('full_name')
                    ->orderBy('trip_date')
                    ->orderBy('submitted_at')
                    ->get()
                    ->filter(fn (Claim $c) => trim((string) $c->trip_from.(string) $c->trip_to.(string) $c->trip_job) !== '' || $c->trip_date);

                ExportHelper::title($sheet, 'Travel Description ('.ExportHelper::periodLabel($this->month, $this->year).')');
                ExportHelper::redLine($sheet, 'B3:H3');

                // Two header rows (4-5): "Date" spans Start | End and "Destination" spans From | To. Table starts at column B.
                // B Full Name | C Staff No | D Start | E End | F From | G To | H Description
                $sheet->setCellValue('B4', 'FULL NAME');
                $sheet->setCellValue('C4', 'STAFF NO');
                $sheet->setCellValue('D4', 'DATE');
                $sheet->setCellValue('D5', 'START');
                $sheet->setCellValue('E5', 'END');
                $sheet->setCellValue('F4', 'DESTINATION');
                $sheet->setCellValue('F5', 'FROM');
                $sheet->setCellValue('G5', 'TO');
                $sheet->setCellValue('H4', 'DESCRIPTION');
                foreach (['B', 'C', 'H'] as $col) {
                    $sheet->mergeCells("{$col}4:{$col}5");
                }
                $sheet->mergeCells('D4:E4');
                $sheet->mergeCells('F4:G4');
                ExportHelper::styleHeaderRange($sheet, 'B4:H5');
                $sheet->getRowDimension(4)->setRowHeight(22);
                $sheet->getRowDimension(5)->setRowHeight(22);

                $r = 5;
                foreach ($claims->values() as $c) {
                    $r++;
                    $sheet->setCellValue("B{$r}", $c->full_name);
                    $sheet->setCellValueExplicit("C{$r}", (string) $c->staff_no, DataType::TYPE_STRING);
                    $sheet->setCellValueExplicit("D{$r}", $c->trip_date ? $c->trip_date->format('d/m/Y') : '-', DataType::TYPE_STRING);
                    $sheet->setCellValueExplicit("E{$r}", $c->trip_end_date ? $c->trip_end_date->format('d/m/Y') : '-', DataType::TYPE_STRING);
                    $sheet->setCellValue("F{$r}", $c->trip_from ?: '-');
                    $sheet->setCellValue("G{$r}", $c->trip_to ?: '-');
                    $sheet->setCellValue("H{$r}", $c->trip_job ?: '-');
                    // Long names / descriptions wrap inside their columns, so the table never gets wider.
                    $lines = max(
                        (int) ceil(mb_strlen((string) $c->full_name) / 27),
                        (int) ceil(mb_strlen((string) $c->trip_from) / 25),
                        (int) ceil(mb_strlen((string) $c->trip_to) / 25),
                        (int) ceil(mb_strlen((string) $c->trip_job) / 55),
                        1
                    );
                    $sheet->getRowDimension($r)->setRowHeight(max(20, 13 * $lines + 7));
                }
                $lastData = $r;

                if ($claims->isEmpty()) {
                    $r++;
                    $sheet->mergeCells("B{$r}:H{$r}");
                    $sheet->setCellValue("B{$r}", 'No trip details for this month.');
                    $lastData = $r;
                }

                ExportHelper::styleTable($sheet, "B6:H{$lastData}");
                $sheet->getStyle("B6:H{$lastData}")->getAlignment()->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
                $sheet->getStyle("C6:G{$lastData}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $sheet->getStyle("B6:B{$lastData}")->getAlignment()->setIndent(1);
                if (! $claims->isEmpty()) {
                    for ($i = 7; $i <= $lastData; $i += 2) {
                        ExportHelper::stripe($sheet, "B{$i}:H{$i}");
                    }
                }
                ExportHelper::outerFrame($sheet, "B4:H{$lastData}");
                $sheet->getSheetView()->setZoomScale(90);
                ExportHelper::printFooter($sheet);

                foreach (['A' => 2, 'B' => 28, 'C' => 13, 'D' => 13, 'E' => 13, 'F' => 26, 'G' => 26, 'H' => 50] as $col => $w) {
                    $sheet->getColumnDimension($col)->setWidth($w);
                }


                $page = $sheet->getPageSetup();
                $page->setOrientation('landscape');
                $page->setFitToWidth(1);
                $page->setFitToHeight(0);
                $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(4, 5);
            },
        ];
    }
}
