<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('program_assignments', function (Blueprint $table) {
            $table->id();
            $table->integer('program_id');
            $table->integer('volunteer_id');
            $table->string('role', 20)->default('volunteer');
            $table->string('status', 20)->default('active');
            $table->timestamp('assigned_at')->useCurrent();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
            $table->unique(['program_id', 'volunteer_id']);
            $table->index(['volunteer_id', 'status']);
            $table->index(['program_id', 'role', 'status']);
            $table->foreign('program_id')->references('id')->on('m_program')->onDelete('cascade');
            $table->foreign('volunteer_id')->references('id')->on('m_volunteer')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('program_assignments');
    }
};
