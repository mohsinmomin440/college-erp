<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Academic Setup (Phase 1B): master data is deactivated with is_active, and is
 * deleted only when nothing uses it (see DECISIONS.md), so soft deletes go.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->boolean('is_active')->default(true)->after('code');
            $table->dropSoftDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->dropColumn('is_active');
            $table->softDeletes();
        });
    }
};
