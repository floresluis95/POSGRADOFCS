<?php
/**
 * Controlador de Reportes PDF
 * Utiliza TCPDF para generar reportes
 */

// Incluir TCPDF
require_once __DIR__ . '/../vendor/tecnickcom/tcpdf/tcpdf.php';
require_once __DIR__ . '/../modelos/reportes.modelo.php';
require_once __DIR__ . '/../modelos/institucion.modelo.php'; // datos y logos de la institución (encabezado)
require_once __DIR__ . '/../modelos/matricula.modelo.php'; // reporte de abandonos
require_once __DIR__ . '/../modelos/observacion.modelo.php'; // informe de observaciones
require_once __DIR__ . '/../modelos/reportegestion.modelo.php'; // reporte final de gestión
require_once __DIR__ . '/../modelos/sexo.modelo.php';
require_once __DIR__ . '/../modelos/planpagos.modelo.php'; // plan de pagos con fechas de módulos
require_once __DIR__ . '/../modelos/personalcargo.modelo.php'; // nombre y cargo de quien imprime

// El servidor tiene configurada otra zona horaria (Europe/Berlin) en php.ini;
// sin esto, la fecha/hora impresa en los reportes no corresponde a Bolivia.
date_default_timezone_set('America/La_Paz');

class ReportesControladores extends TCPDF
{
    // Header personalizado (mismo formato institucional que los demás reportes: logos UTO/FCS)
    public function Header()
    {
        $pageWidth = $this->getPageWidth();
        $logoSize = 18; // mismo ancho y alto para ambos logos

        $logoUTO = InstitucionModelo::LogoPdf('LOGO_IZQUIERDO');
        $logoFCS = InstitucionModelo::LogoPdf('LOGO_DERECHO');

        if ($logoUTO) {
            $this->Image($logoUTO, 15, 8, $logoSize, $logoSize, 'PNG', '', '', false, 300, '', false, false, 0, 'CM');
        }
        if ($logoFCS) {
            $this->Image($logoFCS, $pageWidth - 15 - $logoSize, 8, $logoSize, $logoSize, 'PNG', '', '', false, 300, '', false, false, 0, 'CM');
        }

        $this->SetY(8);
        $this->SetTextColor(30, 60, 114);
        $this->SetFont('helvetica', 'B', 12);
        $this->Cell(0, 5, InstitucionModelo::Universidad(), 0, 1, 'C');
        $this->SetFont('helvetica', 'B', 9);
        $this->Cell(0, 4, InstitucionModelo::Facultad(), 0, 1, 'C');
        $this->Cell(0, 4, InstitucionModelo::Unidad(), 0, 1, 'C');

        $this->SetFont('helvetica', '', 7);
        $this->SetTextColor(100);
        $this->Cell(0, 4, InstitucionModelo::DireccionCompleta(), 0, 1, 'C');

        // Bajar el cursor hasta después de los logos, para que la fecha no quede oculta detrás de ellos
        $yTrasLogos = 8 + $logoSize + 2;
        if ($this->GetY() < $yTrasLogos) {
            $this->SetY($yTrasLogos);
        }
        $this->SetFont('helvetica', '', 8);
        $this->Cell(0, 4, 'Fecha: ' . date('d/m/Y H:i'), 0, 1, 'R');

        $this->SetLineWidth(0.4);
        $this->SetDrawColor(30, 60, 114);
        $this->Line(15, $this->GetY() + 1, $pageWidth - 15, $this->GetY() + 1);
        $this->Ln(4);

        $this->SetTextColor(0, 0, 0);
    }

    // Footer personalizado
    public function Footer()
    {
        $this->SetY(-15);
        $this->SetFont('helvetica', 'I', 8);
        $this->SetTextColor(128);
        $this->Cell(0, 10, 'Página ' . $this->getAliasNumPage() . ' de ' . $this->getAliasNbPages(), 0, false, 'C', 0, '', 0, false, 'T', 'M');
    }

    // ---------------------------------------------------------------------
    // LISTA GENERAL Y REPORTE PERSONALIZADO DE ESTUDIANTES
    // Una fila por inscripción (estudiante × programa). Los abandonos van sombreados.
    // ---------------------------------------------------------------------

    /**
     * Columnas que se pueden elegir en el reporte personalizado:
     * clave => [título, ancho base en mm, alineación, grupo]. La vista arma las casillas
     * con esta misma lista y el servidor solo acepta estas claves.
     */
    public static function ColumnasPersonalizado()
    {
        return [
            'ci'              => ['C.I.', 24, 'C', 'Datos personales'],
            'nombre'          => ['Estudiante', 60, 'L', 'Datos personales'],
            'sexo'            => ['Sexo', 20, 'C', 'Datos personales'],
            'fecha_nac'       => ['F. nacimiento', 20, 'C', 'Datos personales'],
            'edad'            => ['Edad', 10, 'C', 'Datos personales'],
            'lugar'           => ['Lugar nac.', 22, 'L', 'Datos personales'],
            'celular'         => ['Celular', 20, 'C', 'Contacto'],
            'telefono'        => ['Teléfono', 20, 'C', 'Contacto'],
            'correo'          => ['Correo', 48, 'L', 'Contacto'],
            'direccion'       => ['Dirección', 40, 'L', 'Contacto'],
            'trabajo'         => ['Trabajo', 30, 'L', 'Contacto'],
            'profesion'       => ['Profesión', 38, 'L', 'Formación'],
            'universidad'     => ['Universidad', 42, 'L', 'Formación'],
            'egreso'          => ['F. egreso', 20, 'C', 'Formación'],
            'programa'        => ['Programa', 62, 'L', 'Programa'],
            'sigla'           => ['Sigla', 16, 'C', 'Programa'],
            'grado'           => ['Grado', 24, 'C', 'Programa'],
            'sede'            => ['Sede', 22, 'C', 'Programa'],
            'gestion'         => ['Gestión', 14, 'C', 'Programa'],
            'version'         => ['Versión', 13, 'C', 'Programa'],
            'inscripcion'     => ['F. inscripción', 20, 'C', 'Programa'],
            'situacion'       => ['Situación', 26, 'C', 'Programa'],
            'abandono_modulo' => ['Módulo abandono', 32, 'L', 'Programa'],
            'abandono_motivo' => ['Motivo abandono', 42, 'L', 'Programa'],
            'aprobados'       => ['Mód. aprobados', 18, 'C', 'Académico'],
            'promedio'        => ['Promedio', 14, 'C', 'Académico'],
            'plan'            => ['Plan', 20, 'C', 'Pagos'],
            'cuotas'          => ['Cuotas pag.', 16, 'C', 'Pagos'],
            'costo'           => ['Costo (Bs.)', 22, 'R', 'Pagos'],
            'pagado'          => ['Pagado (Bs.)', 22, 'R', 'Pagos'],
            'saldo'           => ['Saldo (Bs.)', 22, 'R', 'Pagos'],
            'clinica'         => ['Clínica pagada (Bs.)', 24, 'R', 'Pagos'],
            'clinica_cobrar'  => ['Clínica por cobrar (Bs.)', 26, 'R', 'Pagos'],
        ];
    }

    // Agrupaciones y órdenes aceptados (clave => texto para la vista)
    public static function AgrupacionesPersonalizado()
    {
        return ['' => 'Sin agrupar', 'programa' => 'Programa', 'sede' => 'Sede', 'grado' => 'Grado',
                'gestion' => 'Gestión', 'situacion' => 'Situación', 'sexo' => 'Sexo', 'profesion' => 'Profesión', 'universidad' => 'Universidad'];
    }

    public static function OrdenesPersonalizado()
    {
        return ['apellido' => 'Apellido', 'ci' => 'C.I.', 'programa' => 'Programa', 'inscripcion' => 'Fecha de inscripción', 'saldo' => 'Saldo (mayor primero)'];
    }

    // Lista general: columnas fijas; el orden "programa" agrupa por programa
    public static function GenerarReporteEstudiantes(array $f = [])
    {
        $porPrograma = ($f['orden'] ?? '') === 'programa';
        self::ReporteTablaEstudiantes('LISTA GENERAL DE ESTUDIANTES', $f, [
            'columnas' => ['ci', 'nombre', 'profesion', 'celular', 'programa', 'sede', 'gestion', 'situacion'],
            'agrupar' => $porPrograma ? 'programa' : '',
            'orden' => 'apellido',
            'orientacion' => 'L',
            'marcar' => true,
        ], 'Lista_Estudiantes');
    }

    // Reporte personalizado: columnas, agrupación, orden y orientación elegidos en pantalla
    public static function GenerarReportePersonalizado(array $f, array $config)
    {
        $titulo = trim(preg_replace('/\s+/', ' ', (string)($config['titulo'] ?? '')));
        $titulo = $titulo !== '' ? mb_strtoupper(mb_substr($titulo, 0, 90)) : 'REPORTE PERSONALIZADO DE ESTUDIANTES';
        self::ReporteTablaEstudiantes($titulo, $f, $config, 'Reporte_Personalizado');
    }

    private static function TextoFiltrosEstudiantes(array $f)
    {
        $partes = [];
        if (($f['situacion'] ?? '') !== 'SIN_INSCRIPCION') {
            $partes[] = self::TextoFiltros($f);
            if (!empty($f['grado'])) $partes[] = 'Grado: ' . mb_strtoupper($f['grado']);
            if (!empty($f['gestion'])) $partes[] = 'Gestión: ' . (int)$f['gestion'];
        }
        $situaciones = ['ACTIVO' => 'Solo activos', 'ABANDONO' => 'Solo abandonos', 'SIN_INSCRIPCION' => 'Estudiantes sin inscripción a ningún programa'];
        $partes[] = $situaciones[$f['situacion'] ?? ''] ?? 'Activos y abandonos';
        if (!empty($f['sexo'])) $partes[] = 'Sexo: ' . (SexoModelo::Nombre($f['sexo']) ?: 'SIN REGISTRAR');
        if (!empty($f['profesionID'])) {
            foreach (ReportesModelos::ListaProfesionesConEstudiantes() as $p) {
                if ((int)$p['IdProfesion'] === (int)$f['profesionID']) $partes[] = 'Profesión: ' . mb_strtoupper($p['NombreProfesion']);
            }
        }
        if (!empty($f['universidadID'])) {
            foreach (ReportesModelos::ListaUniversidadesConEstudiantes() as $u) {
                if ((int)$u['IdUniversidad'] === (int)$f['universidadID']) $partes[] = 'Universidad: ' . mb_strtoupper($u['NombreUniversidad']);
            }
        }
        if (!empty($f['desde']) || !empty($f['hasta'])) $partes[] = 'Inscripción: ' . self::TextoPeriodo($f['desde'] ?? null, $f['hasta'] ?? null);
        return implode('  |  ', $partes);
    }

    // Texto de una celda según la columna ($m = montos de la inscripción o null)
    private static function ValorColumna($clave, array $r, $m)
    {
        $sinIns = $r['Situacion'] === 'SIN_INSCRIPCION';
        $abandono = $r['Situacion'] === 'ABANDONO';
        switch ($clave) {
            case 'ci':          return trim(self::CiCompleto($r) . ' ' . ($r['Exp'] ?? ''));
            case 'nombre':      return mb_strtoupper($r['NombreLista']);
            case 'sexo':        return SexoModelo::Nombre($r['Sexo']) ?: '-';
            case 'fecha_nac':   return self::Fecha($r['FechaNacimiento'] ?? null);
            case 'edad':
                if (!empty($r['FechaNacimiento'])) return (string)(new DateTime($r['FechaNacimiento']))->diff(new DateTime())->y;
                return (int)$r['Edad'] > 0 ? (string)(int)$r['Edad'] : '-';
            case 'lugar':       return mb_strtoupper($r['Lugarn'] ?: '-');
            case 'celular':     return $r['Celular'] ?: '-';
            case 'telefono':    return $r['Telefono'] ?: '-';
            case 'correo':      return $r['Correo'] ?: '-';
            case 'direccion':   return mb_strtoupper($r['Direccion'] ?: '-');
            case 'trabajo':     return mb_strtoupper($r['Trabajo'] ?: '-');
            case 'profesion':   return mb_strtoupper($r['NombreProfesion'] ?: '-');
            case 'universidad': return mb_strtoupper($r['NombreUniversidad'] ?: '-');
            case 'egreso':      return self::Fecha($r['FechaEgreso'] ?? null);
            case 'programa':    return $sinIns ? '-' : mb_strtoupper($r['NombrePrograma']);
            case 'sigla':       return $r['Sigla'] ?: '-';
            case 'grado':       return $r['GradoAcademico'] ?: '-';
            case 'sede':        return mb_strtoupper($r['Sede'] ?: '-');
            case 'gestion':     return $r['Gestion'] ?: '-';
            case 'version':     return $r['Version'] ?: '-';
            case 'inscripcion': return self::Fecha($r['FechaInscripcion'] ?? null);
            case 'situacion':
                if ($sinIns) return 'SIN INSCRIPCIÓN';
                return $abandono ? 'ABANDONO' . (!empty($r['CodigoModuloAbandono']) ? ' (' . $r['CodigoModuloAbandono'] . ')' : '') : 'ACTIVO';
            case 'abandono_modulo':
                if (!$abandono) return '-';
                $modulo = trim(($r['CodigoModuloAbandono'] ?? '') . ' ' . ($r['ModuloAbandono'] ?? ''));
                return $modulo !== '' ? mb_strtoupper($modulo) : 'DESDE EL INICIO';
            case 'abandono_motivo': return $abandono ? mb_strtoupper($r['MotivoAbandono'] ?: '-') : '-';
            case 'aprobados':   return $sinIns ? '-' : (int)$r['ModulosAprobados'] . '/' . (int)$r['ModulosPrograma'];
            case 'promedio':    return $r['Promedio'] !== null ? number_format((float)$r['Promedio'], 1) : '-';
            case 'plan':        return $m ? ($m['TipoPlan'] ?: 'SIN PLAN') : '-';
            case 'cuotas':      return $m ? (int)$m['CuotasPagadas'] . ((int)$m['NumeroCuotas'] > 0 ? '/' . (int)$m['NumeroCuotas'] : '') : '-';
            case 'costo':       return $m ? self::Bs($m['CostoTotal']) : '-';
            case 'pagado':      return $m ? self::Bs($m['TotalPagado']) : '-';
            case 'saldo':       return $m ? self::Bs($m['SaldoPendiente']) : '-';
            case 'clinica':     return self::BsClinica($m['ClinicaCobrado'] ?? 0);
            case 'clinica_cobrar': return self::BsClinica($m['ClinicaPorCobrar'] ?? 0);
        }
        return '';
    }

