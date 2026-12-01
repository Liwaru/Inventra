<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('borrowings', function (Blueprint $table) {
            $table->dateTime('starts_at')->nullable()->change();
            $table->dateTime('due_at')->nullable()->change();
            if (DB::getDriverName() === 'sqlite') {
                $table->enum('status', ['pending', 'approved', 'rejected', 'cancelled', 'borrowed', 'returned'])->change();
                $table->enum('initial_condition', ['good', 'minor', 'major'])->nullable()->change();
                $table->enum('return_condition', ['good', 'minor', 'major'])->nullable()->change();
            }
            $table->date('school_date')->nullable();
            $table->unsignedTinyInteger('start_session')->nullable();
            $table->unsignedTinyInteger('end_session')->nullable();
            $table->index(['school_date', 'start_session', 'end_session'], 'borrowings_school_sessions_index');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Rollback would discard school-session reservations. Restore a verified backup instead.');
    }
};
