<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Class sections are created by an administrator. Students pick one when they
 * register (stored in users.section as the section name) and teachers are
 * assigned any number of them, which is what scopes their student list.
 *
 * `name` is globally unique so a plain string match back to users.section can
 * never be ambiguous between two grades.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sections', function (Blueprint $table) {
            $table->id();
            $table->string('grade_level', 30);
            $table->string('name', 30)->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sections');
    }
};
