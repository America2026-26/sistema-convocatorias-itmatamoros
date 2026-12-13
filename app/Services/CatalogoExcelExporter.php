<?php

namespace App\Services;

use App\Models\CatalogoExcel;
use Barryvdh\DomPDF\PDF;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class CatalogoExcelExporter
{
    public function __construct(private PDF $pdf) {}

    public function downloadXlsx(CatalogoExcel $catalog): BinaryFileResponse|StreamedResponse
    {
        $disk = Storage::disk($catalog->storage_disk ?: 'local');
        abort_unless($disk->exists($catalog->ruta_archivo), 404);

        $headers = [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ];

        if (strtolower(pathinfo($catalog->nombre_archivo, PATHINFO_EXTENSION)) === 'xlsx') {
            return $disk->download($catalog->ruta_archivo, $this->filename($catalog, 'xlsx'), $headers);
        }

        $spreadsheet = $this->loadWorkbook($catalog);
        $temporaryPath = tempnam(storage_path('app'), 'catalogo-xlsx-');

        if ($temporaryPath === false) {
            $spreadsheet->disconnectWorksheets();

            throw new RuntimeException('No fue posible preparar la descarga XLSX.');
        }

        try {
            $writer = new Xlsx($spreadsheet);
            $writer->setPreCalculateFormulas(false);
            $writer->save($temporaryPath);
        } catch (Throwable $exception) {
            if (is_file($temporaryPath) && ! unlink($temporaryPath)) {
                Log::warning('No se pudo limpiar un XLSX temporal tras fallar su exportación.', [
                    'path' => $temporaryPath,
                ]);
            }

            throw $exception;
        } finally {
            $spreadsheet->disconnectWorksheets();
        }

        return response()->download(
            $temporaryPath,
            $this->filename($catalog, 'xlsx'),
            $headers,
        )->deleteFileAfterSend(true);
    }

    public function downloadPdf(CatalogoExcel $catalog): Response
    {
        $spreadsheet = $this->loadWorkbook($catalog, true);
        try {
            $sheet = $spreadsheet->getActiveSheet();
            $highestRow = $sheet->getHighestDataRow();
            $highestColumn = $sheet->getHighestDataColumn();
            $rows = $highestRow > 0
                ? $sheet->rangeToArray("A1:{$highestColumn}{$highestRow}", '', false, false, false)
                : [];
            $rows = array_map(
                static fn (array $row): array => array_map(
                    static fn (mixed $value): mixed => $value instanceof RichText
                        ? $value->getPlainText()
                        : $value,
                    $row,
                ),
                $rows,
            );
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
        unset($sheet, $spreadsheet);

        return $this->pdf->loadView('admin.catalogos-excel.pdf', [
            'catalog' => $catalog,
            'headings' => array_shift($rows) ?? [],
            'rows' => $rows,
        ])
            ->setPaper('letter', 'landscape')
            ->download($this->filename($catalog, 'pdf'));
    }

    private function loadWorkbook(CatalogoExcel $catalog, bool $readDataOnly = false): Spreadsheet
    {
        $disk = Storage::disk($catalog->storage_disk ?: 'local');
        abort_unless($disk->exists($catalog->ruta_archivo), 404);

        $path = $disk->path($catalog->ruta_archivo);
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly($readDataOnly);

        return $reader->load($path);
    }

    private function filename(CatalogoExcel $catalog, string $extension): string
    {
        return sprintf('catalogo-%s-%s.%s', $catalog->tipo, $catalog->created_at->format('Y-m'), $extension);
    }
}
