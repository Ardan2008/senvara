<?php

namespace App\Services\AI;

use App\Models\AIMessage;
use App\Models\User;
use Dompdf\Dompdf;
use Dompdf\Options;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;

class AIReportExportService
{
    /** @return array{title:string, owner:string, period:string, generated_at:string, metrics:list<array{label:string,value:string|int|float,kind:string}>, columns:list<array{label:string,key:string,kind:string}>, rows:list<array<string,string|int|float>>} */
    public function documentFor(AIMessage $message, User $owner): array
    {
        if ($message->role !== 'assistant') {
            throw new RuntimeException('Report data is unavailable.');
        }

        $data = $message->tool_data ?? [];
        $tool = $message->tool_used;
        $chart = $data['__ai_charts'][0] ?? null;
        $title = match ($tool) {
            'get_sales_summary' => 'Sales Summary',
            'get_top_products' => 'Top Products',
            'calculate_profit' => 'Profit Analysis',
            'get_low_stock_products' => 'Low Stock Products',
            'get_expense_summary' => 'Expense Summary',
            'render_business_chart' => is_array($chart) ? match ($chart['type'] ?? null) {
                'sales_trend' => 'Sales Trend',
                'revenue_vs_expenses' => 'Revenue vs. Expenses',
                'top_products' => 'Top Products',
                default => null,
            } : null,
            default => null,
        };

        if (! is_string($title) || $title === '') {
            throw new RuntimeException('This response does not contain an exportable report.');
        }

        $metrics = [];
        $columns = [];
        $rows = [];
        $period = $this->periodLabel($data['start_date'] ?? null, $data['end_date'] ?? null, $data['period'] ?? null);

        if ($tool === 'get_sales_summary') {
            $metrics = [
                $this->metric('Transactions', $data['total_transactions'] ?? null, 'integer'),
                $this->metric('Sales', $data['total_sales'] ?? null, 'currency'),
                $this->metric('Gross profit', $data['gross_profit'] ?? null, 'currency'),
            ];
        } elseif ($tool === 'calculate_profit') {
            $metrics = [
                $this->metric('Sales', $data['total_sales'] ?? null, 'currency'),
                $this->metric('Product costs', $data['total_cost'] ?? null, 'currency'),
                $this->metric('Gross profit', $data['gross_profit'] ?? null, 'currency'),
                $this->metric('Recorded expenses', $data['total_expenses'] ?? null, 'currency'),
                $this->metric('Estimated net profit', $data['estimated_net_profit'] ?? null, 'currency'),
            ];
            $note = $data['note'] ?? null;
            if (is_string($note) && $note !== '') {
                $metrics[] = ['label' => 'Note', 'value' => $note, 'kind' => 'text'];
            }
        } elseif ($tool === 'get_top_products') {
            $products = $this->requireList($data['products'] ?? null);
            $columns = [
                $this->column('Product', 'product_name'), $this->column('SKU', 'sku'),
                $this->column('Units sold', 'total_quantity', 'integer'), $this->column('Sales', 'total_sales', 'currency'),
            ];
            foreach ($products as $product) {
                $rows[] = [
                    'product_name' => $this->text($product['product_name'] ?? null),
                    'sku' => $this->text($product['sku'] ?? ''),
                    'total_quantity' => $this->integer($product['total_quantity'] ?? null),
                    'total_sales' => $this->money($product['total_sales'] ?? null),
                ];
            }
        } elseif ($tool === 'get_low_stock_products') {
            $products = $this->requireList($data['products'] ?? null);
            $columns = [
                $this->column('Product', 'name'), $this->column('SKU', 'sku'),
                $this->column('Available stock', 'stock', 'integer'), $this->column('Minimum stock', 'minimum_stock', 'integer'),
                $this->column('Unit', 'unit'),
            ];
            foreach ($products as $product) {
                $rows[] = [
                    'name' => $this->text($product['name'] ?? null), 'sku' => $this->text($product['sku'] ?? ''),
                    'stock' => $this->integer($product['stock'] ?? null), 'minimum_stock' => $this->integer($product['minimum_stock'] ?? null),
                    'unit' => $this->text($product['unit'] ?? ''),
                ];
            }
        } elseif ($tool === 'get_expense_summary') {
            $metrics = [
                $this->metric('Transactions', $data['total_transactions'] ?? null, 'integer'),
                $this->metric('Total expenses', $data['total_expenses'] ?? null, 'currency'),
            ];
            $categories = $this->requireList($data['categories'] ?? null);
            $columns = [
                $this->column('Category', 'category'), $this->column('Transactions', 'total_transactions', 'integer'),
                $this->column('Amount', 'total_amount', 'currency'),
            ];
            foreach ($categories as $category) {
                $rows[] = [
                    'category' => $this->text($category['category'] ?? 'Uncategorized'),
                    'total_transactions' => $this->integer($category['total_transactions'] ?? null),
                    'total_amount' => $this->money($category['total_amount'] ?? null),
                ];
            }
        } elseif ($tool === 'render_business_chart') {
            if (! is_array($chart) || ! in_array($chart['type'] ?? null, ['sales_trend', 'revenue_vs_expenses', 'top_products'], true)) {
                throw new RuntimeException('Report data is unavailable.');
            }
            $period = $this->periodLabel($chart['start_date'] ?? null, $chart['end_date'] ?? null, $chart['period'] ?? null);
            if ($chart['type'] === 'top_products') {
                $columns = [$this->column('Product', 'product_name'), $this->column('Units sold', 'quantity_sold', 'integer')];
                foreach ($this->requireList($chart['data'] ?? null) as $row) {
                    $rows[] = ['product_name' => $this->text($row['product_name'] ?? null), 'quantity_sold' => $this->integer($row['quantity_sold'] ?? null)];
                }
            } elseif ($chart['type'] === 'sales_trend') {
                $columns = [$this->column('Date', 'date', 'date'), $this->column('Revenue', 'revenue', 'currency')];
                foreach ($this->requireList($chart['data'] ?? null) as $row) {
                    $rows[] = ['date' => $this->date($row['date'] ?? null), 'revenue' => $this->money($row['revenue'] ?? null)];
                }
            } else {
                $columns = [$this->column('Date', 'date', 'date'), $this->column('Revenue', 'revenue', 'currency'), $this->column('Expenses', 'expenses', 'currency')];
                foreach ($this->requireList($chart['data'] ?? null) as $row) {
                    $rows[] = ['date' => $this->date($row['date'] ?? null), 'revenue' => $this->money($row['revenue'] ?? null), 'expenses' => $this->money($row['expenses'] ?? null)];
                }
            }
        }

        if ($metrics === [] && $columns === []) {
            throw new RuntimeException('Report data is unavailable.');
        }

        return [
            'title' => $title,
            'owner' => $this->text($owner->name),
            'period' => $period,
            'snapshot_at' => $message->created_at->copy()->setTimezone('Asia/Jakarta')->format('M j, Y H:i').' WIB',
            'generated_at' => now('Asia/Jakarta')->format('M j, Y H:i').' WIB',
            'metrics' => $metrics,
            'columns' => $columns,
            'rows' => $rows,
        ];
    }

