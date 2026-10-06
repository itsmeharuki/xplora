<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('videos', function (Blueprint $table) {
            // 'manual' when a teacher pasted the URL, 'auto' when discovered.
            $table->string('source', 20)->default('manual');
            $table->string('external_id')->nullable();
            $table->string('thumbnail_url')->nullable();
            $table->string('author')->nullable();
            $table->timestamp('fetched_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('videos', function (Blueprint $table) {
            $table->dropColumn(['source', 'external_id', 'thumbnail_url', 'author', 'fetched_at']);
        });
    }
};
