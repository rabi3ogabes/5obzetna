<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One crawl of a website: its settings and progress.
        Schema::create('crawl_runs', function (Blueprint $table) {
            $table->id();
            $table->string('start_url', 1000);
            $table->string('host');
            $table->string('status', 20)->default('running'); // running | finished | stopped | failed
            $table->unsignedInteger('max_pages');
            $table->unsignedTinyInteger('max_depth');
            $table->json('options')->nullable();              // categories, ai_text, ai_image
            $table->boolean('seeded')->default(false);         // sitemap pages added
            $table->unsignedInteger('pages_visited')->default(0);
            $table->unsignedInteger('titles_found')->default(0);
            $table->string('message', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        // Every link the crawl has found, with how far it is from the start page.
        Schema::create('crawl_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('crawl_run_id')->constrained()->cascadeOnDelete();
            $table->string('url', 1000);
            $table->char('url_hash', 40);
            $table->unsignedTinyInteger('depth');
            $table->string('status', 12)->default('pending'); // pending | visited | title | skipped | failed
            $table->timestamps();
            $table->unique(['crawl_run_id', 'url_hash']);
            $table->index(['crawl_run_id', 'status', 'depth']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crawl_pages');
        Schema::dropIfExists('crawl_runs');
    }
};
