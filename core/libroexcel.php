<?php
/**
 * Arma un .xlsx de una sola hoja, con estilos, fórmulas, celdas combinadas y formato
 * condicional. Se escribe a mano (XML + ZIP sin comprimir) para no depender de la
 * extensión zip de PHP ni de librerías nuevas en el servidor.
 *
 * Las celdas se indican por fila y columna, las dos desde 1 (A = 1).
 */
class LibroExcel
{
    private $celdas = [];   // fila => columna => [tipo, valor, estilo, fórmula]
    private $anchos = [];
    private $altos = [];
    private $combinadas = [];
    private $condicionales = [];
    private $fuentes = [];
    private $rellenos = [];
    private $bordes = [];
    private $formatos = [];
    private $xfs = [];
    private $titulos = null;      // [fila inicial, fila final, columna inicial, columna final]
    private $congelar = null;     // [columnas, filas]
    private $nombreHoja;

    public function __construct($nombreHoja)
    {
        // Excel no acepta : \ / ? * [ ] en el nombre, ni más de 31 letras
        $this->nombreHoja = mb_substr(trim(preg_replace('~[:\\\\/?*\[\]\']~u', ' ', $nombreHoja)), 0, 31, 'UTF-8') ?: 'Hoja1';
        $this->Indice($this->fuentes, self::XmlFuente([]));
        $this->Indice($this->rellenos, '<fill><patternFill patternType="none"/></fill>');
        $this->Indice($this->rellenos, '<fill><patternFill patternType="gray125"/></fill>'); // Excel exige estos dos
        $this->Indice($this->bordes, self::XmlBorde(''));
        $this->Estilo([]);
    }

    /** 1 → A, 27 → AA */
    public static function Letra($n)
    {
        $s = '';
        while ($n > 0) {
            $r = ($n - 1) % 26;
            $s = chr(65 + $r) . $s;
            $n = intdiv($n - 1, 26);
        }
        return $s;
    }

    public static function Ref($fila, $col, $fija = false)
    {
        return $fija ? '$' . self::Letra($col) . '$' . $fila : self::Letra($col) . $fila;
    }

    /** Fecha AAAA-MM-DD → número de serie de Excel; null si no es válida */
    public static function Serie($fecha)
    {
        $d = DateTime::createFromFormat('!Y-m-d', substr((string) $fecha, 0, 10), new DateTimeZone('UTC'));
        return $d && $d->format('Y') > 1900 ? intdiv($d->getTimestamp(), 86400) + 25569 : null;
    }

