<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('borrowing_items')) {
            Schema::create('borrowing_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('borrowing_id')->constrained()->restrictOnDelete();
                $table->foreignId('equipment_unit_id')->constrained()->restrictOnDelete();
                $table->enum('status', ['pending', 'approved', 'rejected', 'cancelled', 'borrowed', 'returned']);
                $table->foreignId('handed_over_by')->nullable()->constrained('users')->restrictOnDelete();
                $table->dateTime('handed_over_at')->nullable();
                $table->enum('initial_condition', ['good', 'minor', 'major'])->nullable();
                $table->text('handover_notes')->nullable();
                $table->foreignId('returned_by')->nullable()->constrained('users')->restrictOnDelete();
                $table->dateTime('returned_at')->nullable();
                $table->enum('return_condition', ['good', 'minor', 'major'])->nullable();
                $table->text('return_notes')->nullable();
                $table->timestamps();
                $table->unique(['borrowing_id', 'equipment_unit_id']);
                $table->index(['equipment_unit_id', 'status']);
                $table->index(['status', 'returned_at']);
            });
        }

        DB::table('borrowings')->whereNotExists(function ($query) {
            $query->selectRaw('1')->from('borrowing_items')->whereColumn('borrowing_items.borrowing_id', 'borrowings.id');
        })->chunkById(250, function ($loans) {
            $rows = $loans->map(fn ($loan) => [
                'borrowing_id' => $loan->id,
                'equipment_unit_id' => $loan->equipment_unit_id,
                'status' => $loan->status,
                'handed_over_by' => $loan->handed_over_by,
                'handed_over_at' => $loan->handed_over_at,
                'initial_condition' => $loan->initial_condition,
                'returned_by' => $loan->returned_by,
                'returned_at' => $loan->returned_at,
                'return_condition' => $loan->return_condition,
                'return_notes' => $loan->return_notes,
                'created_at' => $loan->created_at,
                'updated_at' => $loan->updated_at,
            ])->all();

            DB::table('borrowing_items')->upsert($rows, ['borrowing_id', 'equipment_unit_id'], ['borrowing_id']);
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Rollback would discard individual borrowing history. Restore a verified backup instead.');
    }
};
