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
     * The highlight colour is derived from `verified`, see `ExtractResource`.
     */
    public function up(): void
    {
        Schema::table('extracts', function (Blueprint $table) {
            $table->dropColumn('color');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('extracts', function (Blueprint $table) {
            $table->string('color')->default('lightblue')->after('end_offset');
        });

        DB::table('extracts')->where('verified', true)->update(['color' => 'yellow']);
    }
};
