<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Assessments are the teams of the team management package: members are in assessment_user, and
     * users.latest_team_id (the column name the package writes) is the assessment a user last opened.
     */
    public function up(): void
    {
        Schema::create('assessments', function (Blueprint $table) {
            $table->id();
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->string('status', 400);
            $table->year('year')->nullable();
            $table->foreignId('jurisdiction_id')->nullable()->constrained()->nullOnDelete()->cascadeOnUpdate();
            $table->string('language_id');
            $table->timestamp('finalised_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('language_id')->references('id')->on('languages')->restrictOnDelete()->cascadeOnUpdate();
        });

        Schema::create('assessment_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_id')->constrained()->cascadeOnDelete()->cascadeOnUpdate();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete()->cascadeOnUpdate();
            $table->boolean('is_admin')->default(false);
            $table->timestamps();
        });

        Schema::create('invites', function (Blueprint $table) {
            $table->id();
            $table->string('email');
            $table->foreignId('assessment_id')->nullable()->constrained()->cascadeOnDelete()->cascadeOnUpdate();
            $table->foreignId('role_id')->nullable()->constrained()->cascadeOnDelete()->cascadeOnUpdate();
            $table->foreignId('inviter_id')->constrained('users')->cascadeOnDelete()->cascadeOnUpdate();
            $table->string('token');
            $table->tinyInteger('is_confirmed')->default(0);
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('latest_team_id')->nullable()->constrained('assessments')->nullOnDelete()->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('latest_team_id');
        });

        Schema::dropIfExists('invites');
        Schema::dropIfExists('assessment_user');
        Schema::dropIfExists('assessments');
    }
};
