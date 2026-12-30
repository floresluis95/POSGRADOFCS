<?php
/**
 * Reporte final de gestión de un programa (Reportes PDF > Por programa): todo lo del
 * programa en un solo informe. Solo lectura; reúne lo que ya calculan otros modelos:
 *  - montos de cada inscripción: ReporteModulosModelo (igual que Saldos y Reporte de pagos)
 *  - abandono por módulo: MatriculaModelos::SqlCursaModulo (sigue en los módulos anteriores)
 *  - certificados: documentoemitido (y CertificadoModelo::TiposDocumento para el nombre)
 *  - tesis y tribunal: trabajogrado; defensa: cronogramadefensa
 *  - observaciones: ObservacionModelo (migración 47; sin ella, la sección sale vacía)
 */

require_once file_exists(__DIR__ . '/conexion.modelo.php') ? __DIR__ . '/conexion.modelo.php' : __DIR__ . '/../core/conexion.modelo.php';
require_once __DIR__ . '/reportemodulos.modelo.php';
require_once __DIR__ . '/configuracion.modelo.php';
require_once __DIR__ . '/sexo.modelo.php';
require_once __DIR__ . '/certificado.modelo.php';
require_once __DIR__ . '/observacion.modelo.php';
require_once __DIR__ . '/historialpagos.modelo.php'; // pagos uno por uno (igual que Historial de Pagos)

class ReporteGestionModelo
{
    /**
     * @param string|null $sexo 'M' o 'F': solo esos estudiantes (también en los promedios de los módulos)
     * @return array|null null si el programa no existe
     */
    public static function DatosModelo($programaID, $sexo = null)
    {
        $db = Conexion::Conectar();
        $id = (int) $programaID;

        $stmt = $db->prepare("SELECT * FROM programa WHERE ProgramaID = :id");
        $stmt->execute([':id' => $id]);
        $programa = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$programa) return null;

        // Módulos con su docente
        $stmt = $db->prepare(
            "SELECT m.Idmodulo, m.codigomodulo AS Codigo, m.nombremodulo AS Nombre, m.FechaInicio, m.FechaFinal,
                    m.estadomodulo AS Estado, m.FechaValidacion, m.FechaAprobacionNotas,
                    TRIM(CONCAT_WS(' ', d.Nombre, d.Apaterno, d.Amaterno)) AS Docente, TRIM(COALESCE(d.Menciones, '')) AS DocenteMenciones
             FROM modulos m LEFT JOIN docente d ON d.DocenteID = m.DocenteID
             WHERE m.ProgramaId = :id AND m.estadomodulo != 'INACTIVO'
             ORDER BY m.Idmodulo"
        );
        $stmt->execute([':id' => $id]);
        $modulos = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Inscritos (activos y abandonos), por apellido
        $stmt = $db->prepare(
            "SELECT ep.idInscripcion, ep.EstudianteID, ep.Estado, ep.FechaInscripcion, ep.IdModuloAbandono,
                    ep.MotivoAbandono, ep.FechaAbandono,
                    (SELECT ma.codigomodulo FROM modulos ma WHERE ma.Idmodulo = ep.IdModuloAbandono) AS ModuloAbandono,
                    e.Ci, e.Complemento, e.Exp, e.Telefono, e.Celular, e.Correo, e.FechaNacimiento, e.Direccion, e.Trabajo, " . SexoModelo::Campo('estudiante', 'e') . ", pf.NombreProfesion, u.NombreUniversidad, TRIM(CONCAT_WS(' ', e.Apaterno, e.Amaterno, e.Nombre)) AS NombreLista
             FROM estudianteprograma ep
             INNER JOIN estudiante e ON e.EstudianteID = ep.EstudianteID
             LEFT JOIN profesion pf ON pf.IdProfesion = e.IdProfesion
             LEFT JOIN universidad u ON u.IdUniversidad = e.IdUniversidad
             WHERE ep.ProgramaID = :id AND ep.Estado IN ('ACTIVO', 'ABANDONO')
             ORDER BY e.Apaterno, e.Amaterno, e.Nombre, ep.idInscripcion"
        );
        $stmt->execute([':id' => $id]);
        $estudiantes = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if ($sexo !== null) {
            $estudiantes = array_values(array_filter($estudiantes, function ($e) use ($sexo) { return $e['Sexo'] === $sexo; }));
        }

