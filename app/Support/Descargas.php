<?php

namespace App\Support;

use App\Modulos\AdministracionSeguridad\Models\Configuracion;
use Barryvdh\DomPDF\Facade\Pdf;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Symfony\Component\HttpFoundation\HeaderUtils;
use ZipStream\ZipStream;

class Descargas
{
    public const DOCUMENTOS = ['pdf' => 'PDF', 'docx' => 'Word (DOCX)', 'html' => 'HTML'];
    public const INFORMES = self::DOCUMENTOS + ['xlsx' => 'Excel (XLSX)', 'csv' => 'CSV', 'tsv' => 'TSV', 'json' => 'JSON'];

    public static function formatosReporte(bool $navegador = false): array
    {
        $formatos = self::INFORMES + ['xls' => 'Excel 97–2003', 'ods' => 'OpenDocument', 'xml' => 'XML', 'txt' => 'Texto plano'];
        if (function_exists('imagepng')) {
            $formatos['png'] = 'PNG';
        }
        if (function_exists('imagejpeg') || ($navegador && isset($formatos['png']))) {
            $formatos['jpg'] = 'JPG';
        }

        return $formatos;
    }

    public static function reporte(string $nombre, string $titulo, array $cabecera, array $filas, string $formato, array $criterios = []): Response
    {
        if (in_array($formato, ['csv', 'txt'], true)) {
            $archivo = fopen('php://temp', 'w+');
            try {
                fwrite($archivo, "\xEF\xBB\xBF");
                foreach ([$cabecera, ...$filas] as $fila) {
                    if ($formato === 'csv') {
                        $fila = array_map(fn ($valor) => is_string($valor) && preg_match('/^[\s]*[=+@-]/u', $valor) ? "'".$valor : $valor, $fila);
                    }
                    fputcsv($archivo, $fila, $formato === 'csv' ? ',' : "\t", '"', '');
                }
                rewind($archivo);

                return self::archivo(stream_get_contents($archivo), $nombre.'.'.$formato, $formato === 'csv' ? 'text/csv; charset=UTF-8' : 'text/plain; charset=UTF-8');
            } finally {
                fclose($archivo);
            }
        }
        if ($formato === 'xml') {
            $xml = '<?xml version="1.0" encoding="UTF-8"?><reporte><titulo>'.self::xml($titulo).'</titulo><columnas>';
            foreach ($cabecera as $etiqueta) {
                $xml .= '<columna>'.self::xml($etiqueta).'</columna>';
            }
            $xml .= '</columnas><filas>';
            foreach ($filas as $fila) {
                $xml .= '<fila>';
                foreach ($fila as $valor) {
                    $xml .= '<valor>'.self::xml($valor).'</valor>';
                }
                $xml .= '</fila>';
            }

            return self::archivo($xml.'</filas></reporte>', $nombre.'.xml', 'application/xml; charset=UTF-8');
        }
        if (in_array($formato, ['xlsx', 'xls', 'ods'], true)) {
            return self::libroReporte($nombre, $cabecera, $filas, $formato);
        }
        if (in_array($formato, ['jpg', 'png'], true)) {
            return self::imagenReporte($nombre, $titulo, $cabecera, $filas, $formato);
        }
        if (in_array($formato, ['pdf', 'docx', 'html'], true)) {
            $logo = self::logoReporte();
            $html = view('pdf.tabla-exportada', compact('titulo', 'cabecera', 'filas', 'criterios', 'logo') + ['institucional' => true])->render();
            if ($formato === 'pdf') {
                $pdf = Pdf::loadHTML($html)->setPaper('a4', 'landscape');
                $pdf->render();
                $motor = $pdf->getDomPDF();
                $fuente = $motor->getFontMetrics()->getFont('DejaVu Sans');
                $motor->getCanvas()->page_text(730, 566, '{PAGE_NUM} / {PAGE_COUNT}', $fuente, 9);

                return $pdf->download($nombre.'.pdf')->header('Cache-Control', 'private, no-store');
            }

            return self::documento($nombre, $html, $formato, 'a4', 'landscape');
        }

        return self::tabla($nombre, $titulo, [$cabecera, ...$filas], $formato);
    }

