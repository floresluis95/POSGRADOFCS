<?php
/**
 * Imprimir una Orden de Pago ya generada, desde "Mis Órdenes de Pago" (Estudiante).
 * Usa el mismo formato oficial UTO (doble copia ORIGINAL/COPIA) que genera el
 * administrador: arma los mismos datos desde la base y llama al render compartido
 * en orden-pago-pdf-render.php, para que ambos impriman el mismo documento.
 */

session_start();
date_default_timezone_set('America/La_Paz');

// Validar sesión
if (!isset($_SESSION['Validar']) || $_SESSION['Validar'] !== true
    || !in_array($_SESSION['Tipo'] ?? '', ['ADM', 'SEC', 'AUX', 'EST'], true)) {
    die('Acceso denegado');
}

// Verificar ID de la orden de pago
$idOrdenPago = isset($_GET['idordenpago']) ? intval($_GET['idordenpago']) : 0;
if ($idOrdenPago === 0) {
    die('ID de orden de pago inválido');
}

require_once file_exists(__DIR__ . '/../../modelos/conexion.modelo.php') ? __DIR__ . '/../../modelos/conexion.modelo.php' : __DIR__ . '/../../core/conexion.modelo.php';
require_once __DIR__ . '/orden-pago-pdf-render.php';
require_once __DIR__ . '/../../modelos/modulopagos_core.php'; // N° de cuota de la orden
require_once __DIR__ . '/../../modelos/texto-orden-pago.php'; // texto del programa (matrícula)

