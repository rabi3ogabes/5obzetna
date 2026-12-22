<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Privacy-friendly visit log: no raw IP is ever stored, only a salted daily hash.
        Schema::create('visits', function (Blueprint $table) {
            $table->id();
            $table->string('visitor_hash', 64);
            $table->string('session_hash', 64)->nullable();
            $table->string('path', 500);
            $table->string('route_name', 100)->nullable();
            $table->nullableMorphs('visitable');
            $table->string('referrer_host')->nullable();
            $table->string('utm_source', 100)->nullable();
            $table->string('device', 20)->nullable();
            $table->string('browser', 40)->nullable();
            $table->string('os', 40)->nullable();
            $table->string('country', 2)->nullable();
            $table->string('locale', 10)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('created_at');
            $table->index(['visitor_hash', 'created_at']);
            $table->index(['path', 'created_at']);
        });

        Schema::create('contact_messages', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20)->default('contact'); // contact | suggestion | report
            $table->string('name');
            $table->string('email');
            $table->string('phone', 30)->nullable();
            $table->string('subject')->nullable();
            $table->text('message');
            $table->string('ip_hash', 64)->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['type', 'read_at']);
        });

        Schema::create('subscribers', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->nullable()->unique();
            $table->string('phone', 30)->nullable()->unique();
            $table->string('source', 30)->default('footer');
            $table->boolean('is_active')->default(true);
            $table->timestamp('consented_at')->nullable();
            $table->string('ip_hash', 64)->nullable();
            $table->string('unsubscribe_token', 64)->unique();
            $table->timestamps();
        });

        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('subject');
            $table->longText('body');
            $table->string('status', 20)->default('draft'); // draft | sending | sent
            $table->unsignedInteger('recipients_count')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });

        Schema::create('import_logs', function (Blueprint $table) {
            $table->id();
            $table->string('url', 1000);
            $table->string('status', 20); // imported | skipped | failed
            $table->text('message')->nullable();
            $table->foreignId('movie_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('seo_audits', function (Blueprint $table) {
            $table->id();
            $table->string('url', 1000);
            $table->string('label');
            $table->nullableMorphs('auditable');
            $table->unsignedTinyInteger('score');
            $table->json('checks');
            $table->timestamps();
            $table->index('score');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_audits');
        Schema::dropIfExists('import_logs');
        Schema::dropIfExists('campaigns');
        Schema::dropIfExists('subscribers');
        Schema::dropIfExists('contact_messages');
        Schema::dropIfExists('visits');
    }
};
