<?php
/**
 * Controlador de Orden de Pago (Preregistro)
 * Gestiona el preregistro de estudiantes sin voucher
 */

require_once __DIR__ . '/../modelos/ordenpagoprincipal.modelo.php';
require_once file_exists(__DIR__ . '/../modelos/conexion.modelo.php') ? __DIR__ . '/../modelos/conexion.modelo.php' : __DIR__ . '/../core/conexion.modelo.php';

class OrdenPagoControladores
{
    /**
     * Registrar nueva orden de pago (preregistro)
     */
    public function RegistrarOrdenPagoControlador()
    {
        if (isset($_POST["registrarOrdenPago"])) {

            // Página a la que se debe regresar tras procesar el formulario (por defecto 'ordenpago')
            $paginaRedirect = isset($_POST['paginaRedirect'])
                ? preg_replace('/[^a-zA-Z0-9_-]/', '', $_POST['paginaRedirect'])
                : 'ordenpago';
            if ($paginaRedirect === '') {
                $paginaRedirect = 'ordenpago';
            }

            // Validar datos requeridos
            if (empty($_POST['idcliente']) || empty($_POST['programa']) ||
                !isset($_POST['montoAPagar']) || $_POST['montoAPagar'] === '' || empty($_POST['fechaInscripcion'])) {

                echo '
                <script>
                window.addEventListener("load", function() {
                    swal("ERROR!", "Todos los campos obligatorios deben ser completados", "error")
                    .then(function () {
                        location.href="' . $paginaRedirect . '";
                    });
                });
                </script>';
                return;
            }

            // Plan de pago elegido en el Paso 3 (A cuotas / Al contado / Grupal) con los montos
            // tal como se escribieron. El modelo (CalcularPlanPreregistro) los revisa y hace
            // todas las cuentas: aquí solo se leen.
            $planPropuestoTipo = in_array($_POST['tipoPagoCodigo'] ?? '', ['REGULAR', 'CONTADO', 'GRUPAL'], true)
                ? $_POST['tipoPagoCodigo']
                : '';
            $pagoCompleto = $planPropuestoTipo === 'CONTADO' ? 1 : 0;
            $nombresPlan = ['REGULAR' => 'PLAN REGULAR', 'CONTADO' => 'PLAN AL CONTADO', 'GRUPAL' => 'PLAN GRUPAL'];
            $tipoPago = $nombresPlan[$planPropuestoTipo] ?? 'PLAN REGULAR';
            $campo = function ($k) { return isset($_POST[$k]) ? trim((string)$_POST[$k]) : ''; };
            $estudianteID = (int)$_POST['idcliente'];

            // El estudiante debe existir. Su universidad, fecha de egreso y profesión pueden
            // estar "por registrar" (no trajo su título): se completan luego en Estudiantes.
            $stmtEgreso = Conexion::Conectar()->prepare(
                "SELECT 1 FROM estudiante WHERE EstudianteID = :id"
            );
            $stmtEgreso->bindParam(':id', $estudianteID, PDO::PARAM_INT);
            $stmtEgreso->execute();
            if (!$stmtEgreso->fetchColumn()) {
                echo '
                <script>
                window.addEventListener("load", function() {
                    swal("ERROR!", "No se encontró al estudiante. Búsquelo otra vez por su C.I.", "error")
                    .then(function () {
                        location.href="' . $paginaRedirect . '";
                    });
                });
                </script>';
                return;
            }

            $programaCuentaID = !empty($_POST['ProgramaCuentaID']) ? (int)$_POST['ProgramaCuentaID'] : null;

            // Campos de facturación: si el formulario no los envía (el pre-registro no los pide),
            // se derivan de los datos del propio estudiante.
            $nombreFactura = !empty($_POST['nombreFactura']) ? htmlspecialchars(trim($_POST['nombreFactura'])) : '';
            $nitCiFactura = !empty($_POST['nitCiFactura']) ? htmlspecialchars(trim($_POST['nitCiFactura'])) : '';

            if ($nombreFactura === '' || $nitCiFactura === '') {
                $pdo = Conexion::Conectar();
                $stmtEst = $pdo->prepare("SELECT Nombre, Apaterno, Amaterno, Ci, Complemento FROM estudiante WHERE EstudianteID = :id");
                $stmtEst->bindParam(':id', $estudianteID, PDO::PARAM_INT);
                $stmtEst->execute();
                $est = $stmtEst->fetch(PDO::FETCH_ASSOC);

                if ($est) {
                    if ($nombreFactura === '') {
                        $nombreFactura = trim($est['Apaterno'] . ' ' . $est['Amaterno'] . ' ' . $est['Nombre']);
                    }
                    if ($nitCiFactura === '') {
                        $nitCiFactura = $est['Ci'] . (!empty($est['Complemento']) ? '-' . $est['Complemento'] : '');
                    }
                }
            }

            $responsable = isset($_POST['responsable']) ? htmlspecialchars(trim($_POST['responsable'])) : '';
            $firma = isset($_POST['firma']) ? htmlspecialchars(trim($_POST['firma'])) : '';

            // Preparar datos para insertar
            $datosOrdenPago = array(
                "EstudianteID" => $estudianteID,
                "ProgramaID" => (int)$_POST['programa'],
                "ProgramaCuentaID" => $programaCuentaID,
                "pagoCompleto" => $pagoCompleto,
                "FechaInscripcion" => htmlspecialchars(trim($_POST['fechaInscripcion'])),
                "NombreFactura" => $nombreFactura,
                "NitCiFactura" => $nitCiFactura,
                "Responsable" => $responsable,
                "Firma" => $firma,
                "Observaciones" => $tipoPago,
                "PlanPropuestoTipo" => $planPropuestoTipo,
                // Montos del Paso 3, sin tocar (el modelo los valida)
                "MontoMatricula" => $campo('montoMatricula'),
                // Total del programa (los tres planes) y N° de cuotas (vacío = el de Plan de pagos)
                "MontoColegiatura" => $campo('montoColegiatura'),
                "NumeroCuotas" => $campo('numeroCuotas'),
                "PorcentajeContado" => $campo('porcentajeContado'),
                // "Definir cada cuota": JSON con el monto de las cuotas 1..N-1 (vacío = iguales)
                "MontosCuotas" => $campo('montosCuotas'),
                // Total que mostró la pantalla: si el servidor calcula otro, no se guarda
                "MontoAPagar" => $campo('montoAPagar'),
                // Plan Grupal: código de un grupo ya existente del programa; vacío = grupo nuevo
                "PlanPropuestoCodigoGrupo" => $campo('codigoGrupo'),
            );
            // Registrar en la base de datos
            $resultado = OrdenPagoModelos::RegistrarPreregistroModelo($datosOrdenPago);

            if ($resultado['status'] == 'exitoso') {
                $idOrdenPago = $resultado['idOrdenPago'];

                echo '
                <script>
                window.addEventListener("load", function() {
                    swal("¡Pre-registro exitoso!", "' . ($pagoCompleto ? 'La orden de pago del programa completo (al contado)' : 'La orden de pago de matrícula') . ' se generó correctamente.", "success")
                    .then(function () {
                        window.location.href = "preregistro?ordenGenerada=' . $idOrdenPago . '";
                    });
                });
                </script>';
            } elseif ($resultado['status'] == 'duplicado') {
                echo '
                <script>
                window.addEventListener("load", function() {
                    swal("ERROR!", "' . addslashes($resultado['mensaje']) . '", "error")
                    .then(function () {
                        location.href="' . $paginaRedirect . '";
                    });
                });
                </script>';
            } else {
                echo '
                <script>
                window.addEventListener("load", function() {
                    swal("ERROR!", "No se pudo registrar la orden de pago: ' . addslashes($resultado['mensaje']) . '", "error")
                    .then(function () {
                        location.href="' . $paginaRedirect . '";
                    });
                });
                </script>';
            }
        }
    }

