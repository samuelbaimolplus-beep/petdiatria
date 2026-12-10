<section
    id="disenador-reportes"
    class="space-y-4 rounded-2xl border border-slate-200 bg-white p-4 sm:p-6"
    x-data="reportesDinamicos(@js($catalogoReportes), @js(['consulta' => route('reportes.consulta', absolute: false), 'descarga' => route('reportes.descarga', absolute: false), 'opciones' => route('reportes.opciones', absolute: false), 'jpgServidor' => function_exists('imagejpeg')]), @js(auth()->id()))"
    x-on:petdiatria:report-command="recibirComando($event.detail)"
>
    <h2 class="text-lg font-semibold">Reportes personalizados</h2>
    <div class="flex flex-wrap gap-2 text-sm">
        <a data-drawer href="{{ route('reportes.vacunaciones') }}" class="rounded-lg border px-3 py-2">Vacunaciones</a>
        <a data-drawer href="{{ route('reportes.pacientes-atendidos') }}" class="rounded-lg border px-3 py-2">Pacientes atendidos</a>
        @if (\App\Modulos\Reportes\Services\ReporteInventario::permitido(auth()->user()))
            <a href="{{ route('reportes.inventario') }}" class="rounded-lg border px-3 py-2">Stock bajo y próximos vencimientos</a>
        @endif
        @if (auth()->user()->canAccessModule('caja') && \App\Modulos\CajaPagos\Services\SesionesCaja::disponible())
            <a href="{{ route('caja.sesion') }}" class="rounded-lg border px-3 py-2">Arqueos y cierres de caja</a>
        @endif
    </div>
    <div class="grid gap-4 lg:grid-cols-[minmax(14rem,1fr)_minmax(0,3fr)]">
        <div class="space-y-4">
            <label class="block text-sm font-medium">Buscar reporte o módulo
                <input type="search" x-model="busqueda" class="mt-1 block w-full rounded-lg border border-slate-200 p-2">
            </label>
            <div class="max-h-72 space-y-1 overflow-y-auto" aria-label="Fuentes de datos disponibles">
                <template x-for="[id, fuente] in fuentes" :key="id">
                    <button type="button" @click="elegirFuente(id)" :aria-pressed="configuracion.fuente === id"
                        class="block w-full rounded-lg border border-slate-200 p-2 text-left text-sm aria-pressed:border-indigo-500 aria-pressed:bg-indigo-50">
                        <span class="block font-medium" x-text="fuente.nombre"></span>
                        <span class="block text-xs text-slate-600" x-text="fuente.categoria"></span>
                    </button>
                </template>
                <p x-show="!fuentes.length" class="text-sm text-slate-600">No hay fuentes disponibles para esta búsqueda.</p>
            </div>
            <div x-show="recientes.length" x-cloak>
                <h3 class="text-sm font-semibold">Recientes</h3>
                <template x-for="id in recientes" :key="id">
                    <button type="button" class="block text-left text-sm text-indigo-700 underline" @click="elegirFuente(id); consultar()" x-text="catalogo[id].nombre"></button>
                </template>
            </div>
            <div x-show="favoritos.length" x-cloak>
                <h3 class="text-sm font-semibold">Favoritos</h3>
                <template x-for="id in favoritos" :key="id">
                    <button type="button" class="block text-left text-sm text-indigo-700 underline" @click="elegirFuente(id); consultar()" x-text="catalogo[id].nombre"></button>
                </template>
            </div>
            <div x-show="guardados.length" x-cloak>
                <h3 class="text-sm font-semibold">Configuraciones guardadas</h3>
                <template x-for="item in guardados" :key="item.nombre">
                    <div class="flex justify-between gap-2 text-sm" x-show="catalogo[item.configuracion.fuente]">
                        <button type="button" class="text-left text-indigo-700 underline" @click="cargar(item)" x-text="item.nombre"></button>
                        <button type="button" class="text-slate-600" :aria-label="'Quitar ' + item.nombre" @click="guardados = guardados.filter(otro => otro.nombre !== item.nombre); persistir()">Quitar</button>
                    </div>
                </template>
            </div>
        </div>
        <div class="min-w-0 space-y-4">
            <section x-show="trabajos.length" x-cloak class="space-y-2 rounded-lg border border-slate-200 p-3">
                <h3 class="text-sm font-semibold">Descargas en segundo plano</h3>
                <template x-for="trabajo in trabajos" :key="trabajo.estadoUrl">
                    <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
                        <span>
                            <span x-text="trabajo.titulo"></span>
                            <span x-text="trabajo.mensaje || ({pendiente: 'En cola', listo: 'Lista', expirado: 'Vencida', error: 'Falló'})[trabajo.estado]"></span>
                        </span>
                        <div class="flex items-center gap-2">
                            <a x-show="trabajo.estado === 'listo'" :href="trabajo.url" data-native-nav download class="font-medium text-indigo-700 underline">Descargar</a>
                            <button type="button" @click="trabajos = trabajos.filter(item => item.estadoUrl !== trabajo.estadoUrl); persistir()" class="rounded border px-2 py-1">Quitar</button>
                        </div>
                    </div>
                </template>
            </section>
            <form x-show="configuracion.fuente" x-cloak @submit.prevent="consultar()" @change="if ($event.target.tagName === 'SELECT' || $event.target.type === 'checkbox' || $event.target.dataset.valorFiltro !== undefined) programarConsulta()" class="space-y-4">
                <button type="button" @click="alternarFavorito()" :aria-pressed="favoritos.includes(configuracion.fuente)"
                    class="rounded-lg border px-3 py-2 text-sm"
                    x-text="favoritos.includes(configuracion.fuente) ? 'Quitar de favoritos' : 'Añadir a favoritos'"></button>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="text-sm font-medium">Cálculo
                        <select x-model="configuracion.metrica" @change="configuracion.orden = ''" class="mt-1 block w-full rounded-lg border border-slate-200 p-2">
                            <option value="">Registros detallados</option>
                            <option value="count">Contar registros</option><option value="sum">Sumar</option>
                            <option value="avg">Promedio</option><option value="min">Mínimo</option><option value="max">Máximo</option>
                        </select>
                    </label>
                    <label x-show="configuracion.metrica && configuracion.metrica !== 'count'" class="text-sm font-medium">Columna numérica
                        <select x-model="configuracion.medida" class="mt-1 block w-full rounded-lg border border-slate-200 p-2">
                            <option value="">Selecciona…</option>
                            <template x-for="[id, campo] in camposNumericos" :key="id"><option :value="id" x-text="campo[0]"></option></template>
                        </select>
                    </label>
                </div>
                <fieldset class="rounded-lg border border-slate-200 p-3" x-show="!configuracion.metrica">
                    <legend class="px-1 text-sm font-medium">Columnas</legend>
                    <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                        <template x-for="[id, campo] in campos" :key="id">
                            <label class="flex items-center gap-2 text-sm"><input type="checkbox" :value="id" x-model="configuracion.columnas"> <span x-text="campo[0]"></span></label>
                        </template>
                    </div>
                </fieldset>
                <fieldset class="rounded-lg border border-slate-200 p-3" x-show="configuracion.metrica">
                    <legend class="px-1 text-sm font-medium">Agrupar por hasta tres columnas</legend>
                    <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
                        <template x-for="[id, campo] in campos" :key="id">
                            <label class="flex items-center gap-2 text-sm"><input type="checkbox" :value="id" x-model="configuracion.agrupar" :disabled="configuracion.agrupar.length >= 3 && !configuracion.agrupar.includes(id)"> <span x-text="campo[0]"></span></label>
                        </template>
                    </div>
                </fieldset>
                <fieldset class="space-y-2 rounded-lg border border-slate-200 p-3">
                    <legend class="px-1 text-sm font-medium">Filtros combinados</legend>
                    <template x-for="filtro in configuracion.filtros" :key="filtro.id">
                        <div class="grid gap-2 sm:grid-cols-[1fr_1fr_1fr_auto]">
                            <select aria-label="Columna del filtro" x-model="filtro.campo" class="min-w-0 rounded-lg border border-slate-200 p-2 text-sm">
                                <template x-for="[id, campo] in campos" :key="id"><option :value="id" x-text="campo[0]"></option></template>
                            </select>
                            <select aria-label="Operador" x-model="filtro.operador" class="min-w-0 rounded-lg border border-slate-200 p-2 text-sm">
                                <option value="eq">Igual a</option><option value="ne">Distinto de</option>
                                <option value="contains">Contiene</option><option value="starts">Comienza con</option>
                                <option value="gt">Mayor o posterior a</option><option value="lt">Menor o anterior a</option>
                                <option value="between">Entre</option><option value="in">Uno de</option><option value="empty">Está vacío</option>
                            </select>
                            <input aria-label="Valor del filtro" data-valor-filtro x-model="filtro.valor" :disabled="filtro.operador === 'empty'" maxlength="500"
                                :list="'opciones-filtro-' + filtro.id" @focus="cargarOpciones(filtro)"
                                :placeholder="['between', 'in'].includes(filtro.operador) ? 'Valores separados por coma' : (catalogo[configuracion.fuente]?.campos[filtro.campo]?.[1] === 'fecha' ? 'AAAA-MM-DD' : 'Valor')"
                                class="min-w-0 rounded-lg border border-slate-200 p-2 text-sm disabled:opacity-50">
                            <datalist :id="'opciones-filtro-' + filtro.id">
                                <template x-for="valor in opciones[filtro.id] || []" :key="valor"><option :value="valor"></option></template>
                            </datalist>
                            <button type="button" class="rounded-lg border px-3 py-2 text-sm" @click="configuracion.filtros = configuracion.filtros.filter(otro => otro.id !== filtro.id); programarConsulta()">Quitar</button>
                        </div>
                    </template>
                    <button type="button" @click="agregarFiltro()" class="rounded-lg border px-3 py-2 text-sm font-medium">Agregar filtro</button>
                    <label class="ml-2 inline-flex items-center gap-2 text-sm">
                        <input type="checkbox" x-model="configuracion.comparar"> Comparar con el período anterior
                    </label>
                </fieldset>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="text-sm font-medium">Ordenar por
                        <select x-model="configuracion.orden" class="mt-1 block w-full rounded-lg border border-slate-200 p-2">
                            <option value="">Primera columna</option>
                            <template x-for="[id, campo] in columnasOrdenables" :key="id"><option :value="id" x-text="campo[0]"></option></template>
                        </select>
                    </label>
                    <label class="text-sm font-medium">Dirección
                        <select x-model="configuracion.direccion" class="mt-1 block w-full rounded-lg border border-slate-200 p-2">
                            <option value="asc">Ascendente</option><option value="desc">Descendente</option>
                        </select>
                    </label>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="submit" class="rounded-lg bg-indigo-700 px-4 py-2 text-sm font-semibold text-white">Vista previa</button>
                    <input aria-label="Nombre de la configuración" placeholder="Nombre de la configuración" maxlength="80" x-model="nombreGuardado" class="min-w-0 rounded-lg border border-slate-200 px-3 py-2 text-sm">
                    <button type="button" @click="guardar()" class="rounded-lg border px-3 py-2 text-sm">Guardar configuración</button>
                </div>
            </form>
            <p role="status" x-show="estado" x-text="estado" class="text-sm text-slate-600"></p>
            <p role="alert" x-show="error" x-text="error" class="rounded-lg bg-rose-50 p-3 text-sm text-rose-800"></p>
            <template x-if="resultado">
                <div class="space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 class="font-semibold" x-text="resultado.titulo + ' · ' + resultado.total + ' filas'"></h3>
                        <button type="button" x-show="resumenAnterior" @click="volverResumen()" class="rounded-lg border px-3 py-2 text-sm">Volver al resumen</button>
                        <div class="flex flex-wrap gap-2">
                            <label class="sr-only" for="formato-reporte-dinamico">Formato de descarga</label>
                            <select id="formato-reporte-dinamico" x-model="formato" class="rounded-lg border border-slate-200 p-2 text-sm">
                                <option value="">Formato</option>
                                @foreach ($formatosDisenador as $id => $formato)
                                    <option value="{{ $id }}">{{ $formato }}</option>
                                @endforeach
                            </select>
                            <button type="button" @click="descargar()" :disabled="!formato || descargando" class="rounded-lg border px-3 py-2 text-sm font-medium disabled:opacity-50" x-text="descargando ? 'Preparando…' : 'Descargar'"></button>
                        </div>
                    </div>
                    <div class="overflow-x-auto rounded-lg border border-slate-200" tabindex="0" aria-label="Resultados del reporte">
                        <table class="w-full text-left text-sm">
                            <thead class="bg-slate-100"><tr><template x-for="(columna, indice) in resultado.columnas" :key="indice"><th scope="col" class="whitespace-nowrap p-2" x-text="columna"></th></template><th scope="col" class="p-2" x-show="aplicado?.metrica && aplicado.agrupar.length">Detalle</th></tr></thead>
                            <tbody>
                                <template x-for="(fila, indice) in resultado.filas" :key="indice">
                                    <tr class="border-t border-slate-200">
                                        <template x-for="(valor, indiceColumna) in fila" :key="indiceColumna"><td class="whitespace-nowrap p-2" x-text="valor ?? '—'"></td></template>
                                        <td class="whitespace-nowrap p-2" x-show="aplicado?.metrica && aplicado.agrupar.length">
                                            <button type="button" @click="verRegistros(fila)" class="font-medium text-indigo-700 underline">Ver registros</button>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                        <p x-show="!resultado.filas.length" class="p-3 text-sm">Sin datos para los filtros seleccionados.</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 text-sm" x-show="resultado.paginas > 1">
                        <button type="button" :disabled="resultado.pagina <= 1 || !!estado" @click="consultar(resultado.pagina - 1, true)" class="rounded-lg border px-3 py-2 disabled:opacity-50">Anterior</button>
                        <span x-text="`Página ${resultado.pagina} de ${resultado.paginas}`"></span>
                        <button type="button" :disabled="resultado.pagina >= resultado.paginas || !!estado" @click="consultar(resultado.pagina + 1, true)" class="rounded-lg border px-3 py-2 disabled:opacity-50">Siguiente</button>
                    </div>
                    <label x-show="aplicado?.metrica" class="block text-sm font-medium">Gráfico de esta página
                        <select x-model="tipoGrafico" @change="$nextTick(() => dibujar())" class="ml-2 rounded-lg border border-slate-200 p-2">
                            <option value="">Solo tabla</option><option value="bar">Barras</option><option value="line">Líneas</option>
                            <option value="area">Áreas</option><option value="pie">Circular</option><option value="doughnut">Anillo</option>
                        </select>
                    </label>
                    <div x-show="tipoGrafico && aplicado?.metrica && resultado.filas.length" class="h-64 min-w-0"><canvas x-ref="grafico" aria-label="Gráfico del reporte" role="img"></canvas></div>
                </div>
            </template>
        </div>
    </div>
</section>
