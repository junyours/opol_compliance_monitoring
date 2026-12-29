<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clearance_certificates', function (Blueprint $table) {
            $table->string('document_path')->nullable();
        });

        DB::table('clearance_certificates')->update([
            'document_path' => DB::raw('pdf_path'),
        ]);
    }

    public function down(): void
    {
        Schema::table('clearance_certificates', function (Blueprint $table) {
            $table->dropColumn('document_path');
        });
    }
};
