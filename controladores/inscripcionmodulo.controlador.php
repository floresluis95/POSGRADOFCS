<?php
/**
 * Controlador de Inscripción a Módulos
 * Gestiona el registro de estudiantes en módulos
 */

require_once __DIR__ . '/../modelos/inscripcionmodulo.modelo.php';
require_once file_exists(__DIR__ . '/../modelos/conexion.modelo.php') ? __DIR__ . '/../modelos/conexion.modelo.php' : __DIR__ . '/../core/conexion.modelo.php';
require_once __DIR__ . '/../modelos/matricula.modelo.php';
require_once __DIR__ . '/../modelos/ordenpagoprincipal.modelo.php'; // responsable del abandono
require_once __DIR__ . '/../modelos/certificado.modelo.php'; // certificados para la titulación
require_once __DIR__ . '/programa.controlador.php'; // estado del programa (concluido)
require_once __DIR__ . '/enlaces.controlador.php';

class InscripcionModuloControladores
{
    /**
     * Listar estudiantes matriculados en programas
     * @param int|null $programaID
     * @param string|null $sede
     * @param string $estado 'ACTIVO' (por defecto), 'ABANDONO', o 'TODOS'
     * @param string|null $titulacion 'LISTOS' / 'FALTAN': solo programas concluidos (certificados para titularse)
     */
    public function ListarEstudiantesMatriculadosControlador($programaID = null, $sede = null, $estado = 'ACTIVO', $requisitos = null, $grado = null, $titulacion = null)
    {
        $estudiantes = InscripcionModuloModelos::ListarEstudiantesMatriculadosModelo($programaID, $sede, $estado, $requisitos, $grado);

        // Certificados para la titulación: solo cuando el programa ya concluyó (solo avisa)
        $concluidos = array_filter($estudiantes, function ($e) {
            $programa = ['Estado' => $e['EstadoPrograma'], 'FechaInicio' => $e['FechaInicio'], 'DuracionMeses' => $e['DuracionMeses']];
            return ProgramasControladores::EstadoProgramaControlador($programa)['clave'] === 'concluido';
        });
        $titulacionPorInscripcion = CertificadoModelo::EstadoTitulacionVariosModelo(array_values($concluidos));
        if ($titulacion === 'LISTOS' || $titulacion === 'FALTAN') {
            $estudiantes = array_values(array_filter($estudiantes, function ($e) use ($titulacionPorInscripcion, $titulacion) {
                $t = $titulacionPorInscripcion[$e['EstudianteID'] . '-' . $e['ProgramaID']] ?? null;
                if (!$t || $t['total'] === 0) return false; // en curso, o nada exigido para su grado
                return $titulacion === 'LISTOS' ? $t['completo'] : !$t['completo'];
            }));
        }
        $puedeVerDocumentos = EnlacesControladores::PuedeVerPagina($_SESSION['Tipo'] ?? '', 'registrodocumentos');
        $puedeVerPlanPagos = EnlacesControladores::PuedeVerPagina($_SESSION['Tipo'] ?? '', 'planpagos'); // ADM y SEC

        if (empty($estudiantes)) {
            echo '<tr>
                    <td colspan="8" class="text-center">No hay estudiantes matriculados</td>
                  </tr>';
            return;
        }

        foreach ($estudiantes as $key => $estudiante) {
            // Apellidos primero, como toda lista de estudiantes (va en una sola línea)
            $nombreCompleto = trim(preg_replace('/\s+/', ' ', $estudiante['Apaterno'] . ' ' . $estudiante['Amaterno'] . ' ' . $estudiante['Nombre']));
            $fechaFormateada = date('d/m/Y', strtotime($estudiante['FechaInscripcion']));

            // Determinar color del estado
            $colorEstado = $estudiante['Estado'] == 'ACTIVO' ? 'success' : 'danger';

            // Badge de estado: solo se muestra si no está ACTIVO (evita ruido visual
            // en el caso normal, ya que por defecto la tabla solo lista activos)
            $badgeEstadoInscripcion = $estudiante['Estado'] !== 'ACTIVO'
                ? '<br><span class="badge badge-' . $colorEstado . '" style="font-size: 10px;"'
                    . (!empty($estudiante['MotivoAbandono']) ? ' title="Motivo: ' . htmlspecialchars($estudiante['MotivoAbandono']) . '"' : '') . '>'
                    . htmlspecialchars($estudiante['Estado'])
                    . (!empty($estudiante['ModuloAbandono']) ? ' desde ' . htmlspecialchars($estudiante['ModuloAbandono']) : '') . '</span>'
                : '';

            // Determinar tipo de pago y badge
            $pagoCompleto = isset($estudiante['pagoCompleto']) ? (int)$estudiante['pagoCompleto'] : 0;
            $montoPagado = isset($estudiante['montoPagado']) ? floatval($estudiante['montoPagado']) : 0;

            // Estado del pago según lo cobrado de verdad (cuotas PAGADAS contra el total del plan,
            // como el Recibo de pagos y los reportes), no según la modalidad elegida al inscribir
            // (pagoCompleto = contado): esa no se actualiza al terminar de pagar las cuotas.
            $montoPlan = round((float)($estudiante['MontoPlan'] ?? 0), 2);
            $cuotasPagadas = round((float)($estudiante['CuotasPagadas'] ?? 0), 2);
            $saldoPlan = max($montoPlan - $cuotasPagadas, 0);
            $pagadoTotal = $montoPagado + $cuotasPagadas; // matrícula + cuotas
            $estiloBadge = ''; // tamaño en el CSS de la tabla (.mt-tabla .badge), compacto
            if ($montoPlan > 0 && $saldoPlan < 0.01) {
                $pagoTerminado = true;
                $estadoPago = '<span class="badge badge-success" style="' . $estiloBadge . '"><i class="fa fa-check-circle"></i> PAGADO COMPLETO</span>';
                $montoTexto = 'Bs. ' . number_format($pagadoTotal, 2);
            } elseif ($cuotasPagadas > 0) {
                $pagoTerminado = false;
                $estadoPago = '<span class="badge badge-info" style="' . $estiloBadge . '" title="Saldo: Bs. ' . number_format($saldoPlan, 2) . '"><i class="fa fa-hourglass-half"></i> EN CUOTAS</span>';
                $montoTexto = 'Bs. ' . number_format($cuotasPagadas, 2) . ' de ' . number_format($montoPlan, 2);
            } elseif (($estudiante['nvauchermatricula'] ?? '') === 'CARGA HISTÓRICA' && $montoPagado <= 0) {
                // Carga masiva subida sin pagos: se completan re-subiendo el Excel
                $pagoTerminado = false;
                $estadoPago = '<span class="badge badge-secondary" style="' . $estiloBadge . '"><i class="fa fa-upload"></i> PAGOS POR SUBIR</span>';
                $montoTexto = 'Saldo Bs. ' . number_format($saldoPlan, 2);
            } else {
                $pagoTerminado = false;
                $estadoPago = '<span class="badge badge-warning" style="' . $estiloBadge . '"><i class="fa fa-money"></i> SOLO MATRÍCULA</span>';
                $montoTexto = 'Bs. ' . number_format($montoPagado > 0 ? $montoPagado : (float)$estudiante['costomatricula'], 2);
            }
            // La modalidad pactada queda como dato pequeño
            $modalidad = !empty($estudiante['CargaMasiva']) ? 'Carga masiva' : ($pagoCompleto == 1 ? 'Contado' : 'Matrícula + cuotas');
            // En la fila solo va la etiqueta del estado (y el grupo si es Plan Grupal);
            // modalidad y monto quedan al pasar el mouse y en "Detalles" (pedido de Luis, 2026-12-01)
            $celdaPago = $estadoPago;
            // Inscrito sin voucher de matrícula: se registra en Inscripción (buscándolo)
            if (($estudiante['nvauchermatricula'] ?? '') === 'POR VALIDAR') {
                $celdaPago .= '<br><span class="badge badge-warning mt-1" style="font-size: 10px;" title="Registre el voucher en Inscripción, buscando al estudiante">'
                    . '<i class="fa fa-clock"></i> MATRÍCULA POR VALIDAR</span>';
            }
            if (!empty($estudiante['CodigoGrupo'])) {
                $celdaPago .= '<br><span class="badge badge-light mt-1" style="font-size: 10px;" title="Plan grupal"><i class="fa fa-users"></i> '
                    . htmlspecialchars($estudiante['CodigoGrupo']) . '</span>';
            }

            $montoDescuento = isset($estudiante['montoDescuento']) ? floatval($estudiante['montoDescuento']) : 0;
            $porcentajeDescuento = isset($estudiante['porcentajeDescuento']) ? floatval($estudiante['porcentajeDescuento']) : 0;

            // CI completo (con complemento y expedido), igual que en la ficha de inscripción
            $ciCompleto = $estudiante['Ci']
                . (!empty($estudiante['Complemento']) ? '-' . $estudiante['Complemento'] : '')
                . (!empty($estudiante['Exp']) ? ' ' . $estudiante['Exp'] : '');

            // La tabla solo muestra lo necesario para identificar al estudiante y su
            // situación de pago; el resto (contacto, montos, voucher, trámite...) va
            // en el modal "Ver Detalles", que lo recibe todo en este JSON.
            $detalle = [
                'nombre'        => $nombreCompleto,
                'ci'            => $ciCompleto,
                'celular'       => $estudiante['Celular'] ?? '',
                'correo'        => $estudiante['Correo'] ?? '',
                'profesion'     => $estudiante['NombreProfesion'] ?? '',
                'programa'      => $estudiante['NombrePrograma'],
                'grado'         => $estudiante['GradoAcademico'],
                'codigo'        => $estudiante['CodigoPrograma'],
                'version'       => $estudiante['Version'] ?? '',
                'sede'          => $estudiante['Sede'] ?? '',
                'tramite'       => $estudiante['NumeroTramite'] ?? '',
                'estado'        => $estudiante['Estado'],
                'fecha'         => $fechaFormateada,
                'costo'         => number_format((float)$estudiante['costomatricula'], 2),
                'descuento'     => $montoDescuento > 0 ? number_format($montoDescuento, 2) : '',
                'porcentaje'    => $porcentajeDescuento > 0 ? rtrim(rtrim(number_format($porcentajeDescuento, 2), '0'), '.') : '',
                'montoPagado'   => $montoPagado > 0 ? number_format($montoPagado, 2) : '',
                'pagoCompleto'  => $pagoCompleto,
                'modalidad'     => $modalidad,
                'estadoPago'    => $estadoPago . ' <small class="text-muted">' . htmlspecialchars($montoTexto) . '</small>',
                'voucher'       => $estudiante['nvauchermatricula'] ?? '',
                'fechaOrden'    => !empty($estudiante['FechaOrdenMatricula']) ? date('d/m/Y', strtotime($estudiante['FechaOrdenMatricula'])) : '',
                'grupo'         => $estudiante['CodigoGrupo'] ?? '',
                'abandono'      => $estudiante['Estado'] === 'ABANDONO'
                    ? trim((!empty($estudiante['ModuloAbandono']) ? 'Desde el módulo ' . $estudiante['ModuloAbandono'] : '')
                        . (!empty($estudiante['FechaAbandono']) ? ' · marcado el ' . date('d/m/Y', strtotime($estudiante['FechaAbandono'])) : '')
                        . (!empty($estudiante['MotivoAbandono']) ? ' · Motivo: ' . $estudiante['MotivoAbandono'] : ''), ' ·')
                    : ''
            ];

            // Requisitos de matriculación entregados (obligatorios): abre la ventana "Requisitos"
            $reqTotal = (int)($estudiante['RequisitosTotal'] ?? 0);
            $reqEntregados = (int)($estudiante['RequisitosEntregados'] ?? 0);
            $reqCompleto = $reqEntregados >= $reqTotal;
            $celdaRequisitos = '<button type="button" class="mt-requisitos btn-requisitos ' . ($reqCompleto ? 'is-completo' : 'is-pendiente') . '"'
                . ' title="' . ($reqCompleto ? 'Requisitos completos' : 'Faltan ' . ($reqTotal - $reqEntregados) . ' requisito(s)') . '"'
                . ' data-idinscripcion="' . $estudiante['idInscripcion'] . '"'
                . ' data-estudiante-nombre="' . htmlspecialchars($nombreCompleto) . '">'
                . '<i class="fa ' . ($reqCompleto ? 'fa-check-circle' : 'fa-clipboard-list') . '"></i> ' . $reqEntregados . '/' . $reqTotal
                . '</button>';

            // Programa concluido: cuántos certificados para la titulación tiene (lleva a Registro de documentos)
            $tit = $titulacionPorInscripcion[$estudiante['EstudianteID'] . '-' . $estudiante['ProgramaID']] ?? null;
            if ($tit && $tit['total'] > 0) {
                $faltan = array_column(array_filter($tit['certificados'], function ($c) { return !$c['pagado']; }), 'nombre');
                $aviso = $tit['completo'] ? 'Tiene todos los certificados para la titulación' : 'Falta para la titulación: ' . implode(', ', $faltan);
                $contenido = '<i class="fa ' . ($tit['completo'] ? 'fa-graduation-cap' : 'fa-hourglass-half') . '"></i> Titulación ' . $tit['cumplidos'] . '/' . $tit['total'];
                $clase = 'mt-titulacion ' . ($tit['completo'] ? 'is-completo' : 'is-pendiente');
                $celdaRequisitos .= $puedeVerDocumentos
                    ? '<a class="' . $clase . '" title="' . htmlspecialchars($aviso) . '" href="registrodocumentos?ci=' . urlencode($estudiante['Ci'])
                        . '&inscripcion=' . (int)$estudiante['EstudianteID'] . '-' . (int)$estudiante['ProgramaID'] . '">' . $contenido . '</a>'
                    : '<span class="' . $clase . '" title="' . htmlspecialchars($aviso) . '">' . $contenido . '</span>';
            }

            // Observaciones del personal: el número son las pendientes
            $obsPendientes = (int)($estudiante['ObservacionesPendientes'] ?? 0);
            $obsTotal = (int)($estudiante['ObservacionesTotal'] ?? 0);
            $botonObservaciones = '<button type="button" class="btn btn-sm mt-btn-observaciones' . ($obsPendientes ? ' tiene-pendientes' : '') . '"'
                . ' title="' . ($obsPendientes ? $obsPendientes . ' observación(es) pendiente(s)' : ($obsTotal ? 'Observaciones (todas resueltas)' : 'Anotar una observación')) . '"'
                . ' data-idinscripcion="' . $estudiante['idInscripcion'] . '"'
                . ' data-estudiante-nombre="' . htmlspecialchars($nombreCompleto) . '"'
                . ' data-programa-nombre="' . htmlspecialchars($estudiante['NombrePrograma']) . '">'
                . '<i class="fa fa-comment-dots"></i>' . ($obsPendientes ? '<span class="mt-obs-num">' . $obsPendientes . '</span>' : '')
                . '</button>';

            // Texto para el buscador: nombre y CI, más una copia sin tildes para que
            // "garcia" encuentre a "García" (y "García" siga encontrándose igual)
            $textoBusqueda = $nombreCompleto . ' ' . $ciCompleto;
            $textoSinTildes = strtr($textoBusqueda, [
                'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
                'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N',
            ]);
            if ($textoSinTildes !== $textoBusqueda) {
                $textoBusqueda .= ' ' . $textoSinTildes;
            }

            echo '<tr>
                    <td class="text-center"><strong>' . ($key + 1) . '</strong></td>
                    <td class="mt-col-estudiante" data-search="' . htmlspecialchars($textoBusqueda, ENT_QUOTES) . '">
                        <strong class="mt-nombre" title="' . htmlspecialchars($nombreCompleto) . '">' . htmlspecialchars($nombreCompleto) . '</strong>' . $badgeEstadoInscripcion . '
                        <small class="mt-ci"><i class="fa fa-id-card"></i> ' . htmlspecialchars($ciCompleto) . '</small>
                    </td>
                    <td data-search="' . htmlspecialchars($estudiante['NombrePrograma'] . ' ' . $estudiante['GradoAcademico'] . ' ' . $estudiante['CodigoPrograma'] . ' ' . ($estudiante['Version'] ?? ''), ENT_QUOTES) . '">
                        ' . $estudiante['NombrePrograma'] . '
                        <span class="mt-version">' . htmlspecialchars(($estudiante['Version'] ?? '') ?: 'V-1') . '</span>
                    </td>
                    <td class="text-center mt-col-chica">' . htmlspecialchars($estudiante['Sede'] ?? '') . '</td>
                    <td class="text-center" title="' . htmlspecialchars($modalidad . ' · ' . $montoTexto, ENT_QUOTES) . '">' . $celdaPago . '</td>
                    <td class="text-center" data-order="' . $reqEntregados . '">' . $celdaRequisitos . '</td>
                    <td class="text-center mt-col-chica" data-order="' . date('Y-m-d', strtotime($estudiante['FechaInscripcion'])) . '">' . $fechaFormateada . '</td>
                    <td class="text-center">
                        <div class="btn-group" role="group">
                            <button type="button" class="btn btn-success btn-sm btn-gestionar-pagos" title="Generar la orden de pago (cuota o clínica) y registrar su voucher"
                                   data-estudiante-id="' . $estudiante['EstudianteID'] . '"
                                   data-estudiante-nombre="' . htmlspecialchars($nombreCompleto) . '"
                                   data-estudiante-ci="' . $estudiante['Ci'] . '"
                                   data-programa-id="' . $estudiante['ProgramaID'] . '"
                                   data-programa-nombre="' . htmlspecialchars($estudiante['NombrePrograma']) . '"
                                   data-costo-programa="' . (float)($estudiante['CostoPrograma'] ?? 0) . '"
                                   data-version="' . htmlspecialchars($estudiante['Version'] ?? '') . '"
                                   data-numero-tramite="' . htmlspecialchars($estudiante['NumeroTramite'] ?? '') . '"
                                   data-idinscripcion="' . $estudiante['idInscripcion'] . '">
                                <i class="fa fa-file-invoice-dollar"></i> Orden
                            </button>
                            <a class="btn btn-sm mt-btn-ordenes" title="Ver las órdenes ya generadas (reimprimir)"
                               href="ordenespago?ci=' . urlencode($estudiante['Ci']) . '&programa=' . (int)$estudiante['ProgramaID'] . '">
                                <i class="fa fa-list"></i>
                            </a>' . $botonObservaciones . '
                            <button type="button" class="btn btn-primary btn-sm dropdown-toggle btn-actions-dropdown"
                                    data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                                <i class="fa fa-cog"></i>
                            </button>
                            <div class="dropdown-menu dropdown-menu-right mt-acciones">
                                <a class="dropdown-item btn-ver-detalles" href="#"
                                   data-detalle="' . htmlspecialchars(json_encode($detalle, JSON_UNESCAPED_UNICODE), ENT_QUOTES) . '">
                                    <i class="fa fa-eye"></i> Detalles
                                </a>
                                <a class="dropdown-item btn-ver-modulos" href="#"
                                   data-estudiante-id="' . $estudiante['EstudianteID'] . '"
                                   data-estudiante-nombre="' . htmlspecialchars($nombreCompleto) . '"
                                   data-idinscripcion="' . $estudiante['idInscripcion'] . '"
                                   data-programa-id="' . $estudiante['ProgramaID'] . '"
                                   data-programa-nombre="' . htmlspecialchars($estudiante['NombrePrograma']) . '">
                                    <i class="fa fa-list"></i> Módulos inscritos
                                </a>
                                <div class="dropdown-divider"></div>
                                <a class="dropdown-item" href="vistas/componentes/recibo-pago-modulos.php?idinscripcion=' . $estudiante['idInscripcion'] . '" target="_blank">
                                    <i class="fa fa-file-invoice-dollar"></i> Recibo de pagos
                                </a>' . ($puedeVerPlanPagos ? '
                                <a class="dropdown-item" href="vistas/componentes/plan-pagos-estudiante.php?idinscripcion=' . $estudiante['idInscripcion'] . '" target="_blank"
                                   title="Cronograma de cuotas con sus fechas límite, para imprimir o guardar en PDF y firmar">
                                    <i class="fa fa-calendar-alt"></i> Plan de pagos
                                </a>' : '') . '
                                <a class="dropdown-item" href="historialpagos?estudiante=' . (int)$estudiante['EstudianteID'] . '">
                                    <i class="fa fa-history"></i> Historial y corrección de pagos
                                </a>
                                <div class="dropdown-divider"></div>
                                <a class="dropdown-item" href="extensiones/tcpdf/pdf/pdfestudiante.php?idinscripcion=' . $estudiante['idInscripcion'] . '" target="_blank">
                                    <i class="fa fa-print"></i> Ficha de inscripción
                                </a>
                                <a class="dropdown-item" href="extensiones/tcpdf/pdf/pdfcompromiso.php?idinscripcion=' . $estudiante['idInscripcion'] . '" target="_blank">
                                    <i class="fa fa-file-signature"></i> Compromiso
                                </a>';

            // Comprobante de pago completo: solo cuando ya no queda saldo del plan
            if ($pagoTerminado) {
                echo '
                                <a class="dropdown-item" href="extensiones/tcpdf/pdf/pdfpagocompletoprograma.php?idinscripcion=' . $estudiante['idInscripcion'] . '" target="_blank">
                                    <i class="fa fa-file-pdf"></i> Comprobante pago completo
                                </a>';
            }

            echo '
                                <div class="dropdown-divider"></div>';

            // Marcar abandono / reactivar según el estado actual de la inscripción
            if ($estudiante['Estado'] == 'ACTIVO') {
                echo '
                                <a class="dropdown-item btn-marcar-abandono" href="#"
                                   data-idinscripcion="' . $estudiante['idInscripcion'] . '"
                                   data-estudiante-nombre="' . htmlspecialchars($nombreCompleto) . '"
                                   data-nuevo-estado="ABANDONO">
                                    <i class="fa fa-user-times"></i> Marcar abandono
                                </a>';
            } else {
                echo '
                                <a class="dropdown-item btn-marcar-abandono" href="#"
                                   data-idinscripcion="' . $estudiante['idInscripcion'] . '"
                                   data-estudiante-nombre="' . htmlspecialchars($nombreCompleto) . '"
                                   data-nuevo-estado="ACTIVO">
                                    <i class="fa fa-user-check"></i> Reactivar
                                </a>';
            }

            // Solo ADM: borrar la inscripción registrada por error para volver a inscribirlo (2026-12-17)
            if (($_SESSION['Tipo'] ?? '') === 'ADM') {
                echo '
                                <a class="dropdown-item text-danger btn-eliminar-inscripcion" href="#"
                                   data-idinscripcion="' . $estudiante['idInscripcion'] . '"
                                   data-estudiante-nombre="' . htmlspecialchars($nombreCompleto) . '">
                                    <i class="fa fa-trash-alt"></i> Eliminar inscripción
                                </a>';
            }

            echo '
                            </div>
                        </div>
                    </td>
                  </tr>';
        }
    }

