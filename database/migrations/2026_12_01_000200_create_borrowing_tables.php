<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('borrowings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('borrower_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('equipment_unit_id')->constrained()->restrictOnDelete();
            $table->text('purpose');
            $table->dateTime('starts_at');
            $table->dateTime('due_at');
            $table->text('notes')->nullable();
            $table->enum('status', ['pending', 'approved', 'rejected', 'cancelled', 'borrowed', 'returned']);
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->foreignId('handed_over_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('handed_over_at')->nullable();
            $table->enum('initial_condition', ['good', 'minor', 'major'])->nullable();
            $table->foreignId('returned_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('returned_at')->nullable();
            $table->enum('return_condition', ['good', 'minor', 'major'])->nullable();
            $table->text('return_notes')->nullable();
            $table->timestamps();
            $table->index(['equipment_unit_id', 'status', 'starts_at', 'due_at'], 'borrowings_reservation_index');
            $table->index(['borrower_id', 'status']);
            $table->index(['status', 'due_at']);
        });

        Schema::create('inbox_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('event_key', 160);
            $table->string('title', 140);
            $table->text('message');
            $table->string('path')->nullable();
            $table->dateTime('read_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'event_key']);
            $table->index(['user_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inbox_notifications');
        Schema::dropIfExists('borrowings');
    }
};
