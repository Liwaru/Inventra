<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\InventraDemoUsersSeeder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertEmpty(config('database.connections.sqlite.url'));
        $this->artisan('migrate')->assertSuccessful();
        $this->withoutVite();
    }

    public function test_guests_are_sent_to_login_and_can_see_the_username_form(): void
    {
        $this->get('/dashboard')->assertRedirect(route('login'));

        foreach (UserRole::cases() as $role) {
            $this->get(route($role->dashboardRoute()))->assertRedirect(route('login'));
        }

        $this->get('/login')->assertOk()->assertSee('name="username"', false);
    }

    public function test_login_requires_a_username_and_password(): void
    {
        $this->from(route('login'))->post(route('login.store'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['username', 'password']);

        $this->assertGuest();
    }

    public function test_wrong_password_and_unknown_username_return_the_same_error(): void
    {
        $this->seedDemoUsers();

        foreach (['peminjam', 'username tidak terdaftar'] as $username) {
            $this->from(route('login'))->post(route('login.store'), [
                'username' => $username,
                'password' => 'incorrect',
            ])->assertSessionHasErrors(['username' => 'Username atau kata sandi tidak sesuai.']);
        }

        $this->assertGuest();
    }

    public function test_repeated_failed_logins_are_limited(): void
    {
        $this->seedDemoUsers();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->from(route('login'))->post(route('login.store'), [
                'username' => 'peminjam',
                'password' => 'incorrect',
            ])->assertSessionHasErrors(['username' => 'Username atau kata sandi tidak sesuai.']);
        }

        $this->followingRedirects()->from(route('login'))->post(route('login.store'), [
            'username' => 'peminjam',
            'password' => 'peminjam',
        ])->assertSee('Terlalu banyak percobaan masuk.');

        $this->assertGuest();
    }

    #[DataProvider('roles')]
    public function test_each_role_can_open_only_its_own_dashboard_and_log_out(UserRole $role, string $username): void
    {
        $this->seedDemoUsers();
        $user = User::query()->where('username', $username)->sole();
        $this->assertNotSame($username, $user->password);
        $this->assertTrue(Hash::check($username, $user->password));
        $this->withSession(['_token' => 'previous-token']);

        $dashboard = route($role->dashboardRoute());
        $this->post(route('login.store'), ['username' => $username, 'password' => $username])
            ->assertRedirect($dashboard);

        $this->assertAuthenticatedAs($user);
        $loginToken = session()->token();
        $this->assertNotSame('previous-token', $loginToken);
        $this->get('/dashboard')->assertRedirect($dashboard);
        $this->followingRedirects()->get('/login')->assertOk()->assertSee('Dashboard '.$role->label());
        $this->get($dashboard)->assertOk()->assertSee('Dashboard '.$role->label());

        foreach (UserRole::cases() as $otherRole) {
            if ($otherRole !== $role) {
                $this->get(route($otherRole->dashboardRoute()))->assertForbidden();
            }
        }

        foreach (['manage-users', 'manage-inventory'] as $ability) {
            $this->assertSame($role === UserRole::Admin, Gate::forUser($user)->allows($ability));
        }

        $this->get('/logout')->assertMethodNotAllowed();
        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertNotSame($loginToken, session()->token());
        $this->get($dashboard)->assertRedirect(route('login'));
    }

    public static function roles(): array
    {
        return [
            'peminjam' => [UserRole::Peminjam, 'peminjam'],
            'petugas' => [UserRole::Petugas, 'petugas'],
            'admin' => [UserRole::Admin, 'admin'],
            'kepala sekolah' => [UserRole::KepalaSekolah, 'kepala sekolah'],
        ];
    }

    public function test_demo_seeder_is_idempotent_and_preserves_other_users(): void
    {
        $other = User::factory()->create();
        $this->seedDemoUsers();
        $before = User::query()->orderBy('id')->get()->map->getAttributes()->all();
        $this->seedDemoUsers();

        $this->assertDatabaseCount('users', 5);
        $this->assertSame($before, User::query()->orderBy('id')->get()->map->getAttributes()->all());
        $this->assertNull($other->fresh()->role);
    }

    public function test_seeder_leaves_a_conflicting_password_and_rolls_back_new_accounts(): void
    {
        $admin = User::factory()->create([
            'username' => 'admin', 'email' => 'admin@inventra.test',
            'role' => UserRole::Admin, 'password' => Hash::make('different-password'),
        ]);

        try {
            $this->seedDemoUsers();
            $this->fail('A conflicting account should stop the seeder.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Akun admin sudah ada dengan data berbeda.', $exception->getMessage());
        }

        $this->assertDatabaseCount('users', 1);
        $this->assertSame($admin->password, $admin->fresh()->password);
    }

    public function test_demo_seeder_rejects_a_non_local_environment(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('hanya dapat dibuat di environment local');

        $this->seed(InventraDemoUsersSeeder::class);
    }

    private function seedDemoUsers(): void
    {
        $this->app->instance('env', 'local');
        try {
            $this->seed(InventraDemoUsersSeeder::class);
        } finally {
            $this->app->instance('env', 'testing');
        }
    }
}
