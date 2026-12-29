<?php

namespace Tests\Feature;

use App\Models\Office;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FirstAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_live_system_has_one_admin_and_no_shared_password(): void
    {
        $this->app['env'] = 'production';
        config(['app.admin_email' => 'Boss@Example.ph']);
        $this->artisan('tracely:ensure-admin')->assertSuccessful();
        $this->artisan('tracely:ensure-admin')->assertSuccessful();
        $this->artisan('db:seed', ['--force' => true])->assertSuccessful();

        $admin = User::query()->sole();
        $this->assertSame(['boss@example.ph', 'ict_admin'], [$admin->email, $admin->role]);
        $this->assertTrue(Office::query()->exists());
        $this->postJson('/api/v1/auth/login', ['identifier' => $admin->email, 'password' => DatabaseSeeder::DEV_DEFAULT_PASSWORD])->assertStatus(401);
    }
}
