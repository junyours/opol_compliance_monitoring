<?php

namespace Tests\Feature;

use App\Models\BusinessType;
use App\Models\ClearanceCertificate;
use App\Models\Establishment;
use App\Models\User;
use App\Http\Middleware\ShareNotificationsMiddleware;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\UploadedFile;
use App\Services\ClearanceCertificatePdfRenderer;
use App\Services\LibreOfficePdfConverter;
use App\Services\ClearanceTemplateManager;
use PhpOffice\PhpWord\TemplateProcessor;
use Tests\TestCase;

class ClearanceCertificateTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ShareNotificationsMiddleware::class);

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

        Schema::create('business_types', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('establishments', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('proponent')->nullable();
            $table->string('address')->nullable();
            $table->string('contact_number')->nullable();
            $table->string('email')->nullable()->unique();
            $table->foreignId('type_of_business_id')->nullable()->constrained('business_types');
            $table->string('Barangay')->nullable();
            $table->integer('total_capacity')->nullable();
            $table->integer('number_of_rooms')->nullable();
            $table->integer('number_of_employees')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
        });

        Schema::create('clearance_certificate_sequences', function (Blueprint $table) {
            $table->unsignedSmallInteger('year')->primary();
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();
        });

        Schema::create('clearance_certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('clearance_number')->unique();
            $table->string('establishment_name');
            $table->string('business_type_name');
            $table->string('proponent');
            $table->text('address');
            $table->dateTime('issued_at');
            $table->date('expires_at');
            $table->string('pdf_path');
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('renewal_cases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('establishment_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('renewal_year');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['establishment_id', 'renewal_year']);
        });

        Schema::create('renewal_requirements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('renewal_case_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('name')->nullable();
            $table->string('status', 20)->default('not_started');
            $table->date('due_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('notes')->nullable();
            $table->string('document_path')->nullable();
            $table->string('document_name')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Schema::dropIfExists('renewal_requirements');
        Schema::dropIfExists('renewal_cases');
        Schema::dropIfExists('clearance_certificates');
        Schema::dropIfExists('clearance_certificate_sequences');
        Schema::dropIfExists('establishments');
        Schema::dropIfExists('business_types');
        Schema::dropIfExists('users');

        parent::tearDown();
    }

    public function test_admin_can_monitor_renewals_by_business_type_for_the_selected_year(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $businessType = BusinessType::create([
            'name' => 'Restaurant',
            'is_active' => true,
        ]);
        $renewed = Establishment::create([
            'name' => 'A Renewed Cafe',
            'address' => '1 Main Street',
            'type_of_business_id' => $businessType->id,
        ]);
        $notRenewed = Establishment::create([
            'name' => 'B Cafe',
            'address' => '2 Main Street',
            'type_of_business_id' => $businessType->id,
        ]);

        foreach ([
            [$renewed, '2026-02-10 09:00:00', '2026-0001'],
            [$notRenewed, '2025-02-10 09:00:00', '2025-0001'],
        ] as [$establishment, $issuedAt, $clearanceNumber]) {
            ClearanceCertificate::create([
                'establishment_id' => $establishment->id,
                'clearance_number' => $clearanceNumber,
                'establishment_name' => $establishment->name,
                'business_type_name' => 'Restaurant',
                'proponent' => 'Business Owner',
                'address' => $establishment->address,
                'issued_at' => $issuedAt,
                'expires_at' => substr($issuedAt, 0, 4) . '-12-31',
                'pdf_path' => 'clearance-certificates/' . $clearanceNumber . '.pdf',
            ]);
        }

        $this->actingAs($admin)
            ->get(route('admin.renewal-monitoring.index', ['year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/RenewalMonitoring')
                ->where('filters.year', 2026)
                ->where('summary.total_establishments', 2)
                ->where('summary.renewed', 1)
                ->where('summary.not_renewed', 1)
                ->has('businessTypes', 1)
                ->where('businessTypes.0.name', 'Restaurant')
                ->where('businessTypes.0.renewed', 1)
                ->where('businessTypes.0.not_renewed', 1)
                ->where('businessTypes.0.establishments.0.renewed', true)
                ->where('businessTypes.0.establishments.1.renewed', false));
    }

    public function test_it_generates_yearly_numbered_pdf_clearances_and_keeps_history(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-09 11:00:00', 'Asia/Manila'));
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);
        $businessType = BusinessType::create([
            'name' => 'Restaurant',
            'is_active' => true,
        ]);
        $establishment = Establishment::create([
            'name' => 'Sunrise Cafe',
            'proponent' => 'Alex Santos',
            'address' => '123 Main Street, Opol',
            'type_of_business_id' => $businessType->id,
        ]);

        $issueRoute = route('admin.establishments.clearance-certificates.issue', $establishment);

        $csrfResponse = $this->actingAs($admin)
            ->getJson(route('admin.csrf-token'))
            ->assertOk();
        $this->assertIsString($csrfResponse->json('token'));
        $this->assertNotSame('', $csrfResponse->json('token'));

        $issueResponse = $this->actingAs($admin)->post($issueRoute)
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString(
            'sunrise-cafe-2026.pdf',
            $issueResponse->headers->get('content-disposition')
        );

        $firstCertificate = ClearanceCertificate::firstOrFail();
        $this->assertSame('2026-0001', $firstCertificate->clearance_number);
        $this->assertSame('2026-12-31', $firstCertificate->expires_at->toDateString());
        $this->assertTrue(Storage::disk('local')->exists($firstCertificate->pdf_path));
        $this->assertStringStartsWith('%PDF', Storage::disk('local')->get($firstCertificate->pdf_path));

        $this->post($issueRoute)->assertOk();
        $this->assertSame('2026-0002', ClearanceCertificate::orderBy('id')->skip(1)->firstOrFail()->clearance_number);

        Carbon::setTestNow(Carbon::parse('2027-01-03 09:00:00', 'Asia/Manila'));
        $this->post($issueRoute)->assertOk();
        $thirdCertificate = ClearanceCertificate::orderBy('id')->skip(2)->firstOrFail();
        $this->assertSame('2027-0001', $thirdCertificate->clearance_number);
        $this->assertSame('2027-12-31', $thirdCertificate->expires_at->toDateString());

        $this->get(route('admin.establishments.clearance-certificates.index', $establishment))
            ->assertOk()
            ->assertJsonCount(3, 'certificates')
            ->assertJsonPath('certificates.0.clearance_number', '2027-0001')
            ->assertJsonPath('current_year', 2027)
            ->assertJsonPath('has_current_year_certificate', true);

        $this->get(route('admin.establishments.certificates', $establishment))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/EstablishmentCertificates')
                ->where('establishment.name', 'Sunrise Cafe')
                ->has('certificates', 3)
                ->where('certificates.0.clearance_number', '2027-0001'));

        $downloadResponse = $this->get(route('admin.clearance-certificates.download', $firstCertificate))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString(
            'sunrise-cafe-2026.pdf',
            $downloadResponse->headers->get('content-disposition')
        );

        $this->get(route('admin.clearance-certificates.preview', $firstCertificate))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition', 'inline; filename=sunrise-cafe-2026.pdf');
    }

    public function test_admin_can_browse_certificates_in_year_folders(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        ClearanceCertificate::create([
            'clearance_number' => '2025-0001',
            'establishment_name' => 'Harbor Cafe',
            'business_type_name' => 'Restaurant',
            'proponent' => 'Alex Santos',
            'address' => 'Opol',
            'issued_at' => '2025-04-15 09:00:00',
            'expires_at' => '2025-12-31',
            'pdf_path' => 'clearance-certificates/2025/2025-0001.pdf',
        ]);
        ClearanceCertificate::create([
            'clearance_number' => '2026-0001',
            'establishment_name' => 'Harbor Cafe',
            'business_type_name' => 'Restaurant',
            'proponent' => 'Alex Santos',
            'address' => 'Opol',
            'issued_at' => '2026-02-10 09:00:00',
            'expires_at' => '2026-12-31',
            'pdf_path' => 'clearance-certificates/2026/2026-0001.pdf',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.certificates.archive'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/CertificateArchive')
                ->where('totalCertificates', 2)
                ->has('years', 2)
                ->where('years.0.year', 2026)
                ->where('years.0.certificate_count', 1)
                ->where('years.1.year', 2025));

        $this->get(route('admin.certificates.archive.year', 2025))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/CertificateArchive')
                ->where('selectedYear', 2025)
                ->has('certificates', 1)
                ->where('certificates.0.clearance_number', '2025-0001')
                ->where('certificates.0.establishment_name', 'Harbor Cafe'));
    }

    public function test_certificate_archive_returns_not_found_for_years_without_certificates(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.certificates.archive.year', 2025))
            ->assertNotFound();
    }

    public function test_admin_can_download_certificates_in_a_date_range_as_one_pdf(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);

        foreach ([
            ['2026-02-01 00:00:00', '2026-0001'],
            ['2026-02-28 23:59:59', '2026-0002'],
            ['2026-03-01 00:00:00', '2026-0003'],
        ] as [$issuedAt, $clearanceNumber]) {
            $path = "clearance-certificates/2026/{$clearanceNumber}.pdf";
            Storage::disk('local')->put($path, $this->sampleCertificatePdf($clearanceNumber));

            ClearanceCertificate::create([
                'clearance_number' => $clearanceNumber,
                'establishment_name' => 'Harbor Cafe',
                'business_type_name' => 'Restaurant',
                'proponent' => 'Alex Santos',
                'address' => 'Opol',
                'issued_at' => $issuedAt,
                'expires_at' => '2026-12-31',
                'pdf_path' => $path,
            ]);
        }

        $response = $this->actingAs($admin)
            ->get(route('admin.certificates.archive.download', [
                'year' => 2026,
                'start_date' => '2026-02-01',
                'end_date' => '2026-02-28',
            ]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->assertStringContainsString(
            '2026-02-01_to_2026-02-28.pdf',
            $response->headers->get('content-disposition')
        );

        $mergedPdf = new \setasign\Fpdi\Fpdi();
        $this->assertSame(
            2,
            $mergedPdf->setSourceFile(
                \setasign\Fpdi\PdfParser\StreamReader::createByString($response->streamedContent())
            )
        );
    }

    public function test_archive_download_rejects_empty_or_reversed_date_ranges(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);

        $this->get(route('admin.certificates.archive.download', [
            'year' => 2026,
            'start_date' => '2026-03-01',
            'end_date' => '2026-02-01',
        ]))->assertSessionHasErrors('end_date');

        $this->get(route('admin.certificates.archive.download', ['year' => 2026]))
            ->assertNotFound();
    }

    public function test_clearance_issue_date_uses_correct_ordinal_day_suffixes(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);
        $businessType = BusinessType::create([
            'name' => 'Restaurant',
            'is_active' => true,
        ]);
        $establishment = Establishment::create([
            'name' => 'Sunrise Cafe',
            'proponent' => 'Alex Santos',
            'address' => '123 Main Street, Opol',
            'type_of_business_id' => $businessType->id,
        ]);
        $days = [
            1 => '1st',
            2 => '2nd',
            3 => '3rd',
            4 => '4th',
            11 => '11th',
            12 => '12th',
            13 => '13th',
            21 => '21st',
            22 => '22nd',
            23 => '23rd',
            31 => '31st',
        ];
        $dayIndex = 0;
        $converter = \Mockery::mock(LibreOfficePdfConverter::class);
        $converter->shouldReceive('convert')
            ->times(count($days))
            ->withArgs(function (string $docxPath) use ($days, &$dayIndex): bool {
                $zip = new \ZipArchive();
                $this->assertTrue($zip->open($docxPath));
                $xml = $zip->getFromName('word/document.xml');
                $zip->close();

                $expectedDay = array_values($days)[$dayIndex++];
                $this->assertStringContainsString('<w:t>'.$expectedDay.'</w:t>', $xml);

                return true;
            })
            ->andReturn('%PDF-1.4 test');
        $this->app->instance(LibreOfficePdfConverter::class, $converter);
        $this->actingAs($admin);

        foreach (array_keys($days) as $day) {
            Carbon::setTestNow(Carbon::create(2026, 12, $day, 11, 0, 0, 'Asia/Manila'));
            $this->post(route('admin.establishments.clearance-certificates.issue', $establishment))
                ->assertOk()
                ->assertHeader('content-type', 'application/pdf');
        }
    }

    public function test_it_releases_the_sequence_transaction_before_rendering_the_pdf(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);
        $businessType = BusinessType::create([
            'name' => 'Restaurant',
            'is_active' => true,
        ]);
        $establishment = Establishment::create([
            'name' => 'Sunrise Cafe',
            'proponent' => 'Alex Santos',
            'address' => '123 Main Street, Opol',
            'type_of_business_id' => $businessType->id,
        ]);

        $renderer = \Mockery::mock(ClearanceCertificatePdfRenderer::class);
        $renderer->shouldReceive('render')
            ->once()
            ->withArgs(function (array $fields): bool {
                $this->assertSame(0, DB::transactionLevel());

                return $fields['clearance_number'] === '2026-0001';
            })
            ->andReturn('%PDF-1.4 test');
        $this->app->instance(ClearanceCertificatePdfRenderer::class, $renderer);

        $this->actingAs($admin)
            ->post(route('admin.establishments.clearance-certificates.issue', $establishment))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->assertDatabaseHas('clearance_certificates', [
            'establishment_id' => $establishment->id,
            'clearance_number' => '2026-0001',
        ]);
    }

    public function test_it_escapes_establishment_text_before_replacing_docx_placeholders(): void
    {
        $pdf = app(ClearanceCertificatePdfRenderer::class)->render([
            'clearance_number' => '2026-0001',
            'establishment_name' => 'Sunrise Cafe & Bakery',
            'business_type_name' => 'Food & Beverage',
            'proponent' => 'Alex Santos & Family',
            'address' => '123 Main Street, Opol & Misamis Oriental',
            'issued_at' => 'December 9, 2026',
            'issue_day' => '9',
            'issue_month' => 'December',
            'issue_year' => '2026',
            'expires_at' => 'December 31, 2026',
        ]);

        $this->assertStringStartsWith('%PDF', $pdf);
    }

    public function test_it_formats_business_name_and_line_of_business_as_12_point_times_new_roman(): void
    {
        Storage::fake('local');
        $converter = \Mockery::mock(LibreOfficePdfConverter::class);
        $converter->shouldReceive('convert')
            ->once()
            ->withArgs(function (string $docxPath): bool {
                $zip = new \ZipArchive();
                $this->assertTrue($zip->open($docxPath));
                $xml = $zip->getFromName('word/document.xml');
                $zip->close();

                $document = new \DOMDocument();
                $this->assertTrue($document->loadXML($xml));
                $xpath = new \DOMXPath($document);
                $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');

                foreach (['Sunrise Cafe', 'Retail Store'] as $value) {
                    $textNode = $xpath->query('//w:t[text()="'.$value.'"]')->item(0);
                    $this->assertNotNull($textNode);
                    $run = $textNode->parentNode;
                    $fontName = $xpath->query('./w:rPr/w:rFonts/@w:ascii', $run)->item(0);
                    $fontSize = $xpath->query('./w:rPr/w:sz/@w:val', $run)->item(0);

                    $this->assertSame('Times New Roman', $fontName?->nodeValue);
                    $this->assertSame('24', $fontSize?->nodeValue);
                }

                return true;
            })
            ->andReturn('%PDF-1.4 test');
        $this->app->instance(LibreOfficePdfConverter::class, $converter);

        $pdf = app(ClearanceCertificatePdfRenderer::class)->render([
            'establishment_name' => 'Sunrise Cafe',
            'business_type_name' => 'Retail Store',
        ]);

        $this->assertStringStartsWith('%PDF', $pdf);
    }

    private function sampleCertificatePdf(string $label): string
    {
        $pdf = new \Dompdf\Dompdf();
        $pdf->loadHtml('<h1>'.$label.'</h1>');
        $pdf->render();

        return $pdf->output();
    }

    public function test_it_does_not_issue_a_clearance_when_required_establishment_details_are_missing(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $establishment = Establishment::create(['name' => 'Name Only Store']);

        $this->actingAs($admin)
            ->post(route('admin.establishments.clearance-certificates.issue', $establishment))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['proponent', 'address', 'business_type_name']);

        $this->assertDatabaseCount('clearance_certificates', 0);
        $this->assertDatabaseCount('clearance_certificate_sequences', 0);
    }

    public function test_admin_can_upload_a_valid_clearance_template_for_future_renewals(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);
        $template = new UploadedFile(
            resource_path('templates/environmental-clearance-template.docx'),
            'clearance-template.docx',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            UPLOAD_ERR_OK,
            true
        );

        $this->actingAs($admin)
            ->postJson(route('admin.clearance-template.upload'), ['template' => $template])
            ->assertOk()
            ->assertJsonPath('using_custom_template', true);

        Storage::disk('local')->assertExists(ClearanceTemplateManager::ACTIVE_TEMPLATE_PATH);
        $this->assertSame(
            Storage::disk('local')->path(ClearanceTemplateManager::ACTIVE_TEMPLATE_PATH),
            app(ClearanceTemplateManager::class)->activePath()
        );
        $previewResponse = $this->actingAs($admin)
            ->get(route('admin.clearance-template.preview'))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition', 'inline; filename="clearance-template-preview.pdf"');
        $this->assertStringContainsString('no-store', $previewResponse->headers->get('Cache-Control'));
        $this->assertStringStartsWith('%PDF', $previewResponse->getContent());

        $businessType = BusinessType::create([
            'name' => 'Restaurant',
            'is_active' => true,
        ]);
        $establishment = Establishment::create([
            'name' => 'Sunrise Cafe',
            'proponent' => 'Alex Santos',
            'address' => '123 Main Street, Opol',
            'type_of_business_id' => $businessType->id,
        ]);
        $this->actingAs($admin)
            ->post(route('admin.establishments.clearance-certificates.issue', $establishment))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->actingAs($admin)
            ->deleteJson(route('admin.clearance-template.reset'))
            ->assertOk()
            ->assertJsonPath('using_custom_template', false);

        Storage::disk('local')->assertMissing(ClearanceTemplateManager::ACTIVE_TEMPLATE_PATH);
        $this->assertSame(
            resource_path('templates/environmental-clearance-template.docx'),
            app(ClearanceTemplateManager::class)->activePath()
        );
    }

    public function test_clearance_template_upload_requires_all_certificate_placeholders(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);
        $validTemplate = new UploadedFile(
            resource_path('templates/environmental-clearance-template.docx'),
            'valid-template.docx',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            UPLOAD_ERR_OK,
            true
        );
        $this->actingAs($admin)
            ->postJson(route('admin.clearance-template.upload'), ['template' => $validTemplate])
            ->assertOk();
        $activeTemplateContent = Storage::disk('local')->get(ClearanceTemplateManager::ACTIVE_TEMPLATE_PATH);

        $temporaryDocx = tempnam(sys_get_temp_dir(), 'clearance-template-');
        $processor = new TemplateProcessor(resource_path('templates/environmental-clearance-template.docx'));
        $processor->setValue('clearance_number', '');
        $processor->saveAs($temporaryDocx);

        try {
            $this->actingAs($admin)
                ->postJson(route('admin.clearance-template.upload'), [
                    'template' => new UploadedFile(
                        $temporaryDocx,
                        'incomplete-template.docx',
                        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                        UPLOAD_ERR_OK,
                        true
                    ),
                ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['template']);
        } finally {
            if (is_file($temporaryDocx)) {
                unlink($temporaryDocx);
            }
        }

        Storage::disk('local')->assertExists(ClearanceTemplateManager::ACTIVE_TEMPLATE_PATH);
        $this->assertSame(
            $activeTemplateContent,
            Storage::disk('local')->get(ClearanceTemplateManager::ACTIVE_TEMPLATE_PATH)
        );
        $this->assertTrue(app(ClearanceTemplateManager::class)->hasCustomTemplate());
    }

    public function test_invalid_clearance_template_upload_does_not_become_active(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->postJson(route('admin.clearance-template.upload'), [
                'template' => UploadedFile::fake()->createWithContent('invalid.docx', 'not a DOCX document'),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['template']);

        Storage::disk('local')->assertMissing(ClearanceTemplateManager::ACTIVE_TEMPLATE_PATH);
        $this->assertFalse(app(ClearanceTemplateManager::class)->hasCustomTemplate());
    }
}