    /**
     * Vista rápida de los inscritos de un programa (botón "Estudiantes inscritos" en
     * Programas). Usa la misma consulta que Matriculados (activos y abandonos) y la misma
     * regla de pago: cuotas PAGADAS contra el total del plan, no la modalidad pactada.
     * @return array{success:bool, estudiantes:array, resumen:array}
     */
    public static function VistaRapidaProgramaControlador($programaID)
    {
        $filas = InscripcionModuloModelos::ListarEstudiantesMatriculadosModelo((int)$programaID, null, 'TODOS');
        $resumen = ['total' => 0, 'activos' => 0, 'abandonos' => 0, 'pagados' => 0, 'conSaldo' => 0,
                    'reqIncompletos' => 0, 'cobrado' => 0.0, 'saldo' => 0.0];
        $estudiantes = [];

        foreach ($filas as $f) {
            $montoPlan = round((float)($f['MontoPlan'] ?? 0), 2);
            $cuotas = round((float)($f['CuotasPagadas'] ?? 0), 2);
            $matricula = (float)($f['montoPagado'] ?? 0);
            $saldo = max($montoPlan - $cuotas, 0);
            $abandono = $f['Estado'] === 'ABANDONO';

            if ($montoPlan > 0 && $saldo < 0.01) {
                $pago = ['clave' => 'pagado', 'etiqueta' => 'Pagado completo'];
            } elseif ($cuotas > 0) {
                $pago = ['clave' => 'cuotas', 'etiqueta' => 'En cuotas'];
            } elseif (($f['nvauchermatricula'] ?? '') === 'CARGA HISTÓRICA' && $matricula <= 0) {
                $pago = ['clave' => 'subir', 'etiqueta' => 'Pagos por subir'];
            } else {
                $pago = ['clave' => 'matricula', 'etiqueta' => 'Solo matrícula'];
            }

            $reqTotal = (int)($f['RequisitosTotal'] ?? 0);
            $reqEntregados = (int)($f['RequisitosEntregados'] ?? 0);

            // Resumen: los abandonos cuentan en el cobrado pero no en el saldo (como los reportes)
            $resumen['total']++;
            $resumen[$abandono ? 'abandonos' : 'activos']++;
            $resumen['cobrado'] += $matricula + $cuotas;
            if (!$abandono) {
                $resumen['saldo'] += $saldo;
                if ($pago['clave'] === 'pagado') $resumen['pagados']++; else $resumen['conSaldo']++;
                if ($reqEntregados < $reqTotal) $resumen['reqIncompletos']++;
            }

            $estudiantes[] = [
                'nombre'      => trim(preg_replace('/\s+/', ' ', $f['Apaterno'] . ' ' . $f['Amaterno'] . ' ' . $f['Nombre'])),
                'ci'          => $f['Ci'] . (!empty($f['Complemento']) ? '-' . $f['Complemento'] : '') . (!empty($f['Exp']) ? ' ' . $f['Exp'] : ''),
                'celular'     => $f['Celular'] ?? '',
                'correo'      => $f['Correo'] ?? '',
                'profesion'   => $f['NombreProfesion'] ?? '',
                'fecha'       => !empty($f['FechaInscripcion']) ? date('d/m/Y', strtotime($f['FechaInscripcion'])) : '',
                'estado'      => $f['Estado'],
                'abandono'    => $abandono ? trim((!empty($f['ModuloAbandono']) ? 'Desde el módulo ' . $f['ModuloAbandono'] : '')
                                    . (!empty($f['MotivoAbandono']) ? ' · Motivo: ' . $f['MotivoAbandono'] : ''), ' ·') : '',
                'modalidad'   => !empty($f['CargaMasiva']) ? 'Carga masiva' : ((int)$f['pagoCompleto'] === 1 ? 'Contado' : 'Matrícula + cuotas'),
                'grupo'       => $f['CodigoGrupo'] ?? '',
                'pago'        => $pago,
                'matricula'   => $matricula,
                'montoPlan'   => $montoPlan,
                'cuotas'      => $cuotas,
                'saldo'       => $saldo,
                'voucher'     => $f['nvauchermatricula'] ?? '',
                'reqTotal'    => $reqTotal,
                'reqEntregados' => $reqEntregados,
                'obsPendientes' => (int)($f['ObservacionesPendientes'] ?? 0),
            ];
        }
        $resumen['cobrado'] = round($resumen['cobrado'], 2);
        $resumen['saldo'] = round($resumen['saldo'], 2);

        return ['success' => true, 'estudiantes' => $estudiantes, 'resumen' => $resumen];
    }

