<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('damage_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipment_unit_id')->constrained()->restrictOnDelete();
            $table->foreignId('borrowing_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('reporter_id')->constrained('users')->restrictOnDelete();
            $table->string('kind', 100);
            $table->text('description');
            $table->dateTime('reported_at');
            $table->string('photo_path')->nullable();
            $table->enum('status', ['reported', 'inspection', 'confirmed', 'rejected', 'follow_up', 'completed']);
            $table->foreignId('inspected_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('inspected_at')->nullable();
            $table->enum('confirmed_condition', ['minor', 'major'])->nullable();
            $table->text('inspection_notes')->nullable();
            $table->timestamps();
            $table->index(['equipment_unit_id', 'status']);
            $table->index(['status', 'reported_at']);
        });

        Schema::create('repairs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('damage_report_id')->constrained()->restrictOnDelete();
            $table->foreignId('assignee_id')->constrained('users')->restrictOnDelete();
            $table->text('problem');
            $table->text('work_done')->nullable();
            $table->text('notes')->nullable();
            $table->decimal('cost', 12, 2)->nullable();
            $table->enum('status', ['waiting', 'repairing', 'inspection', 'done', 'irreparable']);
            $table->dateTime('started_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->foreignId('inspector_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('inspected_at')->nullable();
            $table->text('inspection_notes')->nullable();
            $table->timestamps();
            $table->index(['damage_report_id', 'status']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('repairs');
        Schema::dropIfExists('damage_reports');
    }
};
