<?php
/**
 * Controlador de Pago de Certificados con orden de pago
 * Valida lo que llega desde la pestaña "Certificados" del modal Gestión de Pagos
 * (Matriculados) y delega en PagoCertificadoModelo. Misma secuencia que las clínicas
 * (PagoClinicaControlador): generar orden -> imprimir -> validar voucher.
 */

require_once __DIR__ . '/../modelos/pagocertificado.modelo.php';
require_once __DIR__ . '/../modelos/voucher.modelo.php';
require_once __DIR__ . '/../modelos/ordenpagoprincipal.modelo.php';

class PagoCertificadoControlador
{
    /**
     * Estado de la pestaña: certificados que se cobran con orden (con el precio del
     * grado del programa), la orden pendiente y el historial de la inscripción.
     */
    public function ObtenerEstadoControlador()
    {
        $idinscripcion = (int)($_POST['idinscripcion'] ?? 0);
        $programaID = (int)($_POST['programaID'] ?? 0);

        if ($idinscripcion <= 0 || $programaID <= 0) {
            return ['success' => false, 'mensaje' => 'Faltan la inscripción o el programa'];
        }
        if (!CertificadoModelo::HayOrdenCertificado()) {
            return ['success' => true, 'disponible' => false];
        }

        $certificados = PagoCertificadoModelo::CertificadosConOrdenModelo($programaID);
        $historial = PagoCertificadoModelo::ListarPorInscripcionModelo($idinscripcion);
        return [
            'success' => true,
            // La pestaña sale si hay certificados con orden o la inscripción ya tiene órdenes
            'disponible' => !empty($certificados) || !empty($historial),
            'certificados' => $certificados,
            'orden' => PagoCertificadoModelo::ObtenerOrdenPendienteModelo($idinscripcion),
            'historial' => $historial,
        ];
    }

    /**
     * Generar la orden de pago de un certificado.
     */
    public function RegistrarOrdenControlador()
    {
        $estudianteID = (int)($_POST['estudianteID'] ?? 0);
        $idinscripcion = (int)($_POST['idinscripcion'] ?? 0);
        $programaID = (int)($_POST['programaID'] ?? 0);
        $idCertificadoSD = (int)($_POST['idCertificadoSD'] ?? 0);
        $montoTotal = round((float)($_POST['montoTotal'] ?? 0), 2);

        if ($estudianteID <= 0 || $idinscripcion <= 0 || $programaID <= 0) {
            return ['success' => false, 'mensaje' => 'Faltan datos requeridos'];
        }
        if ($idCertificadoSD <= 0) {
            return ['success' => false, 'mensaje' => 'Elija el certificado'];
        }
        if ($montoTotal <= 0) {
            return ['success' => false, 'mensaje' => 'El monto del certificado debe ser mayor a 0'];
        }

        $fechaVencimiento = trim($_POST['fechaVencimiento'] ?? '');
        if ($fechaVencimiento !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaVencimiento)) {
            return ['success' => false, 'mensaje' => 'La fecha límite de pago no es válida'];
        }
        // Fecha de la orden: hoy, salvo que se marque "Modificar fecha" (nunca futura)
        $fechaGeneracion = OrdenPagoModelos::FechaGeneracionDesdeFormulario($_POST['fechaGeneracion'] ?? '');
        if ($fechaGeneracion === false) {
            return ['success' => false, 'mensaje' => 'La fecha de la orden no es válida o es posterior a hoy'];
        }
        $firma = htmlspecialchars(trim($_POST['firma'] ?? ''));
        if ($firma === '') {
            return ['success' => false, 'mensaje' => 'Elija al responsable de la firma'];
        }

        $resultado = PagoCertificadoModelo::RegistrarOrdenModelo([
            'EstudianteID' => $estudianteID,
            'idinscripcion' => $idinscripcion,
            'ProgramaID' => $programaID,
            'IdCertificadoSD' => $idCertificadoSD,
            'ProgramaCuentaID' => !empty($_POST['programaCuentaID']) ? (int)$_POST['programaCuentaID'] : null,
            'MontoTotal' => $montoTotal,
            'FechaVencimiento' => $fechaVencimiento !== '' ? $fechaVencimiento : null,
            'ResponsableGeneracion' => OrdenPagoModelos::ResponsableSesion(),
            'Firma' => $firma,
            'FechaGeneracion' => $fechaGeneracion,
            'NombreFactura' => trim($_POST['nombreFactura'] ?? ''),
            'NitCiFactura' => trim($_POST['nitCiFactura'] ?? ''),
        ]);