    private static function X($t)
    {
        $t = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $t);
        return htmlspecialchars($t, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function Indice(array &$lista, $xml)
    {
        if (!isset($lista[$xml])) $lista[$xml] = count($lista);
        return $lista[$xml];
    }

    private static function XmlFuente(array $e)
    {
        return '<font>' . (!empty($e['negrita']) ? '<b/>' : '') . '<sz val="' . ($e['letra'] ?? 9) . '"/>'
            . '<color rgb="FF' . ($e['color'] ?? '000000') . '"/><name val="' . ($e['fuente'] ?? 'Arial') . '"/></font>';
    }

    /** $borde: lados "l r t b" con grosor: "l:thin r:thin", o "todo" */
    private static function XmlBorde($borde)
    {
        if ($borde === 'todo') $borde = 'l:thin r:thin t:thin b:thin';
        preg_match_all('/([lrtb]):(\w+)/', $borde, $m);
        $lados = array_combine($m[1], $m[2]);
        $xml = '<border>';
        foreach (['l' => 'left', 'r' => 'right', 't' => 'top', 'b' => 'bottom'] as $k => $lado) {
            $xml .= isset($lados[$k]) ? '<' . $lado . ' style="' . $lados[$k] . '"><color auto="1"/></' . $lado . '>' : '<' . $lado . '/>';
        }
        return $xml . '<diagonal/></border>';
    }

    /**
     * @param array $e fuente, letra, negrita, color, fondo, borde, h (left/center/right), v, ajustar, formato
     * @return int número de estilo para Poner()
     */
    public function Estilo(array $e)
    {
        $fondo = empty($e['fondo']) ? 0 : $this->Indice($this->rellenos,
            '<fill><patternFill patternType="solid"><fgColor rgb="FF' . $e['fondo'] . '"/><bgColor indexed="64"/></patternFill></fill>');
        $formato = 0;
        if (!empty($e['formato'])) {
            if (!isset($this->formatos[$e['formato']])) $this->formatos[$e['formato']] = 164 + count($this->formatos);
            $formato = $this->formatos[$e['formato']];
        }
        return $this->Indice($this->xfs, '<xf numFmtId="' . $formato . '" fontId="' . $this->Indice($this->fuentes, self::XmlFuente($e))
            . '" fillId="' . $fondo . '" borderId="' . $this->Indice($this->bordes, self::XmlBorde($e['borde'] ?? ''))
            . '" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment'
            . (!empty($e['h']) ? ' horizontal="' . $e['h'] . '"' : '') . ' vertical="' . ($e['v'] ?? 'center') . '"'
            . (!empty($e['ajustar']) ? ' wrapText="1"' : '') . '/></xf>');
    }

    /** Número si el valor es int/float; texto en otro caso; null o '' = celda vacía con su estilo */
    public function Poner($fila, $col, $valor, $estilo = 0)
    {
        $tipo = ($valor === null || $valor === '') ? 'v' : (is_int($valor) || is_float($valor) ? 'n' : 's');
        $this->celdas[$fila][$col] = [$tipo, $valor, $estilo, null];
    }

    /** $resultado: el valor ya calculado (la Vista protegida de Excel no calcula fórmulas) */
    public function Formula($fila, $col, $formula, $resultado, $estilo = 0)
    {
        $this->celdas[$fila][$col] = [is_string($resultado) ? 's' : 'n', $resultado, $estilo, $formula];
    }

    /** Mismo estilo a un tramo de la fila, sin tocar las celdas ya escritas */
    public function Pintar($fila, $desde, $hasta, $estilo)
    {
        for ($c = $desde; $c <= $hasta; $c++) {
            if (!isset($this->celdas[$fila][$c])) $this->Poner($fila, $c, null, $estilo);
        }
    }

    public function Ancho($col, $ancho) { $this->anchos[$col] = $ancho; }
    public function Alto($fila, $puntos) { $this->altos[$fila] = $puntos; }
    public function Combinar($f1, $c1, $f2, $c2) { $this->combinadas[] = self::Ref($f1, $c1) . ':' . self::Ref($f2, $c2); }
    public function Congelar($columnas, $filas) { $this->congelar = [$columnas, $filas]; }
    public function TitulosImpresion($f1, $f2, $c1, $c2) { $this->titulos = [$f1, $f2, $c1, $c2]; }

    /** Fondo naranja en $rango cuando se cumple la fórmula (escrita para la primera celda del rango) */
    public function Resaltar($rango, $formula) { $this->condicionales[] = [$rango, $formula]; }

    private function XmlHoja()
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetViews><sheetView showGridLines="0" zoomScale="70" zoomScaleNormal="70" workbookViewId="0">';
        if ($this->congelar) {
            list($c, $f) = $this->congelar;
            $xml .= '<pane xSplit="' . $c . '" ySplit="' . $f . '" topLeftCell="' . self::Ref($f + 1, $c + 1)
                . '" activePane="bottomRight" state="frozen"/><selection pane="bottomRight" activeCell="' . self::Ref($f + 1, $c + 1)
                . '" sqref="' . self::Ref($f + 1, $c + 1) . '"/>';
        }
        $xml .= '</sheetView></sheetViews><sheetFormatPr defaultRowHeight="12.75"/>';
        if ($this->anchos) {
            ksort($this->anchos);
            $xml .= '<cols>';
            foreach ($this->anchos as $c => $a) $xml .= '<col min="' . $c . '" max="' . $c . '" width="' . $a . '" customWidth="1"/>';
            $xml .= '</cols>';
        }
        $xml .= '<sheetData>';
        $filas = array_unique(array_merge(array_keys($this->celdas), array_keys($this->altos)));
        sort($filas);
        foreach ($filas as $f) {
            $xml .= '<row r="' . $f . '"' . (isset($this->altos[$f]) ? ' ht="' . $this->altos[$f] . '" customHeight="1"' : '') . '>';
            $columnas = $this->celdas[$f] ?? [];
            ksort($columnas);
            foreach ($columnas as $c => list($tipo, $valor, $estilo, $formula)) {
                $ini = '<c r="' . self::Ref($f, $c) . '" s="' . $estilo . '"';
                if ($formula !== null) {
                    $xml .= $ini . ($tipo === 's' ? ' t="str"' : '') . '><f>' . self::X($formula) . '</f><v>'
                        . ($tipo === 's' ? self::X($valor) : self::Numero($valor)) . '</v></c>';
                } elseif ($tipo === 'v') {
                    $xml .= $ini . '/>';
                } elseif ($tipo === 'n') {
                    $xml .= $ini . '><v>' . self::Numero($valor) . '</v></c>';
                } else {
                    $xml .= $ini . ' t="inlineStr"><is><t xml:space="preserve">' . self::X($valor) . '</t></is></c>';
                }
            }
            $xml .= '</row>';
        }
        $xml .= '</sheetData>';
        if ($this->combinadas) {
            $xml .= '<mergeCells count="' . count($this->combinadas) . '"><mergeCell ref="' . implode('"/><mergeCell ref="', $this->combinadas) . '"/></mergeCells>';
        }
        foreach ($this->condicionales as $i => list($rango, $formula)) {
            $xml .= '<conditionalFormatting sqref="' . $rango . '"><cfRule type="expression" dxfId="0" priority="' . ($i + 1) . '"><formula>'
                . self::X($formula) . '</formula></cfRule></conditionalFormatting>';
        }
        return $xml . '<pageMargins left="0.32" right="0.12" top="0.4" bottom="0.4" header="0" footer="0.15"/>'
            . '<pageSetup scale="40" pageOrder="overThenDown" orientation="landscape"/>'
            . '<headerFooter><oddFooter>&amp;R&amp;8Página &amp;P de &amp;N</oddFooter></headerFooter></worksheet>';
    }

