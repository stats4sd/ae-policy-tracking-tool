<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Policy documents, the text of their pages, and the extracts taken from them with their links to priority
     * actions (with a score), search terms and summary statements.
     */
    public function up(): void
    {
        Schema::create('policy_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_id')->constrained()->cascadeOnDelete()->cascadeOnUpdate();
            $table->foreignId('document_type_id')->nullable()->constrained()->nullOnDelete()->cascadeOnUpdate();
            $table->string('language_id')->nullable();
            $table->string('name', 400);
            $table->string('short_title');
            $table->year('year')->nullable();
            $table->year('end_year')->nullable();
            $table->string('url')->nullable();
            $table->text('comments')->nullable();
            $table->string('text_direction')->nullable()->default('left_to_right');
            $table->boolean('processing')->default(false);
            $table->timestamps();

            $table->foreign('language_id')->references('id')->on('languages')->nullOnDelete()->cascadeOnUpdate();
        });

        Schema::create('policy_document_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('policy_document_id')->constrained()->cascadeOnDelete()->cascadeOnUpdate();
            $table->unsignedInteger('page_number');
            $table->longText('content')->nullable();
            $table->string('page_type')->default('unknown');
            $table->timestamps();

            $table->unique(['policy_document_id', 'page_number']);
        });

        Schema::create('extracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('policy_document_id')->constrained()->cascadeOnDelete()->cascadeOnUpdate();
            $table->foreignId('theme_id')->nullable()->constrained()->nullOnDelete()->cascadeOnUpdate();
            $table->unsignedInteger('page_number')->nullable();
            $table->unsignedInteger('end_page_number')->nullable();
            $table->integer('start_offset');
            $table->integer('end_offset');
            $table->text('extract')->nullable();
            $table->boolean('automatic')->default(false);
            $table->boolean('verified')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('extract_priority_action', function (Blueprint $table) {
            $table->id();
            $table->foreignId('extract_id')->constrained()->cascadeOnDelete()->cascadeOnUpdate();
            $table->foreignId('priority_action_id')->constrained()->cascadeOnDelete()->cascadeOnUpdate();
            $table->foreignId('score_id')->nullable()->constrained()->nullOnDelete()->cascadeOnUpdate();
            $table->timestamps();

            $table->unique(['extract_id', 'priority_action_id']);
        });

        Schema::create('extract_search_term', function (Blueprint $table) {
            $table->id();
            $table->foreignId('extract_id')->constrained()->cascadeOnDelete()->cascadeOnUpdate();
            $table->foreignId('search_term_id')->constrained()->cascadeOnDelete()->cascadeOnUpdate();
            $table->timestamps();
        });

        Schema::create('extract_statement', function (Blueprint $table) {
            $table->id();
            $table->foreignId('statement_id')->constrained()->cascadeOnDelete()->cascadeOnUpdate();
            $table->foreignId('extract_id')->constrained()->cascadeOnDelete()->cascadeOnUpdate();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('extract_statement');
        Schema::dropIfExists('extract_search_term');
        Schema::dropIfExists('extract_priority_action');
        Schema::dropIfExists('extracts');
        Schema::dropIfExists('policy_document_pages');
        Schema::dropIfExists('policy_documents');
    }
};
