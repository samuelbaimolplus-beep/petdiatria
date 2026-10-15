<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SeederAccountsTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_clinic_users_are_available_for_login(): void
    {
        $this->seed();

        $this->assertDatabaseHas('usuarios', ['nombre_usuario' => 'admin']);
        $this->assertDatabaseHas('usuarios', ['nombre_usuario' => 'superadmin']);

        $adminPassword = DB::table('usuarios')
            ->where('nombre_usuario', 'admin')
            ->value('password_hash');

        $this->assertNotNull($adminPassword);
        $this->assertTrue(Hash::check('12345678', $adminPassword));
    }
}