    // Punto decimal siempre, sin depender de la configuración regional del servidor
    private static function Numero($n)
    {
        return is_int($n) ? (string) $n : rtrim(rtrim(number_format((float) $n, 10, '.', ''), '0'), '.');
    }

    /** @return string el archivo .xlsx */
    public function Bytes()
    {
        $cab = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $formatos = '';
        foreach ($this->formatos as $codigo => $id) $formatos .= '<numFmt numFmtId="' . $id . '" formatCode="' . self::X($codigo) . '"/>';
        $lista = function ($etiqueta, array $xml) {
            return '<' . $etiqueta . ' count="' . count($xml) . '">' . implode('', array_keys($xml)) . '</' . $etiqueta . '>';
        };
        $titulos = '';
        if ($this->titulos) {
            list($f1, $f2, $c1, $c2) = $this->titulos;
            $hoja = "'" . $this->nombreHoja . "'!";
            $titulos = '<definedNames><definedName name="_xlnm.Print_Titles" localSheetId="0">' . self::X($hoja . '$' . self::Letra($c1) . ':$' . self::Letra($c2)
                . ',' . $hoja . '$' . $f1 . ':$' . $f2) . '</definedName></definedNames>';
        }
        return self::Zip([
            '[Content_Types].xml' => $cab . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
                . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
                . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>',
            '_rels/.rels' => $cab . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="' . $rel . '/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => $cab . '<workbook xmlns="' . $ns . '" xmlns:r="' . $rel . '"><sheets><sheet name="' . self::X($this->nombreHoja)
                . '" sheetId="1" r:id="rId1"/></sheets>' . $titulos . '<calcPr calcId="0" fullCalcOnLoad="1"/></workbook>',
            'xl/_rels/workbook.xml.rels' => $cab . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                . '<Relationship Id="rId1" Type="' . $rel . '/worksheet" Target="worksheets/sheet1.xml"/>'
                . '<Relationship Id="rId2" Type="' . $rel . '/styles" Target="styles.xml"/></Relationships>',
            'xl/worksheets/sheet1.xml' => $this->XmlHoja(),
            'xl/styles.xml' => $cab . '<styleSheet xmlns="' . $ns . '">'
                . ($formatos ? '<numFmts count="' . count($this->formatos) . '">' . $formatos . '</numFmts>' : '')
                . $lista('fonts', $this->fuentes) . $lista('fills', $this->rellenos) . $lista('borders', $this->bordes)
                . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>' . $lista('cellXfs', $this->xfs)
                . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
                . '<dxfs count="1"><dxf><fill><patternFill patternType="solid"><fgColor rgb="FFFFC000"/><bgColor rgb="FFFFC000"/></patternFill></fill></dxf></dxfs></styleSheet>',
        ]);
    }

    /** ZIP sin compresión (método 0), igual que en la planilla en blanco de Word */
    private static function Zip(array $archivos)
    {
        $datos = $central = '';
        $h = getdate();
        $hora = ($h['hours'] << 11) | ($h['minutes'] << 5) | intdiv($h['seconds'], 2);
        $fecha = (($h['year'] - 1980) << 9) | ($h['mon'] << 5) | $h['mday'];
        foreach ($archivos as $nombre => $contenido) {
            $largo = strlen($contenido);
            $lugar = strlen($datos);
            $comun = pack('vvvvVVVvv', 0x0800, 0, $hora, $fecha, crc32($contenido), $largo, $largo, strlen($nombre), 0);
            $datos .= pack('Vv', 0x04034b50, 20) . $comun . $nombre . $contenido;
            $central .= pack('Vvv', 0x02014b50, 20, 20) . $comun . pack('vvvVV', 0, 0, 0, 0, $lugar) . $nombre;
        }
        $n = count($archivos);
        return $datos . $central . pack('VvvvvVVv', 0x06054b50, 0, 0, $n, $n, strlen($central), strlen($datos), 0);
    }
}
