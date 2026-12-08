<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('program_activity_report_receipt_analyses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('report_item_id');
            $table->string('status', 20)->default('pending');
            $table->decimal('extracted_amount', 15, 2)->nullable();
            $table->date('extracted_date')->nullable();
            $table->string('donor_name', 150)->nullable();
            $table->string('bank_name', 150)->nullable();
            $table->string('reference_number', 150)->nullable();
            $table->decimal('confidence', 5, 4)->nullable();
            $table->string('raw_text', 4096)->nullable();
            $table->text('error_message')->nullable();
            $table->string('model', 100)->nullable();
            $table->timestamp('processing_started_at')->nullable();
            $table->unsignedInteger('attempt')->default(0);
            $table->string('lease_token', 64)->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique('report_item_id', 'receipt_analyses_item_unique');
            $table->index(['status', 'updated_at']);
            $table->foreign('report_item_id')->references('id')->on('program_activity_report_items')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('program_activity_report_receipt_analyses');
    }
};