    /**
     * Marcar/revertir el abandono de una inscripción (responde JSON).
     * Cambia estudianteprograma.Estado a 'ABANDONO' o de vuelta a 'ACTIVO'; el
     * historial de plan de pago y cuotas (pagoprograma/pagomodulo) no se toca.
     */
    public function ActualizarEstadoInscripcionAjaxControlador()
    {
        header('Content-Type: application/json; charset=utf-8');

        $idInscripcion = isset($_POST['idinscripcion']) ? (int)$_POST['idinscripcion'] : 0;
        $nuevoEstado = isset($_POST['nuevoEstado']) ? trim($_POST['nuevoEstado']) : '';

        if (empty($idInscripcion) || !in_array($nuevoEstado, ['ACTIVO', 'ABANDONO'], true)) {
            echo json_encode(['success' => false, 'mensaje' => 'Datos inválidos']);
            exit();
        }

        // Abandono: desde qué módulo (del mismo programa) y el motivo, ambos obligatorios
        $idModulo = null;
        $motivo = null;
        if ($nuevoEstado === 'ABANDONO') {
            $datos = MatriculaModelos::ModulosParaAbandonoModelo($idInscripcion);
            $idModulo = (int)($_POST['idModuloAbandono'] ?? 0);
            $motivo = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', $_POST['motivoAbandono'] ?? '')), 'UTF-8');
            if (!$datos || !in_array($idModulo, array_map('intval', array_column($datos['modulos'], 'Idmodulo')), true)) {
                echo json_encode(['success' => false, 'mensaje' => 'Elija el módulo desde el que abandona']);
                exit();
            }
            if ($motivo === '') {
                echo json_encode(['success' => false, 'mensaje' => 'Indique el motivo del abandono']);
                exit();
            }
            $motivo = mb_substr($motivo, 0, 255);
        }
        $responsable = $nuevoEstado === 'ABANDONO' ? mb_substr((string)OrdenPagoModelos::ResponsableSesion(), 0, 150) : null;

        $ok = MatriculaModelos::ActualizarEstadoInscripcionModelo($idInscripcion, $nuevoEstado, $idModulo, $motivo, $responsable);

        echo json_encode([
            'success' => $ok,
            'mensaje' => $ok ? 'Estado actualizado correctamente' : 'No se pudo actualizar el estado'
        ]);
        exit();
    }