    /**
     * Compara textos en orden alfabético español. strcmp compara bytes y deja
     * "ÁLVAREZ" o "ÑUFLO" después de "ZAPATA"; aquí las vocales con tilde valen
     * como sin tilde y la Ñ va entre la N y la O. (Sin la extensión intl, que
     * puede no estar en el servidor.)
     */
    private static function CompararAlfabetico($a, $b)
    {
        $clave = function ($t) {
            $t = mb_strtoupper(trim((string)$t), 'UTF-8');
            return strtr($t, ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N~']);
        };
        return strcmp($clave($a), $clave($b));
    }

    // Etiqueta del grupo de una fila
    private static function EtiquetaGrupo($agrupar, array $r)
    {
        $sinIns = $r['Situacion'] === 'SIN_INSCRIPCION';
        switch ($agrupar) {
            case 'programa':
                return $sinIns ? 'SIN INSCRIPCIÓN'
                    : mb_strtoupper($r['NombrePrograma']) . '  (' . mb_strtoupper($r['Sede']) . ' - ' . $r['GradoAcademico'] . ' - GESTIÓN ' . $r['Gestion'] . ')';
            case 'sede':        return 'SEDE: ' . ($sinIns ? 'SIN INSCRIPCIÓN' : mb_strtoupper($r['Sede']));
            case 'grado':       return 'GRADO: ' . ($sinIns ? 'SIN INSCRIPCIÓN' : mb_strtoupper($r['GradoAcademico']));
            case 'gestion':     return 'GESTIÓN ' . ($sinIns ? '-' : $r['Gestion']);
            case 'situacion':   return 'SITUACIÓN: ' . ($sinIns ? 'SIN INSCRIPCIÓN' : $r['Situacion']);
            case 'sexo':        return 'SEXO: ' . (SexoModelo::Nombre($r['Sexo']) ?: 'SIN REGISTRAR');
            case 'profesion':   return 'PROFESIÓN: ' . mb_strtoupper($r['NombreProfesion'] ?: 'SIN DATO');
            case 'universidad': return 'UNIVERSIDAD: ' . mb_strtoupper($r['NombreUniversidad'] ?: 'SIN DATO');
        }
        return '';
    }

    private static function ContarSituacion(array $filas, $situacion)
    {
        return count(array_filter($filas, function ($r) use ($situacion) { return $r['Situacion'] === $situacion; }));
    }

    /**
     * Filas del reporte con los filtros aplicados (el PDF y el contador de la pantalla usan
     * esto mismo, así el número que se ve antes de generar coincide con el PDF).
     * @return array [filas, montos por idInscripcion (vacío si no se pidieron)]
     */
    private static function FilasEstudiantes(array $f, $soloConSaldo, $conMontos)
    {
        $filas = ReportesModelos::InscripcionesFiltradas($f);
        $montos = ($conMontos || $soloConSaldo) ? ReportesModelos::MontosPorInscripcion(array_column($filas, 'ProgramaID')) : [];
        if ($soloConSaldo) {
            $filas = array_values(array_filter($filas, function ($r) use ($montos) {
                $m = $montos[(int)$r['idInscripcion']] ?? null;
                return $r['Situacion'] === 'ACTIVO' && $m && (float)$m['SaldoPendiente'] > 0;
            }));
        }
        return [$filas, $montos];
    }

    // Contador de la pantalla: cuántos registros saldrán en el PDF con estos filtros
    public static function ContarEstudiantes(array $f, $soloConSaldo = false)
    {
        list($filas) = self::FilasEstudiantes($f, $soloConSaldo, false);
        return [
            'registros' => count($filas),
            'estudiantes' => count(array_unique(array_column($filas, 'EstudianteID'))),
            'activos' => self::ContarSituacion($filas, 'ACTIVO'),
            'abandonos' => self::ContarSituacion($filas, 'ABANDONO'),
            'sinInscripcion' => self::ContarSituacion($filas, 'SIN_INSCRIPCION'),
        ];
    }

    /**
     * Arma el PDF de la tabla de estudiantes (Lista general y Personalizado).
     * $config: columnas[], agrupar, orden, orientacion (P | L | auto), marcar (abandonos
     * sombreados), soloConSaldo.
     */
    private static function ReporteTablaEstudiantes($titulo, array $f, array $config, $archivo)
    {
        $catalogo = self::ColumnasPersonalizado();
        $claves = array_values(array_unique(array_filter((array)($config['columnas'] ?? []), function ($k) use ($catalogo) {
            return is_string($k) && isset($catalogo[$k]);
        })));
        if (!$claves) $claves = ['ci', 'nombre', 'celular', 'programa', 'situacion'];
        $agrupar = (string)($config['agrupar'] ?? '');
        if (!array_key_exists($agrupar, self::AgrupacionesPersonalizado())) $agrupar = '';
        $orden = array_key_exists($config['orden'] ?? '', self::OrdenesPersonalizado()) ? $config['orden'] : 'apellido';
        $marcar = !empty($config['marcar']);
        $soloConSaldo = !empty($config['soloConSaldo']);

        // Anchos: se reparten en el ancho útil de la hoja; la hoja se elige sola si no la indicaron
        $anchoBase = 8;
        foreach ($claves as $k) $anchoBase += $catalogo[$k][1];
        $orientacion = in_array($config['orientacion'] ?? '', ['P', 'L'], true) ? $config['orientacion'] : ($anchoBase > 190 ? 'L' : 'P');
        $escala = ($orientacion === 'L' ? 277 : 180) / $anchoBase;
        $anchoN = 8 * $escala;
        $anchos = [];
        foreach ($claves as $k) $anchos[$k] = $catalogo[$k][1] * $escala;
        $letra = $escala < 0.8 ? 6 : 7;

        // Montos solo si hacen falta (columnas de pago, filtro de saldo u orden por saldo)
        $conMontos = $soloConSaldo || $orden === 'saldo' || array_intersect($claves, ['plan', 'cuotas', 'costo', 'pagado', 'saldo', 'clinica', 'clinica_cobrar']);
        list($filas, $montos) = self::FilasEstudiantes($f, $soloConSaldo, (bool)$conMontos);
        $monto = function ($r) use ($montos) { return $montos[(int)$r['idInscripcion']] ?? null; };

        usort($filas, function ($a, $b) use ($agrupar, $orden, $monto) {
            if ($agrupar) {
                $g = self::CompararAlfabetico(self::EtiquetaGrupo($agrupar, $a), self::EtiquetaGrupo($agrupar, $b));
                if ($g !== 0) return $g;
            }
            switch ($orden) {
                case 'ci': $c = (int)$a['Ci'] <=> (int)$b['Ci']; break;
                case 'programa': $c = self::CompararAlfabetico($a['NombrePrograma'], $b['NombrePrograma']) ?: ((int)$b['Gestion'] <=> (int)$a['Gestion']); break;
                case 'inscripcion': $c = strcmp((string)$a['FechaInscripcion'], (string)$b['FechaInscripcion']); break;
                case 'saldo': // los abandonos al final: su saldo no se cobra (igual que en Saldos)
                    $c = ($a['Situacion'] === 'ABANDONO') <=> ($b['Situacion'] === 'ABANDONO')
                        ?: (float)($monto($b)['SaldoPendiente'] ?? 0) <=> (float)($monto($a)['SaldoPendiente'] ?? 0);
                    break;
                default: $c = 0;
            }
            return $c ?: self::CompararAlfabetico($a['NombreLista'], $b['NombreLista']);
        });

        $pdf = self::NuevoPdf($titulo, $orientacion);
        self::Titulo($pdf, $titulo, self::TextoFiltrosEstudiantes($f) . ($soloConSaldo ? '  |  Solo con saldo pendiente' : ''));

        if (!$filas) {
            self::SinDatos($pdf, 'No hay estudiantes con los filtros seleccionados', $archivo);
            return;
        }

        if ($marcar && self::ContarSituacion($filas, 'ABANDONO') > 0) {
            $pdf->SetFont('helvetica', '', 7.5);
            $pdf->SetFillColor(254, 226, 226);
            $pdf->SetDrawColor(220, 38, 38);
            $pdf->Cell(6, 4, '', 1, 0, 'C', true);
            $pdf->SetTextColor(80);
            $pdf->Cell(0, 4, '  Fila sombreada en rojo: el estudiante ABANDONÓ ese programa (entre paréntesis, el módulo desde el que abandonó).', 0, 1, 'L');
            $pdf->Ln(2);
        }

        $sumables = array_values(array_intersect($claves, ['costo', 'pagado', 'saldo', 'clinica', 'clinica_cobrar']));
        $deClinica = ['clinica', 'clinica_cobrar'];
        $cabecera = [[$anchoN, 'Nº', 'C']];
        foreach ($claves as $k) $cabecera[] = [$anchos[$k], $catalogo[$k][0], 'C', in_array($k, $deClinica, true)];
        $ponerCabecera = function () use ($pdf, $cabecera, $letra) {
            self::CabeceraTabla($pdf, $cabecera);
            $pdf->SetFont('helvetica', '', $letra);
        };
        $limite = $pdf->getPageHeight() - 25;

        $resumenConteo = function (array $grupo) {
            $abandonos = self::ContarSituacion($grupo, 'ABANDONO');
            return count($grupo) . (count($grupo) === 1 ? ' registro' : ' registros')
                . ($abandonos ? ' (' . $abandonos . ' abandono' . ($abandonos === 1 ? '' : 's') . ')' : '');
        };

        // Fila de totales: el texto ocupa las columnas anteriores a la primera sumable
        $filaTotal = function ($texto, array $grupo) use ($pdf, $claves, $anchos, $anchoN, $sumables, $deClinica, $monto, $letra, $limite) {
            $suma = array_fill_keys($sumables, 0.0);
            $campo = ['costo' => 'CostoTotal', 'pagado' => 'TotalPagado', 'saldo' => 'SaldoPendiente',
                      'clinica' => 'ClinicaCobrado', 'clinica_cobrar' => 'ClinicaPorCobrar'];
            // Costo y saldo sin abandonos; lo pagado sí incluye lo que pagaron antes de
            // abandonar (igual que el Reporte General, Por cuenta y Pagos recibidos). Las
            // clínicas se suman todas, como en el Reporte General
            foreach ($grupo as $r) {
                if (!($m = $monto($r))) continue;
                foreach ($sumables as $k) {
                    if ($r['Situacion'] === 'ACTIVO' || !in_array($k, ['costo', 'saldo'], true)) $suma[$k] += (float)$m[$campo[$k]];
                }
            }
            if (array_intersect($sumables, ['costo', 'saldo']) && self::ContarSituacion($grupo, 'ABANDONO') > 0) $texto .= ' - costo y saldo sin abandonos';
            $columnas = [];
            $acumulado = $anchoN;
            foreach ($claves as $k) {
                if (in_array($k, $sumables, true)) {
                    if ($acumulado > 0) $columnas[] = [$acumulado, $texto, 'R'];
                    $texto = '';
                    $acumulado = 0;
                    $columnas[] = [$anchos[$k], self::Bs($suma[$k]), 'R', in_array($k, $deClinica, true)];
                } else {
                    $acumulado += $anchos[$k];
                }
            }
            if ($acumulado > 0) $columnas[] = [$acumulado, $texto, $sumables ? 'C' : 'R'];
            if ($pdf->GetY() + 7 > $limite) $pdf->AddPage();
            self::TotalTabla($pdf, $columnas);
            $pdf->SetFont('helvetica', '', $letra);
        };

        // Bloques: uno solo si no se agrupa
        $bloques = [];
        foreach ($filas as $r) $bloques[$agrupar ? self::EtiquetaGrupo($agrupar, $r) : ''][] = $r;

        foreach ($bloques as $etiqueta => $grupo) {
            if ($agrupar) {
                if ($pdf->GetY() + 25 > $limite) $pdf->AddPage();
                $pdf->SetFont('helvetica', 'B', 9);
                $pdf->SetFillColor(42, 82, 152);
                $pdf->SetTextColor(255);
                $pdf->Cell(0, 7, $etiqueta . '   ·   ' . $resumenConteo($grupo), 0, 1, 'L', true, '', 1);
                $pdf->Ln(1);
            }
            $ponerCabecera();
            foreach ($grupo as $i => $r) {
                if ($pdf->GetY() + 6 > $limite) {
                    $pdf->AddPage();
                    $ponerCabecera();
                }
                if ($marcar && $r['Situacion'] === 'ABANDONO') {
                    $pdf->SetFillColor(254, 226, 226);
                    $pdf->SetTextColor(153, 27, 27);
                } else {
                    self::Rayado($pdf, $i % 2 === 1);
                    $pdf->SetTextColor(51);
                }
                $m = $monto($r);
                $celdas = [[$anchoN, $i + 1, 'C']];
                foreach ($claves as $k) $celdas[] = [$anchos[$k], self::ValorColumna($k, $r, $m), $catalogo[$k][2]];
                self::FilaTabla($pdf, $celdas, true);
            }
            $pdf->SetTextColor(51);
            if ($agrupar && count($bloques) > 1) {
                $filaTotal('SUBTOTAL: ' . $resumenConteo($grupo), $grupo);
                $pdf->Ln(4);
            }
        }

        // Total general y resumen
        $filaTotal('TOTAL: ' . $resumenConteo($filas), $filas);
        $pdf->Ln(3);
        $estudiantes = count(array_unique(array_column($filas, 'EstudianteID')));
        $pdf->SetFont('helvetica', '', 8);
        $pdf->SetTextColor(80);
        $pdf->MultiCell(0, 5, 'Estudiantes distintos: ' . $estudiantes
            . '   |   Inscripciones activas: ' . self::ContarSituacion($filas, 'ACTIVO')
            . '   |   Abandonos: ' . self::ContarSituacion($filas, 'ABANDONO')
            . ($estudiantes < count($filas) ? '   (un estudiante inscrito en varios programas aparece una vez por programa)' : '')
            . (array_intersect($claves, $deClinica) ? "\n" . self::NOTA_CLINICA : ''), 0, 'L');

        $pdf->Output($archivo . '_' . date('Ymd_His') . '.pdf', 'I');
    }

    // Reporte 2: Estudiantes por Programa (opcionalmente acotado por Sede)
    public static function GenerarReportePorPrograma($programaID = null, $sede = null)
    {
        $pdf = new self();
        $pdf->SetCreator('Sistema Posgrado FCS');
        $pdf->SetTitle('Estudiantes por Programa');

        $pdf->SetMargins(15, 40, 15);
        $pdf->SetAutoPageBreak(TRUE, 25);
        $pdf->AddPage();

        // Título
        $pdf->SetFont('helvetica', 'B', 14);
        $pdf->SetTextColor(51, 51, 51);
        $pdf->Cell(0, 10, 'ESTUDIANTES POR PROGRAMA ACADÉMICO', 0, 1, 'C');
        if ($sede) {
            $pdf->SetFont('helvetica', '', 10);
            $pdf->Cell(0, 6, 'Sede: ' . mb_strtoupper($sede), 0, 1, 'C');
        }
        $pdf->Ln(3);

        // Obtener datos
        $estudiantes = ReportesModelos::EstudiantesPorPrograma($programaID, $sede);

        if (empty($estudiantes)) {
            $pdf->SetFont('helvetica', '', 12);
            $pdf->Cell(0, 10, 'No hay estudiantes inscritos con los filtros seleccionados', 0, 1, 'C');
            $pdf->Output('Estudiantes_Por_Programa_' . date('Ymd') . '.pdf', 'I');
            return;
        }

        $programaActual = '';
        $contadorPrograma = 0;
        $contadorGeneral = 0;

        foreach ($estudiantes as $est) {
            // Nuevo programa
            if ($programaActual != $est['NombrePrograma']) {
                $programaActual = $est['NombrePrograma'];
                $contadorPrograma = 1;

                if ($contadorGeneral > 0) {
                    $pdf->Ln(5);
                }

                // Título del programa
                $pdf->SetFont('helvetica', 'B', 11);
                $pdf->SetFillColor(42, 82, 152);
                $pdf->SetTextColor(255);
                $pdf->Cell(0, 8, 'PROGRAMA: ' . mb_strtoupper($programaActual) . '  (' . mb_strtoupper($est['Sede']) . ' - ' . $est['GradoAcademico'] . ')', 0, 1, 'L', true);
                $pdf->Ln(2);

                // Header de tabla
                $pdf->SetFont('helvetica', 'B', 8);
                $pdf->SetFillColor(30, 60, 114);
                $pdf->Cell(10, 7, 'Nº', 1, 0, 'C', true);
                $pdf->Cell(55, 7, 'Nombre Completo', 1, 0, 'C', true);
                $pdf->Cell(25, 7, 'C.I.', 1, 0, 'C', true);
                $pdf->Cell(40, 7, 'Profesión', 1, 0, 'C', true);
                $pdf->Cell(25, 7, 'F. Inscripción', 1, 0, 'C', true);
                $pdf->Cell(25, 7, 'Celular', 1, 1, 'C', true);

                $pdf->SetTextColor(51, 51, 51);
            }

            // Datos del estudiante
            $pdf->SetFont('helvetica', '', 7);
            $fill = ($contadorPrograma % 2 == 0);
            $pdf->SetFillColor(245, 245, 245);

            $ci = $est['Ci'];
            if (!empty($est['Complemento'])) $ci .= '-' . $est['Complemento'];
            $ci .= ' ' . $est['Exp'];

            $nombreCompleto = $est['Apaterno'] . ' ' . $est['Amaterno'] . ' ' . $est['Nombre'];

            $pdf->Cell(10, 5, $contadorPrograma++, 1, 0, 'C', $fill);
            $pdf->Cell(55, 5, mb_strtoupper(substr($nombreCompleto, 0, 35)), 1, 0, 'L', $fill);
            $pdf->Cell(25, 5, $ci, 1, 0, 'C', $fill);
            $pdf->Cell(40, 5, substr($est['NombreProfesion'], 0, 25), 1, 0, 'L', $fill);
            $pdf->Cell(25, 5, date('d/m/Y', strtotime($est['FechaInscripcion'])), 1, 0, 'C', $fill);
            $pdf->Cell(25, 5, $est['Celular'], 1, 1, 'C', $fill);

            $contadorGeneral++;
        }

        $pdf->Output('Estudiantes_Por_Programa_' . date('Ymd_His') . '.pdf', 'I');
    }

    // Programas y fechas: sede, programa y fecha de inicio, con el inicio y final de cada módulo
    public static function GenerarReporteFechasProgramas(array $f)
    {
        $pdf = self::NuevoPdf('Programas y Fechas de Módulos', 'P');
        self::Titulo($pdf, 'PROGRAMAS Y FECHAS DE MÓDULOS', self::TextoFiltros($f)
            . (!empty($f['grado']) ? '  |  Grado: ' . $f['grado'] : '')
            . (!empty($f['gestion']) ? '  |  Gestión: ' . $f['gestion'] : ''));

        $programas = ReportesModelos::ProgramasConFechas($f);
        if (empty($programas)) {
            self::SinDatos($pdf, 'No hay programas con los filtros seleccionados', 'Programas_Fechas');
            return;
        }

        $anchos = [26, 102, 26, 26];
        $cabecera = function () use ($pdf, $anchos) {
            self::CabeceraTabla($pdf, self::Columnas($anchos, ['Módulo', 'Nombre del módulo', 'Fecha de inicio', 'Fecha final']), 7);
        };
        $fechaModulo = function ($fecha) { return $fecha ? self::Fecha($fecha) : 'Por definir'; };

        foreach ($programas as $p) {
            $modulos = $p['ListaModulos'];
            $nombre = mb_strtoupper($p['NombrePrograma'], 'UTF-8') . (!empty($p['Version']) ? ' - ' . $p['Version'] : '');

            // El programa entero en una hoja, si cabe: datos (22) + cabecera (7) + una fila por módulo
            $pdf->SetFont('helvetica', '', 7);
            $alto = 29;
            foreach ($modulos as $m) {
                $alto += max(6, $pdf->getNumLines(mb_strtoupper($m['NombreModulo'], 'UTF-8'), $anchos[1] - 2) * 3.4 + 2);
            }
            $limite = $pdf->getPageHeight() - 25;
            $inicioHoja = $pdf->getMargins()['top'] + 1;
            if ($pdf->GetY() > $inicioHoja && $pdf->GetY() + min($alto, 60) > $limite
                || $pdf->GetY() > $inicioHoja && $pdf->GetY() + $alto > $limite && $alto <= $limite - $inicioHoja) {
                $pdf->AddPage('P');
            }

            $pdf->SetFont('helvetica', 'B', 9.5);
            $pdf->SetFillColor(42, 82, 152);
            $pdf->SetTextColor(255);
            $pdf->Cell(0, 7, $nombre, 0, 1, 'L', true, '', 1);
            $pdf->SetTextColor(51, 51, 51);
            $pdf->SetDrawColor(200, 200, 200);
            $pdf->SetFillColor(238, 242, 249);
            $pdf->SetFont('helvetica', 'B', 8);
            self::FilaTabla($pdf, [
                [90, 'Sede: ' . mb_strtoupper($p['Sede'], 'UTF-8'), 'L'],
                [90, 'Fecha de inicio del programa: ' . $fechaModulo($p['InicioPrograma']), 'L'],
            ], true);
            $pdf->SetFont('helvetica', '', 8);
            self::FilaTabla($pdf, [
                [90, 'Grado: ' . mb_strtoupper($p['GradoAcademico'], 'UTF-8'), 'L'],
                [90, 'Código: ' . ($p['Codigo'] ?: '-'), 'L'],
            ], true);

            if (!$modulos) {
                $pdf->SetFont('helvetica', 'I', 8);
                $pdf->Cell(0, 7, 'Sin módulos registrados', 1, 1, 'C');
            } else {
                $cabecera();
                foreach ($modulos as $m) {
                    self::FilaMultilinea($pdf, $anchos, [
                        $m['CodigoModulo'], mb_strtoupper($m['NombreModulo'], 'UTF-8'),
                        $fechaModulo($m['FechaInicio']), $fechaModulo($m['FechaFinal']),
                    ], ['C', 'L', 'C', 'C'], $cabecera);
                }
            }
            $pdf->Ln(6);
        }

        $pdf->Output('Programas_Fechas_' . date('Ymd_His') . '.pdf', 'I');
    }

    // Reporte 3: Módulos por Programa/Sede, con estado y avance de calificación
    public static function GenerarReporteModulos($programaID = null, $sede = null)
    {
        $pdf = new self();
        $pdf->SetCreator('Sistema Posgrado FCS');
        $pdf->SetTitle('Módulos por Programa');

        $pdf->SetMargins(10, 40, 10);
        $pdf->SetAutoPageBreak(TRUE, 25);
        $pdf->AddPage('L'); // Orientación horizontal

        // Título
        $pdf->SetFont('helvetica', 'B', 14);
        $pdf->SetTextColor(51, 51, 51);
        $pdf->Cell(0, 10, 'REPORTE DE MÓDULOS POR PROGRAMA' . ($sede ? ' - SEDE ' . mb_strtoupper($sede) : ''), 0, 1, 'C');
        $pdf->SetFont('helvetica', '', 10);
        $pdf->Cell(0, 5, 'Estado del módulo, docente asignado y avance de calificación', 0, 1, 'C');
        $pdf->Ln(5);

        // Obtener datos
        $modulos = ReportesModelos::ModulosConMatriculados($programaID, $sede);

        if (empty($modulos)) {
            $pdf->SetFont('helvetica', '', 12);
            $pdf->Cell(0, 10, 'No hay módulos con los filtros seleccionados', 0, 1, 'C');
            $pdf->Output('Reporte_Modulos_' . date('Ymd') . '.pdf', 'I');
            return;
        }

        // Header de tabla
        $pdf->SetFont('helvetica', 'B', 8);
        $pdf->SetFillColor(30, 60, 114);
        $pdf->SetTextColor(255);
        $pdf->SetDrawColor(30, 60, 114);

        $pdf->Cell(22, 8, 'Código', 1, 0, 'C', true);
        $pdf->Cell(58, 8, 'Nombre del Módulo', 1, 0, 'C', true);
        $pdf->Cell(70, 8, 'Programa / Sede', 1, 0, 'C', true);
        $pdf->Cell(38, 8, 'Docente', 1, 0, 'C', true);
        $pdf->Cell(25, 8, 'Estado', 1, 0, 'C', true);
        $pdf->Cell(20, 8, 'Calificados', 1, 0, 'C', true);
        $pdf->Cell(20, 8, 'Aprobados', 1, 0, 'C', true);
        $pdf->Cell(24, 8, 'Reprobados', 1, 1, 'C', true);

        // Datos
        $pdf->SetFont('helvetica', '', 7);
        $pdf->SetTextColor(51, 51, 51);
        $pdf->SetDrawColor(200, 200, 200);

        $totalAprobados = 0;
        $totalReprobados = 0;
        $totalCalificados = 0;
        $fill = false;

        foreach ($modulos as $mod) {
            $pdf->SetFillColor(245, 245, 245);

            $pdf->Cell(22, 6, $mod['CodigoModulo'], 1, 0, 'C', $fill);
            $pdf->Cell(58, 6, mb_strtoupper(mb_substr($mod['NombreModulo'], 0, 36, 'UTF-8'), 'UTF-8'), 1, 0, 'L', $fill);
            $pdf->Cell(70, 6, substr($mod['NombrePrograma'], 0, 30) . ' (' . $mod['Sede'] . ')', 1, 0, 'L', $fill);
            $pdf->Cell(38, 6, $mod['Docente'] ? mb_strtoupper(substr($mod['Docente'], 0, 22)) : 'SIN ASIGNAR', 1, 0, 'L', $fill);
            $pdf->Cell(25, 6, $mod['EstadoModulo'], 1, 0, 'C', $fill);
            $pdf->Cell(20, 6, $mod['TotalCalificados'], 1, 0, 'C', $fill);
            $pdf->Cell(20, 6, $mod['TotalAprobados'], 1, 0, 'C', $fill);
            $pdf->Cell(24, 6, $mod['TotalReprobados'], 1, 1, 'C', $fill);

            $totalCalificados += $mod['TotalCalificados'];
            $totalAprobados += $mod['TotalAprobados'];
            $totalReprobados += $mod['TotalReprobados'];
            $fill = !$fill;
        }

        // Totales
        $pdf->SetFont('helvetica', 'B', 8);
        $pdf->SetFillColor(30, 60, 114);
        $pdf->SetTextColor(255);
        $pdf->Cell(213, 7, 'TOTALES:', 1, 0, 'R', true);
        $pdf->Cell(20, 7, $totalCalificados, 1, 0, 'C', true);
        $pdf->Cell(20, 7, $totalAprobados, 1, 0, 'C', true);
        $pdf->Cell(24, 7, $totalReprobados, 1, 1, 'C', true);

        $pdf->Output('Reporte_Modulos_' . date('Ymd_His') . '.pdf', 'I');
    }

    // Reporte 4: Ejecutivo - KPIs por programa para apoyar decisiones administrativas
    public static function GenerarReporteEjecutivo($sede = null, $programaID = null)
    {
        $pdf = new self();
        $pdf->SetCreator('Sistema Posgrado FCS');
        $pdf->SetTitle('Reporte Ejecutivo');

        $pdf->SetMargins(10, 40, 10);
        $pdf->SetAutoPageBreak(TRUE, 25);
        $pdf->AddPage('L');

        $pdf->SetFont('helvetica', 'B', 14);
        $pdf->SetTextColor(51, 51, 51);
        $pdf->Cell(0, 10, 'REPORTE EJECUTIVO POR PROGRAMA' . ($sede ? ' - SEDE ' . mb_strtoupper($sede) : ' - TODAS LAS SEDES'), 0, 1, 'C');
        $pdf->SetFont('helvetica', '', 10);
        $pdf->Cell(0, 5, 'Matrícula, cobranza, aprobación y avance académico para apoyo a la toma de decisiones', 0, 1, 'C');
        $pdf->Ln(5);

        $programas = ReportesModelos::ReporteEjecutivoPorPrograma($sede, $programaID);

        if (empty($programas)) {
            $pdf->SetFont('helvetica', '', 12);
            $pdf->Cell(0, 10, 'No hay programas con los filtros seleccionados', 0, 1, 'C');
            $pdf->Output('Reporte_Ejecutivo_' . date('Ymd') . '.pdf', 'I');
            return;
        }

        // Header de tabla
        $pdf->SetFont('helvetica', 'B', 7.5);
        $pdf->SetFillColor(30, 60, 114);
        $pdf->SetTextColor(255);
        $pdf->SetDrawColor(30, 60, 114);

        $pdf->Cell(50, 9, 'Programa', 1, 0, 'C', true);
        $pdf->Cell(22, 9, 'Sede', 1, 0, 'C', true);
        $pdf->Cell(24, 9, 'Grado', 1, 0, 'C', true);
        $pdf->Cell(14, 9, 'Matric.', 1, 0, 'C', true);
        $pdf->Cell(28, 9, 'Comprometido (Bs.)', 1, 0, 'C', true);
        $pdf->Cell(28, 9, 'Recaudado (Bs.)', 1, 0, 'C', true);
        $pdf->Cell(16, 9, '% Cobro', 1, 0, 'C', true);
        $pdf->SetFillColorArray(self::COLOR_CLINICA);
        $pdf->Cell(25, 9, 'Clínicas (Bs.)', 1, 0, 'C', true);
        $pdf->SetFillColor(30, 60, 114);
        $pdf->Cell(15, 9, 'Módulos', 1, 0, 'C', true);
        $pdf->Cell(17, 9, 'Validados', 1, 0, 'C', true);
        $pdf->Cell(16, 9, 'Docentes', 1, 0, 'C', true);
        $pdf->Cell(22, 9, '% Aprobación', 1, 1, 'C', true);

        $pdf->SetFont('helvetica', '', 7);
        $pdf->SetTextColor(51, 51, 51);
        $pdf->SetDrawColor(200, 200, 200);
        $fill = false;

        $sumMatriculados = 0;
        $sumComprometido = 0;
        $sumRecaudado = 0;
        $sumRecaudadoActivos = 0;
        $sumClinicas = 0;
        $sumModulos = 0;
        $sumValidados = 0;
        $sumCalificados = 0;
        $sumAprobados = 0;

        foreach ($programas as $prog) {
            // % de cobro: lo recaudado de los que siguen sobre lo comprometido (ambos sin abandonos)
            $pctCobro = $prog['MontoComprometido'] > 0 ? ($prog['RecaudadoActivos'] / $prog['MontoComprometido']) * 100 : 0;
            $pctAprobacion = $prog['TotalCalificados'] > 0 ? ($prog['TotalAprobados'] / $prog['TotalCalificados']) * 100 : 0;

            // Resaltar en rojo claro los programas con baja cobranza o baja aprobación (señal de alerta)
            if ($pctCobro < 50 && $prog['MontoComprometido'] > 0) {
                $pdf->SetFillColor(253, 235, 235);
            } elseif ($pctAprobacion < 60 && $prog['TotalCalificados'] > 0) {
                $pdf->SetFillColor(255, 247, 230);
            } else {
                $pdf->SetFillColor($fill ? 245 : 255, $fill ? 245 : 255, $fill ? 245 : 255);
            }

            $pdf->Cell(50, 6, mb_strtoupper(substr($prog['NombrePrograma'], 0, 26)), 1, 0, 'L', true);
            $pdf->Cell(22, 6, $prog['Sede'], 1, 0, 'C', true);
            $pdf->Cell(24, 6, $prog['GradoAcademico'], 1, 0, 'C', true);
            $pdf->Cell(14, 6, $prog['TotalMatriculados'], 1, 0, 'C', true);
            $pdf->Cell(28, 6, number_format($prog['MontoComprometido'], 2), 1, 0, 'R', true);
            $pdf->Cell(28, 6, number_format($prog['MontoRecaudado'], 2), 1, 0, 'R', true);
            $pdf->Cell(16, 6, number_format($pctCobro, 0) . '%', 1, 0, 'C', true);
            $pdf->Cell(25, 6, self::BsClinica($prog['ClinicaCobrado']), 1, 0, 'R', true);
            $pdf->Cell(15, 6, $prog['TotalModulos'], 1, 0, 'C', true);
            $pdf->Cell(17, 6, $prog['ModulosValidados'], 1, 0, 'C', true);
            $pdf->Cell(16, 6, $prog['TotalDocentes'], 1, 0, 'C', true);
            $pdf->Cell(22, 6, $prog['TotalCalificados'] > 0 ? number_format($pctAprobacion, 0) . '%' : '-', 1, 1, 'C', true);

            $sumMatriculados += $prog['TotalMatriculados'];
            $sumComprometido += $prog['MontoComprometido'];
            $sumRecaudado += $prog['MontoRecaudado'];
            $sumRecaudadoActivos += $prog['RecaudadoActivos'];
            $sumClinicas += $prog['ClinicaCobrado'];
            $sumModulos += $prog['TotalModulos'];
            $sumValidados += $prog['ModulosValidados'];
            $sumCalificados += $prog['TotalCalificados'];
            $sumAprobados += $prog['TotalAprobados'];
            $fill = !$fill;
        }

        // Totales generales
        $pctCobroTotal = $sumComprometido > 0 ? ($sumRecaudadoActivos / $sumComprometido) * 100 : 0;
        $pctAprobTotal = $sumCalificados > 0 ? ($sumAprobados / $sumCalificados) * 100 : 0;

        $pdf->SetFont('helvetica', 'B', 7.5);
        $pdf->SetFillColor(30, 60, 114);
        $pdf->SetTextColor(255);
        $pdf->Cell(96, 7, 'TOTALES / PROMEDIO GENERAL:', 1, 0, 'R', true);
        $pdf->Cell(14, 7, $sumMatriculados, 1, 0, 'C', true);
        $pdf->Cell(28, 7, number_format($sumComprometido, 2), 1, 0, 'R', true);
        $pdf->Cell(28, 7, number_format($sumRecaudado, 2), 1, 0, 'R', true);
        $pdf->Cell(16, 7, number_format($pctCobroTotal, 0) . '%', 1, 0, 'C', true);
        $pdf->SetFillColorArray(self::COLOR_CLINICA);
        $pdf->Cell(25, 7, self::Bs($sumClinicas), 1, 0, 'R', true);
        $pdf->SetFillColor(30, 60, 114);
        $pdf->Cell(15, 7, $sumModulos, 1, 0, 'C', true);
        $pdf->Cell(17, 7, $sumValidados, 1, 0, 'C', true);
        $pdf->Cell(16, 7, '', 1, 0, 'C', true);
        $pdf->Cell(22, 7, $sumCalificados > 0 ? number_format($pctAprobTotal, 0) . '%' : '-', 1, 1, 'C', true);

        // Leyenda
        $pdf->Ln(4);
        $pdf->SetFont('helvetica', '', 7);
        $pdf->SetTextColor(80, 80, 80);
        $pdf->SetFillColor(253, 235, 235);
        $pdf->Cell(5, 5, '', 1, 0, 'C', true);
        $pdf->Cell(90, 5, ' Cobranza por debajo del 50% (revisar seguimiento de pagos)', 0, 0, 'L');
        $pdf->SetFillColor(255, 247, 230);
        $pdf->Cell(5, 5, '', 1, 0, 'C', true);
        $pdf->Cell(90, 5, ' Aprobación por debajo del 60% (revisar apoyo académico)', 0, 1, 'L');
        $pdf->Ln(1);
        $pdf->MultiCell(0, 4, 'Comprometido: matrícula + monto pactado del programa de los estudiantes que siguen (sin abandonos). '
            . 'Recaudado: matrícula + cuotas pagadas, incluido lo que pagaron los que abandonaron. '
            . '% Cobro: lo recaudado de los que siguen sobre lo comprometido. '
            . 'Clínicas: lo pagado por clínicas, aparte; no se suma a lo recaudado ni al % de cobro. Los certificados no se incluyen.', 0, 'L');

        $pdf->Output('Reporte_Ejecutivo_' . date('Ymd_His') . '.pdf', 'I');
    }

    // Reporte 5: Recaudación por cuenta bancaria (cuánto ingresó y cuánto falta cobrar en cada cuenta)
    public static function GenerarReporteRecaudacion($sede = null, $programaID = null, $fechaDesde = null, $fechaHasta = null)
    {
        $pdf = new self();
        $pdf->SetCreator('Sistema Posgrado FCS');
        $pdf->SetTitle('Recaudación por Cuenta');

        $pdf->SetMargins(10, 40, 10);
        $pdf->SetAutoPageBreak(TRUE, 25);
        $pdf->AddPage('L');

        // Texto del periodo: el rango de fechas solo afecta a lo recaudado
        if ($fechaDesde && $fechaHasta) {
            $periodo = 'Del ' . date('d/m/Y', strtotime($fechaDesde)) . ' al ' . date('d/m/Y', strtotime($fechaHasta));
        } elseif ($fechaDesde) {
            $periodo = 'Desde el ' . date('d/m/Y', strtotime($fechaDesde));
        } elseif ($fechaHasta) {
            $periodo = 'Hasta el ' . date('d/m/Y', strtotime($fechaHasta));
        } else {
            $periodo = 'Todo el periodo';
        }

        $pdf->SetFont('helvetica', 'B', 14);
        $pdf->SetTextColor(51, 51, 51);
        $pdf->Cell(0, 10, 'RECAUDACIÓN POR CUENTA BANCARIA' . ($sede ? ' - SEDE ' . mb_strtoupper($sede) : ' - TODAS LAS SEDES'), 0, 1, 'C');
        $pdf->SetFont('helvetica', '', 10);
        $pdf->Cell(0, 5, 'Recaudado: ' . $periodo . '  |  Por cobrar: órdenes pendientes a la fecha', 0, 1, 'C');
        $pdf->Ln(5);

        $cuentas = ReportesModelos::RecaudacionPorCuenta($sede, $programaID, $fechaDesde, $fechaHasta);

        if (empty($cuentas)) {
            $pdf->SetFont('helvetica', '', 12);
            $pdf->Cell(0, 10, 'No hay cuentas ni pagos con los filtros seleccionados', 0, 1, 'C');
            $pdf->Output('Recaudacion_Por_Cuenta_' . date('Ymd') . '.pdf', 'I');
            return;
        }

        // Header de tabla (ancho útil en horizontal: 277 mm)
        $pdf->SetFont('helvetica', 'B', 7.5);
        $pdf->SetFillColor(30, 60, 114);
        $pdf->SetTextColor(255);
        $pdf->SetDrawColor(30, 60, 114);

        $pdf->Cell(62, 9, 'Programa / Sede', 1, 0, 'C', true);
        $pdf->Cell(22, 9, 'Concepto', 1, 0, 'C', true);
        $pdf->Cell(38, 9, 'Banco', 1, 0, 'C', true);
        $pdf->Cell(25, 9, 'Nº Cuenta', 1, 0, 'C', true);
        $pdf->Cell(18, 9, 'Tipo', 1, 0, 'C', true);
        $pdf->Cell(14, 9, 'Pagos', 1, 0, 'C', true);
        $pdf->Cell(28, 9, 'Recaudado (Bs.)', 1, 0, 'C', true);
        $pdf->Cell(28, 9, 'Por cobrar (Bs.)', 1, 0, 'C', true);
        $pdf->Cell(20, 9, 'Pendientes', 1, 0, 'C', true);
        $pdf->Cell(22, 9, 'Último pago', 1, 1, 'C', true);

        $pdf->SetFont('helvetica', '', 7);
        $pdf->SetTextColor(51, 51, 51);
        $pdf->SetDrawColor(200, 200, 200);
        $fill = false;

        $sumPagos = 0;
        $sumRecaudado = 0;
        $sumPorCobrar = 0;
        $sumPendientes = 0;
        // Subtotales por concepto: la clínica se reporta aparte y no se mezcla
        // con lo recaudado por matrícula o cuotas.
        $porConcepto = [];

        foreach ($cuentas as $c) {
            $sinCuenta = $c['CuentaID'] === null;
            $inactiva = !$sinCuenta && (int)$c['EstadoCuenta'] !== 1;

            // Rojo claro: pagos que no tienen a qué cuenta ir (falta configurar la cuenta del programa).
            // Amarillo: cuenta desactivada que igual tiene movimientos.
            if ($sinCuenta) {
                $pdf->SetFillColor(253, 235, 235);
            } elseif ($inactiva) {
                $pdf->SetFillColor(255, 247, 230);
            } else {
                $pdf->SetFillColor($fill ? 245 : 255, $fill ? 245 : 255, $fill ? 245 : 255);
            }

            if ($sinCuenta) {
                $tipo = '-';
            } elseif ($inactiva) {
                $tipo = 'INACTIVA';
            } else {
                $tipo = $c['Principal'] ? 'PRINCIPAL' : 'ALTERNA';
            }

            // stretch = 1: si el nombre no entra, TCPDF lo comprime en vez de desbordar la celda
            $pdf->Cell(62, 6, mb_strtoupper(mb_substr($c['NombrePrograma'], 0, 55)) . ' (' . $c['Sede'] . ')', 1, 0, 'L', true, '', 1);
            $pdf->Cell(22, 6, $c['Concepto'], 1, 0, 'C', true);
            $pdf->Cell(38, 6, $sinCuenta ? 'SIN CUENTA CONFIGURADA' : mb_strtoupper(mb_substr($c['Banco'], 0, 22)), 1, 0, 'L', true);
            $pdf->Cell(25, 6, $sinCuenta ? '-' : $c['NumeroCuenta'], 1, 0, 'C', true);
            $pdf->Cell(18, 6, $tipo, 1, 0, 'C', true);
            $pdf->Cell(14, 6, $c['NumPagos'], 1, 0, 'C', true);
            $pdf->Cell(28, 6, number_format($c['Recaudado'], 2), 1, 0, 'R', true);
            $pdf->Cell(28, 6, number_format($c['PorCobrar'], 2), 1, 0, 'R', true);
            $pdf->Cell(20, 6, $c['NumPendientes'], 1, 0, 'C', true);
            $pdf->Cell(22, 6, $c['UltimoPago'] ? date('d/m/Y', strtotime($c['UltimoPago'])) : '-', 1, 1, 'C', true);

            $sumPagos += $c['NumPagos'];
            $sumRecaudado += $c['Recaudado'];
            $sumPorCobrar += $c['PorCobrar'];
            $sumPendientes += $c['NumPendientes'];

            $concepto = $c['Concepto'];
            if (!isset($porConcepto[$concepto])) {
                $porConcepto[$concepto] = ['pagos' => 0, 'recaudado' => 0, 'porCobrar' => 0, 'pendientes' => 0];
            }
            $porConcepto[$concepto]['pagos'] += $c['NumPagos'];
            $porConcepto[$concepto]['recaudado'] += $c['Recaudado'];
            $porConcepto[$concepto]['porCobrar'] += $c['PorCobrar'];
            $porConcepto[$concepto]['pendientes'] += $c['NumPendientes'];
            $fill = !$fill;
        }

        // Subtotales por concepto (MATRICULA, CUOTAS, CLINICA), en ese orden
        $ordenConceptos = ['MATRICULA' => 1, 'CUOTAS' => 2, 'CLINICA' => 3];
        uksort($porConcepto, function ($a, $b) use ($ordenConceptos) {
            return ($ordenConceptos[$a] ?? 9) <=> ($ordenConceptos[$b] ?? 9);
        });
        $pdf->SetFont('helvetica', 'B', 7);
        $pdf->SetFillColor(234, 239, 247);
        $pdf->SetTextColor(30, 60, 114);
        foreach ($porConcepto as $concepto => $t) {
            $pdf->Cell(165, 6, 'SUBTOTAL ' . $concepto . ':', 1, 0, 'R', true);
            $pdf->Cell(14, 6, $t['pagos'], 1, 0, 'C', true);
            $pdf->Cell(28, 6, number_format($t['recaudado'], 2), 1, 0, 'R', true);
            $pdf->Cell(28, 6, number_format($t['porCobrar'], 2), 1, 0, 'R', true);
            $pdf->Cell(20, 6, $t['pendientes'], 1, 0, 'C', true);
            $pdf->Cell(22, 6, '', 1, 1, 'C', true);
        }

        // Totales generales
        $pdf->SetFont('helvetica', 'B', 7.5);
        $pdf->SetFillColor(30, 60, 114);
        $pdf->SetTextColor(255);
        $pdf->Cell(165, 7, 'TOTALES:', 1, 0, 'R', true);
        $pdf->Cell(14, 7, $sumPagos, 1, 0, 'C', true);
        $pdf->Cell(28, 7, number_format($sumRecaudado, 2), 1, 0, 'R', true);
        $pdf->Cell(28, 7, number_format($sumPorCobrar, 2), 1, 0, 'R', true);
        $pdf->Cell(20, 7, $sumPendientes, 1, 0, 'C', true);
        $pdf->Cell(22, 7, '', 1, 1, 'C', true);

        // Leyenda
        $pdf->Ln(4);
        $pdf->SetFont('helvetica', '', 7);
        $pdf->SetTextColor(80, 80, 80);
        $pdf->SetFillColor(253, 235, 235);
        $pdf->Cell(5, 5, '', 1, 0, 'C', true);
        $pdf->Cell(90, 5, ' Programa sin cuenta configurada para ese concepto', 0, 0, 'L');
        $pdf->SetFillColor(255, 247, 230);
        $pdf->Cell(5, 5, '', 1, 0, 'C', true);
        $pdf->Cell(90, 5, ' Cuenta desactivada que tiene pagos u órdenes', 0, 1, 'L');

        $pdf->Output('Recaudacion_Por_Cuenta_' . date('Ymd_His') . '.pdf', 'I');
    }
    // ---------------------------------------------------------------------
    // Ayudantes de los reportes nuevos (mismo formato que los anteriores)
    // ---------------------------------------------------------------------

    private static function NuevoPdf($titulo, $orientacion = 'P')
    {
        $pdf = new self($orientacion);
        $pdf->SetCreator('Sistema Posgrado FCS');
        $pdf->SetTitle($titulo);
        $pdf->SetMargins($orientacion === 'L' ? 10 : 15, 40, $orientacion === 'L' ? 10 : 15);
        $pdf->SetAutoPageBreak(TRUE, 25);
        $pdf->AddPage($orientacion);
        return $pdf;
    }

    private static function Titulo($pdf, $titulo, $subtitulo = '')
    {
        $pdf->SetFont('helvetica', 'B', 14);
        $pdf->SetTextColor(51, 51, 51);
        $pdf->Cell(0, 9, $titulo, 0, 1, 'C');
        if ($subtitulo !== '') {
            $pdf->SetFont('helvetica', '', 9);
            $pdf->MultiCell(0, 5, $subtitulo, 0, 'C');
        }
        $pdf->Ln(3);
    }

    private static function SinDatos($pdf, $mensaje, $archivo)
    {
        $pdf->SetFont('helvetica', '', 11);
        $pdf->Cell(0, 10, $mensaje, 0, 1, 'C');
        $pdf->Output($archivo . '_' . date('Ymd') . '.pdf', 'I');
    }

    // Clínicas: columna aparte (violeta), nunca sumada a lo de matrícula y cuotas
    const COLOR_CLINICA = [106, 61, 143];
    const NOTA_CLINICA = 'Clínicas (columnas violeta): pagos aparte, no se suman al costo, a lo pagado ni al saldo de matrícula y cuotas.';

    private static function BsClinica($monto)
    {
        return (float)$monto > 0 ? self::Bs($monto) : '-';
    }

    // Fila de encabezado de tabla: [[ancho, texto, alineación, esClinica], ...]
    private static function CabeceraTabla($pdf, array $columnas, $alto = 8)
    {
        $pdf->SetFont('helvetica', 'B', 7.5);
        $pdf->SetFillColor(30, 60, 114);
        $pdf->SetTextColor(255);
        $pdf->SetDrawColor(30, 60, 114);
        foreach ($columnas as $i => $c) {
            $pdf->SetFillColorArray(!empty($c[3]) ? self::COLOR_CLINICA : [30, 60, 114]);
            $pdf->Cell($c[0], $alto, $c[1], 1, $i === count($columnas) - 1 ? 1 : 0, 'C', true, '', 1);
        }
        $pdf->SetFont('helvetica', '', 7);
        $pdf->SetTextColor(51, 51, 51);
        $pdf->SetDrawColor(200, 200, 200);
    }

    // Fila de datos: [[ancho, texto, alineación], ...]; el texto largo se comprime (stretch)
    private static function FilaTabla($pdf, array $columnas, $relleno, $alto = 6)
    {
        foreach ($columnas as $i => $c) {
            $pdf->Cell($c[0], $alto, (string)$c[1], 1, $i === count($columnas) - 1 ? 1 : 0, $c[2] ?? 'L', $relleno, '', 1);
        }
    }

    // Fila de totales (fondo azul; violeta en las clínicas): [[ancho, texto, alineación, esClinica], ...]
    private static function TotalTabla($pdf, array $columnas, $alto = 7)
    {
        $pdf->SetFont('helvetica', 'B', 7.5);
        $pdf->SetTextColor(255);
        foreach ($columnas as $i => $c) {
            $pdf->SetFillColorArray(!empty($c[3]) ? self::COLOR_CLINICA : [30, 60, 114]);
            $pdf->Cell($c[0], $alto, (string)$c[1], 1, $i === count($columnas) - 1 ? 1 : 0, $c[2] ?? 'L', true, '', 1);
        }
        $pdf->SetFont('helvetica', '', 7);
        $pdf->SetTextColor(51, 51, 51);
    }

    private static function Rayado($pdf, $par)
    {
        $pdf->SetFillColor($par ? 245 : 255, $par ? 245 : 255, $par ? 245 : 255);
    }

    private static function Bs($monto)
    {
        return number_format((float)$monto, 2);
    }

    private static function Fecha($fecha)
    {
        return $fecha ? date('d/m/Y', strtotime($fecha)) : '-';
    }

    private static function TextoPeriodo($desde, $hasta)
    {
        if ($desde && $hasta) return 'Del ' . self::Fecha($desde) . ' al ' . self::Fecha($hasta);
        if ($desde) return 'Desde el ' . self::Fecha($desde);
        if ($hasta) return 'Hasta el ' . self::Fecha($hasta);
        return 'Todo el periodo';
    }

    // Sede, programa y cuenta elegidos, para el subtítulo
    private static function TextoFiltros(array $f)
    {
        $partes = [];
        if (!empty($f['sede'])) $partes[] = 'Sede: ' . mb_strtoupper($f['sede']);
        if (!empty($f['programaID'])) {
            foreach (ReportesModelos::ListaProgramas() as $p) {
                if ((int)$p['ProgramaID'] === (int)$f['programaID']) $partes[] = 'Programa: ' . mb_strtoupper($p['NombrePrograma']);
            }
        }
        if (!empty($f['numeroCuenta'])) $partes[] = 'Cuenta N° ' . $f['numeroCuenta'];
        if (!empty($f['concepto'])) $partes[] = 'Concepto: ' . $f['concepto'];
        return $partes ? implode('  |  ', $partes) : 'Todas las sedes y programas';
    }

    private static function CiCompleto($fila)
    {
        return $fila['Ci'] . (!empty($fila['Complemento']) ? '-' . $fila['Complemento'] : '');
    }

    // ---------------------------------------------------------------------
    // ESTUDIANTES
    // ---------------------------------------------------------------------

    // Estado de cuenta de un estudiante: por programa, lo que debe, lo que pagó y lo pendiente
    public static function GenerarReporteEstadoCuenta($ci)
    {
        $pdf = self::NuevoPdf('Estado de Cuenta');
        self::Titulo($pdf, 'ESTADO DE CUENTA DEL ESTUDIANTE');

        $datos = $ci !== '' ? ReportesModelos::EstadoCuentaEstudiante($ci) : null;
        if (!$datos) {
            self::SinDatos($pdf, $ci === '' ? 'Escriba el C.I. del estudiante' : 'No se encontró un estudiante con C.I. ' . $ci, 'Estado_Cuenta');
            return;
        }
        $est = $datos['estudiante'];

        // Datos del estudiante
        $pdf->SetFont('helvetica', 'B', 9);
        $pdf->SetFillColor(234, 239, 247);
        $pdf->Cell(30, 6, 'Estudiante:', 1, 0, 'L', true);
        $pdf->SetFont('helvetica', '', 9);
        $pdf->Cell(150, 6, mb_strtoupper(trim($est['Apaterno'] . ' ' . $est['Amaterno'] . ' ' . $est['Nombre'])), 1, 1, 'L');
        $pdf->SetFont('helvetica', 'B', 9);
        $pdf->Cell(30, 6, 'C.I.:', 1, 0, 'L', true);
        $pdf->SetFont('helvetica', '', 9);
        $pdf->Cell(45, 6, self::CiCompleto($est) . ' ' . $est['Exp'], 1, 0, 'L');
        $pdf->SetFont('helvetica', 'B', 9);
        $pdf->Cell(25, 6, 'Celular:', 1, 0, 'L', true);
        $pdf->SetFont('helvetica', '', 9);
        $pdf->Cell(80, 6, $est['Celular'] ?: '-', 1, 1, 'L');
        $pdf->Ln(4);

        if (empty($datos['programas'])) {
            self::SinDatos($pdf, 'El estudiante no tiene inscripciones', 'Estado_Cuenta');
            return;
        }

        $columnas = [[10, 'Nº'], [30, 'Concepto'], [24, 'Fecha'], [40, 'Voucher / Orden'], [28, 'Monto (Bs.)'], [48, 'Estado']];
        foreach ($datos['programas'] as $prog) {
            if ($pdf->GetY() > 230) $pdf->AddPage();

            $pdf->SetFont('helvetica', 'B', 9);
            $pdf->SetFillColor(42, 82, 152);
            $pdf->SetTextColor(255);
            $pdf->Cell(0, 7, mb_strtoupper($prog['NombrePrograma']) . '  (' . mb_strtoupper($prog['Sede']) . ' - ' . $prog['GradoAcademico'] . ')', 0, 1, 'L', true, '', 1);
            $pdf->SetTextColor(51, 51, 51);
            $pdf->SetFont('helvetica', '', 8);
            $plan = $prog['TipoPlan'] ? $prog['TipoPlan'] . ' en ' . (int)$prog['NumeroCuotasPlan'] . ' cuotas' : 'Sin plan de pagos';
            $pdf->Cell(0, 5, 'Inscripción: ' . self::Fecha($prog['FechaInscripcion']) . '   |   Estado: ' . $prog['EstadoInscripcion'] . '   |   Plan: ' . $plan, 0, 1, 'L');
            $pdf->Ln(1);

            self::CabeceraTabla($pdf, $columnas, 7);
            $n = 1;
            $par = false;
            $fila = function ($concepto, $fecha, $voucher, $monto, $estado) use ($pdf, &$n, &$par) {
                self::Rayado($pdf, $par);
                self::FilaTabla($pdf, [[10, $n++, 'C'], [30, $concepto, 'L'], [24, self::Fecha($fecha), 'C'], [40, $voucher ?: '-', 'C'], [28, self::Bs($monto), 'R'], [48, $estado, 'C']], true);
                $par = !$par;
            };

            // Matrícula
            $fila('MATRÍCULA', $prog['FechaInscripcion'], $prog['nvauchermatricula'],
                (float)$prog['montoPagado'] > 0 ? $prog['montoPagado'] : $prog['costomatricula'],
                (float)$prog['montoPagado'] > 0 ? 'PAGADO' : 'SIN PAGO');

            // Cuotas (pagadas, en revisión, rechazadas...) y órdenes de cuota aún sin pagar
            $pagadoCuotas = 0;
            foreach ($prog['Cuotas'] as $c) {
                if ($c['Estado'] === 'PAGADO') $pagadoCuotas += (float)$c['Monto'];
                $fila('CUOTA ' . ($c['NumeroCuota'] ?: ''), $c['FechaPago'], $c['NumeroVoucher'], $c['Monto'], $c['Estado']);
            }
            foreach ($prog['CuotasPorPagar'] as $o) {
                $fila('CUOTA (orden)', $o['FechaGeneracion'], 'Orden ' . $o['NumeroOrden'], $o['MontoTotal'],
                    $o['Estado'] === 'EXTRAVIADO' ? 'VOUCHER POR VALIDAR' : 'POR PAGAR');
            }

            // Clínicas (aparte del saldo del programa)
            $pagadoClinica = 0;
            foreach ($prog['Clinicas'] as $cl) {
                $pagada = !empty($cl['IdPagoClinica']);
                if ($pagada) $pagadoClinica += (float)$cl['MontoTotal'];
                $fila('CLÍNICA', $pagada ? $cl['FechaPago'] : $cl['FechaGeneracion'], $pagada ? $cl['NumeroVoucher'] : 'Orden ' . $cl['NumeroOrden'],
                    $cl['MontoTotal'], $pagada ? 'PAGADO' : ($cl['Estado'] === 'EXTRAVIADO' ? 'VOUCHER POR VALIDAR' : 'POR PAGAR'));
            }

            // Resumen del programa: el saldo es el costo del plan menos las cuotas pagadas
            $costoPrograma = (float)($prog['MontoTotalPagar'] ?? 0);
            $saldo = max($costoPrograma - $pagadoCuotas, 0);
            $pdf->Ln(1);
            self::TotalTabla($pdf, [[104, 'Costo del programa (sin matrícula):', 'R'], [28, self::Bs($costoPrograma), 'R'], [48, '', 'C']], 6);
            self::TotalTabla($pdf, [[104, 'Cuotas pagadas:', 'R'], [28, self::Bs($pagadoCuotas), 'R'], [48, '', 'C']], 6);
            $pdf->SetFont('helvetica', 'B', 8);
            $pdf->SetFillColor($saldo > 0 ? 253 : 232, $saldo > 0 ? 235 : 245, $saldo > 0 ? 235 : 233);
            $pdf->SetTextColor($saldo > 0 ? 176 : 21, $saldo > 0 ? 42 : 101, $saldo > 0 ? 55 : 52);
            $pdf->Cell(104, 7, 'SALDO PENDIENTE:', 1, 0, 'R', true);
            $pdf->Cell(28, 7, self::Bs($saldo), 1, 0, 'R', true);
            $pdf->Cell(48, 7, $prog['TipoPlan'] ? ($saldo > 0 ? 'CON SALDO' : 'AL DÍA') : 'SIN PLAN', 1, 1, 'C', true);
            $pdf->SetTextColor(51, 51, 51);
            if ($pagadoClinica > 0) {
                $pdf->SetFont('helvetica', 'I', 7);
                $pdf->Cell(0, 5, 'Clínica pagada: Bs. ' . self::Bs($pagadoClinica) . ' (no se suma al saldo del programa)', 0, 1, 'R');
            }
            $pdf->Ln(5);
        }

        $pdf->Output('Estado_Cuenta_' . $est['Ci'] . '_' . date('Ymd_His') . '.pdf', 'I');
    }

    // ---------------------------------------------------------------------
    // PROGRAMAS
    // ---------------------------------------------------------------------

    // Saldos por estudiante de cada programa (para seguimiento de cobranza)
    public static function GenerarReporteSaldos($sede = null, $programaID = null, $soloConSaldo = false)
    {
        $pdf = self::NuevoPdf('Saldos por Estudiante', 'L');
        self::Titulo($pdf, 'SALDOS POR ESTUDIANTE', self::TextoFiltros(['sede' => $sede, 'programaID' => $programaID])
            . ($soloConSaldo ? '  |  Solo estudiantes con saldo pendiente' : '') . '  |  Costo, pagado y saldo: matrícula y cuotas');

        $programas = ReportesModelos::SaldosPorPrograma($sede, $programaID, $soloConSaldo);
        if (empty($programas)) {
            self::SinDatos($pdf, 'No hay estudiantes con los filtros seleccionados', 'Saldos_Estudiantes');
            return;
        }

        // Las columnas de clínica salen solo si algún estudiante del reporte tiene pagos u órdenes de clínica
        $conClinica = false;
        foreach ($programas as $bloque) {
            foreach ($bloque['estudiantes'] as $e) $conClinica = $conClinica || $e['ClinicaCobrado'] > 0 || $e['ClinicaPorCobrar'] > 0;
        }
        $clinica = function ($pagada, $porCobrar, $esTotal = true) use ($conClinica) {
            return $conClinica ? [[22, $pagada, 'R', $esTotal], [22, $porCobrar, 'R', $esTotal]] : [];
        };
        // Nº, estudiante, C.I., celular, plan, cuotas, montos (x3) y estado; suman 277 con o sin clínica
        list($wN, $wE, $wCi, $wCel, $wP, $wC, $wM, $wEst) = $conClinica ? [8, 56, 20, 19, 21, 13, 25, 21] : [8, 72, 24, 22, 24, 17, 28, 26];
        $wTexto = $wN + $wE + $wCi + $wCel + $wP + $wC;
        $columnas = array_merge([[$wN, 'Nº', 'C'], [$wE, 'Estudiante', 'L'], [$wCi, 'C.I.', 'C'], [$wCel, 'Celular', 'C'], [$wP, 'Plan', 'C'], [$wC, 'Cuotas', 'C'],
                     [$wM, 'Costo total (Bs.)', 'R'], [$wM, 'Pagado (Bs.)', 'R'], [$wM, 'Saldo (Bs.)', 'R']],
                     $clinica('Clínica pagada', 'Clín. por cobrar'), [[$wEst, 'Estado', 'C']]);
        $filaTotal = function ($texto, $t) use ($pdf, $wTexto, $wM, $wEst, $clinica) {
            self::TotalTabla($pdf, array_merge([[$wTexto, $texto, 'R'], [$wM, self::Bs($t['costo']), 'R'], [$wM, self::Bs($t['pagado']), 'R'], [$wM, self::Bs($t['saldo']), 'R']],
                $clinica(self::Bs($t['clinica']), self::Bs($t['clinicaCobrar'])), [[$wEst, '', 'C']]));
        };
        $general = ['costo' => 0, 'pagado' => 0, 'saldo' => 0, 'clinica' => 0, 'clinicaCobrar' => 0, 'n' => 0];

        foreach ($programas as $bloque) {
            $prog = $bloque['programa'];
            if ($pdf->GetY() > 160) $pdf->AddPage('L');
            $pdf->SetFont('helvetica', 'B', 9);
            $pdf->SetFillColor(42, 82, 152);
            $pdf->SetTextColor(255);
            $pdf->Cell(0, 7, mb_strtoupper($prog['NombrePrograma']) . '  (' . mb_strtoupper($prog['Sede']) . ' - ' . $prog['GradoAcademico'] . ')', 0, 1, 'L', true, '', 1);
            $pdf->Ln(1);
            self::CabeceraTabla($pdf, $columnas);

            $sub = ['costo' => 0, 'pagado' => 0, 'saldo' => 0, 'clinica' => 0, 'clinicaCobrar' => 0];
            foreach ($bloque['estudiantes'] as $i => $e) {
                $abandono = $e['EstadoInscripcion'] === 'ABANDONO';
                self::Rayado($pdf, $i % 2 === 1);
                $pdf->SetTextColor($abandono ? 150 : 51);
                self::FilaTabla($pdf, array_merge([
                    [$wN, $i + 1, 'C'], [$wE, mb_strtoupper($e['NombreLista']), 'L'], [$wCi, $e['Ci'], 'C'], [$wCel, $e['Celular'] ?: '-', 'C'],
                    [$wP, $e['TipoPlan'] ?: 'SIN PLAN', 'C'], [$wC, (int)$e['CuotasPagadas'] . ((int)$e['NumeroCuotas'] > 0 ? '/' . (int)$e['NumeroCuotas'] : ''), 'C'],
                    [$wM, self::Bs($e['CostoTotal']), 'R'], [$wM, self::Bs($e['TotalPagado']), 'R'], [$wM, self::Bs($e['SaldoPendiente']), 'R'],
                ], $clinica(self::BsClinica($e['ClinicaCobrado']), self::BsClinica($e['ClinicaPorCobrar'])), [
                    [$wEst, $abandono ? 'ABANDONO' : ((float)$e['SaldoPendiente'] > 0 ? 'CON SALDO' : 'AL DÍA'), 'C'],
                ]), true);
                $pdf->SetTextColor(51);
                // Lo pagado por quien abandonó sí entró; su costo y saldo ya no se cuentan
                $sub['pagado'] += $e['TotalPagado'];
                $sub['clinica'] += $e['ClinicaCobrado'];
                $sub['clinicaCobrar'] += $e['ClinicaPorCobrar'];
                if (!$abandono) {
                    $sub['costo'] += $e['CostoTotal'];
                    $sub['saldo'] += $e['SaldoPendiente'];
                }
            }
            $filaTotal('SUBTOTAL (costo y saldo sin abandonos):', $sub);
            $pdf->Ln(5);
            foreach ($sub as $k => $v) $general[$k] += $v;
            $general['n'] += count($bloque['estudiantes']);
        }

        if (count($programas) > 1) {
            $filaTotal('TOTAL GENERAL (' . count($programas) . ' programas):', $general);
        }
        if ($conClinica) {
            $pdf->Ln(2);
            $pdf->SetFont('helvetica', 'I', 7.5);
            $pdf->MultiCell(0, 4, self::NOTA_CLINICA . ' Por cobrar: órdenes de clínica generadas y sin pagar.', 0, 'L');
        }
        $pdf->Output('Saldos_Estudiantes_' . date('Ymd_His') . '.pdf', 'I');
    }

    /**
     * Abandonos: cuánto representaba cada inscripción abandonada (costo pactado), cuánto
     * llegó a pagar y cuánto quedó sin cobrar. Resumen por sede, grado y programa, y
     * detalle por estudiante (módulo desde el que abandonó y motivo).
     * Montos de matrícula y cuotas, igual que Saldos por estudiante; lo pagado por
     * clínicas sale en su propia columna (solo si alguno pagó clínica).
     */
    public static function GenerarReporteAbandonos(array $f)
    {
        $pdf = self::NuevoPdf('Reporte de Abandonos', 'L');
        $subtitulo = self::TextoFiltros($f)
            . (!empty($f['grado']) ? '  |  Grado: ' . $f['grado'] : '')
            . (!empty($f['ci']) ? '  |  C.I.: ' . $f['ci'] : '')
            . '  |  Costo, pagado y sin cobrar: matrícula y cuotas';
        self::Titulo($pdf, 'REPORTE DE ABANDONOS', $subtitulo);

        $filas = MatriculaModelos::ListarAbandonosModelo($f);
        if (empty($filas)) {
            self::SinDatos($pdf, 'No hay abandonos con los filtros seleccionados', 'Reporte_Abandonos');
            return;
        }

        $conClinica = array_sum(array_column($filas, 'ClinicaCobrado')) > 0;
        $clinica = function ($texto, $esTotal = true) use ($conClinica) {
            return $conClinica ? [[24, $texto, 'R', $esTotal]] : [];
        };
        $wPrograma = $conClinica ? 86 : 110; // la columna de clínica (24) sale del nombre del programa
        $wEst = $conClinica ? 50 : 60;       // y, en el detalle, del estudiante y el motivo
        $wMotivo = $conClinica ? 39 : 53;

        // Agrupar por programa (la consulta viene ordenada por sede, grado y programa)
        $programas = [];
        foreach ($filas as $e) {
            $id = $e['ProgramaID'];
            if (!isset($programas[$id])) {
                $programas[$id] = ['datos' => $e, 'estudiantes' => [], 'costo' => 0, 'pagado' => 0, 'saldo' => 0, 'clinica' => 0];
            }
            $programas[$id]['estudiantes'][] = $e;
            $programas[$id]['clinica'] += $e['ClinicaCobrado'];
            $programas[$id]['costo'] += $e['CostoTotal'];
            $programas[$id]['pagado'] += $e['TotalPagado'];
            $programas[$id]['saldo'] += $e['SaldoPendiente'];
        }

        // RESUMEN: programa por programa, con subtotal por grado y por sede
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(0, 7, 'RESUMEN POR SEDE, GRADO Y PROGRAMA', 0, 1, 'L');
        $colRes = array_merge([[30, 'Sede', 'C'], [35, 'Grado', 'C'], [$wPrograma, 'Programa', 'L'], [20, 'Abandonos', 'C'],
                   [27, 'Costo total (Bs.)', 'R'], [27, 'Pagado (Bs.)', 'R'], [28, 'Sin cobrar (Bs.)', 'R']], $clinica('Clínica pagada'));
        self::CabeceraTabla($pdf, $colRes);
        $vacio = ['n' => 0, 'costo' => 0, 'pagado' => 0, 'saldo' => 0, 'clinica' => 0];
        $total = $vacio;
        $porSede = [];
        $porGrado = [];
        $i = 0;
        $filaSubtotal = function ($texto, $t) use ($pdf, $wPrograma, $clinica) {
            $pdf->SetFont('helvetica', 'B', 7);
            $pdf->SetFillColor(230, 236, 246);
            self::FilaTabla($pdf, array_merge([[65 + $wPrograma, $texto, 'R'], [20, $t['n'], 'C'], [27, self::Bs($t['costo']), 'R'],
                                   [27, self::Bs($t['pagado']), 'R'], [28, self::Bs($t['saldo']), 'R']], $clinica(self::BsClinica($t['clinica']))), true);
            $pdf->SetFont('helvetica', '', 7);
        };
        $lista = array_values($programas);
        foreach ($lista as $k => $bloque) {
            $p = $bloque['datos'];
            $n = count($bloque['estudiantes']);
            self::Rayado($pdf, $i++ % 2 === 1);
            self::FilaTabla($pdf, array_merge([[30, mb_strtoupper($p['Sede'] ?? ''), 'C'], [35, $p['GradoAcademico'], 'C'],
                                   [$wPrograma, mb_strtoupper($p['NombrePrograma']) . (!empty($p['Version']) ? ' - ' . $p['Version'] : ''), 'L'], [20, $n, 'C'],
                                   [27, self::Bs($bloque['costo']), 'R'], [27, self::Bs($bloque['pagado']), 'R'], [28, self::Bs($bloque['saldo']), 'R']],
                                   $clinica(self::BsClinica($bloque['clinica']))), true);
            $claveSede = $p['Sede'] ?? '';
            $claveGrado = $claveSede . '|' . $p['GradoAcademico'];
            $porSede[$claveSede] = $porSede[$claveSede] ?? $vacio;
            $porGrado[$claveGrado] = $porGrado[$claveGrado] ?? $vacio;
            foreach (['n' => $n, 'costo' => $bloque['costo'], 'pagado' => $bloque['pagado'], 'saldo' => $bloque['saldo'], 'clinica' => $bloque['clinica']] as $campo => $monto) {
                $porSede[$claveSede][$campo] += $monto;
                $porGrado[$claveGrado][$campo] += $monto;
                $total[$campo] += $monto;
            }

            // Al cambiar de grado o de sede (o al final), su subtotal
            $sig = $lista[$k + 1]['datos'] ?? null;
            $cambiaSede = !$sig || ($sig['Sede'] ?? '') !== $claveSede;
            if ($cambiaSede || $sig['GradoAcademico'] !== $p['GradoAcademico']) {
                $filaSubtotal('Subtotal ' . $p['GradoAcademico'] . ' (' . mb_strtoupper($claveSede) . '):', $porGrado[$claveGrado]);
            }
            if ($cambiaSede) {
                $filaSubtotal('Subtotal sede ' . mb_strtoupper($claveSede) . ':', $porSede[$claveSede]);
            }
        }
        self::TotalTabla($pdf, array_merge([[65 + $wPrograma, 'TOTAL GENERAL:', 'R'], [20, $total['n'], 'C'], [27, self::Bs($total['costo']), 'R'],
                                [27, self::Bs($total['pagado']), 'R'], [28, self::Bs($total['saldo']), 'R']], $clinica(self::Bs($total['clinica']))));
        $pdf->Ln(6);

        // DETALLE POR ESTUDIANTE, programa por programa
        $colDet = array_merge([[8, 'Nº', 'C'], [$wEst, 'Estudiante', 'L'], [20, 'C.I.', 'C'], [19, 'Fecha', 'C'], [22, 'Desde módulo', 'C'],
                   [16, 'Con nota', 'C'], [$wMotivo, 'Motivo', 'L'], [26, 'Costo total (Bs.)', 'R'], [26, 'Pagado (Bs.)', 'R'], [27, 'Sin cobrar (Bs.)', 'R']], $clinica('Clínica pagada'));
        foreach ($programas as $bloque) {
            $p = $bloque['datos'];
            if ($pdf->GetY() > 160) $pdf->AddPage('L');
            $pdf->SetFont('helvetica', 'B', 9);
            $pdf->SetFillColor(42, 82, 152);
            $pdf->SetTextColor(255);
            $pdf->Cell(0, 7, mb_strtoupper($p['NombrePrograma']) . '  (' . mb_strtoupper($p['Sede'] ?? '') . ' - ' . $p['GradoAcademico'] . ')', 0, 1, 'L', true, '', 1);
            $pdf->Ln(1);
            self::CabeceraTabla($pdf, $colDet);
            foreach ($bloque['estudiantes'] as $j => $e) {
                self::Rayado($pdf, $j % 2 === 1);
                self::FilaTabla($pdf, array_merge([
                    [8, $j + 1, 'C'], [$wEst, mb_strtoupper($e['NombreLista']), 'L'], [20, $e['Ci'], 'C'],
                    [19, self::Fecha($e['FechaAbandono']), 'C'], [22, $e['CodigoModuloAbandono'] ?: 'DESDE EL INICIO', 'C'],
                    [16, (int)$e['ModulosConNota'] . '/' . (int)$e['ModulosPrograma'], 'C'], [$wMotivo, $e['MotivoAbandono'] ?: '-', 'L'],
                    [26, self::Bs($e['CostoTotal']), 'R'], [26, self::Bs($e['TotalPagado']), 'R'], [27, self::Bs($e['SaldoPendiente']), 'R'],
                ], $clinica(self::BsClinica($e['ClinicaCobrado']))), true);
            }
            self::TotalTabla($pdf, array_merge([[$conClinica ? 174 : 198, 'SUBTOTAL (' . count($bloque['estudiantes']) . ' abandonos):', 'R'], [26, self::Bs($bloque['costo']), 'R'],
                                    [26, self::Bs($bloque['pagado']), 'R'], [27, self::Bs($bloque['saldo']), 'R']], $clinica(self::Bs($bloque['clinica']))));
            $pdf->Ln(5);
        }

        $pdf->SetFont('helvetica', 'I', 7.5);
        $pdf->MultiCell(0, 4, 'Costo total = matrícula + programa según el plan pactado. Pagado = matrícula + cuotas pagadas. '
            . 'Sin cobrar = lo que faltaba pagar del programa al abandonar. "Con nota" = módulos calificados / módulos del programa.'
            . ($conClinica ? ' ' . self::NOTA_CLINICA : ''), 0, 'L');
        $pdf->Output('Reporte_Abandonos_' . date('Ymd_His') . '.pdf', 'I');
    }

    // Informe de observaciones del estudiante (Matriculados > Observaciones): por programa,
    // con lo anotado, quién y cuándo, y si ya se resolvió (con lo que se hizo)
    public static function GenerarReporteObservaciones(array $f)
    {
        $pdf = self::NuevoPdf('Informe de Observaciones', 'L');
        $estados = ['PENDIENTE' => 'Solo pendientes', 'RESUELTA' => 'Solo resueltas'];
        $subtitulo = self::TextoFiltros($f)
            . (!empty($f['grado']) ? '  |  Grado: ' . $f['grado'] : '')
            . '  |  ' . ($estados[$f['estado'] ?? ''] ?? 'Pendientes y resueltas')
            . '  |  Al ' . date('d/m/Y');
        self::Titulo($pdf, 'INFORME DE OBSERVACIONES DE ESTUDIANTES', $subtitulo);

        if (!ObservacionModelo::TablaExiste()) {
            self::SinDatos($pdf, 'Falta ejecutar la migración 47 (mantenimiento/observacion_inscripcion.sql)', 'Informe_Observaciones');
            return;
        }
        $filas = ObservacionModelo::InformeModelo($f);
        if (empty($filas)) {
            self::SinDatos($pdf, 'No hay observaciones con los filtros seleccionados', 'Informe_Observaciones');
            return;
        }

        // Resumen: por programa, pendientes y resueltas
        $programas = [];
        $porTipo = [];
        foreach ($filas as $o) {
            $id = $o['ProgramaID'];
            if (!isset($programas[$id])) $programas[$id] = ['datos' => $o, 'filas' => [], 'pendientes' => 0, 'resueltas' => 0, 'estudiantes' => []];
            $programas[$id]['filas'][] = $o;
            $programas[$id][$o['Estado'] === 'RESUELTA' ? 'resueltas' : 'pendientes']++;
            $programas[$id]['estudiantes'][$o['idInscripcion']] = true;
            $porTipo[$o['Tipo']] = ($porTipo[$o['Tipo']] ?? 0) + 1;
        }
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(0, 7, 'RESUMEN POR PROGRAMA', 0, 1, 'L');
        $colRes = [[30, 'Sede', 'C'], [35, 'Grado', 'C'], [127, 'Programa', 'L'], [25, 'Estudiantes', 'C'],
                   [20, 'Pendientes', 'C'], [20, 'Resueltas', 'C'], [20, 'Total', 'C']];
        self::CabeceraTabla($pdf, $colRes);
        $t = ['e' => 0, 'p' => 0, 'r' => 0];
        $i = 0;
        foreach ($programas as $b) {
            $p = $b['datos'];
            $ne = count($b['estudiantes']);
            self::Rayado($pdf, $i++ % 2 === 1);
            self::FilaTabla($pdf, [[30, mb_strtoupper($p['Sede'] ?? ''), 'C'], [35, $p['GradoAcademico'], 'C'],
                [127, mb_strtoupper($p['NombrePrograma']) . (!empty($p['Version']) ? ' - ' . $p['Version'] : ''), 'L'], [25, $ne, 'C'],
                [20, $b['pendientes'], 'C'], [20, $b['resueltas'], 'C'], [20, $b['pendientes'] + $b['resueltas'], 'C']], true);
            $t['e'] += $ne; $t['p'] += $b['pendientes']; $t['r'] += $b['resueltas'];
        }
        self::TotalTabla($pdf, [[192, 'TOTAL:', 'R'], [25, $t['e'], 'C'], [20, $t['p'], 'C'], [20, $t['r'], 'C'], [20, $t['p'] + $t['r'], 'C']]);
        $pdf->SetFont('helvetica', '', 7.5);
        $partes = [];
        foreach (ObservacionModelo::TIPOS as $k => $nombre) {
            if (!empty($porTipo[$k])) $partes[] = $nombre . ': ' . $porTipo[$k];
        }
        $pdf->Cell(0, 6, 'Por tipo  —  ' . implode('   ·   ', $partes), 0, 1, 'L');
        $pdf->Ln(4);

        // Detalle por programa: una fila por observación (el texto largo ocupa varias líneas)
        $anchos = [8, 52, 19, 22, 24, 88, 64];
        $titulos = ['Nº', 'Estudiante', 'C.I.', 'Fecha', 'Tipo', 'Observación', 'Estado / solución'];
        $cabecera = function () use ($pdf, $anchos, $titulos) {
            $cols = [];
            foreach ($anchos as $k => $w) $cols[] = [$w, $titulos[$k], 'C'];
            self::CabeceraTabla($pdf, $cols);
        };
        foreach ($programas as $b) {
            $p = $b['datos'];
            if ($pdf->GetY() > 165) $pdf->AddPage('L');
            $pdf->SetFont('helvetica', 'B', 9);
            $pdf->SetFillColor(42, 82, 152);
            $pdf->SetTextColor(255);
            $pdf->Cell(0, 7, mb_strtoupper($p['NombrePrograma']) . (!empty($p['Version']) ? ' - ' . $p['Version'] : '')
                . '  (' . mb_strtoupper($p['Sede'] ?? '') . ' - ' . $p['GradoAcademico'] . ')', 0, 1, 'L', true, '', 1);
            $pdf->Ln(1);
            $cabecera();
            $n = 0;
            $anterior = null;
            foreach ($b['filas'] as $o) {
                $nuevoEstudiante = $o['idInscripcion'] !== $anterior;
                if ($nuevoEstudiante) $n++;
                $anterior = $o['idInscripcion'];
                $resuelta = $o['Estado'] === 'RESUELTA';
                $estado = $resuelta
                    ? 'RESUELTA ' . self::Fecha($o['FechaSolucion']) . (!empty($o['Solucion']) ? ': ' . $o['Solucion'] : '')
                        . (!empty($o['ResponsableSolucion']) ? ' (' . $o['ResponsableSolucion'] . ')' : '')
                    : 'PENDIENTE';
                $celdas = [
                    $nuevoEstudiante ? $n : '',
                    $nuevoEstudiante ? mb_strtoupper($o['NombreLista']) . ($o['EstadoInscripcion'] === 'ABANDONO' ? ' (ABANDONO)' : '') : '',
                    $nuevoEstudiante ? $o['Ci'] . (!empty($o['Complemento']) ? '-' . $o['Complemento'] : '') : '',
                    self::Fecha($o['FechaRegistro']),
                    ObservacionModelo::TIPOS[$o['Tipo']] ?? $o['Tipo'],
                    $o['Detalle'] . (!empty($o['ResponsableRegistro']) ? "\n— " . $o['ResponsableRegistro'] : ''),
                    $estado,
                ];
                // Alto de la fila: el de la celda con más líneas
                $pdf->SetFont('helvetica', '', 7);
                $alto = 6;
                foreach ($celdas as $k => $texto) {
                    $alto = max($alto, $pdf->getNumLines((string) $texto, $anchos[$k] - 2) * 3.4 + 2);
                }
                if ($pdf->GetY() + $alto > $pdf->getPageHeight() - 25) {
                    $pdf->AddPage('L');
                    $cabecera();
                    $pdf->SetFont('helvetica', '', 7);
                }
                $pdf->SetFillColor(255, 255, 255);
                foreach ($celdas as $k => $texto) {
                    $alinear = in_array($k, [0, 2, 3, 4], true) ? 'C' : 'L';
                    if ($k === 6) $pdf->SetTextColor($resuelta ? 22 : 180, $resuelta ? 101 : 83, $resuelta ? 52 : 9);
                    $pdf->MultiCell($anchos[$k], $alto, (string) $texto, 1, $alinear, false, $k === count($celdas) - 1 ? 1 : 0, '', '', true, 0, false, true, $alto, 'M');
                    $pdf->SetTextColor(51, 51, 51);
                }
            }
            $pdf->SetFont('helvetica', 'I', 7.5);
            $pdf->Cell(0, 6, count($b['estudiantes']) . ' estudiante(s) con observaciones: ' . $b['pendientes'] . ' pendiente(s), ' . $b['resueltas'] . ' resuelta(s)', 0, 1, 'R');
            $pdf->Ln(3);
        }
        $pdf->Output('Informe_Observaciones_' . date('Ymd_His') . '.pdf', 'I');
    }

    // =====================================================================
    // REPORTE FINAL DE GESTIÓN DE UN PROGRAMA: datos, indicadores, módulos y docentes,
    // calificaciones, pagos, trabajos de grado y tribunales, certificados y observaciones
    // (ReporteGestionModelo). $secciones: claves que se incluyen.
    // =====================================================================
    // $sexo: 'M' o 'F' deja solo a esos estudiantes en todo el informe; null = todos.
    public static function GenerarReporteGestion($programaID, array $secciones, $sexo = null)
    {
        $pdf = self::NuevoPdf('Reporte Final de Gestión', 'L');
        $d = $programaID ? ReporteGestionModelo::DatosModelo($programaID, $sexo) : null;
        if (!$d) {
            self::Titulo($pdf, 'REPORTE FINAL DE GESTIÓN DEL PROGRAMA');
            self::SinDatos($pdf, 'Seleccione un programa', 'Reporte_Gestion');
            return;
        }
        $p = $d['programa'];
        $modulos = $d['modulos'];
        $estudiantes = $d['estudiantes'];
        $min = $d['notaMinima'];
        $nombreProg = mb_strtoupper($p['NombrePrograma']) . (!empty($p['Version']) ? ' - ' . $p['Version'] : '');
        self::Titulo($pdf, 'REPORTE FINAL DE GESTIÓN DEL PROGRAMA', $nombreProg . ($sexo ? '  ·  SOLO SEXO ' . SexoModelo::Nombre($sexo) : ''));

        // ---- 1. Datos del programa ----
        $fin = !empty($p['FechaInicio']) && !empty($p['DuracionMeses'])
            ? date('d/m/Y', strtotime($p['FechaInicio'] . ' +' . (int) $p['DuracionMeses'] . ' months')) : '-';
        $datos = [
            ['Código', $p['Codigo'] ?: '-', 'Sede', mb_strtoupper($p['Sede'] ?? '-'), 'Grado académico', $p['GradoAcademico'] ?: '-'],
            ['Inicio', self::Fecha($p['FechaInicio'] ?? null), 'Duración', ((int) ($p['DuracionMeses'] ?? 0)) . ' meses (hasta ' . $fin . ')', 'Módulos', count($modulos)],
            ['Costo del programa', 'Bs. ' . self::Bs($p['Costo']), 'Matrícula', 'Bs. ' . self::Bs($p['CostoMatricula'] ?? 0), 'N° de trámite', $p['NumeroTramite'] ?: '-'],
        ];
        $pdf->SetDrawColor(200, 200, 200);
        foreach ($datos as $fila) {
            for ($k = 0; $k < 6; $k += 2) {
                $pdf->SetFont('helvetica', 'B', 8);
                $pdf->SetFillColor(238, 242, 249);
                $pdf->Cell(32, 6.5, $fila[$k], 1, 0, 'L', true);
                $pdf->SetFont('helvetica', '', 8);
                $pdf->Cell(60.3, 6.5, (string) $fila[$k + 1], 1, $k === 4 ? 1 : 0, 'L', false, '', 1);
            }
        }
        $pdf->Ln(4);

        // ---- 2. Indicadores ----
        $activos = count(array_filter($estudiantes, function ($e) { return $e['Estado'] === 'ACTIVO'; }));
        $abandonos = count($estudiantes) - $activos;
        $aprobaron = count(array_filter($estudiantes, function ($e) { return $e['Situacion'] === 'APROBADO'; }));
        $conTesis = count(array_filter($estudiantes, function ($e) { return !empty($e['Tesis']['TituloTrabajo']); }));
        $tesisAprobadas = count(array_filter($estudiantes, function ($e) { return !empty($e['Tesis']['FechaAprobacion']) || !empty($e['Tesis']['CalificacionNumeral']); }));
        $certificados = array_sum(array_map(function ($e) { return count($e['Certificados']); }, $estudiantes));
        $t = ['costo' => 0, 'pagado' => 0, 'saldo' => 0, 'clinica' => 0];
        foreach ($estudiantes as $e) {
            if (!$e['Montos']) continue;
            // Abandonos: su costo no cuenta (no se iba a cobrar), lo que pagaron sí
            if ($e['Estado'] === 'ACTIVO') $t['costo'] += $e['Montos']['CostoTotal'];
            $t['pagado'] += $e['Montos']['TotalPagado'];
            $t['clinica'] += $e['Montos']['ClinicaCobrado'];
            if ($e['Estado'] === 'ACTIVO') $t['saldo'] += $e['Montos']['SaldoPendiente'];
        }
        $obs = $d['observaciones'];
        $obsPend = count(array_filter($obs, function ($o) { return $o['Estado'] === 'PENDIENTE'; }));
        $indicadores = [
            ['Inscritos', count($estudiantes)], ['Activos', $activos], ['Abandonos', $abandonos],
            ['Aprobaron todos los módulos', $aprobaron], ['Con trabajo de grado', $conTesis], ['Trabajos aprobados', $tesisAprobadas],
            ['Costo total (Bs.)', self::Bs($t['costo'])], ['Recaudado (Bs.)', self::Bs($t['pagado'])], ['Saldo por cobrar (Bs.)', self::Bs($t['saldo'])],
            ['Clínica cobrada (Bs.)', self::Bs($t['clinica'])], ['Certificados emitidos', $certificados],
            ['Observaciones', count($obs) ? $obsPend . ' pendiente(s) de ' . count($obs) : '0'],
        ];
        self::Subtitulo($pdf, 'INDICADORES');
        $ancho = 277 / 6;
        foreach (array_chunk($indicadores, 6) as $fila) {
            $y = $pdf->GetY();
            foreach ($fila as $k => $ind) {
                $x = 10 + $k * $ancho;
                $pdf->SetFillColor(248, 250, 252);
                $pdf->Rect($x + 1, $y, $ancho - 2, 14, 'DF');
                $pdf->SetXY($x + 1, $y + 1.5);
                $pdf->SetFont('helvetica', 'B', 11);
                $pdf->SetTextColor(30, 60, 114);
                $pdf->Cell($ancho - 2, 6, (string) $ind[1], 0, 2, 'C', false, '', 1);
                $pdf->SetFont('helvetica', '', 7);
                $pdf->SetTextColor(100, 116, 139);
                $pdf->Cell($ancho - 2, 4, $ind[0], 0, 0, 'C', false, '', 1);
            }
            $pdf->SetTextColor(51, 51, 51);
            $pdf->SetXY(10, $y + 16);
        }
        $pdf->Ln(2);

        // ---- Estudiantes por sexo (con el filtro ya elegido sería una sola fila: no hace falta) ----
        if (!$sexo && in_array('sexo', $secciones, true) && $estudiantes) self::CuadroPorSexo($pdf, $estudiantes);

        // ---- 3. Módulos y docentes ----
        if (in_array('modulos', $secciones, true)) {
            self::Subtitulo($pdf, 'MÓDULOS Y DOCENTES', true);
            if (!$modulos) {
                $pdf->SetFont('helvetica', 'I', 8);
                $pdf->Cell(0, 6, 'El programa no tiene módulos registrados', 0, 1);
            } else {
                // Nombre del módulo y docente en varias líneas (nada se achica)
                $anchos = [10, 22, 85, 55, 20, 20, 17, 16, 16, 16];
                $cab = function () use ($pdf, $anchos) {
                    self::CabeceraTabla($pdf, self::Columnas($anchos, ['Nº', 'Código', 'Módulo', 'Docente', 'Inicio', 'Final', 'Con nota', 'Aprob.', 'Reprob.', 'Promedio']));
                };
                $cab();
                foreach ($modulos as $k => $m) {
                    self::FilaMultilinea($pdf, $anchos, ['M' . ($k + 1), $m['Codigo'], $m['Nombre'], $m['Docente'] ?: 'Sin asignar',
                        self::Fecha($m['FechaInicio']), self::Fecha($m['FechaFinal']), $m['ConNota'] . '/' . $m['Cursan'], $m['Aprobados'], $m['Reprobados'],
                        $m['Promedio'] !== null ? number_format($m['Promedio'], 1) : '-'], ['C', 'C', 'L', 'L', 'C', 'C', 'C', 'C', 'C', 'C'], $cab);
                }
                $pdf->SetFont('helvetica', 'I', 7);
                $pdf->Cell(0, 5, 'Con nota = estudiantes con nota / estudiantes que cursan el módulo.', 0, 1);
            }
            $pdf->Ln(4);
        }

        // ---- 4. Calificaciones (estudiantes × módulos) ----
        if (in_array('notas', $secciones, true) && $modulos && $estudiantes) {
            self::Subtitulo($pdf, 'CALIFICACIONES  (nota mínima de aprobación: ' . $min . ')', true);
            $fijo = 8 + 56 + 20 + 10 + 16 + 16 + 24;
            $wm = min(18, (277 - $fijo) / count($modulos));
            $col = [[8, 'Nº', 'C'], [56, 'Estudiante', 'L'], [20, 'C.I.', 'C'], [10, 'Sexo', 'C']];
            foreach ($modulos as $k => $m) $col[] = [$wm, 'M' . ($k + 1), 'C'];
            $col[] = [16, 'Promedio', 'C'];
            $col[] = [16, 'Aprob.', 'C'];
            $col[] = [24, 'Situación', 'C'];
            $cab = function () use ($pdf, $col) { self::CabeceraTabla($pdf, $col); };
            $cab();
            foreach ($estudiantes as $k => $e) {
                if ($pdf->GetY() > 180) { $pdf->AddPage('L'); $cab(); }
                self::Rayado($pdf, $k % 2 === 1);
                $pdf->Cell(8, 6, $k + 1, 1, 0, 'C', true);
                $pdf->Cell(56, 6, mb_strtoupper($e['NombreLista']), 1, 0, 'L', true, '', 1);
                $pdf->Cell(20, 6, self::CiCompleto($e), 1, 0, 'C', true, '', 1);
                $pdf->Cell(10, 6, $e['Sexo'] ?: '-', 1, 0, 'C', true);
                foreach ($modulos as $m) {
                    $mid = (int) $m['Idmodulo'];
                    $tiene = array_key_exists($mid, $e['Notas']);
                    $noCursa = !$tiene && $e['Estado'] === 'ABANDONO' && (!$e['IdModuloAbandono'] || $mid >= (int) $e['IdModuloAbandono']);
                    if ($tiene && $e['Notas'][$mid] < $min) $pdf->SetTextColor(185, 28, 28);
                    $pdf->Cell($wm, 6, $tiene ? (string) (int) round($e['Notas'][$mid]) : ($noCursa ? 'AB' : '-'), 1, 0, 'C', true);
                    $pdf->SetTextColor(51, 51, 51);
                }
                $pdf->Cell(16, 6, $e['Promedio'] !== null ? number_format($e['Promedio'], 1) : '-', 1, 0, 'C', true);
                $pdf->Cell(16, 6, $e['Aprobados'] . '/' . count($modulos), 1, 0, 'C', true);
                $colores = ['APROBADO' => [22, 101, 52], 'REPROBADO' => [185, 28, 28], 'ABANDONO' => [153, 27, 27], 'EN CURSO' => [100, 116, 139]];
                $pdf->SetTextColor(...$colores[$e['Situacion']]);
                $pdf->SetFont('helvetica', 'B', 7);
                $pdf->Cell(24, 6, $e['Situacion'], 1, 1, 'C', true);
                $pdf->SetFont('helvetica', '', 7);
                $pdf->SetTextColor(51, 51, 51);
            }
            if ($pdf->GetY() > 172) $pdf->AddPage('L');
            $pdf->SetFont('helvetica', 'I', 7);
            $leyenda = [];
            foreach ($modulos as $k => $m) $leyenda[] = 'M' . ($k + 1) . ' = ' . $m['Codigo'] . ' (' . ($m['Docente'] ?: 'sin docente') . ')';
            $pdf->MultiCell(0, 4, implode(';  ', $leyenda) . '.   AB = no cursó (abandonó antes).  "-" = sin nota.  En rojo: nota menor a ' . $min . '.', 0, 'L');
            $pdf->Ln(3);
        }

        // ---- 5. Pagos ----
        if (in_array('pagos', $secciones, true) && $estudiantes) {
            self::Subtitulo($pdf, 'PAGOS POR ESTUDIANTE  (matrícula y programa; la clínica va aparte)', true);
            $col = [[8, 'Nº', 'C'], [62, 'Estudiante', 'L'], [20, 'C.I.', 'C'], [26, 'Plan', 'C'], [22, 'Cuotas pag.', 'C'],
                    [28, 'Costo total', 'R'], [28, 'Pagado', 'R'], [28, 'Saldo', 'R'], [25, 'Clínica pagada', 'R', true], [30, 'Estado', 'C']];
            $cab = function () use ($pdf, $col) { self::CabeceraTabla($pdf, $col); };
            $cab();
            $tot = ['c' => 0, 'p' => 0, 's' => 0, 'cl' => 0];
            foreach ($estudiantes as $k => $e) {
                if ($pdf->GetY() > 180) { $pdf->AddPage('L'); $cab(); }
                $mo = $e['Montos'] ?: ['TipoPlan' => '', 'CuotasPagadas' => 0, 'NumeroCuotas' => 0, 'CostoTotal' => 0, 'TotalPagado' => 0, 'SaldoPendiente' => 0, 'ClinicaCobrado' => 0];
                $saldo = $e['Estado'] === 'ACTIVO' ? (float) $mo['SaldoPendiente'] : 0;
                $estado = $e['Estado'] === 'ABANDONO' ? 'ABANDONO' : ($saldo < 0.01 && $mo['CostoTotal'] > 0 ? 'PAGADO' : 'CON SALDO');
                self::Rayado($pdf, $k % 2 === 1);
                self::FilaTabla($pdf, [[8, $k + 1, 'C'], [62, mb_strtoupper($e['NombreLista']), 'L'], [20, self::CiCompleto($e), 'C'],
                    [26, $mo['TipoPlan'] ?: '-', 'C'], [22, (int) $mo['CuotasPagadas'] . ((int) $mo['NumeroCuotas'] ? '/' . (int) $mo['NumeroCuotas'] : ''), 'C'],
                    [28, self::Bs($mo['CostoTotal']), 'R'], [28, self::Bs($mo['TotalPagado']), 'R'], [28, self::Bs($saldo), 'R'],
                    [25, self::Bs($mo['ClinicaCobrado']), 'R'], [30, $estado, 'C']], true);
                if ($e['Estado'] === 'ACTIVO') $tot['c'] += $mo['CostoTotal'];
                $tot['p'] += $mo['TotalPagado']; $tot['s'] += $saldo; $tot['cl'] += $mo['ClinicaCobrado'];
            }
            self::TotalTabla($pdf, [[138, 'TOTALES (Bs.):', 'R'], [28, self::Bs($tot['c']), 'R'], [28, self::Bs($tot['p']), 'R'],
                [28, self::Bs($tot['s']), 'R'], [25, self::Bs($tot['cl']), 'R', true], [30, '', 'C']]);
            $pdf->SetFont('helvetica', 'I', 7);
            $pdf->Cell(0, 5, 'Pagado = matrícula + cuotas pagadas. De quien abandonó, el total suma lo que pagó pero no su costo ni su saldo.', 0, 1);
            $pdf->Ln(3);
        }

        // ---- 6. Trabajos de grado y tribunales ----
        if (in_array('tesis', $secciones, true) && $estudiantes) {
            self::Subtitulo($pdf, 'TRABAJOS DE GRADO Y TRIBUNALES', true);
            $anchos = [8, 52, 72, 34, 60, 13, 38];
            $cab = function () use ($pdf, $anchos) {
                self::CabeceraTabla($pdf, self::Columnas($anchos, ['Nº', 'Estudiante', 'Título del trabajo', 'Tipo', 'Tribunal', 'Nota', 'Aprobación / defensa']));
            };
            $cab();
            $n = 0;
            foreach ($estudiantes as $e) {
                if ($e['Estado'] === 'ABANDONO' && empty($e['Tesis'])) continue;
                $tg = $e['Tesis'] ?: [];
                $tribunal = !empty($tg['Tribunal']) ? str_replace('|', "\n", $tg['Tribunal']) : '-';
                $def = $e['Defensa'];
                $fechas = (!empty($tg['FechaAprobacion']) ? 'Aprobado: ' . self::Fecha($tg['FechaAprobacion']) : '')
                    . ($def ? (!empty($tg['FechaAprobacion']) ? "\n" : '') . 'Defensa: ' . self::Fecha($def['FechaDefensa'])
                        . (!empty($def['Lugar']) ? ' - ' . $def['Lugar'] : '') : '');
                self::FilaMultilinea($pdf, $anchos, [++$n, mb_strtoupper($e['NombreLista']), $tg['TituloTrabajo'] ?? 'SIN REGISTRAR',
                    $tg['TipoTrabajo'] ?? '-', $tribunal, isset($tg['CalificacionNumeral']) && $tg['CalificacionNumeral'] !== null ? (string) (int) round($tg['CalificacionNumeral']) : '-',
                    $fechas ?: '-'], ['C', 'L', 'L', 'C', 'L', 'C', 'L'], $cab);
            }
            $pdf->Ln(4);
        }

        // ---- 7. Certificados generados ----
        if (in_array('certificados', $secciones, true)) {
            self::Subtitulo($pdf, 'CERTIFICADOS GENERADOS', true);
            $con = array_filter($estudiantes, function ($e) { return $e['Certificados']; });
            if (!$con) {
                $pdf->SetFont('helvetica', 'I', 8);
                $pdf->Cell(0, 6, 'No se emitieron certificados en este programa', 0, 1);
            } else {
                $col = [[8, 'Nº', 'C'], [62, 'Estudiante', 'L'], [20, 'C.I.', 'C'], [80, 'Certificado', 'L'], [24, 'Emitido', 'C'],
                        [35, 'N° de voucher', 'C'], [24, 'Monto (Bs.)', 'R'], [24, 'Estado', 'C']];
                $cab = function () use ($pdf, $col) { self::CabeceraTabla($pdf, $col); };
                $cab();
                $n = 0;
                $i = 0;
                foreach ($con as $e) {
                    $n++;
                    foreach ($e['Certificados'] as $j => $c) {
                        if ($pdf->GetY() > 180) { $pdf->AddPage('L'); $cab(); }
                        self::Rayado($pdf, $i++ % 2 === 1);
                        self::FilaTabla($pdf, [[8, $j ? '' : $n, 'C'], [62, $j ? '' : mb_strtoupper($e['NombreLista']), 'L'], [20, $j ? '' : self::CiCompleto($e), 'C'],
                            [80, $c['Nombre'], 'L'], [24, self::Fecha($c['FechaEmision']), 'C'], [35, $c['NumeroVaucher'] ?: '-', 'C'],
                            [24, self::Bs($c['Monto']), 'R'], [24, $c['Estado'], 'C']], true);
                    }
                }
                $pdf->SetFont('helvetica', 'I', 7);
                $pdf->Cell(0, 5, $certificados . ' certificado(s) para ' . count($con) . ' estudiante(s).', 0, 1, 'R');
            }
            $pdf->Ln(3);
        }

        // ---- 8. Observaciones ----
        if (in_array('observaciones', $secciones, true)) {
            self::Subtitulo($pdf, 'OBSERVACIONES', true);
            if (!$obs) {
                $pdf->SetFont('helvetica', 'I', 8);
                $pdf->Cell(0, 6, ObservacionModelo::TablaExiste() ? 'Sin observaciones registradas' : 'Falta ejecutar la migración 47 (observaciones)', 0, 1);
            } else {
                $anchos = [8, 55, 19, 22, 26, 88, 59];
                $cab = function () use ($pdf, $anchos) {
                    self::CabeceraTabla($pdf, self::Columnas($anchos, ['Nº', 'Estudiante', 'C.I.', 'Fecha', 'Tipo', 'Observación', 'Estado / solución']));
                };
                $cab();
                $n = 0;
                $anterior = null;
                foreach ($obs as $o) {
                    $nuevo = $o['idInscripcion'] !== $anterior;
                    if ($nuevo) $n++;
                    $anterior = $o['idInscripcion'];
                    $resuelta = $o['Estado'] === 'RESUELTA';
                    self::FilaMultilinea($pdf, $anchos, [
                        $nuevo ? $n : '', $nuevo ? mb_strtoupper($o['NombreLista']) : '', $nuevo ? self::CiCompleto($o) : '',
                        self::Fecha($o['FechaRegistro']), ObservacionModelo::TIPOS[$o['Tipo']] ?? $o['Tipo'],
                        $o['Detalle'] . (!empty($o['ResponsableRegistro']) ? "\n— " . $o['ResponsableRegistro'] : ''),
                        $resuelta ? 'RESUELTA ' . self::Fecha($o['FechaSolucion']) . (!empty($o['Solucion']) ? ': ' . $o['Solucion'] : '') : 'PENDIENTE',
                    ], ['C', 'L', 'C', 'C', 'C', 'L', 'L'], $cab);
                }
            }
            $pdf->Ln(3);
        }

        // ---- Firmas ----
        // Firmas: espacio para firmar + nombre (unos 30 mm); si no entra, a la página siguiente
        if ($pdf->GetY() + 30 > $pdf->getPageHeight() - 25) $pdf->AddPage('L');
        $pdf->Ln(18);
        $y = $pdf->GetY();
        // Quien imprime, con su cargo (Usuarios > Editar > Cargo)
        $responsable = PersonalCargoModelo::ResponsableImpresion();
        foreach ([[40, 'Elaborado por', $responsable['nombre'], $responsable['cargo']], [177, 'Vo. Bo.', 'Coordinación de Posgrado', '']] as $f) {
            $pdf->Line($f[0], $y, $f[0] + 80, $y);
            $pdf->SetXY($f[0], $y + 1);
            $pdf->SetFont('helvetica', 'B', 8);
            $pdf->Cell(80, 4, $f[1], 0, 2, 'C');
            $pdf->SetFont('helvetica', '', 7.5);
            $pdf->Cell(80, 4, $f[2], 0, 2, 'C');
            if ($f[3] !== '') {
                $pdf->SetFont('helvetica', 'I', 7);
                $pdf->Cell(80, 4, $f[3], 0, 0, 'C');
            }
        }
        // ---- Anexo: una hoja (o más) por estudiante con todo lo suyo ----
        if (in_array('fichas', $secciones, true)) {
            foreach ($estudiantes as $k => $e) {
                self::FichaEstudiante($pdf, $e, $modulos, $min, $nombreProg, $k + 1, count($estudiantes));
            }
        }

        $pdf->Output('Reporte_Gestion_' . preg_replace('/[^A-Za-z0-9-]/', '', $p['Codigo'] ?: (string) $programaID) . '_' . date('Ymd_His') . '.pdf', 'I');
    }

    // Cuadro comparativo por sexo del Reporte final de gestión. Montos con la misma regla que
    // los indicadores: de quien abandonó se suma lo que pagó, pero no su saldo.
    private static function CuadroPorSexo($pdf, array $estudiantes)
    {
        $grupos = ['M' => 'MASCULINO', 'F' => 'FEMENINO', '' => 'SIN REGISTRAR'];
        $vacia = ['n' => 0, 'activos' => 0, 'abandonos' => 0, 'aprobaron' => 0, 'tesis' => 0, 'suma' => 0.0, 'conProm' => 0, 'pagado' => 0.0, 'saldo' => 0.0];
        $t = ['M' => $vacia, 'F' => $vacia, '' => $vacia, 'total' => $vacia];
        foreach ($estudiantes as $e) {
            $activo = $e['Estado'] === 'ACTIVO';
            foreach ([(string) SexoModelo::Normalizar($e['Sexo']), 'total'] as $g) {
                $t[$g]['n']++;
                $t[$g][$activo ? 'activos' : 'abandonos']++;
                if ($e['Situacion'] === 'APROBADO') $t[$g]['aprobaron']++;
                if (!empty($e['Tesis']['TituloTrabajo'])) $t[$g]['tesis']++;
                if ($e['Promedio'] !== null) { $t[$g]['suma'] += $e['Promedio']; $t[$g]['conProm']++; }
                if ($e['Montos']) {
                    $t[$g]['pagado'] += $e['Montos']['TotalPagado'];
                    if ($activo) $t[$g]['saldo'] += $e['Montos']['SaldoPendiente'];
                }
            }
        }
        $total = count($estudiantes);
        $celdas = function ($texto, array $g) use ($total) {
            return [[47, $texto, 'L'], [22, $g['n'], 'C'], [20, number_format($g['n'] * 100 / $total, 1) . '%', 'C'], [22, $g['activos'], 'C'], [24, $g['abandonos'], 'C'],
                    [34, $g['aprobaron'], 'C'], [32, $g['tesis'], 'C'], [22, $g['conProm'] ? number_format($g['suma'] / $g['conProm'], 1) : '-', 'C'],
                    [27, self::Bs($g['pagado']), 'R'], [27, self::Bs($g['saldo']), 'R']];
        };
        self::Subtitulo($pdf, 'ESTUDIANTES POR SEXO', true);
        self::CabeceraTabla($pdf, [[47, 'Sexo', 'L'], [22, 'Inscritos', 'C'], [20, '%', 'C'], [22, 'Activos', 'C'], [24, 'Abandonos', 'C'],
            [34, 'Aprobaron todo', 'C'], [32, 'Con trab. de grado', 'C'], [22, 'Promedio', 'C'], [27, 'Pagado (Bs.)', 'R'], [27, 'Saldo (Bs.)', 'R']]);
        $par = 0;
        foreach ($grupos as $clave => $texto) {
            if ($clave === '' && !$t['']['n']) continue; // todos tienen el sexo registrado
            self::Rayado($pdf, $par++ % 2 === 1);
            self::FilaTabla($pdf, $celdas($texto, $t[$clave]), true);
        }
        self::TotalTabla($pdf, $celdas('TOTAL', $t['total']));
        $pdf->Ln(4);
    }

    // Detalle de un estudiante en el Reporte final de gestión: datos, notas por módulo con su
    // docente, pagos uno por uno, trabajo de grado y tribunal, certificados y observaciones
    private static function FichaEstudiante($pdf, array $e, array $modulos, $min, $nombreProg, $numero, $total)
    {
        $pdf->AddPage('L');
        self::Subtitulo($pdf, 'DETALLE POR ESTUDIANTE  ·  ' . $numero . ' de ' . $total . '  ·  ' . $nombreProg);
        $pdf->SetFont('helvetica', 'B', 12);
        $pdf->SetTextColor(30, 60, 114);
        $pdf->Cell(0, 7, mb_strtoupper($e['NombreLista']), 0, 1, 'L');
        $pdf->SetTextColor(51, 51, 51);

        $colores = ['APROBADO' => [22, 101, 52], 'REPROBADO' => [185, 28, 28], 'ABANDONO' => [153, 27, 27], 'EN CURSO' => [100, 116, 139]];
        $mo = $e['Montos'];
        $datos = [
            ['C.I.', trim(self::CiCompleto($e) . ' ' . ($e['Exp'] ?? '')), 'Celular', $e['Celular'] ?: '-', 'Correo', $e['Correo'] ?: '-'],
            ['Sexo', SexoModelo::Nombre($e['Sexo']) ?: '-', 'F. nacimiento', self::Fecha($e['FechaNacimiento']), 'Dirección', mb_strtoupper($e['Direccion'] ?: '-')],
            ['Profesión', $e['NombreProfesion'] ?: '-', 'Universidad', $e['NombreUniversidad'] ?: '-', 'Inscripción', self::Fecha($e['FechaInscripcion'])],
            ['Estado', $e['Estado'], 'Plan de pagos', $mo && $mo['TipoPlan'] ? $mo['TipoPlan'] . ((int) $mo['NumeroCuotas'] ? ' en ' . (int) $mo['NumeroCuotas'] . ' cuotas' : '') : 'Sin plan',
             'Situación académica', $e['Situacion'] . ($e['Promedio'] !== null ? '  (promedio ' . number_format($e['Promedio'], 1) . ')' : '')],
        ];
        $pdf->SetDrawColor(200, 200, 200);
        foreach ($datos as $fila) {
            for ($i = 0; $i < 6; $i += 2) {
                $pdf->SetFont('helvetica', 'B', 7.5);
                $pdf->SetFillColor(238, 242, 249);
                $pdf->Cell(28, 6, $fila[$i], 1, 0, 'L', true);
                $pdf->SetFont('helvetica', '', 7.5);
                if ($fila[$i] === 'Situación académica') $pdf->SetTextColor(...$colores[$e['Situacion']]);
                $pdf->Cell(64.3, 6, (string) $fila[$i + 1], 1, $i === 4 ? 1 : 0, 'L', false, '', 1);
                $pdf->SetTextColor(51, 51, 51);
            }
        }
        if ($e['Estado'] === 'ABANDONO') {
            $pdf->SetFont('helvetica', 'B', 7.5);
            $pdf->SetTextColor(153, 27, 27);
            $pdf->MultiCell(0, 5, 'ABANDONÓ' . ($e['ModuloAbandono'] ? ' en ' . $e['ModuloAbandono'] : '') . ($e['FechaAbandono'] ? ' el ' . self::Fecha($e['FechaAbandono']) : '')
                . (!empty($e['MotivoAbandono']) ? '.  Motivo: ' . $e['MotivoAbandono'] : ''), 0, 'L');
            $pdf->SetTextColor(51, 51, 51);
        }

        // Barra de cada parte de la hoja
        $parte = function ($texto, $alto = 20) use ($pdf) {
            $pdf->Ln(2.5);
            if ($pdf->GetY() + $alto > $pdf->getPageHeight() - 25) self::SaltoPagina($pdf);
            $pdf->SetFont('helvetica', 'B', 8.5);
            $pdf->SetFillColor(226, 232, 240);
            $pdf->SetTextColor(30, 60, 114);
            $pdf->Cell(0, 6, $texto, 0, 1, 'L', true);
            $pdf->SetTextColor(51, 51, 51);
            $pdf->Ln(0.5);
        };
        $vacio = function ($texto) use ($pdf) {
            $pdf->SetFont('helvetica', 'I', 7.5);
            $pdf->Cell(0, 5.5, $texto, 0, 1, 'L');
        };

        // Calificaciones por módulo, con su docente
        $parte('CALIFICACIONES POR MÓDULO  (nota mínima ' . $min . ')');
        if (!$modulos) {
            $vacio('El programa no tiene módulos registrados');
        } else {
            $anchos = [10, 20, 122, 56, 34, 12, 23];
            $cab = function () use ($pdf, $anchos) {
                self::CabeceraTabla($pdf, self::Columnas($anchos, ['Nº', 'Código', 'Módulo', 'Docente', 'Fechas', 'Nota', 'Resultado']), 6.5);
            };
            $cab();
            foreach ($modulos as $i => $m) {
                $mid = (int) $m['Idmodulo'];
                $tiene = array_key_exists($mid, $e['Notas']);
                $noCursa = !$tiene && $e['Estado'] === 'ABANDONO' && (!$e['IdModuloAbandono'] || $mid >= (int) $e['IdModuloAbandono']);
                $resultado = $tiene ? ($e['Notas'][$mid] >= $min ? 'APROBADO' : 'REPROBADO') : ($noCursa ? 'NO CURSÓ' : 'SIN NOTA');
                self::FilaMultilinea($pdf, $anchos, ['M' . ($i + 1), $m['Codigo'], $m['Nombre'], $m['Docente'] ?: 'Sin asignar',
                    self::Fecha($m['FechaInicio']) . ' - ' . self::Fecha($m['FechaFinal']),
                    $tiene ? (string) (int) round($e['Notas'][$mid]) : '-', $resultado], ['C', 'C', 'L', 'L', 'C', 'C', 'C'], $cab, 5);
            }
        }

        // Segunda parte en dos columnas: pagos a la izquierda; trabajo de grado, certificados y
        // observaciones a la derecha (así cada estudiante ocupa unas dos hojas)
        $pdf->Ln(2);
        if ($pdf->GetY() > $pdf->getPageHeight() - 25 - 90) $pdf->AddPage('L');
        $margenSup = $pdf->getMargins()['top'];
        $anchoPag = $pdf->getPageWidth();
        $paginaInicio = $pdf->getPage();
        $yInicio = $pdf->GetY();

        // ---- Columna izquierda: pagos uno por uno (mismo armado que el Estado de cuenta) ----
        $pdf->SetMargins(10, $margenSup, $anchoPag - 10 - 138);
        $pdf->SetXY(10, $yInicio);
        $parte('PAGOS');
        $h = $e['Historial'];
        $anchos = [8, 36, 18, 32, 22, 22];
        $cab = function () use ($pdf, $anchos) {
            self::CabeceraTabla($pdf, self::Columnas($anchos, ['Nº', 'Concepto', 'Fecha', 'Voucher / orden', 'Monto (Bs.)', 'Estado']), 6.5);
        };
        $cab();
        $n = 0;
        $fila = function ($concepto, $fecha, $voucher, $monto, $estado) use ($pdf, $anchos, $cab, &$n) {
            self::FilaMultilinea($pdf, $anchos, [++$n, $concepto, self::Fecha($fecha), $voucher ?: '-', self::Bs($monto), $estado], ['C', 'L', 'C', 'C', 'R', 'C'], $cab, 5);
        };
        if ($h) {
            $fila('MATRÍCULA', $h['FechaInscripcion'], $h['nvauchermatricula'], (float) $h['montoPagado'] > 0 ? $h['montoPagado'] : $h['costomatricula'],
                (float) $h['montoPagado'] > 0 ? 'PAGADO' : 'SIN PAGO');
            foreach ($h['Cuotas'] as $c) {
                $fila('CUOTA ' . ($c['NumeroCuota'] ?: ''), $c['FechaPago'], $c['NumeroVoucher'], $c['Monto'], $c['Estado']);
            }
            foreach ($h['CuotasPorPagar'] as $o) {
                $fila('CUOTA (sin pagar)', $o['FechaGeneracion'], 'Orden ' . $o['NumeroOrden'], $o['MontoTotal'],
                    $o['Estado'] === 'EXTRAVIADO' ? 'POR VALIDAR' : 'POR PAGAR');
            }
            foreach ($h['Clinicas'] as $cl) {
                $pagada = !empty($cl['IdPagoClinica']);
                $fila('CLÍNICA', $pagada ? $cl['FechaPago'] : $cl['FechaGeneracion'], $pagada ? $cl['NumeroVoucher'] : 'Orden ' . $cl['NumeroOrden'],
                    $cl['MontoTotal'], $pagada ? 'PAGADO' : ($cl['Estado'] === 'EXTRAVIADO' ? 'POR VALIDAR' : 'POR PAGAR'));
            }
        }
        $mo = $e['Montos'];
        if ($mo) {
            $saldo = $e['Estado'] === 'ACTIVO' ? (float) $mo['SaldoPendiente'] : 0;
            self::TotalTabla($pdf, [[69, 'Costo total: ' . self::Bs($mo['CostoTotal']), 'C'], [69, 'Pagado: ' . self::Bs($mo['TotalPagado']), 'C']], 6);
            self::TotalTabla($pdf, [[69, 'Saldo: ' . self::Bs($saldo) . ($e['Estado'] === 'ABANDONO' ? ' (abandono)' : ''), 'C'],
                [69, 'Clínica: ' . self::Bs($mo['ClinicaCobrado']), 'C']], 6);
            $pdf->SetFont('helvetica', 'I', 6.5);
            $pdf->Cell(0, 4, 'Pagado = matrícula + cuotas. La clínica va aparte.', 0, 1, 'L');
        }
        $paginaIzq = $pdf->getPage();
        $yIzq = $pdf->GetY();

        // ---- Columna derecha ----
        $pdf->setPage($paginaInicio);
        $pdf->SetMargins(152, $margenSup, 10);
        $pdf->SetXY(152, $yInicio);

        $parte('TRABAJO DE GRADO Y TRIBUNAL');
        $tg = $e['Tesis'];
        if (!$tg) {
            $vacio('Sin trabajo de grado registrado');
        } else {
            $def = $e['Defensa'];
            $nota = $tg['CalificacionNumeral'] !== null && $tg['CalificacionNumeral'] !== '' ? (string) (int) round($tg['CalificacionNumeral']) : '-';
            $filas = [
                ['Título', $tg['TituloTrabajo'] ?: '-'],
                ['Tipo', $tg['TipoTrabajo'] ?: '-'],
                ['Tribunal', !empty($tg['Tribunal']) ? str_replace('|', "\n", $tg['Tribunal']) : '-'],
                ['Nota / fechas', 'Nota: ' . $nota . '    Entrega: ' . self::Fecha($tg['FechaEntrega']) . '    Aprobación: ' . self::Fecha($tg['FechaAprobacion'])],
            ];
            if ($def) $filas[] = ['Defensa', self::Fecha($def['FechaDefensa']) . (!empty($def['HoraDefensa']) ? ' ' . substr($def['HoraDefensa'], 0, 5) : '')
                . (!empty($def['Lugar']) ? ' - ' . $def['Lugar'] : '') . (!empty($def['Estado']) ? '  (' . $def['Estado'] . ')' : '')];
            foreach ($filas as $f) {
                self::FilaMultilinea($pdf, [24, 111], $f, ['L', 'L'], function () {}, 5);
            }
        }

        $parte('CERTIFICADOS GENERADOS');
        if (!$e['Certificados']) {
            $vacio('Sin certificados');
        } else {
            $anchos = [7, 46, 17, 26, 18, 21];
            $cab = function () use ($pdf, $anchos) {
                self::CabeceraTabla($pdf, self::Columnas($anchos, ['Nº', 'Certificado', 'Emitido', 'Voucher', 'Monto', 'Estado']), 6.5);
            };
            $cab();
            foreach ($e['Certificados'] as $i => $c) {
                self::FilaMultilinea($pdf, $anchos, [$i + 1, $c['Nombre'], self::Fecha($c['FechaEmision']), $c['NumeroVaucher'] ?: '-', self::Bs($c['Monto']), $c['Estado']],
                    ['C', 'L', 'C', 'C', 'R', 'C'], $cab, 5);
            }
        }

        $parte('OBSERVACIONES');
        if (!$e['Observaciones']) {
            $vacio('Sin observaciones');
        } else {
            $anchos = [16, 20, 59, 40];
            $cab = function () use ($pdf, $anchos) {
                self::CabeceraTabla($pdf, self::Columnas($anchos, ['Fecha', 'Tipo', 'Observación', 'Estado / solución']), 6.5);
            };
            $cab();
            foreach ($e['Observaciones'] as $o) {
                self::FilaMultilinea($pdf, $anchos, [self::Fecha($o['FechaRegistro']), ObservacionModelo::TIPOS[$o['Tipo']] ?? $o['Tipo'],
                    $o['Detalle'] . (!empty($o['ResponsableRegistro']) ? "\n— " . $o['ResponsableRegistro'] : ''),
                    $o['Estado'] === 'RESUELTA' ? 'RESUELTA ' . self::Fecha($o['FechaSolucion']) . (!empty($o['Solucion']) ? ': ' . $o['Solucion'] : '') : 'PENDIENTE'],
                    ['C', 'C', 'L', 'L'], $cab, 5);
            }
        }
        $paginaDer = $pdf->getPage();
        $yDer = $pdf->GetY();

        // Se sigue debajo de la columna más larga, con los márgenes normales
        $pdf->SetMargins(10, $margenSup, 10);
        $paginaFin = max($paginaIzq, $paginaDer);
        $pdf->setPage($paginaFin);
        $yFin = $paginaIzq === $paginaDer ? max($yIzq, $yDer) : ($paginaIzq > $paginaDer ? $yIzq : $yDer);
        $pdf->SetXY(10, $yFin);
    }

    // Salto de página que respeta las dos columnas: si la página siguiente ya existe (la otra
    // columna la creó), se sigue en ella; si no, se agrega una nueva
    private static function SaltoPagina($pdf)
    {
        if ($pdf->getPage() < $pdf->getNumPages()) {
            $x = $pdf->getMargins()['left'];
            $pdf->setPage($pdf->getPage() + 1);
            $pdf->SetXY($x, $pdf->getMargins()['top']);
        } else {
            // AddPage vuelve a los márgenes normales (la cabecera se dibuja con ellos): luego se repone la columna
            $m = $pdf->getMargins();
            $pdf->AddPage($pdf->getPageWidth() > $pdf->getPageHeight() ? 'L' : 'P'); // misma orientación
            $pdf->SetMargins($m['left'], $m['top'], $m['right']);
            $pdf->SetX($m['left']);
        }
    }

    // Título de sección (con salto de página si queda poco espacio)
    private static function Subtitulo($pdf, $texto, $saltoSiHaceFalta = false)
    {
        if ($saltoSiHaceFalta && $pdf->GetY() > 165) $pdf->AddPage('L');
        $pdf->SetFont('helvetica', 'B', 9.5);
        $pdf->SetFillColor(42, 82, 152);
        $pdf->SetTextColor(255);
        $pdf->Cell(0, 7, $texto, 0, 1, 'L', true, '', 1);
        $pdf->SetTextColor(51, 51, 51);
        $pdf->Ln(1);
    }

    private static function Columnas(array $anchos, array $titulos)
    {
        $c = [];
        foreach ($anchos as $k => $w) $c[] = [$w, $titulos[$k], 'C'];
        return $c;
    }

    // Fila con texto largo en varias líneas: todas las celdas toman el alto de la más alta
    private static function FilaMultilinea($pdf, array $anchos, array $celdas, array $alinear, callable $cabecera, $altoMinimo = 6)
    {
        $pdf->SetFont('helvetica', '', 7);
        $alto = $altoMinimo;
        foreach ($celdas as $k => $texto) {
            $alto = max($alto, $pdf->getNumLines((string) $texto, $anchos[$k] - 2) * 3.4 + 2);
        }
        if ($pdf->GetY() + $alto > $pdf->getPageHeight() - 25) {
            self::SaltoPagina($pdf);
            $cabecera();
            $pdf->SetFont('helvetica', '', 7);
        }
        foreach ($celdas as $k => $texto) {
            $pdf->MultiCell($anchos[$k], $alto, (string) $texto, 1, $alinear[$k] ?? 'L', false, $k === count($celdas) - 1 ? 1 : 0, '', '', true, 0, false, true, $alto, 'M');
        }
    }

    // Consolidado de notas de un programa: estudiantes × módulos, promedio y aprobados
    public static function GenerarReporteNotasPrograma($programaID)
    {
        $pdf = self::NuevoPdf('Consolidado de Notas', 'L');
        $datos = $programaID ? ReportesModelos::ConsolidadoNotas($programaID) : ['programa' => null];
        $prog = $datos['programa'];
        if (!$prog) {
            self::Titulo($pdf, 'CONSOLIDADO DE NOTAS');
            self::SinDatos($pdf, 'Seleccione un programa', 'Consolidado_Notas');
            return;
        }
        $notaMinima = ConfiguracionModelo::NotaAprobacion();
        self::Titulo($pdf, 'CONSOLIDADO DE NOTAS', mb_strtoupper($prog['NombrePrograma']) . '  (' . mb_strtoupper($prog['Sede']) . ' - ' . $prog['GradoAcademico'] . ')'
            . '  |  Nota mínima de aprobación: ' . $notaMinima);

        $modulos = $datos['modulos'];
        if (empty($modulos) || empty($datos['estudiantes'])) {
            self::SinDatos($pdf, empty($modulos) ? 'El programa no tiene módulos' : 'El programa no tiene estudiantes activos', 'Consolidado_Notas');
            return;
        }

        // Ancho útil 277 mm: Nº + Estudiante + C.I. fijos; el resto se reparte entre los módulos
        $anchoModulo = min(20, (277 - 8 - 62 - 22 - 18 - 18) / count($modulos));
        $columnas = [[8, 'Nº'], [62, 'Estudiante'], [22, 'C.I.']];
        foreach ($modulos as $i => $m) {
            $columnas[] = [$anchoModulo, 'M' . ($i + 1)];
        }
        $columnas[] = [18, 'Promedio'];
        $columnas[] = [18, 'Aprobados'];
        self::CabeceraTabla($pdf, $columnas);

        foreach ($datos['estudiantes'] as $i => $e) {
            self::Rayado($pdf, $i % 2 === 1);
            $pdf->Cell(8, 6, $i + 1, 1, 0, 'C', true);
            $pdf->Cell(62, 6, mb_strtoupper($e['Estudiante']), 1, 0, 'L', true, '', 1);
            $pdf->Cell(22, 6, self::CiCompleto($e), 1, 0, 'C', true);
            $suma = 0;
            $aprobados = 0;
            foreach ($modulos as $m) {
                $nota = $e['Notas'][$m['Idmodulo']] ?? null;
                if ($nota !== null) {
                    $suma += $nota;
                    if ($nota >= $notaMinima) $aprobados++;
                }
                // Reprobado en rojo
                $pdf->SetTextColor($nota !== null && $nota < $notaMinima ? 200 : 51, $nota !== null && $nota < $notaMinima ? 30 : 51, $nota !== null && $nota < $notaMinima ? 30 : 51);
                $pdf->Cell($anchoModulo, 6, $nota === null ? '-' : rtrim(rtrim(number_format($nota, 2), '0'), '.'), 1, 0, 'C', true);
                $pdf->SetTextColor(51);
            }
            $calificados = count($e['Notas']);
            $pdf->SetFont('helvetica', 'B', 7);
            $pdf->Cell(18, 6, $calificados ? number_format($suma / $calificados, 1) : '-', 1, 0, 'C', true);
            $pdf->Cell(18, 6, $aprobados . '/' . count($modulos), 1, 1, 'C', true);
            $pdf->SetFont('helvetica', '', 7);
        }

        // Leyenda: qué módulo es cada columna
        $pdf->Ln(4);
        $pdf->SetFont('helvetica', 'B', 8);
        $pdf->Cell(0, 5, 'Módulos', 0, 1, 'L');
        $pdf->SetFont('helvetica', '', 7);
        foreach ($modulos as $i => $m) {
            $pdf->Cell(138, 4.5, 'M' . ($i + 1) . ': ' . ($m['CodigoModulo'] ? $m['CodigoModulo'] . ' - ' : '') . mb_strtoupper($m['NombreModulo']), 0, $i % 2 === 1 ? 1 : 0, 'L', false, '', 1);
        }
        $pdf->Ln(6);
        $pdf->SetFont('helvetica', 'I', 7);
        $pdf->Cell(0, 4, '"-" = módulo sin nota registrada. Las notas en rojo están por debajo de la nota mínima. El promedio es de los módulos calificados.', 0, 1, 'L');

        $pdf->Output('Consolidado_Notas_' . date('Ymd_His') . '.pdf', 'I');
    }

    // ---------------------------------------------------------------------
    // PLAN DE PAGOS DEL PROGRAMA (solo lectura: no cambia lo que se cobra)
    // ---------------------------------------------------------------------

    /**
     * Plan de pagos de un programa: primero el calendario general (una cuota por
     * módulo, 2 cuotas y los demás planes que tengan los estudiantes), con montos del
     * costo regular; después cada estudiante con su propio plan y qué cuotas tiene
     * pagadas, vencidas o por vencer.
     * @param string $vence 'inicio' o 'final' del módulo con el que vence cada cuota
     */
    public static function GenerarReportePlanPagos($programaID, $vence = 'inicio')
    {
        $vence = $vence === 'final' ? 'final' : 'inicio';
        $pdf = self::NuevoPdf('Plan de Pagos', 'L');
        $datos = $programaID ? ReportesModelos::PlanPagosPrograma($programaID) : ['programa' => null];
        $prog = $datos['programa'];
        if (!$prog) {
            self::Titulo($pdf, 'PLAN DE PAGOS DEL PROGRAMA');
            self::SinDatos($pdf, 'Seleccione un programa', 'Plan_Pagos');
            return;
        }
        $modulos = $datos['modulos'];
        $estudiantes = $datos['estudiantes'];
        $costo = (float)$prog['Costo'];
        // Si el programa ya tiene su calendario de pagos (página Plan de pagos), vale ese
        $conCalendario = PlanPagosModelo::VencimientoPrograma($programaID);
        if ($conCalendario) $vence = $conCalendario;
        $periodo = $vence === 'periodico' ? PlanPagosModelo::PeriodoPrograma($programaID) : null;
        if ($vence === 'periodico' && !$periodo) $vence = 'inicio';
        $textoVence = PlanPagosModelo::TextoVencimiento($vence, $periodo) . ($conCalendario ? ' (calendario del programa)' : '');

        self::Titulo($pdf, 'PLAN DE PAGOS DEL PROGRAMA',
            mb_strtoupper($prog['NombrePrograma']) . (!empty($prog['Version']) ? ' · ' . $prog['Version'] : '')
            . '  (' . mb_strtoupper($prog['Sede']) . ' - ' . $prog['GradoAcademico'] . ')'
            . (!empty($prog['Codigo']) ? '  |  ' . $prog['Codigo'] : '')
            . '  |  Costo del programa: Bs. ' . self::Bs($costo) . ' (sin matrícula)'
            . '  |  Cada cuota vence ' . $textoVence);

        if (empty($modulos)) {
            self::SinDatos($pdf, 'El programa no tiene módulos registrados: sin módulos no se pueden fechar las cuotas', 'Plan_Pagos');
            return;
        }
        $sinFecha = $periodo ? 0 : count(array_filter($modulos, function ($m) use ($vence) {
            return !PlanPagosModelo::FechaLimiteModulo($m, $vence);
        }));

        // Calendario general: una cuota por módulo y 2 cuotas (los demás planes se ven
        // en la fila de cada estudiante)
        $planes = [count($modulos) => true, 2 => true];
        krsort($planes);

        // 1) CALENDARIO GENERAL
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(0, 7, 'CALENDARIO DE CUOTAS (costo regular, sin descuentos)', 0, 1, 'L');
        foreach (array_keys($planes) as $n) {
            $cuotas = PlanPagosModelo::Calendario($modulos, $n, $costo, 0, $vence, [], $periodo);
            // La tabla entera en una página (título 8 + cabecera 8 + filas + total), si cabe en una
            if ($pdf->GetY() + 27 + 6 * $n > 185 && 27 + 6 * $n < 145) $pdf->AddPage('L');
            $pdf->SetFont('helvetica', 'B', 9);
            $pdf->SetFillColor(42, 82, 152);
            $pdf->SetTextColor(255);
            $titulo = $n === 1 ? 'AL CONTADO (1 pago)' : ($n === count($modulos) ? 'UNA CUOTA POR MÓDULO' : 'EN ' . $n . ' CUOTAS');
            $pdf->Cell(0, 7, $titulo . '  ·  ' . $n . ' cuota' . ($n === 1 ? '' : 's'), 0, 1, 'L', true);
            $pdf->Ln(1);
            $col = [[14, 'Cuota', 'C'], [48, 'Módulo(s) que cubre', 'C'], [105, 'Nombre del módulo con el que vence', 'L'],
                    [24, 'Inicio', 'C'], [24, 'Final', 'C'], [28, 'Vence', 'C'], [34, 'Monto (Bs.)', 'R']];
            self::CabeceraTabla($pdf, $col);
            foreach ($cuotas as $i => $c) {
                $mod = $modulos[$c['desde']];
                self::Rayado($pdf, $i % 2 === 1);
                $pdf->SetFont('helvetica', '', 7);
                self::FilaTabla($pdf, [
                    [14, $c['numero'], 'C'], [48, PlanPagosModelo::TextoModulos($modulos, $c), 'C'], [105, mb_strtoupper($mod['NombreModulo']), 'L'],
                    [24, self::Fecha($mod['FechaInicio']), 'C'], [24, self::Fecha($mod['FechaFinal']), 'C'],
                    [28, $c['vence'] ? self::Fecha($c['vence']) : 'SIN FECHA', 'C'], [34, self::Bs($c['monto']), 'R'],
                ], true);
            }
            self::TotalTabla($pdf, [[243, 'TOTAL:', 'R'], [34, self::Bs($costo), 'R']]);
            $pdf->Ln(4);
        }

        // 2) ESTUDIANTES: su plan y el estado de cada cuota
        $pdf->AddPage('L');
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(0, 7, 'ESTUDIANTES Y SUS CUOTAS (por apellido)', 0, 1, 'L');
        if (empty($estudiantes)) {
            $pdf->SetFont('helvetica', '', 9);
            $pdf->Cell(0, 7, 'El programa no tiene estudiantes inscritos.', 0, 1, 'L');
        } else {
            $hoy = date('Y-m-d');
            $anchoCuotas = 96;
            $col = [[8, 'Nº', 'C'], [60, 'Estudiante', 'L'], [20, 'C.I.', 'C'], [26, 'Plan', 'C'], [$anchoCuotas, 'Cuotas (por número)', 'C'],
                    [22, 'Pagado (Bs.)', 'R'], [22, 'Saldo (Bs.)', 'R'], [23, 'Estado', 'C']];
            self::CabeceraTabla($pdf, $col);
            $atrasados = 0;
            $conPropio = 0;
            $fechasEditadas = PlanPagosModelo::FechasEditadas($programaID);
            $cuotasFijas = PlanPagosModelo::CuotasFijasPrograma($programaID);
            $montosPropios = PlanPagosModelo::MontosPropiosPrograma($programaID);
            foreach ($estudiantes as $i => $e) {
                if ($pdf->GetY() > 180) {
                    $pdf->AddPage('L');
                    self::CabeceraTabla($pdf, $col);
                }
                $abandono = $e['EstadoInscripcion'] === 'ABANDONO';
                $tienePlan = $e['TipoPlan'] !== null;
                $n = max(1, (int)$e['NumeroCuotas']);
                $pagado = (float)$e['CuotasCobrado'];
                // Si en la página Plan de pagos ya se le definió inicio/final, vale eso
                // Excepciones del estudiante: N° de cuotas cambiado (las ya generadas quedan fijas) y fechas propias
                $idInsc = (int)$e['idInscripcion'];
                $fijos = !empty($cuotasFijas[$idInsc]) ? PlanPagosModelo::MontosFijos($idInsc, $cuotasFijas[$idInsc]) : [];
                if ($fijos || !empty($fechasEditadas[$idInsc]) || !empty($montosPropios[$idInsc])) $conPropio++;
                $cuotas = $tienePlan ? PlanPagosModelo::Calendario($modulos, $n, $e['CostoPrograma'], $e['MontoCuota'], $vence, $fijos, $periodo, $montosPropios[$idInsc] ?? []) : [];
                if ($cuotas) $cuotas = PlanPagosModelo::AplicarFechas($cuotas, $fechasEditadas[(int)$e['idInscripcion']] ?? []);

                // Estado de cada cuota: lo pagado cubre las cuotas en orden
                list($cuotas, $vencidas) = PlanPagosModelo::EstadoCuotas($cuotas, $pagado, $hoy);

                if ($abandono) {
                    $estado = 'ABANDONO';
                } elseif (!$tienePlan) {
                    $estado = 'SIN PLAN';
                } elseif ((float)$e['SaldoPendiente'] <= 0.009) {
                    $estado = 'PAGADO';
                } elseif ($vencidas > 0) {
                    $estado = 'ATRASADO (' . $vencidas . ')';
                    $atrasados++;
                } else {
                    $estado = 'AL DÍA';
                }

                $plan = !$tienePlan ? '-' : ($n === 1 ? 'Contado' : $n . ' × ' . self::Bs($cuotas[0]['monto']));
                self::Rayado($pdf, $i % 2 === 1);
                $pdf->SetTextColor($abandono ? 150 : 51);
                $pdf->SetFont('helvetica', '', 7);
                foreach ([[8, $i + 1, 'C'], [60, mb_strtoupper($e['NombreLista']), 'L'], [20, $e['Ci'], 'C'], [26, $plan, 'C']] as $c) {
                    $pdf->Cell($c[0], 7, (string)$c[1], 1, 0, $c[2], true, '', 1);
                }

                // Una casilla por cuota: verde pagada, verde claro parcial, rojo vencida, blanco por vencer
                $x = $pdf->GetX();
                $y = $pdf->GetY();
                $pdf->Cell($anchoCuotas, 7, $cuotas ? '' : 'SIN PLAN DE PAGO', 1, 0, 'C', true);
                if ($cuotas && !$abandono) {
                    $ancho = min(8, ($anchoCuotas - 2) / count($cuotas));
                    $pdf->SetFont('helvetica', 'B', $ancho < 5 ? 5 : 6.5);
                    foreach ($cuotas as $k => $c) {
                        $colores = [
                            'PAGADA' => [[34, 139, 84], 255], 'PARCIAL' => [[187, 230, 200], 51],
                            'PARCIAL_VENCIDA' => [[220, 53, 69], 255], 'PENDIENTE_VENCIDA' => [[220, 53, 69], 255],
                            'PENDIENTE' => [[255, 255, 255], 120],
                        ][$c['estado']];
                        $pdf->SetFillColor($colores[0][0], $colores[0][1], $colores[0][2]);
                        $pdf->SetTextColor($colores[1]);
                        $pdf->SetXY($x + 1 + $k * $ancho, $y + 1.2);
                        $pdf->Cell($ancho - 0.6, 4.6, $c['numero'], 1, 0, 'C', true);
                    }
                    $pdf->SetFont('helvetica', '', 7);
                } elseif ($cuotas && $abandono) {
                    $pdf->SetXY($x, $y);
                    $pdf->Cell($anchoCuotas, 7, 'Abandonó: sus cuotas restantes no se cobran', 0, 0, 'C');
                }
                $pdf->SetXY($x + $anchoCuotas, $y);
                self::Rayado($pdf, $i % 2 === 1);
                $pdf->SetTextColor($abandono ? 150 : 51);
                $pdf->Cell(22, 7, self::Bs($pagado), 1, 0, 'R', true);
                $pdf->Cell(22, 7, $abandono ? '-' : self::Bs($e['SaldoPendiente']), 1, 0, 'R', true);
                if (strpos($estado, 'ATRASADO') === 0) $pdf->SetTextColor(200, 30, 30);
                elseif ($estado === 'PAGADO' || $estado === 'AL DÍA') $pdf->SetTextColor(34, 120, 70);
                $pdf->SetFont('helvetica', 'B', 7);
                $pdf->Cell(23, 7, $estado, 1, 1, 'C', true, '', 1);
                $pdf->SetFont('helvetica', '', 7);
                $pdf->SetTextColor(51);
            }

            // Leyenda
            $pdf->Ln(3);
            $pdf->SetFont('helvetica', '', 7);
            foreach ([[[34, 139, 84], 'Pagada'], [[187, 230, 200], 'Pagada en parte'], [[220, 53, 69], 'Vencida sin pagar'], [[255, 255, 255], 'Por vencer']] as $l) {
                $pdf->SetFillColor($l[0][0], $l[0][1], $l[0][2]);
                $pdf->Cell(5, 4, '', 1, 0, 'C', true);
                $pdf->Cell(32, 4, ' ' . $l[1], 0, 0, 'L');
            }
            $pdf->Cell(0, 4, 'Estudiantes atrasados: ' . $atrasados, 0, 1, 'R');
            if ($conPropio) {
                $pdf->SetFont('helvetica', 'I', 7);
                $pdf->Cell(0, 4, $conPropio . ' estudiante(s) tienen excepciones definidas en la página Plan de pagos (fechas propias o N° de cuotas cambiado): sus cuotas siguen lo definido para cada uno.', 0, 1, 'L');
            }
        }

        $pdf->Ln(3);
        $pdf->SetFont('helvetica', 'I', 7);
        $pdf->MultiCell(0, 4, 'Las cuotas se reparten sobre los módulos en bloques seguidos (con 2 cuotas: la primera mitad de los módulos y la segunda) '
            . 'y cada una vence ' . $textoVence . '. El calendario general usa el costo regular; cada estudiante, '
            . 'el monto de su plan (con descuento si lo tiene) y la última cuota lleva lo que falta. Lo pagado cubre las cuotas en orden. '
            . 'Montos de cuotas del programa: sin matrícula ni clínica.'
            . ($sinFecha ? ' Atención: ' . $sinFecha . ' módulo(s) no tienen fecha ' . ($vence === 'final' ? 'final' : 'de inicio') . ' ni fecha límite fijada; sus cuotas salen "SIN FECHA" y no se marcan como vencidas.' : ''), 0, 'L');

        $pdf->Output('Plan_Pagos_' . date('Ymd_His') . '.pdf', 'I');
    }

    // ---------------------------------------------------------------------
    // CUENTAS
    // ---------------------------------------------------------------------

    // Resumen en vivo de la pantalla "Por cuenta": los mismos pagos que saldrán en el PDF
    public static function ResumenPagos(array $f)
    {
        $res = ['pagos' => 0, 'total' => 0, 'conceptos' => []];
        foreach (ReportesModelos::MovimientosPagados($f) as $m) {
            $res['pagos']++;
            $res['total'] += (float)$m['Monto'];
            $c = $m['Concepto'];
            $res['conceptos'][$c] = $res['conceptos'][$c] ?? ['pagos' => 0, 'monto' => 0];
            $res['conceptos'][$c]['pagos']++;
            $res['conceptos'][$c]['monto'] += (float)$m['Monto'];
        }
        $res['conceptos'] = (object)$res['conceptos'];
        return $res;
    }

    // Cada pago recibido, con su estudiante, voucher y cuenta
    public static function GenerarReporteMovimientos(array $f)
    {
        $pdf = self::NuevoPdf('Movimientos por Cuenta', 'L');
        self::Titulo($pdf, 'MOVIMIENTOS POR CUENTA', self::TextoFiltros($f) . '  |  ' . self::TextoPeriodo($f['desde'] ?? null, $f['hasta'] ?? null));

        $movimientos = ReportesModelos::MovimientosPagados($f);
        if (empty($movimientos)) {
            self::SinDatos($pdf, 'No hay pagos con los filtros seleccionados', 'Movimientos_Cuenta');
            return;
        }

        $columnas = [[8, 'Nº'], [18, 'Fecha'], [21, 'Concepto'], [60, 'Estudiante'], [20, 'C.I.'], [58, 'Programa'], [38, 'Cuenta'], [28, 'Voucher'], [26, 'Monto (Bs.)']];
        self::CabeceraTabla($pdf, $columnas);
        $porConcepto = [];
        $total = 0;
        foreach ($movimientos as $i => $m) {
            self::Rayado($pdf, $i % 2 === 1);
            $concepto = $m['Concepto'] === 'CUOTAS' ? 'CUOTA' . ($m['NumeroCuota'] ? ' ' . $m['NumeroCuota'] : '') : $m['Concepto'];
            self::FilaTabla($pdf, [
                [8, $i + 1, 'C'], [18, self::Fecha($m['Fecha']), 'C'], [21, $concepto, 'C'], [60, mb_strtoupper($m['Estudiante']), 'L'],
                [20, self::CiCompleto($m), 'C'], [58, mb_strtoupper($m['NombrePrograma']) . ' (' . $m['Sede'] . ')', 'L'],
                [38, $m['NumeroCuenta'] ? $m['Banco'] . ' ' . $m['NumeroCuenta'] : 'SIN CUENTA', 'L'], [28, $m['Voucher'] ?: '-', 'C'], [26, self::Bs($m['Monto']), 'R'],
            ], true);
            $porConcepto[$m['Concepto']] = ($porConcepto[$m['Concepto']] ?? ['n' => 0, 'monto' => 0]);
            $porConcepto[$m['Concepto']]['n']++;
            $porConcepto[$m['Concepto']]['monto'] += $m['Monto'];
            $total += $m['Monto'];
        }

        $pdf->SetFont('helvetica', 'B', 7);
        $pdf->SetFillColor(234, 239, 247);
        $pdf->SetTextColor(30, 60, 114);
        foreach (['MATRICULA', 'CUOTAS', 'CLINICA'] as $concepto) {
            if (!isset($porConcepto[$concepto])) continue;
            $pdf->Cell(251, 6, 'SUBTOTAL ' . $concepto . ' (' . $porConcepto[$concepto]['n'] . ' pagos):', 1, 0, 'R', true);
            $pdf->Cell(26, 6, self::Bs($porConcepto[$concepto]['monto']), 1, 1, 'R', true);
        }
        self::TotalTabla($pdf, [[251, 'TOTAL RECAUDADO (' . count($movimientos) . ' pagos):', 'R'], [26, self::Bs($total), 'R']]);

        $pdf->Output('Movimientos_Cuenta_' . date('Ymd_His') . '.pdf', 'I');
    }

    // Cuentas de cada programa: resumen por cuenta y, debajo, los pagos que entraron a cada una
    public static function GenerarReporteCuentasPrograma($sede = null, $programaID = null, $fechaDesde = null, $fechaHasta = null)
    {
        $pdf = self::NuevoPdf('Cuentas del Programa', 'L');
        self::Titulo($pdf, 'CUENTAS DEL PROGRAMA', self::TextoFiltros(['sede' => $sede, 'programaID' => $programaID])
            . '  |  Recaudado: ' . self::TextoPeriodo($fechaDesde, $fechaHasta) . '  |  Por cobrar: órdenes pendientes a la fecha');

        // Resumen (con lo por cobrar) y detalle de pagos, agrupados por programa
        $resumen = [];
        foreach (ReportesModelos::RecaudacionPorCuenta($sede, $programaID, $fechaDesde, $fechaHasta) as $c) {
            $resumen[$c['ProgramaID']][] = $c;
        }
        $pagos = [];
        foreach (ReportesModelos::MovimientosPagados(['sede' => $sede, 'programaID' => $programaID, 'desde' => $fechaDesde, 'hasta' => $fechaHasta]) as $m) {
            $pagos[$m['ProgramaID']][$m['NumeroCuenta'] ?? ''][] = $m;
        }

        $programas = array_filter(ReportesModelos::ListaProgramas($sede), function ($p) use ($programaID, $resumen) {
            return (!$programaID || (int)$p['ProgramaID'] === (int)$programaID) && isset($resumen[$p['ProgramaID']]);
        });
        if (empty($programas)) {
            self::SinDatos($pdf, 'No hay cuentas ni pagos con los filtros seleccionados', 'Cuentas_Programa');
            return;
        }

        $primero = true;
        foreach ($programas as $prog) {
            if (!$primero) $pdf->AddPage('L');
            $primero = false;

            $pdf->SetFont('helvetica', 'B', 10);
            $pdf->SetFillColor(42, 82, 152);
            $pdf->SetTextColor(255);
            $pdf->Cell(0, 8, mb_strtoupper($prog['NombrePrograma']) . '  (' . mb_strtoupper($prog['Sede']) . ' - ' . $prog['GradoAcademico'] . ')', 0, 1, 'L', true, '', 1);
            $pdf->Ln(2);

            // Resumen: una fila por cuenta, de matrícula a clínica según para qué está configurada
            // (una cuenta puede recibir pagos de otro concepto si se eligió en la orden)
            $orden = ['MATRICULA' => 1, 'CUOTAS' => 2, 'CLINICA' => 3];
            $cuentas = $resumen[$prog['ProgramaID']];
            foreach ($cuentas as &$c) {
                $c['CuentaDe'] = $c['TipoCuenta'] ?? $c['Concepto'];
            }
            unset($c);
            usort($cuentas, function ($a, $b) use ($orden) {
                return [$orden[$a['CuentaDe']] ?? 9, -(int)$a['Principal'], -(float)$a['Recaudado']] <=> [$orden[$b['CuentaDe']] ?? 9, -(int)$b['Principal'], -(float)$b['Recaudado']];
            });
            self::CabeceraTabla($pdf, [[26, 'Cuenta de'], [64, 'Banco'], [35, 'Nº Cuenta'], [28, 'Tipo'], [18, 'Pagos'], [36, 'Recaudado (Bs.)'], [36, 'Por cobrar (Bs.)'], [34, 'Último pago']]);
            $suma = ['n' => 0, 'rec' => 0, 'cob' => 0];
            foreach ($cuentas as $i => $c) {
                $sinCuenta = $c['CuentaID'] === null;
                $tipo = $sinCuenta ? '-' : ((int)$c['EstadoCuenta'] !== 1 ? 'INACTIVA' : ($c['Principal'] ? 'PRINCIPAL' : 'ALTERNA'));
                if ($sinCuenta) {
                    $pdf->SetFillColor(253, 235, 235);
                } else {
                    self::Rayado($pdf, $i % 2 === 1);
                }
                self::FilaTabla($pdf, [
                    [26, $c['CuentaDe'], 'C'], [64, $sinCuenta ? 'SIN CUENTA CONFIGURADA' : mb_strtoupper($c['Banco']), 'L'], [35, $sinCuenta ? '-' : $c['NumeroCuenta'], 'C'],
                    [28, $tipo, 'C'], [18, $c['NumPagos'], 'C'], [36, self::Bs($c['Recaudado']), 'R'], [36, self::Bs($c['PorCobrar']), 'R'], [34, self::Fecha($c['UltimoPago']), 'C'],
                ], true);
                $suma['n'] += $c['NumPagos'];
                $suma['rec'] += $c['Recaudado'];
                $suma['cob'] += $c['PorCobrar'];
            }
            self::TotalTabla($pdf, [[153, 'TOTAL DEL PROGRAMA:', 'R'], [18, $suma['n'], 'C'], [36, self::Bs($suma['rec']), 'R'], [36, self::Bs($suma['cob']), 'R'], [34, '', 'C']]);
            $pdf->Ln(5);

            // Detalle: los pagos de cada cuenta, en el mismo orden que el resumen
            $pagosPrograma = $pagos[$prog['ProgramaID']] ?? [];
            $ordenCuentas = array_flip(array_map(function ($c) { return (string)($c['NumeroCuenta'] ?? ''); }, $cuentas));
            uksort($pagosPrograma, function ($a, $b) use ($ordenCuentas) {
                return ($ordenCuentas[(string)$a] ?? 99) <=> ($ordenCuentas[(string)$b] ?? 99);
            });
            foreach ($pagosPrograma as $numeroCuenta => $lista) {
                if ($pdf->GetY() > 165) $pdf->AddPage('L');
                $pdf->SetFont('helvetica', 'B', 8.5);
                $pdf->SetFillColor(234, 239, 247);
                $pdf->SetTextColor(30, 60, 114);
                $tipos = implode(', ', array_unique(array_column($lista, 'TipoCuenta')));
                $pdf->Cell(0, 7, $numeroCuenta === '' ? 'PAGOS SIN CUENTA CONFIGURADA' : 'CUENTA Nº ' . $numeroCuenta . ' - ' . mb_strtoupper($lista[0]['Banco']) . ($tipos ? '  (' . $tipos . ')' : ''), 0, 1, 'L', true);
                $pdf->Ln(1);
                self::CabeceraTabla($pdf, [[8, 'Nº'], [20, 'Fecha'], [24, 'Concepto'], [110, 'Estudiante'], [26, 'C.I.'], [50, 'Voucher'], [39, 'Monto (Bs.)']], 7);
                $total = 0;
                foreach ($lista as $i => $m) {
                    self::Rayado($pdf, $i % 2 === 1);
                    $concepto = $m['Concepto'] === 'CUOTAS' ? 'CUOTA' . ($m['NumeroCuota'] ? ' ' . $m['NumeroCuota'] : '') : $m['Concepto'];
                    self::FilaTabla($pdf, [[8, $i + 1, 'C'], [20, self::Fecha($m['Fecha']), 'C'], [24, $concepto, 'C'], [110, mb_strtoupper($m['Estudiante']), 'L'],
                        [26, self::CiCompleto($m), 'C'], [50, $m['Voucher'] ?: '-', 'C'], [39, self::Bs($m['Monto']), 'R']], true);
                    $total += $m['Monto'];
                }
                self::TotalTabla($pdf, [[238, 'SUBTOTAL CUENTA (' . count($lista) . ' pagos):', 'R'], [39, self::Bs($total), 'R']], 6);
                $pdf->Ln(4);
            }
        }

        $pdf->Output('Cuentas_Programa_' . date('Ymd_His') . '.pdf', 'I');
    }

    // Lo recaudado mes a mes, separado por concepto
    public static function GenerarReporteIngresosMes(array $f)
    {
        $pdf = self::NuevoPdf('Ingresos por Mes');
        self::Titulo($pdf, 'INGRESOS POR MES', self::TextoFiltros($f) . '  |  ' . self::TextoPeriodo($f['desde'] ?? null, $f['hasta'] ?? null));

        $movimientos = ReportesModelos::MovimientosPagados($f);
        if (empty($movimientos)) {
            self::SinDatos($pdf, 'No hay pagos con los filtros seleccionados', 'Ingresos_Mes');
            return;
        }

        $meses = [];
        foreach ($movimientos as $m) {
            $mes = substr($m['Fecha'], 0, 7);
            $meses[$mes] = $meses[$mes] ?? ['MATRICULA' => 0, 'CUOTAS' => 0, 'CLINICA' => 0, 'n' => 0];
            $meses[$mes][$m['Concepto']] += $m['Monto'];
            $meses[$mes]['n']++;
        }
        ksort($meses);

        $nombres = ['01' => 'Enero', '02' => 'Febrero', '03' => 'Marzo', '04' => 'Abril', '05' => 'Mayo', '06' => 'Junio',
                    '07' => 'Julio', '08' => 'Agosto', '09' => 'Septiembre', '10' => 'Octubre', '11' => 'Noviembre', '12' => 'Diciembre'];
        $columnas = [[40, 'Mes'], [30, 'Matrícula (Bs.)'], [30, 'Cuotas (Bs.)'], [30, 'Clínica (Bs.)'], [32, 'Total (Bs.)'], [18, 'Pagos']];
        self::CabeceraTabla($pdf, $columnas);
        $suma = ['MATRICULA' => 0, 'CUOTAS' => 0, 'CLINICA' => 0, 'n' => 0];
        $i = 0;
        foreach ($meses as $mes => $t) {
            self::Rayado($pdf, $i++ % 2 === 1);
            $totalMes = $t['MATRICULA'] + $t['CUOTAS'] + $t['CLINICA'];
            self::FilaTabla($pdf, [
                [40, $nombres[substr($mes, 5, 2)] . ' ' . substr($mes, 0, 4), 'L'], [30, self::Bs($t['MATRICULA']), 'R'], [30, self::Bs($t['CUOTAS']), 'R'],
                [30, self::Bs($t['CLINICA']), 'R'], [32, self::Bs($totalMes), 'R'], [18, $t['n'], 'C'],
            ], true);
            foreach ($suma as $k => $v) $suma[$k] += $t[$k];
        }
        self::TotalTabla($pdf, [[40, 'TOTAL', 'L'], [30, self::Bs($suma['MATRICULA']), 'R'], [30, self::Bs($suma['CUOTAS']), 'R'], [30, self::Bs($suma['CLINICA']), 'R'],
            [32, self::Bs($suma['MATRICULA'] + $suma['CUOTAS'] + $suma['CLINICA']), 'R'], [18, $suma['n'], 'C']]);

        if (count($meses) > 1) {
            $pdf->Ln(3);
            $pdf->SetFont('helvetica', 'I', 8);
            $pdf->Cell(0, 5, 'Promedio mensual: Bs. ' . self::Bs(($suma['MATRICULA'] + $suma['CUOTAS'] + $suma['CLINICA']) / count($meses)) . ' (' . count($meses) . ' meses con pagos)', 0, 1, 'R');
        }

        $pdf->Output('Ingresos_Mes_' . date('Ymd_His') . '.pdf', 'I');
    }
}
?>
