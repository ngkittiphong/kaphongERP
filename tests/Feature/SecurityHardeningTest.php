<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureTokenIsValid;
use App\Livewire\User\UserProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Livewire\Livewire;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private string $marker;

    private string $logs = '';

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.debug' => true]);
        $this->marker = Str::random(32);
        $this->user = $this->createTestUser([
            'user_status_id' => $this->createTestUserStatus()->id,
            'user_type_id' => $this->createTestUserType()->id,
            'password' => Hash::make($this->marker),
        ]);
        $this->user->profile()->create(['fullname_th' => 'Test', 'nickname' => 'Tester']);
        Log::listen(function (MessageLogged $event): void {
            $this->logs .= $event->message.json_encode($event->context, JSON_PARTIAL_OUTPUT_ON_ERROR);
        });
        Log::debug('Log capture active');
    }

    private function assertLogsAreSafe(string ...$extra): void
    {
        $this->assertStringContainsString('Log capture active', $this->logs);
        foreach ([$this->marker, $this->user->password, $this->user->fresh()->password, ...$extra] as $value) {
            $this->assertFalse(str_contains($this->logs, $value), 'Sensitive data was logged.');
        }
        $this->assertDoesNotMatchRegularExpression('/\$2[aby]\$\d\d\$|\$argon2/', $this->logs);
    }

    public function test_login_failures_login_and_logout_keep_credentials_and_session_data_private(): void
    {
        $payload = [
            'username' => $this->user->username, 'password' => $this->marker,
            '_token' => $this->marker, 'password_confirmation' => $this->marker,
            'api_key' => $this->marker, 'token' => $this->marker,
        ];
        $this->withHeader('Authorization', 'Bearer '.$this->marker);
        $this->post('/user/signin_process', ['password' => 'wrong'.$this->marker] + $payload)
            ->assertSessionHasErrors(['username' => __('auth.failed')])
            ->assertSessionHas('_old_input', ['username' => $this->user->username]);
        $this->assertGuest();
        $this->post('/user/signin_process', ['username' => 'missing'] + $payload)
            ->assertSessionHasErrors(['username' => __('auth.failed')]);
        $this->post('/user/signin_process', ['password' => []] + $payload)
            ->assertSessionHasErrors('password')->assertSessionMissing('_old_input._token')
            ->assertSessionMissing('_old_input.api_key');
        $before = session()->getId();
        $this->post('/user/signin_process', $payload)->assertRedirect('/');
        $this->assertAuthenticatedAs($this->user);
        $after = session()->getId();
        $this->assertNotSame($before, $after);
        $this->postJson('/language/switch', ['locale' => 'th'])->assertOk();
        $request = Request::create('/private', 'GET', ['token' => $this->marker]);
        $request->headers->set('Authorization', 'Bearer '.$this->marker);
        (new EnsureTokenIsValid)->handle($request, fn () => response('ok'));
        $this->get('/user/signOut')->assertRedirect('/user/login');
        $this->assertGuest();
        $this->assertNotSame($after, session()->getId());
        $this->assertStringContainsString('Login failed', $this->logs);
        $this->assertStringContainsString('Login successful', $this->logs);
        $this->assertLogsAreSafe($before, $after);
    }

    public function test_only_user_managers_can_reset_passwords_and_livewire_does_not_log_credentials(): void
    {
        $url = '/users/'.$this->user->id.'/change-password';
        $payload = ['new_password' => 'new'.$this->marker, 'new_password_confirmation' => 'new'.$this->marker];
        $this->actingAs($this->user)->postJson($url, $payload)->assertForbidden();
        Livewire::test(UserProfile::class)->assertForbidden();
        $this->assertSame($this->user->password, $this->user->fresh()->password);
        $this->user->givePermissionTo(Permission::findOrCreate('menu.user_management', 'web'));
        $this->postJson($url, $payload)->assertOk();
        $this->assertTrue(Hash::check($payload['new_password'], $this->user->fresh()->password));

        $profile = Livewire::test(UserProfile::class)->call('displayAddUserForm')
            ->set('password', $this->marker)->set('password_confirmation', $this->marker)
            ->call('saveUserAndProfile')->assertHasErrors('username');
        $profile->set('username', 'created-user')->set('email', "created@example.test\r\ninvalid")
            ->set('nickname', 'Created')->set('fullname_th', 'Created')
            ->call('saveUserAndProfile')->assertHasErrors('email');
        $profile->set('email', 'created@example.test')
            ->call('saveUserAndProfile')->assertHasNoErrors();
        $created = User::where('username', 'created-user')->firstOrFail();
        $this->assertTrue(Hash::check($this->marker, $created->password));
        $this->assertLogsAreSafe($created->password);
    }

    public function test_profile_upload_and_password_change_do_not_log_payloads(): void
    {
        $file = UploadedFile::fake()->image('avatar.jpg');
        $image = 'data:image/jpeg;base64,'.base64_encode($file->get());
        $this->actingAs($this->user)->post('/upload/avatar', ['avatar' => $file, '_token' => $this->marker])->assertOk();
        $this->assertSame($image, $this->user->profile->avatar);
        $this->postJson('/upload/signature', ['image' => $image, 'token' => $this->marker])->assertOk();
        $fake = 'data:image/jpeg;base64,'.base64_encode($this->marker);
        $this->postJson('/upload/avatar', ['image' => $fake])->assertUnprocessable();
        $this->postJson('/upload/signature', ['image' => $fake])->assertUnprocessable();
        $this->assertSame($image, $this->user->profile->fresh()->avatar);
        $this->postJson('/users/change-password', [
            'current_password' => $this->marker, 'new_password' => 'updated'.$this->marker,
            'confirm_password' => 'updated'.$this->marker,
        ])->assertOk();
        $this->assertTrue(Hash::check('updated'.$this->marker, $this->user->fresh()->password));
        $this->assertLogsAreSafe(substr($image, 0, 30));
    }

    public function test_exception_reporting_omits_messages_and_nested_exceptions(): void
    {
        report(new RuntimeException('device_password='.$this->marker, 0, new RuntimeException($this->marker)));
        $this->assertStringContainsString(RuntimeException::class, $this->logs);
        $this->assertLogsAreSafe();
    }

    public function test_expired_session_cannot_continue_to_profile_update(): void
    {
        $this->actingAs($this->user)->withSession(['last_activity' => now()->subDay()->timestamp])
            ->post('/users/update-nickname', ['nickname' => 'unexpected'])->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertSame('Tester', $this->user->profile->nickname);
    }

    public function test_forced_change_form_works_immediately_after_login(): void
    {
        $this->user->update(['request_change_pass' => true]);
        $this->post('/user/signin_process', ['username' => $this->user->username, 'password' => $this->marker])
            ->assertRedirect('/')->assertSessionHas('force_password_change', true);
        $this->post('/user/change-password', [
            'new_password' => 'new'.$this->marker,
            'new_password_confirmation' => 'new'.$this->marker,
        ])->assertRedirect('/')->assertSessionMissing('force_password_change');
        $this->assertAuthenticatedAs($this->user);
        $this->assertTrue(Hash::check('new'.$this->marker, $this->user->fresh()->password));
        $this->assertLogsAreSafe();
    }

    public function test_expired_forced_change_session_cannot_submit_a_new_password(): void
    {
        $this->user->update(['request_change_pass' => true]);
        $this->actingAs($this->user)->withSession(['last_activity' => now()->subMinutes(6)->timestamp])
            ->post('/user/change-password', [
                'new_password' => 'new'.$this->marker,
                'new_password_confirmation' => 'new'.$this->marker,
            ])->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertSame($this->user->password, $this->user->fresh()->password);
        $this->assertLogsAreSafe();
    }

    public function test_forwarding_requires_an_explicit_proxy_and_ignores_forwarded_host_and_prefix(): void
    {
        Route::get('/proxy-check', fn (Request $request) => [$request->isSecure(), $request->ip(), $request->getHost(), $request->getBaseUrl()]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.1'])->withHeaders([
            'X-Forwarded-Proto' => 'https', 'X-Forwarded-For' => '192.0.2.2',
            'X-Forwarded-Host' => 'untrusted.example', 'X-Forwarded-Prefix' => '/untrusted',
        ]);
        config(['trustedproxy.proxies' => []]);
        $this->get('http://localhost/proxy-check')->assertExactJson([false, '192.0.2.1', 'localhost', '']);
        config(['trustedproxy.proxies' => ['192.0.2.1']]);
        $this->get('http://localhost/proxy-check')->assertExactJson([true, '192.0.2.2', 'localhost', '']);
    }
}
