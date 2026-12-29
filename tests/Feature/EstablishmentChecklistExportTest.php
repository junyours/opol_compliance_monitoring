<?php

namespace Tests\Feature;

use App\Models\BusinessType;
use App\Models\ChecklistQuestion;
use App\Models\ClearanceCertificate;
use App\Models\Establishment;
use App\Models\Inspection;
use App\Models\InspectionChecklistResponse;
use App\Models\InspectionResult;
use App\Models\InspectionUtilityData;
use App\Models\Utility;
use App\Models\User;
use App\Models\InspectionCategory;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class EstablishmentChecklistExportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('role')->default('admin');
            $table->rememberToken();
            $table->timestamps();
        });
        Schema::create('staffs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id');
            $table->timestamps();
        });
        Schema::create('business_types', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('establishments', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('proponent')->nullable();
            $table->string('address')->nullable();
            $table->string('contact_number')->nullable();
            $table->string('email')->nullable();
            $table->foreignId('type_of_business_id')->nullable();
            $table->string('Barangay')->nullable();
            $table->integer('total_capacity')->nullable();
            $table->integer('number_of_rooms')->nullable();
            $table->integer('number_of_employees')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
        });
        Schema::create('inspections', function (Blueprint $table) {
            $table->id();
            $table->string('quarter');
            $table->timestamp('inspection_timestamp');
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('inspection_id')->nullable();
            $table->string('title');
            $table->text('message');
            $table->string('type');
            $table->timestamps();
        });
        Schema::create('inspection_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inspection_id');
            $table->foreignId('establishment_id');
            $table->unsignedBigInteger('staff_id')->nullable();
            $table->string('status')->default('submitted');
            $table->timestamps();
        });
        Schema::create('inspection_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });
        Schema::create('checklist_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id');
            $table->string('question');
            $table->string('type')->default('radio');
            $table->json('options')->nullable();
            $table->boolean('is_conditional')->default(false);
            $table->json('conditional_logic')->nullable();
            $table->timestamps();
        });
        Schema::create('inspection_checklist_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inspection_result_id');
            $table->foreignId('checklist_question_id');
            $table->text('response')->nullable();
            $table->text('notes')->nullable();
            $table->text('remarks')->nullable();
            $table->timestamps();
        });
        Schema::create('clearance_certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->nullable();
            $table->string('clearance_number')->unique();
            $table->string('establishment_name');
            $table->string('business_type_name');
            $table->string('proponent');
            $table->text('address');
            $table->dateTime('issued_at');
            $table->date('expires_at');
            $table->decimal('certificate_fee', 10, 2)->nullable();
            $table->string('document_path')->nullable();
            $table->string('pdf_path');
            $table->unsignedBigInteger('issued_by')->nullable();
            $table->timestamps();
        });
        Schema::create('utilities', function (Blueprint $table) {
            $table->id();
            $table->string('form_name');
            $table->string('form_type');
            $table->json('columns');
            $table->json('rows')->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('inspection_utility_data', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inspection_result_id');
            $table->foreignId('utility_id');
            $table->json('data')->nullable();
            $table->timestamps();
        });
    }

    public function test_it_includes_uninspected_establishments_and_marks_positive_and_negative_responses(): void
    {
        $foodType = BusinessType::create(['name' => 'Food Service', 'is_active' => true]);
        $retailType = BusinessType::create(['name' => 'Retail', 'is_active' => true]);
        $matchingEstablishment = Establishment::create([
            'name' => 'Target Cafe',
            'type_of_business_id' => $foodType->id,
        ]);
        $otherTypeEstablishment = Establishment::create([
            'name' => 'Target Shop',
            'type_of_business_id' => $retailType->id,
        ]);
        $outOfRangeEstablishment = Establishment::create([
            'name' => 'Target Diner',
            'type_of_business_id' => $foodType->id,
        ]);
        $category = InspectionCategory::create(['name' => 'Safety']);
        $positiveQuestion = ChecklistQuestion::create([
            'category_id' => $category->id,
            'question' => 'Fire exits clear?',
            'type' => 'radio',
            'options' => [
                ['text' => 'Yes', 'type' => 'positive'],
                ['text' => 'No', 'type' => 'negative'],
            ],
        ]);
        $negativeQuestion = ChecklistQuestion::create([
            'category_id' => $category->id,
            'question' => 'Alarm operational?',
            'type' => 'radio',
            'options' => [
                ['text' => 'Yes', 'type' => 'positive'],
                ['text' => 'No', 'type' => 'negative'],
            ],
        ]);
        $waterUtility = Utility::create([
            'form_name' => 'Water Source',
            'form_type' => 'utility_inspection',
            'rows' => [
                ['name' => 'Month', 'type' => 'text'],
                ['name' => 'Pump Capacity', 'type' => 'number'],
                ['name' => 'Permit No.', 'type' => 'text'],
            ],
            'columns' => [
                ['name' => 'COWD', 'type' => 'text'],
                ['name' => 'Deepwell', 'type' => 'text'],
            ],
            'is_active' => true,
        ]);
        $powerUtility = Utility::create([
            'form_name' => 'Power Source',
            'form_type' => 'utility_inspection',
            'rows' => [
                ['name' => 'Month', 'type' => 'text'],
            ],
            'columns' => [
                ['name' => 'Gen Set', 'type' => 'text'],
            ],
            'is_active' => true,
        ]);

        $matchingInspectionResult = $this->recordResponse($matchingEstablishment, '2026-03-05 10:00:00', $positiveQuestion, 'Yes');
        InspectionUtilityData::create([
            'inspection_result_id' => $matchingInspectionResult->id,
            'utility_id' => $waterUtility->id,
            'data' => [
                'Month_COWD' => 'March',
                'Month_Deepwell' => 'February',
                'Pump Capacity_COWD' => '12',
                'Pump Capacity_Deepwell' => '8',
                'Permit No._COWD' => 'DP-123',
            ],
        ]);
        InspectionUtilityData::create([
            'inspection_result_id' => $matchingInspectionResult->id,
            'utility_id' => $powerUtility->id,
            'data' => ['Month_Gen Set' => 'January'],
        ]);
        $this->recordResponse($matchingEstablishment, '2026-03-05 10:00:00', $negativeQuestion, 'No');
        $this->recordResponse($otherTypeEstablishment, '2026-03-05 10:00:00', $positiveQuestion, 'Yes');
        $outOfRangeInspectionResult = $this->recordResponse($outOfRangeEstablishment, '2026-02-28 10:00:00', $positiveQuestion, 'Yes');
        InspectionUtilityData::create([
            'inspection_result_id' => $outOfRangeInspectionResult->id,
            'utility_id' => $waterUtility->id,
            'data' => ['Month_COWD' => 'February'],
        ]);
        $this->recordCertificate($matchingEstablishment, '2026-03-10 09:00:00', '2026-0010');
        $this->recordCertificate($matchingEstablishment, '2026-03-20 09:00:00', '2026-0020');
        $this->recordCertificate($matchingEstablishment, '2026-02-28 09:00:00', '2026-0008');
        $this->recordCertificate($outOfRangeEstablishment, '2026-02-28 09:00:00', '2026-0009');

        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get(route('admin.establishments.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Establishments')
                ->has('utilityForms', 2)
                ->where('utilityForms.0.form_name', 'Power Source')
                ->where('utilityForms.1.form_name', 'Water Source')
                ->where('utilityForms.1.columns.0.name', 'COWD')
                ->where('utilityForms.1.rows.2.name', 'Permit No.'));

        $response = $this->get(route('admin.establishments.checklist-export', [
            'date_from' => '2026-03-01',
            'date_to' => '2026-03-31',
            'business_types' => [$foodType->id],
            'search' => 'Target',
        ]))->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $temporaryFile = tempnam(sys_get_temp_dir(), 'establishment-checklist-');
        try {
            file_put_contents($temporaryFile, $response->streamedContent());
            $sheet = IOFactory::load($temporaryFile)->getActiveSheet();

            $this->assertSame('ESTABLISHMENT COMPLIANCE CHECKLIST REPORT', $sheet->getCell('A1')->getValue());
            $this->assertSame('17365D', $sheet->getStyle('A1')->getFill()->getStartColor()->getRGB());
            $this->assertSame('Courier New', $sheet->getStyle('A1')->getFont()->getName());
            $this->assertSame('Courier New', $sheet->getStyle('B6')->getFont()->getName());
            $this->assertSame('No.', $sheet->getCell('A5')->getValue());
            $this->assertSame('Certificate Number(s)', $sheet->getCell('B5')->getValue());
            $this->assertSame('Establishment Name', $sheet->getCell('C5')->getValue());
            $this->assertSame('Type of Business', $sheet->getCell('D5')->getValue());
            $this->assertSame('Fire exits clear?', $sheet->getCell('E5')->getValue());
            $this->assertSame('Alarm operational?', $sheet->getCell('F5')->getValue());
            $this->assertSame('D9E2F3', $sheet->getStyle('A5')->getFill()->getStartColor()->getRGB());
            $this->assertSame(1, $sheet->getCell('A6')->getValue());
            $this->assertSame('2026-0020, 2026-0010', $sheet->getCell('B6')->getValue());
            $this->assertSame('Target Cafe', $sheet->getCell('C6')->getValue());
            $this->assertSame('Food Service', $sheet->getCell('D6')->getValue());
            $this->assertTrue($sheet->getStyle('C6')->getAlignment()->getWrapText());
            $this->assertSame('thin', $sheet->getStyle('C6')->getBorders()->getLeft()->getBorderStyle());
            $this->assertSame('thin', $sheet->getStyle('C6')->getBorders()->getRight()->getBorderStyle());
            $this->assertSame('✓', $sheet->getCell('E6')->getValue());
            $this->assertSame('DCFCE7', $sheet->getStyle('E6')->getFill()->getStartColor()->getRGB());
            $this->assertSame('X', $sheet->getCell('F6')->getValue());
            $this->assertSame('FEE2E2', $sheet->getStyle('F6')->getFill()->getStartColor()->getRGB());
            $this->assertSame(2, $sheet->getCell('A7')->getValue());
            $this->assertSame('Target Diner', $sheet->getCell('C7')->getValue());
            $this->assertSame(null, $sheet->getCell('B7')->getValue());
            $this->assertSame(null, $sheet->getCell('E7')->getValue());
            $this->assertSame(null, $sheet->getCell('F7')->getValue());
        } finally {
            unlink($temporaryFile);
        }

        $this->get(route('admin.establishments.checklist-export', [
            'date_to' => '2026-03-31',
        ]))->assertOk();

        $questionFilteredResponse = $this->get(route('admin.establishments.checklist-export', [
            'question_filter_active' => '1',
            'checklist_questions' => [$negativeQuestion->id],
        ]))->assertOk();
        $questionFilteredFile = tempnam(sys_get_temp_dir(), 'establishment-question-export-');
        try {
            file_put_contents($questionFilteredFile, $questionFilteredResponse->streamedContent());
            $questionFilteredSheet = IOFactory::load($questionFilteredFile)->getActiveSheet();

            $this->assertSame('Alarm operational?', $questionFilteredSheet->getCell('E5')->getValue());
            $this->assertSame(null, $questionFilteredSheet->getCell('F5')->getValue());
            $this->assertSame('X', $questionFilteredSheet->getCell('E6')->getValue());
        } finally {
            unlink($questionFilteredFile);
        }

        $utilityFilteredResponse = $this->get(route('admin.establishments.utility-export', [
            'date_from' => '2026-03-01',
            'date_to' => '2026-03-31',
            'utility_filter_active' => '1',
            'utilities' => [$waterUtility->id],
        ]))->assertOk();
        $utilityFilteredFile = tempnam(sys_get_temp_dir(), 'establishment-utility-export-');
        try {
            file_put_contents($utilityFilteredFile, $utilityFilteredResponse->streamedContent());
            $utilityFilteredSheet = IOFactory::load($utilityFilteredFile)->getActiveSheet();

            $this->assertSame('ESTABLISHMENT UTILITY REPORT', $utilityFilteredSheet->getCell('A1')->getValue());
            $this->assertSame('No.', $utilityFilteredSheet->getCell('A5')->getValue());
            $this->assertSame('Establishment Name', $utilityFilteredSheet->getCell('B5')->getValue());
            $this->assertSame('Type of Business', $utilityFilteredSheet->getCell('C5')->getValue());
            $this->assertSame('Water Source - Month - COWD', $utilityFilteredSheet->getCell('D5')->getValue());
            $this->assertSame(1, $utilityFilteredSheet->getCell('A6')->getValue());
            $this->assertSame('Target Cafe', $utilityFilteredSheet->getCell('B6')->getValue());
            $this->assertSame('March', $utilityFilteredSheet->getCell('D6')->getValue());
            $this->assertSame('8', $utilityFilteredSheet->getCell('G6')->getValue());
            $this->assertSame('Water Source - Permit No. - COWD', $utilityFilteredSheet->getCell('H5')->getValue());
            $this->assertSame('DP-123', $utilityFilteredSheet->getCell('H6')->getValue());
            $this->assertSame(2, $utilityFilteredSheet->getCell('A7')->getValue());
            $this->assertSame('Target Diner', $utilityFilteredSheet->getCell('B7')->getValue());
            $this->assertSame(null, $utilityFilteredSheet->getCell('H7')->getValue());
        } finally {
            unlink($utilityFilteredFile);
        }

        $utilityColumnFilteredResponse = $this->get(route('admin.establishments.utility-export', [
            'date_from' => '2026-03-01',
            'date_to' => '2026-03-31',
            'utility_filter_active' => '1',
            'utilities' => [$waterUtility->id],
            'utility_column_filter_active' => '1',
            'utility_columns' => [$waterUtility->id => [0 => [2]]],
        ]))->assertOk();
        $utilityColumnFilteredFile = tempnam(sys_get_temp_dir(), 'establishment-utility-column-export-');
        try {
            file_put_contents($utilityColumnFilteredFile, $utilityColumnFilteredResponse->streamedContent());
            $utilityColumnFilteredSheet = IOFactory::load($utilityColumnFilteredFile)->getActiveSheet();

            $this->assertSame('No.', $utilityColumnFilteredSheet->getCell('A5')->getValue());
            $this->assertSame('Water Source - Permit No. - COWD', $utilityColumnFilteredSheet->getCell('D5')->getValue());
            $this->assertSame(null, $utilityColumnFilteredSheet->getCell('E5')->getValue());
            $this->assertSame('DP-123', $utilityColumnFilteredSheet->getCell('D6')->getValue());
        } finally {
            unlink($utilityColumnFilteredFile);
        }
    }

    private function recordResponse(Establishment $establishment, string $timestamp, ChecklistQuestion $question, string $answer): InspectionResult
    {
        $inspection = Inspection::create([
            'quarter' => 'Q1',
            'inspection_timestamp' => $timestamp,
        ]);
        $result = InspectionResult::create([
            'inspection_id' => $inspection->id,
            'establishment_id' => $establishment->id,
            'status' => 'submitted',
        ]);
        InspectionChecklistResponse::create([
            'inspection_result_id' => $result->id,
            'checklist_question_id' => $question->id,
            'response' => $answer,
        ]);

        return $result;
    }

    private function recordCertificate(Establishment $establishment, string $issuedAt, string $number): void
    {
        ClearanceCertificate::create([
            'establishment_id' => $establishment->id,
            'clearance_number' => $number,
            'establishment_name' => $establishment->name,
            'business_type_name' => 'Food Service',
            'proponent' => 'Test Proponent',
            'address' => 'Test Address',
            'issued_at' => $issuedAt,
            'expires_at' => '2026-12-31',
            'pdf_path' => "clearance-certificates/{$number}.pdf",
        ]);
    }
}
