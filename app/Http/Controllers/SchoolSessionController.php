<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use App\Support\SchoolSchedule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SchoolSessionController extends Controller
{
    public function edit(): View
    {
        return view('admin.school-sessions', ['sessions' => SchoolSchedule::sessions()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $submitted = $request->validate([
            'sessions' => ['required', 'array:1,2,3,4,5', 'size:5'],
            'sessions.*' => ['required', 'array:start,end'],
            'sessions.*.start' => ['required', 'date_format:H:i'],
            'sessions.*.end' => ['required', 'date_format:H:i'],
        ])['sessions'];
        $sessions = [];
        foreach (array_keys(SchoolSchedule::LABELS) as $number) {
            $start = $submitted[$number]['start'];
            $end = $submitted[$number]['end'];
            if ($end <= $start) {
                throw ValidationException::withMessages(["sessions.$number.end" => 'Jam selesai harus setelah jam mulai.']);
            }
            if ($number > 1 && $start < $sessions[$number - 1]['end']) {
                throw ValidationException::withMessages(["sessions.$number.start" => 'Jam mulai tidak boleh lebih awal dari akhir sesi sebelumnya.']);
            }
            $sessions[$number] = ['start' => $start, 'end' => $end];
        }

        DB::transaction(function () use ($request, $sessions) {
            $admins = User::where('role', 'admin')->orderBy('id')->lockForUpdate()->get();
            abort_unless($admins->contains('id', $request->user()->id), 403);
            $previous = SchoolSchedule::sessions();
            if ($previous === $sessions) {
                return;
            }
            DB::table('school_session_settings')->upsert([[
                'id' => 1, 'sessions' => json_encode($sessions, JSON_THROW_ON_ERROR), 'created_at' => now(), 'updated_at' => now(),
            ]], ['id'], ['sessions', 'updated_at']);
            ActivityLog::record($request->user(), $request->user(), 'Jadwal sesi diubah', details: json_encode([
                'sebelum' => $previous, 'sesudah' => $sessions,
            ], JSON_THROW_ON_ERROR));
        }, 3);

        return to_route('school-sessions.edit')->with('status', 'Jadwal sesi disimpan.');
    }
}
