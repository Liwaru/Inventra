<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\EquipmentType;
use App\Models\EquipmentUnit;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RecoveryController extends Controller
{
    public const ENTITIES = [
        'pengguna' => [User::class, 'Pengguna', 'manage-users', 'users.index', ['name', 'username', 'email']],
        'inventaris' => [EquipmentUnit::class, 'Inventaris', 'archive-inventory', 'inventory.index', ['code']],
        'kategori' => [Category::class, 'Kategori', 'archive-taxonomy', 'taxonomy.index', ['name']],
        'jenis' => [EquipmentType::class, 'Jenis peralatan', 'archive-taxonomy', 'taxonomy.index', ['name', 'brand', 'model']],
    ];

    public function index(Request $request): View
    {
        $data = $request->validate(['jenis' => ['nullable', Rule::in(array_keys(self::ENTITIES))], 'q' => ['nullable', 'string', 'max:120']]);
        $page = LengthAwarePaginator::resolveCurrentPage();
        $total = 0;
        $entries = collect();
        foreach (self::ENTITIES as $kind => [$class, , , , $columns]) {
            if (isset($data['jenis']) && $data['jenis'] !== $kind) {
                continue;
            }
            $query = $class::onlyTrashed()->when(isset($data['q']), function ($query) use ($data, $columns) {
                $query->where(function ($matches) use ($data, $columns) {
                    foreach ($columns as $column) {
                        $matches->orWhere($column, 'like', '%'.$data['q'].'%');
                    }
                });
            });
            $total += (clone $query)->count();
            $entries = $entries->concat($query->latest('deleted_at')->latest('id')->limit($page * 20)->get()
                ->map(fn (Model $record) => ['kind' => $kind, 'record' => $record]));
        }
        $entries = $entries->sortByDesc(fn ($entry) => $entry['record']->deleted_at)->forPage($page, 20)->values();
        $actors = User::withTrashed()->whereKey($entries->pluck('record.deleted_by')->filter()->unique()->values()->all())->pluck('name', 'id');
        $entries = new LengthAwarePaginator($entries, $total, 20, $page, ['path' => $request->url(), 'query' => $request->query()]);

        return view('admin.recovery', ['entries' => $entries, 'actors' => $actors, 'entities' => self::ENTITIES]);
    }

    public function detail(string $kind, int $id): View
    {
        $record = $this->find($kind, $id, archived: true);
        $actor = User::withTrashed()->find($record->deleted_by);

        return view('admin.archive-detail', ['entities' => self::ENTITIES, 'kind' => $kind, 'record' => $record, 'actor' => $actor, 'restore' => true]);
    }

    public function confirm(string $kind, int $id): View
    {
        $this->authorizeArchive($kind);
        $record = $this->find($kind, $id);

        return view('admin.archive-detail', ['entities' => self::ENTITIES, 'kind' => $kind, 'record' => $record, 'restore' => false]);
    }

    public function destroy(Request $request, string $kind, int $id): RedirectResponse|JsonResponse
    {
        $this->authorizeArchive($kind);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        DB::transaction(function () use ($request, $kind, $id, $data) {
            $admins = $kind === 'pengguna' ? User::where('role', UserRole::Admin->value)->orderBy('id')->lockForUpdate()->get() : collect();
            $record = $this->find($kind, $id, lock: true);
            $problem = match ($kind) {
                'pengguna' => match (true) {
                    $record->role === UserRole::Admin && $admins->count() <= 1 => 'Admin aktif terakhir tidak dapat dihapus.',
                    $record->isDemo() => 'Akun demo dilindungi dan tidak dapat dihapus.',
                    $record->is($request->user()) => 'Anda tidak dapat menghapus akun yang sedang digunakan.',
                    default => null,
                },
                'inventaris' => $record->borrowings()->wherePivotIn('status', ['pending', 'approved', 'borrowed'])->exists()
                    || $record->damageReports()->whereIn('status', ['reported', 'inspection', 'confirmed', 'follow_up'])->exists()
                    ? 'Selesaikan pengajuan, peminjaman dan penanganan kerusakan yang masih terbuka.' : null,
                'kategori' => $record->types()->exists() ? 'Kategori masih memiliki jenis peralatan aktif.' : null,
                'jenis' => $record->units()->exists() ? 'Jenis masih memiliki unit inventaris aktif.' : null,
            };
            $this->check($problem);
            if ($record instanceof User) {
                $record->remember_token = null;
                if (config('session.driver') === 'database') {
                    DB::connection(config('session.connection'))->table(config('session.table'))->where('user_id', $record->id)->delete();
                }
            }
            $record->forceFill(['deleted_by' => $request->user()->id, 'delete_reason' => $data['reason'] ?? null])->save();
            $record->delete();
            ActivityLog::record($request->user(), $record, 'Data dipindahkan ke pemulihan', 'aktif', 'dihapus', $data['reason'] ?? null);
        }, 3);

        return $this->saved($request, self::ENTITIES[$kind][3], 'Data dihapus dan dapat dipulihkan.');
    }

    public function restore(Request $request, string $kind, int $id): RedirectResponse|JsonResponse
    {
        DB::transaction(function () use ($request, $kind, $id) {
            $record = $this->find($kind, $id, archived: true, lock: true);
            $problem = match ($kind) {
                'pengguna' => User::withTrashed()->whereKeyNot($id)->where(fn ($rows) => $rows->where('email', $record->email)
                    ->when($record->username !== null, fn ($rows) => $rows->orWhere('username', $record->username)))->exists() ? 'Username atau email sudah digunakan.' : null,
                'inventaris' => ! EquipmentType::lockForUpdate()->find($record->equipment_type_id) ? 'Pulihkan jenis peralatan terlebih dahulu.'
                    : (EquipmentUnit::withTrashed()->whereKeyNot($id)->where('code', $record->code)->exists() ? 'Kode inventaris sudah digunakan.' : null),
                'kategori' => Category::withTrashed()->whereKeyNot($id)->where('name', $record->name)->exists() ? 'Nama kategori sudah digunakan.' : null,
                'jenis' => ! Category::lockForUpdate()->find($record->category_id) ? 'Pulihkan kategori induk terlebih dahulu.'
                    : (EquipmentType::withTrashed()->whereKeyNot($id)->where($record->only(['category_id', 'name', 'brand', 'model']))->exists() ? 'Jenis peralatan sudah digunakan.' : null),
            };
            $this->check($problem);
            $record->forceFill(['deleted_by' => null, 'delete_reason' => null]);
            $record->restore();
            ActivityLog::record($request->user(), $record, 'Data dipulihkan', 'dihapus', 'aktif');
        }, 3);

        return $this->saved($request, 'recovery.index', 'Data berhasil dipulihkan.');
    }

    private function authorizeArchive(string $kind): void
    {
        abort_unless(isset(self::ENTITIES[$kind]), 404);
        Gate::authorize(self::ENTITIES[$kind][2]);
        if ($kind !== 'pengguna') {
            Gate::authorize('manage-inventory');
        }
    }

    private function find(string $kind, int $id, bool $archived = false, bool $lock = false): Model
    {
        abort_unless(isset(self::ENTITIES[$kind]), 404);
        $query = self::ENTITIES[$kind][0]::query();

        return $query->when($archived, fn ($rows) => $rows->onlyTrashed())
            ->when($lock, fn ($rows) => $rows->lockForUpdate())->findOrFail($id);
    }

    private function check(?string $problem): void
    {
        if ($problem !== null) {
            throw ValidationException::withMessages(['record' => $problem]);
        }
    }
}
