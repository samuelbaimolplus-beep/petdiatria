<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full bg-slate-50 dark:bg-slate-950">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ isset($title) ? $title . ' — ' . \App\Modulos\AdministracionSeguridad\Models\Configuracion::get('clinica_nombre', 'La Petdiatría') : \App\Modulos\AdministracionSeguridad\Models\Configuracion::get('clinica_nombre', 'La Petdiatría') . ' — Sistema Veterinario' }}</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">

    <!-- Fonts & CSS -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <!-- Chart.js v4 -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <!-- Dark mode detection script inline to avoid FOUC (Mejora 6.2) -->
    <script>
        if (localStorage.getItem('theme') === 'dark' || (!('theme' in localStorage) && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        } else {
            document.documentElement.classList.remove('dark');
        }
    </script>

    <style>
        [x-cloak] { display: none !important; }

        /* Mantiene separados el acento de marca y el índigo semántico. */
        html.dark :is([class~="bg-primary-50"], [class~="bg-primary-100"], [class*="bg-primary-50/"], [class*="bg-primary-100/"]) { background-color: rgba(15, 118, 110, .18) !important; }
        html.dark :is([class~="bg-indigo-50"], [class~="bg-indigo-100"], [class*="bg-indigo-50/"], [class*="bg-indigo-100/"]) { background-color: rgba(99, 102, 241, .18) !important; }
        html.dark :is([class~="text-primary-500"], [class~="text-primary-600"], [class~="text-primary-700"], [class~="text-primary-800"], [class~="text-primary-900"], [class~="text-primary-950"]) { color: #5eead4 !important; }
        html.dark :is([class~="text-indigo-500"], [class~="text-indigo-600"], [class~="text-indigo-700"], [class~="text-indigo-800"], [class~="text-indigo-900"], [class~="text-indigo-950"]) { color: #c7d2fe !important; }
        html.dark :is([class~="border-primary-100"], [class~="border-primary-200"], [class~="border-primary-300"]) { border-color: rgba(45, 212, 191, .34) !important; }
        html.dark :is([class~="border-indigo-100"], [class~="border-indigo-200"], [class~="border-indigo-300"]) { border-color: rgba(99, 102, 241, .34) !important; }
        html.dark svg:is(.text-primary-400, .text-primary-500, .text-primary-600, .text-primary-700) { color: #5eead4 !important; }
        html.dark svg:is(.text-indigo-400, .text-indigo-500, .text-indigo-600, .text-indigo-700) { color: #c7d2fe !important; }

        html.dark :is([class~="bg-emerald-50"], [class~="bg-emerald-100"], [class*="bg-emerald-50/"], [class*="bg-emerald-100/"], [class~="bg-teal-50"], [class~="bg-teal-100"], [class*="bg-teal-50/"], [class*="bg-teal-100/"]) { background-color: rgba(16, 185, 129, .16) !important; }
        html.dark :is([class~="text-emerald-500"], [class~="text-emerald-600"], [class~="text-emerald-700"], [class~="text-emerald-800"], [class~="text-emerald-900"], [class~="text-teal-500"], [class~="text-teal-600"], [class~="text-teal-700"], [class~="text-teal-800"], [class~="text-teal-900"]) { color: #6ee7b7 !important; }
        html.dark :is([class~="border-emerald-100"], [class~="border-emerald-200"], [class~="border-emerald-300"], [class~="border-teal-100"], [class~="border-teal-200"], [class~="border-teal-300"]) { border-color: rgba(16, 185, 129, .34) !important; }
        html.dark svg:is(.text-emerald-400, .text-emerald-500, .text-emerald-600, .text-emerald-700, .text-teal-400, .text-teal-500, .text-teal-600, .text-teal-700) { color: #6ee7b7 !important; }

        html.dark :is([class~="bg-amber-50"], [class~="bg-amber-100"], [class*="bg-amber-50/"], [class*="bg-amber-100/"]) { background-color: rgba(245, 158, 11, .16) !important; }
        html.dark :is([class~="text-amber-500"], [class~="text-amber-600"], [class~="text-amber-700"], [class~="text-amber-800"], [class~="text-amber-900"]) { color: #fcd34d !important; }
        html.dark :is([class~="border-amber-100"], [class~="border-amber-200"], [class~="border-amber-300"]) { border-color: rgba(245, 158, 11, .34) !important; }
        html.dark svg:is(.text-amber-400, .text-amber-500, .text-amber-600, .text-amber-700) { color: #fcd34d !important; }

        html.dark :is([class~="bg-rose-50"], [class~="bg-rose-100"], [class*="bg-rose-50/"], [class*="bg-rose-100/"], [class~="bg-pink-50"], [class~="bg-pink-100"], [class*="bg-pink-50/"], [class*="bg-pink-100/"]) { background-color: rgba(244, 63, 94, .16) !important; }
        html.dark :is([class~="text-rose-500"], [class~="text-rose-600"], [class~="text-rose-700"], [class~="text-rose-800"], [class~="text-rose-900"], [class~="text-pink-500"], [class~="text-pink-600"], [class~="text-pink-700"], [class~="text-pink-800"], [class~="text-pink-900"]) { color: #fda4af !important; }
        html.dark :is([class~="border-rose-100"], [class~="border-rose-200"], [class~="border-rose-300"], [class~="border-pink-100"], [class~="border-pink-200"], [class~="border-pink-300"]) { border-color: rgba(244, 63, 94, .34) !important; }
        html.dark svg:is(.text-rose-400, .text-rose-500, .text-rose-600, .text-rose-700, .text-pink-400, .text-pink-500, .text-pink-600, .text-pink-700) { color: #fda4af !important; }

        html.dark :is([class~="bg-violet-50"], [class~="bg-violet-100"], [class*="bg-violet-50/"], [class*="bg-violet-100/"], [class~="bg-purple-50"], [class~="bg-purple-100"], [class*="bg-purple-50/"], [class*="bg-purple-100/"]) { background-color: rgba(139, 92, 246, .17) !important; }
        html.dark :is([class~="text-violet-500"], [class~="text-violet-600"], [class~="text-violet-700"], [class~="text-violet-800"], [class~="text-violet-900"], [class~="text-purple-500"], [class~="text-purple-600"], [class~="text-purple-700"], [class~="text-purple-800"], [class~="text-purple-900"]) { color: #c4b5fd !important; }
        html.dark :is([class~="border-violet-100"], [class~="border-violet-200"], [class~="border-violet-300"], [class~="border-purple-100"], [class~="border-purple-200"], [class~="border-purple-300"]) { border-color: rgba(139, 92, 246, .34) !important; }
        html.dark svg:is(.text-violet-400, .text-violet-500, .text-violet-600, .text-violet-700, .text-purple-400, .text-purple-500, .text-purple-600, .text-purple-700) { color: #c4b5fd !important; }

        html.dark :is([class~="bg-sky-50"], [class~="bg-sky-100"], [class*="bg-sky-50/"], [class*="bg-sky-100/"], [class~="bg-blue-50"], [class~="bg-blue-100"], [class*="bg-blue-50/"], [class*="bg-blue-100/"], [class~="bg-cyan-50"], [class~="bg-cyan-100"], [class*="bg-cyan-50/"], [class*="bg-cyan-100/"]) { background-color: rgba(14, 165, 233, .16) !important; }
        html.dark :is([class~="text-sky-500"], [class~="text-sky-600"], [class~="text-sky-700"], [class~="text-sky-800"], [class~="text-sky-900"], [class~="text-blue-500"], [class~="text-blue-600"], [class~="text-blue-700"], [class~="text-blue-800"], [class~="text-blue-900"], [class~="text-cyan-500"], [class~="text-cyan-600"], [class~="text-cyan-700"], [class~="text-cyan-800"], [class~="text-cyan-900"]) { color: #7dd3fc !important; }
        html.dark :is([class~="border-sky-100"], [class~="border-sky-200"], [class~="border-sky-300"], [class~="border-blue-100"], [class~="border-blue-200"], [class~="border-blue-300"], [class~="border-cyan-100"], [class~="border-cyan-200"], [class~="border-cyan-300"]) { border-color: rgba(14, 165, 233, .34) !important; }
        html.dark svg:is(.text-sky-400, .text-sky-500, .text-sky-600, .text-sky-700, .text-blue-400, .text-blue-500, .text-blue-600, .text-blue-700, .text-cyan-400, .text-cyan-500, .text-cyan-600, .text-cyan-700) { color: #7dd3fc !important; }

        /* Superficies neutras compactas, chips y controles sin acento de color. */
        html.dark :is([class~="bg-slate-50"], [class~="bg-slate-100"], [class*="bg-slate-50/"], [class*="bg-slate-100/"]) { background-color: #1e293b !important; }
        html.dark :is([class~="border-slate-50"], [class~="border-slate-100"], [class~="border-slate-200"], [class~="border-slate-300"], [class*="border-slate-100/"], [class*="border-slate-200/"], [class*="border-slate-300/"]) { border-color: #334155 !important; }
        html.dark :is([class~="divide-slate-50"], [class~="divide-slate-100"], [class~="divide-slate-200"], [class*="divide-slate-100/"], [class*="divide-slate-200/"]) > :not(:last-child) { border-color: #334155 !important; }
        html.dark table tbody tr + tr { border-top-color: #334155 !important; }
        html.dark hr { border-color: #334155 !important; }
        html.dark svg:is(.text-slate-300, .text-slate-400, .text-slate-500, .text-slate-600) { color: #94a3b8 !important; }
        html.dark .dark-owner-avatar { background-color: #312e81 !important; color: #e0e7ff !important; box-shadow: 0 0 0 2px rgba(129, 140, 248, .28); }
        html.dark .dark-pet-chip { background-color: #1e293b !important; border-color: #475569 !important; color: #e2e8f0 !important; }
        html.dark .dark-pet-chip svg { color: #a5b4fc !important; }
        html.dark .dark-pet-chip .pet-chip-breed { color: #94a3b8 !important; }

        /* Fuerza una superficie uniforme para divisores con y sin opacidad. */
        html.dark [class*="divide-slate-"] > :not(:last-child) { border-color: #334155 !important; }
        html.dark [class*="border-white"], html.dark [class*="divide-white"] > :not(:last-child) { border-color: #334155 !important; }
        html.dark table :is(th, td), html.dark .divide-y > :not(:last-child) { border-color: #334155 !important; }
        html.dark :is(svg, i).text-orange-400, html.dark :is(svg, i).text-orange-500, html.dark :is(svg, i).text-orange-600,
        html.dark :is(svg, i).text-yellow-400, html.dark :is(svg, i).text-yellow-500, html.dark :is(svg, i).text-yellow-600,
        html.dark :is(svg, i).text-lime-400, html.dark :is(svg, i).text-lime-500, html.dark :is(svg, i).text-lime-600,
        html.dark :is(svg, i).text-fuchsia-400, html.dark :is(svg, i).text-fuchsia-500, html.dark :is(svg, i).text-fuchsia-600 { color: #cbd5e1 !important; }
        html.dark :is([class~="bg-orange-50"], [class~="bg-orange-100"], [class*="bg-orange-50/"], [class*="bg-orange-100/"], [class~="bg-yellow-50"], [class~="bg-yellow-100"], [class*="bg-yellow-50/"], [class*="bg-yellow-100/"], [class~="bg-lime-50"], [class~="bg-lime-100"], [class*="bg-lime-50/"], [class*="bg-lime-100/"], [class~="bg-fuchsia-50"], [class~="bg-fuchsia-100"], [class*="bg-fuchsia-50/"], [class*="bg-fuchsia-100/"]) { background-color: #334155 !important; }
        html.dark :is([class~="text-orange-500"], [class~="text-orange-600"], [class~="text-orange-700"], [class~="text-yellow-500"], [class~="text-yellow-600"], [class~="text-yellow-700"], [class~="text-lime-500"], [class~="text-lime-600"], [class~="text-lime-700"], [class~="text-fuchsia-500"], [class~="text-fuchsia-600"], [class~="text-fuchsia-700"]) { color: #cbd5e1 !important; }
    </style>
</head>
<body
    class="h-full bg-slate-50 dark:bg-slate-950 text-slate-900 dark:text-slate-100 antialiased font-sans transition-colors duration-150"
    x-data="{
        mobileNavOpen: false,
        mobileNavTrigger: null,
        sidebarCollapsed: localStorage.getItem('clinic-sidebar-collapsed') === 'true',
        openModules(trigger) { this.mobileNavTrigger = trigger; this.mobileNavOpen = true; this.$nextTick(() => this.$refs.closeModules?.focus()); },
        closeModules() { this.mobileNavOpen = false; this.mobileNavTrigger?.focus(); },
        toggleSidebar() { this.sidebarCollapsed = !this.sidebarCollapsed; localStorage.setItem('clinic-sidebar-collapsed', this.sidebarCollapsed); },
        searchOpen: false,
        searchInput: '',
        searchResults: { clientes: [], mascotas: [], citas: [] },
        searchLoading: false,
        darkMode: document.documentElement.classList.contains('dark')
    }"
    @keydown.slash.window="if ($event.target.tagName !== 'INPUT' && $event.target.tagName !== 'TEXTAREA') { $event.preventDefault(); searchOpen = true; $nextTick(() => $refs.globalSearchInput?.focus()); }"
    @keydown.cmd.k.window="$event.preventDefault(); searchOpen = true; $nextTick(() => $refs.globalSearchInput?.focus());"
    @keydown.ctrl.k.window="$event.preventDefault(); searchOpen = true; $nextTick(() => $refs.globalSearchInput?.focus());"
>

    <x-toast />
    @auth
        <x-asistente-voz />
    @endauth
    <dialog id="clinic-action-dialog" aria-labelledby="clinic-action-title" class="m-auto max-h-[90dvh] w-[calc(100%-1rem)] max-w-5xl overflow-y-auto rounded-2xl bg-white p-4 text-slate-900 shadow-xl backdrop:bg-slate-900/50 sm:p-6 dark:bg-slate-900 dark:text-slate-100 [&.clinic-drawer]:mr-0 [&.clinic-drawer]:max-h-dvh [&.clinic-drawer]:min-h-dvh [&.clinic-drawer]:max-w-2xl">
        <div class="mb-3 flex items-center justify-between gap-3">
            <h2 id="clinic-action-title" class="sr-only">Acciones de la clínica</h2>
            <p role="status" class="text-sm text-slate-700 dark:text-slate-200"></p>
            <button type="button" data-dialog-close class="shrink-0 rounded-lg border px-3 py-2 text-sm font-medium">Cerrar</button>
        </div>
        <div data-dialog-content></div>
    </dialog>
    <x-confirm-modal />

    @php
        /** @var \App\Modulos\AdministracionSeguridad\Models\Usuario|null $currentUser */
        $currentUser = Auth::user();
        $currentRole = $currentUser ? $currentUser->rol_principal : 'ADMIN';
        $navigation = \App\Support\ClinicNavigation::groups($currentUser);
        $availableNavigation = [];
        foreach ($navigation as $navigationGroup) {
            $availableNavigation = array_merge($availableNavigation, $navigationGroup);
        }
        $navigationAreas = [
            'Recepción y gestión general' => ['citas.index', 'clientes.index', 'recordatorios.index'],
            'Clínica veterinaria' => ['atenciones.index', 'historial.index', 'cirugias.index', 'internaciones.index', 'profesionales.index'],
            'Estética y servicios' => ['domicilios.index', 'servicios.index', 'paquetes.index', 'paquetes.suscripciones'],
            'Administración' => [
                'caja.index', 'inventario.index', 'inventario.lotes.index', 'inventario.movimientos',
                'petshop.index', 'petshop.movimientos', 'compras.index', 'compras.proveedores',
                'catalogo.especies-razas', 'reportes.index', 'reportes.vacunaciones', 'reportes.pacientes-atendidos',
            ],
        ];
        foreach ($navigationAreas as $area => $routes) {
            $navigationAreas[$area] = array_intersect_key($availableNavigation, array_flip($routes));
        }
        $navigationAreas = array_filter($navigationAreas);
        $mobileLinks = \App\Support\ClinicNavigation::shortcuts($navigation, $currentUser, 3);
        $activeModule = \App\Support\ClinicNavigation::activeRoute($navigation);
        $clinicaNombre = \App\Modulos\AdministracionSeguridad\Models\Configuracion::get('clinica_nombre', 'La Petdiatría');
        $clinicaLogo = \App\Modulos\AdministracionSeguridad\Models\Configuracion::get('clinica_logo');

        $canSimulateRoles = Route::has('demo.switch-role') && \App\Modulos\AdministracionSeguridad\Services\PermisosSistema::puedeSimular($currentUser);
        $simulacion = $canSimulateRoles ? \App\Modulos\AdministracionSeguridad\Services\PermisosSistema::rolSimulado($currentUser) : null;
        $enSimulacion = $canSimulateRoles && \App\Modulos\AdministracionSeguridad\Services\PermisosSistema::enSimulacion($currentUser);
        $rolesSimulables = $canSimulateRoles ? \App\Modulos\AdministracionSeguridad\Services\PermisosSistema::rolesSimulables() : collect();
    @endphp

    <!-- Barra de progreso superior estilo Apple al cambiar de módulo -->
    <div id="apple-top-loader" class="apple-top-loader"></div>

    <!-- Píldora Dynamic Island con cristal líquido que indica la carga del módulo -->
    <div id="apple-dynamic-island-loader" class="apple-dynamic-island-loader">
        <div class="apple-spinner"></div>
        <span id="apple-island-text">Cargando módulo...</span>
    </div>

    <div class="min-h-full flex flex-col lg:flex-row">

        <!-- Mobile Drawer Overlay -->
        <div
            x-show="mobileNavOpen"
            x-cloak
            class="fixed inset-0 z-40 bg-slate-900/40 lg:hidden"
            @click="closeModules()"
            x-transition.opacity
        ></div>

        <!-- Navegación lateral adaptable -->
        <aside
            data-clinic-nav="sidebar"
            class="fixed inset-y-0 left-0 z-50 flex w-[260px] max-w-[85vw] sm:max-w-none flex-col border-r border-slate-200/70 dark:border-slate-800 bg-white dark:bg-slate-900 transition-[width,transform] duration-300 ease-in-out lg:sticky lg:top-0 lg:h-screen lg:shrink-0 lg:translate-x-0 lg:z-auto overflow-hidden"
            :class="[
                mobileNavOpen ? 'visible translate-x-0' : 'invisible -translate-x-full lg:visible lg:translate-x-0',
                sidebarCollapsed ? 'lg:!w-[72px]' : 'lg:!w-[260px]'
            ]"
            :data-collapsed="sidebarCollapsed ? 'true' : 'false'"
            id="panel-modulos"
            aria-label="Barra lateral"
            @keydown.escape.window="if (mobileNavOpen) closeModules()"
        >
            <!-- Logo de la clínica -->
            <div class="flex h-16 shrink-0 items-center justify-between border-b border-slate-200/60 dark:border-slate-800/80 px-3.5 lg:px-4 relative z-10">
                <a href="{{ route('dashboard') }}" class="clinic-sidebar-brand flex items-center gap-3 min-w-0">
                    @if($clinicaLogo && file_exists(public_path('storage/' . $clinicaLogo)))
                        <img src="{{ asset('storage/' . $clinicaLogo) }}" alt="{{ $clinicaNombre }}" class="size-9 rounded-xl object-contain ring-1 ring-slate-200 dark:ring-slate-700 p-0.5 bg-white shrink-0">
                    @else
                        <div class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-primary-600 text-white shadow-sm ring-1 ring-primary-500/30">
                            <i data-lucide="paw-print" class="size-5"></i>
                        </div>
                    @endif
                    <div class="clinic-sidebar-copy min-w-0 truncate">
                        <span class="block text-sm font-bold tracking-tight text-slate-900 dark:text-slate-100 leading-tight truncate">{{ $clinicaNombre }}</span>
                        <span class="block text-[11px] font-medium text-slate-400 dark:text-slate-500 leading-none">Sistema de gestión veterinaria</span>
                    </div>
                </a>

                <button
                    type="button"
                    class="clinic-sidebar-collapse hidden size-8 shrink-0 items-center justify-center rounded-lg text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-slate-700 dark:hover:text-slate-200 lg:inline-flex"
                    @click="toggleSidebar()"
                    :aria-label="sidebarCollapsed ? 'Expandir barra lateral' : 'Contraer barra lateral'"
                    :title="sidebarCollapsed ? 'Expandir barra lateral' : 'Contraer barra lateral'"
                >
                    <i data-lucide="panel-left-close" class="size-4" x-show="!sidebarCollapsed"></i>
                    <i data-lucide="panel-left-open" class="size-4" x-show="sidebarCollapsed" x-cloak></i>
                </button>

                <button
                    type="button"
                    class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-slate-600 dark:hover:text-slate-300 lg:hidden"
                    @click="closeModules()"
                    x-ref="closeModules"
                    aria-label="Cerrar panel de módulos"
                >
                    <i data-lucide="x" class="size-5"></i>
                </button>
            </div>

            <!-- Navegación por secciones -->
            <div class="flex-1 overflow-y-auto px-3.5 py-4 space-y-6 relative z-10">

                <nav aria-label="Inicio">
                    <a href="{{ route('dashboard') }}" @if (request()->routeIs('dashboard')) aria-current="page" @endif
                        @class(['focus-ring flex min-h-11 items-center gap-3 rounded-xl px-3.5 py-2 text-sm font-medium', 'liquid-glass-active font-semibold' => request()->routeIs('dashboard'), 'text-slate-700 dark:text-slate-300' => ! request()->routeIs('dashboard')])>
                        <i data-lucide="layout-dashboard" class="size-4 shrink-0" aria-hidden="true"></i>
                        Inicio
                    </a>
                </nav>

                @foreach ($navigationAreas as $group => $links)
                    @php
                        $areaKind = match ($group) {
                            'Clínica veterinaria' => 'clinical',
                            'Estética y servicios' => 'aesthetic',
                            'Recepción y gestión general' => 'reception',
                            default => 'administration',
                        };
                    @endphp
                    <div class="clinic-nav-section" data-area="{{ $areaKind }}">
                        <p class="clinic-nav-section-label px-2.5 text-xs font-bold uppercase tracking-wide text-slate-500 dark:text-slate-400">
                            <span class="clinic-nav-dot" aria-hidden="true"></span>
                            {{ $group }}
                        </p>
                        <nav aria-label="{{ $group }}" class="mt-2 liquid-glass-card space-y-1 p-1.5">
                            @foreach ($links as $route => $link)
                                <a href="{{ route($route) }}" @if ($activeModule === $route) aria-current="location" @endif
                                    @class([
                                        'focus-ring flex min-h-11 items-center gap-3 rounded-xl px-3.5 py-2 text-sm font-medium hover:bg-slate-100 dark:hover:bg-slate-800',
                                        'liquid-glass-active font-semibold' => $activeModule === $route,
                                        'text-slate-700 dark:text-slate-300' => $activeModule !== $route,
                                    ])>
                                    <i data-lucide="{{ $link['icon'] }}" class="size-4 shrink-0" aria-hidden="true"></i>
                                    <x-sidebar-module-label :name="$link['label']" :destination="$route" />
                                </a>
                            @endforeach
                        </nav>
                    </div>
                @endforeach

                <x-administracion-nav :usuario="$currentUser" lateral />

            </div>

            @if (Route::has('demo.switch-role') && $canSimulateRoles)
            <!-- Selector de Rol Demo en el pie de la barra lateral (Control Jerárquico) -->
            <div class="border-t border-slate-100 dark:border-slate-800 p-3 bg-slate-50/50 dark:bg-slate-900/50 relative z-10 backdrop-blur-md">
                <div class="rounded-xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-800/70 p-2.5 shadow-xs">
                    <div class="flex items-center justify-between text-xs">
                        <span class="text-slate-400 dark:text-slate-400 font-medium">Rol activo:</span>
                        <x-badge tone="primary">{{ $currentRole }}</x-badge>
                    </div>
                    <form action="{{ route('demo.switch-role') }}" method="POST" class="mt-2">
                        @csrf
                        <select
                            name="role"
                            onchange="this.form.submit()"
                            class="block w-full rounded-lg border-0 bg-slate-50 dark:bg-slate-900 px-2 py-1.5 text-xs font-semibold text-slate-700 dark:text-slate-200 ring-1 ring-inset ring-slate-200 dark:ring-slate-700 focus-ring cursor-pointer"
                        >
                            <option value="SUPER_ADMIN" @selected(!$simulacion)>Superadministración</option>
                            @foreach($rolesSimulables as $rolDemo)
                                @php($codigoRol = \App\Modulos\AdministracionSeguridad\Services\PermisosSistema::nombre($rolDemo->nombre))
                                <option value="{{ $codigoRol }}" @selected($simulacion?->getKey() === $rolDemo->getKey())>Simular {{ \App\Modulos\AdministracionSeguridad\Services\PermisosSistema::ROLES_SIMULABLES[$codigoRol] }}</option>
                            @endforeach
                        </select>
                    </form>
                </div>
            </div>
            @endif
        </aside>

        <!-- Área principal de trabajo -->
        <div class="flex flex-1 flex-col min-w-0 overflow-x-hidden">

            @if($enSimulacion)
                <form method="POST" action="{{ route('demo.switch-role') }}" class="flex items-center justify-between gap-3 bg-amber-100 px-4 py-2 text-sm text-amber-950" role="status">
                    @csrf
                    <input type="hidden" name="role" value="SUPER_ADMIN">
                    <span>{{ $simulacion ? 'Simulando '.$currentRole : 'El rol simulado ya no está disponible' }}</span>
                    <button type="submit" class="font-semibold underline">Finalizar simulación</button>
                </form>
            @endif

            <!-- Barra superior (Header / Topbar) -->
            <header class="sticky top-0 z-30 flex h-16 shrink-0 items-center justify-between border-b border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 px-3 sm:px-6">
                
                <!-- Izquierda: Botón Móvil -->
                <div class="flex items-center gap-2.5 lg:hidden min-w-0">
                    <button
                        type="button"
                        class="rounded-xl p-2 text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-slate-700 dark:hover:text-slate-300 focus-ring shrink-0"
                        @click="openModules($el)"
                        :aria-expanded="mobileNavOpen"
                        aria-controls="panel-modulos"
                        aria-label="Abrir panel de módulos"
                    >
                        <i data-lucide="menu" class="size-5"></i>
                    </button>
                    <span class="text-sm font-bold text-slate-900 dark:text-slate-100 truncate max-w-[130px] sm:max-w-none">{{ $clinicaNombre }}</span>
                </div>

                <!-- Centro: Barra de búsqueda centrada con atajos kbd -->
                <div class="hidden sm:flex flex-1 justify-center max-w-xl mx-auto px-4">
                    <button
                        type="button"
                        @click="searchOpen = true; $nextTick(() => $refs.globalSearchInput?.focus())"
                        class="group flex w-full max-w-md items-center justify-between rounded-xl border border-slate-200/80 dark:border-slate-700/80 bg-slate-50/70 dark:bg-slate-800/60 px-3.5 py-1.5 text-sm text-slate-400 dark:text-slate-400 shadow-xs hover:border-slate-300 dark:hover:border-slate-600 hover:bg-white dark:hover:bg-slate-800 transition-all cursor-pointer"
                    >
                        <div class="flex items-center gap-2.5">
                            <i data-lucide="search" class="size-4 text-slate-400 group-hover:text-slate-600 dark:group-hover:text-slate-300 transition-colors"></i>
                            <span class="text-slate-400 font-normal">Buscar clientes o mascotas...</span>
                        </div>
                        <div class="flex items-center gap-1 text-[11px] font-semibold text-slate-400">
                            <kbd class="rounded border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-1.5 py-0.5 shadow-2xs text-slate-500 dark:text-slate-400">/</kbd>
                            <kbd class="rounded border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 px-1.5 py-0.5 shadow-2xs text-slate-500 dark:text-slate-400">⌘K</kbd>
                        </div>
                    </button>
                </div>

                <!-- Derecha: Notificaciones, Avatar y Menú de Usuario -->
                <div class="flex items-center gap-1.5 sm:gap-3 shrink-0">
                    
                    <!-- Buscador móvil -->
                    <button
                        type="button"
                        @click="searchOpen = true; $nextTick(() => $refs.globalSearchInput?.focus())"
                        class="sm:hidden rounded-xl p-2 text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800"
                    >
                        <i data-lucide="search" class="size-5"></i>
                    </button>

                    <!-- Campana de notificaciones con badge dinámico y dropdown real -->
                    <div
                        class="relative"
                        x-data="{
                            open: false,
                            notificaciones: [],
                            total: 0,
                            loading: false,
                            async fetchNotificaciones() {
                                this.loading = true;
                                try {
                                    const res = await fetch('{{ route('notificaciones.index') }}');
                                    if (res.ok) {
                                        const data = await res.json();
                                        this.notificaciones = data.notificaciones || [];
                                        this.total = data.total || 0;
                                    }
                                } catch (e) {
                                    console.error('Error al cargar notificaciones:', e);
                                } finally {
                                    this.loading = false;
                                    this.$nextTick(() => { if (window.lucide) lucide.createIcons(); });
                                }
                            },
                            async clickNotificacion(item) {
                                try {
                                    await fetch(`/notificaciones/${item.id}/leer`, {
                                        method: 'PATCH',
                                        headers: {
                                            'Content-Type': 'application/json',
                                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                                        }
                                    });
                                    item.leida = true;
                                    if (this.total > 0) this.total--;
                                } catch (e) {
                                    console.error(e);
                                }
                                window.dispatchEvent(new CustomEvent('petdiatria:navigate', { detail: item.url }));
                            },
                            async marcarTodas() {
                                try {
                                    const res = await fetch('{{ route('notificaciones.leer-todas') }}', {
                                        method: 'POST',
                                        headers: {
                                            'Content-Type': 'application/json',
                                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                                        }
                                    });
                                    if (res.ok) {
                                        this.notificaciones.forEach(n => n.leida = true);
                                        this.total = 0;
                                    }
                                } catch (e) {
                                    console.error(e);
                                }
                            }
                        }"
                        x-init="fetchNotificaciones()"
                    >
                        <button
                            type="button"
                            @click="open = !open; if(open) fetchNotificaciones()"
                            class="relative flex size-9 items-center justify-center rounded-xl text-slate-500 hover:bg-slate-100 hover:text-slate-700 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-slate-200 transition-colors focus-ring"
                            aria-label="Notificaciones"
                        >
                            <svg class="size-5 text-slate-600 dark:text-slate-300" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                            </svg>
                            <template x-if="total > 0">
                                <span class="absolute -top-1 -right-1 flex items-center justify-center min-w-5 h-5 px-1 rounded-full bg-rose-600 text-white text-[10px] font-bold shadow-xs">
                                    <span x-text="total > 9 ? '9+' : total"></span>
                                </span>
                            </template>
                        </button>

                        <!-- Menú desplegable de notificaciones -->
                        <div
                            x-show="open"
                            @click.outside="open = false"
                            x-cloak
                            class="absolute right-0 mt-2 w-[calc(100vw-2rem)] sm:w-88 max-w-sm rounded-2xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 p-3 shadow-pop z-50"
                            x-transition:enter="transition ease-out duration-150"
                            x-transition:enter-start="opacity-0 scale-95"
                            x-transition:enter-end="opacity-100 scale-100"
                        >
                            <div class="flex items-center justify-between pb-2 border-b border-slate-100 dark:border-slate-800 px-1">
                                <p class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Alertas del Sistema</p>
                                <span
                                    class="rounded-full px-2 py-0.5 text-[11px] font-semibold transition-colors"
                                    :class="total > 0 ? 'bg-rose-50 text-rose-600 dark:bg-rose-950/40 dark:text-rose-400' : 'bg-slate-100 text-slate-500 dark:bg-slate-800 dark:text-slate-400'"
                                    x-text="total + ' pendientes'"
                                ></span>
                            </div>

                            <!-- Estado de carga con Skeleton (Mejora 6.3) -->
                            <div x-show="loading && notificaciones.length === 0" class="py-3 px-2">
                                <x-skeleton type="table-row" :lines="3" />
                            </div>

                            <!-- Sin notificaciones -->
                            <div x-show="!loading && notificaciones.length === 0" class="py-6 text-center text-xs text-slate-400 dark:text-slate-500">
                                <i data-lucide="check-circle-2" class="size-6 mx-auto mb-1 text-emerald-500"></i>
                                <p>Todo al día. Sin alertas pendientes.</p>
                            </div>

                            <!-- Lista de notificaciones -->
                            <div x-show="notificaciones.length > 0" class="mt-2 max-h-80 overflow-y-auto space-y-1 text-xs divide-y divide-slate-50 dark:divide-slate-800/40 pr-0.5">
                                <template x-for="item in notificaciones" :key="item.id">
                                    <div
                                        @click="clickNotificacion(item)"
                                        class="flex items-start gap-2.5 p-2 rounded-xl transition-all cursor-pointer group"
                                        :class="item.leida ? 'opacity-55 hover:opacity-85 hover:bg-slate-50 dark:hover:bg-slate-800/40' : 'bg-slate-50/60 dark:bg-slate-800/40 hover:bg-slate-100/80 dark:hover:bg-slate-800/70'"
                                    >
                                        <div
                                            class="flex size-7 shrink-0 items-center justify-center rounded-lg mt-0.5"
                                            :class="{
                                                'bg-amber-100 text-amber-700 dark:bg-amber-950/50 dark:text-amber-300': item.color === 'amber',
                                                'bg-rose-100 text-rose-700 dark:bg-rose-950/50 dark:text-rose-300': item.color === 'rose',
                                                'bg-primary-100 text-primary-700 dark:bg-primary-950/50 dark:text-primary-300': item.color === 'primary',
                                                'bg-violet-100 text-violet-700 dark:bg-violet-950/50 dark:text-violet-300': item.color === 'violet'
                                            }"
                                        >
                                            <template x-if="item.icono === 'package'"><i data-lucide="package" class="size-3.5"></i></template>
                                            <template x-if="item.icono === 'alert-triangle'"><i data-lucide="alert-triangle" class="size-3.5"></i></template>
                                            <template x-if="item.icono === 'calendar'"><i data-lucide="calendar" class="size-3.5"></i></template>
                                            <template x-if="item.icono === 'bell-ring'"><i data-lucide="bell-ring" class="size-3.5"></i></template>
                                        </div>
                                        <div class="flex-1 min-w-0">
                                            <div class="flex items-center justify-between gap-1">
                                                <p class="font-semibold text-slate-800 dark:text-slate-200 truncate" x-text="item.titulo"></p>
                                                <span x-show="!item.leida" class="size-1.5 rounded-full bg-rose-500 shrink-0"></span>
                                            </div>
                                            <p class="text-slate-500 dark:text-slate-400 text-[11px] leading-tight mt-0.5 line-clamp-2" x-text="item.detalle"></p>
                                        </div>
                                    </div>
                                </template>
                            </div>

                            <!-- Pie con marcar todas como leídas -->
                            <div x-show="notificaciones.length > 0" class="mt-2 pt-2 border-t border-slate-100 dark:border-slate-800 flex justify-between items-center px-1 text-[11px]">
                                <button
                                    type="button"
                                    x-show="total > 0"
                                    @click="marcarTodas()"
                                    class="text-primary-600 dark:text-primary-400 hover:text-primary-700 dark:hover:text-primary-300 font-medium hover:underline"
                                >
                                    Marcar todas como leídas
                                </button>
                                <span x-show="total === 0" class="text-slate-400 dark:text-slate-500">Todas revisadas</span>
                                <button
                                    type="button"
                                    @click="fetchNotificaciones()"
                                    class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-300 flex items-center gap-1"
                                    title="Actualizar"
                                >
                                    <i data-lucide="refresh-cw" class="size-3"></i>
                                    <span>Actualizar</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Toggle Modo Oscuro (Mejora 6.2) -->
                    <button
                        type="button"
                        @click="darkMode = !darkMode; if (darkMode) { document.documentElement.classList.add('dark'); localStorage.setItem('theme', 'dark'); } else { document.documentElement.classList.remove('dark'); localStorage.setItem('theme', 'light'); }"
                        class="flex size-9 items-center justify-center rounded-xl text-slate-500 hover:bg-slate-100 hover:text-slate-700 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-slate-200 transition-colors focus-ring"
                        aria-label="Alternar modo oscuro y claro"
                        :title="darkMode ? 'Cambiar a modo claro' : 'Cambiar a modo oscuro'"
                    >
                        <!-- Sol para cuando está en modo oscuro (cambiar a claro) -->
                        <svg x-show="darkMode" x-cloak class="size-4.5 text-amber-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z" />
                        </svg>
                        <!-- Luna para cuando está en modo claro (cambiar a oscuro) -->
                        <svg x-show="!darkMode" class="size-4.5 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" />
                        </svg>
                    </button>

                    <!-- Separador vertical sutil -->
                    <div class="h-6 w-px bg-slate-200 dark:bg-slate-800"></div>

                    <!-- Usuario logueado con avatar y menú desplegable -->
                    <div class="relative" x-data="{ userMenuOpen: false }">
                        <button
                            type="button"
                            @click="userMenuOpen = !userMenuOpen"
                            class="flex items-center gap-3 rounded-xl p-1 text-left hover:bg-slate-50 dark:hover:bg-slate-800/70 transition-colors focus-ring"
                        >
                            <!-- Avatar circular -->
                            <div class="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary-100 text-primary-700 font-bold text-sm ring-2 ring-primary-500/20">
                                {{ strtoupper(substr($currentUser?->nombre_completo ?? 'U', 0, 1)) }}
                            </div>

                            <div class="hidden md:block min-w-0 pr-1">
                                <p class="text-sm font-semibold text-slate-900 dark:text-slate-100 leading-tight truncate">
                                    {{ $currentUser?->nombre_completo ?? 'Usuario' }}
                                </p>
                                <p class="text-xs text-slate-500 dark:text-slate-400 leading-none">
                                    {{ $currentRole }}
                                </p>
                            </div>

                            <i data-lucide="chevron-down" class="hidden md:block size-4 text-slate-400"></i>
                        </button>

                        <!-- Menú desplegable de cuenta -->
                        <div
                            x-show="userMenuOpen"
                            @click.outside="userMenuOpen = false"
                            x-cloak
                            class="absolute right-0 mt-2 w-64 max-w-[calc(100vw-2rem)] rounded-2xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 p-2 shadow-pop z-50"
                            x-transition:enter="transition ease-out duration-150"
                            x-transition:enter-start="opacity-0 scale-95"
                            x-transition:enter-end="opacity-100 scale-100"
                        >
                            <div class="p-3 border-b border-slate-100 dark:border-slate-800">
                                <p class="text-xs font-semibold uppercase tracking-wider text-slate-400 dark:text-slate-500">Sesión iniciada como</p>
                                <p class="mt-1 text-sm font-bold text-slate-900 dark:text-slate-100">{{ $currentUser?->nombre_completo }}</p>
                                <p class="text-xs text-slate-500 dark:text-slate-400">@<span>{{ $currentUser?->nombre_usuario }}</span> · <span class="font-medium text-primary-600 dark:text-primary-400">{{ $currentRole }}</span></p>
                            </div>

                            <div class="py-1">
                                <a href="{{ route('perfil.index') }}" class="flex items-center gap-2.5 rounded-xl px-3 py-2 text-sm text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800/70 transition-colors">
                                    <i data-lucide="user" class="size-4 text-slate-400"></i>
                                    <span>Mi perfil</span>
                                </a>
                            </div>

                            <div class="pt-1 border-t border-slate-100 dark:border-slate-800">
                                <button
                                    id="abrir-cierre-sesion"
                                    type="button"
                                    @click="document.getElementById('confirmar-cierre-sesion').showModal()"
                                    class="flex w-full items-center gap-2.5 rounded-xl px-3 py-2 text-sm font-medium text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-950/30 transition-colors"
                                >
                                    <i data-lucide="log-out" class="size-4 text-rose-500"></i>
                                    <span>Cerrar sesión <x-cu-marker code="CU02" /></span>
                                </button>
                            </div>
                        </div>
                    </div>

                </div>
            </header>

            <dialog id="confirmar-cierre-sesion" aria-labelledby="titulo-cierre-sesion" class="m-auto w-[calc(100%-2rem)] max-w-sm rounded-2xl border border-slate-200 bg-white p-5 text-slate-900 shadow-xl backdrop:bg-slate-900/50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100">
                <h2 id="titulo-cierre-sesion" class="text-lg font-bold">¿Cerrar sesión?</h2>
                <div class="mt-4 flex justify-end gap-2">
                    <form method="dialog">
                        <button type="submit" autofocus class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold">Cancelar</button>
                    </form>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="rounded-lg bg-rose-600 px-4 py-2 text-sm font-semibold text-white hover:bg-rose-700">Cerrar sesión</button>
                    </form>
                </div>
            </dialog>

            <!-- Contenido dinámico principal -->
            <main data-clinic-page tabindex="-1" class="flex-1 min-w-0 p-4 sm:p-5 lg:p-6 pb-28 lg:pb-6 apple-page-enter">
                <div data-page-navigation>
                    @if (request()->routeIs('usuarios.index', 'usuarios.accesos', 'usuarios.auditoria', 'configuracion.index', 'configuracion.plantillas'))
                        <x-administracion-nav :usuario="$currentUser" />
                    @endif
                    <x-module-sections :user="$currentUser" />
                </div>

                @isset($slot)
                    {{ $slot }}
                @else
                    @yield('content')
                @endisset
            </main>

        </div>
    </div>

    <!-- Dock Flotante de Cristal Líquido estilo Apple (Móviles / Tablets pequeñas) -->
    <nav data-clinic-nav="mobile" aria-label="Navegación Rápida Móvil" class="fixed bottom-3 inset-x-3 sm:inset-x-6 max-w-lg mx-auto ios-glass-dock rounded-2xl p-1.5 z-30 lg:hidden flex items-center justify-around shadow-2xl">
        <a
            href="{{ route('dashboard') }}"
            @if (request()->routeIs('dashboard')) aria-current="page" @endif
            class="flex min-h-11 flex-1 justify-center flex-col items-center gap-1 py-1 px-1 rounded-xl apple-press transition-all duration-200 {{ request()->routeIs('dashboard') ? 'liquid-glass-active font-semibold shadow-xs' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white' }}"
        >
            <i data-lucide="layout-dashboard" class="size-4.5"></i>
            <span class="text-[10px] tracking-tight">Inicio</span>
        </a>

        @foreach ($mobileLinks as $route => $link)
            <a href="{{ route($route) }}" @if ($activeModule === $route) aria-current="location" @endif
                @class([
                    'focus-ring flex min-h-11 min-w-0 flex-1 flex-col items-center justify-center gap-1 rounded-xl px-1 py-1 text-center',
                    'liquid-glass-active font-semibold' => $activeModule === $route,
                    'text-slate-600 dark:text-slate-300' => $activeModule !== $route,
                ])>
                <i data-lucide="{{ $link['icon'] }}" class="size-4 shrink-0" aria-hidden="true"></i>
                <span class="text-[10px] leading-tight">{{ $link['label'] }}</span>
            </a>
        @endforeach

        <button type="button" @click="openModules($el)" :aria-expanded="mobileNavOpen" aria-controls="panel-modulos"
            class="focus-ring flex min-h-11 flex-1 flex-col items-center justify-center gap-1 rounded-xl px-1 py-1 text-slate-600 dark:text-slate-300">
            <i data-lucide="grid" class="size-4" aria-hidden="true"></i>
            <span class="text-[10px]">Más</span>
        </button>
    </nav>

    <!-- Modal de Búsqueda Global (⌘K / /) -->
    <div
        x-show="searchOpen"
        x-cloak
        class="fixed inset-0 z-50 overflow-y-auto"
        @keydown.escape.window="searchOpen = false"
    >
        <div class="flex min-h-full items-start justify-center p-4 pt-16 sm:pt-24">
            <div class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm" @click="searchOpen = false"></div>

            <div
                class="relative w-full max-w-xl rounded-2xl bg-white dark:bg-slate-900 shadow-pop border border-slate-200/80 dark:border-slate-800 overflow-hidden"
                x-show="searchOpen"
                x-transition:enter="transition ease-out duration-200"
                x-transition:enter-start="opacity-0 scale-95 translate-y-2"
                x-transition:enter-end="opacity-100 scale-100 translate-y-0"
            >
                <div class="flex items-center border-b border-slate-200/80 dark:border-slate-800 px-4 py-3">
                    <i data-lucide="search" class="size-5 text-slate-400 mr-3"></i>
                    <input
                        x-ref="globalSearchInput"
                        type="text"
                        x-model="searchInput"
                        @input.debounce.300ms="
                            if (searchInput.length >= 2) {
                                searchLoading = true;
                                fetch('/buscar?q=' + encodeURIComponent(searchInput), {
                                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                                })
                                .then(r => r.json())
                                .then(data => { searchResults = data; searchLoading = false; })
                                .catch(() => { searchLoading = false; });
                            } else {
                                searchResults = { clientes: [], mascotas: [], citas: [] };
                            }
                        "
                        placeholder="Buscar paciente por nombre, microchip o propietario..."
                        class="w-full border-0 p-0 text-sm text-slate-900 dark:text-slate-100 placeholder:text-slate-400 dark:placeholder:text-slate-500 bg-transparent focus:outline-none focus:ring-0"
                    />
                    <button type="button" @click="searchOpen = false; searchInput = ''; searchResults = { clientes: [], mascotas: [], citas: [] };" class="text-xs font-semibold text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 border border-slate-200 dark:border-slate-700 rounded px-1.5 py-0.5">
                        ESC
                    </button>
                </div>

                <div class="p-4 max-h-96 overflow-y-auto">
                    {{-- Estado inicial --}}
                    <div x-show="!searchInput || searchInput.length < 2" class="text-center py-6 text-slate-400 dark:text-slate-500">
                        <i data-lucide="search" class="size-8 mx-auto mb-2 text-slate-300 dark:text-slate-600"></i>
                        <p class="text-sm font-medium text-slate-600 dark:text-slate-300">Búsqueda rápida en todo el sistema</p>
                        <p class="text-xs text-slate-400 dark:text-slate-500 mt-1">Escribe al menos 2 caracteres para buscar.</p>
                    </div>

                    {{-- Estado de carga con Skeleton (Mejora 6.3) --}}
                    <div x-show="searchLoading && searchInput.length >= 2" class="py-2 px-1">
                        <x-skeleton type="table-row" :lines="3" />
                    </div>

                    {{-- Resultados --}}
                    <div x-show="searchInput.length >= 2 && !searchLoading" class="space-y-4">

                        {{-- Sin resultados --}}
                        <div x-show="searchResults.clientes?.length === 0 && searchResults.mascotas?.length === 0 && searchResults.citas?.length === 0" class="text-center py-6">
                            <i data-lucide="search-x" class="size-8 mx-auto mb-2 text-slate-300 dark:text-slate-600"></i>
                            <p class="text-sm font-medium text-slate-600 dark:text-slate-300">Sin resultados para "<span x-text="searchInput" class="font-bold"></span>"</p>
                            <p class="text-xs text-slate-400 dark:text-slate-500 mt-1">Intenta con otro término de búsqueda.</p>
                        </div>

                        {{-- Clientes --}}
                        <template x-if="searchResults.clientes?.length > 0">
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-wider text-slate-400 dark:text-slate-500 px-2 mb-1.5 flex items-center gap-1.5">
                                    <i data-lucide="users" class="size-3.5"></i>
                                    <span>Clientes / Propietarios</span>
                                </p>
                                <div class="space-y-1">
                                    <template x-for="c in searchResults.clientes" :key="c.id">
                                        <a :href="c.url" class="flex items-center justify-between p-2.5 rounded-xl hover:bg-slate-50 dark:hover:bg-slate-800/60 transition-colors" @click="searchOpen = false">
                                            <div class="flex items-center gap-3">
                                                <div class="flex size-9 items-center justify-center rounded-xl bg-emerald-50 dark:bg-emerald-950/40 text-emerald-600 dark:text-emerald-400">
                                                    <i data-lucide="user" class="size-4"></i>
                                                </div>
                                                <div>
                                                    <p class="text-sm font-semibold text-slate-900 dark:text-slate-100" x-text="c.nombre"></p>
                                                    <p class="text-xs text-slate-500 dark:text-slate-400">CI: <span x-text="c.documento || 'S/D'"></span></p>
                                                </div>
                                            </div>
                                            <i data-lucide="chevron-right" class="size-4 text-slate-300 dark:text-slate-600"></i>
                                        </a>
                                    </template>
                                </div>
                            </div>
                        </template>

                        {{-- Mascotas --}}
                        <template x-if="searchResults.mascotas?.length > 0">
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-wider text-slate-400 dark:text-slate-500 px-2 mb-1.5 flex items-center gap-1.5">
                                    <i data-lucide="paw-print" class="size-3.5"></i>
                                    <span>Mascotas / Pacientes</span>
                                </p>
                                <div class="space-y-1">
                                    <template x-for="m in searchResults.mascotas" :key="m.id">
                                        <a :href="m.url" class="flex items-center justify-between p-2.5 rounded-xl hover:bg-slate-50 dark:hover:bg-slate-800/60 transition-colors" @click="searchOpen = false">
                                            <div class="flex items-center gap-3">
                                                <template x-if="m.foto">
                                                    <img :src="m.foto" class="size-9 rounded-xl object-cover ring-1 ring-primary-500/20" />
                                                </template>
                                                <template x-if="!m.foto">
                                                    <div class="flex size-9 items-center justify-center rounded-xl bg-primary-50 dark:bg-primary-950/40 text-primary-600 dark:text-primary-400">
                                                        <i data-lucide="paw-print" class="size-4"></i>
                                                    </div>
                                                </template>
                                                <div>
                                                    <p class="text-sm font-semibold text-slate-900 dark:text-slate-100">
                                                        <span x-text="m.nombre"></span> · <span class="text-slate-500 dark:text-slate-400 font-normal" x-text="m.raza"></span>
                                                    </p>
                                                    <p class="text-xs text-slate-500 dark:text-slate-400">Propietario: <span x-text="m.propietario"></span></p>
                                                </div>
                                            </div>
                                            <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold"
                                                  :class="m.estado === 'ACTIVO' ? 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300' : 'bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400'"
                                                  x-text="m.estado">
                                            </span>
                                        </a>
                                    </template>
                                </div>
                            </div>
                        </template>

                        {{-- Citas --}}
                        <template x-if="searchResults.citas?.length > 0">
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-wider text-slate-400 dark:text-slate-500 px-2 mb-1.5 flex items-center gap-1.5">
                                    <i data-lucide="calendar" class="size-3.5"></i>
                                    <span>Citas</span>
                                </p>
                                <div class="space-y-1">
                                    <template x-for="ci in searchResults.citas" :key="ci.id">
                                        <a :href="ci.url" class="flex items-center justify-between p-2.5 rounded-xl hover:bg-slate-50 dark:hover:bg-slate-800/60 transition-colors" @click="searchOpen = false">
                                            <div class="flex items-center gap-3">
                                                <div class="flex size-9 items-center justify-center rounded-xl bg-amber-50 dark:bg-amber-950/40 text-amber-600 dark:text-amber-400">
                                                    <i data-lucide="calendar" class="size-4"></i>
                                                </div>
                                                <div>
                                                    <p class="text-sm font-semibold text-slate-900 dark:text-slate-100">
                                                        Cita #<span x-text="ci.id"></span> — <span x-text="ci.paciente"></span>
                                                    </p>
                                                    <p class="text-xs text-slate-500 dark:text-slate-400"><span x-text="ci.fecha"></span> · Dr. <span x-text="ci.profesional"></span></p>
                                                </div>
                                            </div>
                                            <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400" x-text="ci.estado"></span>
                                        </a>
                                    </template>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>

                <div class="border-t border-slate-100 dark:border-slate-800 bg-slate-50/60 dark:bg-slate-900/60 px-4 py-2.5 flex items-center justify-between text-xs text-slate-400 dark:text-slate-500">
                    <div class="flex items-center gap-3">
                        <span><kbd class="font-semibold text-slate-600 dark:text-slate-400">↑↓</kbd> navegar</span>
                        <span><kbd class="font-semibold text-slate-600 dark:text-slate-400">↵</kbd> seleccionar</span>
                    </div>
                    <span>{{ $clinicaNombre }} Search</span>
                </div>
            </div>
        </div>
    </div>

    @auth
    <script>
        (() => {
            const idleLimit = {{ (int) config('session.lifetime', 30) * 60 * 1000 }};
            let timer;
            const expireOnIdle = () => { window.location.assign(@json(route('login'))); };
            const resetTimer = () => { window.clearTimeout(timer); timer = window.setTimeout(expireOnIdle, idleLimit); };
            ['pointerdown', 'pointermove', 'keydown', 'scroll', 'touchstart', 'wheel'].forEach((eventName) => {
                window.addEventListener(eventName, resetTimer, { passive: true });
            });
            resetTimer();
        })();
    </script>
    @endauth

</body>
</html>

