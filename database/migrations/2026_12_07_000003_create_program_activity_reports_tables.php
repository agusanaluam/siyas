<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('program_activity_reports', function (Blueprint $table) {
            $table->id();
            $table->integer('volunteer_id');
            $table->integer('program_id');
            $table->enum('report_type', ['activity', 'donation']);
            $table->text('content')->nullable();
            $table->unsignedBigInteger('amount')->nullable();
            $table->string('donor_name', 150)->nullable();
            $table->string('donor_phone', 30)->nullable();
            $table->text('note')->nullable();
            $table->string('status', 20)->default('draft');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedInteger('approved_by')->nullable();
            $table->string('idempotency_key', 64)->nullable();
            $table->unique(['volunteer_id', 'program_id', 'idempotency_key'], 'program_reports_idempotency_unique');
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->useCurrentOnUpdate();
            $table->index(['volunteer_id', 'report_type', 'status']);
            $table->index(['program_id', 'report_type']);
            $table->foreign('volunteer_id')->references('id')->on('m_volunteer')->onDelete('cascade');
            $table->foreign('program_id')->references('id')->on('m_program')->onDelete('cascade');
        });

        Schema::create('program_activity_report_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('report_id');
            $table->enum('item_type', ['text', 'image', 'file']);
            $table->string('item_url')->nullable();
            $table->text('item_caption')->nullable();
            $table->unsignedInteger('order_index')->default(0);
            $table->timestamp('created_at')->useCurrent();
            $table->index(['report_id', 'order_index']);
            $table->foreign('report_id')->references('id')->on('program_activity_reports')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('program_activity_report_items');
        Schema::dropIfExists('program_activity_reports');
    }
};