try {
    $pdo = Conexion::Conectar();

    $stmt = $pdo->prepare("
        SELECT
            e.EstudianteID, e.Nombre, e.Apaterno, e.Amaterno, e.Ci, e.Complemento, e.Exp, e.Correo, e.Celular,
            op.IdOrdenPago, op.NumeroOrden, op.ProgramaID, op.idinscripcion, op.FechaGeneracion,
            op.MontoTotal, op.MontoFinal, op.MontoDescuento, op.PorcentajeDescuento, op.PagoCompleto, op.CostoMatricula,
            op.Observaciones, op.NombreFactura, op.NitCiFactura, op.Firma, op.ProgramaCuentaID, op.GeneradaPorEstudiante,
            p.NombrePrograma, p.Codigo AS CodigoPrograma, p.GradoAcademico, p.Version, p.NumeroTramite
        FROM ordenpago op
        INNER JOIN estudiante e ON op.EstudianteID = e.EstudianteID
        INNER JOIN programa p ON op.ProgramaID = p.ProgramaID
        WHERE op.IdOrdenPago = :idordenpago
    ");
    $stmt->bindParam(':idordenpago', $idOrdenPago, PDO::PARAM_INT);
    $stmt->execute();
    $orden = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$orden) {
        die('No se encontró el registro');
    }

    // Un Estudiante solo puede imprimir sus propias órdenes de pago (nunca las de otro).
    if (($_SESSION['Tipo'] ?? '') === 'EST') {
        $estudianteSesionID = (int)($_SESSION['EstudianteID'] ?? 0);
        if ($estudianteSesionID === 0 || $estudianteSesionID !== (int)$orden['EstudianteID']) {
            die('Acceso denegado: esta orden de pago no le corresponde');
        }
    }

    // Las órdenes de cuota del programa se distinguen por esta marca (ver
    // registrarOrdenPagoCuotaPrograma en ajax/ordenpago.ajax.php); el resto son
    // órdenes de matrícula/preregistro.
    $esCuota = $orden['Observaciones'] === 'CUOTA PROGRAMA';
    // Órdenes de clínica (ver PagoClinicaModelo): monto libre en MontoTotal y cuenta CLINICA.
    $esClinica = $orden['Observaciones'] === 'CLINICA';
    // Órdenes de certificado (ver PagoCertificadoModelo): igual que clínica, cuenta CERTIFICADOS
    $esCertificado = $orden['Observaciones'] === 'CERTIFICADO';

    $nombreCompleto = trim($orden['Apaterno'] . ' ' . $orden['Amaterno'] . ' ' . $orden['Nombre']);
    // El complemento igual al expedido no se repite ("7410123-OR OR")
    $ciCompleto = trim($orden['Ci'] . (!empty($orden['Complemento']) && $orden['Complemento'] !== $orden['Exp'] ? '-' . $orden['Complemento'] : '') . ' ' . $orden['Exp']);

    // Monto: las órdenes de matrícula/preregistro guardan el monto en MontoFinal;
    // las de cuota del programa lo guardan en MontoTotal (MontoFinal les queda en 0).
    $monto = ($esCuota || $esClinica || $esCertificado) ? (float)$orden['MontoTotal'] : (float)$orden['MontoFinal'];

    // Cuenta bancaria a la que se debe depositar: la elegida al generar la orden
    // (ProgramaCuentaID) o, si no hay, la cuenta principal del programa para el tipo
    // que corresponda (CUOTAS o MATRICULA); por último, el N° de trámite del programa.
    // Al Contado sin matrícula (PagoCompleto) la orden cobra el programa: cuenta de CUOTAS
    $tipoCuenta = $esClinica ? 'CLINICA' : ($esCertificado ? 'CERTIFICADOS' : (($esCuota || (int)($orden['PagoCompleto'] ?? 0) === 1) ? 'CUOTAS' : 'MATRICULA'));
    $numeroCuentaDeposito = null;

    if (!empty($orden['ProgramaCuentaID'])) {
        $stmtCuenta = $pdo->prepare("SELECT NumeroCuenta FROM programacuenta WHERE ProgramaCuentaID = :id");
        $stmtCuenta->bindParam(':id', $orden['ProgramaCuentaID'], PDO::PARAM_INT);
        $stmtCuenta->execute();
        $fila = $stmtCuenta->fetch(PDO::FETCH_ASSOC);
        $numeroCuentaDeposito = $fila ? $fila['NumeroCuenta'] : null;
    }

    if (empty($numeroCuentaDeposito)) {
        $stmtCuentaPrincipal = $pdo->prepare(
            "SELECT NumeroCuenta FROM programacuenta
             WHERE ProgramaID = :programaID AND TipoCuenta = :tipoCuenta AND Principal = 1 AND Estado = 1
             LIMIT 1"
        );
        $stmtCuentaPrincipal->bindParam(':programaID', $orden['ProgramaID'], PDO::PARAM_INT);
        $stmtCuentaPrincipal->bindParam(':tipoCuenta', $tipoCuenta, PDO::PARAM_STR);
        $stmtCuentaPrincipal->execute();
        $fila = $stmtCuentaPrincipal->fetch(PDO::FETCH_ASSOC);
        $numeroCuentaDeposito = $fila ? $fila['NumeroCuenta'] : null;
    }

    if (empty($numeroCuentaDeposito)) {
        $numeroCuentaDeposito = !empty($orden['NumeroTramite']) ? $orden['NumeroTramite'] : '10000006050938';
    }

    if ($esCertificado) {
        // Nombre del certificado que cobra la orden (ordenpagocertificado)
        $stmtCert = $pdo->prepare("SELECT NombreCertificado FROM ordenpagocertificado WHERE IdOrdenPago = :id");
        $stmtCert->execute([':id' => $orden['IdOrdenPago']]);
        $nombreCertificado = $stmtCert->fetchColumn();
        $programaTexto = $orden['NombrePrograma'] . "\n" . ($nombreCertificado ? 'Valor: ' . $nombreCertificado : 'Pago de valor');
        $version = !empty($orden['Version']) ? $orden['Version'] : 'V-1';
    } elseif ($esClinica) {
        $programaTexto = $orden['NombrePrograma'] . "\nPago de clínica";
        $version = !empty($orden['Version']) ? $orden['Version'] : 'V-1';
    } elseif ($esCuota) {
        // Número de cuota: la posición de esta orden entre las órdenes de cuota de la
        // inscripción (sin anuladas), igual que al generarla y al registrar su voucher
        // (PagoModuloModelo::NumeroCuotaDeOrdenModelo). Así una orden con voucher
        // extraviado y la siguiente no salen con el mismo número.
        $numeroCuota = 1;
        $totalCuotas = null;
        $cuotasCubiertas = 1; // una orden puede pagar varias cuotas juntas (migración 53)
        if (!empty($orden['idinscripcion'])) {
            // Total de cuotas del plan (para "1/12"), si se definió
            $stmtPlan = $pdo->prepare(
                "SELECT NumeroCuotas FROM pagoprograma
                 WHERE idInscripcion = :idinscripcion AND Estado != 'ANULADO'
                 ORDER BY IdPagoPrograma DESC LIMIT 1"
            );
            $stmtPlan->bindParam(':idinscripcion', $orden['idinscripcion'], PDO::PARAM_INT);
            $stmtPlan->execute();
            $totalCuotas = $stmtPlan->fetchColumn() ?: null;

            $numeroCuota = PagoModuloModelo::NumeroCuotaDeOrdenModelo($pdo, $orden['IdOrdenPago']);
            $cuotasCubiertas = PagoModuloModelo::CuotasDeOrdenModelo($pdo, $orden['IdOrdenPago']);
        }

        $programaTexto = $orden['NombrePrograma'] . "\n" . etiquetaCuotaOrdenPago($numeroCuota, $totalCuotas, $cuotasCubiertas);
        $version = !empty($orden['Version']) ? $orden['Version'] : 'V-1';
    } else {
        $programaTexto = textoProgramaOrdenPago($orden['GradoAcademico'], $orden['NombrePrograma'], $orden['Version'], (int)$orden['PagoCompleto'] === 1,
            (int)$orden['PagoCompleto'] === 1 && floatval($orden['CostoMatricula'] ?? 0) > 0);
        $version = $orden['Version'] ?: '';
    }

    $datos = [
        'apaterno' => $orden['Apaterno'],
        'amaterno' => $orden['Amaterno'],
        'nombres' => $orden['Nombre'],
        'correo' => $orden['Correo'],
        'ci' => $ciCompleto,
        'celular' => $orden['Celular'],
        'programa' => $programaTexto,
        'montoNumeral' => 'Bs. ' . number_format($monto, 2),
        'montoLiteral' => numeroALetrasOrdenPagoOficial($monto),
        'version' => $version,
        'numeroTramite' => $numeroCuentaDeposito,
        // Factura: vacía a propósito ('') sale en blanco; las órdenes antiguas sin el dato
        // (NULL) siguen saliendo con los datos del estudiante
        'nombreFactura' => $orden['NombreFactura'] !== null ? $orden['NombreFactura'] : $nombreCompleto,
        'nitCiFactura' => $orden['NitCiFactura'] !== null ? $orden['NitCiFactura'] : $ciCompleto,
        // El N° de cuenta de "APORTES EXTRAORDINARIOS" (Banco Unión) es la cuenta oficial
        // fija de la UTO: nunca cambia según el programa o la cuenta que se haya elegido
        // para "Cuenta auxiliar". Es el mismo valor fijo que usa el administrador al
        // generar la orden (ver generar-orden-pago-pdf.php).
        'numeroCuentaDeposito' => '10000006050938',
        'firma' => $orden['Firma'],
        'numeroOrden' => $orden['NumeroOrden'],
    ];

    // Órdenes de matrícula y cuota que generó el propio estudiante: llevan impresas la
    // firma del coordinador y el sello (Configuración). Las del personal se firman a mano.
    if ((int)$orden['GeneradaPorEstudiante'] === 1 && !in_array($orden['Observaciones'] ?? '', ['CLINICA', 'CERTIFICADO'], true)) {
        require_once __DIR__ . '/../../modelos/imagenfirma.modelo.php';
        $datos['firmaImagen'] = ImagenFirmaModelo::Obtener('FIRMA');
        $datos['selloImagen'] = ImagenFirmaModelo::Obtener('SELLO');
    }

    generarPdfOrdenPagoOficial($datos);
} catch (PDOException $e) {
    die('Error al generar el PDF: ' . $e->getMessage());
}
