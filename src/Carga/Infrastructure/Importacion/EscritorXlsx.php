<?php

declare(strict_types=1);

namespace Courier\Carga\Infrastructure\Importacion;

use RuntimeException;
use ZipArchive;

/**
 * Genera un .xlsx sencillo (sin librerias externas) con varias hojas.
 *
 * Modo lista (por defecto): la primera fila va en negrita con fondo azul y se congela.
 *
 * Modo documento (opcion 'documento' de la hoja, p.ej. el manifiesto): arriba un logo (PNG) y
 * lineas de titulo centradas a todo el ancho; debajo la tabla con bordes, encabezado gris,
 * numeros con separador de miles y la ultima fila de totales en negrita. Se imprime a una
 * pagina de ancho.
 */
final class EscritorXlsx
{
    // Estilos (indices de cellXfs en styles.xml).
    private const S_NORMAL = 0;
    private const S_ENCABEZADO_LISTA = 1;
    private const S_TITULO = 2;
    private const S_SUBTITULO = 3;
    private const S_SUBTITULO2 = 4;
    private const S_CELDA = 5;
    private const S_ENTERO = 6;
    private const S_DECIMAL = 7;
    private const S_ENCABEZADO_TABLA = 8;
    private const S_TOTAL = 9;
    private const S_TOTAL_ENTERO = 10;
    private const S_TOTAL_DECIMAL = 11;
    private const S_CELDA_ENCABEZADO_NUM = 12;

    /** px por unidad de ancho de columna de Excel (Calibri 11) y EMU por px. */
    private const PX_POR_ANCHO = 7;
    private const EMU_POR_PX = 9525;

    /**
     * @param array<string, array{
     *     filas: array<int, array<int, string|int|float>>,
     *     anchos?: array<int, int>,
     *     documento?: array{
     *         logo?: string,
     *         logoAltoPx?: int,
     *         lineas?: array<int, array{0: string, 1: 'titulo'|'subtitulo'|'subtitulo2'}>,
     *         totales?: bool,
     *         totalesUnir?: int
     *     }
     * }> $hojas nombre de hoja => filas (la primera es el encabezado) y opciones
     * @return string contenido binario del .xlsx
     */
    public function generar(array $hojas): string
    {
        $temporal = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive();

        if ($temporal === false || $zip->open($temporal, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo generar el archivo Excel.');
        }

        $nombres = array_keys($hojas);
        $overrides = '';
        $sheets = '';
        $rels = '';
        $hayImagen = false;

        foreach ($nombres as $i => $nombre) {
            $n = $i + 1;
            $hoja = $hojas[$nombre];
            $documento = $hoja['documento'] ?? null;
            $logo = $documento['logo'] ?? null;
            $conLogo = $logo !== null && is_file($logo);

            $xml = $documento !== null
                ? $this->hojaDocumento($hoja['filas'], $hoja['anchos'] ?? [], $documento, $conLogo)
                : $this->hojaLista($hoja['filas'], $hoja['anchos'] ?? []);
            $zip->addFromString("xl/worksheets/sheet{$n}.xml", $xml);

            if ($conLogo) {
                $hayImagen = true;
                $zip->addFile($logo, "xl/media/image{$n}.png");
                $zip->addFromString("xl/drawings/drawing{$n}.xml", $this->dibujoLogo($logo, $hoja['anchos'] ?? [], (int) ($documento['logoAltoPx'] ?? 90)));
                $zip->addFromString("xl/drawings/_rels/drawing{$n}.xml.rels", '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                    . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                    . "<Relationship Id=\"rId1\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/image\" Target=\"../media/image{$n}.png\"/>"
                    . '</Relationships>');
                $zip->addFromString("xl/worksheets/_rels/sheet{$n}.xml.rels", '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                    . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                    . "<Relationship Id=\"rId1\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/drawing\" Target=\"../drawings/drawing{$n}.xml\"/>"
                    . '</Relationships>');
                $overrides .= "<Override PartName=\"/xl/drawings/drawing{$n}.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.drawing+xml\"/>";
            }

            $overrides .= "<Override PartName=\"/xl/worksheets/sheet{$n}.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
            $sheets .= '<sheet name="' . $this->e(mb_substr($nombre, 0, 31)) . "\" sheetId=\"{$n}\" r:id=\"rId{$n}\"/>";
            $rels .= "<Relationship Id=\"rId{$n}\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet{$n}.xml\"/>";
        }

        $estilosId = count($nombres) + 1;

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . ($hayImagen ? '<Default Extension="png" ContentType="image/png"/>' : '')
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . $overrides . '</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>' . $sheets . '</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels
            . "<Relationship Id=\"rId{$estilosId}\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles\" Target=\"styles.xml\"/>"
            . '</Relationships>');
        $zip->addFromString('xl/styles.xml', $this->estilos());

        $zip->close();
        $contenido = (string) file_get_contents($temporal);
        @unlink($temporal);

        return $contenido;
    }

