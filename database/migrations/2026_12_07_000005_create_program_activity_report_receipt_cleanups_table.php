<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('program_activity_report_receipt_cleanups', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('campaign_id');
            $table->unsignedBigInteger('report_id');
            $table->string('path');
            $table->string('status', 20)->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('processing_started_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->unique(['report_id', 'path'], 'report_receipt_cleanup_unique');
            $table->index(['status', 'processing_started_at', 'id'], 'receipt_cleanup_claim_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('program_activity_report_receipt_cleanups');
    }
};
