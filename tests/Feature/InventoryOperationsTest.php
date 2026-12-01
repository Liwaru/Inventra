<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Http\Controllers\ReportController;
use App\Models\ActivityLog;
use App\Models\Borrowing;
use App\Models\BorrowingItem;
use App\Models\Category;
use App\Models\DamageReport;
use App\Models\EquipmentType;
use App\Models\EquipmentUnit;
use App\Models\InboxNotification;
use App\Models\Repair;
use App\Models\User;
use App\Services\AccessMatrix;
use App\Support\SchoolSchedule;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InventoryOperationsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertEmpty(config('database.connections.sqlite.url'));
        $this->artisan('migrate')->assertSuccessful();
        $this->withoutVite();
        Storage::fake('local');
    }

    private function user(UserRole $role): User
    {
        return User::factory()->create(['role' => $role]);
    }

    private function unit(): EquipmentUnit
    {
        $category = Category::firstOrCreate(['name' => 'Proyektor']);
        $type = EquipmentType::firstOrCreate(['category_id' => $category->id, 'name' => 'Proyektor Kelas']);

        return EquipmentUnit::create([
            'equipment_type_id' => $type->id, 'code' => 'QA-'.fake()->unique()->numberBetween(10000, 99999),
            'location' => 'Ruang alat', 'status' => 'available', 'condition' => 'good', 'recorded_on' => '2026-12-01',
        ]);
    }

    public function test_every_workspace_route_requires_a_signed_in_account(): void
    {
        $checked = 0;
        foreach (Route::getRoutes() as $route) {
            if (! in_array('auth', $route->gatherMiddleware(), true)) {
                continue;
            }
            $action = match ($route->getName()) {
                'damage.inspect' => 'confirm',
                'repairs.advance' => 'assign',
                default => 'approve',
            };
            $uri = '/'.preg_replace_callback('/\{([^}]+)\}/', fn ($match) => match ($match[1]) {
                'kind' => 'pengguna',
                'action' => $action,
                default => '1',
            }, $route->uri());
            foreach ($route->methods() as $method) {
                $this->call($method, $uri)->assertRedirect(route('login'));
                $checked++;
            }
        }
        $this->assertGreaterThan(60, $checked);
    }

    public function test_inventory_admin_can_manage_taxonomy_units_and_photos(): void
    {
        $this->actingAs($this->user(UserRole::Admin));
        $this->get(route('inventory.index'))->assertOk()->assertSee('Tidak ada peralatan');
        $this->post(route('taxonomy.category.store'), ['name' => 'Proyektor'])->assertRedirect(route('taxonomy.index'));
        $category = Category::sole();
        $this->put(route('taxonomy.category.update', $category), ['name' => 'Presentasi'])->assertRedirect(route('taxonomy.index'));
        $this->post(route('taxonomy.type.store'), [
            'name' => 'Proyektor Kelas', 'category_id' => $category->id, 'brand' => 'Epson', 'model' => 'EB-1',
        ])->assertRedirect(route('taxonomy.index'));
        $type = EquipmentType::sole();
        $this->get(route('taxonomy.index'))->assertOk()->assertSee('Proyektor Kelas');
        $this->get(route('inventory.create'))->assertOk()->assertSee('Kode inventaris');
        $data = [
            'equipment_type_id' => $type->id, 'code' => 'QA-001', 'location' => 'Ruang alat',
            'condition' => 'good', 'recorded_on' => '2026-12-01',
        ];
        $this->post(route('inventory.store'), [])->assertSessionHasErrors(['equipment_type_id', 'code', 'location']);
        $this->post(route('inventory.store'), $data + ['photo' => UploadedFile::fake()->create('tidak-valid.svg', 1)])
            ->assertSessionHasErrors('photo');
        $photo = UploadedFile::fake()->createWithContent('uji.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aY1sAAAAASUVORK5CYII='
        ));
        $this->post(route('inventory.store'), $data + ['photo' => $photo])->assertSessionHasNoErrors()->assertRedirect();
        $unit = EquipmentUnit::sole();
        Storage::disk('local')->assertExists($unit->photo_path);
        $this->get(route('inventory.photo', $unit))->assertOk();
        $this->post(route('inventory.store'), $data)->assertSessionHasErrors('code');
        $data['location'] = 'Ruang media';
        $this->put(route('inventory.update', $unit), $data)->assertRedirect(route('inventory.show', $unit));
        $this->get(route('inventory.index', ['category' => $category->id, 'status' => 'available', 'q' => 'Proyektor']))
            ->assertOk()->assertSee('Ruang media');
        $this->get(route('inventory.index', ['q' => 'Tidak ditemukan']))->assertOk()->assertDontSee('QA-001');
        $this->post(route('inventory.deactivate', $unit))->assertRedirect(route('inventory.show', $unit));
        $this->assertSame('inactive', $unit->fresh()->status);
        $this->get(route('inventory.show', $unit))->assertOk()->assertSee('Alat dinonaktifkan');
        $this->assertDatabaseCount('equipment_units', 1);
    }

    public function test_catalog_and_inventory_authorizations_are_enforced(): void
    {
        $unit = $this->unit();
        $this->actingAs($this->user(UserRole::Peminjam))->get(route('catalog.index'))->assertOk()->assertSee($unit->code);
        $this->get(route('catalog.show', $unit))->assertOk()->assertSee($unit->location);
        $this->post(route('inventory.store'), [])->assertForbidden();
        $this->actingAs($this->user(UserRole::KepalaSekolah))->get(route('inventory.show', $unit))->assertOk();
        $this->post(route('inventory.deactivate', $unit))->assertForbidden();
        $this->actingAs($this->user(UserRole::Petugas))->get(route('taxonomy.index'))->assertForbidden();
    }

    public function test_loans_validate_dates_scope_and_conflicts_then_record_late_return(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 03:00:00', 'UTC'));
        $unit = $this->unit();
        $borrower = $this->user(UserRole::Peminjam);
        $other = $this->user(UserRole::Peminjam);
        $officer = $this->user(UserRole::Petugas);
        $period = ['purpose' => 'Pelajaran', 'school_date' => '2026-12-01', 'start_session' => 2, 'end_session' => 3];
        $this->actingAs($borrower)->get(route('borrowings.create', $unit))->assertOk()->assertSee('Keperluan peminjaman');
        $this->post(route('borrowings.store', $unit), array_replace($period, ['end_session' => 1]))
            ->assertSessionHasErrors('end_session');
        $this->post(route('borrowings.store', $unit), $period)->assertSessionHasNoErrors();
        $loan = Borrowing::sole();
        $this->post(route('borrowings.store', $unit), $period)->assertSessionHasErrors('unit');
        $this->post(route('borrowings.transition', [$loan, 'approve']))->assertForbidden();

        $this->actingAs($other)->get(route('borrowings.show', $loan))->assertNotFound();
        $this->post(route('borrowings.store', $unit), $period)->assertSessionHasNoErrors();
        $competing = Borrowing::where('borrower_id', $other->id)->sole();

        $this->actingAs($officer)->post(route('borrowings.transition', [$loan, 'approve']))->assertSessionHasNoErrors();
        $this->post(route('borrowings.transition', [$competing, 'approve']))->assertSessionHasErrors('unit');
        $this->post(route('borrowings.transition', [$competing, 'reject']), ['reason' => 'Unit telah dipesan'])
            ->assertSessionHasNoErrors();
        $this->assertSame('rejected', $competing->fresh()->status);

        $this->post(route('borrowings.transition', [$loan, 'handover']), ['condition' => 'minor'])->assertSessionHasErrors('condition');
        $this->post(route('borrowings.transition', [$loan, 'handover']), ['condition' => 'good'])->assertSessionHasNoErrors();
        $this->assertSame('borrowed', $unit->fresh()->status);
        $this->travel(1)->days();
        $this->get(route('borrowings.index', ['late' => 1]))->assertOk()->assertSee('Terlambat');
        $this->post(route('borrowings.transition', [$loan, 'return']), ['condition' => 'good', 'notes' => 'Diperiksa'])
            ->assertSessionHasNoErrors();
        $this->assertSame('available', $unit->fresh()->status);
        $this->assertSame($officer->id, $loan->fresh()->returned_by);
        $this->assertFalse($loan->fresh()->isLate());
        $this->assertTrue($loan->items()->sole()->wasReturnedLate($loan));
        $this->post(route('borrowings.transition', [$loan, 'return']), ['condition' => 'good'])->assertSessionHasErrors('action');
        $this->post(route('borrowings.transition', [$loan, 'approve']))->assertSessionHasErrors('action');
        $this->assertDatabaseHas('inbox_notifications', ['user_id' => $borrower->id, 'title' => 'Pengembalian berhasil']);
    }

    public function test_damage_workflow_keeps_unit_blocked_until_officer_passes_inspection(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 03:00:00', 'UTC'));
        $unit = $this->unit();
        $borrower = $this->user(UserRole::Peminjam);
        $other = $this->user(UserRole::Peminjam);
        $officer = $this->user(UserRole::Petugas);
        $principal = $this->user(UserRole::KepalaSekolah);
        $admin = $this->user(UserRole::Admin);
        $this->actingAs($borrower)->post(route('borrowings.store', $unit), [
            'purpose' => 'Pelajaran', 'school_date' => '2026-12-01', 'start_session' => 2, 'end_session' => 3,
        ])->assertSessionHasNoErrors();
        $loan = Borrowing::sole();
        $this->actingAs($officer)->post(route('borrowings.transition', [$loan, 'approve']))->assertSessionHasNoErrors();
        $this->post(route('borrowings.transition', [$loan, 'handover']), ['condition' => 'good'])->assertSessionHasNoErrors();
        $damage = ['borrowing_id' => $loan->id, 'kind' => 'Kabel longgar', 'description' => 'Koneksi lepas saat digunakan'];
        $this->actingAs($other)->post(route('damage.store'), $damage)->assertNotFound();
        $this->actingAs($borrower)->post(route('damage.store'), $damage)->assertSessionHasNoErrors();
        $report = DamageReport::sole();
        $this->assertSame('good', $unit->fresh()->condition);
        $this->actingAs($other)->get(route('damage.show', $report))->assertNotFound();
        $this->actingAs($officer)->post(route('damage.inspect', [$report, 'start']))->assertSessionHasNoErrors();
        $this->post(route('damage.inspect', [$report, 'confirm']), ['condition' => 'minor', 'notes' => 'Pin longgar'])
            ->assertSessionHasNoErrors();
        $this->assertSame('borrowed', $unit->fresh()->status);
        $this->assertDatabaseHas('inbox_notifications', ['user_id' => $principal->id, 'title' => 'Kerusakan alat terverifikasi']);
        $this->post(route('borrowings.transition', [$loan, 'return']), ['condition' => 'minor', 'notes' => 'Masih longgar'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseCount('damage_reports', 1);
        $this->assertSame('repair', $unit->fresh()->status);
        $this->actingAs($borrower)->post(route('borrowings.store', $unit), [
            'purpose' => 'Uji', 'school_date' => '2026-12-01', 'start_session' => 2, 'end_session' => 3,
        ])->assertSessionHasErrors('unit');

        $this->actingAs($admin)->post(route('repairs.store', $report), ['assignee_id' => $officer->id, 'problem' => 'Konektor lepas'])
            ->assertSessionHasNoErrors();
        $repair = Repair::sole();
        $this->post(route('repairs.advance', [$repair, 'start']))->assertSessionHasNoErrors();
        $this->post(route('repairs.advance', [$repair, 'submit']), ['work_done' => 'Pasang ulang konektor'])->assertSessionHasNoErrors();
        $this->post(route('repairs.advance', [$repair, 'pass']), ['inspection_notes' => 'Tes'])->assertForbidden();
        $this->actingAs($principal)->get(route('repairs.show', $repair))->assertOk()->assertSee('Menunggu Pemeriksaan');
        $this->post(route('repairs.advance', [$repair, 'pass']), ['inspection_notes' => 'Tes'])->assertForbidden();
        $this->actingAs($officer)->post(route('repairs.advance', [$repair, 'fail']), ['inspection_notes' => 'Belum stabil'])->assertSessionHasNoErrors();
        $this->assertSame('repair', $unit->fresh()->status);
        $this->post(route('repairs.advance', [$repair, 'submit']), ['work_done' => 'Konektor diganti', 'cost' => '1000.25'])->assertSessionHasNoErrors();
        $this->post(route('repairs.advance', [$repair, 'pass']), ['inspection_notes' => 'Stabil dan layak'])->assertSessionHasNoErrors();
        $this->assertSame('available', $unit->fresh()->status);
        $this->assertSame('good', $unit->fresh()->condition);
        $this->assertSame('completed', $report->fresh()->status);
        $this->assertSame('1000.25', $repair->fresh()->cost);
        $this->assertDatabaseHas('activity_logs', ['subject' => 'Repair', 'subject_id' => $repair->id, 'details' => 'Belum stabil']);
        $this->assertDatabaseHas('inbox_notifications', ['user_id' => $principal->id, 'title' => 'Perbaikan selesai']);
    }

    public function test_damaged_return_without_existing_report_opens_confirmed_damage_and_preserves_unit(): void
    {
        $unit = $this->unit();
        $unit->update(['status' => 'borrowed']);
        $loan = Borrowing::create([
            'borrower_id' => $this->user(UserRole::Peminjam)->id, 'equipment_unit_id' => $unit->id,
            'purpose' => 'Pelajaran', 'starts_at' => now()->subHour(), 'due_at' => now()->addHour(), 'status' => 'borrowed',
        ]);
        $loan->items()->create(['equipment_unit_id' => $unit->id, 'status' => 'borrowed']);
        $this->actingAs($this->user(UserRole::Petugas))->post(route('borrowings.transition', [$loan, 'return']), [
            'condition' => 'major', 'notes' => 'Lensa pecah',
        ])->assertSessionHasNoErrors();
        $this->assertSame('repair', $unit->fresh()->status);
        $this->assertDatabaseHas('damage_reports', ['borrowing_id' => $loan->id, 'status' => 'confirmed', 'confirmed_condition' => 'major']);
        $this->assertSame('returned', $loan->fresh()->status);
    }

    public function test_notifications_are_persisted_deduplicated_and_owner_scoped(): void
    {
        $borrower = $this->user(UserRole::Peminjam);
        $officer = $this->user(UserRole::Petugas);
        $principal = $this->user(UserRole::KepalaSekolah);
        $unit = $this->unit();
        $unit->update(['status' => 'borrowed']);
        $loan = Borrowing::create([
            'borrower_id' => $borrower->id, 'equipment_unit_id' => $unit->id, 'purpose' => 'Uji',
            'starts_at' => now()->subHour(), 'due_at' => now()->addHour(), 'status' => 'borrowed',
        ]);
        $loan->items()->create(['equipment_unit_id' => $unit->id, 'status' => 'borrowed']);

        $this->artisan('inventra:reminders')->assertSuccessful();
        $this->artisan('inventra:reminders')->assertSuccessful();
        $this->assertDatabaseCount('inbox_notifications', 2);
        $notice = InboxNotification::where('user_id', $borrower->id)->sole();
        $this->actingAs($principal)->post(route('inbox.read', $notice))->assertNotFound();
        $this->actingAs($borrower)->get(route('inbox.index', ['unread' => 1]))
            ->assertOk()->assertSee('Pengingat pengembalian')->assertDontSee('Pengembalian perlu diperiksa');
        $this->post(route('inbox.read', $notice))->assertRedirect();
        $this->assertNotNull($notice->fresh()->read_at);
        $this->actingAs($officer)->get(route('inbox.index'))->assertOk()->assertSee('Pengembalian perlu diperiksa');
        $this->post(route('inbox.read-all'))->assertRedirect();
        $this->assertSame(0, InboxNotification::whereNull('read_at')->count());
    }

    public function test_dashboard_counts_and_all_report_formats_use_filtered_database_rows(): void
    {
        $unit = $this->unit();
        $unit->update(['code' => '=2+2']);
        $borrower = $this->user(UserRole::Peminjam);
        $principal = $this->user(UserRole::KepalaSekolah);
        $officer = $this->user(UserRole::Petugas);
        $borrowed = Borrowing::create([
            'borrower_id' => $borrower->id, 'equipment_unit_id' => $unit->id, 'purpose' => 'Uji',
            'starts_at' => now()->subHours(3), 'due_at' => now()->subHour(), 'status' => 'returned',
            'returned_at' => now(), 'return_condition' => 'minor', 'returned_by' => $officer->id,
        ]);
        $borrowed->items()->create([
            'equipment_unit_id' => $unit->id, 'status' => 'returned', 'returned_at' => $borrowed->returned_at,
            'return_condition' => 'minor', 'returned_by' => $officer->id,
        ]);

        $this->actingAs($borrower)->get(route('dashboard.peminjam'))->assertOk()
            ->assertViewHas('metrics', fn ($metrics) => $metrics['Total peminjaman saya'] === 1 && $metrics['Sudah dikembalikan'] === 1);
        $this->get(route('reports.index'))->assertForbidden();
        $this->actingAs($principal)->get(route('dashboard.kepala_sekolah'))->assertOk()
            ->assertViewHas('trend', fn ($trend) => array_sum($trend) === 1);
        foreach (array_keys(ReportController::REPORTS) as $type) {
            $this->get(route('reports.index', ['type' => $type]))->assertOk();
        }

        $date = $borrowed->returned_at->timezone('Asia/Jakarta')->format('Y-m-d');
        $filter = [
            'type' => 'pengembalian', 'condition' => 'minor',
            'from' => $date, 'to' => $date, 'q' => '=2+2',
            'category' => $unit->type->category_id, 'status' => 'returned',
        ];
        $this->get(route('reports.index', $filter))->assertOk()->assertSee('Total hasil: 1')->assertSee('Terlambat');
        $this->get(route('reports.index', array_replace($filter, ['condition' => 'good'])))->assertOk()->assertSee('Total hasil: 0');
        $this->get(route('reports.index', $filter + ['format' => 'print']))->assertOk()->assertSee('=2+2');
        $csv = $this->get(route('reports.index', $filter + ['format' => 'csv']))->assertOk()->assertDownload('inventra-pengembalian.csv');
        $this->assertStringContainsString("'=2+2", $csv->streamedContent());
    }

    public function test_irreparable_unit_cannot_be_borrowed_but_can_be_retired_without_deleting_history(): void
    {
        $unit = $this->unit();
        $unit->update(['status' => 'repair', 'condition' => 'major']);
        $officer = $this->user(UserRole::Petugas);
        $admin = $this->user(UserRole::Admin);
        $report = DamageReport::create([
            'equipment_unit_id' => $unit->id, 'reporter_id' => $officer->id,
            'kind' => 'Tidak berfungsi', 'description' => 'Uji', 'status' => 'confirmed', 'reported_at' => now(),
        ]);
        $this->actingAs($admin)->post(route('inventory.deactivate', $unit))->assertSessionHasErrors('unit');
        $this->post(route('repairs.store', $report), ['assignee_id' => $officer->id, 'problem' => 'Uji perbaikan'])
            ->assertSessionHasNoErrors();
        $repair = Repair::sole();
        $this->actingAs($officer)->post(route('repairs.advance', [$repair, 'start']))->assertSessionHasNoErrors();
        $this->post(route('repairs.advance', [$repair, 'submit']), ['work_done' => 'Periksa komponen'])->assertSessionHasNoErrors();
        $this->post(route('repairs.advance', [$repair, 'irreparable']), ['inspection_notes' => 'Tidak dapat diperbaiki'])
            ->assertSessionHasNoErrors();
        $this->assertSame('repair', $unit->fresh()->status);
        $this->assertSame('irreparable', $repair->fresh()->status);
        $this->actingAs($admin)->post(route('inventory.deactivate', $unit))->assertSessionHasNoErrors();
        $this->assertSame('inactive', $unit->fresh()->status);
        $this->assertDatabaseCount('damage_reports', 1);
        $this->assertDatabaseCount('repairs', 1);
        $this->actingAs($this->user(UserRole::Peminjam))->get(route('catalog.show', $unit))->assertNotFound();
    }

    public function test_inventory_history_enforces_foreign_keys_and_status_constraints(): void
    {
        $unit = $this->unit();
        try {
            $unit->update(['equipment_type_id' => 999999]);
            $this->fail('Foreign key accepted an equipment type that does not exist.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('FOREIGN KEY', $exception->getMessage());
        }
        $unit->refresh();
        $this->expectException(QueryException::class);
        $unit->update(['status' => 'invalid-status']);
    }

    public function test_cart_and_atomic_approval_reject_one_conflict_without_partial_changes(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 03:00:00', 'UTC'));
        $units = collect([$this->unit(), $this->unit(), $this->unit()]);
        $ids = $units->pluck('id')->all();
        [$first, $second, $third] = $units->all();
        $borrower = $this->user(UserRole::Peminjam);
        $other = $this->user(UserRole::Peminjam);
        $officer = $this->user(UserRole::Petugas);
        $period = ['purpose' => 'QA tiga alat', 'school_date' => '2026-12-01', 'start_session' => 2, 'end_session' => 3];

        $this->actingAs($borrower)->get(route('borrowings.cart'))->assertOk()->assertSee('Daftar peminjaman masih kosong');
        $this->post(route('borrowings.cart.submit'), $period)->assertSessionHasErrors('unit_ids');
        $third->update(['status' => 'repair', 'condition' => 'minor']);
        $this->post(route('borrowings.cart.add', $third))->assertSessionHasErrors('unit');
        $third->update(['status' => 'available', 'condition' => 'good']);
        foreach ($units as $unit) {
            $this->post(route('borrowings.cart.add', $unit))->assertSessionHasNoErrors();
        }
        $this->post(route('borrowings.cart.add', $first))->assertSessionHasNoErrors();
        $this->get(route('borrowings.cart'))->assertOk()->assertSee('3 unit dipilih');
        $this->assertDatabaseCount('borrowings', 0);
        $this->delete(route('borrowings.cart.remove', $third))->assertRedirect(route('borrowings.cart'));
        $this->post(route('borrowings.cart.submit'), $period + ['unit_ids' => $ids])->assertSessionHasErrors('unit');
        $this->post(route('borrowings.cart.add', $third))->assertSessionHasNoErrors();
        $this->post(route('borrowings.cart.submit'), $period + ['unit_ids' => [$first->id, $first->id]])->assertSessionHasErrors('unit_ids.0');
        $this->post(route('borrowings.cart.submit'), array_replace($period, ['end_session' => 1]) + ['unit_ids' => $ids])->assertSessionHasErrors('end_session');
        $third->update(['status' => 'repair']);
        $this->post(route('borrowings.cart.submit'), $period + ['unit_ids' => $ids])->assertSessionHasErrors('unit');
        $this->assertDatabaseCount('borrowings', 0);
        $this->assertDatabaseCount('borrowing_items', 0);
        $third->update(['status' => 'available']);
        $this->post(route('borrowings.cart.submit'), $period + ['unit_ids' => $ids])->assertSessionHasNoErrors();
        $loan = Borrowing::sole();
        $this->assertSame(3, $loan->items()->count());
        $this->get(route('borrowings.cart'))->assertOk()->assertSee('Daftar peminjaman masih kosong');

        $this->actingAs($other)->get(route('borrowings.show', $loan))->assertNotFound();
        $this->post(route('borrowings.store', $second), $period)->assertSessionHasNoErrors();
        $conflict = Borrowing::where('borrower_id', $other->id)->sole();
        $this->actingAs($officer)->post(route('borrowings.transition', [$conflict, 'approve']))->assertSessionHasNoErrors();
        $this->post(route('borrowings.transition', [$loan, 'approve']))->assertSessionHasErrors('unit');
        $this->post(route('borrowings.transition', [$loan, 'handover']), [
            'item_id' => $conflict->items()->sole()->id, 'condition' => 'good',
        ])->assertSessionHasErrors('item_id');
        $this->assertSame('pending', $loan->fresh()->status);
        $this->assertSame(['pending'], $loan->items()->distinct()->pluck('status')->all());
        $this->assertSame(['available'], EquipmentUnit::whereKey($ids)->distinct()->pluck('status')->all());
        $this->actingAs($borrower)->post(route('borrowings.store', $second), $period)->assertSessionHasErrors('unit');
        $this->assertDatabaseCount('borrowings', 2);
    }

    public function test_partial_returns_damage_reports_and_statistics_follow_the_individual_unit(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 03:00:00', 'UTC'));
        $units = collect([$this->unit(), $this->unit(), $this->unit()]);
        $ids = $units->pluck('id')->all();
        $borrower = $this->user(UserRole::Peminjam);
        $officer = $this->user(UserRole::Petugas);
        $head = $this->user(UserRole::KepalaSekolah);
        $admin = $this->user(UserRole::Admin);
        $period = ['purpose' => 'QA', 'school_date' => '2026-12-01', 'start_session' => 2, 'end_session' => 3, 'unit_ids' => $ids];
        $this->actingAs($borrower)->withSession(['borrowing.unit_ids' => $ids])
            ->post(route('borrowings.cart.submit'), $period)->assertSessionHasNoErrors();
        $loan = Borrowing::sole();
        [$projector, $speaker, $cable] = $loan->items()->orderBy('id')->get()->all();
        $this->actingAs($head)->post(route('borrowings.transition', [$loan, 'approve']))->assertForbidden();
        $this->actingAs($officer)->post(route('borrowings.transition', [$loan, 'approve']))->assertSessionHasNoErrors();
        $this->post(route('borrowings.transition', [$loan, 'handover']), ['condition' => 'good'])->assertSessionHasErrors('item_id');
        foreach ([$projector, $speaker, $cable] as $item) {
            $this->post(route('borrowings.transition', [$loan, 'handover']), ['item_id' => $item->id, 'condition' => 'good', 'notes' => 'Catatan unit'])
                ->assertSessionHasNoErrors();
        }
        $this->assertSame(3, $loan->items()->where('handed_over_by', $officer->id)->whereNotNull('handed_over_at')->count());
        $this->actingAs($borrower)->get(route('dashboard.peminjam'))->assertOk()->assertViewHas('metrics', fn ($values) => $values['Peminjaman aktif'] === 1 && $values['Unit sedang dipinjam'] === 3);

        $foreignUnit = $this->unit();
        $damage = ['borrowing_id' => $loan->id, 'kind' => 'Konektor', 'description' => 'Uji laporan unit'];
        $this->post(route('damage.store'), $damage + ['equipment_unit_id' => $foreignUnit->id])->assertSessionHasErrors('equipment_unit_id');
        $this->post(route('damage.store'), $damage + ['equipment_unit_id' => $speaker->equipment_unit_id])->assertSessionHasNoErrors();
        $report = DamageReport::sole();
        $this->actingAs($officer)->post(route('damage.inspect', [$report, 'start']))->assertSessionHasNoErrors();
        $this->post(route('damage.inspect', [$report, 'confirm']), ['condition' => 'minor', 'notes' => 'Terverifikasi'])->assertSessionHasNoErrors();
        $this->assertSame('good', $projector->unit->fresh()->condition);
        $this->post(route('borrowings.transition', [$loan, 'return']), ['item_id' => $projector->id, 'condition' => 'good'])->assertSessionHasNoErrors();
        $this->post(route('borrowings.transition', [$loan, 'return']), ['item_id' => $speaker->id, 'condition' => 'minor'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('damage_reports', 1);
        $this->assertSame('repair', $speaker->unit->fresh()->status);
        $this->assertSame('available', $projector->unit->fresh()->status);
        $this->assertSame('borrowed', $cable->unit->fresh()->status);
        $this->assertSame('partial_return', $loan->fresh()->displayStatus());
        $this->get(route('borrowings.index', ['status' => 'partial_return']))->assertOk()->assertSee('Sebagian Dikembalikan');
        $this->post(route('borrowings.transition', [$loan, 'return']), ['item_id' => $projector->id, 'condition' => 'good'])->assertSessionHasErrors('action');
        $this->assertSame(2, InboxNotification::where('user_id', $borrower->id)->where('title', 'Pengembalian sebagian')->count());
        $this->actingAs($head)->get(route('reports.index', ['type' => 'peminjaman']))->assertOk()->assertSee('Total hasil: 1')->assertSee($speaker->unit->code);
        $this->get(route('reports.index', ['type' => 'pengembalian']))->assertOk()->assertSee('2 unit · 1 pengajuan');
        $this->travel(1)->days();
        $this->get(route('reports.index', ['type' => 'keterlambatan']))->assertOk()->assertSee('1 unit · 1 pengajuan')->assertSee($cable->unit->code);
        $this->actingAs($officer)->post(route('borrowings.transition', [$loan, 'return']), ['item_id' => $cable->id, 'condition' => 'good'])->assertSessionHasNoErrors();
        $this->assertSame('returned', $loan->fresh()->status);
        $this->assertFalse($cable->fresh()->isLate($loan));
        $this->assertTrue($cable->fresh()->wasReturnedLate($loan));
        $this->assertSame('available', $cable->unit->fresh()->status);
        $this->actingAs($borrower)->post(route('borrowings.store', $speaker->unit), ['purpose' => 'Uji', 'school_date' => '2026-12-02', 'start_session' => 4, 'end_session' => 5])->assertSessionHasErrors('unit');
        $this->actingAs($admin)->post(route('repairs.store', $report), ['assignee_id' => $officer->id, 'problem' => 'Uji'])->assertSessionHasNoErrors();
        $repair = Repair::sole();
        $this->actingAs($officer)->post(route('repairs.advance', [$repair, 'start']))->assertSessionHasNoErrors();
        $this->post(route('repairs.advance', [$repair, 'submit']), ['work_done' => 'Konektor diganti'])->assertSessionHasNoErrors();
        $this->post(route('repairs.advance', [$repair, 'pass']), ['inspection_notes' => 'Layak'])->assertSessionHasNoErrors();
        $this->assertSame('available', $speaker->unit->fresh()->status);
        $this->assertSame('good', $speaker->unit->fresh()->condition);
        $this->assertDatabaseHas('inbox_notifications', ['user_id' => $head->id, 'title' => 'Perbaikan selesai']);
    }

    public function test_legacy_borrowing_backfill_keeps_history_and_is_idempotent(): void
    {
        $unit = $this->unit();
        $borrower = $this->user(UserRole::Peminjam);
        $officer = $this->user(UserRole::Petugas);
        $loan = Borrowing::create([
            'borrower_id' => $borrower->id, 'equipment_unit_id' => $unit->id, 'purpose' => 'QA lama',
            'starts_at' => now()->subHours(3), 'due_at' => now()->subHour(), 'status' => 'returned',
            'handed_over_by' => $officer->id, 'handed_over_at' => now()->subHours(2), 'initial_condition' => 'good',
            'returned_by' => $officer->id, 'returned_at' => now(), 'return_condition' => 'minor', 'return_notes' => 'Catatan lama',
        ]);
        $migration = require database_path('migrations/2026_12_01_000400_create_borrowing_items.php');
        $migration->up();
        $migration->up();
        $this->assertDatabaseCount('borrowings', 1);
        $item = $loan->items()->sole();
        $this->assertSame($unit->id, $item->equipment_unit_id);
        $this->assertSame('Catatan lama', $item->return_notes);
        $this->assertSame('minor', $item->return_condition);
        $this->assertTrue($item->returned_at->equalTo($loan->fresh()->returned_at));
        $this->actingAs($borrower)->get(route('borrowings.show', $loan))->assertOk()->assertSee('Catatan lama')->assertSee($unit->code);
    }

    public function test_partial_handover_can_close_after_uncollected_unit_is_released(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 03:00:00', 'UTC'));
        $first = $this->unit();
        $second = $this->unit();
        $ids = [$first->id, $second->id];
        $borrower = $this->user(UserRole::Peminjam);
        $officer = $this->user(UserRole::Petugas);
        $this->actingAs($borrower)->withSession(['borrowing.unit_ids' => $ids])
            ->post(route('borrowings.cart.submit'), [
                'unit_ids' => $ids, 'purpose' => 'Uji', 'school_date' => '2026-12-01', 'start_session' => 2, 'end_session' => 3,
            ])->assertSessionHasNoErrors();
        $loan = Borrowing::sole();
        [$handed, $uncollected] = $loan->items()->orderBy('id')->get()->all();
        $this->actingAs($officer)->post(route('borrowings.transition', [$loan, 'approve']))->assertSessionHasNoErrors();
        $this->post(route('borrowings.transition', [$loan, 'handover']), ['item_id' => $handed->id, 'condition' => 'good'])->assertSessionHasNoErrors();
        $this->assertSame('partial_handover', $loan->fresh()->displayStatus());
        $this->post(route('borrowings.transition', [$loan, 'return']), ['item_id' => $handed->id, 'condition' => 'good'])->assertSessionHasNoErrors();
        $this->assertSame('partial_return', $loan->fresh()->displayStatus());
        $this->post(route('borrowings.transition', [$loan, 'release']), ['item_id' => $uncollected->id])->assertSessionHasNoErrors();
        $this->assertSame('returned', $loan->fresh()->status);
        $this->assertSame('cancelled', $uncollected->fresh()->status);
        $this->assertSame('available', $second->fresh()->status);
    }

    public function test_admin_can_manage_operational_users_while_existing_demo_accounts_are_protected(): void
    {
        $demo = User::factory()->create(['username' => 'kepala sekolah', 'role' => UserRole::KepalaSekolah]);
        $original = $demo->fresh()->getAttributes();
        $officer = $this->user(UserRole::Petugas);
        $admin = $this->user(UserRole::Admin);
        $this->actingAs($officer)->get(route('users.index'))->assertForbidden();
        $this->put(route('users.update', $admin), [])->assertForbidden();
        $this->actingAs($admin)->get(route('users.index'))->assertOk()->assertSee('Detail')->assertDontSee('Akun demo');
        $this->get(route('users.edit', $demo))->assertOk()->assertSee('Akun demo dilindungi');
        $this->put(route('users.update', $demo), ['role' => 'admin'])->assertForbidden();
        $this->assertSame($original, $demo->fresh()->getAttributes());

        $profile = ['name' => 'Akun QA Baru', 'username' => 'akun-qa', 'email' => 'akun-qa@example.test', 'role' => 'peminjam'];
        $this->post(route('users.store'), $profile + [
            'password' => 'kata-sandi-aman', 'password_confirmation' => 'kata-sandi-aman', 'is_admin' => true,
        ])->assertRedirect(route('users.index'));
        $created = User::where('username', 'akun-qa')->sole();
        $this->assertTrue(Hash::check('kata-sandi-aman', $created->password));
        $this->assertSame(UserRole::Peminjam, $created->role);
        $hash = $created->password;
        $this->put(route('users.update', $created), $profile + ['password' => 'pengganti'])->assertSessionHasErrors('password');
        $this->put(route('users.update', $created), array_replace($profile, ['name' => 'Akun QA Disunting']))->assertRedirect(route('users.index'));
        $this->assertSame($hash, $created->fresh()->password);
    }

    public function test_official_bell_times_and_inclusive_reservations(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 07:00:00', 'Asia/Jakarta'));
        $unit = $this->unit();
        $first = $this->user(UserRole::Peminjam);
        $second = $this->user(UserRole::Peminjam);
        $officer = $this->user(UserRole::Petugas);
        $schedule = ['purpose' => 'Uji sesi', 'school_date' => '2026-12-01', 'start_session' => 1, 'end_session' => 2];
        $this->actingAs($first)->post(route('borrowings.store', $unit), $schedule)->assertSessionHasNoErrors();
        $firstLoan = Borrowing::where('borrower_id', $first->id)->sole();
        $this->assertSame('2026-12-01 00:30:00', $firstLoan->starts_at->toDateTimeString());
        $this->assertSame('2026-12-01 03:10:00', $firstLoan->due_at->toDateTimeString());
        $this->assertSame('2026-12-01', $firstLoan->school_date->toDateString());
        $this->assertSame('Sesi 1–2', SchoolSchedule::rangeLabel($firstLoan));
        $this->assertStringContainsString('10:10 WIB', SchoolSchedule::dueLabel($firstLoan));
        $fullDay = SchoolSchedule::fromInput(array_replace($schedule, ['end_session' => 5]));
        $this->assertSame('00:30', $fullDay['starts_at']->format('H:i'));
        $this->assertSame('08:10', $fullDay['due_at']->format('H:i'));

        $this->actingAs($second)->post(route('borrowings.store', $unit), array_replace($schedule, ['start_session' => 2, 'end_session' => 3]))->assertSessionHasNoErrors();
        $shared = Borrowing::where('borrower_id', $second->id)->sole();
        $this->post(route('borrowings.store', $unit), array_replace($schedule, ['start_session' => 4, 'end_session' => 5]))->assertSessionHasNoErrors();
        $disjoint = Borrowing::where('start_session', 4)->sole();

        $this->actingAs($officer)->post(route('borrowings.transition', [$firstLoan, 'approve']))->assertSessionHasNoErrors();
        $this->post(route('borrowings.transition', [$shared, 'approve']))->assertSessionHasErrors('unit');
        $this->post(route('borrowings.transition', [$disjoint, 'approve']))->assertSessionHasNoErrors();
        $this->get(route('borrowings.show', $firstLoan))->assertOk()->assertSee('Belum Mulai');
        $this->post(route('borrowings.transition', [$firstLoan, 'handover']), ['condition' => 'good'])->assertSessionHasErrors('action');
        $this->expectException(\InvalidArgumentException::class);
        SchoolSchedule::fromInput(array_replace($schedule, ['end_session' => 6]));
    }

    public function test_exact_deadline_and_partial_return_keep_only_outstanding_units_late(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 07:30:00', 'Asia/Jakarta'));
        $units = [$this->unit(), $this->unit()];
        $ids = array_map(fn ($unit) => $unit->id, $units);
        $borrower = $this->user(UserRole::Peminjam);
        $officer = $this->user(UserRole::Petugas);
        $this->actingAs($borrower)->withSession(['borrowing.unit_ids' => $ids])->post(route('borrowings.cart.submit'), [
            'purpose' => 'QA batas detik', 'school_date' => '2026-12-01', 'start_session' => 1, 'end_session' => 2, 'unit_ids' => $ids,
        ])->assertSessionHasNoErrors();
        $loan = Borrowing::sole();
        [$first, $second] = $loan->items()->orderBy('id')->get()->all();
        $this->actingAs($officer)->post(route('borrowings.transition', [$loan, 'approve']))->assertSessionHasNoErrors();
        foreach ([$first, $second] as $item) {
            $this->post(route('borrowings.transition', [$loan, 'handover']), ['condition' => 'good', 'item_id' => $item->id])->assertSessionHasNoErrors();
        }
        $this->get(route('borrowings.show', $loan))->assertOk()->assertSee('Berlangsung');
        $this->travelTo(Carbon::parse('2026-12-01 10:10:00', 'Asia/Jakarta'));
        $this->assertFalse($loan->fresh()->isLate());
        $this->assertSame(0, Borrowing::late()->count());
        $this->get(route('borrowings.show', $loan))->assertOk()->assertSee('Menunggu Pengembalian');
        $this->post(route('borrowings.transition', [$loan, 'return']), ['condition' => 'good', 'item_id' => $first->id])->assertSessionHasNoErrors();
        $this->assertFalse($first->fresh()->wasReturnedLate($loan));

        $this->travel(1)->seconds();
        $this->assertFalse($first->fresh()->isLate($loan));
        $this->assertTrue($second->fresh()->isLate($loan));
        $this->assertSame(1, Borrowing::late()->count());
        $this->get(route('borrowings.show', $loan))->assertOk()->assertSee('Sebagian Dikembalikan')->assertSee('Terlambat');
        $this->get(route('dashboard.petugas'))->assertOk()->assertViewHas('sessionReturns', fn ($counts) => $counts->all() === [2 => 1])
            ->assertViewHas('metrics', fn ($metrics) => $metrics['Unit belum kembali dan terlambat'] === 1
                && $metrics['Dijadwalkan kembali hari ini'] === 1 && $metrics['Unit dikembalikan hari ini'] === 1);
        $this->post(route('borrowings.transition', [$loan, 'return']), ['condition' => 'good', 'item_id' => $second->id])->assertSessionHasNoErrors();
        $this->assertFalse($second->fresh()->isLate($loan));
        $this->assertTrue($second->fresh()->wasReturnedLate($loan));
        $this->assertSame(0, Borrowing::late()->count());
    }

    public function test_school_breaks_and_date_rollover_follow_jakarta_time(): void
    {
        $sessions = SchoolSchedule::sessions();
        $loan = new Borrowing(SchoolSchedule::fromInput(['school_date' => '2026-12-01', 'start_session' => 1, 'end_session' => 5]));
        foreach (['08:50:00' => 2, '10:10:00' => null, '10:39:59' => null, '10:40:00' => 3, '12:00:00' => null, '12:29:59' => null, '12:30:00' => 4, '13:50:00' => 5, '15:10:00' => null] as $time => $running) {
            $instant = Carbon::parse('2026-12-01 '.$time, 'Asia/Jakarta')->utc();
            $this->assertSame($running, SchoolSchedule::currentSession($instant, $sessions));
            if ($running === null && $time !== '15:10:00') {
                $this->assertSame('school_break', SchoolSchedule::phase($loan, $instant));
            }
        }
        $this->assertSame('awaiting_return', SchoolSchedule::phase($loan, Carbon::parse('2026-12-01 08:10:00', 'UTC')));
        $this->assertSame('late', SchoolSchedule::phase($loan, Carbon::parse('2026-12-01 08:10:01', 'UTC')));
        $this->travelTo(Carbon::parse('2026-12-01 17:00:00', 'UTC'));
        $newDay = new Borrowing(SchoolSchedule::fromInput(['school_date' => '2026-12-02', 'start_session' => 1, 'end_session' => 2]));
        $this->assertSame('not_started', SchoolSchedule::phase($newDay, now()));
        $this->assertSame('late', SchoolSchedule::phase($loan, now()));
        $this->actingAs($this->user(UserRole::Peminjam))->post(route('borrowings.store', $this->unit()), [
            'purpose' => 'Tanggal WIB sudah berganti', 'school_date' => '2026-12-01', 'start_session' => 1, 'end_session' => 2,
        ])->assertSessionHasErrors('school_date');
    }

    public function test_every_official_cutoff_distinguishes_live_and_historical_lateness(): void
    {
        $unit = $this->unit();
        $borrower = $this->user(UserRole::Peminjam);
        $sessions = SchoolSchedule::sessions();
        foreach ([
            1 => ['08:50', 2],
            2 => ['10:10', null],
            3 => ['12:00', null],
            4 => ['13:50', 5],
            5 => ['15:10', null],
        ] as $number => [$end, $nextSession]) {
            $loan = Borrowing::create(SchoolSchedule::fromInput([
                'school_date' => '2026-12-01', 'start_session' => $number, 'end_session' => $number,
            ]) + [
                'borrower_id' => $borrower->id, 'equipment_unit_id' => $unit->id,
                'purpose' => 'Verifikasi batas setiap sesi', 'status' => 'borrowed',
            ]);
            $item = $loan->items()->create(['equipment_unit_id' => $unit->id, 'status' => 'borrowed']);
            $cutoff = Carbon::parse("2026-12-01 {$end}:00", 'Asia/Jakarta')->utc();
            $this->assertSame($cutoff->getTimestamp(), $loan->fresh()->due_at->getTimestamp());
            $this->travelTo($cutoff);
            $this->assertSame($nextSession, SchoolSchedule::currentSession(now(), $sessions));
            $this->assertSame('awaiting_return', $loan->scheduleStatus());
            $this->assertFalse($item->isLate($loan));
            $this->assertFalse(BorrowingItem::late()->whereKey($item->id)->exists());
            $this->assertFalse((clone $item)->forceFill(['status' => 'returned', 'returned_at' => now()])->wasReturnedLate($loan));

            $this->travelTo($cutoff->copy()->addSecond());
            $this->assertSame($nextSession, SchoolSchedule::currentSession(now(), $sessions));
            $this->assertSame('late', $loan->scheduleStatus());
            $this->assertTrue($item->isLate($loan));
            $this->assertTrue(BorrowingItem::late()->whereKey($item->id)->exists());
            $item->update(['status' => 'returned', 'returned_at' => now()]);
            $this->assertFalse($item->isLate($loan));
            $this->assertTrue($item->wasReturnedLate($loan));
            $this->assertFalse(BorrowingItem::late()->whereKey($item->id)->exists());
            $this->assertTrue(BorrowingItem::withLateHistory()->whereKey($item->id)->exists());
        }
    }

    public function test_admin_can_change_future_schedules_without_altering_existing_hours(): void
    {
        $admin = $this->user(UserRole::Admin);
        $borrower = $this->user(UserRole::Peminjam);
        $this->travelTo(Carbon::parse('2026-12-01 07:00:00', 'Asia/Jakarta'));
        $data = ['purpose' => 'Terjadwal', 'school_date' => '2026-12-01', 'start_session' => 1, 'end_session' => 2];
        $originalUnit = $this->unit();
        $this->actingAs($borrower)->post(route('borrowings.store', $originalUnit), $data)->assertSessionHasNoErrors();
        $original = Borrowing::sole();
        $sessions = SchoolSchedule::sessions();
        $this->get(route('school-sessions.edit'))->assertForbidden();
        $this->put(route('school-sessions.update'), compact('sessions'))->assertForbidden();
        $this->actingAs($admin)->get(route('school-sessions.edit'))->assertOk()->assertSee('10:10');
        $sessions[2]['start'] = '08:49';
        $this->put(route('school-sessions.update'), compact('sessions'))->assertSessionHasErrors('sessions.2.start');
        $sessions[2] = ['start' => '08:50', 'end' => '10:20'];
        $this->put(route('school-sessions.update'), compact('sessions'))->assertRedirect(route('school-sessions.edit'));
        $this->assertDatabaseHas('activity_logs', ['event' => 'Jadwal sesi diubah']);
        $this->assertSame('03:10', $original->fresh()->due_at->format('H:i'));
        $this->actingAs($borrower)->post(route('borrowings.store', $this->unit()), $data)->assertSessionHasNoErrors();
        $this->assertSame('03:20', Borrowing::latest('id')->firstOrFail()->due_at->format('H:i'));

        $this->actingAs($this->user(UserRole::Petugas))->post(route('borrowings.transition', [$original, 'approve']))->assertSessionHasNoErrors();
        $sessions[2]['end'] = '10:00';
        $sessions[3]['start'] = '10:05';
        $this->actingAs($admin)->put(route('school-sessions.update'), compact('sessions'))->assertRedirect(route('school-sessions.edit'));
        $this->actingAs($borrower)->post(route('borrowings.store', $originalUnit), array_replace($data, [
            'start_session' => 3, 'end_session' => 3,
        ]))->assertSessionHasErrors('unit');
    }

    public function test_archive_respects_relationships_and_explicit_restore_order(): void
    {
        $unit = $this->unit();
        $type = $unit->type;
        $category = $type->category;
        $admin = $this->user(UserRole::Admin);
        $head = $this->user(UserRole::KepalaSekolah);
        $this->actingAs($head)->get(route('recovery.index'))->assertForbidden();
        $this->deleteJson(route('archive.destroy', ['inventaris', $unit->id]))->assertForbidden();
        $this->actingAs($admin)->deleteJson(route('archive.destroy', ['pengguna', $admin->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('record')->assertJsonPath('errors.record.0', 'Admin aktif terakhir tidak dapat dihapus.');
        $this->deleteJson(route('archive.destroy', ['kategori', $category->id]))->assertUnprocessable()->assertJsonValidationErrors('record');
        $this->deleteJson(route('archive.destroy', ['jenis', $type->id]))->assertUnprocessable()->assertJsonValidationErrors('record');
        $this->deleteJson(route('archive.destroy', ['inventaris', $unit->id]), ['reason' => 'Uji QA'])->assertOk();
        $this->get(route('inventory.show', $unit))->assertNotFound();
        $this->assertSoftDeleted($unit);
        $this->deleteJson(route('archive.destroy', ['jenis', $type->id]))->assertOk();
        $this->deleteJson(route('archive.destroy', ['kategori', $category->id]))->assertOk();
        $this->get(route('recovery.index', ['jenis' => 'inventaris', 'q' => $unit->code]))->assertOk()->assertSee('Uji QA')->assertSee($unit->code);
        $this->postJson(route('recovery.restore', ['inventaris', $unit->id]))->assertUnprocessable()->assertJsonValidationErrors('record');
        $this->postJson(route('recovery.restore', ['jenis', $type->id]))->assertUnprocessable();
        $this->postJson(route('recovery.restore', ['kategori', $category->id]))->assertOk();
        $this->postJson(route('recovery.restore', ['jenis', $type->id]))->assertOk();
        $this->postJson(route('recovery.restore', ['inventaris', $unit->id]))->assertOk();
        $this->get(route('inventory.show', $unit))->assertOk();
        $this->assertDatabaseHas('activity_logs', ['event' => 'Data dipulihkan', 'subject' => 'EquipmentUnit', 'subject_id' => $unit->id]);
    }

    public function test_admin_can_review_and_restore_a_user_whose_password_was_changed(): void
    {
        $admin = $this->user(UserRole::Admin);
        $user = User::factory()->create(['username' => 'uji-akun-pemulihan', 'role' => UserRole::Peminjam]);
        $profile = $user->only(['name', 'username', 'email']) + ['role' => 'peminjam'];
        $this->actingAs($admin)->get(route('users.show', $user))->assertOk()->assertSee($user->email)->assertDontSee($user->password);
        $this->putJson(route('users.update', $user), $profile + ['password' => 'testing-aman-baru!', 'password_confirmation' => 'testing-aman-baru!'])->assertOk();
        $this->assertTrue(Hash::check('testing-aman-baru!', $user->fresh()->password));
        $this->deleteJson(route('archive.destroy', ['pengguna', $user->id]))->assertOk();
        $this->postJson(route('users.store'), $profile + ['password' => 'testing-aman-baru!', 'password_confirmation' => 'testing-aman-baru!'])
            ->assertUnprocessable()->assertJsonValidationErrors(['email', 'username']);
        $this->post(route('logout'));
        $this->post(route('login.store'), ['username' => $user->username, 'password' => 'testing-aman-baru!'])->assertSessionHasErrors('username');
        $this->actingAs($admin)->postJson(route('recovery.restore', ['pengguna', $user->id]))->assertOk();
        $this->post(route('logout'));
        $this->post(route('login.store'), ['username' => $user->username, 'password' => 'testing-aman-baru!'])->assertRedirect(route('dashboard.peminjam'));
    }

    public function test_head_inventory_exports_follow_permissions_filters_and_pagination(): void
    {
        $match = collect(range(1, 22))->map(fn () => $this->unit());
        $excluded = $this->unit();
        $excluded->update(['code' => 'OUTSIDE-FILTER']);
        $admin = $this->user(UserRole::Admin);
        $head = $this->user(UserRole::KepalaSekolah);
        $this->actingAs($admin)->get(route('reports.index'))->assertOk()->assertSee('Laporan Peminjaman');
        $filters = ['type' => 'inventaris', 'q' => 'QA-', 'from' => '2026-12-01', 'to' => '2026-12-01', 'page' => 1];
        foreach (['print', 'pdf', 'xlsx', 'docx'] as $format) {
            $this->get(route('reports.index', $filters + ['format' => $format]))->assertForbidden();
        }
        $this->actingAs($head)->get(route('reports.index', $filters))->assertOk()->assertSee('Total hasil: 22');
        $this->get(route('reports.index', $filters + ['format' => 'print']))
            ->assertOk()->assertSee('Inventra')->assertSee($match->first()->code)->assertDontSee($excluded->code);
        $pdf = $this->get(route('reports.index', $filters + ['format' => 'pdf']))->assertOk()->assertDownload('inventra-inventaris.pdf');
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        foreach (['xlsx' => 'xl/worksheets/sheet1.xml', 'docx' => 'word/document.xml'] as $format => $part) {
            $download = $this->get(route('reports.index', $filters + ['format' => $format]))->assertOk()->assertDownload("inventra-inventaris.{$format}");
            $path = $download->baseResponse->getFile()->getPathname();
            $archive = new \PharData($path);
            $xml = $archive[$part]->getContent();
            $this->assertStringContainsString('Total hasil: 22', $xml);
            $this->assertStringContainsString($match->first()->code, $xml);
            $this->assertStringNotContainsString($excluded->code, $xml);
            unset($archive);
            unlink($path);
        }
        $this->get(route('access.index'))->assertForbidden();
        $this->actingAs($admin)->putJson(route('access.update'), ['matrix' => '1', 'permissions' => ['kepala_sekolah' => ['edit-inventory' => '1']]])->assertUnprocessable();
        $defaults = [];
        foreach (AccessMatrix::RULES as $ability => [, , $defaultRoles, $eligible]) {
            foreach (array_intersect($defaultRoles, $eligible ?? []) as $role) {
                $defaults[$role][$ability] = '1';
            }
        }
        $defaults['admin']['view-inventory-report'] = '1';
        $this->put(route('access.update'), ['matrix' => '1', 'permissions' => $defaults])->assertRedirect(route('access.index'));
        $this->get(route('reports.index', $filters))->assertOk();
        $this->assertTrue(ActivityLog::where('details', 'admin / view-inventory-report')->exists());
    }
}
