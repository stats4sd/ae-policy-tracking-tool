<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Marks the priority actions that an import created when its mapping was confirmed (spec 6.3 and 9), so that
     * rolling the import back can find them. Actions that an import only renamed or removed are restored from the
     * snapshot stored on the import, not through this column.
     */
    public function up(): void
    {
        Schema::table('priority_actions', function (Blueprint $table) {
            $table->foreignId('import_id')->nullable()->after('default_priority_action_id')
                ->constrained('imports')->nullOnDelete()->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::table('priority_actions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('import_id');
        });
    }
};
