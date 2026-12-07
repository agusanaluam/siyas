<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('program_lifecycle_states', function (Blueprint $table) {
            $table->id();
            $table->integer('program_id');
            $table->string('status', 20);
            $table->timestamps();
            $table->unique('program_id');
            $table->foreign('program_id')->references('id')->on('m_program')->onDelete('cascade');
        });

        Schema::create('program_lifecycle_transitions', function (Blueprint $table) {
            $table->id();
            $table->integer('program_id');
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->text('note')->nullable();
            $table->unsignedBigInteger('changed_by')->nullable();
            $table->timestamps();
            $table->index(['program_id', 'created_at']);
            $table->foreign('program_id')->references('id')->on('m_program')->onDelete('cascade');
            $table->foreign('changed_by')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('program_lifecycle_transitions');
        Schema::dropIfExists('program_lifecycle_states');
    }
};