    /**
     * Listar preregistros (órdenes de pago pendientes)
     */
    public function ListarPreregistrosControlador()
    {
        $preregistros = OrdenPagoModelos::ListarPreregistrosModelo();
        return $preregistros;
    }

    /**
     * Convertir número a letras (para monto literal en PDF)
     */
    private function numeroALetras($numero)
    {
        $entero = floor($numero);
        $decimales = round(($numero - $entero) * 100);

        $letras = $this->convertirEnteroALetras($entero);

        if ($decimales > 0) {
            return strtoupper($letras . ' CON ' . $decimales . '/100 BOLIVIANOS');
        } else {
            return strtoupper($letras . ' 00/100 BOLIVIANOS');
        }
    }

    private function convertirEnteroALetras($numero)
    {
        $unidades = ['', 'UNO', 'DOS', 'TRES', 'CUATRO', 'CINCO', 'SEIS', 'SIETE', 'OCHO', 'NUEVE'];
        $decenas = ['', '', 'VEINTE', 'TREINTA', 'CUARENTA', 'CINCUENTA', 'SESENTA', 'SETENTA', 'OCHENTA', 'NOVENTA'];
        $especiales = ['DIEZ', 'ONCE', 'DOCE', 'TRECE', 'CATORCE', 'QUINCE', 'DIECISÉIS', 'DIECISIETE', 'DIECIOCHO', 'DIECINUEVE'];
        $centenas = ['', 'CIENTO', 'DOSCIENTOS', 'TRESCIENTOS', 'CUATROCIENTOS', 'QUINIENTOS', 'SEISCIENTOS', 'SETECIENTOS', 'OCHOCIENTOS', 'NOVECIENTOS'];

        if ($numero == 0) return 'CERO';
        if ($numero == 100) return 'CIEN';

        $resultado = '';

        // Millones
        if ($numero >= 1000000) {
            $millones = floor($numero / 1000000);
            if ($millones == 1) {
                $resultado .= 'UN MILLON ';
            } else {
                $resultado .= $this->convertirEnteroALetras($millones) . ' MILLONES ';
            }
            $numero %= 1000000;
        }

        // Miles
        if ($numero >= 1000) {
            $miles = floor($numero / 1000);
            if ($miles == 1) {
                $resultado .= 'MIL ';
            } else {
                $resultado .= $this->convertirEnteroALetras($miles) . ' MIL ';
            }
            $numero %= 1000;
        }

        // Centenas
        if ($numero >= 100) {
            $centena = floor($numero / 100);
            $resultado .= $centenas[$centena] . ' ';
            $numero %= 100;
        }

        // Decenas y unidades
        if ($numero >= 10 && $numero < 20) {
            $resultado .= $especiales[$numero - 10] . ' ';
        } elseif ($numero >= 20) {
            $decena = floor($numero / 10);
            $unidad = $numero % 10;
            $resultado .= $decenas[$decena];
            if ($unidad > 0) {
                $resultado .= ' Y ' . $unidades[$unidad];
            }
            $resultado .= ' ';
        } elseif ($numero > 0) {
            $resultado .= $unidades[$numero] . ' ';
        }

        return trim($resultado);
    }
}
?>
