<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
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
    }

    public function down(): void
    {
        Schema::dropIfExists('clearance_certificates');
        Schema::dropIfExists('clearance_certificate_sequences');
    }
};
