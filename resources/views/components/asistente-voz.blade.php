<div
    class="fixed bottom-20 right-3 z-40 flex flex-col items-end gap-2 lg:bottom-5 lg:right-5"
    x-data="voiceAssistant(@js(['comando' => route('asistente.comando', absolute: false), 'transcribir' => route('asistente.transcribir', absolute: false), 'buscar' => route('buscar', absolute: false), 'modelo' => asset('voz/vosk-model-small-es-0.42.tar.gz')]), @js(filled(config('services.openai.key'))))"
    @petdiatria:report-source.document="fuente = $event.detail"
    @petdiatria:page-mounted.document="formularioPendiente = null; resultados = []; campoActual = null"
    @focusin.document="if ($event.target.matches('main input[name], main select[name], main textarea[name]')) campoActual = $event.target"
    @keydown.escape.window="if (abierto) cerrar()"
>
    <section id="panel-asistente" x-show="abierto" x-cloak aria-labelledby="titulo-asistente"
        class="max-h-[min(65dvh,34rem)] w-[min(23rem,calc(100vw-1.5rem))] space-y-3 overflow-y-auto rounded-2xl border border-slate-200 bg-white p-4 shadow-xl dark:border-slate-700 dark:bg-slate-900">
        <div class="flex items-center justify-between gap-2">
            <h2 id="titulo-asistente" class="font-semibold">Asistente de voz</h2>
            <button type="button" @click="cerrar()" class="rounded-lg border px-2 py-1 text-sm">Cerrar</button>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" x-show="fase !== 'escuchando'" @click="escuchar()" :disabled="ocupado"
                class="rounded-lg bg-indigo-700 px-3 py-2 text-sm font-semibold text-white disabled:opacity-50">Escuchar</button>
            <button type="button" x-show="fase === 'escuchando'" @click="cancelarEscucha()" class="rounded-lg border px-3 py-2 text-sm">Cancelar escucha</button>
        </div>
        <p x-show="!estado && !error && !transcripcion" class="text-sm text-slate-600">Pulsa Escuchar y di «qué puedo decir aquí», «agenda de hoy» o «descárgame reportes». Sin indicar formato se usa PDF.</p>
        <button type="button" @click="ejecutar('qué puedo decir aquí')" :disabled="ocupado" class="rounded-lg border px-2 py-1 text-sm">Qué puedo decir aquí</button>
        <p x-show="transcripcion" x-text="transcripcion" class="text-sm text-slate-600 dark:text-slate-300"></p>
        <div class="flex flex-wrap gap-2 text-sm">
            <label class="flex items-center gap-1"><input type="checkbox" x-model="lectura" @change="if (!lectura) detenerLectura()"> Leer respuesta</label>
            <button type="button" x-show="hablando" @click="detenerLectura()" class="rounded border px-2 py-1">Detener lectura</button>
            <label x-show="lectura">Idioma de respuesta <select x-model="idioma" class="rounded border bg-transparent"><option value="es-BO">Español (Bolivia)</option><option value="es-ES">Español (España)</option></select></label>
        </div>
        <p role="status" x-show="estado" x-text="estado" class="text-sm"></p>
        <p role="alert" x-show="error" x-text="error" class="text-sm text-rose-700 dark:text-rose-300"></p>
        <button type="button" x-show="fase === 'error' && puedeGrabar" @click="escuchar(true)" class="rounded-lg border px-3 py-2 text-sm">Transcribir con el servidor</button>
        <div x-show="formularioPendiente" class="flex flex-wrap gap-2">
            <button type="button" @click="confirmarGuardado()" class="rounded-lg bg-indigo-700 px-3 py-2 text-sm font-semibold text-white">Confirmar guardado</button>
            <button type="button" @click="formularioPendiente = null; estado = ''" class="rounded-lg border px-3 py-2 text-sm">Cancelar</button>
        </div>
        <ol x-show="resultados.length" class="list-decimal space-y-1 pl-5 text-sm">
            <template x-for="(resultado, i) in resultados" :key="i"><li x-text="resultado.nombre"></li></template>
        </ol>
    </section>
    <button type="button" @click="abierto ? cerrar() : abierto = true" :aria-expanded="abierto" aria-controls="panel-asistente"
        class="inline-flex min-h-11 items-center gap-2 rounded-full bg-indigo-700 px-4 text-sm font-semibold text-white shadow-lg">
        <i data-lucide="mic" class="size-4" aria-hidden="true"></i><span>Asistente de voz</span>
    </button>
</div>
