<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clearance_certificates', function (Blueprint $table) {
            $table->decimal('certificate_fee', 10, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('clearance_certificates', function (Blueprint $table) {
            $table->dropColumn('certificate_fee');
        });
    }
};
