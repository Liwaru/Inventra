<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\DamageReport;
use App\Models\Repair;
use App\Models\User;
use App\Services\RepairWorkflow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\View\View;

class RepairController extends Controller
{
    public function index(Request $request): View
    {
        $data = $request->validate(['status' => ['nullable', Rule::in(array_keys(Repair::STATUSES))]]);
        $repairs = Repair::with(['report.unit.type', 'assignee'])
            ->when(isset($data['status']), fn ($query) => $query->where('status', $data['status']))
            ->latest('id')->paginate(15)->withQueryString();

        return view('repairs.index', compact('repairs'));
    }

    public function show(Repair $repair): View
    {
        return view('repairs.show', [
            'repair' => $repair->load(['report.unit.type', 'assignee', 'inspector']),
            'history' => ActivityLog::where('subject', 'Repair')->where('subject_id', $repair->id)->with('actor')->latest('id')->get(),
            'assignees' => User::whereIn('role', ['admin', 'petugas'])->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function store(Request $request, DamageReport $damage, RepairWorkflow $workflow): RedirectResponse
    {
        $repair = $workflow->assign($request->user(), $damage, $request->validate([
            'assignee_id' => ['required', 'integer', $this->assigneeRule()],
            'problem' => ['required', 'string', 'max:3500'],
            'notes' => ['nullable', 'string', 'max:3500'],
        ]));

        return to_route('repairs.show', $repair)->with('status', 'Tindak lanjut perbaikan dibuat.');
    }

    public function advance(Request $request, Repair $repair, string $action, RepairWorkflow $workflow): RedirectResponse
    {
        if (in_array($action, ['pass', 'fail', 'irreparable'], true)) {
            Gate::authorize('inspect-equipment');
        }
        $data = $request->validate(match ($action) {
            'assign' => ['assignee_id' => ['required', 'integer', $this->assigneeRule()]],
            'start' => [],
            'submit' => ['work_done' => ['required', 'string', 'max:3500'], 'notes' => ['nullable', 'string', 'max:3500'], 'cost' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99', 'decimal:0,2']],
            'pass', 'fail', 'irreparable' => ['inspection_notes' => ['required', 'string', 'max:3500']],
        });
        $workflow->advance($request->user(), $repair, $action, $data);

        return to_route('repairs.show', $repair)->with('status', 'Progres perbaikan diperbarui.');
    }

    private function assigneeRule(): Exists
    {
        return Rule::exists('users', 'id')->whereIn('role', ['admin', 'petugas']);
    }
}
