<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->timestamps();
        });

        Schema::create('equipment_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('brand', 80)->default('');
            $table->string('model', 80)->default('');
            $table->unique(['category_id', 'name', 'brand', 'model'], 'equipment_types_identity_unique');
            $table->timestamps();
        });

        Schema::create('equipment_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipment_type_id')->constrained()->restrictOnDelete();
            $table->string('code', 40)->unique();
            $table->string('serial_number', 120)->nullable();
            $table->text('description')->nullable();
            $table->string('photo_path')->nullable();
            $table->string('location', 120);
            $table->enum('condition', ['good', 'minor', 'major'])->index();
            $table->enum('status', ['available', 'borrowed', 'repair', 'inactive'])->index();
            $table->date('recorded_on')->index();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('subject', 40);
            $table->unsignedBigInteger('subject_id');
            $table->string('event', 80);
            $table->string('previous_status', 40)->nullable();
            $table->string('new_status', 40)->nullable();
            $table->text('details')->nullable();
            $table->timestamps();
            $table->index(['subject', 'subject_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
        Schema::dropIfExists('equipment_units');
        Schema::dropIfExists('equipment_types');
        Schema::dropIfExists('categories');
    }
};
