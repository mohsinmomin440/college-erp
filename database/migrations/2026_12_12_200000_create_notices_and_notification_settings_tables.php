<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 6A (Module 12): notices, read tracking, and per-user notification mail preferences.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notices', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 200);
            $table->text('body');
            $table->string('audience_type', 20);
            $table->json('audience_ids');
            $table->foreignId('attachment_upload_id')->nullable()->constrained('uploads')->nullOnDelete();
            $table->timestamp('publish_at');
            $table->timestamp('expires_at')->nullable();
            $table->boolean('is_pinned')->default(false);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('publish_at');
            $table->index('expires_at');
            $table->index(['audience_type', 'publish_at']);
        });

        Schema::create('notice_reads', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('notice_id')->constrained('notices')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('read_at');

            $table->unique(['notice_id', 'user_id']);
            $table->index('user_id');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->json('notification_settings')->nullable()->after('locale');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('notification_settings');
        });

        Schema::dropIfExists('notice_reads');
        Schema::dropIfExists('notices');
    }
};