    private static function logoReporte(): ?string
    {
        $ruta = Configuracion::get('clinica_logo');
        if (! is_string($ruta) || ! preg_match('~^logos/[a-zA-Z0-9._-]+$~D', $ruta)) {
            return null;
        }
        $disco = Storage::disk('public');
        if (! $disco->exists($ruta) || $disco->size($ruta) > 2 * 1024 * 1024) {
            return null;
        }
        $mime = $disco->mimeType($ruta);
        if (! in_array($mime, ['image/png', 'image/jpeg'], true)) {
            return null;
        }

        return 'data:'.$mime.';base64,'.base64_encode($disco->get($ruta));
    }

    private static function libroReporte(string $nombre, array $cabecera, array $filas, string $formato): Response
    {
        $libro = new Spreadsheet;
        $hoja = $libro->getActiveSheet();
        foreach ([$cabecera, ...$filas] as $i => $fila) {
            foreach ($fila as $j => $valor) {
                $hoja->setCellValueExplicit([$j + 1, $i + 1], $valor, match (true) {
                    is_int($valor), is_float($valor) => DataType::TYPE_NUMERIC,
                    $valor === null => DataType::TYPE_NULL,
                    default => DataType::TYPE_STRING,
                });
            }
        }
        $rango = $hoja->calculateWorksheetDimension();
        $hoja->getStyle('A1:'.Coordinate::stringFromColumnIndex(count($cabecera)).'1')->getFont()->setBold(true);
        $hoja->freezePane('A2');
        if ($formato !== 'ods') {
            $hoja->setAutoFilter($rango);
        }
        $ruta = tempnam(sys_get_temp_dir(), 'pet-report-');
        if ($ruta === false) {
            throw new \RuntimeException('No se pudo preparar la descarga.');
        }
        try {
            IOFactory::createWriter($libro, ucfirst($formato))->save($ruta);
            $mime = match ($formato) {
                'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'xls' => 'application/vnd.ms-excel',
                'ods' => 'application/vnd.oasis.opendocument.spreadsheet',
            };

            return self::archivo(file_get_contents($ruta), $nombre.'.'.$formato, $mime);
        } finally {
            $libro->disconnectWorksheets();
            unlink($ruta);
        }
    }