        return [
            'success' => $resultado['estado'] === 'exitoso',
            'mensaje' => $resultado['mensaje'],
            'numeroOrden' => $resultado['numeroOrden'] ?? null,
            'idOrdenPago' => $resultado['idOrdenPago'] ?? null,
        ];
    }

    /**
     * Registrar el voucher del certificado: confirma la orden y registra el pago.
     */
    public function RegistrarPagoControlador()
    {
        $idinscripcion = (int)($_POST['idinscripcion'] ?? 0);
        $fechaPago = trim($_POST['fechaPago'] ?? '');
        $numeroVoucher = mb_strtoupper(htmlspecialchars(trim($_POST['numeroVoucher'] ?? '')), 'UTF-8');

        if ($idinscripcion <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaPago)) {
            return ['success' => false, 'mensaje' => 'Debe ingresar la fecha de pago'];
        }
        if ($fechaPago > date('Y-m-d')) {
            return ['success' => false, 'mensaje' => 'La fecha del depósito no puede ser posterior a hoy'];
        }
        if ($numeroVoucher === '') {
            return ['success' => false, 'mensaje' => 'El N° de voucher o comprobante es obligatorio'];
        }
        if (empty($_FILES['fotoVoucher']) || $_FILES['fotoVoucher']['error'] !== UPLOAD_ERR_OK) {
            return ['success' => false, 'mensaje' => 'La foto o archivo del voucher es obligatoria'];
        }
        if ($_FILES['fotoVoucher']['size'] > 5 * 1024 * 1024) {
            return ['success' => false, 'mensaje' => 'El archivo es muy grande. Máximo 5MB'];
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($_FILES['fotoVoucher']['tmp_name']);
        $permitidos = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'application/pdf'];
        if (!in_array($mime, $permitidos, true)) {
            return ['success' => false, 'mensaje' => 'Formato no permitido. Solo JPG, PNG, GIF, WEBP o PDF'];
        }
        if (!VoucherModelo::FormatoVoucherValido($numeroVoucher)) {
            return ['success' => false, 'mensaje' => VoucherModelo::MENSAJE_FORMATO_VOUCHER];
        }

        // El N° de voucher es único en todo el sistema (matrículas, cuotas, clínicas y certificados)
        $usadoEn = VoucherModelo::VoucherYaUsadoModelo($numeroVoucher);
        if ($usadoEn !== null) {
            return ['success' => false, 'mensaje' => VoucherModelo::MensajeVoucherRepetido($numeroVoucher, $usadoEn)];
        }

        $resultado = PagoCertificadoModelo::RegistrarPagoModelo([
            'idinscripcion' => $idinscripcion,
            'FechaPago' => $fechaPago,
            'NumeroVoucher' => $numeroVoucher,
            'FotoVoucher' => file_get_contents($_FILES['fotoVoucher']['tmp_name']),
            'ResponsableRegistro' => OrdenPagoModelos::ResponsableSesion(),
            'UsuarioID' => $_SESSION['IdUsuario'] ?? null,
            // Orden concreta (voucher extraviado ya recuperado); sin ella, la pendiente
            'IdOrdenPago' => !empty($_POST['idOrdenPago']) ? (int)$_POST['idOrdenPago'] : null,
        ]);

        return [
            'success' => $resultado['estado'] === 'exitoso',
            'mensaje' => $resultado['mensaje'],
        ];
    }

    /**
     * Enviar al navegador la foto/PDF del voucher de una orden de certificado.
     */
    public function MostrarFotoVoucherControlador($idOrdenPago)
    {
        $archivo = PagoCertificadoModelo::ObtenerFotoVoucherModelo((int)$idOrdenPago);
        if ($archivo === null) {
            header('HTTP/1.1 404 Not Found');
            exit('Archivo no encontrado');
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        header('Content-Type: ' . $finfo->buffer($archivo));
        header('Content-Length: ' . strlen($archivo));
        echo $archivo;
        exit;
    }
}
