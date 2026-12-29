<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * `page_number` + `start_offset` locate the start of an extract, `end_page_number` + `end_offset`
     * locate its end. A null `end_page_number` means the extract ends on `page_number`.
     */
    public function up(): void
    {
        Schema::table('extracts', function (Blueprint $table) {
            $table->unsignedInteger('end_page_number')->nullable()->after('page_number');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('extracts', function (Blueprint $table) {
            $table->dropColumn('end_page_number');
        });
    }
};
