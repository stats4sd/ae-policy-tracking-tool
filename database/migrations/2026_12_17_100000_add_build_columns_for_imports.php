<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the build stage of an import needs (spec 6.4, 6.6, 9): extracts and policy documents that remember which import
 * made them, so a roll back can find them, and the anchor and error that the build keeps in staging.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('extracts', function (Blueprint $table) {
            // One extract per staged quotation: a retried build cannot create it twice.
            $table->foreignId('import_quotation_id')->nullable()->unique()->after('theme_id')
                ->constrained('import_quotations')->nullOnDelete()->cascadeOnUpdate();
        });

        Schema::table('policy_documents', function (Blueprint $table) {
            $table->foreignId('import_id')->nullable()->after('document_type_id')
                ->constrained('imports')->nullOnDelete()->cascadeOnUpdate();
        });

        Schema::table('import_documents', function (Blueprint $table) {
            $table->text('build_error')->nullable()->after('build_status');
        });

        Schema::table('import_quotations', function (Blueprint $table) {
            // Where anchoring placed the quotation, kept so a quotation that waits for review can become an extract later.
            $table->unsignedInteger('anchor_start_offset')->nullable()->after('anchor_tier');
            $table->unsignedInteger('anchor_end_offset')->nullable()->after('anchor_start_offset');
        });
    }

    public function down(): void
    {
        Schema::table('import_quotations', function (Blueprint $table) {
            $table->dropColumn('anchor_end_offset');
        });
        Schema::table('import_quotations', function (Blueprint $table) {
            $table->dropColumn('anchor_start_offset');
        });
        Schema::table('import_documents', function (Blueprint $table) {
            $table->dropColumn('build_error');
        });
        Schema::table('policy_documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('import_id');
        });
        Schema::table('extracts', function (Blueprint $table) {
            $table->dropUnique(['import_quotation_id']);
        });
        Schema::table('extracts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('import_quotation_id');
        });
    }
};
