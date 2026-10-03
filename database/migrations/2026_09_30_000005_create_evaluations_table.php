<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('evaluations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('instructions')->nullable();
            $table->unsignedInteger('passing_score')->default(60);
            $table->string('status', 20)->default('draft');
            $table->timestamps();

            $table->index(['topic_id', 'status']);
        });

        Schema::create('evaluation_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evaluation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('order')->default(0);
            $table->unsignedInteger('points')->default(1);
            $table->timestamps();

            $table->unique(['evaluation_id', 'question_id']);
            $table->index(['evaluation_id', 'order']);
        });

        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $table->string('type', 40)->default('number_match');
            $table->string('title');
            $table->text('instructions')->nullable();
            $table->json('configuration')->nullable();
            $table->unsignedInteger('points')->default(0);
            $table->unsignedInteger('order')->default(0);
            $table->string('status', 20)->default('draft');
            $table->timestamps();

            $table->index(['topic_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activities');
        Schema::dropIfExists('evaluation_questions');
        Schema::dropIfExists('evaluations');
    }
};
