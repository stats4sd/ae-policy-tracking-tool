<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The recommended actions an assessment team writes for its summary: concrete next steps for national policy,
     * each tied to the kind of opening it uses and, where it applies, to a priority action and a policy document.
     */
    public function up(): void
    {
        Schema::create('recommended_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_id')->constrained()->cascadeOnDelete()->cascadeOnUpdate();
            $table->string('opening_type');
            $table->string('title');
            $table->text('description')->nullable();
            $table->foreignId('priority_action_id')->nullable()->constrained()->nullOnDelete()->cascadeOnUpdate();
            $table->foreignId('policy_document_id')->nullable()->constrained()->nullOnDelete()->cascadeOnUpdate();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recommended_actions');
    }
};
