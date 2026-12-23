<?php

namespace Tests\Feature;

use App\Http\Middleware\ShareNotificationsMiddleware;
use App\Models\BusinessType;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class BusinessTypeImportTest extends TestCase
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
    }

    public function test_it_extracts_unique_types_from_an_establishments_spreadsheet(): void
    {
        $existingType = BusinessType::create(['name' => 'Restaurant', 'is_active' => true]);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $file = $this->spreadsheetUpload([
            ['Name', 'Type of Business', 'Address'],
            ['Sunrise Cafe', 'restaurant', 'Main Street'],
            ['Seaside Grill', 'RESTAURANT', 'Coastal Road'],
            ['Survey Co', 'LAND SURVEYING SERVICES', 'National Road'],
            ['Survey Group', 'land surveying services', 'National Road'],
        ]);

        $this->postJson(route('admin.business-types.import.preview'), ['file' => $file])
            ->assertOk()
            ->assertJsonPath('new_count', 1)
            ->assertJsonPath('existing_count', 1)
            ->assertJsonPath('duplicate_count', 2)
            ->assertJsonPath('preview_rows.0.name', 'LAND SURVEYING SERVICES');

        $this->postJson(route('admin.business-types.import'), ['file' => $file])
            ->assertOk()
            ->assertJsonPath('imported_count', 1);

        $this->assertDatabaseCount('business_types', 2);
        $this->assertDatabaseHas('business_types', [
            'name' => 'Restaurant',
            'id' => $existingType->id,
        ]);
        $this->assertDatabaseHas('business_types', [
            'name' => 'LAND SURVEYING SERVICES',
            'is_active' => true,
        ]);
    }

    public function test_it_imports_name_template_descriptions_and_inactive_status(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $file = $this->spreadsheetUpload([
            ['Name', 'Description', 'Active'],
            ['Community Market', 'Small neighborhood retail shops', 'No'],
        ]);

        $this->postJson(route('admin.business-types.import'), ['file' => $file])
            ->assertOk()
            ->assertJsonPath('imported_count', 1);

        $this->assertDatabaseHas('business_types', [
            'name' => 'Community Market',
            'description' => 'Small neighborhood retail shops',
            'is_active' => false,
        ]);
    }

    public function test_it_treats_accented_and_unaccented_names_as_the_same_type(): void
    {
        BusinessType::create(['name' => 'CAFÉ OR COFFEE SHOPS', 'is_active' => true]);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $file = $this->spreadsheetUpload([
            ['Type of Business'],
            ['CAFE OR COFFEE SHOPS'],
            ['CAFÉ OR COFFEE SHOPS'],
        ]);

        $this->postJson(route('admin.business-types.import.preview'), ['file' => $file])
            ->assertOk()
            ->assertJsonPath('new_count', 0)
            ->assertJsonPath('existing_count', 1)
            ->assertJsonPath('duplicate_count', 1);

        $this->assertDatabaseCount('business_types', 1);
    }

    private function spreadsheetUpload(array $rows): UploadedFile
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getActiveSheet()->fromArray($rows, null, 'A1');
        $temporaryPath = tempnam(sys_get_temp_dir(), 'business-type-import-');
        $path = $temporaryPath . '.xlsx';
        unlink($temporaryPath);

        (new Xlsx($spreadsheet))->save($path);
        $content = file_get_contents($path);
        unlink($path);
        $spreadsheet->disconnectWorksheets();

        return UploadedFile::fake()->createWithContent('business-types.xlsx', $content);
    }
}
