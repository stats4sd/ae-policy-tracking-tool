<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The lists that every assessment shares: languages, places, the framework of principles and recommendations,
     * scores, document types and the default priority actions with their search terms.
     */
    public function up(): void
    {
        Schema::create('languages', function (Blueprint $table) {
            $table->string('id')->primary()->comment('ISO 639-1');
            $table->json('name');
            $table->timestamps();
        });

        Schema::create('countries', function (Blueprint $table) {
            $table->char('id', 3)->primary()->comment('ISO 3166-1 alpha-3');
            $table->string('name', 400);
            $table->char('iso2', 2)->nullable()->comment('ISO 3166-1 alpha-2');
            $table->char('un_code', 3)->nullable()->comment('M49 standard');
            $table->timestamps();
        });

        Schema::create('jurisdictions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('type');
            $table->char('country_id', 3)->nullable();
            $table->timestamps();

            $table->foreign('country_id')->references('id')->on('countries')->nullOnDelete()->cascadeOnUpdate();
        });

        Schema::create('ae_principles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 400);
            $table->timestamps();
        });

        Schema::create('recommendations', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name', 400);
            $table->string('short_title')->nullable();
            $table->text('code_and_short_title')->virtualAs("(CONCAT(code, ' - ', short_title))");
            $table->timestamps();
        });

        Schema::create('ae_principle_recommendation', function (Blueprint $table) {
            $table->foreignId('ae_principle_id')->constrained()->cascadeOnDelete()->cascadeOnUpdate();
            $table->foreignId('recommendation_id')->constrained()->cascadeOnDelete()->cascadeOnUpdate();
        });

        Schema::create('scores', function (Blueprint $table) {
            $table->id();
            $table->string('name', 400);
            $table->integer('score')->nullable();
            $table->string('group')->nullable();
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('document_types', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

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

        Schema::create('default_search_terms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('default_priority_action_id')->constrained()->cascadeOnDelete()->cascadeOnUpdate();
            $table->string('phrase');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('default_search_terms');
        Schema::dropIfExists('default_priority_actions');
        Schema::dropIfExists('document_types');
        Schema::dropIfExists('scores');
        Schema::dropIfExists('ae_principle_recommendation');
        Schema::dropIfExists('recommendations');
        Schema::dropIfExists('ae_principles');
        Schema::dropIfExists('jurisdictions');
        Schema::dropIfExists('countries');
        Schema::dropIfExists('languages');
    }
};
