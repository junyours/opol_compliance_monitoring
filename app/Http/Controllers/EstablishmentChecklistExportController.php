<?php

namespace App\Http\Controllers;

use App\Models\ChecklistQuestion;
use App\Models\Establishment;
use App\Models\Utility;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class EstablishmentChecklistExportController extends Controller
{
    public function __invoke(Request $request)
    {
        return $this->generateExport($request, false);
    }

    public function utilities(Request $request)
    {
        return $this->generateExport($request, true);
    }

    private function generateExport(Request $request, bool $utilitiesOnly)
    {
        $dateToRules = ['nullable', 'date'];
        if ($request->filled('date_from')) {
            $dateToRules[] = 'after_or_equal:date_from';
        }

        $filters = $request->validate([
            'date_from' => ['nullable', 'date'],
            'date_to' => $dateToRules,
            'business_types' => ['nullable', 'array'],
            'business_types.*' => ['integer', 'exists:business_types,id'],
            'question_filter_active' => ['nullable', 'boolean'],
            'checklist_questions' => ['nullable', 'array'],
            'checklist_questions.*' => ['integer', 'exists:checklist_questions,id'],
            'utility_filter_active' => ['nullable', 'boolean'],
            'utilities' => ['nullable', 'array'],
            'utilities.*' => ['integer', 'exists:utilities,id'],
            'utility_column_filter_active' => ['nullable', 'boolean'],
            'utility_columns' => ['nullable', 'array'],
            'utility_columns.*' => ['array'],
            'utility_columns.*.*' => ['array'],
            'utility_columns.*.*.*' => ['integer'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        $inspectionDateFilter = function ($query) use ($filters) {
            $query->when(!empty($filters['date_from']), function ($query) use ($filters) {
                $query->whereDate('inspection_timestamp', '>=', $filters['date_from']);
            })->when(!empty($filters['date_to']), function ($query) use ($filters) {
                $query->whereDate('inspection_timestamp', '<=', $filters['date_to']);
            });
        };
        $certificateDateFilter = function ($query) use ($filters) {
            $query->when(!empty($filters['date_from']), function ($query) use ($filters) {
                $query->whereDate('issued_at', '>=', $filters['date_from']);
            })->when(!empty($filters['date_to']), function ($query) use ($filters) {
                $query->whereDate('issued_at', '<=', $filters['date_to']);
            });
        };

        $establishmentRelations = [
            'inspectionResults' => function ($query) use ($inspectionDateFilter, $filters, $utilitiesOnly) {
                $inspectionResultRelations = ['inspection'];
                if ($utilitiesOnly) {
                    $inspectionResultRelations['utilityData'] = function ($query) use ($filters) {
                        if (!empty($filters['utility_filter_active'])) {
                            $query->whereIn('utility_id', $filters['utilities'] ?? []);
                        }
                    };
                } else {
                    $inspectionResultRelations[] = 'checklistResponses.checklistQuestion';
                }

                $query->with($inspectionResultRelations)
                    ->whereHas('inspection', $inspectionDateFilter)
                    ->orderBy('id');
            },
        ];
        if (!$utilitiesOnly) {
            $establishmentRelations['clearanceCertificates'] = function ($query) use ($certificateDateFilter) {
                $certificateDateFilter($query);
                $query->orderByDesc('issued_at');
            };
        }

        $establishmentQuery = Establishment::query()
            ->with('businessType')
            ->when(!empty($filters['business_types']), function ($query) use ($filters) {
                $query->whereIn('type_of_business_id', $filters['business_types']);
            })
            ->when(!empty($filters['search']), function ($query) use ($filters) {
                $search = '%' . $filters['search'] . '%';
                $query->where(function ($query) use ($search) {
                    $query->where('name', 'like', $search)
                        ->orWhere('proponent', 'like', $search)
                        ->orWhere('Barangay', 'like', $search)
                        ->orWhere('email', 'like', $search)
                        ->orWhereHas('businessType', function ($query) use ($search) {
                            $query->where('name', 'like', $search);
                        });
                });
            })
            ->with($establishmentRelations)
            ->orderBy('name');

        $establishments = $establishmentQuery->get();

        $questions = collect();
        if (!$utilitiesOnly) {
            $questionQuery = ChecklistQuestion::query()
                ->orderBy('category_id')
                ->orderBy('id');
            if (!empty($filters['question_filter_active'])) {
                $questionQuery->whereIn('id', $filters['checklist_questions'] ?? []);
            }
            $questions = $questionQuery->get();
        }

        $utilityColumns = [];
        if ($utilitiesOnly) {
            $utilityQuery = Utility::query()->orderBy('form_name')->orderBy('id');
            if (!empty($filters['utility_filter_active'])) {
                $utilityQuery->whereIn('id', $filters['utilities'] ?? []);
            }
            $utilities = $utilityQuery->get();
            foreach ($utilities as $utility) {
                foreach ($utility->rows ?? [] as $rowIndex => $row) {
                    foreach ($utility->columns ?? [] as $columnIndex => $column) {
                        $rowName = trim((string) ($row['name'] ?? ''));
                        $columnName = trim((string) ($column['name'] ?? ''));
                        $selectedRowIndexes = $filters['utility_columns'][$utility->id][$columnIndex] ?? [];
                        if (
                            $rowName === ''
                            || $columnName === ''
                            || (!empty($filters['utility_column_filter_active'])
                                && !in_array((int) $rowIndex, array_map('intval', $selectedRowIndexes), true))
                        ) {
                            continue;
                        }

                        $utilityColumns[] = [
                            'utility_id' => $utility->id,
                            'key' => "{$rowName}_{$columnName}",
                            'header' => "{$utility->form_name} - {$rowName} - {$columnName}",
                        ];
                    }
                }
            }
        }

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getDefaultStyle()->getFont()
            ->setName('Courier New')
            ->setSize(10);
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle($utilitiesOnly ? 'Utility Report' : 'Checklist Report');

        $baseColumnCount = $utilitiesOnly ? 3 : 4;
        $headers = $utilitiesOnly
            ? ['No.', 'Establishment Name', 'Type of Business']
            : ['No.', 'Certificate Number(s)', 'Establishment Name', 'Type of Business'];
        foreach ($questions as $question) {
            $headers[] = $question->question;
        }
        foreach ($utilityColumns as $utilityColumn) {
            $headers[] = $utilityColumn['header'];
        }
        $lastColumn = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers));
        $sheet->mergeCells("A1:{$lastColumn}1");
        $sheet->mergeCells("A2:{$lastColumn}2");
        $sheet->mergeCells("A3:{$lastColumn}3");
        $sheet->setCellValue(
            'A1',
            $utilitiesOnly
                ? 'ESTABLISHMENT UTILITY REPORT'
                : 'ESTABLISHMENT COMPLIANCE CHECKLIST REPORT'
        );

        $dateRange = empty($filters['date_from']) && empty($filters['date_to'])
            ? 'All dates'
            : ($filters['date_from'] ?? 'Any date') . ' to ' . ($filters['date_to'] ?? 'Any date');
        $dateSummary = $utilitiesOnly
            ? "Utility data from inspections: {$dateRange}"
            : "Checklist responses and certificate issue dates: {$dateRange}";
        $sheet->setCellValue('A2', $dateSummary);
        $businessTypeSummary = empty($filters['business_types'])
            ? 'All business types'
            : count($filters['business_types']) . ' business type(s) selected';
        $sheet->setCellValue(
            'A3',
            $businessTypeSummary . '  |  ' . $establishments->count() . ' establishment(s)  |  Generated ' . now()->format('M j, Y g:i A')
        );
        $sheet->fromArray([$headers], null, 'A5');

        $sheet->getStyle("A1:{$lastColumn}1")->applyFromArray([
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '17365D'],
            ],
            'font' => [
                'name' => 'Courier New',
                'bold' => true,
                'size' => 14,
                'color' => ['rgb' => 'FFFFFF'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getStyle("A2:{$lastColumn}2")->applyFromArray([
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'DCE6F1'],
            ],
            'font' => [
                'name' => 'Courier New',
                'color' => ['rgb' => '1F2937'],
                'size' => 10,
            ],
            'alignment' => [
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getStyle("A3:{$lastColumn}3")->applyFromArray([
            'font' => [
                'name' => 'Courier New',
                'color' => ['rgb' => '64748B'],
                'italic' => true,
                'size' => 9,
            ],
            'alignment' => [
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getStyle("A5:{$lastColumn}5")->applyFromArray([
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'D9E2F3'],
            ],
            'font' => [
                'name' => 'Courier New',
                'bold' => true,
                'color' => ['rgb' => '1F2937'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                    'color' => ['rgb' => '7F8C8D'],
                ],
            ],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(30);
        $sheet->getRowDimension(2)->setRowHeight(22);
        $sheet->getRowDimension(3)->setRowHeight(20);
        $sheet->getRowDimension(4)->setRowHeight(8);
        $sheet->getRowDimension(5)->setRowHeight(-1);
        $sheet->getTabColor()->setRGB('475569');
        $sheet->setShowGridlines(false);
        $freezeColumn = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($baseColumnCount + 1);
        $sheet->freezePane("{$freezeColumn}6");
        $sheet->setAutoFilter("A5:{$lastColumn}" . max(5, $establishments->count() + 5));
        $sheet->getPageSetup()
            ->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE)
            ->setPaperSize(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A4)
            ->setFitToWidth(1)
            ->setFitToHeight(0)
            ->setHorizontalCentered(true);
        $sheet->getPageSetup()->setFitToPage(true)->setRowsToRepeatAtTopByStartAndEnd(1, 5);
        $sheet->getPageMargins()
            ->setTop(0.5)
            ->setBottom(0.5)
            ->setLeft(0.25)
            ->setRight(0.25);
        $sheet->getHeaderFooter()->setOddFooter('&RPage &P of &N');

        $row = 6;
        foreach ($establishments as $establishment) {
            $sheet->setCellValue("A{$row}", $row - 5);
            if ($utilitiesOnly) {
                $sheet->setCellValue("B{$row}", $establishment->name);
                $sheet->setCellValue("C{$row}", $establishment->businessType?->name ?? 'N/A');
            } else {
                $sheet->setCellValue("C{$row}", $establishment->name);
                $sheet->setCellValue("D{$row}", $establishment->businessType?->name ?? 'N/A');
                $certificateNumbers = $establishment->clearanceCertificates
                    ->pluck('clearance_number')
                    ->implode(', ');
                if ($certificateNumbers !== '') {
                    $sheet->setCellValue("B{$row}", $certificateNumbers);
                }
            }
            $sheet->getStyle("A{$row}:{$lastColumn}{$row}")->applyFromArray([
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => $row % 2 === 0 ? 'F8FAFC' : 'FFFFFF'],
                ],
                'alignment' => [
                    'vertical' => Alignment::VERTICAL_CENTER,
                    'wrapText' => true,
                ],
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                        'color' => ['rgb' => 'A6A6A6'],
                    ],
                ],
            ]);

            $questionResponses = [];
            $utilityValues = [];
            $latestUtilityTimestamps = [];
            foreach ($establishment->inspectionResults as $inspectionResult) {
                $inspectionTimestamp = $inspectionResult->inspection?->inspection_timestamp?->getTimestamp() ?? 0;
                if (!$utilitiesOnly) {
                    foreach ($inspectionResult->checklistResponses as $response) {
                        if (!$response->checklistQuestion) {
                            continue;
                        }

                        $responseType = $this->classifyResponse(
                            $response->response,
                            $response->checklistQuestion->options ?? []
                        );

                        if ($responseType !== null && (
                            !isset($questionResponses[$response->checklist_question_id])
                            || $inspectionTimestamp >= $questionResponses[$response->checklist_question_id]['timestamp']
                        )) {
                            $questionResponses[$response->checklist_question_id] = [
                                'type' => $responseType,
                                'timestamp' => $inspectionTimestamp,
                            ];
                        }
                    }
                }

                if ($utilitiesOnly) {
                    foreach ($inspectionResult->utilityData as $utilityData) {
                        if (
                            !isset($latestUtilityTimestamps[$utilityData->utility_id])
                            || $inspectionTimestamp >= $latestUtilityTimestamps[$utilityData->utility_id]
                        ) {
                            $latestUtilityTimestamps[$utilityData->utility_id] = $inspectionTimestamp;
                            foreach ($utilityColumns as $utilityColumn) {
                                if ((int) $utilityColumn['utility_id'] === (int) $utilityData->utility_id) {
                                    $utilityValues[$utilityData->utility_id][$utilityColumn['key']] =
                                        $utilityData->data[$utilityColumn['key']] ?? null;
                                }
                            }
                        }
                    }
                }
            }

            foreach ($questions as $index => $question) {
                if (isset($questionResponses[$question->id])) {
                    $column = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($index + $baseColumnCount + 1);
                    $cell = "{$column}{$row}";
                    $isPositive = $questionResponses[$question->id]['type'] === 'positive';
                    $sheet->setCellValue($cell, $isPositive ? '✓' : 'X');
                    $sheet->getStyle($cell)->applyFromArray([
                        'fill' => [
                            'fillType' => Fill::FILL_SOLID,
                            'startColor' => ['rgb' => $isPositive ? 'DCFCE7' : 'FEE2E2'],
                        ],
                        'font' => [
                            'name' => 'Courier New',
                            'bold' => true,
                            'color' => ['rgb' => $isPositive ? '166534' : '991B1B'],
                        ],
                        'alignment' => [
                            'horizontal' => Alignment::HORIZONTAL_CENTER,
                            'vertical' => Alignment::VERTICAL_CENTER,
                        ],
                    ]);
                }
            }

            foreach ($utilityColumns as $index => $utilityColumn) {
                $columnIndex = count($questions) + $index + $baseColumnCount + 1;
                $column = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($columnIndex);
                $value = $utilityValues[$utilityColumn['utility_id']][$utilityColumn['key']] ?? null;
                if ($value !== null && $value !== '') {
                    $value = is_scalar($value)
                        ? (string) $value
                        : json_encode($value, JSON_THROW_ON_ERROR);
                    $sheet->setCellValueExplicit("{$column}{$row}", $value, DataType::TYPE_STRING);
                }
            }

            $sheet->getRowDimension($row)->setRowHeight(-1);
            $row++;
        }

        $sheet->getColumnDimension('A')->setWidth(8);
        $sheet->getColumnDimension('B')->setWidth($utilitiesOnly ? 32 : 26);
        $sheet->getColumnDimension('C')->setWidth($utilitiesOnly ? 25 : 32);
        if (!$utilitiesOnly) {
            $sheet->getColumnDimension('D')->setWidth(25);
        }
        for ($columnIndex = $baseColumnCount + 1; $columnIndex <= count($headers); $columnIndex++) {
            $column = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($columnIndex);
            $sheet->getColumnDimension($column)->setWidth(30);
        }

        $writer = new Xlsx($spreadsheet);
        $filenamePrefix = $utilitiesOnly ? 'establishment-utilities' : 'establishment-checklist';
        $filename = $filenamePrefix . '-' . now()->format('Y-m-d-His') . '.xlsx';

        return response()->streamDownload(
            static function () use ($writer) {
                $writer->save('php://output');
            },
            $filename,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        );
    }

    private function classifyResponse(?string $response, array $options): ?string
    {
        if ($response === null || trim($response) === '') {
            return null;
        }

        $decodedResponse = json_decode($response, true);
        $selectedValues = is_array($decodedResponse) ? $decodedResponse : [$response];
        $optionTypes = [];

        foreach ($options as $option) {
            if (is_array($option) && isset($option['text'])) {
                $type = in_array($option['type'] ?? null, ['positive', 'negative'], true)
                    ? $option['type']
                    : null;
                $optionTypes[mb_strtolower(trim((string) $option['text']))] = $type;
            } elseif (is_string($option)) {
                $optionTypes[mb_strtolower(trim($option))] = $this->legacyOptionType($option);
            }
        }

        $hasNegativeResponse = false;
        foreach ($selectedValues as $selectedValue) {
            if (!is_string($selectedValue)) {
                continue;
            }

            $type = $optionTypes[mb_strtolower(trim($selectedValue))] ?? null;
            if ($type === 'positive') {
                return 'positive';
            }
            if ($type === 'negative') {
                $hasNegativeResponse = true;
            }
        }

        return $hasNegativeResponse ? 'negative' : null;
    }

    private function legacyOptionType(string $option): ?string
    {
        $value = mb_strtolower(trim($option));

        foreach (['non-present', 'no', 'not available', 'non-compliant', 'non-functional', 'inoperational', 'fail'] as $negative) {
            if (str_contains($value, $negative)) {
                return 'negative';
            }
        }

        foreach (['present', 'yes', 'available', 'compliant', 'functional', 'operational'] as $positive) {
            if (str_contains($value, $positive)) {
                return 'positive';
            }
        }

        return null;
    }
}
