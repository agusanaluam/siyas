<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('program_activity_reports', function (Blueprint $table) {
            $table->timestamp('reviewed_at')->nullable()->after('approved_by');
            $table->unsignedBigInteger('reviewed_by')->nullable()->after('reviewed_at');
            $table->text('review_note')->nullable()->after('reviewed_by');
            $table->index(['program_id', 'status'], 'program_reports_review_status_index');
        });
        Schema::create('program_activity_report_reviews', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('report_id');
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('previous_status', 20);
            $table->string('new_status', 20);
            $table->text('note')->nullable();
            $table->timestamps();
            $table->foreign('report_id')->references('id')->on('program_activity_reports')->onDelete('cascade');
            $table->foreign('actor_id')->references('id')->on('users')->nullOnDelete();
            $table->index(['report_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('program_activity_report_reviews');
        Schema::table('program_activity_reports', function (Blueprint $table) {
            $table->dropIndex('program_reports_review_status_index');
            $table->dropColumn(['reviewed_at', 'reviewed_by', 'review_note']);
        });
    }
};
