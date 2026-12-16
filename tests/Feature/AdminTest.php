<?php

namespace Tests\Feature;

use App\Livewire\Admin\Invites;
use App\Livewire\Admin\Users;
use App\Models\Invite;
use App\Models\Item;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Client;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_admins_see_the_users_page(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin/users')->assertForbidden();

        $admin = User::factory()->admin()->create(['name' => 'Boss']);
        User::factory()->create(['name' => 'Friend']);
        Item::factory()->ready()->create(['owner_id' => $admin->id, 'size' => 3 * 1024 * 1024]);

        $this->actingAs($admin)->get('/admin/users')->assertOk()->assertSee('Friend')->assertSee('3.0 MB');
    }

    public function test_limits_disable_admin_and_delete(): void
    {
        Storage::fake('hideroll');
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();

        Livewire::actingAs($admin)->test(Users::class)
            ->call('editLimit', $user->id)->set('limitGb', '2.5')->call('saveLimit')
            ->call('toggleDisabled', $user->id)
            ->call('toggleAdmin', $user->id);

        $user->refresh();
        $this->assertSame((int) round(2.5 * 1024 ** 3), $user->storage_limit);
        $this->assertNotNull($user->disabled_at);
        $this->assertTrue($user->is_admin);

        Livewire::actingAs($admin)->test(Users::class)->call('toggleDisabled', $admin->id)->assertForbidden();
        Livewire::actingAs($admin)->test(Users::class)->call('delete', $user->id);
        $this->assertModelMissing($user);
    }

    public function test_invites_let_someone_sign_up_once(): void
    {
        $admin = User::factory()->admin()->create();
        Livewire::actingAs($admin)->test(Invites::class)
            ->set('email', 'friend@hideroll.test')->set('limitGb', '1')->call('create')
            ->assertSet('created', fn ($url) => str_contains($url, '/signup?invite='));

        $invite = Invite::query()->sole();
        auth()->logout();

        $this->get('/signup?invite='.$invite->token)->assertOk()->assertSee('friend@hideroll.test');

        $this->postJson('/api/auth/signup', (new Client('other@hideroll.test'))->signup() + ['invite' => $invite->token])->assertJsonValidationErrors('email');

        $this->postJson('/api/auth/signup', (new Client('friend@hideroll.test'))->signup() + ['invite' => $invite->token])
            ->assertCreated()->assertJsonPath('user.storage_limit', 1024 ** 3);

        $this->postJson('/api/auth/logout');
        $this->postJson('/api/auth/signup', (new Client('again@hideroll.test'))->signup() + ['invite' => $invite->token])->assertForbidden();
        $this->assertNotNull($invite->fresh()->used_at);
    }

    public function test_a_disabled_account_is_signed_out_on_its_next_request(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/')->assertOk();

        $user->forceFill(['disabled_at' => now()])->save();

        $this->get('/')->assertRedirect('/login');
        $this->assertGuest();

        $this->actingAs($user->fresh())->getJson('/api/sync')->assertUnauthorized();
        $this->assertGuest();
    }

    public function test_disabling_cancels_remember_me_cookies(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create(['remember_token' => 'old-token']);

        Livewire::actingAs($admin)->test(Users::class)->call('toggleDisabled', $user->id);

        $this->assertNotSame('old-token', $user->fresh()->remember_token);
    }
}
