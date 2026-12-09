<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Consentimiento Informado Quirúrgico — La Petdiatría</title>
    <style>
        @page { margin: 17mm 19mm 20mm 19mm; }
        body {
            font-family: 'Times New Roman', Times, serif;
            color: #000;
            font-size: 10.5pt;
            line-height: 1.25;
            margin: 0;
            padding: 0;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 0.7pt solid #000;
            padding-bottom: 3mm;
            margin-bottom: 5mm;
        }
        .header-table td { vertical-align: top; padding: 0 0 3mm; }
        .clinic-name {
            font-size: 15pt;
            font-weight: bold;
            margin: 0 0 1mm;
            text-transform: uppercase;
            letter-spacing: 0.7pt;
        }
        .clinic-subtitle {
            font-size: 9pt;
            margin: 0;
        }
        .clinic-services { font-size: 8pt; margin-top: 1mm; }
        .document-meta { text-align: right; font-size: 8pt; line-height: 1.35; }
        .doc-title {
            text-align: center;
            font-size: 12pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.2pt;
            line-height: 1.4;
            margin: 0 0 5mm;
        }
        .identity-table { width: 100%; table-layout: fixed; border-collapse: collapse; margin-bottom: 5mm; }
        .identity-table td { vertical-align: top; padding: 1mm 1mm 1mm 0; word-wrap: break-word; }
        .identity-table .owner-label { padding-left: 3mm; }
        .identity-heading { text-align: left; font-size: 9pt; text-transform: uppercase; border-bottom: 0.5pt solid #000; padding: 0 0 1.5mm; }
        .identity-heading.owner { padding-left: 3mm; }
        .person-name { font-weight: bold; }
        .info-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 0;
        }
        .info-table td {
            vertical-align: top;
            padding: 0.8mm 1mm 0.8mm 0;
            overflow-wrap: break-word;
            word-wrap: break-word;
        }
        .box {
            padding: 0;
            margin-bottom: 3mm;
        }
        .box-title {
            font-size: 9pt;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.15pt;
            margin-bottom: 1.5mm;
            border-bottom: 0.5pt solid #000;
            padding-bottom: 1.5mm;
            page-break-after: avoid;
        }
        .label {
            font-weight: bold;
            font-size: 9.5pt;
        }
        .val {
            font-size: 10pt;
        }
        .surgery-name { font-size: 10.5pt; }
        .asa-description { font-size: 9pt; margin-left: 2mm; }
        .observations { margin: 1.5mm 0 0; font-size: 10pt; text-align: justify; overflow-wrap: break-word; }
        .clauses {
            font-size: 10pt;
            text-align: justify;
            line-height: 1.27;
            margin-bottom: 2mm;
            page-break-inside: avoid;
        }
        .clauses ol {
            margin: 2mm 0 0;
            padding: 0 0 0 5mm;
        }
        .clauses li {
            margin-bottom: 1.5mm;
            padding-left: 1mm;
            orphans: 2;
            widows: 2;
        }
        .signatures {
            width: 100%;
            margin-top: 3mm;
            border-collapse: collapse;
            page-break-inside: avoid;
        }
        .signatures td {
            width: 50%;
            text-align: center;
            vertical-align: top;
            padding: 0 5mm;
        }
        .sig-line {
            border-top: 0.6pt solid #000;
            padding-top: 2mm;
            margin-top: 12mm;
            font-size: 10pt;
        }
        .signature-caption { font-size: 9pt; }
        .footer { position: fixed; bottom: -12mm; left: 0; right: 0; border-top: 0.5pt solid #000; padding-top: 2mm; font-size: 8pt; }
        .page-number { float: right; }
        .page-number::after { content: counter(page); }
    </style>
</head>
<body>

    <div class="footer">
        La Petdiatría · Expediente #CQ-{{ str_pad($cirugia->id_procedimiento, 5, '0', STR_PAD_LEFT) }}
        <span class="page-number">Página </span>
    </div>

    <table class="header-table">
        <tr>
            <td style="width: 65%;">
                <div class="clinic-name">La Petdiatría</div>
                <div class="clinic-subtitle">Clínica Veterinaria Especializada y Centro Quirúrgico</div>
                <div class="clinic-services">
                    Cirugía General · Traumatología · Anestesia Inhalatoria · Cuidados Intensivos
                </div>
            </td>
            <td class="document-meta" style="width: 35%;">
                <strong>Fecha de Emisión:</strong> {{ date('d/m/Y H:i') }}<br>
                <strong>Expediente Quirúrgico:</strong> #CQ-{{ str_pad($cirugia->id_procedimiento, 5, '0', STR_PAD_LEFT) }}<br>
                <strong>Teléfono Urgencias:</strong> +591 (4) 445-5667
            </td>
        </tr>
    </table>

    <div class="doc-title">
        Consentimiento Informado para Procedimiento Quirúrgico y Manejo Anestésico
    </div>

    <!-- DATOS DEL PACIENTE Y PROPIETARIO -->
    <table class="identity-table">
        <thead>
            <tr>
                <th class="identity-heading" colspan="2">I. Datos de la Mascota (Paciente)</th>
                <th class="identity-heading owner" colspan="2">II. Tutor / Propietario Responsable</th>
            </tr>
        </thead>
        <tr>
            <td class="label" style="width: 17%;">Nombre:</td>
            <td class="val person-name" style="width: 33%;">{{ $paciente->nombre }}</td>
            <td class="label owner-label" style="width: 18%;">Nombre Tutor:</td>
            <td class="val person-name" style="width: 32%;">{{ $propietario ? trim("{$propietario->nombre} {$propietario->apellido1} {$propietario->apellido2}") : 'Propietario no registrado' }}</td>
        </tr>
        <tr>
            <td class="label">Especie / Raza:</td>
            <td class="val">{{ $paciente->especie?->nombre ?? 'Especie sin determinar' }} · {{ $paciente->raza?->nombre ?? 'Raza sin determinar' }}</td>
            <td class="label owner-label">Documento / CI:</td>
            <td class="val">{{ $propietario?->documento ?: 'S/D' }}</td>
        </tr>
        <tr>
            <td class="label">Sexo / Edad:</td>
            <td class="val">{{ $paciente->sexo }} · {{ $paciente->fecha_nacimiento ? \Carbon\Carbon::parse($paciente->fecha_nacimiento)->age . ' años' : 'S/D' }}</td>
            <td class="label owner-label">Teléfono / Celular:</td>
            <td class="val">{{ $propietario?->telefono ?: 'S/D' }}</td>
        </tr>
        <tr>
            <td class="label">Microchip / ID:</td>
            <td class="val">{{ $paciente->microchip ?: 'No registrado' }}</td>
            <td class="label owner-label">Dirección:</td>
            <td class="val">{{ $propietario?->direccion ?: 'Domicilio registrado' }}</td>
        </tr>
    </table>

    <!-- DETALLES DE LA INTERVENCIÓN QUIRÚRGICA -->
    <div class="box">
        <div class="box-title">III. Plan Quirúrgico y Valoración Pre-Anestésica</div>
        <table class="info-table">
            <tr>
                <td class="label" style="width: 25%;">Cirugía Programada:</td>
                <td class="val" style="width: 75%;">
                    <strong class="surgery-name">{{ $cirugia->tipo_cirugia }}</strong>
                </td>
            </tr>
            <tr>
                <td class="label">Diagnóstico Pre-quirúrgico:</td>
                <td class="val">{{ $cirugia->diagnostico_preoperatorio ?: 'Intervención quirúrgica electiva / terapéutica.' }}</td>
            </tr>
            <tr>
                <td class="label">Equipo Quirúrgico:</td>
                <td class="val">
                    <strong>Cirujano:</strong> {{ $cirujano?->persona ? trim("{$cirujano->persona->nombre} {$cirujano->persona->apellido1}") : 'Médico Veterinario Especialista' }}
                    @if ($anestesista?->persona)
                        &nbsp;·&nbsp; <strong>Anestesista:</strong> {{ trim("{$anestesista->persona->nombre} {$anestesista->persona->apellido1}") }}
                    @endif
                </td>
            </tr>
            <tr>
                <td class="label">Riesgo ASA:</td>
                <td class="val">
                    <strong>{{ $cirugia->riesgo_asa ?: 'ASA II' }}</strong>
                    <span class="asa-description">
                        @switch($cirugia->riesgo_asa)
                            @case('ASA I') Paciente sano sin enfermedad sistémica subyacente. @break
                            @case('ASA II') Enfermedad sistémica leve o localizada. @break
                            @case('ASA III') Enfermedad sistémica grave no incapacitante. @break
                            @case('ASA IV') Enfermedad sistémica grave con amenaza vital constante. @break
                            @case('ASA V') Paciente moribundo con escasa expectativa de supervivencia sin cirugía. @break
                            @default Valoración preanestésica estándar.
                        @endswitch
                    </span>
                </td>
            </tr>
            <tr>
                <td class="label">Técnica Anestésica:</td>
                <td class="val">{{ $cirugia->tipo_anestesia ?: 'Anestesia General Inhalatoria con Intubación Endotraqueal y Monitorización Multiparamétrica' }}</td>
            </tr>
            <tr>
                <td class="label">Ayuno Confirmado:</td>
                <td class="val">
                    Sólidos: <strong>{{ $cirugia->ayuno_solidos_horas ?? 8 }} horas</strong> &nbsp;|&nbsp; 
                    Líquidos: <strong>{{ $cirugia->ayuno_liquidos_horas ?? 2 }} horas</strong>
                </td>
            </tr>
        </table>
        @if ($cirugia->observaciones_prequirurgicas)
            <p class="observations"><strong>Observaciones:</strong> {{ $cirugia->observaciones_prequirurgicas }}</p>
        @endif
    </div>

    <!-- CLÁUSULAS MÉDICO-LEGALES -->
    <div class="clauses">
        <div class="box-title">IV. Declaraciones y Autorización Expresa</div>
        <ol>
            <li><strong>Comprensión del Acto Médico:</strong> He sido informado detalladamente por el equipo veterinario sobre la naturaleza de la intervención quirúrgica, sus objetivos terapéuticos, alternativas existentes y el pronóstico médico esperado.</li>
            <li><strong>Riesgos Anestésicos y Quirúrgicos:</strong> Comprendo que todo procedimiento quirúrgico y la administración de fármacos anestésicos conllevan riesgos inherentes imprevisibles (tales como reacciones anafilácticas adversas, paro cardiorrespiratorio, hemorragias o complicaciones postquirúrgicas), aún mediando la máxima diligencia y protocolos de bioseguridad.</li>
            <li><strong>Autorización de Emergencia y RCP:</strong> En caso de presentarse una complicación imprevista durante el acto anestésico-quirúrgico, autorizo expresamente al equipo médico a implementar todas las medidas terapéuticas, maniobras de resucitación cardiopulmonar (RCP) y medicamentos de urgencia que consideren necesarios para preservar la vida del paciente.</li>
            <li><strong>Cumplimiento de Indicaciones:</strong> Declaro bajo juramento que el paciente ha cumplido rigurosamente el ayuno prequirúrgico indicado y no ha ingerido sustancias ni medicamentos no declarados.</li>
            <li><strong>Cuidados Posteriores:</strong> Me comprometo a cumplir estrictamente el plan terapéutico postoperatorio, curaciones, uso de collar isabelino y acudir a los controles de retiro de puntos programados.</li>
        </ol>
    </div>

    <!-- SECCIÓN DE FIRMAS -->
    <table class="signatures">
        <tr>
            <td>
                <div class="sig-line">
                    <strong>{{ $propietario ? trim("{$propietario->nombre} {$propietario->apellido1} {$propietario->apellido2}") : 'Firma del Propietario / Tutor Legal' }}</strong><br>
                    <span class="signature-caption">
                        CI / Documento: {{ $propietario?->documento ?: '..........................................' }}<br>
                        Tutor Legal del Paciente
                    </span>
                </div>
            </td>
            <td>
                <div class="sig-line">
                    <strong>{{ $cirujano?->persona ? trim("{$cirujano->persona->nombre} {$cirujano->persona->apellido1}") : 'Médico Veterinario Cirujano' }}</strong><br>
                    <span class="signature-caption">
                        Matrícula Profesional / Registro Médico<br>
                        Centro Quirúrgico Veterinario
                    </span>
                </div>
            </td>
        </tr>
    </table>

</body>
</html>
