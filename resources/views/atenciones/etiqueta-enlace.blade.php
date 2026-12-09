{{ match ($estado) {
    'PENDIENTE', 'EN_ESPERA' => 'Ver admisión',
    'EN_CURSO' => 'Continuar atención',
    default => 'Ver atención',
} }}
