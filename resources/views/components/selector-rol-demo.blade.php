@props(['currentRole', 'simulacion', 'rolesSimulables'])
<div class="block text-xs font-medium text-slate-600 dark:text-slate-300">
    Rol efectivo: <strong>{{ $currentRole }}</strong>
    <form action="{{ route('demo.switch-role') }}" method="POST" class="mt-2 flex gap-2">
        @csrf
        <select name="role" aria-label="Rol a simular" class="min-w-0 flex-1 rounded-lg border border-slate-300 bg-white px-2 py-2 text-xs dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
            <option value="SUPER_ADMIN" @selected(!$simulacion)>Superadministración</option>
            @foreach ($rolesSimulables as $rolDemo)
                @php($codigo = \App\Modulos\AdministracionSeguridad\Services\PermisosSistema::nombre($rolDemo->nombre))
                <option value="{{ $codigo }}" @selected($simulacion?->getKey() === $rolDemo->getKey())>{{ \App\Modulos\AdministracionSeguridad\Services\PermisosSistema::ROLES_SIMULABLES[$codigo] }}</option>
            @endforeach
        </select>
        <x-button size="sm" type="submit">Aplicar</x-button>
    </form>
</div>
