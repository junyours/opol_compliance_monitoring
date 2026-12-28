<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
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

            $table->index(['renewal_case_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('renewal_requirements');
        Schema::dropIfExists('renewal_cases');
    }
};
