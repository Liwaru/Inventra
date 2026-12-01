<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['users', 'equipment_units', 'categories', 'equipment_types'] as $entity) {
            $sqlite = DB::getDriverName() === 'sqlite';
            Schema::table($entity, function (Blueprint $table) use ($sqlite) {
                $table->softDeletes();
                $table->index('deleted_at');
                $table->string('delete_reason', 500)->nullable();
                if (! $sqlite) {
                    $table->foreignId('deleted_by')->nullable()->constrained('users')->restrictOnDelete();
                }
            });
            if ($sqlite) {
                // Inline references avoid rebuilding existing tables and losing their enum CHECK constraints.
                DB::statement("ALTER TABLE {$entity} ADD COLUMN deleted_by INTEGER REFERENCES users(id) ON DELETE RESTRICT");
            }
        }
        Schema::create('role_permissions', function (Blueprint $table) {
            $table->id();
            $table->string('role', 30);
            $table->string('ability', 70);
            $table->boolean('allowed');
            $table->timestamps();
            $table->unique(['role', 'ability']);
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Rollback would discard access decisions and archived records. Restore a verified backup instead.');
    }
};
