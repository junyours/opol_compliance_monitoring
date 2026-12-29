<?php

namespace Tests\Feature;

use App\Http\Middleware\ShareNotificationsMiddleware;
use App\Models\BusinessType;
use App\Models\Establishment;
use App\Models\RenewalCase;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RenewalMonitoringTest extends TestCase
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
        Schema::dropIfExists('renewal_requirements');
        Schema::dropIfExists('renewal_cases');
        Schema::dropIfExists('clearance_certificates');
        Schema::dropIfExists('establishments');
        Schema::dropIfExists('business_types');
        Schema::dropIfExists('users');

        parent::tearDown();
    }

    public function test_admin_can_add_multiple_requirements_and_track_their_statuses(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create(['role' => 'admin']);
        $businessType = BusinessType::create([
            'name' => 'Restaurant',
            'is_active' => true,
        ]);
        $establishment = Establishment::create([
            'name' => 'Sunrise Cafe',
            'address' => '1 Main Street',
            'type_of_business_id' => $businessType->id,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.renewal-cases.store'), [
                'establishment_id' => $establishment->id,
                'year' => 2026,
            ])
            ->assertRedirect();

        $renewalCase = RenewalCase::firstOrFail();
        $showUrl = route('admin.renewal-cases.show', $renewalCase);

        $this->from($showUrl)
            ->post(route('admin.renewal-cases.requirements.store', $renewalCase), [
                'requirements' => [
                    ['type' => 'ECC', 'status' => 'in_progress'],
                    ['type' => 'CNC', 'status' => 'not_started'],
                ],
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('renewal_requirements', [
            'renewal_case_id' => $renewalCase->id,
            'type' => 'ECC',
            'status' => 'in_progress',
            'updated_by' => $admin->id,
        ]);
        $this->assertDatabaseHas('renewal_requirements', [
            'renewal_case_id' => $renewalCase->id,
            'type' => 'CNC',
            'status' => 'not_started',
        ]);

        $requirement = $renewalCase->requirements()->where('type', 'ECC')->firstOrFail();

        $this->put(route('admin.renewal-requirements.update', $requirement), [
            'status' => 'in_progress',
            'due_at' => '2026-12-31',
            'notes' => 'Application is being processed.',
            'document' => UploadedFile::fake()->create('ecc.pdf', 100, 'application/pdf'),
        ])->assertRedirect();

        $requirement->refresh();
        Storage::disk('local')->assertExists($requirement->document_path);

        $this->from($showUrl)
            ->post(route('admin.renewal-cases.requirements.store', $renewalCase), [
                'requirements' => [
                    ['type' => 'ECC', 'status' => 'not_started'],
                ],
            ])
            ->assertSessionHasErrors('requirements');

        $this->get(route('admin.renewal-monitoring.index', ['year' => 2026]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/RenewalMonitoring')
                ->where('summary.in_progress', 1)
                ->where('summary.requirements_ongoing', 1)
                ->where('businessTypes.0.establishments.0.renewal_status', 'In progress')
                ->where('businessTypes.0.establishments.0.requirements.0.status', 'in_progress'));

        $this->put(route('admin.renewal-requirements.update', $requirement), [
            'status' => 'approved',
            'due_at' => '2026-12-31',
            'notes' => 'Approved by the reviewing office.',
        ])->assertRedirect();

        $this->assertDatabaseHas('renewal_requirements', [
            'id' => $requirement->id,
            'status' => 'approved',
            'notes' => 'Approved by the reviewing office.',
            'updated_by' => $admin->id,
        ]);

        $cncRequirement = $renewalCase->requirements()->where('type', 'CNC')->firstOrFail();
        $this->put(route('admin.renewal-requirements.update', $cncRequirement), [
            'status' => 'approved',
        ])->assertRedirect();

        $this->get(route('admin.renewal-monitoring.index', ['year' => 2026]))
            ->assertInertia(fn ($page) => $page
                ->where('summary.in_progress', 0)
                ->where('summary.requirements_ongoing', 0)
                ->where('summary.ready_to_issue', 1));

        $this->get(route('admin.renewal-requirements.document', $requirement))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_new_renewal_year_carries_forward_the_latest_requirement_list_and_statuses(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $establishment = Establishment::create(['name' => 'Sunrise Cafe']);

        $olderCase = RenewalCase::create([
            'establishment_id' => $establishment->id,
            'renewal_year' => 2025,
            'created_by' => $admin->id,
        ]);
        $olderCase->requirements()->create([
            'type' => 'CNC',
            'status' => 'approved',
            'updated_by' => $admin->id,
        ]);

        $latestCase = RenewalCase::create([
            'establishment_id' => $establishment->id,
            'renewal_year' => 2026,
            'created_by' => $admin->id,
        ]);
        $latestCase->requirements()->create([
            'type' => 'ECC',
            'status' => 'approved',
            'due_at' => '2026-10-01',
            'notes' => 'Prior-year note',
            'document_path' => 'renewal-requirements/old/ecc.pdf',
            'document_name' => 'ecc.pdf',
            'updated_by' => $admin->id,
        ]);
        $latestCase->requirements()->create([
            'type' => 'other',
            'name' => 'Site plan',
            'status' => 'in_progress',
            'updated_by' => $admin->id,
        ]);

        $existingNewYearCase = RenewalCase::create([
            'establishment_id' => $establishment->id,
            'renewal_year' => 2027,
            'created_by' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.renewal-monitoring.index', ['year' => 2027]))
            ->assertInertia(fn ($page) => $page
                ->where('businessTypes.0.establishments.0.renewal_case_id', $existingNewYearCase->id)
                ->where('businessTypes.0.establishments.0.requirements.0.type', 'ECC')
                ->where('businessTypes.0.establishments.0.requirements.0.status', 'approved')
                ->where('businessTypes.0.establishments.0.requirements.1.name', 'Site plan'));

        $this->actingAs($admin)
            ->post(route('admin.renewal-cases.store'), [
                'establishment_id' => $establishment->id,
                'year' => 2027,
            ])
            ->assertRedirect();

        $newCase = RenewalCase::where('renewal_year', 2027)->firstOrFail();
        $this->assertSame(
            [
                ['type' => 'ECC', 'name' => null, 'status' => 'approved'],
                ['type' => 'other', 'name' => 'Site plan', 'status' => 'in_progress'],
            ],
            $newCase->requirements()
                ->orderBy('id')
                ->get(['type', 'name', 'status'])
                ->map(fn ($requirement) => $requirement->only(['type', 'name', 'status']))
                ->all()
        );
        $this->assertDatabaseHas('renewal_requirements', [
            'renewal_case_id' => $newCase->id,
            'due_at' => null,
            'notes' => null,
            'document_path' => null,
            'document_name' => null,
        ]);

        $this->post(route('admin.renewal-cases.store'), [
            'establishment_id' => $establishment->id,
            'year' => 2027,
        ])->assertRedirect();

        $this->assertSame(2, $newCase->requirements()->count());
        $this->assertSame('approved', $latestCase->requirements()->firstOrFail()->status);
    }
}
