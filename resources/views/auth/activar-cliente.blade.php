<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <title>Activar cuenta de cliente — La Petdiatría</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="grid min-h-screen place-items-center bg-slate-50 p-4 text-slate-900">
    <main class="w-full max-w-md rounded-2xl border bg-white p-6 shadow-sm">
        <h1 class="text-xl font-bold">Activa tu cuenta de cliente</h1>
        <p class="mt-2 text-sm text-slate-600">Usuario <strong>{{ $usuario->nombre_usuario }}</strong>. Elige tu contraseña personal.</p>
        <x-errores-formulario />
        <form method="POST" action="{{ request()->fullUrl() }}" class="mt-5 space-y-4">
            @csrf
            <x-field label="Contraseña" required>
                <x-input type="password" name="password" autocomplete="new-password" required />
            </x-field>
            <x-field label="Confirma tu contraseña" required>
                <x-input type="password" name="password_confirmation" autocomplete="new-password" required />
            </x-field>
            <x-button type="submit">Activar cuenta</x-button>
        </form>
    </main>
</body>
</html>
