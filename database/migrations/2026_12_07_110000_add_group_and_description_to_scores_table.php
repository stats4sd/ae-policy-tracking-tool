<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * `group` says which family a score belongs to (alignment, going beyond, perverse incentive,
     * constraint), so aggregation does not depend on the sign or size of `score`.
     * `score` becomes nullable because Constraint has no numeric value.
     *
     * Only the structure changes here. The new scoring scale is loaded by ScoresTableSeeder.
     */
    public function up(): void
    {
        Schema::table('scores', function (Blueprint $table) {
            $table->string('group')->nullable()->after('score');
            $table->text('description')->nullable()->after('group');
            $table->integer('score')->nullable()->change();
        });

        // Best effort for rows from the old scheme: sign of the value.
        DB::table('scores')->where('score', '>', 0)->where('score', '<', 5)->update(['group' => 'alignment']);
        DB::table('scores')->where('score', 5)->update(['group' => 'going_beyond']);
        DB::table('scores')->where('score', '<', 0)->update(['group' => 'perverse_incentive']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('scores', function (Blueprint $table) {
            $table->dropColumn(['group', 'description']);
        });
    }
};
