<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The staging tables of a project import: the uploaded file, what was read from it (documents, pages, codes,
     * quotations), the mapping choices remembered between imports, and the links from built records back to it.
     */
    public function up(): void
    {
        Schema::create('imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_id')->constrained()->cascadeOnDelete()->cascadeOnUpdate();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete()->cascadeOnUpdate();
            $table->string('status', 32)->default('uploaded');
            $table->string('source_format', 32);
            $table->string('original_filename', 500);
            $table->text('stored_path');
            $table->string('source_project_id', 100)->nullable();
            $table->char('content_hash', 64)->nullable();
            $table->string('source_version', 100)->nullable();
            $table->json('report')->nullable();
            $table->json('priority_action_snapshot')->nullable();
            $table->json('kept_priority_action_ids')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('parse_started_at')->nullable();
            $table->timestamp('parsed_at')->nullable();
            $table->timestamp('mapping_confirmed_at')->nullable();
            $table->timestamp('build_started_at')->nullable();
            $table->timestamp('built_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->timestamp('rolled_back_at')->nullable();
            $table->timestamps();

            $table->index(['assessment_id', 'status']);
            $table->index(['assessment_id', 'source_project_id', 'content_hash'], 'imports_assessment_project_hash_index');
        });

        Schema::create('import_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_id')->constrained()->cascadeOnDelete()->cascadeOnUpdate();
            $table->string('source_ref', 100);
            $table->string('source_guid', 100);
            $table->string('name', 500);
            $table->char('content_hash', 64)->nullable()->index();
            $table->json('group_names')->nullable();
            $table->foreignId('document_type_id')->nullable()->constrained()->nullOnDelete()->cascadeOnUpdate();
            $table->unsignedInteger('page_count')->default(0);
            $table->boolean('include')->default(true);
            $table->foreignId('duplicate_of_id')->nullable()->constrained('import_documents')->nullOnDelete()->cascadeOnUpdate();
            $table->foreignId('policy_document_id')->nullable()->constrained()->nullOnDelete()->cascadeOnUpdate();
            $table->string('build_status', 32)->nullable();
            $table->text('build_error')->nullable();
            $table->text('unsupported_reason')->nullable();
            $table->timestamps();

            $table->unique(['import_id', 'source_ref']);
            $table->unique(['import_id', 'source_guid']);
        });

        Schema::create('import_document_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_document_id')->constrained()->cascadeOnDelete()->cascadeOnUpdate();
            $table->unsignedInteger('page_number');
            $table->mediumText('source_text')->nullable();

            $table->unique(['import_document_id', 'page_number']);
        });

        Schema::create('import_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_id')->constrained()->cascadeOnDelete()->cascadeOnUpdate();
            $table->string('source_guid', 100);
            $table->string('name', 500);
            $table->json('group_names')->nullable();
            $table->text('description')->nullable();
            $table->unsignedInteger('quotation_count')->default(0);
            $table->string('target_type', 32)->default('unmapped');
            $table->string('proposed_code', 20)->nullable();
            $table->string('proposed_short_name')->nullable();
            $table->string('proposed_name', 400)->nullable();
            $table->foreignId('default_priority_action_id')->nullable()->constrained()->nullOnDelete()->cascadeOnUpdate();
            $table->foreignId('merge_into_import_code_id')->nullable()->constrained('import_codes')->nullOnDelete()->cascadeOnUpdate();
            $table->foreignId('priority_action_id')->nullable()->constrained()->nullOnDelete()->cascadeOnUpdate();
            $table->foreignId('score_id')->nullable()->constrained()->nullOnDelete()->cascadeOnUpdate();
            $table->string('match_status', 32)->default('unmapped');
            $table->string('match_reason')->nullable();
            $table->foreignId('confirmed_by_id')->nullable()->constrained('users')->nullOnDelete()->cascadeOnUpdate();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();

            $table->unique(['import_id', 'source_guid']);
        });

        Schema::create('import_quotations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_id')->constrained()->cascadeOnDelete()->cascadeOnUpdate();
            $table->foreignId('import_document_id')->constrained()->cascadeOnDelete()->cascadeOnUpdate();
            $table->string('source_ref', 100);
            $table->string('source_guid', 100);
            $table->unsignedInteger('start_page');
            $table->unsignedInteger('end_page');
            $table->unsignedInteger('start_index')->nullable();
            $table->unsignedInteger('end_index')->nullable();
            $table->json('source_position')->nullable();
            $table->mediumText('text');
            $table->text('comment')->nullable();
            $table->string('source_author')->nullable();
            $table->timestamp('source_created_at')->nullable();
            $table->timestamp('source_modified_at')->nullable();
            $table->string('anchor_tier', 32)->nullable();
            $table->unsignedInteger('anchor_start_offset')->nullable();
            $table->unsignedInteger('anchor_end_offset')->nullable();
            $table->json('flags')->nullable();
            $table->string('status', 32)->default('pending');
            $table->foreignId('extract_id')->nullable()->constrained()->nullOnDelete()->cascadeOnUpdate();
            $table->timestamps();

            $table->unique(['import_id', 'source_guid']);
            $table->unique(['import_id', 'source_ref']);
            $table->index(['import_document_id', 'status']);
        });

        Schema::create('import_code_quotation', function (Blueprint $table) {
            $table->foreignId('import_code_id')->constrained()->cascadeOnDelete()->cascadeOnUpdate();
            $table->foreignId('import_quotation_id')->index()->constrained()->cascadeOnDelete()->cascadeOnUpdate();

            $table->primary(['import_code_id', 'import_quotation_id']);
        });

        Schema::create('import_code_aliases', function (Blueprint $table) {
            $table->id();
            $table->string('normalised_name')->unique();
            $table->string('target_type', 32);
            $table->foreignId('default_priority_action_id')->nullable()->constrained()->nullOnDelete()->cascadeOnUpdate();
            $table->boolean('links_to_default')->default(false);
            $table->string('code', 20)->nullable();
            $table->string('short_name')->nullable();
            $table->string('name', 400)->nullable();
            $table->foreignId('score_id')->nullable()->constrained()->nullOnDelete()->cascadeOnUpdate();
            $table->foreignId('source_import_id')->nullable()->constrained('imports')->nullOnDelete()->cascadeOnUpdate();
            $table->timestamps();
        });

        Schema::create('import_document_group_aliases', function (Blueprint $table) {
            $table->id();
            $table->string('normalised_name')->unique();
            $table->foreignId('document_type_id')->constrained()->cascadeOnDelete()->cascadeOnUpdate();
            $table->foreignId('source_import_id')->nullable()->constrained('imports')->nullOnDelete()->cascadeOnUpdate();
            $table->timestamps();
        });

        // Records built by an import point back at it. These come last because the references run both ways.
        Schema::table('policy_documents', function (Blueprint $table) {
            $table->foreignId('import_id')->nullable()->constrained()->nullOnDelete()->cascadeOnUpdate();
        });

        Schema::table('priority_actions', function (Blueprint $table) {
            $table->foreignId('import_id')->nullable()->constrained()->nullOnDelete()->cascadeOnUpdate();
        });

        Schema::table('extracts', function (Blueprint $table) {
            $table->foreignId('import_quotation_id')->nullable()->unique()->constrained()->nullOnDelete()->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::table('extracts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('import_quotation_id');
        });

        Schema::table('priority_actions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('import_id');
        });

        Schema::table('policy_documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('import_id');
        });

        Schema::dropIfExists('import_document_group_aliases');
        Schema::dropIfExists('import_code_aliases');
        Schema::dropIfExists('import_code_quotation');
        Schema::dropIfExists('import_quotations');
        Schema::dropIfExists('import_codes');
        Schema::dropIfExists('import_document_pages');
        Schema::dropIfExists('import_documents');
        Schema::dropIfExists('imports');
    }
};
