<?php

namespace App\Http\Controllers;

use App\Models\ClearanceCertificate;
use App\Models\Establishment;
use App\Services\ClearanceCertificatePdfRenderer;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;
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
            ->orderByDesc('issued_at')
            ->get([
                'id',
                'clearance_number',
                'establishment_name',
                'business_type_name',
                'issued_at',
                'expires_at',
            ]);

        abort_if($certificates->isEmpty(), 404);

        return Inertia::render('Admin/CertificateArchive', [
            'selectedYear' => (int) $year,
            'certificates' => $certificates,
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

        $pdf = new Fpdi();

        foreach ($certificates as $certificate) {
            $contents = Storage::disk('local')->get($certificate->pdf_path);
            $pageCount = $pdf->setSourceFile(StreamReader::createByString($contents));

            for ($pageNumber = 1; $pageNumber <= $pageCount; $pageNumber++) {
                $template = $pdf->importPage($pageNumber);
                $size = $pdf->getTemplateSize($template);
                $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                $pdf->useTemplate($template);
            }
        }

        $filename = $this->archiveFilename(
            (int) $year,
            $validated['start_date'] ?? null,
            $validated['end_date'] ?? null,
        );
        $contents = $pdf->Output('S');

        return response()->streamDownload(
            static function () use ($contents) {
                echo $contents;
            },
            $filename,
            ['Content-Type' => 'application/pdf']
        );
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

    public function issue(Establishment $establishment, ClearanceCertificatePdfRenderer $pdfRenderer)
    {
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
        $relativePath = "clearance-certificates/{$year}/{$clearanceNumber}.pdf";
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
            $pdf = $pdfRenderer->render($details);
            if (! Storage::disk('local')->put($relativePath, $pdf)) {
                throw new RuntimeException('Unable to save the generated clearance PDF.');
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
                'pdf_path' => $relativePath,
                'issued_by' => auth()->id(),
            ]);
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($relativePath);

            throw $exception;
        }

        return Storage::disk('local')->download(
            $certificate->pdf_path,
            $this->certificateFilename($certificate->establishment_name, $certificate->issued_at),
            ['Content-Type' => 'application/pdf']
        );
    }

    public function download(ClearanceCertificate $clearanceCertificate)
    {
        return Storage::disk('local')->download(
            $clearanceCertificate->pdf_path,
            $this->certificateFilename($clearanceCertificate->establishment_name, $clearanceCertificate->issued_at),
            ['Content-Type' => 'application/pdf']
        );
    }

    public function preview(ClearanceCertificate $clearanceCertificate)
    {
        return Storage::disk('local')->response(
            $clearanceCertificate->pdf_path,
            $this->certificateFilename($clearanceCertificate->establishment_name, $clearanceCertificate->issued_at),
            ['Content-Type' => 'application/pdf'],
            'inline'
        );
    }

    private function certificateFilename(?string $establishmentName, Carbon $issuedAt): string
    {
        $name = Str::slug($establishmentName ?? '') ?: 'environmental-clearance';

        return "{$name}-{$issuedAt->year}.pdf";
    }

    private function archiveFilename(int $year, ?string $startDate, ?string $endDate): string
    {
        if ($startDate && $endDate) {
            return $startDate === $endDate
                ? "{$startDate}.pdf"
                : "{$startDate}_to_{$endDate}.pdf";
        }

        if ($startDate) {
            return "from-{$startDate}.pdf";
        }

        if ($endDate) {
            return "through-{$endDate}.pdf";
        }

        return "{$year}.pdf";
    }

}
