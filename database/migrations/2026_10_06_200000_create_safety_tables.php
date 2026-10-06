<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Safety tooling required for apps with user-generated content: users can
 * block other users, and report messages, listings, companies, users and
 * conversations to staff.
 *
 * user_blocks: one row per (blocker, blocked). A block is one-directional in
 * storage; enforcement (no contact in either direction) is a service concern.
 *
 * content_reports: polymorphic by a short `reportable_type` key (see
 * App\Enums\ReportableKind) so the table stays small and the staff queue is a
 * single indexed read. `reported_user_id` is the account responsible for the
 * content (message author, listing owner's user, company owner) when known, so
 * staff can act on the person without resolving the target again.
 * At most one OPEN report per (reporter, target): re-reporting while one is
 * open is a no-op at the database layer (partial unique index).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blocker_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('blocked_id')->constrained('users')->cascadeOnDelete();
            $table->timestampsTz();

            $table->unique(['blocker_id', 'blocked_id'], 'user_blocks_pair_unique');
            $table->index('blocked_id');
        });

        DB::statement('ALTER TABLE user_blocks ADD CONSTRAINT user_blocks_not_self_check CHECK (blocker_id <> blocked_id)');

        Schema::create('content_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reporter_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reportable_type', 30);
            $table->unsignedBigInteger('reportable_id');
            $table->foreignId('reported_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 30);
            $table->text('note')->nullable();
            $table->string('status', 20)->default('open');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->string('resolution', 40)->nullable();
            $table->text('resolution_note')->nullable();
            $table->timestampsTz();

            $table->index(['status', 'created_at']);
            $table->index(['reportable_type', 'reportable_id']);
            $table->index('reported_user_id');
        });

        DB::statement("ALTER TABLE content_reports ADD CONSTRAINT content_reports_type_check CHECK (reportable_type IN ('message','product','company','user','conversation'))");
        DB::statement("ALTER TABLE content_reports ADD CONSTRAINT content_reports_reason_check CHECK (reason IN ('spam','harassment','fraud','illegal','inappropriate','other'))");
        DB::statement("ALTER TABLE content_reports ADD CONSTRAINT content_reports_status_check CHECK (status IN ('open','dismissed','actioned'))");
        DB::statement("CREATE UNIQUE INDEX content_reports_one_open_per_target ON content_reports (reporter_id, reportable_type, reportable_id) WHERE status = 'open'");
    }

    public function down(): void
    {
        Schema::dropIfExists('content_reports');
        Schema::dropIfExists('user_blocks');
    }
};
