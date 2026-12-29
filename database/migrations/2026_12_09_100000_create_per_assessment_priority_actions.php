<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gives every assessment its own priority actions.
 *
 * - `default_priority_actions` is the default list. Each new assessment gets a copy of it (Assessment::copyDefaultPriorityActions).
 * - `priority_actions` is rebuilt as the per-assessment table, with an integer id instead of the code.
 *
 * Existing data is not converted: run it with migrate:fresh --seed.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Remove the old priority actions, which used the code as their id
        Schema::table('default_search_terms', function (Blueprint $table) {
            $table->dropConstrainedForeignId('priority_action_id');
        });

        Schema::table('extract_priority_action', function (Blueprint $table) {
            $table->dropForeign(['priority_action_id']);
        });

        Schema::drop('priority_actions');

        // Create the default list and the per-assessment list
        Schema::create('default_priority_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recommendation_id')->constrained()->cascadeOnDelete()->cascadeOnUpdate();
            $table->string('code', 20)->unique();
            $table->unsignedSmallInteger('number');
            $table->string('name', 400);
            $table->string('short_name');
            $table->string('code_and_name', 500)->virtualAs("(CONCAT(code, ' - ', name))")->nullable();
            $table->string('code_and_short_name', 300)->virtualAs("(CONCAT(code, ' - ', short_name))")->nullable();
            $table->timestamps();
        });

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

        // Point the related tables at the new integer ids
        Schema::table('default_search_terms', function (Blueprint $table) {
            $table->foreignId('default_priority_action_id')->after('id')->constrained()->cascadeOnDelete()->cascadeOnUpdate();
        });

        Schema::table('search_terms', function (Blueprint $table) {
            $table->foreignId('priority_action_id')->change()->constrained()->cascadeOnDelete()->cascadeOnUpdate();
        });

        Schema::table('themes', function (Blueprint $table) {
            $table->foreignId('priority_action_id')->change()->constrained()->cascadeOnDelete()->cascadeOnUpdate();
        });

        Schema::table('statements', function (Blueprint $table) {
            $table->foreignId('priority_action_id')->change()->constrained()->cascadeOnDelete()->cascadeOnUpdate();
        });

        Schema::table('extract_priority_action', function (Blueprint $table) {
            $table->foreignId('priority_action_id')->change()->constrained()->cascadeOnDelete()->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('This migration cannot be reversed. Use migrate:fresh instead.');
    }
};