    private static function imagenReporte(string $nombre, string $titulo, array $cabecera, array $filas, string $formato): Response
    {
        $anchoColumna = 200;
        $ancho = max(700, count($cabecera) * $anchoColumna + 32);
        $alto = 75 + (count($filas) + 1) * 26;
        $imagen = imagecreatetruecolor($ancho, $alto);
        $fondo = imagecolorallocate($imagen, 255, 255, 255);
        $texto = imagecolorallocate($imagen, 16, 33, 54);
        $franja = imagecolorallocate($imagen, 236, 242, 251);
        $fuente = base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans.ttf');
        $dibujar = function ($valor, int $x, int $y, int $tamano) use ($imagen, $texto, $fuente): void {
            if (function_exists('imagettftext') && is_file($fuente)) {
                imagettftext($imagen, $tamano, 0, $x, $y, $texto, $fuente, (string) $valor);

                return;
            }
            imagestring($imagen, 4, $x, $y - 12, \Illuminate\Support\Str::ascii((string) $valor), $texto);
        };
        imagefill($imagen, 0, 0, $fondo);
        $dibujar('La Petdiatría · '.$titulo, 16, 30, 15);
        $dibujar(now()->format('d/m/Y H:i'), 16, 53, 10);
        foreach ([$cabecera, ...$filas] as $i => $fila) {
            $y = 65 + $i * 26;
            if ($i % 2 === 0) {
                imagefilledrectangle($imagen, 8, $y, $ancho - 8, $y + 25, $franja);
            }
            foreach ($fila as $j => $valor) {
                $dibujar(\Illuminate\Support\Str::limit((string) $valor, 25), 16 + $j * $anchoColumna, $y + 17, 10);
            }
        }
        ob_start();
        try {
            $formato === 'png' ? imagepng($imagen) : imagejpeg($imagen, quality: 90);
            $datos = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        return self::archivo($datos, $nombre.'.'.$formato, $formato === 'png' ? 'image/png' : 'image/jpeg');
    }

    public static function tabla(string $nombre, string $titulo, array $filas, string $formato): Response
    {
        $cabecera = array_shift($filas) ?? [];
        if ($formato === 'json') {
            return self::archivo(json_encode(['columnas' => $cabecera, 'filas' => $filas], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $nombre.'.json', 'application/json');
        }
        if ($formato === 'xlsx') {
            return self::excel($nombre, $cabecera, $filas);
        }
        if ($formato === 'tsv') {
            $archivo = fopen('php://temp', 'w+');
            try {
                fwrite($archivo, "\xEF\xBB\xBF");
                foreach ([$cabecera, ...$filas] as $fila) {
                    fputcsv($archivo, $fila, "\t", '"', '');
                }
                rewind($archivo);

                return self::archivo(stream_get_contents($archivo), $nombre.'.tsv', 'text/tab-separated-values; charset=UTF-8');
            } finally {
                fclose($archivo);
            }
        }

        $html = view('pdf.tabla-exportada', compact('titulo', 'cabecera', 'filas'))->render();

        return self::documento($nombre, $html, $formato, 'a4', 'landscape');
    }

    public static function documento(string $nombre, string $html, string $formato, string|array $papel = 'a4', string $orientacion = 'portrait'): Response
    {
        return match ($formato) {
            'pdf' => Pdf::loadHTML($html)->setPaper($papel, $orientacion)->download($nombre.'.pdf')->header('Cache-Control', 'private, no-store'),
            'html' => self::archivo($html, $nombre.'.html', 'text/html; charset=UTF-8'),
            'docx' => self::word($nombre, $html, $orientacion),
            default => abort(404),
        };
    }

    public static function detalle(string $vista, array $datos, string $nombre, string $formato): Response
    {
        $contenido = view($vista, $datos)->renderSections()['content'];
        $dom = self::dom($contenido);
        $xpath = new DOMXPath($dom);
        foreach ($xpath->query('//form | //button | //details | //style | //script | //nav | //svg | //a') as $nodo) {
            $nodo->parentNode?->removeChild($nodo);
        }
        $body = $dom->getElementsByTagName('body')->item(0);
        $html = '';
        foreach ($body->childNodes as $hijo) {
            $html .= $dom->saveHTML($hijo);
        }

        return self::documento($nombre, '<!doctype html><html lang="es"><meta charset="UTF-8"><style>body{font:12px DejaVu Sans}table{width:100%;border-collapse:collapse}th,td{border:1px solid #999;padding:4px}</style><body>'.$html.'</body></html>', $formato);
    }

    private static function excel(string $nombre, array $cabecera, array $filas): Response
    {
        $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $hoja = '<worksheet xmlns="'.$ns.'"><sheetData>';
        foreach ([$cabecera, ...$filas] as $indice => $fila) {
            $hoja .= '<row>';
            foreach ($fila as $columna => $valor) {
                $encabezado = $cabecera[$columna] ?? '';
                $numerica = $indice > 0 && (is_int($valor) || is_float($valor)
                    || (str_starts_with($encabezado, 'Monto') || in_array($encabezado, ['Precio Venta', 'Stock Mínimo', 'Existencia Actual'], true)) && is_numeric($valor));
                $hoja .= $numerica
                    ? '<c><v>'.self::xml($valor).'</v></c>'
                    : '<c t="inlineStr"><is><t xml:space="preserve">'.self::xml($valor).'</t></is></c>';
            }
            $hoja .= '</row>';
        }
        $hoja .= '</sheetData></worksheet>';

        return self::office($nombre, 'xlsx', 'xl/workbook.xml', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', [
            'xl/workbook.xml' => '<workbook xmlns="'.$ns.'" xmlns:r="'.$rel.'"><sheets><sheet name="Reporte" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => self::relacion('worksheets/sheet1.xml', 'worksheet'),
            'xl/worksheets/sheet1.xml' => $hoja,
        ], [
            '/xl/workbook.xml' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml',
            '/xl/worksheets/sheet1.xml' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml',
        ]);
    }

    private static function word(string $nombre, string $html, string $orientacion): Response
    {
        $dom = self::dom($html);
        $body = $dom->getElementsByTagName('body')->item(0);
        $contenido = self::bloques($body);
        $pagina = $orientacion === 'landscape'
            ? '<w:pgSz w:w="16838" w:h="11906" w:orient="landscape"/>'
            : '<w:pgSz w:w="11906" w:h="16838"/>';
        $documento = '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'.$contenido.'<w:sectPr>'.$pagina.'</w:sectPr></w:body></w:document>';

        return self::office($nombre, 'docx', 'word/document.xml', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', ['word/document.xml' => $documento], [
            '/word/document.xml' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml',
        ]);
    }

