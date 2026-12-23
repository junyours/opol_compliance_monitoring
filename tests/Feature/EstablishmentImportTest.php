<?php

namespace Tests\Feature;

use App\Models\BusinessType;
use App\Models\Establishment;
use App\Models\User;
use App\Http\Middleware\ShareNotificationsMiddleware;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class EstablishmentImportTest extends TestCase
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
    }

    public function test_it_maps_case_insensitive_business_type_names_and_imports_distinct_establishments(): void
    {
        $businessType = BusinessType::create([
            'name' => 'Restaurant',
            'is_active' => true,
        ]);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $file = $this->spreadsheetUpload([
            ['Name', 'Type of Business'],
            ['Sunrise Cafe', 'restaurant'],
            ['Seaside Grill', 'RESTAURANT'],
        ]);

        $this->postJson(route('admin.establishments.import.preview'), ['file' => $file])
            ->assertOk()
            ->assertJsonPath('valid_count', 2)
            ->assertJsonPath('invalid_count', 0)
            ->assertJsonPath('preview_rows.0.business_type', 'Restaurant');

        $this->postJson(route('admin.establishments.import'), ['file' => $file])
            ->assertOk()
            ->assertJsonPath('imported_count', 2);

        $this->assertDatabaseHas('establishments', [
            'name' => 'SUNRISE CAFE',
            'type_of_business_id' => $businessType->id,
        ]);
        $this->assertDatabaseHas('establishments', [
            'name' => 'SEASIDE GRILL',
            'type_of_business_id' => $businessType->id,
        ]);
    }

    public function test_it_uppercases_imported_text_fields_and_keeps_status_values_compatible(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $file = $this->spreadsheetUpload([
            ['Name', 'Proponent', 'Address', 'Contact Number', 'Email', 'Barangay', 'Status'],
            ['Sunrise Cafe', 'Jane Doe', 'Main Street', '01234567890', 'owner@example.com', 'Awang', 'Active'],
        ]);

        $this->postJson(route('admin.establishments.import.preview'), ['file' => $file])
            ->assertOk()
            ->assertJsonPath('preview_rows.0.name', 'SUNRISE CAFE')
            ->assertJsonPath('valid_count', 1);

        $this->postJson(route('admin.establishments.import'), ['file' => $file])
            ->assertOk()
            ->assertJsonPath('imported_count', 1);

        $this->assertDatabaseHas('establishments', [
            'name' => 'SUNRISE CAFE',
            'proponent' => 'JANE DOE',
            'address' => 'MAIN STREET',
            'contact_number' => '01234567890',
            'email' => 'OWNER@EXAMPLE.COM',
            'Barangay' => 'AWANG',
            'status' => 'active',
        ]);
    }

    public function test_it_uppercases_text_fields_when_manually_creating_an_establishment(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $this->post(route('admin.establishments.store'), [
            'name' => 'Sunrise Cafe',
            'proponent' => 'Jane Doe',
            'address' => 'Main Street',
            'email' => 'owner@example.com',
            'Barangay' => 'Awang',
            'contact_number' => '01234567890',
            'status' => 'active',
        ])->assertRedirect();

        $this->assertDatabaseHas('establishments', [
            'name' => 'SUNRISE CAFE',
            'proponent' => 'JANE DOE',
            'address' => 'MAIN STREET',
            'email' => 'OWNER@EXAMPLE.COM',
            'Barangay' => 'AWANG',
            'contact_number' => '01234567890',
            'status' => 'active',
        ]);
    }

    public function test_it_rejects_unknown_business_types_without_importing_any_rows(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $file = $this->spreadsheetUpload([
            ['Name', 'Type of Business'],
            ['Sunrise Cafe', 'Unknown Category'],
        ]);

        $this->postJson(route('admin.establishments.import'), ['file' => $file])
            ->assertUnprocessable()
            ->assertJsonPath('invalid_count', 1)
            ->assertJsonPath('errors.0.field', 'business_type_name');

        $this->assertDatabaseCount('establishments', 0);
    }

    public function test_it_imports_establishments_when_only_name_is_provided(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $file = $this->spreadsheetUpload([
            ['Name', 'Type of Business', 'Proponent', 'Address', 'Contact Number', 'Email'],
            ['Name Only Store', null, null, null, null, null],
        ]);

        $this->postJson(route('admin.establishments.import.preview'), ['file' => $file])
            ->assertOk()
            ->assertJsonPath('valid_count', 1)
            ->assertJsonPath('invalid_count', 0);

        $this->postJson(route('admin.establishments.import'), ['file' => $file])
            ->assertOk()
            ->assertJsonPath('imported_count', 1);

        $this->assertDatabaseHas('establishments', [
            'name' => 'NAME ONLY STORE',
            'type_of_business_id' => null,
            'proponent' => null,
            'email' => null,
        ]);
    }

    public function test_it_ignores_barangay_only_rows_during_import(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $file = $this->spreadsheetUpload([
            ['Name', 'Proponent', 'Address', 'Type of Business', 'Barangay'],
            ['Sunrise Cafe', null, 'Main Street', null, 'AWANG'],
            [null, null, null, null, null],
        ], [
            'E3' => ['formula' => '=LET(a,UPPER("Luyong Bonbon"),a)', 'result' => 'LUYONG BONBON'],
        ]);

        $this->postJson(route('admin.establishments.import.preview'), ['file' => $file])
            ->assertOk()
            ->assertJsonPath('total_rows', 1)
            ->assertJsonPath('valid_count', 1)
            ->assertJsonPath('invalid_count', 0);

        $this->postJson(route('admin.establishments.import'), ['file' => $file])
            ->assertOk()
            ->assertJsonPath('imported_count', 1);

        $this->assertDatabaseCount('establishments', 1);
        $this->assertDatabaseHas('establishments', [
            'name' => 'SUNRISE CAFE',
            'Barangay' => 'AWANG',
        ]);
        $this->assertDatabaseMissing('establishments', [
            'name' => null,
            'Barangay' => 'LUYONG BONBON',
        ]);
    }

    public function test_it_imports_the_saved_result_of_a_long_barangay_formula(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $formula = <<<'FORMULA'
=LET(a,UPPER(B2),IFS(
ISNUMBER(SEARCH("LUYONG BONBON",a)),"LUYONG BONBON",
ISNUMBER(SEARCH("LUYONGBONBON",a)),"LUYONG BONBON",
ISNUMBER(SEARCH("BAGOCBOC",a)),"BAGOCBOC",
ISNUMBER(SEARCH("CAUYUNAN",a)),"CAUYUNAN",
ISNUMBER(SEARCH("CAUYONAN",a)),"CAUYUNAN",
ISNUMBER(SEARCH("LIMUNDA",a)),"LIMUNDA",
ISNUMBER(SEARCH("LIMONDA",a)),"LIMUNDA",
ISNUMBER(SEARCH("MALANANG",a)),"MALANANG",
ISNUMBER(SEARCH("NANGCAON",a)),"NANGCAON",
ISNUMBER(SEARCH("NANGKAON",a)),"NANGCAON",
ISNUMBER(SEARCH("POBLACION",a)),"POBLACION",
ISNUMBER(SEARCH("AWANG",a)),"AWANG",
ISNUMBER(SEARCH("BARRA",a)),"BARRA",
ISNUMBER(SEARCH("BONBON",a)),"BONBON",
ISNUMBER(SEARCH("IGPIT",a)),"IGPIT",
ISNUMBER(SEARCH("PATAG",a)),"PATAG",
ISNUMBER(SEARCH("TABOC",a)),"TABOC",
ISNUMBER(SEARCH("TINGALAN",a)),"TINGALAN",
TRUE,"CHECK ADDRESS"))
FORMULA;
        $file = $this->spreadsheetUpload([
            ['Name', 'Address', 'Barangay'],
            ['Formula Cafe', 'Luyong Bonbon', null],
        ], [
            'C2' => ['formula' => $formula, 'result' => 'LUYONG BONBON'],
        ]);

        $this->postJson(route('admin.establishments.import.preview'), ['file' => $file])
            ->assertOk()
            ->assertJsonPath('valid_count', 1)
            ->assertJsonPath('invalid_count', 0)
            ->assertJsonPath('preview_rows.0.Barangay', 'LUYONG BONBON');

        $this->postJson(route('admin.establishments.import'), ['file' => $file])
            ->assertOk()
            ->assertJsonPath('imported_count', 1);

        $this->assertDatabaseHas('establishments', [
            'name' => 'FORMULA CAFE',
            'Barangay' => 'LUYONG BONBON',
        ]);
    }

    public function test_it_reports_formula_cells_without_a_saved_result(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $file = $this->spreadsheetUpload([
            ['Name', 'Address', 'Barangay'],
            ['Formula Cafe', 'Luyong Bonbon', null],
        ], [
            'C2' => ['formula' => '=LET(a,UPPER(B2),IFS(TRUE,"LUYONG BONBON"))'],
        ]);

        $this->postJson(route('admin.establishments.import.preview'), ['file' => $file])
            ->assertOk()
            ->assertJsonPath('invalid_count', 1)
            ->assertJsonPath('errors.0.row', 2)
            ->assertJsonPath('errors.0.field', 'Barangay')
            ->assertJsonPath('errors.0.message', 'This formula has no saved result. Recalculate and save the workbook in Excel, or paste its result as a value, then upload again.');
    }

    public function test_it_rejects_a_formula_result_longer_than_255_characters(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $file = $this->spreadsheetUpload([
            ['Name', 'Barangay'],
            ['Long Barangay Cafe', null],
        ], [
            'B2' => ['formula' => '=REPT("A",256)', 'result' => str_repeat('A', 256)],
        ]);

        $this->postJson(route('admin.establishments.import.preview'), ['file' => $file])
            ->assertOk()
            ->assertJsonPath('invalid_count', 1)
            ->assertJsonPath('errors.0.row', 2)
            ->assertJsonPath('errors.0.field', 'Barangay')
            ->assertJsonPath('errors.0.message', 'The barangay field must not be greater than 255 characters.');
    }


    public function test_it_imports_a_name_and_business_type_pair_only_once(): void
    {
        $businessType = BusinessType::create(['name' => 'Restaurant', 'is_active' => true]);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $file = $this->spreadsheetUpload([
            ['Name', 'Type of Business', 'Address'],
            ['Same Cafe', 'restaurant', 'First address'],
            ['Same Cafe', 'RESTAURANT', 'Second address'],
        ]);

        $this->postJson(route('admin.establishments.import.preview'), ['file' => $file])
            ->assertOk()
            ->assertJsonPath('valid_count', 1)
            ->assertJsonPath('duplicate_count', 1)
            ->assertJsonPath('existing_duplicate_count', 0)
            ->assertJsonPath('invalid_count', 0);

        $this->postJson(route('admin.establishments.import'), ['file' => $file])
            ->assertOk()
            ->assertJsonPath('imported_count', 1);

        $this->assertDatabaseCount('establishments', 1);
        $this->assertDatabaseHas('establishments', [
            'name' => 'SAME CAFE',
            'type_of_business_id' => $businessType->id,
            'address' => 'FIRST ADDRESS',
        ]);
    }

    public function test_it_skips_a_name_and_business_type_pair_already_in_the_database(): void
    {
        $businessType = BusinessType::create(['name' => 'Restaurant', 'is_active' => true]);
        Establishment::create([
            'name' => 'Existing Cafe',
            'type_of_business_id' => $businessType->id,
            'status' => 'active',
        ]);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $file = $this->spreadsheetUpload([
            ['Name', 'Type of Business'],
            ['Existing Cafe', 'RESTAURANT'],
            ['New Cafe', 'Restaurant'],
        ]);

        $this->postJson(route('admin.establishments.import.preview'), ['file' => $file])
            ->assertOk()
            ->assertJsonPath('valid_count', 1)
            ->assertJsonPath('existing_duplicate_count', 1)
            ->assertJsonPath('invalid_count', 0);

        $this->postJson(route('admin.establishments.import'), ['file' => $file])
            ->assertOk()
            ->assertJsonPath('imported_count', 1);

        $this->assertDatabaseCount('establishments', 2);
    }

    private function spreadsheetUpload(array $rows, array $formulas = []): UploadedFile
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray($rows, null, 'A1');
        foreach ($formulas as $coordinate => $formulaData) {
            $cell = $sheet->getCell($coordinate);
            $cell->setValue($formulaData['formula']);
            if (array_key_exists('result', $formulaData)) {
                $cell->setCalculatedValue($formulaData['result'], false);
            }
        }
        $temporaryPath = tempnam(sys_get_temp_dir(), 'establishment-import-');
        $path = $temporaryPath . '.xlsx';
        unlink($temporaryPath);

        (new Xlsx($spreadsheet))->save($path);
        $content = file_get_contents($path);
        unlink($path);
        $spreadsheet->disconnectWorksheets();

        return UploadedFile::fake()->createWithContent('establishments.xlsx', $content);
    }
}
