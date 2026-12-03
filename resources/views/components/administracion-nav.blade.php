@props(['usuario', 'lateral' => false])

@php
    $enlaces = [];
    if ($usuario?->canAccessModule('usuarios')) {
        $enlaces[] = ['Usuarios', 'usuarios.index', ['tab' => 'usuarios'], 'users'];
        $enlaces[] = ['Roles y permisos', 'usuarios.index', ['tab' => 'roles'], 'shield-check'];
        $enlaces[] = ['Accesos', 'usuarios.accesos', [], 'clock'];
        if ($usuario->hasRole(['SUPER_ADMIN', 'SUPER-ADMIN'])) {
            $enlaces[] = ['Bitácora', 'usuarios.auditoria', [], 'file-search'];
        }
    }
    if ($usuario?->canAccessModule('configuracion')) {
        $enlaces[] = ['Configuración', 'configuracion.index', [], 'settings'];
        if ($usuario->canAccessModule('plantillas')) {
            $enlaces[] = ['Plantillas', 'configuracion.plantillas', [], 'mail'];
        }
    }

    $pestana = request()->query('tab') === 'roles' ? 'roles' : 'usuarios';
@endphp

@if ($enlaces)
    <div @class(['mb-5' => ! $lateral])>
        @if ($lateral)
            <p class="px-2.5 text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Administración</p>
        @endif

        <nav aria-label="{{ $lateral ? 'Menú de administración' : 'Secciones de administración' }}"
            @class(['mt-2 liquid-glass-card space-y-1 p-1.5' => $lateral, 'flex flex-wrap gap-2' => ! $lateral])>
            @foreach ($enlaces as [$nombre, $ruta, $parametros, $icono])
                @php
                    $activo = request()->routeIs($ruta) && (! isset($parametros['tab']) || $parametros['tab'] === $pestana);
                @endphp
                <a href="{{ route($ruta, $parametros) }}" @if ($activo) aria-current="page" @endif
                    @class([
                        'focus-ring flex min-h-11 items-center gap-2 rounded-xl px-3 py-2 text-sm',
                        'liquid-glass-active font-semibold' => $activo,
                        'font-medium text-slate-700 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800' => ! $activo,
                    ])>
                    <i data-lucide="{{ $icono }}" class="size-4 shrink-0" aria-hidden="true"></i>
                    @if ($lateral)
                        <x-sidebar-module-label :name="$nombre" :destination="isset($parametros['tab']) && $parametros['tab'] === 'roles' ? $ruta.':roles' : $ruta" />
                    @else
                        <span>{{ $nombre }}</span>
                    @endif
                </a>
            @endforeach
        </nav>
    </div>
@endif
