<?php

namespace App\Http\Controllers;

use App\Models\BusinessType;
use App\Models\Establishment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Exception as SpreadsheetReaderException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class EstablishmentImportController extends Controller
{
    private const MAX_ROWS = 5000;
    private const MAX_COLUMNS = 30;

    private const HEADERS = [
        'Name',
        'Proponent',
        'Address',
        'Contact Number',
        'Email',
        'Type of Business',
        'Barangay',
        'Total Capacity',
        'Number of Rooms',
        'Number of Employees',
        'Status',
    ];

    private const HEADER_FIELDS = [
        'name' => 'name',
        'establishmentname' => 'name',
        'proponent' => 'proponent',
        'address' => 'address',
        'contactnumber' => 'contact_number',
        'email' => 'email',
        'typeofbusiness' => 'business_type_name',
        'businesstype' => 'business_type_name',
        'barangay' => 'Barangay',
        'totalcapacity' => 'total_capacity',
        'numberofrooms' => 'number_of_rooms',
        'numberofemployees' => 'number_of_employees',
        'status' => 'status',
    ];

    public function template()
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Establishments');
        $sheet->fromArray([self::HEADERS], null, 'A1');
        $sheet->freezePane('A2');
        $sheet->getStyle('A1:K1')->getFont()->setBold(true);
        $sheet->getStyle('D:D')->getNumberFormat()->setFormatCode('@');

        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(
            static function () use ($writer) {
                $writer->save('php://output');
            },
            'establishments-template.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        );
    }

    public function preview(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:10240',
        ]);

        return response()->json($this->summary($this->parseFile($request->file('file'))));
    }

    public function import(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:10240',
        ]);

        $parsed = $this->parseFile($request->file('file'));
        $summary = $this->summary($parsed);

        if ($summary['invalid_count'] > 0 || $summary['valid_count'] === 0) {
            return response()->json([
                'message' => 'Correct the spreadsheet issues before importing.',
                ...$summary,
            ], 422);
        }

        DB::transaction(function () use ($parsed) {
            foreach ($parsed['rows'] as $row) {
                Establishment::create($row['data']);
            }
        });

        return response()->json([
            'message' => 'Establishments imported successfully.',
            'imported_count' => count($parsed['rows']),
        ]);
    }

    private function parseFile($file): array
    {
        try {
            $reader = IOFactory::createReaderForFile($file->getRealPath());
            $spreadsheet = $reader->load($file->getRealPath());
        } catch (SpreadsheetReaderException $exception) {
            return $this->emptyParseResult([
                $this->issue(1, 'file', 'The uploaded file could not be read as a valid spreadsheet.'),
            ]);
        }

        $sheet = $spreadsheet->getActiveSheet();
        $highestRow = $sheet->getHighestDataRow();
        $highestColumn = $sheet->getHighestDataColumn();
        $columnCount = Coordinate::columnIndexFromString($highestColumn);

        if ($columnCount > self::MAX_COLUMNS) {
            $spreadsheet->disconnectWorksheets();

            return $this->emptyParseResult([
                $this->issue(1, 'headers', 'The spreadsheet has too many columns. Use the provided template.'),
            ]);
        }

        if ($highestRow > self::MAX_ROWS + 1) {
            $spreadsheet->disconnectWorksheets();

            return $this->emptyParseResult([
                $this->issue(1, 'file', 'The spreadsheet cannot contain more than 5,000 data rows.'),
            ]);
        }

        $headerCells = $sheet->rangeToArray("A1:{$highestColumn}1", null, false, true, false)[0];
        $headers = [];
        $headerErrors = [];

        foreach ($headerCells as $index => $header) {
            $normalizedHeader = $this->normalizeHeader($header);

            if ($normalizedHeader === '') {
                continue;
            }

            if (!isset(self::HEADER_FIELDS[$normalizedHeader])) {
                $headerErrors[] = $this->issue(1, 'headers', "The '{$header}' column is not supported. Use the provided template.");
                continue;
            }

            $field = self::HEADER_FIELDS[$normalizedHeader];
            if (isset($headers[$field])) {
                $headerErrors[] = $this->issue(1, 'headers', "The '{$header}' column appears more than once.");
                continue;
            }

            $headers[$field] = $index;
        }

        if (!isset($headers['name'])) {
            $headerErrors[] = $this->issue(1, 'headers', "A 'Name' column is required.");
        }

        if ($headerErrors) {
            $spreadsheet->disconnectWorksheets();

            return $this->emptyParseResult($headerErrors);
        }

        $businessTypes = BusinessType::query()->get(['id', 'name', 'is_active']);
        $businessTypesByName = [];
        foreach ($businessTypes as $businessType) {
            $key = $this->normalizeText($businessType->name);
            $businessTypesByName[$key][] = $businessType;
        }

        $existingEstablishments = Establishment::query()
            ->get(['name', 'email', 'type_of_business_id']);
        $existingKeys = [];
        $existingEmails = [];

        foreach ($existingEstablishments as $establishment) {
            if ($establishment->name) {
                $existingKeys[$this->establishmentKey($establishment->name, $establishment->type_of_business_id)] = true;
            }
            if ($establishment->email) {
                $existingEmails[$this->normalizeText($establishment->email)] = true;
            }
        }

        $seenKeys = [];
        $seenEmails = [];
        $validRows = [];
        $errors = [];
        $duplicateCount = 0;
        $existingDuplicateCount = 0;
        $dataRowCount = 0;

        for ($rowNumber = 2; $rowNumber <= $highestRow; $rowNumber++) {
            $cells = $sheet->rangeToArray("A{$rowNumber}:{$highestColumn}{$rowNumber}", null, false, true, false)[0];
            $data = [];
            $hasValue = false;
            $rowErrors = [];

            foreach ($headers as $field => $columnIndex) {
                $cell = $sheet->getCell(Coordinate::stringFromColumnIndex($columnIndex + 1) . $rowNumber);
                $value = $cell->isFormula()
                    ? $cell->getOldCalculatedValue()
                    : ($cells[$columnIndex] ?? null);

                if ($cell->isFormula() && $value === null) {
                    $rowErrors[] = $this->issue(
                        $rowNumber,
                        $field,
                        'This formula has no saved result. Recalculate and save the workbook in Excel, or paste its result as a value, then upload again.'
                    );
                }

                $value = is_scalar($value) ? trim((string) $value) : '';
                if ($field === 'status' && $value !== '') {
                    $value = strtolower($value);
                } elseif (in_array($field, ['name', 'proponent', 'address', 'email', 'Barangay'], true)) {
                    $value = mb_strtoupper($value, 'UTF-8');
                }
                $data[$field] = $value === '' ? null : $value;
                $hasValue = $hasValue || $data[$field] !== null || $cell->isFormula();
            }

            $hasEstablishmentDetails = !empty($data['name'])
                || !empty($data['proponent'])
                || !empty($data['address'])
                || !empty($data['business_type_name']);

            if (!$hasEstablishmentDetails && !empty($data['Barangay'])) {
                continue;
            }

            if (!$hasValue) {
                continue;
            }

            $dataRowCount++;
            $validator = Validator::make($data, [
                'name' => 'required|string|max:255',
                'proponent' => 'nullable|string|max:255',
                'address' => 'nullable|string|max:255',
                'contact_number' => ['nullable', 'regex:/^[0-9]{11}$/'],
                'email' => 'nullable|email|max:255',
                'business_type_name' => 'nullable|string|max:255',
                'Barangay' => 'nullable|string|max:255',
                'total_capacity' => 'nullable|integer|min:0',
                'number_of_rooms' => 'nullable|integer|min:0',
                'number_of_employees' => 'nullable|integer|min:0',
                'status' => 'nullable|in:active,inactive,terminated',
            ]);

            foreach ($validator->errors()->messages() as $field => $messages) {
                foreach ($messages as $message) {
                    $rowErrors[] = $this->issue($rowNumber, $field, $message);
                }
            }

            $businessType = null;
            if (!empty($data['business_type_name'])) {
                $matches = $businessTypesByName[$this->normalizeText($data['business_type_name'])] ?? [];
                if (count($matches) === 0) {
                    $rowErrors[] = $this->issue($rowNumber, 'business_type_name', "Business type '{$data['business_type_name']}' was not found.");
                } elseif (count($matches) > 1) {
                    $rowErrors[] = $this->issue($rowNumber, 'business_type_name', "Business type '{$data['business_type_name']}' matches multiple business types. Resolve the duplicate names first.");
                } elseif (!$matches[0]->is_active) {
                    $rowErrors[] = $this->issue($rowNumber, 'business_type_name', "Business type '{$matches[0]->name}' is inactive.");
                } else {
                    $businessType = $matches[0];
                }
            }

            $establishmentKey = null;
            if (!$rowErrors && is_string($data['name'] ?? null) && $data['name'] !== '') {
                $establishmentKey = $this->establishmentKey($data['name'], $businessType?->id);
                if (isset($existingKeys[$establishmentKey])) {
                    $existingDuplicateCount++;
                    continue;
                }
                if (isset($seenKeys[$establishmentKey])) {
                    $duplicateCount++;
                    continue;
                }
            }

            $emailKey = is_string($data['email'] ?? null) ? $this->normalizeText($data['email']) : null;
            if ($emailKey) {
                if (isset($existingEmails[$emailKey])) {
                    $rowErrors[] = $this->issue($rowNumber, 'email', 'This email address is already used by an establishment.');
                } elseif (isset($seenEmails[$emailKey])) {
                    $rowErrors[] = $this->issue($rowNumber, 'email', 'This email address is repeated in the spreadsheet.');
                }
            }

            if ($rowErrors) {
                array_push($errors, ...$rowErrors);
                continue;
            }

            if ($establishmentKey !== null) {
                $seenKeys[$establishmentKey] = true;
            }
            if ($emailKey) {
                $seenEmails[$emailKey] = true;
            }

            $validRows[] = [
                'data' => [
                    'name' => $data['name'],
                    'proponent' => $data['proponent'] ?? null,
                    'address' => $data['address'] ?? null,
                    'contact_number' => $data['contact_number'] ?? null,
                    'email' => $data['email'] ?? null,
                    'type_of_business_id' => $businessType?->id,
                    'Barangay' => $data['Barangay'] ?? null,
                    'total_capacity' => $data['total_capacity'] ?? null,
                    'number_of_rooms' => $data['number_of_rooms'] ?? null,
                    'number_of_employees' => $data['number_of_employees'] ?? null,
                    'status' => $data['status'] ?? 'active',
                ],
                'preview' => [
                    'row' => $rowNumber,
                    'name' => $data['name'],
                    'business_type' => $businessType?->name ?? '',
                    'Barangay' => $data['Barangay'] ?? '',
                ],
            ];
        }

        $spreadsheet->disconnectWorksheets();

        if ($dataRowCount === 0) {
            $errors[] = $this->issue(2, 'file', 'The spreadsheet contains no establishment rows.');
        }

        return [
            'rows' => $validRows,
            'errors' => $errors,
            'duplicate_count' => $duplicateCount,
            'existing_duplicate_count' => $existingDuplicateCount,
            'total_rows' => $dataRowCount,
        ];
    }

    private function summary(array $parsed): array
    {
        return [
            'total_rows' => $parsed['total_rows'],
            'valid_count' => count($parsed['rows']),
            'duplicate_count' => $parsed['duplicate_count'],
            'existing_duplicate_count' => $parsed['existing_duplicate_count'],
            'invalid_count' => count(array_unique(array_column($parsed['errors'], 'row'))),
            'error_count' => count($parsed['errors']),
            'errors' => array_slice($parsed['errors'], 0, 100),
            'preview_rows' => array_slice(array_column($parsed['rows'], 'preview'), 0, 10),
        ];
    }

    private function emptyParseResult(array $errors): array
    {
        return [
            'rows' => [],
            'errors' => $errors,
            'duplicate_count' => 0,
            'existing_duplicate_count' => 0,
            'total_rows' => 0,
        ];
    }

    private function issue(int $row, string $field, string $message): array
    {
        return compact('row', 'field', 'message');
    }

    private function normalizeHeader($header): string
    {
        return preg_replace('/[^a-z0-9]/', '', mb_strtolower(trim((string) $header)));
    }

    private function normalizeText(string $value): string
    {
        $value = preg_replace('/\s+/u', ' ', trim($value));
        $value = mb_strtolower($value ?? '');

        if (class_exists(\Normalizer::class)) {
            $decomposed = \Normalizer::normalize($value, \Normalizer::FORM_D);
            if ($decomposed !== false) {
                $value = preg_replace('/\p{Mn}+/u', '', $decomposed) ?? $decomposed;
            }
        } else {
            $value = strtr($value, [
                'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a',
                'ç' => 'c', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
                'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i', 'ñ' => 'n',
                'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
                'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ý' => 'y', 'ÿ' => 'y',
            ]);
        }

        return $value;
    }

    private function establishmentKey(string $name, ?int $businessTypeId): string
    {
        return json_encode([$this->normalizeText($name), $businessTypeId]);
    }
}
