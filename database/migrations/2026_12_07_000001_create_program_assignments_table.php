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
            $table->unsignedInteger('program_id');
            $table->unsignedInteger('volunteer_id');
            $table->string('role', 20)->default('volunteer');
            $table->string('status', 20)->default('active');
            $table->timestamp('assigned_at')->useCurrent();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
            $table->unique(['program_id', 'volunteer_id']);
            $table->index(['volunteer_id', 'status']);
            $table->index(['program_id', 'role', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('program_assignments');
    }
};
