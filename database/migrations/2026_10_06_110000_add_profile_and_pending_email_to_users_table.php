<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('job_title', 100)->nullable();
            $table->char('country', 2)->nullable();
            $table->string('timezone', 64)->nullable();
            $table->text('bio')->nullable();
            $table->string('pending_email')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['job_title', 'country', 'timezone', 'bio', 'pending_email']);
        });
    }
};
