<?php

namespace Tests\Feature;

use App\Livewire\User\UserProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $target;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTestUserStatus();
        $this->createTestUserType();
        $this->admin = $this->createTestUser();
        $this->admin->givePermissionTo(Permission::findOrCreate('menu.user_management', 'web'));

        $this->target = $this->createTestUser([
            'username' => 'managed-user',
            'email' => 'managed-user@example.test',
        ]);
        $this->target->profile()->create([
            'fullname_th' => 'Managed User',
            'nickname' => 'Saved nickname',
            'description' => 'Saved description',
        ]);
    }

    public function test_forced_password_change_rejects_six_and_seven_characters_and_accepts_eight(): void
    {
        $temporaryPassword = 'Temporary123';
        $this->actingAs($this->admin)->postJson("/users/{$this->target->id}/change-password", [
            'new_password' => $temporaryPassword,
            'new_password_confirmation' => $temporaryPassword,
            'request_change_pass' => true,
        ])->assertOk();
        $this->get(route('user.signOut'))->assertRedirect(route('login'));

        $this->post('/user/signin_process', [
            'username' => $this->target->username,
            'password' => $temporaryPassword,
        ])->assertRedirect('/')->assertSessionHas('force_password_change', true);
        $this->assertAuthenticatedAs($this->target);

        $changeForm = route('user.change-password');
        $changeAction = route('user.change-password.update');
        foreach (['Abc123', 'Abc1234'] as $shortPassword) {
            $this->from($changeForm)->post($changeAction, [
                'new_password' => $shortPassword,
                'new_password_confirmation' => $shortPassword,
            ])->assertRedirect($changeForm)
                ->assertSessionHasErrors('new_password')
                ->assertSessionHas('force_password_change', true);

            $target = $this->target->fresh();
            $this->assertTrue((bool) $target->request_change_pass);
            $this->assertTrue(Hash::check($temporaryPassword, $target->password));
            $this->get('/')->assertRedirect($changeForm);
        }

        $eightCharacterPassword = 'Abc12345';
        $this->post($changeAction, [
            'new_password' => $eightCharacterPassword,
            'new_password_confirmation' => $eightCharacterPassword,
        ])->assertRedirect('/')->assertSessionMissing('force_password_change');
        $this->assertFalse((bool) $this->target->fresh()->request_change_pass);

        $this->get(route('user.signOut'))->assertRedirect(route('login'));
        $this->post('/user/signin_process', [
            'username' => $this->target->username,
            'password' => $eightCharacterPassword,
        ])->assertRedirect('/')->assertSessionMissing('force_password_change');
        $this->assertAuthenticatedAs($this->target);
    }

    public function test_contact_details_show_the_selected_users_saved_email(): void
    {
        $this->actingAs($this->admin);
        $this->target->update(['email' => "managed'user@example.test"]);
        $emailRow = '<i class="icon-envelop3"></i> '.e($this->target->email);

        Livewire::test(UserProfile::class)
            ->call('loadProfile', $this->target->id)
            ->assertSeeHtml($emailRow);

        Livewire::test(UserProfile::class)
            ->call('loadProfile', $this->target->id)
            ->assertSeeHtml($emailRow);
    }

    public function test_editing_a_nickname_accepts_the_limit_and_shows_localized_errors_when_exceeded(): void
    {
        $this->actingAs($this->admin);
        $nicknameAtLimit = str_repeat('ก', 100);
        $component = Livewire::test(UserProfile::class, ['user' => $this->target])
            ->call('displayEditProfileForm')
            ->set('nickname', $nicknameAtLimit)
            ->call('updateUserAndProfile')
            ->assertHasNoErrors()
            ->assertSet('showEditProfileForm', false);

        $profile = $this->target->profile()->firstOrFail();
        $this->assertSame($nicknameAtLimit, $profile->nickname);

        $component->call('displayEditProfileForm')
            ->set('nickname', $nicknameAtLimit.'ก')
            ->set('description', 'Do not save')
            ->call('updateUserAndProfile')
            ->assertHasErrors('nickname')
            ->assertSee('The nickname may not be greater than 100 characters.')
            ->assertSet('showEditProfileForm', true);

        $this->withSession(['locale' => 'th']);
        $component->call('updateUserAndProfile')
            ->assertHasErrors('nickname')
            ->assertSee('ชื่อเล่นต้องมีความยาวไม่เกิน 100 ตัวอักษร');

        $this->assertSame($profile->getAttributes(), $profile->fresh()->getAttributes());
    }
}
