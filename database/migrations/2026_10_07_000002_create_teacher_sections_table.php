<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A teacher may handle any number of sections; a section may be handled by
 * more than one teacher. Administrators do the assigning.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teacher_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('section_id')->constrained('sections')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['teacher_id', 'section_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_sections');
    }
};
