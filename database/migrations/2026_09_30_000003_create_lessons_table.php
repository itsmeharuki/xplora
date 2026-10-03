<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lessons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('introduction')->nullable();
            $table->string('status', 20)->default('draft');
            $table->unsignedInteger('order')->default(0);
            $table->timestamps();

            $table->index(['topic_id', 'status']);
        });

        Schema::create('lesson_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lesson_id')->constrained()->cascadeOnDelete();
            $table->string('title')->nullable();
            $table->longText('body');
            $table->unsignedInteger('order')->default(0);
            $table->timestamps();

            $table->index(['lesson_id', 'order']);
        });

        Schema::create('videos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lesson_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('provider', 30)->default('youtube');
            $table->string('url');
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->unsignedInteger('order')->default(0);
            $table->string('status', 20)->default('draft');
            $table->timestamps();

            $table->index(['lesson_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('videos');
        Schema::dropIfExists('lesson_sections');
        Schema::dropIfExists('lessons');
    }
};
