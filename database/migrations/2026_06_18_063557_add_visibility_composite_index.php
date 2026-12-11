<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PERFORMANCE: Composite index for team-member visibleTo() query
 *
 * Team member's conversation list query pattern:
 *   WHERE (claimed_by = ? OR EXISTS(...assignedUsers...) OR (visibility_mode = 'shared' AND is_group = 0))
 *   AND status = 'Open'
 *   ORDER BY updated_at DESC
 *
 * A composite (visibility_mode, is_group, updated_at) index covers the shared-conversation
 * branch of the OR without a full table scan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            if (! Schema::hasIndex('conversations', 'idx_conv_visibility_group_updated')) {
                $table->index(['visibility_mode', 'is_group', 'updated_at'], 'idx_conv_visibility_group_updated');
            }
        });
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            if (Schema::hasIndex('conversations', 'idx_conv_visibility_group_updated')) {
                $table->dropIndex('idx_conv_visibility_group_updated');
            }
        });
    }
};