    private function estilos(): string
    {
        $centro = '<alignment horizontal="center" vertical="center"/>';
        $derecha = '<alignment horizontal="right" vertical="center"/>';
        $izq = '<alignment vertical="center"/>';
        // fuentes: 0 normal, 1 negrita blanca, 2 titulo, 3 subtitulo negrita, 4 subtitulo2, 5 tabla, 6 tabla negrita
        // rellenos: 2 azul (lista), 3 gris (encabezado de tabla)
        // bordes: 1 fino en los 4 lados
        $xf = static fn (int $font, int $fill, int $border, int $fmt, string $align) => "<xf numFmtId=\"{$fmt}\" fontId=\"{$font}\" fillId=\"{$fill}\" borderId=\"{$border}\" xfId=\"0\" applyFont=\"1\" applyFill=\"1\" applyBorder=\"1\" applyNumberFormat=\"1\" applyAlignment=\"1\">{$align}</xf>";
        $xfs = [
            self::S_NORMAL => '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>',
            self::S_ENCABEZADO_LISTA => '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>',
            self::S_TITULO => $xf(2, 0, 0, 0, $centro),
            self::S_SUBTITULO => $xf(3, 0, 0, 0, $centro),
            self::S_SUBTITULO2 => $xf(4, 0, 0, 0, $centro),
            self::S_CELDA => $xf(5, 0, 1, 0, $izq),
            self::S_ENTERO => $xf(5, 0, 1, 3, $derecha),
            self::S_DECIMAL => $xf(5, 0, 1, 4, $derecha),
            self::S_ENCABEZADO_TABLA => $xf(6, 3, 1, 0, $centro),
            self::S_TOTAL => $xf(6, 0, 1, 0, $izq),
            self::S_TOTAL_ENTERO => $xf(6, 0, 1, 3, $derecha),
            self::S_TOTAL_DECIMAL => $xf(6, 0, 1, 4, $derecha),
            self::S_CELDA_ENCABEZADO_NUM => $xf(6, 3, 1, 0, $derecha),
        ];
        ksort($xfs);

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="7">'
            . '<font><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="14"/><name val="Arial"/></font>'
            . '<font><b/><sz val="10"/><name val="Arial"/></font>'
            . '<font><sz val="9"/><name val="Arial"/></font>'
            . '<font><sz val="10"/><name val="Arial"/></font>'
            . '<font><b/><sz val="10"/><name val="Arial"/></font>'
            . '</fonts>'
            . '<fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF0B1B4D"/><bgColor indexed="64"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFE5E7EB"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border><left style="thin"><color rgb="FF333333"/></left><right style="thin"><color rgb="FF333333"/></right>'
            . '<top style="thin"><color rgb="FF333333"/></top><bottom style="thin"><color rgb="FF333333"/></bottom><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="' . count($xfs) . '">' . implode('', $xfs) . '</cellXfs>'
            . '</styleSheet>';
    }

