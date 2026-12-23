<?php

namespace App\Http\Controllers;

use App\Models\BusinessType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Exception as SpreadsheetReaderException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class BusinessTypeImportController extends Controller
{
    private const MAX_ROWS = 5000;
    private const MAX_COLUMNS = 30;

    private const TEMPLATE_HEADERS = ['Name', 'Description', 'Active'];

    private const HEADER_FIELDS = [
        'name' => 'name',
        'typeofbusiness' => 'business_type_name',
        'businesstype' => 'business_type_name',
        'description' => 'description',
        'active' => 'is_active',
        'isactive' => 'is_active',
    ];

    public function template()
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Business Types');
        $sheet->fromArray([self::TEMPLATE_HEADERS], null, 'A1');
        $sheet->freezePane('A2');
        $sheet->getStyle('A1:C1')->getFont()->setBold(true);

        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(
            static function () use ($writer) {
                $writer->save('php://output');
            },
            'business-types-template.xlsx',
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

        if ($summary['invalid_count'] > 0) {
            return response()->json([
                'message' => 'Correct the spreadsheet issues before importing.',
                ...$summary,
            ], 422);
        }

        if (count($parsed['new_types']) === 0) {
            return response()->json([
                'message' => 'There are no new business types to import.',
                ...$summary,
            ], 422);
        }

        $createdCount = 0;
        DB::transaction(function () use ($parsed, &$createdCount) {
            foreach ($parsed['new_types'] as $businessType) {
                $type = BusinessType::firstOrCreate(
                    ['name' => $businessType['name']],
                    [
                        'description' => $businessType['description'],
                        'is_active' => $businessType['is_active'],
                    ]
                );

                if ($type->wasRecentlyCreated) {
                    $createdCount++;
                }
            }
        });

        return response()->json([
            'message' => 'Business types imported successfully.',
            'imported_count' => $createdCount,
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
                $headers['_unsupported'][] = $index;
                continue;
            }

            $field = self::HEADER_FIELDS[$normalizedHeader];
            if (isset($headers[$field])) {
                $headerErrors[] = $this->issue(1, 'headers', "The '{$header}' column appears more than once.");
                continue;
            }

            $headers[$field] = $index;
        }

        $sourceField = isset($headers['business_type_name']) ? 'business_type_name' : 'name';
        if (!isset($headers[$sourceField])) {
            $headerErrors[] = $this->issue(1, 'headers', 'Add a Name column or a Type of Business column.');
        }

        if ($sourceField === 'name' && !empty($headers['_unsupported'])) {
            foreach ($headers['_unsupported'] as $columnIndex) {
                $headerErrors[] = $this->issue(1, 'headers', 'The spreadsheet contains an unsupported column. Use the provided template.');
            }
        }

        if ($headerErrors) {
            $spreadsheet->disconnectWorksheets();

            return $this->emptyParseResult($headerErrors);
        }

        $relevantFields = $sourceField === 'business_type_name'
            ? ['business_type_name']
            : ['name', 'description', 'is_active'];

        $existingTypes = BusinessType::query()->get(['id', 'name', 'is_active']);
        $existingByName = [];
        foreach ($existingTypes as $existingType) {
            $existingByName[$this->normalizeText($existingType->name)][] = $existingType;
        }

        $seenNames = [];
        $newTypes = [];
        $existingNames = [];
        $errors = [];
        $duplicateCount = 0;
        $dataRowCount = 0;

        for ($rowNumber = 2; $rowNumber <= $highestRow; $rowNumber++) {
            $cells = $sheet->rangeToArray("A{$rowNumber}:{$highestColumn}{$rowNumber}", null, false, true, false)[0];
            $values = [];
            $hasValue = false;

            foreach ($relevantFields as $field) {
                if (!isset($headers[$field])) {
                    continue;
                }

                $value = $cells[$headers[$field]] ?? null;
                $value = is_scalar($value) ? trim((string) $value) : '';
                $values[$field] = $value === '' ? null : $value;
                $hasValue = $hasValue || $values[$field] !== null;
            }

            if (!$hasValue) {
                continue;
            }

            $dataRowCount++;
            $name = $values[$sourceField] ?? null;
            $validationData = [
                'name' => $name,
                'description' => $values['description'] ?? null,
            ];
            $validator = Validator::make($validationData, [
                'name' => 'required|string|min:2|max:255',
                'description' => 'nullable|string|max:5000',
            ]);

            $rowErrors = [];
            foreach ($validator->errors()->messages() as $field => $messages) {
                foreach ($messages as $message) {
                    $rowErrors[] = $this->issue($rowNumber, $field, $message);
                }
            }

            $isActive = true;
            if ($sourceField === 'name' && isset($headers['is_active'])) {
                $activeValue = $values['is_active'] ?? null;
                if ($activeValue !== null) {
                    $parsedActive = $this->parseActiveValue($activeValue);
                    if ($parsedActive === null) {
                        $rowErrors[] = $this->issue($rowNumber, 'is_active', 'Active must be yes/no, true/false, 1/0, or active/inactive.');
                    } else {
                        $isActive = $parsedActive;
                    }
                }
            }

            if ($rowErrors) {
                array_push($errors, ...$rowErrors);
                continue;
            }

            $normalizedName = $this->normalizeText($name);
            if (isset($seenNames[$normalizedName])) {
                $duplicateCount++;
                continue;
            }
            $seenNames[$normalizedName] = true;

            $matches = $existingByName[$normalizedName] ?? [];
            if (count($matches) > 1) {
                $errors[] = $this->issue($rowNumber, $sourceField, "Business type '{$name}' matches multiple existing types. Resolve duplicate names first.");
                continue;
            }

            if (count($matches) === 1) {
                $existingNames[] = [
                    'name' => $matches[0]->name,
                    'is_active' => (bool) $matches[0]->is_active,
                ];
                continue;
            }

            $newTypes[] = [
                'name' => $name,
                'description' => $values['description'] ?? null,
                'is_active' => $isActive,
            ];
        }

        $spreadsheet->disconnectWorksheets();

        if ($dataRowCount === 0) {
            $errors[] = $this->issue(2, 'file', 'The spreadsheet contains no business type rows.');
        }

        return [
            'new_types' => $newTypes,
            'existing_types' => $existingNames,
            'errors' => $errors,
            'duplicate_count' => $duplicateCount,
            'total_rows' => $dataRowCount,
        ];
    }

    private function summary(array $parsed): array
    {
        return [
            'total_rows' => $parsed['total_rows'],
            'new_count' => count($parsed['new_types']),
            'existing_count' => count($parsed['existing_types']),
            'duplicate_count' => $parsed['duplicate_count'],
            'invalid_count' => count(array_unique(array_column($parsed['errors'], 'row'))),
            'error_count' => count($parsed['errors']),
            'errors' => array_slice($parsed['errors'], 0, 100),
            'preview_rows' => array_slice($parsed['new_types'], 0, 10),
            'existing_rows' => array_slice($parsed['existing_types'], 0, 10),
        ];
    }

    private function emptyParseResult(array $errors): array
    {
        return [
            'new_types' => [],
            'existing_types' => [],
            'errors' => $errors,
            'duplicate_count' => 0,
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

    private function parseActiveValue(string $value): ?bool
    {
        $value = $this->normalizeText($value);

        if (in_array($value, ['yes', 'true', '1', 'active'], true)) {
            return true;
        }
        if (in_array($value, ['no', 'false', '0', 'inactive'], true)) {
            return false;
        }

        return null;
    }
}
