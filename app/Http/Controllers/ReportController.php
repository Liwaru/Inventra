<?php

namespace App\Http\Controllers;

use App\Models\Borrowing;
use App\Models\BorrowingItem;
use App\Models\Category;
use App\Models\DamageReport;
use App\Models\EquipmentUnit;
use App\Models\Repair;
use App\Services\ReportExport;
use App\Support\SchoolSchedule;
use App\Support\SchoolTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public const REPORTS = [
        'inventaris' => 'Inventaris', 'kondisi' => 'Kondisi peralatan', 'peminjaman' => 'Peminjaman',
        'pengembalian' => 'Pengembalian', 'keterlambatan' => 'Keterlambatan', 'kerusakan' => 'Kerusakan',
        'perbaikan' => 'Perbaikan',
    ];

    public function index(Request $request, ReportExport $export): View|Response
    {
        $inventoryReports = ['inventaris' => true, 'kondisi' => true];
        $allowedReports = Gate::allows('view-inventory-report') ? self::REPORTS : array_diff_key(self::REPORTS, $inventoryReports);
        $type = $request->validate(['type' => ['nullable', Rule::in(array_keys(self::REPORTS))]])['type'] ?? array_key_first($allowedReports);
        abort_unless(isset($allowedReports[$type]), 403);
        [$query, $dateField, $statuses, $unitRelation] = match ($type) {
            'inventaris', 'kondisi' => [EquipmentUnit::with('type.category'), 'recorded_on', EquipmentUnit::STATUSES, ''],
            'peminjaman' => [Borrowing::with(['items.unit.type', 'borrower', 'damageReports']), 'starts_at', Borrowing::DISPLAY_STATUSES, 'items.unit'],
            'pengembalian' => [BorrowingItem::with(['unit.type', 'borrowing.borrower', 'borrowing.damageReports'])->where('status', 'returned'), 'returned_at', ['returned' => 'Dikembalikan'], 'unit'],
            'keterlambatan' => [BorrowingItem::with(['unit.type', 'borrowing.borrower', 'borrowing.damageReports'])->withLateHistory(), 'due_at', array_intersect_key(Borrowing::STATUSES, ['borrowed' => true, 'returned' => true]), 'unit'],
            'kerusakan' => [DamageReport::with(['unit.type.category', 'reporter']), 'reported_at', DamageReport::STATUSES, 'unit'],
            'perbaikan' => [Repair::with(['report.unit.type.category', 'assignee']), 'created_at', Repair::STATUSES, 'report.unit'],
        };

        $dates = ['nullable', 'date_format:Y-m-d'];
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'category' => ['nullable', 'integer', 'exists:categories,id'],
            'condition' => ['nullable', Rule::in(array_keys(EquipmentUnit::CONDITIONS))],
            'status' => ['nullable', Rule::in(array_keys($statuses))],
            'from' => $dates,
            'to' => [...$dates, Rule::when($request->filled('from'), 'after_or_equal:from')],
            'session' => ['nullable', 'integer', 'between:1,5', Rule::prohibitedIf(! in_array($type, ['peminjaman', 'pengembalian', 'keterlambatan'], true))],
            'format' => ['nullable', Rule::in(['csv', 'print', 'pdf', 'xlsx', 'docx'])],
        ]);
        if (isset($data['format'])) {
            Gate::authorize('export-reports');
        }

        $this->filterUnits($query, $type, $unitRelation, $data);
        if (isset($data['status'])) {
            if ($type === 'peminjaman') {
                $query->withDisplayStatus($data['status']);
            } else {
                $query->where('status', $data['status']);
            }
        }
        if (isset($data['from'])) {
            $this->filterDate($query, $type, $dateField, '>=', $data['from']);
        }
        if (isset($data['to'])) {
            $this->filterDate($query, $type, $dateField, '<=', $data['to']);
        }
        if (isset($data['session'])) {
            if ($type === 'peminjaman') {
                $query->where('start_session', '<=', $data['session'])->where('end_session', '>=', $data['session']);
            } else {
                $query->whereHas('borrowing', fn (Builder $loan) => $loan->where('end_session', $data['session']));
            }
        }

        $groupField = $type === 'kondisi' ? 'condition' : 'status';
        $summary = $type === 'peminjaman'
            ? collect(array_keys($statuses))->mapWithKeys(fn ($status) => [$status => (clone $query)->withDisplayStatus($status)->count()])->filter()
            : (clone $query)->reorder()->select($groupField)->selectRaw('COUNT(*) as total')->groupBy($groupField)->pluck('total', $groupField);
        $groupLabels = $type === 'kondisi' ? EquipmentUnit::CONDITIONS : $statuses;
        $total = $summary->sum();
        $itemReport = in_array($type, ['pengembalian', 'keterlambatan'], true);
        $distinctLoans = $itemReport ? (clone $query)->distinct()->count('borrowing_id') : null;
        $headings = match ($type) {
            'peminjaman' => ['Pengajuan', 'Peminjam', 'Jumlah unit', 'Peralatan dan kondisi', 'Jadwal WIB', 'Status', 'Kerusakan terkait'],
            'pengembalian', 'keterlambatan' => ['Pengajuan', 'Peminjam', 'Unit', 'Jadwal kembali', 'Serah terima', 'Kembali aktual', 'Kondisi', 'Status', 'Kerusakan terkait'],
            default => ['Kode unit', 'Peralatan', 'Kategori', 'Kondisi', 'Tanggal', 'Status', 'Keterangan'],
        };
        match ($type) {
            'peminjaman' => $query->orderByRaw('COALESCE(school_date, starts_at) DESC')->orderByDesc('start_session'),
            'keterlambatan' => $query->orderByDesc(Borrowing::selectRaw('COALESCE(school_date, due_at)')->whereColumn('borrowings.id', 'borrowing_items.borrowing_id')),
            default => $query->orderByDesc($dateField),
        };
        $query->orderByDesc('id');

        if (($data['format'] ?? null) === 'csv') {
            return $this->csv($query, $type, $headings);
        }
        if (isset($data['format'])) {
            $rows = $query->lazy(200)->map(fn ($row) => $this->row($row));
            $generated = SchoolTime::display(now());
            $filters = collect([
                'Pencarian' => $data['q'] ?? null,
                'Kategori' => isset($data['category']) ? Category::withTrashed()->find($data['category'])?->name : null,
                'Kondisi' => EquipmentUnit::CONDITIONS[$data['condition'] ?? ''] ?? null,
                'Status' => $statuses[$data['status'] ?? ''] ?? null,
                'Dari' => $data['from'] ?? null,
                'Sampai' => $data['to'] ?? null,
                'Sesi' => SchoolSchedule::LABELS[$data['session'] ?? 0] ?? null,
            ])->filter(fn ($value) => $value !== null)->map(fn ($value, $label) => $label.' '.$value)->implode(' · ');
            $breakdown = $summary->map(fn ($count, $state) => ($groupLabels[$state] ?? $state).' '.$count)->implode(' · ');
            $metadata = [
                'Inventra · Laporan '.self::REPORTS[$type],
                'Dibuat '.$generated,
                'Filter '.($filters ?: 'Semua data'),
                'Total hasil: '.$total.($distinctLoans === null ? '' : " unit · {$distinctLoans} pengajuan"),
            ];
            if ($breakdown !== '') {
                $metadata[] = $breakdown;
            }
            $document = compact('type', 'headings', 'rows', 'total', 'distinctLoans', 'metadata');

            return $data['format'] === 'print' ? view('reports.print', $document) : $export->download($data['format'], $type, $document);
        }

        $results = $query->paginate(20)->withQueryString();
        $rows = $results->getCollection()->map(fn ($row) => $this->row($row));
        $categories = Category::orderBy('name')->pluck('name', 'id');

        return view('reports.index', compact('type', 'statuses', 'categories', 'headings', 'rows', 'results', 'total', 'summary', 'groupLabels', 'dateField', 'distinctLoans', 'allowedReports'));
    }

    private function filterDate(Builder $query, string $type, string $field, string $operator, string $value): void
    {
        if ($type === 'keterlambatan') {
            $query->whereHas('borrowing', fn (Builder $loan) => SchoolSchedule::dueDate($loan, $operator, $value));
        } elseif ($type === 'peminjaman') {
            SchoolSchedule::dueDate($query, $operator, $value, 'starts_at');
        } elseif ($field === 'recorded_on') {
            $query->whereDate($field, $operator, $value);
        } else {
            $boundary = SchoolTime::input($value.'T00:00');
            $query->where($field, $operator === '<=' ? '<' : $operator, $operator === '<=' ? $boundary->addDay() : $boundary);
        }
    }

    private function filterUnits(Builder $query, string $type, string $relation, array $data): void
    {
        if ($type === 'pengembalian' && isset($data['condition'])) {
            $query->where('return_condition', $data['condition']);
            unset($data['condition']);
        }
        if ($type === 'keterlambatan' && isset($data['condition'])) {
            $query->whereRaw(
                'COALESCE(return_condition, initial_condition, (SELECT equipment_units.condition FROM equipment_units WHERE equipment_units.id = borrowing_items.equipment_unit_id)) = ?',
                [$data['condition']],
            );
            unset($data['condition']);
        }

        if (! isset($data['q']) && ! isset($data['condition']) && ! isset($data['category'])) {
            return;
        }

        $filter = function (Builder $units) use ($data) {
            if (isset($data['q'])) {
                $search = '%'.$data['q'].'%';
                $units->where(fn (Builder $matches) => $matches->where('code', 'like', $search)
                    ->orWhereHas('type', fn (Builder $type) => $type->where('name', 'like', $search)->orWhere('brand', 'like', $search)));
            }
            if (isset($data['condition'])) {
                $units->where('condition', $data['condition']);
            }
            if (isset($data['category'])) {
                $units->whereHas('type', fn (Builder $type) => $type->where('category_id', $data['category']));
            }
        };

        if ($relation === '') {
            $filter($query);
        } else {
            $query->whereHas($relation, $filter);
        }
    }

    private function row(EquipmentUnit|Borrowing|BorrowingItem|DamageReport|Repair $row): array
    {
        if ($row instanceof Borrowing) {
            return [
                '#'.$row->id, $row->borrower->name, (string) $row->items->count(),
                $row->items->map(fn (BorrowingItem $item) => $item->unit->code.' · '.$item->unit->type->name
                    .' ('.Borrowing::STATUSES[$item->status].'; kondisi: '.EquipmentUnit::CONDITIONS[$item->return_condition ?? $item->initial_condition ?? $item->unit->condition].')'
                    .' — Serah terima: '.SchoolTime::display($item->handed_over_at).' / Kembali: '.SchoolTime::display($item->returned_at))->implode("\n"),
                implode(' · ', array_filter([SchoolSchedule::rangeLabel($row), SchoolSchedule::startLabel($row).' – '.SchoolSchedule::dueLabel($row)])),
                Borrowing::DISPLAY_STATUSES[$row->displayStatus()],
                $row->damageReports->map(fn (DamageReport $report) => '#'.$report->id.' '.$report->kind)->implode(', ') ?: '—',
            ];
        }
        if ($row instanceof BorrowingItem) {
            $loan = $row->borrowing;

            return [
                '#'.$loan->id, $loan->borrower->name, $row->unit->code.' · '.$row->unit->type->name,
                SchoolSchedule::dueLabel($loan), SchoolTime::display($row->handed_over_at), SchoolTime::display($row->returned_at),
                EquipmentUnit::CONDITIONS[$row->return_condition ?? $row->initial_condition ?? $row->unit->condition],
                Borrowing::STATUSES[$row->status].match (true) {
                    $row->isLate($loan) => ' · Terlambat',
                    $row->wasReturnedLate($loan) => ' · Terlambat saat pengembalian',
                    default => '',
                },
                $loan->damageReports->where('equipment_unit_id', $row->equipment_unit_id)
                    ->map(fn (DamageReport $report) => '#'.$report->id.' '.$report->kind)->implode(', ') ?: '—',
            ];
        }
        $unit = match (true) {
            $row instanceof EquipmentUnit => $row,
            $row instanceof Repair => $row->report->unit,
            default => $row->unit,
        };
        [$date, $status, $note] = match (true) {
            $row instanceof DamageReport => [SchoolTime::display($row->reported_at), DamageReport::STATUSES[$row->status], $row->kind],
            $row instanceof Repair => [SchoolTime::display($row->created_at), Repair::STATUSES[$row->status], $row->assignee->name.' · '.$row->problem],
            default => [$unit->recorded_on->format('d/m/Y'), EquipmentUnit::STATUSES[$unit->status], $unit->location],
        };

        return [$unit->code, $unit->type->displayName(), $unit->type->category->name, EquipmentUnit::CONDITIONS[$unit->condition] ?? '—', $date, $status, $note];
    }

    private function csv(Builder $query, string $type, array $headings): StreamedResponse
    {
        return response()->streamDownload(function () use ($query, $headings) {
            $output = fopen('php://output', 'wb');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, $headings, escape: '');
            foreach ($query->lazy(200) as $model) {
                $cells = array_map(
                    fn (string $value) => preg_match('/^\s*[=+\-@]|^[\t\r\n]/u', $value) ? "'".$value : $value,
                    $this->row($model),
                );
                fputcsv($output, $cells, escape: '');
            }
            fclose($output);
        }, "inventra-{$type}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
