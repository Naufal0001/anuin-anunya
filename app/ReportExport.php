<?php

namespace App;

use Dompdf\Dompdf;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\Response;

final class ReportExport
{
    /**
     * @param  list<string>  $metadata
     * @param  array{totals:array<string,int>,breakdown:array<string,array<string,int>>}  $summary
     * @param  array<int,array<string,mixed>>  $rows
     */
    public static function download(string $format, array $metadata, array $summary, array $rows): Response
    {
        $labels = StudentReport::LABELS;
        foreach ($summary['breakdown'] as $group => $counts) {
            $parts = [];
            foreach ($counts as $key => $count) {
                $parts[] = ($group === 'categories' ? $key : ($labels[$key] ?? $key)).' ('.$count.')';
            }
            $metadata[] = $labels[$group].' · '.implode(', ', $parts);
        }
        $headers = ['NIS', 'Nama siswa', 'Kelas', ...array_map(fn ($key) => $labels[$key], array_keys($summary['totals']))];
        $totals = ['', 'Total', '', ...array_values($summary['totals'])];
        $data = array_map(fn ($row) => [(string) $row['number'], $row['name'], $row['classes'], ...array_values($row['counts'])], $rows);
        $filename = 'laporan-'.now('Asia/Jakarta')->format('Ymd-Hi').'.'.$format;
        $private = ['Cache-Control' => 'private, no-store'];
        if ($format === 'pdf') {
            $pdf = new Dompdf;
            $pdf->setPaper('A4', 'landscape');
            $pdf->loadHtml(view('reports.pdf', compact('metadata', 'headers', 'totals', 'data'))->render(), 'UTF-8');
            $pdf->render();
            $pdf->getCanvas()->page_text(755, 560, '{PAGE_NUM} / {PAGE_COUNT}', 'Helvetica', 9);

            return response($pdf->output(), 200, $private + ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$filename.'"']);
        }

        return response()->streamDownload(function () use ($metadata, $headers, $totals, $data) {
            $options = new Options;
            $options->setColumnWidthForRange(21, 1, count($headers));
            $options->setColumnWidth(36, 2);
            $writer = new Writer($options);
            $writer->openToFile('php://output');
            $bold = (new Style)->setFontBold();
            $write = static function (array $values, ?Style $style = null) use ($writer) {
                // Explicit string cells preserve NIS and prevent formulas in user-entered text.
                $writer->addRow(new Row(array_map(fn ($v) => is_string($v) ? new StringCell($v, $style) : Cell::fromValue($v, $style), $values)));
            };
            foreach ($metadata as $line) {
                $write([$line]);
            }
            $write($headers, $bold);
            $write($totals, $bold);
            foreach ($data as $row) {
                $write($row);
            }
            $writer->close();
        }, $filename, $private + ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
