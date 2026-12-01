<?php

use App\Support\SchoolTime;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_session_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->json('sessions');
            $table->timestamps();
        });
        Schema::table('borrowings', function (Blueprint $table) {
            $table->json('session_schedule')->nullable();
        });

        $sessions = config('school.sessions');
        $snapshot = json_encode($sessions, JSON_THROW_ON_ERROR);
        DB::table('borrowings')->whereIn('status', ['pending', 'approved', 'borrowed'])
            ->whereNotNull('school_date')->whereNull('starts_at')->whereNull('due_at')
            ->whereBetween('start_session', [1, 5])->whereBetween('end_session', [1, 5])
            ->whereColumn('start_session', '<=', 'end_session')
            ->select('id', 'school_date', 'start_session', 'end_session')
            ->chunkById(250, function ($loans) use ($sessions, $snapshot) {
                foreach ($loans as $loan) {
                    $date = substr($loan->school_date, 0, 10);
                    DB::table('borrowings')->where('id', $loan->id)->whereNull('starts_at')->whereNull('due_at')
                        ->whereIn('status', ['pending', 'approved', 'borrowed'])
                        ->update([
                            'starts_at' => SchoolTime::input($date.'T'.$sessions[$loan->start_session]['start']),
                            'due_at' => SchoolTime::input($date.'T'.$sessions[$loan->end_session]['end']),
                            'session_schedule' => $snapshot,
                        ]);
                }
            });
    }

    public function down(): void
    {
        throw new RuntimeException('Rollback would discard recorded school schedules. Restore a verified backup instead.');
    }
};
