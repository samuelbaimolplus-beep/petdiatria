<?php

namespace App\Modulos\Integraciones\Services;

use App\Modulos\Integraciones\Models\ContactoRecepcionN8n as Contacto;
use App\Modulos\Integraciones\Models\MensajeRecepcionN8n as Mensaje;
use App\Modulos\Integraciones\Models\VerificacionN8n;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ConversacionRecepcionN8n
{
    private const VINCULOS = 'n8n_vinculos_recepcion';

    private const MENSAJES = 'n8n_mensajes_recepcion';

    public static function admiteCanal(string $canal): bool
    {
        $permitido = config('services.n8n.recepcion_chat_canal');

        return config('services.n8n.recepcion_chat_activo')
            && str_starts_with($canal, 'telegram:')
            && (! $permitido || $permitido === $canal);
    }

    public static function habilitado(int $propietario, string $canal): bool
    {
        $permitido = config('services.n8n.recepcion_chat_propietario');

        return self::admiteCanal($canal) && (! $permitido || (int) $permitido === $propietario);
    }

    public function vincular(string $canal, int $propietario): void
    {
        $tabla = DB::table(self::VINCULOS);
        $tabla->insertOrIgnore([
            'canal_id' => $canal, 'id_propietario' => $propietario, 'vinculo' => (string) Str::uuid(),
        ]);
        $actual = $this->bloquearVinculo($canal);
        if ((int) $actual->id_propietario === $propietario) {
            return;
        }

        $tabla->where('canal_id', $canal)->update(['id_propietario' => $propietario, 'vinculo' => (string) Str::uuid()]);
        Contacto::where('canal_id', $canal)->where('estado_chat', Contacto::EN_ATENCION)
            ->update(['estado_chat' => Contacto::CERRADA, 'atendido_en' => now()]);
    }

    public function atender(Contacto $contacto, int $recepcionista): void
    {
        abort_unless(self::habilitado($contacto->id_propietario, $contacto->canal_id), 404);
        DB::transaction(function () use ($contacto, $recepcionista): void {
            $canal = $this->bloquearVinculo($contacto->canal_id);
            if (! $canal && str_starts_with($contacto->canal_id, 'telegram:')) {
                $historial = VerificacionN8n::where('canal_id', $contacto->canal_id)->get(['id_propietario', 'verificado_en']);
                // Las solicitudes existentes pueden utilizar una verificación previa sin mezclar propietarios.
                if ($historial->count() === 1 && $historial->first()->verificado_en
                    && (int) $historial->first()->id_propietario === (int) $contacto->id_propietario) {
                    DB::table(self::VINCULOS)->insertOrIgnore([
                        'canal_id' => $contacto->canal_id, 'id_propietario' => $contacto->id_propietario, 'vinculo' => (string) Str::uuid(),
                    ]);
                    $canal = $this->bloquearVinculo($contacto->canal_id);
                }
            }
            $solicitud = Contacto::lockForUpdate()->findOrFail($contacto->getKey());
            abort_unless($canal && (int) $canal->id_propietario === (int) $solicitud->id_propietario, 409,
                'El propietario debe volver a verificar su identidad desde Telegram.');
            if ($solicitud->estado_chat === Contacto::EN_ATENCION) {
                $this->verificarAsignacion($solicitud, $recepcionista);

                return;
            }

            abort_unless($solicitud->estado_chat === Contacto::PENDIENTE, 409, 'La conversación ya está cerrada.');
            abort_if(Contacto::where('canal_id', $solicitud->canal_id)->where('estado_chat', Contacto::EN_ATENCION)->exists(),
                409, 'Ya hay una conversación en atención en este chat.');
            $solicitud->forceFill([
                'estado_chat' => Contacto::EN_ATENCION, 'id_recepcionista' => $recepcionista, 'vinculo_chat' => $canal->vinculo,
            ])->save();
            $this->salida($solicitud, $recepcionista, 'SISTEMA', "inicio:{$solicitud->getKey()}",
                'Recepción ya está atendiendo tu solicitud. Escribe tu mensaje aquí para continuar.');
        }, 3);
    }

    public function recibir(string $canal, string $referencia, string $texto): bool
    {
        if (! self::admiteCanal($canal)) {
            return false;
        }

        return DB::transaction(function () use ($canal, $referencia, $texto): bool {
            $vinculo = $this->bloquearVinculo($canal);
            if (Mensaje::where('referencia', $referencia)->exists()) {
                return true;
            }
            if (! $vinculo || ! self::habilitado($vinculo->id_propietario, $canal)) {
                return false;
            }

            $contacto = Contacto::where('canal_id', $canal)->where('vinculo_chat', $vinculo->vinculo)
                ->where('estado_chat', Contacto::EN_ATENCION)->lockForUpdate()->first();
            if (! $contacto) {
                return false;
            }

            $contacto->mensajes()->create(['referencia' => $referencia, 'texto' => $texto, 'remitente' => 'PROPIETARIO']);

            return true;
        }, 3);
    }

    public function responder(Contacto $contacto, int $recepcionista, string $clave, string $texto): void
    {
        DB::transaction(function () use ($contacto, $recepcionista, $clave, $texto): void {
            $solicitud = $this->bloquearAsignada($contacto, $recepcionista);
            $referencia = "web:{$solicitud->getKey()}:$clave";
            $existente = $solicitud->mensajes()->where('referencia', $referencia)->first();
            if ($existente) {
                abort_unless($existente->texto === $texto, 409, 'Actualiza la conversación antes de enviar un mensaje distinto.');

                return;
            }
            $this->salida($solicitud, $recepcionista, 'RECEPCION', $referencia, $texto);
        }, 3);
    }

    public function cerrar(Contacto $contacto, int $recepcionista): void
    {
        abort_unless(self::habilitado($contacto->id_propietario, $contacto->canal_id), 404);
        DB::transaction(function () use ($contacto, $recepcionista): void {
            $canal = $this->bloquearVinculo($contacto->canal_id);
            $solicitud = Contacto::lockForUpdate()->findOrFail($contacto->getKey());
            $this->verificarAsignacion($solicitud, $recepcionista);
            if ($solicitud->estado_chat === Contacto::CERRADA) {
                return;
            }

            $solicitud->forceFill(['estado_chat' => Contacto::CERRADA, 'atendido_en' => now()])->save();
            if ($canal?->vinculo === $solicitud->vinculo_chat) {
                $this->salida($solicitud, $recepcionista, 'SISTEMA', "cierre:{$solicitud->getKey()}",
                    'Recepción cerró la conversación. Escribe /menu para volver al menú de Petdiatría.');
            }
        }, 3);
    }

    public function reintentar(Contacto $contacto, int $recepcionista, int $mensaje): void
    {
        DB::transaction(function () use ($contacto, $recepcionista, $mensaje): void {
            $canal = $this->bloquearVinculo($contacto->canal_id);
            $solicitud = Contacto::lockForUpdate()->findOrFail($contacto->getKey());
            $this->verificarAsignacion($solicitud, $recepcionista);
            abort_unless($canal && $canal->vinculo === $solicitud->vinculo_chat, 409, 'El vínculo con Telegram ya no está vigente.');
            $solicitud->mensajes()->whereKey($mensaje)->where('estado', 'FALLO')
                ->update(['estado' => 'PENDIENTE', 'disponible_en' => now(), 'reclamo' => null]);
        }, 3);
    }

    public function reclamar(): array
    {
        $autorizados = DB::table(self::MENSAJES)
            ->join('n8n_contactos_recepcion as contacto', 'contacto.id_contacto', '=', self::MENSAJES.'.id_contacto')
            ->join(self::VINCULOS.' as canal', 'canal.vinculo', '=', 'contacto.vinculo_chat')
            ->where('canal.canal_id', 'like', 'telegram:%')
            ->when(config('services.n8n.recepcion_chat_propietario'), fn ($q, $id) => $q
                ->where('contacto.id_propietario', $id)->where('canal.id_propietario', $id))
            ->when(config('services.n8n.recepcion_chat_canal'), fn ($q, $canal) => $q->where('canal.canal_id', $canal));

        return app(EntregasTelegramN8n::class)->reclamar(self::MENSAJES, 'id_mensaje', $autorizados);
    }

    public function resultado(int $id, string $reclamo, string $resultado, int $espera): void
    {
        app(EntregasTelegramN8n::class)->resultado(self::MENSAJES, 'id_mensaje', $id, $reclamo, $resultado, $espera);
    }

    private function bloquearVinculo(string $canal): ?object
    {
        return DB::table(self::VINCULOS)->where('canal_id', $canal)->lockForUpdate()->first();
    }

    private function bloquearAsignada(Contacto $contacto, int $recepcionista): Contacto
    {
        $canal = $this->bloquearVinculo($contacto->canal_id);
        $actual = Contacto::lockForUpdate()->findOrFail($contacto->getKey());
        $this->verificarAsignacion($actual, $recepcionista);
        abort_unless($actual->estado_chat === Contacto::EN_ATENCION && $canal && $canal->vinculo === $actual->vinculo_chat,
            409, 'La conversación ya no está en atención.');

        return $actual;
    }

    private function verificarAsignacion(Contacto $contacto, int $recepcionista): void
    {
        abort_unless((int) $contacto->id_recepcionista === $recepcionista, 409, 'La conversación está asignada a otra persona.');
    }

    private function salida(Contacto $contacto, int $recepcionista, string $remitente, string $referencia, string $texto): void
    {
        $contacto->mensajes()->create([
            'id_recepcionista' => $recepcionista, 'remitente' => $remitente, 'referencia' => $referencia,
            'texto' => $texto, 'estado' => 'PENDIENTE', 'disponible_en' => now(),
        ]);
    }
}
