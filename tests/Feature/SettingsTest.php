<?php

namespace Tests\Feature;

use App\Livewire\Settings\Profile;
use App\Livewire\Settings\Sessions;
use App\Models\Collection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Client;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_page_renders(): void
    {
        $this->actingAs(User::factory()->create())->get('/settings')->assertOk()->assertSee('Recovery phrase')->assertSee('Signed-in browsers');
    }

    public function test_name_and_email(): void
    {
        $user = User::factory()->create();
        User::factory()->create(['email' => 'taken@hideroll.test']);

        Livewire::actingAs($user)->test(Profile::class)
            ->set('email', 'taken@hideroll.test')->call('save')->assertHasErrors('email')
            ->set('name', 'Mohamed Mahmoud')->set('email', 'NEW@hideroll.test')->call('save')->assertHasNoErrors();

        $this->assertSame('new@hideroll.test', $user->fresh()->email);
        $this->assertSame('Mohamed Mahmoud', $user->fresh()->name);
    }

    public function test_sign_out_other_browsers(): void
    {
        config(['session.driver' => 'database']);
        $user = User::factory()->create();
        DB::table('sessions')->insert([
            ['id' => 'other', 'user_id' => $user->id, 'ip_address' => '10.0.0.2', 'user_agent' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/131.0 Safari/537.36', 'payload' => '', 'last_activity' => now()->subHour()->timestamp],
            ['id' => 'not-mine', 'user_id' => User::factory()->create()->id, 'ip_address' => null, 'user_agent' => '', 'payload' => '', 'last_activity' => now()->timestamp],
        ]);

        Livewire::actingAs($user)->test(Sessions::class)->assertSee('Chrome on Windows')->call('signOutOthers');

        $this->assertDatabaseMissing('sessions', ['id' => 'other']);
        $this->assertDatabaseHas('sessions', ['id' => 'not-mine']);
    }

    public function test_delete_account_needs_the_password_and_removes_everything(): void
    {
        Storage::fake('hideroll');
        $client = new Client;
        $this->postJson('/api/auth/signup', $client->signup())->assertCreated();
        $user = User::query()->sole();
        Storage::disk('hideroll')->put("items/{$user->id}/1/content.bin", 'x');

        $this->postJson('/api/account/delete', ['login_key' => Client::loginKey(random_bytes(32))])->assertJsonValidationErrors('password');

        $this->postJson('/api/account/delete', ['login_key' => Client::loginKey($client->kek)])->assertOk();
        $this->assertGuest();
        $this->assertSame(0, User::query()->count());
        $this->assertSame(0, Collection::withTrashed()->count());
        Storage::disk('hideroll')->assertMissing("items/{$user->id}/1/content.bin");
    }

    public function test_the_only_admin_cannot_leave_others_behind(): void
    {
        $client = new Client;
        $this->postJson('/api/auth/signup', $client->signup())->assertCreated();
        User::factory()->create();

        $this->postJson('/api/account/delete', ['login_key' => Client::loginKey($client->kek)])->assertJsonValidationErrors('password');
        $this->assertSame(2, User::query()->count());
    }
}
