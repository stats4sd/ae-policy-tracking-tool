<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A score belongs to one priority action on one extract, not to the extract as a whole.
 * An extract can be linked to several priority actions, each with its own score, as in Atlas.ti.
 *
 * Existing scores are not copied across: run it with migrate:fresh --seed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('extract_priority_action', function (Blueprint $table) {
            $table->foreignId('score_id')->nullable()->after('priority_action_id')->constrained()->nullOnDelete()->cascadeOnUpdate();
            $table->unique(['extract_id', 'priority_action_id']);
        });

        Schema::table('extracts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('score_id');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('This migration cannot be reversed. Use migrate:fresh instead.');
    }
};
