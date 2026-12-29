<?php

namespace App\Http\Controllers;

use App\Models\ClearanceCertificate;
use App\Models\Establishment;
use App\Services\ClearanceCertificateDocxGenerator;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use Throwable;

class ClearanceCertificateController extends Controller
{
    public function archive()
    {
        $yearExpression = DB::connection()->getDriverName() === 'sqlite'
            ? "CAST(strftime('%Y', issued_at) AS INTEGER)"
            : 'YEAR(issued_at)';

        return Inertia::render('Admin/CertificateArchive', [
            'years' => ClearanceCertificate::query()
                ->selectRaw("{$yearExpression} as year, COUNT(*) as certificate_count")
                ->groupByRaw($yearExpression)
                ->orderByDesc('year')
                ->get()
                ->map(fn ($year) => [
                    'year' => (int) $year->year,
                    'certificate_count' => (int) $year->certificate_count,
                ])
                ->values(),
            'totalCertificates' => ClearanceCertificate::count(),
        ]);
    }

    public function archiveYear(string $year)
    {
        $certificates = ClearanceCertificate::query()
            ->whereYear('issued_at', (int) $year)
            ->with('establishment:id,proponent,address')
            ->orderByDesc('issued_at')
            ->get([
                'id',
                'establishment_id',
                'clearance_number',
                'establishment_name',
                'business_type_name',
                'proponent',
                'address',
                'certificate_fee',
                'issued_at',
                'expires_at',
            ])
            ->each(function (ClearanceCertificate $certificate) {
                if (blank($certificate->proponent)) {
                    $certificate->proponent = $certificate->establishment?->proponent;
                }

                if (blank($certificate->address)) {
                    $certificate->address = $certificate->establishment?->address;
                }

                $certificate->unsetRelation('establishment');
            });

        abort_if($certificates->isEmpty(), 404);

        return Inertia::render('Admin/CertificateArchive', [
            'selectedYear' => (int) $year,
            'certificates' => $certificates,
        ]);
    }

