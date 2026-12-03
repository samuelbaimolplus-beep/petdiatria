<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Permiso;
use App\Modulos\AdministracionSeguridad\Models\Rol;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AdministracionSeguridad\Services\AuditService;
use App\Modulos\AdministracionSeguridad\Services\TotpService;
use App\Modulos\CajaPagos\Http\Controllers\Api\PagoController;
use App\Modulos\CajaPagos\Models\Pago;
use App\Modulos\ClientesMascotas\Models\Persona;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SecurityAuditTest extends TestCase
{
    use RefreshDatabase;

    /**
     * SEC-10 & SEC-24: Verificación de cabeceras HSTS y CSP.
     */
    public function test_security_headers_and_csp_enforcement(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-XSS-Protection', '1; mode=block');

        // CSP debe contener directivas de restricción
        $csp = $response->headers->get('Content-Security-Policy');
        $this->assertNotNull($csp);
        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringContainsString("base-uri 'self'", $csp);
    }

    /**
     * SEC-08: La ruta de verificación por GET no actúa como oráculo de OTP.
     */
    public function test_orphan_verify_email_route_redirects_safely_without_leaking_token_validity(): void
    {
        $response = $this->get('/verificar-email/123456');

        $response->assertRedirect(route('activacion.form'));
        $response->assertSessionHas('status');
        // No debe filtrar nombre de usuario en sesión al adivinar
        $this->assertFalse(session()->has('nombre_usuario'));
    }

    /**
     * SEC-15: El secreto TOTP de 2FA se almacena cifrado en base de datos.
     */
    public function test_two_factor_secret_is_encrypted_at_rest_and_transparently_decrypted(): void
    {
        $usuario = new Usuario();
        $plainSecret = 'JBSWY3DPEHPK3PXP';
        $usuario->two_factor_secret = $plainSecret;

        // El valor crudo en los atributos debe estar cifrado por Crypt
        $rawAttribute = $usuario->getAttributes()['two_factor_secret'];
        $this->assertNotEquals($plainSecret, $rawAttribute);
        $this->assertEquals($plainSecret, Crypt::decryptString($rawAttribute));

        // El accessor debe desencriptarlo automáticamente
        $this->assertEquals($plainSecret, $usuario->two_factor_secret);
    }

    /**
     * SEC-16: Prevención de repetición de código TOTP (Replay Attack).
     */
    public function test_totp_service_prevents_replay_attacks_within_same_window(): void
    {
        $totpService = new TotpService();
        $secret = $totpService->generateSecret();
        $currentTimeSlice = (int) floor(time() / 30);
        $validCode = $totpService->calculateCode($secret, $currentTimeSlice);

        // Primer intento: debe ser válido
        $firstAttempt = $totpService->verifyCode($secret, $validCode);
        $this->assertTrue($firstAttempt);

        // Segundo intento inmediato con el mismo código: debe ser rechazado por replay cache
        $secondAttempt = $totpService->verifyCode($secret, $validCode);
        $this->assertFalse($secondAttempt);
    }

    /**
     * SEC-23: Sanitización y redacción de datos sensibles en bitácora de auditoría.
     */
    public function test_audit_service_redacts_sensitive_keys_recursively(): void
    {
        $payload = [
            'usuario' => 'admin_test',
            'password' => 'Secreto123!',
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'token' => 'abc123xyz',
            'nested' => [
                'pin' => '9999',
                'codigo_otp' => '654321',
                'descripcion' => 'Operación normal',
            ],
        ];

        $sanitized = AuditService::sanitize($payload);

        $this->assertEquals('***REDACTED***', $sanitized['password']);
        $this->assertEquals('***REDACTED***', $sanitized['two_factor_secret']);
        $this->assertEquals('***REDACTED***', $sanitized['token']);
        $this->assertEquals('***REDACTED***', $sanitized['nested']['pin']);
        $this->assertEquals('***REDACTED***', $sanitized['nested']['codigo_otp']);
        $this->assertEquals('Operación normal', $sanitized['nested']['descripcion']);
    }

    /**
     * OBS-03: Usuario getRememberTokenName devuelve null sin causar errores SQL.
     */
    public function test_usuario_get_remember_token_name_returns_null(): void
    {
        $usuario = new Usuario();
        $this->assertNull($usuario->getRememberTokenName());
    }

    /**
     * SEC-07: Roles con estado INACTIVO no otorgan privilegios y se asigna SIN_ROL.
     */
    public function test_usuario_with_inactive_role_defaults_to_sin_rol_and_denies_module_access(): void
    {
        $persona = Persona::create([
            'nombre' => 'Test',
            'apellido1' => 'Inactivo',
            'documento' => 'DOC_' . uniqid(),
            'tipo_documento' => 'CI',
            'estado' => 'ACTIVO',
        ]);

        $usuario = Usuario::create([
            'id_persona' => $persona->id_persona,
            'nombre_usuario' => 'user_inactivo_' . uniqid(),
            'password_hash' => 'dummy_hash',
            'estado' => 'ACTIVO',
        ]);

        $rolInactivo = Rol::create([
            'nombre' => 'ADMIN_INACTIVO_' . uniqid(),
            'estado' => 'INACTIVO',
        ]);

        $usuario->roles()->attach($rolInactivo->id_rol);

        // Sin sesión demo, debe resolver a SIN_ROL
        $this->assertEquals('SIN_ROL', $usuario->rol_principal);
        $this->assertFalse($usuario->hasRole($rolInactivo->nombre));
        $this->assertFalse($usuario->canAccessModule('usuarios'));
        $this->assertFalse($usuario->canAccessModule('inventario'));
    }

    /**
     * SEC-06: Separación de permisos dinámicos de lectura (VER_*) frente a escritura.
     */
    public function test_can_access_module_distinguishes_view_from_write_on_dynamic_permissions(): void
    {
        $persona = Persona::create([
            'nombre' => 'Test',
            'apellido1' => 'Permisos',
            'documento' => 'DOC_' . uniqid(),
            'tipo_documento' => 'CI',
            'estado' => 'ACTIVO',
        ]);

        $usuario = Usuario::create([
            'id_persona' => $persona->id_persona,
            'nombre_usuario' => 'user_perm_' . uniqid(),
            'password_hash' => 'dummy_hash',
            'estado' => 'ACTIVO',
        ]);

        $rolCustom = Rol::create([
            'nombre' => 'ROL_LECTOR_' . uniqid(),
            'estado' => 'ACTIVO',
        ]);

        $permisoVer = Permiso::create([
            'codigo' => 'VER_HISTORIAL_' . uniqid(),
            'nombre' => 'VER_HISTORIAL_' . uniqid(),
            'modulo' => 'historial_clinico',
        ]);

        $rolCustom->permisos()->attach($permisoVer->id_permiso);
        $usuario->roles()->attach($rolCustom->id_rol);

        // Debe permitir view pero denegar write
        $this->assertTrue($usuario->canAccessModule('historial_clinico', 'view'));
        $this->assertFalse($usuario->canAccessModule('historial_clinico', 'write'));
    }

    /**
     * SEC-12: Destrucción de registros de pago rechazada con 403 Forbidden.
     */
    public function test_pago_destroy_aborts_with_403_to_preserve_audit_trail(): void
    {
        $controller = new PagoController();
        $pago = new Pago();

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Los registros de pago no pueden eliminarse físicamente');

        try {
            $controller->destroy($pago);
        } catch (HttpException $e) {
            $this->assertEquals(403, $e->getStatusCode());
            throw $e;
        }
    }

    /**
     * SEC-20: Throttling activo en rutas de restablecimiento de contraseña.
     */
    public function test_password_reset_routes_have_throttle_middleware_active(): void
    {
        // Enviar peticiones excediendo el límite de 5 intentos por minuto
        $response = null;
        for ($i = 0; $i < 6; $i++) {
            $response = $this->post(route('password.email'), [
                'email' => 'rate_test@petdiatria.com',
            ]);
        }

        // El 6to intento debe recibir 429 Too Many Requests
        $this->assertEquals(429, $response->getStatusCode());
    }

    /**
     * SEC-05: La API v1 exige autenticación y no responde sin sesión.
     */
    public function test_api_v1_requires_authentication(): void
    {
        $response = $this->getJson('/api/v1/pacientes');
        $response->assertStatus(401);
    }

    /**
     * SEC-05: CheckApiModuleAccess bloquea acceso a estudios de laboratorio si no se tiene historial_clinico.
     */
    public function test_api_v1_module_authorization_blocks_unauthorized_clinical_access(): void
    {
        $persona = Persona::create([
            'nombre' => 'Test',
            'apellido1' => 'Api',
            'documento' => 'DOC_' . uniqid(),
            'tipo_documento' => 'CI',
            'estado' => 'ACTIVO',
        ]);

        $usuario = Usuario::create([
            'id_persona' => $persona->id_persona,
            'nombre_usuario' => 'user_recepcion_' . uniqid(),
            'password_hash' => 'dummy_hash',
            'estado' => 'ACTIVO',
        ]);

        $rol = Rol::create([
            'nombre' => 'RECEPCION_' . uniqid(),
            'estado' => 'ACTIVO',
        ]);
        $usuario->roles()->attach($rol->id_rol);

        // Actuando como usuario sin permiso de historial_clinico
        $response = $this->actingAs($usuario)->getJson('/api/v1/estudio_laboratorios');
        $response->assertStatus(403);
    }

    /**
     * SEC-19: La API de Usuarios rechaza password_hash plano y exige password con validación.
     */
    public function test_usuario_api_store_requires_password_validation_and_hashes(): void
    {
        $persona = Persona::create([
            'nombre' => 'Super',
            'apellido1' => 'Admin',
            'documento' => 'DOC_' . uniqid(),
            'tipo_documento' => 'CI',
            'estado' => 'ACTIVO',
        ]);

        $superAdmin = Usuario::create([
            'id_persona' => $persona->id_persona,
            'nombre_usuario' => 'superadmin_' . uniqid(),
            'password_hash' => 'dummy_hash',
            'estado' => 'ACTIVO',
        ]);

        $rolSuper = Rol::firstOrCreate(['nombre' => 'SUPER_ADMIN'], ['estado' => 'ACTIVO']);
        $superAdmin->roles()->attach($rolSuper->id_rol);

        $personaNueva = Persona::create([
            'nombre' => 'Nuevo',
            'apellido1' => 'Usuario',
            'documento' => 'DOC_' . uniqid(),
            'tipo_documento' => 'CI',
            'estado' => 'ACTIVO',
        ]);

        // Intentar registrar enviando solo password_hash (vulnerabilidad anterior)
        $response = $this->actingAs($superAdmin)->postJson('/api/v1/usuarios', [
            'id_persona' => $personaNueva->id_persona,
            'nombre_usuario' => 'nuevo_' . uniqid(),
            'password_hash' => 'plain_unhashed_string',
        ]);

        // Debe fallar con error de validación 422 indicando que password es requerido
        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['password']);
    }

    /**
     * Flujo de Creación Segura: El administrador registra al usuario sin contraseña,
     * y el usuario define su propia contraseña al ingresar el código OTP recibido.
     */
    public function test_admin_creates_user_without_password_and_user_activates_via_otp_flow(): void
    {
        $personaAdmin = Persona::create([
            'nombre' => 'Admin',
            'apellido1' => 'Test',
            'documento' => 'DOC_' . uniqid(),
            'tipo_documento' => 'CI',
            'estado' => 'ACTIVO',
        ]);

        $superAdmin = Usuario::create([
            'id_persona' => $personaAdmin->id_persona,
            'nombre_usuario' => 'admin_creator_' . uniqid(),
            'password_hash' => 'dummy_hash',
            'estado' => 'ACTIVO',
        ]);

        $rolSuper = Rol::firstOrCreate(['nombre' => 'SUPER_ADMIN'], ['estado' => 'ACTIVO']);
        $superAdmin->roles()->attach($rolSuper->id_rol);

        $rolVeterinario = Rol::firstOrCreate(['nombre' => 'VETERINARIO'], ['estado' => 'ACTIVO']);

        $nuevoUsername = 'vet_nuevo_' . uniqid();
        $nuevoEmail = 'vet_' . uniqid() . '@petdiatria.com';

        // 1. El administrador registra al usuario SIN enviar contraseña
        $response = $this->actingAs($superAdmin)->post(route('usuarios.store'), [
            'documento' => 'CI_' . uniqid(),
            'nombre' => 'Carlos',
            'apellido1' => 'Veterinario',
            'email' => $nuevoEmail,
            'nombre_usuario' => $nuevoUsername,
            'id_rol' => $rolVeterinario->id_rol,
            'estado' => 'ACTIVO',
        ]);

        $response->assertRedirect(route('usuarios.index'));
        $response->assertSessionHas('success');

        // 2. Verificar que el usuario fue creado sin verificar y con token OTP
        $nuevoUsuario = Usuario::where('nombre_usuario', $nuevoUsername)->first();
        $this->assertNotNull($nuevoUsuario);
        $this->assertNull($nuevoUsuario->email_verified_at);
        $this->assertNotNull($nuevoUsuario->email_verification_token);

        $otp = $nuevoUsuario->email_verification_token;

        // 3. El usuario ingresa a activar su cuenta con su nombre de usuario y OTP
        $this->post(route('activacion.verify'), [
            'nombre_usuario' => $nuevoUsername,
            'codigo_otp' => $otp,
        ])->assertStatus(200); // Muestra la vista de configuración de contraseña

        // 4. El usuario configura su propia contraseña
        $setupToken = session('password_setup_token');
        $this->assertNotNull($setupToken);

        $passwordElegida = 'MiContrasenaSegura2026!';
        $this->post(route('verification.setup-password'), [
            'setup_token' => $setupToken,
            'password' => $passwordElegida,
            'password_confirmation' => $passwordElegida,
        ])->assertRedirect(route('login'));

        // 5. Verificar que la cuenta ahora está verificada y la contraseña guardada
        $nuevoUsuario->refresh();
        $this->assertTrue($nuevoUsuario->hasVerifiedEmail());
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check($passwordElegida, $nuevoUsuario->password_hash));
    }

    /**
     * Eliminación de usuarios: Super-Admin puede eliminar usuarios sin transacciones.
     */
    public function test_super_admin_can_permanently_delete_user(): void
    {
        $superAdminRol = \App\Modulos\AdministracionSeguridad\Models\Rol::firstOrCreate(['nombre' => 'SUPER_ADMIN'], ['estado' => 'ACTIVO']);
        $adminRol = \App\Modulos\AdministracionSeguridad\Models\Rol::firstOrCreate(['nombre' => 'ADMIN'], ['estado' => 'ACTIVO']);

        $personaSuper = \App\Modulos\ClientesMascotas\Models\Persona::create([
            'documento' => 'SA-' . uniqid(),
            'nombre' => 'Super',
            'apellido1' => 'Admin',
            'email' => 'superadmin_' . uniqid() . '@petdiatria.com',
        ]);
        $superAdmin = Usuario::create([
            'id_persona' => $personaSuper->id_persona,
            'nombre_usuario' => 'superadmin_' . uniqid(),
            'password_hash' => \Illuminate\Support\Facades\Hash::make('Secret123!*'),
            'estado' => 'ACTIVO',
            'email_verified_at' => now(),
        ]);
        $superAdmin->roles()->attach($superAdminRol->id_rol);

        $persona = \App\Modulos\ClientesMascotas\Models\Persona::create([
            'documento' => 'DEL-' . uniqid(),
            'nombre' => 'Usuario',
            'apellido1' => 'ParaEliminar',
            'email' => 'para_eliminar_' . uniqid() . '@petdiatria.com',
        ]);

        $usuarioAEliminar = Usuario::create([
            'id_persona' => $persona->id_persona,
            'nombre_usuario' => 'user_del_' . uniqid(),
            'password_hash' => \Illuminate\Support\Facades\Hash::make('Secret123!*'),
            'estado' => 'ACTIVO',
            'email_verified_at' => now(),
        ]);
        $usuarioAEliminar->roles()->attach($adminRol->id_rol);

        $response = $this->actingAs($superAdmin)->delete(route('usuarios.destroy', $usuarioAEliminar->id_usuario));
        $response->assertRedirect(route('usuarios.index'));
        $response->assertSessionHas('success');

        // Confirmar eliminación en base de datos
        $this->assertDatabaseMissing('usuarios', ['id_usuario' => $usuarioAEliminar->id_usuario]);
        // Como la persona no tenía propietario ni profesional, también debe haberse limpiado
        $this->assertDatabaseMissing('personas', ['id_persona' => $persona->id_persona]);
    }

    /**
     * Eliminación de usuarios: Solo Super-Admin tiene autorización (no un rol común).
     */
    public function test_non_super_admin_cannot_delete_users(): void
    {
        $adminRol = \App\Modulos\AdministracionSeguridad\Models\Rol::firstOrCreate(['nombre' => 'ADMIN'], ['estado' => 'ACTIVO']);

        $personaAdmin = \App\Modulos\ClientesMascotas\Models\Persona::create([
            'documento' => 'NA-' . uniqid(),
            'nombre' => 'Normal',
            'apellido1' => 'Admin',
            'email' => 'admin_norm_' . uniqid() . '@petdiatria.com',
        ]);
        $normalAdmin = Usuario::create([
            'id_persona' => $personaAdmin->id_persona,
            'nombre_usuario' => 'normal_admin_' . uniqid(),
            'password_hash' => \Illuminate\Support\Facades\Hash::make('Secret123!*'),
            'estado' => 'ACTIVO',
            'email_verified_at' => now(),
        ]);
        $normalAdmin->roles()->attach($adminRol->id_rol);

        $personaOtro = \App\Modulos\ClientesMascotas\Models\Persona::create([
            'documento' => 'OTRO-' . uniqid(),
            'nombre' => 'Otro',
            'apellido1' => 'User',
            'email' => 'otro_' . uniqid() . '@petdiatria.com',
        ]);
        $otroUsuario = Usuario::create([
            'id_persona' => $personaOtro->id_persona,
            'nombre_usuario' => 'target_' . uniqid(),
            'password_hash' => \Illuminate\Support\Facades\Hash::make('Secret123!*'),
            'estado' => 'ACTIVO',
        ]);

        $response = $this->actingAs($normalAdmin)->delete(route('usuarios.destroy', $otroUsuario->id_usuario));
        $response->assertStatus(403);
        $this->assertDatabaseHas('usuarios', ['id_usuario' => $otroUsuario->id_usuario]);
    }

    /**
     * Eliminación de usuarios: Super-Admin no puede auto-eliminarse.
     */
    public function test_super_admin_cannot_delete_self(): void
    {
        $superAdminRol = \App\Modulos\AdministracionSeguridad\Models\Rol::firstOrCreate(['nombre' => 'SUPER_ADMIN'], ['estado' => 'ACTIVO']);

        $personaSelf = \App\Modulos\ClientesMascotas\Models\Persona::create([
            'documento' => 'SELF-' . uniqid(),
            'nombre' => 'Self',
            'apellido1' => 'Admin',
            'email' => 'self_' . uniqid() . '@petdiatria.com',
        ]);
        $superAdmin = Usuario::create([
            'id_persona' => $personaSelf->id_persona,
            'nombre_usuario' => 'super_self_' . uniqid(),
            'password_hash' => \Illuminate\Support\Facades\Hash::make('Secret123!*'),
            'estado' => 'ACTIVO',
            'email_verified_at' => now(),
        ]);
        $superAdmin->roles()->attach($superAdminRol->id_rol);

        $response = $this->actingAs($superAdmin)->delete(route('usuarios.destroy', $superAdmin->id_usuario));
        $response->assertSessionHas('error');
        $this->assertDatabaseHas('usuarios', ['id_usuario' => $superAdmin->id_usuario]);
    }

    /**
     * Eliminación de usuarios: Protección de integridad contable y financiera.
     */
    public function test_cannot_delete_user_with_financial_transactions(): void
    {
        $superAdminRol = \App\Modulos\AdministracionSeguridad\Models\Rol::firstOrCreate(['nombre' => 'SUPER_ADMIN'], ['estado' => 'ACTIVO']);
        $adminRol = \App\Modulos\AdministracionSeguridad\Models\Rol::firstOrCreate(['nombre' => 'ADMIN'], ['estado' => 'ACTIVO']);

        $personaSuper = \App\Modulos\ClientesMascotas\Models\Persona::create([
            'documento' => 'SA-' . uniqid(),
            'nombre' => 'Super',
            'apellido1' => 'Admin',
            'email' => 'super_' . uniqid() . '@petdiatria.com',
        ]);
        $superAdmin = Usuario::create([
            'id_persona' => $personaSuper->id_persona,
            'nombre_usuario' => 'super_trx_' . uniqid(),
            'password_hash' => \Illuminate\Support\Facades\Hash::make('Secret123!*'),
            'estado' => 'ACTIVO',
            'email_verified_at' => now(),
        ]);
        $superAdmin->roles()->attach($superAdminRol->id_rol);

        $personaCajero = \App\Modulos\ClientesMascotas\Models\Persona::create([
            'documento' => 'CAJ-' . uniqid(),
            'nombre' => 'Cajero',
            'apellido1' => 'Ventas',
            'email' => 'cajero_' . uniqid() . '@petdiatria.com',
        ]);
        $cajero = Usuario::create([
            'id_persona' => $personaCajero->id_persona,
            'nombre_usuario' => 'cajero_' . uniqid(),
            'password_hash' => \Illuminate\Support\Facades\Hash::make('Secret123!*'),
            'estado' => 'ACTIVO',
            'email_verified_at' => now(),
        ]);
        $cajero->roles()->attach($adminRol->id_rol);

        // Crear una venta vinculada a este cajero
        \App\Modulos\InventarioProductos\Models\Venta::create([
            'id_usuario' => $cajero->id_usuario,
            'fecha_hora' => now(),
            'total' => 150.00,
            'estado' => 'COMPLETADA',
        ]);

        $response = $this->actingAs($superAdmin)->delete(route('usuarios.destroy', $cajero->id_usuario));
        $response->assertSessionHas('error');
        $this->assertDatabaseHas('usuarios', ['id_usuario' => $cajero->id_usuario]);
    }
}