    /**
     * @param array<int, array<int, string|int|float>> $filas
     * @param array<int, int> $anchos
     */
    private function hojaLista(array $filas, array $anchos): string
    {
        $datos = '';
        foreach (array_values($filas) as $i => $fila) {
            $r = $i + 1;
            $estilo = $i === 0 ? ' s="' . self::S_ENCABEZADO_LISTA . '"' : '';
            $datos .= "<row r=\"{$r}\">";

            foreach (array_values($fila) as $j => $valor) {
                $datos .= $this->celda($this->letra($j) . $r, $valor, $estilo, false);
            }

            $datos .= '</row>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . $this->columnas($anchos)
            . "<sheetData>{$datos}</sheetData></worksheet>";
    }

    /**
     * @param array<int, array<int, string|int|float>> $filas tabla: encabezado, datos y (si 'totales') la fila de totales al final
     * @param array<int, int> $anchos
     * @param array<string, mixed> $doc
     */
    private function hojaDocumento(array $filas, array $anchos, array $doc, bool $conLogo): string
    {
        $filas = array_values($filas);
        $nCols = max(count($anchos), ...array_map('count', $filas ?: [[]]));
        $ultima = $this->letra(max(0, $nCols - 1));
        $datos = '';
        $unir = [];
        $r = 0;

        // Fila del logo (alta, vacia: la imagen flota encima).
        if ($conLogo) {
            $r++;
            $alto = round(((int) ($doc['logoAltoPx'] ?? 90) + 8) * 0.75, 1);
            $datos .= "<row r=\"{$r}\" ht=\"{$alto}\" customHeight=\"1\"/>";
        }

        $estilosLinea = ['titulo' => [self::S_TITULO, 22], 'subtitulo' => [self::S_SUBTITULO, 16], 'subtitulo2' => [self::S_SUBTITULO2, 14]];
        foreach ((array) ($doc['lineas'] ?? []) as [$texto, $tipo]) {
            $r++;
            [$estilo, $alto] = $estilosLinea[$tipo] ?? $estilosLinea['subtitulo2'];
            $datos .= "<row r=\"{$r}\" ht=\"{$alto}\" customHeight=\"1\">" . $this->celda("A{$r}", (string) $texto, " s=\"{$estilo}\"", false) . '</row>';
            $unir[] = "A{$r}:{$ultima}{$r}";
        }

        $r++; // linea en blanco antes de la tabla
        $totales = (bool) ($doc['totales'] ?? false);
        $ultimaTabla = count($filas) - 1;

        foreach ($filas as $i => $fila) {
            $r++;
            $esEncabezado = $i === 0;
            $esTotal = $totales && $i === $ultimaTabla && $i > 0;
            $datos .= "<row r=\"{$r}\"" . ($esEncabezado ? ' ht="18" customHeight="1"' : '') . '>';
            $fila = array_values($fila);

            for ($j = 0; $j < $nCols; $j++) {
                $valor = $fila[$j] ?? '';
                $numero = is_int($valor) || is_float($valor);
                $estilo = match (true) {
                    $esEncabezado => self::S_ENCABEZADO_TABLA,
                    $esTotal => $numero ? (is_int($valor) ? self::S_TOTAL_ENTERO : self::S_TOTAL_DECIMAL) : self::S_TOTAL,
                    default => $numero ? (is_int($valor) ? self::S_ENTERO : self::S_DECIMAL) : self::S_CELDA,
                };
                // Columnas numericas: el encabezado alineado a la derecha, como los numeros.
                if ($esEncabezado && isset($filas[1][$j]) && (is_int($filas[1][$j]) || is_float($filas[1][$j]))) {
                    $estilo = self::S_CELDA_ENCABEZADO_NUM;
                }
                $datos .= $this->celda($this->letra($j) . $r, $valor, " s=\"{$estilo}\"", true);
            }

            $datos .= '</row>';

            if ($esTotal && ($n = (int) ($doc['totalesUnir'] ?? 0)) > 1) {
                $unir[] = "A{$r}:" . $this->letra($n - 1) . $r;
            }
        }

        $merge = $unir !== []
            ? '<mergeCells count="' . count($unir) . '">' . implode('', array_map(static fn ($u) => "<mergeCell ref=\"{$u}\"/>", $unir)) . '</mergeCells>'
            : '';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
            . '<sheetViews><sheetView workbookViewId="0" showGridLines="0"/></sheetViews>'
            . $this->columnas($anchos)
            . "<sheetData>{$datos}</sheetData>"
            . $merge
            . '<printOptions horizontalCentered="1"/>'
            . '<pageMargins left="0.4" right="0.4" top="0.5" bottom="0.5" header="0.3" footer="0.3"/>'
            . '<pageSetup paperSize="1" orientation="landscape" fitToWidth="1" fitToHeight="0"/>'
            . ($conLogo ? '<drawing r:id="rId1"/>' : '')
            . '</worksheet>';
    }

    /**
     * Logo centrado sobre el ancho de la tabla, en la primera fila.
     *
     * @param array<int, int> $anchos
     */
    private function dibujoLogo(string $ruta, array $anchos, int $altoPx): string
    {
        $info = @getimagesize($ruta);
        $anchoImg = $info !== false && $info[1] > 0 ? (int) round($altoPx * $info[0] / $info[1]) : $altoPx;

        $pxCols = array_map(static fn (int $a) => (int) floor($a * self::PX_POR_ANCHO + 5), $anchos ?: [60]);
        $inicio = max(0, intdiv(array_sum($pxCols) - $anchoImg, 2));

        // Columna y desplazamiento donde empieza la imagen.
        $col = 0;
        while ($col < count($pxCols) - 1 && $inicio >= $pxCols[$col]) {
            $inicio -= $pxCols[$col];
            $col++;
        }

        $cx = $anchoImg * self::EMU_POR_PX;
        $cy = $altoPx * self::EMU_POR_PX;
        $off = $inicio * self::EMU_POR_PX;

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<xdr:wsDr xmlns:xdr="http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<xdr:oneCellAnchor>'
            . "<xdr:from><xdr:col>{$col}</xdr:col><xdr:colOff>{$off}</xdr:colOff><xdr:row>0</xdr:row><xdr:rowOff>38100</xdr:rowOff></xdr:from>"
            . "<xdr:ext cx=\"{$cx}\" cy=\"{$cy}\"/>"
            . '<xdr:pic><xdr:nvPicPr><xdr:cNvPr id="2" name="Logo"/><xdr:cNvPicPr><a:picLocks noChangeAspect="1"/></xdr:cNvPicPr></xdr:nvPicPr>'
            . '<xdr:blipFill><a:blip r:embed="rId1"/><a:stretch><a:fillRect/></a:stretch></xdr:blipFill>'
            . "<xdr:spPr><a:xfrm><a:off x=\"0\" y=\"0\"/><a:ext cx=\"{$cx}\" cy=\"{$cy}\"/></a:xfrm><a:prstGeom prst=\"rect\"><a:avLst/></a:prstGeom></xdr:spPr>"
            . '</xdr:pic><xdr:clientData/></xdr:oneCellAnchor></xdr:wsDr>';
    }

    /** @param array<int, int> $anchos */
    private function columnas(array $anchos): string
    {
        $cols = '';
        foreach ($anchos as $i => $ancho) {
            $n = $i + 1;
            $cols .= "<col min=\"{$n}\" max=\"{$n}\" width=\"{$ancho}\" customWidth=\"1\"/>";
        }

        return $cols !== '' ? "<cols>{$cols}</cols>" : '';
    }

    /** Una celda; vacia solo se escribe si lleva estilo visible (bordes de la tabla). */
    private function celda(string $ref, string|int|float $valor, string $estilo, bool $vaciaConEstilo): string
    {
        if (is_int($valor) || is_float($valor)) {
            return "<c r=\"{$ref}\"{$estilo}><v>{$valor}</v></c>";
        }

        if ($valor !== '') {
            return "<c r=\"{$ref}\" t=\"inlineStr\"{$estilo}><is><t xml:space=\"preserve\">" . $this->e($valor) . '</t></is></c>';
        }

        return $vaciaConEstilo ? "<c r=\"{$ref}\"{$estilo}/>" : '';
    }

    /** 0 -> A, 25 -> Z, 26 -> AA. */
    private function letra(int $indice): string
    {
        $letra = '';
        $indice++;

        while ($indice > 0) {
            $resto = ($indice - 1) % 26;
            $letra = chr(65 + $resto) . $letra;
            $indice = intdiv($indice - 1, 26);
        }

        return $letra;
    }

    private function e(string $texto): string
    {
        // Quita caracteres de control que invalidan el XML.
        $texto = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $texto) ?? $texto;

        return htmlspecialchars($texto, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