    /**
     * Registrar inscripción a módulo
     */
    public function RegistrarInscripcionModuloControlador()
    {

        if (isset($_POST["registrarInscripcionModulo"])) {
            error_log("POST registrarInscripcionModulo detectado");

            // Validar datos requeridos
            if (empty($_POST['estudianteID']) || empty($_POST['moduloID']) ||
                empty($_POST['costoModulo']) || empty($_POST['numeroVaucherModulo']) ||
                empty($_POST['fechaInscripcionModulo'])) {

                echo '
                <script src="vistas/recursos/sweetalert.min.js"></script>
                <script>
                swal("ERROR!", "Todos los campos son obligatorios", "error")
                .then(function () {
                    location.href="matriculados";
                });
                </script>';
                return;
            }

            // Preparar datos para insertar
            $datosInscripcion = array(
                "EstudianteID" => (int)$_POST['estudianteID'],
                "ModuloID" => (int)$_POST['moduloID'],
                "costo" => $_POST['costoModulo'],
                "nvaucher" => $_POST['numeroVaucherModulo'],
                "fecha" => htmlspecialchars(trim($_POST['fechaInscripcionModulo']))
            );

            // Registrar en la base de datos
            $resultado = InscripcionModuloModelos::RegistrarInscripcionModuloModelo($datosInscripcion);

            if ($resultado == 'exitoso') {
                echo '
                <script src="vistas/recursos/sweetalert.min.js"></script>
                <script>
                swal("EXITOSO!", "La inscripción al módulo se registró correctamente", "success")
                .then(function () {
                    location.href="matriculados";
                });
                </script>';
            } elseif ($resultado == 'duplicado') {
                echo '
                <script src="vistas/recursos/sweetalert.min.js"></script>
                <script>
                swal("ERROR!", "El estudiante ya está inscrito en este módulo", "error")
                .then(function () {
                    location.href="matriculados";
                });
                </script>';
            } else {
                echo '
                <script src="vistas/recursos/sweetalert.min.js"></script>
                <script>
                swal("ERROR!", "No se pudo registrar la inscripción al módulo", "error")
                .then(function () {
                    location.href="matriculados";
                });
                </script>';
            }
        }
    }
}
?>
