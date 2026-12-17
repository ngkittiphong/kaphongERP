<?php

namespace Tests\Feature;

use App\Http\Middleware\AutoLogin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UserSignInStatusTest extends TestCase
{
    use RefreshDatabase;

    public static function roles(): array
    {
        return [
            'regular user' => [null],
            'Warehouse Admin' => ['warehouse_admin'],
            'Super Admin' => ['super_admin'],
        ];
    }

    #[DataProvider('roles')]
    public function test_inactive_accounts_cannot_start_a_session(?string $roleName): void
    {
        $user = $this->createTestUser([
            'user_status_id' => $this->createTestUserStatus(['name' => 'Inactive'])->id,
            'user_type_id' => $this->createTestUserType()->id,
        ]);
        $permission = Permission::create(['name' => 'menu.warehouse']);

        if ($roleName) {
            $user->assignRole(Role::create(['name' => $roleName])->givePermissionTo($permission));
        } else {
            $user->givePermissionTo($permission);
        }

        $guard = auth()->guard('web');

        $this->post('/user/signin_process', [
            'username' => $user->username,
            'password' => 'password123',
            'remember' => '1',
        ])->assertRedirect(route('login'))
            ->assertSessionHasErrors(['username' => __('auth.failed')])
            ->assertSessionMissing($guard->getName())
            ->assertCookieMissing($guard->getRecallerName());

        $this->assertGuest('web');
        $this->get(route('menu.menu_warehouse'))->assertRedirect(route('login'));
        $this->post('/user/change-password')->assertRedirect(route('login'));
    }

    public function test_a_fresh_sign_in_follows_deactivation_and_reactivation(): void
    {
        $active = $this->createTestUserStatus();
        $inactive = $this->createTestUserStatus(['name' => 'Inactive']);
        $user = $this->createTestUser([
            'user_status_id' => $active->id,
            'user_type_id' => $this->createTestUserType()->id,
        ]);
        $credentials = ['username' => $user->username, 'password' => 'password123'];

        $this->post('/user/signin_process', $credentials)->assertRedirect('/');
        $this->assertAuthenticatedAs($user, 'web');
        $this->get('/user/signOut')->assertRedirect(route('login'));

        $user->update(['user_status_id' => $inactive->id]);
        $this->post('/user/signin_process', $credentials)
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['username' => __('auth.failed')]);
        $this->assertGuest('web');

        $user->update(['user_status_id' => $active->id]);
        $this->post('/user/signin_process', $credentials)->assertRedirect('/');
        $this->assertAuthenticatedAs($user, 'web');
    }

    #[WithEnvironmentVariable('AUTO_LOGIN_ENABLED', 'true')]
    public function test_local_auto_login_requires_an_active_account_when_mounted(): void
    {
        $inactive = $this->createTestUserStatus(['name' => 'Inactive']);
        $active = $this->createTestUserStatus();
        $user = $this->createTestUser([
            'user_status_id' => $inactive->id,
            'user_type_id' => $this->createTestUserType()->id,
        ]);

        Route::get('/test/auto-login', fn () => auth()->check() ? response()->noContent() : redirect()->route('login'))
            ->middleware(['web', AutoLogin::class]);
        $this->app['env'] = 'local';
        config(['app.auto_login_user' => $user->username]);

        $this->get('/test/auto-login')->assertRedirect(route('login'));
        $this->assertGuest('web');

        $user->update(['user_status_id' => $active->id]);
        $this->get('/test/auto-login')->assertNoContent();
        $this->assertAuthenticatedAs($user, 'web');
    }
}