    private static function bloques(\DOMNode $elemento): string
    {
        $resultado = '';
        foreach ($elemento->childNodes as $nodo) {
            if (! $nodo instanceof DOMElement) {
                if (trim($nodo->textContent) !== '') {
                    $resultado .= self::parrafo($nodo->textContent);
                }
                continue;
            }
            if (in_array($nodo->tagName, ['style', 'script', 'img', 'svg', 'button', 'details'], true)) {
                continue;
            }
            if ($nodo->tagName === 'table') {
                $columnas = 0;
                foreach ($nodo->getElementsByTagName('tr') as $fila) {
                    $columnas = max($columnas, $fila->childElementCount);
                }
                if ($columnas === 0) {
                    continue;
                }
                $resultado .= '<w:tbl><w:tblPr><w:tblW w:w="0" w:type="auto"/></w:tblPr><w:tblGrid>'
                    .str_repeat('<w:gridCol/>', $columnas).'</w:tblGrid>';
                foreach ($nodo->getElementsByTagName('tr') as $fila) {
                    $resultado .= '<w:tr>';
                    foreach ($fila->childNodes as $celda) {
                        if ($celda instanceof DOMElement && in_array($celda->tagName, ['td', 'th'], true)) {
                            $resultado .= '<w:tc>'.self::parrafo($celda->textContent, $celda->tagName === 'th').'</w:tc>';
                        }
                    }
                    $resultado .= '</w:tr>';
                }
                $resultado .= '</w:tbl>';
            } elseif (in_array($nodo->tagName, ['p', 'li', 'h1', 'h2', 'h3', 'h4', 'span', 'strong'], true)) {
                $resultado .= self::parrafo($nodo->textContent, preg_match('/^h[1-4]$/', $nodo->tagName) === 1);
            } else {
                $resultado .= self::bloques($nodo);
            }
        }

        return $resultado;
    }

    private static function parrafo(string $texto, bool $negrita = false): string
    {
        return '<w:p><w:r>'.($negrita ? '<w:rPr><w:b/></w:rPr>' : '').'<w:t xml:space="preserve">'.self::xml(trim(preg_replace('/\s+/u', ' ', $texto))).'</w:t></w:r></w:p>';
    }

    private static function dom(string $html): DOMDocument
    {
        $dom = new DOMDocument;
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return $dom;
    }

    private static function office(string $nombre, string $extension, string $raiz, string $mime, array $partes, array $tipos): Response
    {
        $archivo = fopen('php://temp', 'w+b');
        if ($archivo === false) {
            throw new \RuntimeException('No se pudo preparar la descarga.');
        }
        try {
            $zip = new ZipStream(outputStream: $archivo, sendHttpHeaders: false);
            $xml = '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>';
            foreach ($tipos as $ruta => $tipo) {
                $xml .= '<Override PartName="'.$ruta.'" ContentType="'.$tipo.'"/>';
            }
            $partes['[Content_Types].xml'] = $xml.'</Types>';
            $partes['_rels/.rels'] = self::relacion($raiz, 'officeDocument');
            foreach ($partes as $ruta => $contenido) {
                $zip->addFile($ruta, '<?xml version="1.0" encoding="UTF-8"?>'.$contenido);
            }
            $zip->finish();
            rewind($archivo);

            return self::archivo(stream_get_contents($archivo), $nombre.'.'.$extension, $mime);
        } finally {
            fclose($archivo);
        }
    }

    private static function relacion(string $destino, string $tipo): string
    {
        return '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/'.$tipo.'" Target="'.$destino.'"/></Relationships>';
    }

    private static function xml(mixed $valor): string
    {
        return htmlspecialchars((string) $valor, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE | ENT_DISALLOWED, 'UTF-8');
    }

    private static function archivo(string $datos, string $nombre, string $mime): Response
    {
        return response($datos, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => HeaderUtils::makeDisposition('attachment', $nombre, preg_replace('/[^a-zA-Z0-9._-]/', '_', $nombre)),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
