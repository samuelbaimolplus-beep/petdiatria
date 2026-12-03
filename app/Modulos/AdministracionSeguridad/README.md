# Administración y Seguridad

Usuarios, roles, permisos, autenticación, configuración y auditoría.

Namespace: `App\Modulos\AdministracionSeguridad`.

- `Http/Controllers/Api/CargoController.php`
- `Http/Controllers/Api/CuentaController.php`
- `Http/Controllers/Api/PermisoController.php`
- `Http/Controllers/Api/RolController.php`
- `Http/Controllers/Api/UsuarioController.php`
- `Http/Controllers/Web/AuditoriaWebController.php`
- `Http/Controllers/Web/AuthController.php`
- `Http/Controllers/Web/ConfiguracionWebController.php`
- `Http/Controllers/Web/PasswordResetController.php`
- `Http/Controllers/Web/PerfilWebController.php`
- `Http/Controllers/Web/UsuarioWebController.php`
- `Http/Resources/CargoResource.php`
- `Http/Resources/CuentaResource.php`
- `Http/Resources/PermisoResource.php`
- `Http/Resources/RolResource.php`
- `Http/Resources/UsuarioResource.php`
- `Services/AuditService.php`
- `Services/PermisosSistema.php`
- `Services/TotpService.php`

Mapa general y dependencias: [Organización por paquetes](../../../docs/ORGANIZACION_PAQUETES.md).

## Modelos

- `Models/AuditoriaLog.php`
- `Models/Cargo.php`
- `Models/Configuracion.php`
- `Models/Cuenta.php`
- `Models/Permiso.php`
- `Models/RegistroAcceso.php`
- `Models/Rol.php`
- `Models/RolPermiso.php`
- `Models/User.php`
- `Models/Usuario.php`

Las relaciones con otros paquetes se importan explícitamente. Las factories permanecen en `database/factories/` y se asocian mediante `UseFactory`.