    public function exportArchiveExcel(string $year, Request $request)
    {
        $filters = $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        $query = ClearanceCertificate::query()
            ->whereYear('issued_at', (int) $year)
            ->with('establishment:id,proponent,address')
            ->orderBy('clearance_number');

        if (! empty($filters['start_date'])) {
            $query->whereDate('issued_at', '>=', $filters['start_date']);
        }

        if (! empty($filters['end_date'])) {
            $query->whereDate('issued_at', '<=', $filters['end_date']);
        }

        if (! empty($filters['search'])) {
            $search = '%'.$filters['search'].'%';
            $query->where(function ($query) use ($search) {
                $query->where('clearance_number', 'like', $search)
                    ->orWhere('establishment_name', 'like', $search)
                    ->orWhere('business_type_name', 'like', $search);
            });
        }

        $certificates = $query->get([
            'id',
            'establishment_id',
            'clearance_number',
            'establishment_name',
            'business_type_name',
            'proponent',
            'address',
            'certificate_fee',
            'issued_at',
            'expires_at',
        ]);

        abort_if($certificates->isEmpty(), 404, 'No certificates found for the selected filters.');

        $spreadsheet = new Spreadsheet;
        $spreadsheet->getDefaultStyle()->getFont()
            ->setName('Courier New')
            ->setSize(10)
            ->getColor()->setRGB('1F2937');
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Clearance Release');
        $sheet->setShowGridlines(false);
        $sheet->getTabColor()->setRGB('166534');

        $lastColumn = 'I';
        $sheet->mergeCells('B1:H1');
        $sheet->mergeCells('B2:H2');
        $sheet->mergeCells('B3:H3');
        $sheet->setCellValue('B1', 'MUNICIPALITY OF OPOL');
        $sheet->setCellValue('B2', 'MUNICIPAL ENVIRONMENT AND NATURAL RESOURCES OFFICE');
        $sheet->setCellValue('B3', 'ENVI CLEARANCE RELEASE ('.now()->format('F j, Y').')');

        foreach ([
            ['images/opol-logo.png', 'A1', 60],
            ['images/logo.png', 'I1', 68],
        ] as [$path, $cell, $width]) {
            $drawing = new Drawing;
            $drawing->setPath(public_path($path));
            $drawing->setCoordinates($cell);
            $drawing->setHeight($width);
            $drawing->setWorksheet($sheet);
        }

        $sheet->getStyle('B1:H1')->applyFromArray([
            'font' => ['name' => 'Courier New', 'bold' => true, 'size' => 11, 'color' => ['rgb' => '166534']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getStyle('B2:H2')->applyFromArray([
            'font' => ['name' => 'Courier New', 'bold' => true, 'size' => 10, 'color' => ['rgb' => '475569']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getStyle('B3:H3')->applyFromArray([
            'font' => ['name' => 'Courier New', 'bold' => true, 'size' => 16, 'color' => ['rgb' => '123B2A']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(28);
        $sheet->getRowDimension(2)->setRowHeight(24);
        $sheet->getRowDimension(3)->setRowHeight(34);
        $sheet->getRowDimension(4)->setRowHeight(12);
        $sheet->getRowDimension(5)->setRowHeight(8);

        $headers = [
            'No.',
            'Clearance Number',
            'Establishment Name',
            'Proponent',
            'Business Type',
            'Address',
            'Certificate Fee',
            'Date Issued',
            'Date Expired',
        ];
        $sheet->fromArray([$headers], null, 'A6');
        $sheet->getStyle("A6:{$lastColumn}6")->applyFromArray([
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '166534']],
            'font' => ['name' => 'Courier New', 'bold' => true, 'size' => 10, 'color' => ['rgb' => 'FFFFFF']],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'A7B8AD']],
            ],
        ]);
        $sheet->getRowDimension(6)->setRowHeight(34);

        $columnWidths = [7, 19, 31, 24, 22, 34, 18, 17, 17];
        foreach ($columnWidths as $index => $width) {
            $sheet->getColumnDimensionByColumn($index + 1)->setWidth($width);
        }

        $row = 7;
        foreach ($certificates as $index => $certificate) {
            $proponent = $certificate->proponent;
            $address = $certificate->address;
            if (blank($proponent)) {
                $proponent = $certificate->establishment?->proponent;
            }
            if (blank($address)) {
                $address = $certificate->establishment?->address;
            }

            $sheet->setCellValue("A{$row}", $index + 1);
            foreach ([
                'B' => $certificate->clearance_number,
                'C' => $certificate->establishment_name,
                'D' => $proponent ?: 'Not recorded',
                'E' => $certificate->business_type_name,
                'F' => $address ?: 'Not recorded',
            ] as $column => $value) {
                $sheet->setCellValueExplicit("{$column}{$row}", (string) $value, DataType::TYPE_STRING);
            }

            if ($certificate->certificate_fee !== null) {
                $sheet->setCellValue("G{$row}", (float) $certificate->certificate_fee);
            }
            $sheet->setCellValue("H{$row}", ExcelDate::dateTimeToExcel(Carbon::parse($certificate->issued_at)));
            $sheet->setCellValue("I{$row}", ExcelDate::dateTimeToExcel(Carbon::parse($certificate->expires_at)));
            $sheet->getStyle("A{$row}:{$lastColumn}{$row}")->applyFromArray([
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => $index % 2 === 0 ? 'F0F7F2' : 'FFFFFF'],
                ],
                'alignment' => ['vertical' => Alignment::VERTICAL_TOP, 'wrapText' => true],
                'borders' => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5CE']],
                ],
            ]);
            $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("G{$row}")->getNumberFormat()->setFormatCode('"₱" #,##0.00;[Red]("₱" #,##0.00);-');
            $sheet->getStyle("H{$row}:I{$row}")->getNumberFormat()->setFormatCode('mmm d, yyyy');
            $sheet->getRowDimension($row)->setRowHeight(-1);
            $row++;
        }

        $lastDataRow = $row - 1;
        $sheet->setAutoFilter("A6:I{$lastDataRow}");
        $sheet->freezePane('A7');

        $signOffHeadingRow = $row + 2;
        $sheet->mergeCells("B{$signOffHeadingRow}:E{$signOffHeadingRow}");
        $sheet->mergeCells("F{$signOffHeadingRow}:I{$signOffHeadingRow}");
        $sheet->setCellValue("B{$signOffHeadingRow}", 'PREPARED BY');
        $sheet->setCellValue("F{$signOffHeadingRow}", 'NOTED BY');
        $sheet->mergeCells('B'.($signOffHeadingRow + 2).':E'.($signOffHeadingRow + 2));
        $sheet->mergeCells('F'.($signOffHeadingRow + 2).':I'.($signOffHeadingRow + 2));
        $sheet->getStyle("B{$signOffHeadingRow}:I".($signOffHeadingRow + 3))->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("B{$signOffHeadingRow}:I{$signOffHeadingRow}")->applyFromArray([
            'font' => ['name' => 'Courier New', 'bold' => true, 'size' => 10, 'color' => ['rgb' => '166534']],
        ]);
        $sheet->getStyle('B'.($signOffHeadingRow + 2).':E'.($signOffHeadingRow + 2))
            ->getBorders()->getBottom()->setBorderStyle(Border::BORDER_THIN);
        $sheet->getStyle('F'.($signOffHeadingRow + 2).':I'.($signOffHeadingRow + 2))
            ->getBorders()->getBottom()->setBorderStyle(Border::BORDER_THIN);
        $sheet->mergeCells('B'.($signOffHeadingRow + 3).':E'.($signOffHeadingRow + 3));
        $sheet->mergeCells('F'.($signOffHeadingRow + 3).':I'.($signOffHeadingRow + 3));
        $sheet->setCellValue('B'.($signOffHeadingRow + 3), 'MENRO STAFF');
        $sheet->setCellValue('F'.($signOffHeadingRow + 3), 'ENGR. RANDOLPH Q. HALLASGO');
        $sheet->mergeCells('F'.($signOffHeadingRow + 4).':I'.($signOffHeadingRow + 4));
        $sheet->setCellValue('F'.($signOffHeadingRow + 4), 'MENRO');
        $sheet->getStyle('B'.($signOffHeadingRow + 3).':I'.($signOffHeadingRow + 4))->getFont()
            ->setName('Courier New')
            ->setBold(true)
            ->setSize(10);
        $sheet->getStyle('F'.($signOffHeadingRow + 4).':I'.($signOffHeadingRow + 4))->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->getPageSetup()
            ->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE)
            ->setPaperSize(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A4)
            ->setFitToWidth(1)
            ->setFitToHeight(0)
            ->setHorizontalCentered(true)
            ->setRowsToRepeatAtTopByStartAndEnd(1, 6);
        $sheet->getPageSetup()->setFitToPage(true);
        $sheet->getPageMargins()->setTop(0.45)->setBottom(0.45)->setLeft(0.25)->setRight(0.25);
        $sheet->getHeaderFooter()->setOddFooter('&RPage &P of &N');

        $filename = 'envi-clearance-release-'.$year.'-'.now()->format('Ymd').'.xlsx';

        return response()->streamDownload(static function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function downloadArchive(string $year, Request $request)
    {
        $validated = $request->validate([
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ]);

        $query = ClearanceCertificate::query()
            ->whereYear('issued_at', (int) $year)
            ->orderByDesc('issued_at');

        if (! empty($validated['start_date'])) {
            $query->whereDate('issued_at', '>=', $validated['start_date']);
        }

        if (! empty($validated['end_date'])) {
            $query->whereDate('issued_at', '<=', $validated['end_date']);
        }

        $certificates = $query->get();
        abort_if($certificates->isEmpty(), 404, 'No certificates found for the selected date range.');

        $archivePath = tempnam(sys_get_temp_dir(), 'clearance-archive-');
        if ($archivePath === false) {
            throw new RuntimeException('Unable to prepare the clearance archive.');
        }

        try {
            $archive = new \ZipArchive;
            if ($archive->open($archivePath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Unable to create the clearance archive.');
            }

            foreach ($certificates as $certificate) {
                $path = $this->certificatePath($certificate);
                if (! Storage::disk('local')->exists($path)) {
                    throw new RuntimeException("The certificate file '{$path}' is missing.");
                }

                $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
                if (! $archive->addFromString(
                    "{$year}/{$certificate->clearance_number}.{$extension}",
                    Storage::disk('local')->get($path)
                )) {
                    throw new RuntimeException('Unable to add a certificate to the archive.');
                }
            }

            if (! $archive->close()) {
                throw new RuntimeException('Unable to finish the clearance archive.');
            }

            $filename = $this->archiveFilename(
                (int) $year,
                $validated['start_date'] ?? null,
                $validated['end_date'] ?? null,
            );

            return response()->streamDownload(static function () use ($archivePath) {
                try {
                    if (readfile($archivePath) === false) {
                        throw new RuntimeException('Unable to read the clearance archive.');
                    }
                } finally {
                    if (is_file($archivePath)) {
                        unlink($archivePath);
                    }
                }
            }, $filename, [
                'Content-Type' => 'application/zip',
            ]);
        } catch (Throwable $exception) {
            if (is_file($archivePath)) {
                unlink($archivePath);
            }

            throw $exception;
        }
    }

    public function showHistory(Establishment $establishment)
    {
        return Inertia::render('Admin/EstablishmentCertificates', [
            'establishment' => $establishment->only(['id', 'name', 'address', 'proponent']),
            'certificates' => $establishment->clearanceCertificates()
                ->orderByDesc('issued_at')
                ->get([
                    'id',
                    'clearance_number',
                    'business_type_name',
                    'certificate_fee',
                    'issued_at',
                    'expires_at',
                ]),
        ]);
    }

    public function index(Establishment $establishment): JsonResponse
    {
        $currentYear = now()->year;

        return response()->json([
            'current_year' => $currentYear,
            'has_current_year_certificate' => $establishment->clearanceCertificates()
                ->whereYear('issued_at', $currentYear)
                ->exists(),
            'certificates' => $establishment->clearanceCertificates()
                ->orderByDesc('issued_at')
                ->get([
                    'id',
                    'clearance_number',
                    'issued_at',
                    'expires_at',
                ]),
        ]);
    }

    public function issue(
        Request $request,
        Establishment $establishment,
        ClearanceCertificateDocxGenerator $docxGenerator
    ) {
        $validated = $request->validate([
            'certificate_fee' => [
                'required',
                'numeric',
                'min:0',
                'max:99999999.99',
                'regex:/^\d{1,8}(?:\.\d{1,2})?$/',
            ],
        ]);

        $establishment->loadMissing('businessType');

        $certificateFields = [
            'name' => $establishment->name,
            'proponent' => $establishment->proponent,
            'address' => $establishment->address,
            'business_type_name' => $establishment->businessType?->name,
        ];
        $missingFields = [];

        foreach ($certificateFields as $field => $value) {
            if (! is_string($value) || trim($value) === '') {
                $missingFields[$field] = ["The {$field} field is required to issue a clearance."];
            }
        }

        if ($missingFields !== []) {
            return response()->json([
                'message' => 'Complete the establishment name, business type, proponent, and address before issuing a clearance.',
                'errors' => $missingFields,
            ], 422);
        }

        $issuedAt = now();
        $year = $issuedAt->year;
        $clearanceNumber = DB::transaction(function () use ($year, $issuedAt) {
            DB::table('clearance_certificate_sequences')->insertOrIgnore([
                'year' => $year,
                'last_number' => 0,
                'created_at' => $issuedAt,
                'updated_at' => $issuedAt,
            ]);

            $sequence = DB::table('clearance_certificate_sequences')
                ->where('year', $year)
                ->lockForUpdate()
                ->first();

            if (! $sequence) {
                throw new RuntimeException('Unable to allocate a clearance number.');
            }

            $nextNumber = (int) $sequence->last_number + 1;
            DB::table('clearance_certificate_sequences')
                ->where('year', $year)
                ->update([
                    'last_number' => $nextNumber,
                    'updated_at' => $issuedAt,
                ]);

            return sprintf('%d-%04d', $year, $nextNumber);
        }, 3);

        $expiresAt = Carbon::create($year, 12, 31, 0, 0, 0, config('app.timezone'));
        $relativePath = "clearance-certificates/{$year}/{$clearanceNumber}.docx";
        $details = [
            'clearance_number' => $clearanceNumber,
            'establishment_name' => $establishment->name,
            'business_type_name' => $establishment->businessType->name,
            'proponent' => $establishment->proponent,
            'address' => $establishment->address,
            'issued_at' => $issuedAt->format('F j, Y'),
            'issue_day' => $issuedAt->format('jS'),
            'issue_month' => $issuedAt->format('F'),
            'issue_year' => $issuedAt->format('Y'),
            'expires_at' => $expiresAt->format('F j, Y'),
        ];

        try {
            $docx = $docxGenerator->generate($details);
            if (! Storage::disk('local')->put($relativePath, $docx)) {
                throw new RuntimeException('Unable to save the generated clearance DOCX.');
            }

            $certificate = ClearanceCertificate::create([
                'establishment_id' => $establishment->id,
                'clearance_number' => $clearanceNumber,
                'establishment_name' => $establishment->name,
                'business_type_name' => $establishment->businessType->name,
                'proponent' => $establishment->proponent,
                'address' => $establishment->address,
                'issued_at' => $issuedAt,
                'expires_at' => $expiresAt->toDateString(),
                'certificate_fee' => $validated['certificate_fee'],
                'document_path' => $relativePath,
                'pdf_path' => $relativePath,
                'issued_by' => auth()->id(),
            ]);
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($relativePath);

            throw $exception;
        }

        return $this->downloadCertificate($certificate);
    }

    public function download(ClearanceCertificate $clearanceCertificate)
    {
        return $this->downloadCertificate($clearanceCertificate);
    }

    private function downloadCertificate(ClearanceCertificate $certificate)
    {
        $path = $this->certificatePath($certificate);

        return Storage::disk('local')->download(
            $path,
            $this->certificateFilename($certificate, $path),
            ['Content-Type' => $this->contentType($path)]
        );
    }

    private function certificatePath(ClearanceCertificate $certificate): string
    {
        $path = $certificate->document_path ?? $certificate->pdf_path;
        if (! is_string($path) || $path === '') {
            throw new RuntimeException("Clearance certificate {$certificate->id} has no stored document.");
        }

        return $path;
    }

    private function certificateFilename(ClearanceCertificate $certificate, string $path): string
    {
        $name = Str::slug($certificate->establishment_name ?? '') ?: 'environmental-clearance';
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return "{$name}-{$certificate->issued_at->year}.{$extension}";
    }

    private function contentType(string $path): string
    {
        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'pdf' => 'application/pdf',
            default => throw new RuntimeException('Unsupported clearance document format.'),
        };
    }

    private function archiveFilename(int $year, ?string $startDate, ?string $endDate): string
    {
        if ($startDate && $endDate) {
            return $startDate === $endDate
                ? "{$startDate}.zip"
                : "{$startDate}_to_{$endDate}.zip";
        }

        if ($startDate) {
            return "from-{$startDate}.zip";
        }

        if ($endDate) {
            return "through-{$endDate}.zip";
        }

        return "{$year}.zip";
    }
}
