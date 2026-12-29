<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * - `imports.kept_priority_action_ids`: the assessment's own priority actions that no source code uses but that the
     *   person confirming the mapping chose to keep. Every other unused action is removed on confirmation (spec 6.3).
     * - `import_code_aliases.links_to_default`: tells an alias that says "a new action" (no default link) from an alias
     *   whose default action has been deleted since (spec 11). Both have a null `default_priority_action_id`.
     */
    public function up(): void
    {
        Schema::table('imports', function (Blueprint $table) {
            $table->json('kept_priority_action_ids')->nullable()->after('priority_action_snapshot');
        });

        Schema::table('import_code_aliases', function (Blueprint $table) {
            $table->boolean('links_to_default')->default(false)->after('default_priority_action_id');
        });
    }

    public function down(): void
    {
        Schema::table('import_code_aliases', function (Blueprint $table) {
            $table->dropColumn('links_to_default');
        });

        Schema::table('imports', function (Blueprint $table) {
            $table->dropColumn('kept_priority_action_ids');
        });
    }
};
