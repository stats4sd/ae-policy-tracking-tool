<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Each assessment has its own priority actions, copied from the defaults, with the search terms, themes and
     * summary statements that belong to them.
     */
    public function up(): void
    {
        Schema::create('priority_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_id')->constrained()->cascadeOnDelete()->cascadeOnUpdate();
            $table->foreignId('recommendation_id')->constrained()->cascadeOnDelete()->cascadeOnUpdate();
            $table->foreignId('default_priority_action_id')->nullable()->constrained()->nullOnDelete()->cascadeOnUpdate();
            $table->string('code', 20);
            $table->unsignedSmallInteger('number');
            $table->string('name', 400);
            $table->string('short_name');
            $table->string('code_and_name', 500)->virtualAs("(CONCAT(code, ' - ', name))")->nullable();
            $table->string('code_and_short_name', 300)->virtualAs("(CONCAT(code, ' - ', short_name))")->nullable();
            $table->timestamps();

            $table->unique(['assessment_id', 'code']);
            $table->index(['assessment_id', 'recommendation_id', 'number']);
        });

        Schema::create('search_terms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_id')->constrained()->cascadeOnDelete()->cascadeOnUpdate();
            $table->foreignId('priority_action_id')->constrained()->cascadeOnDelete()->cascadeOnUpdate();
            $table->string('phrase');
            $table->timestamps();
        });

        Schema::create('themes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_id')->constrained()->cascadeOnDelete()->cascadeOnUpdate();
            $table->foreignId('priority_action_id')->constrained()->cascadeOnDelete()->cascadeOnUpdate();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('statements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_id')->constrained()->cascadeOnDelete()->cascadeOnUpdate();
            $table->foreignId('priority_action_id')->constrained()->cascadeOnDelete()->cascadeOnUpdate();
            $table->foreignId('theme_id')->nullable()->constrained()->nullOnDelete()->cascadeOnUpdate();
            $table->text('name');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('statements');
        Schema::dropIfExists('themes');
        Schema::dropIfExists('search_terms');
        Schema::dropIfExists('priority_actions');
    }
};