    public function pdf(array $document): string
    {
        $escape = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $metricsHtml = '';
        foreach ($document['metrics'] as $metric) {
            $metricsHtml .= '<tr><th>'.$escape($metric['label']).'</th><td>'.$escape($this->displayValue($metric['value'], $metric['kind'])).'</td></tr>';
        }
        $tableHtml = '';
        if ($document['columns'] !== []) {
            $tableHtml .= '<table class="data"><thead><tr>';
            foreach ($document['columns'] as $column) {
                $tableHtml .= '<th>'.$escape($column['label']).'</th>';
            }
            $tableHtml .= '</tr></thead><tbody>';
            foreach ($document['rows'] as $row) {
                $tableHtml .= '<tr>';
                foreach ($document['columns'] as $column) {
                    $tableHtml .= '<td>'.$escape($this->displayValue($row[$column['key']] ?? '', $column['kind'])).'</td>';
                }
                $tableHtml .= '</tr>';
            }
            if ($document['rows'] === []) {
                $tableHtml .= '<tr><td colspan="'.count($document['columns']).'">No records are available in this report snapshot.</td></tr>';
            }
            $tableHtml .= '</tbody></table>';
        }

        $html = '<!doctype html><html><head><meta charset="utf-8"><style>
            @page { margin: 34px 38px 48px; }
            body { font-family: DejaVu Sans, sans-serif; color: #172B67; font-size: 10px; }
            .brand { font-size: 21px; font-weight: bold; letter-spacing: 1.4px; color: #172B67; border-bottom: 3px solid #16A6E0; padding-bottom: 8px; }
            h1 { color: #172B67; font-size: 19px; margin: 20px 0 12px; }
            .meta { color: #475569; line-height: 1.7; margin-bottom: 16px; }
            .metrics, .data { width: 100%; border-collapse: collapse; margin: 10px 0 18px; }
            th { background: #F0F8FF; color: #172B67; text-align: left; font-weight: bold; }
            th, td { padding: 7px 8px; border: 1px solid #D8E4F0; vertical-align: top; }
            .data thead { display: table-header-group; } .data tr { page-break-inside: avoid; }
            .empty { color: #64748B; padding: 12px 0; }
            </style></head><body><div class="brand">SENVARA</div><h1>'.$escape($document['title']).'</h1><div class="meta">Business owner: '.$escape($document['owner']).'<br>Period: '.$escape($document['period']).'<br>Report snapshot: '.$escape($document['snapshot_at']).'<br>Generated: '.$escape($document['generated_at']).'</div>';
        if ($metricsHtml !== '') {
            $html .= '<table class="metrics"><tbody>'.$metricsHtml.'</tbody></table>';
        }
        if ($tableHtml !== '') {
            $html .= $tableHtml;
        }
        $html .= '</body></html>';

        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', count($document['columns']) > 4 ? 'landscape' : 'portrait');
        $dompdf->render();
        $canvas = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');
        $canvas->page_text($canvas->get_width() - 105, $canvas->get_height() - 25, 'Page {PAGE_NUM} of {PAGE_COUNT}', $font, 8, [0.35, 0.40, 0.48]);

        return $dompdf->output();
    }

    public function xlsx(array $document): string
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('Business Report');
        $sheet->setCellValue('A1', 'SENVARA');
        $sheet->setCellValue('A2', $document['title']);
        $sheet->setCellValue('A3', 'Business owner');
        $sheet->setCellValueExplicit('B3', $document['owner'], DataType::TYPE_STRING);
        $sheet->setCellValue('A4', 'Period');
        $sheet->setCellValueExplicit('B4', $document['period'], DataType::TYPE_STRING);
        $sheet->setCellValue('A5', 'Generated');
        $sheet->setCellValueExplicit('B5', $document['generated_at'], DataType::TYPE_STRING);
        $sheet->setCellValue('A6', 'Report snapshot');
        $sheet->setCellValueExplicit('B6', $document['snapshot_at'], DataType::TYPE_STRING);
        $rowNumber = 8;

        if ($document['metrics'] !== []) {
            $sheet->setCellValue('A'.$rowNumber, 'Summary');
            $rowNumber++;
            $sheet->setCellValue('A'.$rowNumber, 'Metric');
            $sheet->setCellValue('B'.$rowNumber, 'Value');
            $sheet->getStyle('A'.$rowNumber.':B'.$rowNumber)->applyFromArray($this->headerStyle());
            $rowNumber++;
            foreach ($document['metrics'] as $metric) {
                $sheet->setCellValueExplicit('A'.$rowNumber, $metric['label'], DataType::TYPE_STRING);
                $this->writeValue($sheet, 'B'.$rowNumber, $metric['value'], $metric['kind']);
                $rowNumber++;
            }
            $rowNumber++;
        }

        if ($document['columns'] !== []) {
            $headerRow = $rowNumber;
            foreach ($document['columns'] as $index => $column) {
                $cell = $this->columnName($index + 1).$headerRow;
                $sheet->setCellValueExplicit($cell, $column['label'], DataType::TYPE_STRING);
            }
            $lastColumn = $this->columnName(count($document['columns']));
            $sheet->getStyle('A'.$headerRow.':'.$lastColumn.$headerRow)->applyFromArray($this->headerStyle());
            $rowNumber++;
            foreach ($document['rows'] as $record) {
                foreach ($document['columns'] as $index => $column) {
                    $this->writeValue($sheet, $this->columnName($index + 1).$rowNumber, $record[$column['key']] ?? '', $column['kind']);
                }
                $rowNumber++;
            }
            if ($document['rows'] === []) {
                $sheet->setCellValueExplicit('A'.$rowNumber, 'No records are available in this report snapshot.', DataType::TYPE_STRING);
            }
            $sheet->freezePane('A'.($headerRow + 1));
            $sheet->setAutoFilter('A'.$headerRow.':'.$lastColumn.max($headerRow, $rowNumber - 1));
        } elseif ($document['metrics'] !== []) {
            $sheet->freezePane('A9');
        }

        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(18)->getColor()->setARGB('FF172B67');
        $sheet->getStyle('A2')->getFont()->setBold(true)->setSize(14)->getColor()->setARGB('FF2457B8');
        foreach (range('A', 'H') as $column) {
            $sheet->getColumnDimension($column)->setWidth(22);
        }
        $sheet->getColumnDimension('A')->setWidth(28);
        $sheet->getDefaultRowDimension()->setRowHeight(19);

        $stream = fopen('php://memory', 'r+');
        if ($stream === false) {
            throw new RuntimeException('Unable to create workbook output.');
        }
        (new Xlsx($book))->save($stream);
        rewind($stream);
        $contents = stream_get_contents($stream);
        fclose($stream);
        $book->disconnectWorksheets();
        if (! is_string($contents)) {
            throw new RuntimeException('Unable to read workbook output.');
        }

        return $contents;
    }

    private function metric(string $label, mixed $value, string $kind): array
    {
        return ['label' => $label, 'value' => $kind === 'integer' ? $this->integer($value) : $this->money($value), 'kind' => $kind];
    }

    private function column(string $label, string $key, string $kind = 'text'): array
    {
        return ['label' => $label, 'key' => $key, 'kind' => $kind];
    }

    private function requireList(mixed $value): array
    {
        if (! is_array($value) || ! array_is_list($value)) {
            throw new RuntimeException('Report data is unavailable.');
        }
        foreach ($value as $row) {
            if (! is_array($row)) {
                throw new RuntimeException('Report data is unavailable.');
            }
        }

        return $value;
    }

    private function money(mixed $value): string
    {
        if (! is_string($value) || ! preg_match('/^-?\d{1,13}(?:\.\d{1,2})?$/', $value)) {
            throw new RuntimeException('Report data is unavailable.');
        }

        return $value;
    }

    private function integer(mixed $value): int
    {
        if (! is_int($value) || $value < 0) {
            throw new RuntimeException('Report data is unavailable.');
        }

        return $value;
    }

    private function text(mixed $value): string
    {
        if (! is_string($value) || strlen($value) > 500) {
            throw new RuntimeException('Report data is unavailable.');
        }

        return $value;
    }

    private function date(mixed $value): string
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            throw new RuntimeException('Report data is unavailable.');
        }

        return $value;
    }

    private function periodLabel(mixed $start, mixed $end, mixed $period): string
    {
        if (is_string($start) && is_string($end) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $end)) {
            return $start === $end ? $start : $start.' to '.$end;
        }

        return match ($period) {
            'today' => 'Today', '7days' => 'Last 7 days', '30days' => 'Last 30 days', default => 'Snapshot as of message date'
        };
    }

    private function displayValue(string|int|float $value, string $kind): string
    {
        return $kind === 'currency' ? 'IDR '.number_format((float) $value, 2, '.', ',') : (string) $value;
    }

    private function writeValue(Worksheet $sheet, string $cell, string|int|float $value, string $kind): void
    {
        if ($kind === 'currency') {
            $sheet->setCellValue($cell, (float) $value);
            $sheet->getStyle($cell)->getNumberFormat()->setFormatCode('"IDR " #,##0.00;[Red]-"IDR " #,##0.00');
        } elseif ($kind === 'integer') {
            $sheet->setCellValue($cell, (int) $value);
            $sheet->getStyle($cell)->getNumberFormat()->setFormatCode('#,##0');
        } else {
            $sheet->setCellValueExplicit($cell, (string) $value, DataType::TYPE_STRING);
        }
    }

    private function headerStyle(): array
    {
        return [
            'font' => ['bold' => true, 'color' => ['argb' => 'FF172B67']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFF0F8FF']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            'borders' => ['bottom' => ['borderStyle' => 'thin', 'color' => ['argb' => 'FFD8E4F0']]],
        ];
    }

    private function columnName(int $number): string
    {
        $name = '';
        while ($number > 0) {
            $number--;
            $name = chr(65 + ($number % 26)).$name;
            $number = intdiv($number, 26);
        }

        return $name;
    }
}
