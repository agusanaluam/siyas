<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('program_activity_report_receipt_analyses', function (Blueprint $table) {
            $table->string('verification_status', 20)->nullable()->default('pending')->after('status');
            $table->decimal('verified_amount', 15, 2)->nullable()->after('verification_status');
            $table->date('verified_date')->nullable()->after('verified_amount');
            $table->string('verified_donor_name', 150)->nullable()->after('verified_date');
            $table->string('verified_bank_name', 150)->nullable()->after('verified_donor_name');
            $table->string('verified_reference_number', 150)->nullable()->after('verified_bank_name');
            $table->unsignedBigInteger('verified_by')->nullable()->after('verified_reference_number');
            $table->timestamp('verified_at')->nullable()->after('verified_by');
            $table->string('verification_reason', 500)->nullable()->after('verified_at');
            $table->string('verification_fingerprint', 64)->nullable()->after('verification_reason');
            $table->index(['verification_status', 'verified_by'], 'receipt_analysis_verification_status_index');
        });
        DB::table('program_activity_report_receipt_analyses')
            ->whereNull('verification_status')
            ->update(['verification_status' => 'pending']);
        Schema::table('program_activity_report_receipt_analyses', function (Blueprint $table) {
            $table->string('verification_status', 20)->default('pending')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('program_activity_report_receipt_analyses', function (Blueprint $table) {
            $table->dropIndex('receipt_analysis_verification_status_index');
            $table->dropColumn([
                'verification_status', 'verified_amount', 'verified_date', 'verified_donor_name',
                'verified_bank_name', 'verified_reference_number', 'verified_by', 'verified_at',
                'verification_reason', 'verification_fingerprint',
            ]);
        });
    }
};
