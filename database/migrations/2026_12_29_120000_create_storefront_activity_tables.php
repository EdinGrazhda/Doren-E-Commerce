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
        Schema::create('storefront_visits', function (Blueprint $table) {
            $table->id();
            $table->date('visited_on');
            $table->char('visitor_hash', 64);
            $table->string('path', 191);
            $table->string('source', 100)->nullable();
            $table->unsignedInteger('views')->default(1);
            $table->timestamp('last_seen_at')->nullable()->index();

            $table->unique(['visited_on', 'visitor_hash', 'path']);
        });

        Schema::create('crawler_visits', function (Blueprint $table) {
            $table->id();
            $table->date('visited_on');
            $table->string('crawler', 50);
            $table->string('path', 191);
            $table->unsignedInteger('hits')->default(1);
            $table->timestamp('last_seen_at')->nullable();

            $table->unique(['visited_on', 'crawler', 'path']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('crawler_visits');
        Schema::dropIfExists('storefront_visits');
    }
};
