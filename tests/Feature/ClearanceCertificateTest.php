<?php

namespace Tests\Feature;

use App\Http\Middleware\ShareNotificationsMiddleware;
use App\Models\BusinessType;
use App\Models\ClearanceCertificate;
use App\Models\Establishment;
use App\Models\User;
use App\Services\ClearanceCertificateDocxGenerator;
use App\Services\ClearanceTemplateManager;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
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
            $table->decimal('certificate_fee', 10, 2)->nullable();
            $table->string('document_path')->nullable();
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
                'expires_at' => substr($issuedAt, 0, 4).'-12-31',
                'pdf_path' => 'clearance-certificates/'.$clearanceNumber.'.pdf',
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

    public function test_it_generates_yearly_numbered_docx_clearances_and_keeps_history(): void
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

        $issueResponse = $this->actingAs($admin)->post($issueRoute, ['certificate_fee' => '1250.50'])
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        $this->assertStringContainsString(
            'sunrise-cafe-2026.docx',
            $issueResponse->headers->get('content-disposition')
        );

        $firstCertificate = ClearanceCertificate::firstOrFail();
        $this->assertSame('2026-0001', $firstCertificate->clearance_number);
        $this->assertSame('1250.50', $firstCertificate->certificate_fee);
        $this->assertSame('2026-12-31', $firstCertificate->expires_at->toDateString());
        $this->assertSame($firstCertificate->pdf_path, $firstCertificate->document_path);
        $this->assertTrue(Storage::disk('local')->exists($firstCertificate->document_path));
        $this->assertStringStartsWith('PK', Storage::disk('local')->get($firstCertificate->document_path));

        $this->post($issueRoute, ['certificate_fee' => '1250.50'])->assertOk();
        $this->assertSame('2026-0002', ClearanceCertificate::orderBy('id')->skip(1)->firstOrFail()->clearance_number);

        Carbon::setTestNow(Carbon::parse('2027-01-03 09:00:00', 'Asia/Manila'));
        $this->post($issueRoute, ['certificate_fee' => '1500'])->assertOk();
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
                ->where('certificates.0.clearance_number', '2027-0001')
                ->where('certificates.0.certificate_fee', '1500.00'));

        $downloadResponse = $this->get(route('admin.clearance-certificates.download', $firstCertificate))
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        $this->assertStringContainsString(
            'sunrise-cafe-2026.docx',
            $downloadResponse->headers->get('content-disposition')
        );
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
                ->where('certificates.0.establishment_name', 'Harbor Cafe')
                ->where('certificates.0.proponent', 'Alex Santos')
                ->where('certificates.0.address', 'Opol'));
    }

    public function test_certificate_archive_returns_not_found_for_years_without_certificates(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get(route('admin.certificates.archive.year', 2025))
            ->assertNotFound();
    }

    public function test_certificate_archive_falls_back_to_establishment_details_when_snapshot_is_blank(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $establishment = Establishment::create([
            'name' => 'Harbor Cafe',
            'proponent' => 'Alex Santos',
            'address' => '123 Main Street, Opol',
        ]);

        ClearanceCertificate::create([
            'establishment_id' => $establishment->id,
            'clearance_number' => '2026-0001',
            'establishment_name' => 'Harbor Cafe',
            'business_type_name' => 'Restaurant',
            'proponent' => '',
            'address' => '',
            'issued_at' => '2026-02-10 09:00:00',
            'expires_at' => '2026-12-31',
            'pdf_path' => 'clearance-certificates/2026/2026-0001.pdf',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.certificates.archive.year', 2026))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('certificates.0.proponent', 'Alex Santos')
                ->where('certificates.0.address', '123 Main Street, Opol'));
    }

    public function test_admin_can_export_filtered_certificate_archive_as_a_formatted_excel_file(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $establishment = Establishment::create([
            'name' => 'Harbor Cafe',
            'proponent' => 'Alex Santos',
            'address' => '123 Main Street, Barangay Poblacion, Opol, Misamis Oriental, Philippines',
        ]);

        ClearanceCertificate::create([
            'establishment_id' => $establishment->id,
            'clearance_number' => '2026-0001',
            'establishment_name' => 'Harbor Cafe',
            'business_type_name' => 'Restaurant',
            'proponent' => '',
            'address' => '',
            'certificate_fee' => 250.50,
            'issued_at' => '2026-02-20 09:00:00',
            'expires_at' => '2026-12-31',
            'pdf_path' => 'clearance-certificates/2026/2026-0001.pdf',
        ]);
        ClearanceCertificate::create([
            'clearance_number' => '2026-0002',
            'establishment_name' => 'Other Business',
            'business_type_name' => 'Retail',
            'proponent' => 'Sam Example',
            'address' => 'Opol',
            'certificate_fee' => 100,
            'issued_at' => '2026-02-10 09:00:00',
            'expires_at' => '2026-12-31',
            'pdf_path' => 'clearance-certificates/2026/2026-0002.pdf',
        ]);

        Carbon::setTestNow(Carbon::create(2026, 12, 29, 10, 0, 0, 'Asia/Manila'));
        $response = $this->actingAs($admin)
            ->get(route('admin.certificates.archive.excel', [
                'year' => 2026,
                'start_date' => '2026-02-01',
                'end_date' => '2026-02-28',
                'search' => '2026-000',
            ]))
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $this->assertStringContainsString(
            'envi-clearance-release-2026-20261229.xlsx',
            $response->headers->get('content-disposition')
        );

        $temporaryFile = tempnam(sys_get_temp_dir(), 'clearance-excel-test-');
        $this->assertNotFalse($temporaryFile);
        file_put_contents($temporaryFile, $response->streamedContent());
        $spreadsheet = IOFactory::load($temporaryFile);
        unlink($temporaryFile);

        $sheet = $spreadsheet->getActiveSheet();
        $this->assertSame('ENVI CLEARANCE RELEASE (December 29, 2026)', $sheet->getCell('B3')->getValue());
        $this->assertSame([
            'No.',
            'Clearance Number',
            'Establishment Name',
            'Proponent',
            'Business Type',
            'Address',
            'Certificate Fee',
            'Date Issued',
            'Date Expired',
        ], $sheet->rangeToArray('A6:I6', null, true, false)[0]);
        $this->assertCount(2, $sheet->getDrawingCollection());
        $this->assertSame('2026-0001', $sheet->getCell('B7')->getValue());
        $this->assertSame('2026-0002', $sheet->getCell('B8')->getValue());
        $this->assertSame('Harbor Cafe', $sheet->getCell('C7')->getValue());
        $this->assertSame('Alex Santos', $sheet->getCell('D7')->getValue());
        $this->assertSame(
            '123 Main Street, Barangay Poblacion, Opol, Misamis Oriental, Philippines',
            $sheet->getCell('F7')->getValue()
        );
        $this->assertSame(250.5, $sheet->getCell('G7')->getValue());
        $this->assertSame('Courier New', $sheet->getStyle('C7')->getFont()->getName());
        $this->assertTrue($sheet->getStyle('F7')->getAlignment()->getWrapText());
        $this->assertSame(-1.0, $sheet->getRowDimension(7)->getRowHeight());
        $this->assertSame('PREPARED BY', $sheet->getCell('B11')->getValue());
        $this->assertSame('NOTED BY', $sheet->getCell('F11')->getValue());
        $this->assertSame('MENRO STAFF', $sheet->getCell('B14')->getValue());
        $this->assertSame('ENGR. RANDOLPH Q. HALLASGO', $sheet->getCell('F14')->getValue());
        $this->assertSame('MENRO', $sheet->getCell('F15')->getValue());
        $this->assertSame(null, $sheet->getCell('B13')->getValue());
        $this->assertSame(null, $sheet->getCell('C9')->getValue());

        $spreadsheet->disconnectWorksheets();
    }

    public function test_admin_can_download_certificates_in_a_date_range_as_a_zip_archive(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);

        foreach ([
            ['2026-02-01 00:00:00', '2026-0001'],
            ['2026-02-28 23:59:59', '2026-0002'],
            ['2026-03-01 00:00:00', '2026-0003'],
        ] as [$issuedAt, $clearanceNumber]) {
            $path = "clearance-certificates/2026/{$clearanceNumber}.docx";
            Storage::disk('local')->put($path, 'DOCX '.$clearanceNumber);

            ClearanceCertificate::create([
                'clearance_number' => $clearanceNumber,
                'establishment_name' => 'Harbor Cafe',
                'business_type_name' => 'Restaurant',
                'proponent' => 'Alex Santos',
                'address' => 'Opol',
                'issued_at' => $issuedAt,
                'expires_at' => '2026-12-31',
                'document_path' => $path,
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
            ->assertHeader('content-type', 'application/zip');

        $this->assertStringContainsString(
            '2026-02-01_to_2026-02-28.zip',
            $response->headers->get('content-disposition')
        );
        $archiveContents = $response->streamedContent();
        $this->assertTrue(str_starts_with($archiveContents, 'PK'));

        $temporaryArchive = tempnam(sys_get_temp_dir(), 'clearance-archive-test-');
        $this->assertNotFalse($temporaryArchive);
        file_put_contents($temporaryArchive, $archiveContents);
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($temporaryArchive));
        $this->assertSame('DOCX 2026-0001', $zip->getFromName('2026/2026-0001.docx'));
        $this->assertSame('DOCX 2026-0002', $zip->getFromName('2026/2026-0002.docx'));
        $this->assertFalse($zip->statName('2026/2026-0003.docx'));
        $zip->close();
        unlink($temporaryArchive);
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

    public function test_clearance_issue_date_uses_correct_ordinal_day_suffixes_in_docx_generation(): void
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
        $generator = \Mockery::mock(ClearanceCertificateDocxGenerator::class);
        $generator->shouldReceive('generate')
            ->times(count($days))
            ->withArgs(function (array $fields) use ($days, &$dayIndex): bool {
                $expectedDay = array_values($days)[$dayIndex++];
                $this->assertSame($expectedDay, $fields['issue_day']);

                return true;
            })
            ->andReturn('DOCX test data');
        $this->app->instance(ClearanceCertificateDocxGenerator::class, $generator);
        $this->actingAs($admin);

        foreach (array_keys($days) as $day) {
            Carbon::setTestNow(Carbon::create(2026, 12, $day, 11, 0, 0, 'Asia/Manila'));
            $this->post(route('admin.establishments.clearance-certificates.issue', $establishment), [
                'certificate_fee' => '100.00',
            ])
                ->assertOk()
                ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        }
    }

    public function test_it_releases_the_sequence_transaction_before_generating_the_docx(): void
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

        $generator = \Mockery::mock(ClearanceCertificateDocxGenerator::class);
        $generator->shouldReceive('generate')
            ->once()
            ->withArgs(function (array $fields): bool {
                $this->assertSame(0, DB::transactionLevel());

                return $fields['clearance_number'] === '2026-0001';
            })
            ->andReturn('DOCX test data');
        $this->app->instance(ClearanceCertificateDocxGenerator::class, $generator);

        $this->actingAs($admin)
            ->post(route('admin.establishments.clearance-certificates.issue', $establishment), [
                'certificate_fee' => '100.00',
            ])
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');

        $this->assertDatabaseHas('clearance_certificates', [
            'establishment_id' => $establishment->id,
            'clearance_number' => '2026-0001',
        ]);
    }

    public function test_it_generates_a_valid_docx_and_escapes_replaced_values(): void
    {
        $docx = app(ClearanceCertificateDocxGenerator::class)->generate([
            'clearance_number' => '2026-0001',
            'establishment_name' => 'Café Sunrise & Bakery',
            'business_type_name' => 'Food & Beverage',
            'proponent' => 'Alex Santos & Family',
            'address' => '123 Main Street, Opol & Misamis Oriental',
            'issued_at' => 'December 9, 2026',
            'issue_day' => '9',
            'issue_month' => 'December',
            'issue_year' => '2026',
            'expires_at' => 'December 31, 2026',
        ]);

        $this->assertStringStartsWith('PK', $docx);

        $temporaryDocx = tempnam(sys_get_temp_dir(), 'clearance-test-');
        $this->assertNotFalse($temporaryDocx);
        file_put_contents($temporaryDocx, $docx);

        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($temporaryDocx));
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        unlink($temporaryDocx);

        $this->assertIsString($xml);
        $this->assertStringContainsString('CAFÉ SUNRISE &amp; BAKERY', $xml);
        $this->assertStringContainsString('FOOD &amp; BEVERAGE', $xml);
        $this->assertStringNotContainsString('${establishment_name}', $xml);

        $document = new \DOMDocument;
        $this->assertTrue($document->loadXML($xml));
        $xpath = new \DOMXPath($document);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');

        foreach (['CAFÉ SUNRISE & BAKERY', 'FOOD & BEVERAGE'] as $value) {
            $textNode = $xpath->query('//w:t[text()="'.$value.'"]')->item(0);
            $this->assertNotNull($textNode);
            $run = $textNode->parentNode;
            $fontName = $xpath->query('./w:rPr/w:rFonts/@w:ascii', $run)->item(0);
            $fontSize = $xpath->query('./w:rPr/w:sz/@w:val', $run)->item(0);

            $this->assertSame('Times New Roman', $fontName?->nodeValue);
            $this->assertSame('24', $fontSize?->nodeValue);
        }
    }

    public function test_it_does_not_issue_a_clearance_when_required_establishment_details_are_missing(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $establishment = Establishment::create(['name' => 'Name Only Store']);

        $this->actingAs($admin)
            ->post(route('admin.establishments.clearance-certificates.issue', $establishment), [
                'certificate_fee' => '100.00',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['proponent', 'address', 'business_type_name']);

        $this->assertDatabaseCount('clearance_certificates', 0);
        $this->assertDatabaseCount('clearance_certificate_sequences', 0);
    }

    public function test_certificate_fee_is_required_and_must_have_at_most_two_decimal_places(): void
    {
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
        $this->actingAs($admin);
        $route = route('admin.establishments.clearance-certificates.issue', $establishment);

        $this->postJson($route)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('certificate_fee');
        $this->postJson($route, ['certificate_fee' => '125.999'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('certificate_fee');
        $this->postJson($route, ['certificate_fee' => '-1'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('certificate_fee');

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
        $sampleResponse = $this->actingAs($admin)
            ->get(route('admin.clearance-template.sample'))
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')
            ->assertHeader('content-disposition', 'attachment; filename="clearance-template-sample.docx"');
        $this->assertStringStartsWith('PK', $sampleResponse->getContent());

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
            ->post(route('admin.establishments.clearance-certificates.issue', $establishment), [
                'certificate_fee' => '100.00',
            ])
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');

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
