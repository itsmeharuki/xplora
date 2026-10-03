<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('topics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('term_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('slug');
            $table->text('short_description')->nullable();
            $table->text('learning_objective')->nullable();
            $table->unsignedInteger('estimated_minutes')->default(10);
            $table->unsignedInteger('order')->default(0);
            $table->string('status', 20)->default('draft');
            $table->timestamps();

            $table->unique(['term_id', 'slug']);
            $table->index(['term_id', 'status', 'order']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('topics');
    }
};