        // Notas: EstudianteID => Idmodulo => nota
        $stmt = $db->prepare("SELECT EstudianteID, Idmodulo, Nota FROM calificacion WHERE ProgramaId = :id AND Nota IS NOT NULL");
        $stmt->execute([':id' => $id]);
        $notas = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $n) {
            $notas[(int) $n['EstudianteID']][(int) $n['Idmodulo']] = (float) $n['Nota'];
        }

        // Montos de cada inscripción (mismo cálculo que Saldos por estudiante)
        $montos = [];
        foreach (ReporteModulosModelo::ObtenerReportePagosPorEstudianteModelo($id) ?: [] as $fila) {
            $montos[(int) $fila['idInscripcion']] = $fila;
        }

        // Trabajo de grado (uno por estudiante y programa) y su defensa programada
        $stmt = $db->prepare("SELECT * FROM trabajogrado WHERE ProgramaID = :id");
        $stmt->execute([':id' => $id]);
        $tesis = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $t) $tesis[(int) $t['EstudianteID']] = $t;

        $defensas = [];
        try {
            $stmt = $db->prepare("SELECT EstudianteID, FechaDefensa, HoraDefensa, Lugar, Estado FROM cronogramadefensa
                                  WHERE ProgramaID = :id ORDER BY FechaDefensa, HoraDefensa");
            $stmt->execute([':id' => $id]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $d) $defensas[(int) $d['EstudianteID']] = $d; // la última
        } catch (PDOException $e) { /* sin cronograma */ }

        // Certificados emitidos o pagados (los "sin documento" llevan su nombre propio)
        $stmt = $db->prepare(
            "SELECT de.EstudianteID, de.TipoDocumento, de.NombreCertificado, de.NumeroVaucher, de.Monto, de.FechaPago,
                    de.FechaEmision, de.Estado, csd.Nombre AS NombreSinDocumento
             FROM documentoemitido de
             LEFT JOIN certificadosindocumento csd ON csd.IdCertificadoSD = de.IdCertificadoSD
             WHERE de.ProgramaID = :id
             ORDER BY de.FechaEmision"
        );
        $stmt->execute([':id' => $id]);
        $tipos = CertificadoModelo::TiposDocumento();
        $certificados = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $c) {
            $c['Nombre'] = $c['NombreCertificado'] ?: ($c['NombreSinDocumento'] ?: ($tipos[$c['TipoDocumento']] ?? $c['TipoDocumento']));
            $certificados[(int) $c['EstudianteID']][] = $c;
        }

        // Situación académica y estadística por módulo (quien abandonó sigue en los anteriores)
        $notaMinima = ConfiguracionModelo::NotaAprobacion();
        foreach ($modulos as &$m) {
            $m['ConNota'] = $m['Aprobados'] = $m['Reprobados'] = $m['Cursan'] = 0;
            $m['Suma'] = 0.0;
        }
        unset($m);
        foreach ($estudiantes as &$e) {
            $susNotas = $notas[(int) $e['EstudianteID']] ?? [];
            $e['Notas'] = $susNotas;
            $e['Montos'] = $montos[(int) $e['idInscripcion']] ?? null;
            $e['Tesis'] = $tesis[(int) $e['EstudianteID']] ?? null;
            $e['Defensa'] = $defensas[(int) $e['EstudianteID']] ?? null;
            $e['Certificados'] = $certificados[(int) $e['EstudianteID']] ?? [];
            $aprobados = $reprobados = $cursa = 0;
            $suma = 0.0;
            foreach ($modulos as &$m) {
                $mid = (int) $m['Idmodulo'];
                $tieneNota = array_key_exists($mid, $susNotas);
                $lleva = $e['Estado'] === 'ACTIVO' || $tieneNota || ($e['IdModuloAbandono'] && $mid < (int) $e['IdModuloAbandono']);
                if (!$lleva) continue;
                $cursa++;
                $m['Cursan']++;
                if (!$tieneNota) continue;
                $nota = $susNotas[$mid];
                $suma += $nota;
                $m['ConNota']++;
                $m['Suma'] += $nota;
                if ($nota >= $notaMinima) { $aprobados++; $m['Aprobados']++; } else { $reprobados++; $m['Reprobados']++; }
            }
            unset($m);
            $conNota = $aprobados + $reprobados;
            $e['Aprobados'] = $aprobados;
            $e['Reprobados'] = $reprobados;
            $e['ModulosCursa'] = $cursa;
            $e['Promedio'] = $conNota ? round($suma / $conNota, 2) : null;
            if ($e['Estado'] === 'ABANDONO') $e['Situacion'] = 'ABANDONO';
            elseif ($reprobados) $e['Situacion'] = 'REPROBADO';
            elseif ($modulos && $aprobados === count($modulos)) $e['Situacion'] = 'APROBADO';
            else $e['Situacion'] = 'EN CURSO';
        }
        unset($e);
        foreach ($modulos as &$m) {
            $m['Promedio'] = $m['ConNota'] ? round($m['Suma'] / $m['ConNota'], 2) : null;
        }
        unset($m);

        // Observaciones de cada inscripción y pagos uno por uno (matrícula, cuotas, órdenes sin pagar, clínicas)
        $observaciones = ObservacionModelo::InformeModelo(['programaID' => $id]);
        if ($sexo !== null) {
            $inscripciones = array_column($estudiantes, 'idInscripcion', 'idInscripcion');
            $observaciones = array_values(array_filter($observaciones, function ($o) use ($inscripciones) { return isset($inscripciones[$o['idInscripcion']]); }));
        }
        $obsPorInscripcion = [];
        foreach ($observaciones as $o) $obsPorInscripcion[(int) $o['idInscripcion']][] = $o;
        foreach ($estudiantes as &$e) {
            $e['Observaciones'] = $obsPorInscripcion[(int) $e['idInscripcion']] ?? [];
            $e['Historial'] = null;
            $h = HistorialPagosModelos::BuscarHistorialPorEstudianteIdModelo($e['EstudianteID']);
            foreach (($h['programas'] ?? []) as $prog) {
                if ((int) $prog['idInscripcion'] === (int) $e['idInscripcion']) $e['Historial'] = $prog;
            }
        }
        unset($e);

        return [
            'programa' => $programa,
            'modulos' => $modulos,
            'estudiantes' => $estudiantes,
            'notaMinima' => $notaMinima,
            'observaciones' => $observaciones,
        ];
    }
}
