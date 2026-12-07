<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('document_types', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::table('policy_documents', function (Blueprint $table) {
            $table->foreignId('document_type_id')->nullable()->after('language_id')
                ->constrained('document_types')->nullOnDelete()->cascadeOnUpdate();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('policy_documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('document_type_id');
        });

        Schema::dropIfExists('document_types');
    }
};
