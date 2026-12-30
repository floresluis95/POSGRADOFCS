<?php
class DocentesControlador
{
    /**
     * Convierte el arreglo de menciones del formulario ("Menciones[]") en
     * un único string separado por comas, listo para guardar en la BD.
     * No se fuerza a mayúsculas: se respeta la capitalización tal como se
     * escribió (ej. "M. Sc.", "Lic.").
     * Ej: ["M. Sc.", "Lic."] => "M. Sc., Lic."
     */
    private static function ProcesarMencionesControlador($menciones)
    {
        if (!is_array($menciones)) {
            return '';
        }

        $menciones = array_map(function ($mencion) {
            return htmlspecialchars(trim($mencion));
        }, $menciones);

        $menciones = array_filter($menciones, function ($mencion) {
            return $mencion !== '';
        });

        return implode(' ', $menciones);
    }

 // Cache en memoria del listado ya ordenado (más reciente primero), para no
 // repetir la consulta cuando la vista pide la tabla principal y la de "más docentes".
 private static $listaDocentesCache = null;

 private static function ObtenerListaDocentesCache()
 {
     if (self::$listaDocentesCache === null) {
         self::$listaDocentesCache = DocentesModelo::ListaDocenteActivoModelo();
     }
     return self::$listaDocentesCache;
 }

 /**
  * Imprime las filas <tr> de la tabla de docentes.
  * @param int $offset Cuántos registros más recientes saltar (0 = desde el primero)
  * @param int|null $limite Cuántos registros imprimir (null = todos los restantes)
  */
 public function ListaDocenteControlador($offset = 0, $limite = null)
{
    $Listad = self::ObtenerListaDocentesCache();
    $Listad = ($limite !== null) ? array_slice($Listad, $offset, $limite) : array_slice($Listad, $offset);
    $numero = $offset;

    foreach ($Listad as $Docente) {
        $numero++;
        echo $this->ConstruirFilaDocente($Docente, $numero);
    }
}

/**
 * Renderiza las filas <tr> de un arreglo de docentes ya obtenido (por ejemplo,
 * el resultado de una búsqueda), con numeración consecutiva desde $offsetNumeracion + 1.
 * @return string HTML concatenado de las filas
 */
public function RenderizarFilasDesdeArreglo($listaDocentes, $offsetNumeracion = 0)
{
    $html = '';
    $numero = $offsetNumeracion;
    foreach ($listaDocentes as $Docente) {
        $numero++;
        $html .= $this->ConstruirFilaDocente($Docente, $numero);
    }
    return $html;
}

/**
 * Busca docentes en TODA la base de datos (no solo los ya cargados en la
 * vista) y devuelve las filas ya renderizadas, con numeración consecutiva.
 */
public function BuscarDocentesControlador($patron)
{
    $patron = trim($patron);
    $listaDocentes = ($patron === '')
        ? self::ObtenerListaDocentesCache()
        : DocentesModelo::BuscarDocentesActivoModelo($patron);

    return array(
        'total' => count($listaDocentes),
        'html' => $this->RenderizarFilasDesdeArreglo($listaDocentes, 0),
    );
}

private function ConstruirFilaDocente($Docente, $numero)
{
        $menciones = !empty($Docente['Menciones']) ? $Docente['Menciones'] . ' ' : '';
        $nombreCompleto = $menciones . $Docente['Nombre'] . ' ' . $Docente['Apaterno'] . ' ' . $Docente['Amaterno'];
        $ciCompleto = $Docente['Ci'] . ($Docente['Complemento'] ? '-' . $Docente['Complemento'] : '') . ' ' . $Docente['Exp'];

        // Verificar si tiene usuario
        $tieneUsuario = !empty($Docente['Usuario']);
        $estadoUsuarioBadge = '';
        $botonUsuario = '';
        $botonBloqueo = '';
        $estadoUsuarioTexto = 'Sin usuario asignado';

        if ($tieneUsuario) {
            $estadoActivo = $Docente['EstadoUsuario'] == '1';
            $estadoUsuarioTexto = $estadoActivo ? 'Activo' : 'Bloqueado';
            $estadoUsuarioBadge = $estadoActivo
                ? '<span class="badge badge-success"><i class="fa fa-unlock"></i> Activo</span>'
                : '<span class="badge badge-danger"><i class="fa fa-lock"></i> Bloqueado</span>';

            // Bloquear/Habilitar el acceso del docente al sistema (no borra ni afecta
            // sus datos academicos, solo su capacidad de iniciar sesion).
            $botonBloqueo = $estadoActivo
                ? '<button type="button" class="btn btn-secondary btn-sm btnBloquearAccesoDocente" title="Bloquear acceso al sistema"
                        data-docente-id="' . $Docente['DocenteID'] . '"
                        data-nombre-completo="' . htmlspecialchars($nombreCompleto) . '"
                        data-nuevo-estado="0">
                        <i class="fa fa-lock"></i>
                    </button>'
                : '<button type="button" class="btn btn-success btn-sm btnBloquearAccesoDocente" title="Habilitar acceso al sistema"
                        data-docente-id="' . $Docente['DocenteID'] . '"
                        data-nombre-completo="' . htmlspecialchars($nombreCompleto) . '"
                        data-nuevo-estado="1">
                        <i class="fa fa-unlock"></i>
                    </button>';
        } else {
            $estadoUsuarioBadge = '<span class="badge badge-warning"><i class="fa fa-exclamation-triangle"></i> Sin usuario</span>';
            $botonUsuario = !UsuarioControladores::PuedeGestionarCuentas('docente') ? '' : '<button
                                data-toggle="modal"
                                data-target="#ModalAsignarUsuarioDocente"
                                type="button"
                                class="btn btn-success btn-sm btnAsignarUsuarioDocente"
                                data-docente-id="' . $Docente['DocenteID'] . '"
                                data-ci="' . $Docente['Ci'] . '"
                                data-ci-completo="' . htmlspecialchars($ciCompleto) . '"
                                data-nombre-completo="' . htmlspecialchars($nombreCompleto) . '"
                                data-nombre-pila="' . htmlspecialchars($Docente['Nombre']) . '"
                                data-correo="' . htmlspecialchars($Docente['Correo'] ? $Docente['Correo'] : '') . '"
                                title="Asignar usuario">
                                <i class="fa fa-user-plus"></i>
                            </button>';
        }

        // Botón "Ver Detalle": agrupa correo, especialidad, cédula, usuario y
        // contraseña en un modal, para no saturar la tabla principal.
        $botonDetalle = '<button type="button" class="btn btn-info btn-sm btnVerDetalleDocente" title="Ver detalle"
                            data-toggle="modal" data-target="#ModalDetalleDocente"
                            data-docente-id="' . $Docente['DocenteID'] . '"
                            data-tiene-usuario="' . ($tieneUsuario ? '1' : '0') . '"
                            data-nombre-completo="' . htmlspecialchars($nombreCompleto) . '"
                            data-ci-completo="' . htmlspecialchars($ciCompleto) . '"
                            data-correo="' . htmlspecialchars($Docente['Correo'] ? $Docente['Correo'] : 'No registrado') . '"
                            data-especialidad="' . htmlspecialchars($Docente['Especialidad'] ?: 'No registrada') . '"
                            data-cedula="' . htmlspecialchars($Docente['CedulaProfesional'] ?: 'No registrada') . '"
                            data-matricula-nacional="' . htmlspecialchars($Docente['MatriculaNacional'] ?: 'No registrada') . '"
                            data-usuario="' . htmlspecialchars($tieneUsuario ? $Docente['Usuario'] : 'No asignado') . '"
                            data-estado-usuario="' . htmlspecialchars($estadoUsuarioTexto) . '">
                            <i class="fa fa-eye"></i>
                        </button>';

        return '<tr>
                <td class="text-center">' . $numero . '</td>
                <td class="text-center"><strong>' . htmlspecialchars($ciCompleto) . '</strong></td>
                <td>' . htmlspecialchars($nombreCompleto) . '</td>
                <td class="text-center">' . htmlspecialchars($Docente['MatriculaNacional'] ?: '-') . '</td>
                <td class="text-center">' . $estadoUsuarioBadge . '</td>
                <td class="text-center">
                    ' . $botonDetalle . '
                    ' . $botonUsuario . '
                    ' . $botonBloqueo . '
                    <button type="button"
                            class="btn btn-warning btn-sm btnEditarDocente"
                            title="Editar"
                            data-toggle="modal"
                            data-target="#ModalEditarDocente"
                            data-docente-id="' . $Docente['DocenteID'] . '"
                            data-ci="' . $Docente['Ci'] . '"
                            data-complemento="' . htmlspecialchars($Docente['Complemento'] ?? '') . '"
                            data-exp="' . htmlspecialchars($Docente['Exp'] ?? '') . '"
                            data-nombre="' . htmlspecialchars($Docente['Nombre'] ?? '') . '"
                            data-apaterno="' . htmlspecialchars($Docente['Apaterno'] ?? '') . '"
                            data-amaterno="' . htmlspecialchars($Docente['Amaterno'] ?? '') . '"
                            data-sexo="' . htmlspecialchars($Docente['Sexo'] ?? '') . '"
                            data-fecha-nacimiento="' . htmlspecialchars($Docente['FechaNacimiento'] ?? '') . '"
                            data-cedula="' . htmlspecialchars($Docente['CedulaProfesional'] ?? '') . '"
                            data-matricula-nacional="' . htmlspecialchars($Docente['MatriculaNacional'] ?? '') . '"
                            data-especialidad="' . htmlspecialchars($Docente['Especialidad'] ?? '') . '"
                            data-menciones="' . htmlspecialchars($Docente['Menciones'] ?? '') . '"
                            data-direccion="' . htmlspecialchars($Docente['Direccion'] ?? '') . '"
                            data-correo="' . htmlspecialchars($Docente['Correo'] ?? '') . '"
                            data-tel="' . htmlspecialchars($Docente['Tel'] ?? '') . '"
                            data-cel="' . htmlspecialchars($Docente['Cel'] ?? '') . '"
                            data-es-extranjero="' . (isset($Docente['EsExtranjero']) ? $Docente['EsExtranjero'] : '0') . '"
                            data-pais="' . htmlspecialchars(isset($Docente['Pais']) ? $Docente['Pais'] : '') . '"
                            data-region="' . htmlspecialchars(isset($Docente['Region']) ? $Docente['Region'] : '') . '">
                        <i class="fa fa-edit"></i>
                    </button>
                    <button type="button"
                            class="btn btn-danger btn-sm btnDarDeBaja"
                            title="Dar de baja"
                            data-docente-id="' . $Docente['DocenteID'] . '"
                            data-nombre-completo="' . htmlspecialchars($nombreCompleto) . '">
                        <i class="fa fa-ban"></i>
                    </button>
                    <button type="button"
                            class="btn btn-dark btn-sm btnEliminarDocente"
                            title="Eliminar registro (solo si no tiene actividad)"
                            data-docente-id="' . $Docente['DocenteID'] . '"
                            data-nombre-completo="' . htmlspecialchars($nombreCompleto) . '">
                        <i class="fa fa-trash"></i>
                    </button>
                </td>
            </tr>';
}
    public function RegistrarDocenteControlador()
    {
       if (isset($_POST["Ci"])) {
        
        // **IMPORTANTE:** Se unifican las claves del array $DatosEstudiante con los 'name' del formulario.
        $DatosDocente = array(
            "Ci"                => htmlspecialchars(trim($_POST['Ci'])),
            "Complemento"       => mb_strtoupper(htmlspecialchars(trim($_POST['Complemento'])), 'UTF-8'),
            "Exp"               => mb_strtoupper(htmlspecialchars(trim($_POST['Exp'] ?? '')), 'UTF-8'),
            "Nombre"            => mb_strtoupper(htmlspecialchars(trim($_POST['Nombre'])), 'UTF-8'),
            "Apaterno"          => mb_strtoupper(htmlspecialchars(trim($_POST['Apaterno'])), 'UTF-8'),
            "Amaterno"          => mb_strtoupper(htmlspecialchars(trim($_POST['Amaterno'])), 'UTF-8'),
            "Sexo"              => $_POST['Sexo'] ?? null, // M, F o vacío (SexoModelo lo normaliza)
            // Opcional: vacía se guarda como NULL (MySQL estricto rechaza '' en una fecha)
            "FechaNacimiento"   => trim($_POST['FechaNacimiento'] ?? '') !== '' ? htmlspecialchars(trim($_POST['FechaNacimiento'])) : null,
            // Ya no es obligatoria; se guarda como NULL si queda vacía (tiene indice
            // UNICO en la BD, y NULL si permite repetirse entre varios docentes,
            // a diferencia de un texto vacio que chocaria con el segundo registro).
            "CedulaProfesional" => !empty(trim($_POST['CedulaProfesional'] ?? '')) ? mb_strtoupper(htmlspecialchars(trim($_POST['CedulaProfesional'])), 'UTF-8') : null,
            "MatriculaNacional" => !empty(trim($_POST['MatriculaNacional'] ?? '')) ? mb_strtoupper(htmlspecialchars(trim($_POST['MatriculaNacional'])), 'UTF-8') : null,
            "Especialidad"      => mb_strtoupper(htmlspecialchars(trim($_POST['Especialidad'])), 'UTF-8'),
            "Menciones"         => self::ProcesarMencionesControlador($_POST['Menciones'] ?? []),
            "Direccion"         => mb_strtoupper(htmlspecialchars(trim($_POST['Direccion'])), 'UTF-8'),
            "Correo"            => htmlspecialchars(trim($_POST['Correo'])), // Correo en minúsculas
            "Tel"               => htmlspecialchars(trim($_POST['Tel'])),
            "Cel"               => htmlspecialchars(trim($_POST['Cel'])),
            "EsExtranjero"      => isset($_POST['EsExtranjero']) && $_POST['EsExtranjero'] == '1' ? 1 : 0,
            "Pais"              => isset($_POST['Pais']) ? mb_strtoupper(htmlspecialchars(trim($_POST['Pais'])), 'UTF-8') : null,
            "Region"            => isset($_POST['Region']) ? mb_strtoupper(htmlspecialchars(trim($_POST['Region'])), 'UTF-8') : null,
        );
        
        
        $Ci = $DatosDocente['Ci'];
        // Asume que la función Buscardocente existe.
        $existe = DocentesModelo::BuscarDocenteModelo($Ci);

        // ¿Se llegó desde Módulos con "Registrar nuevo docente"? Al guardar se vuelve
        // allá con el mismo programa abierto (Módulos lo restaura desde sessionStorage).
        $volverModulos  = ($_POST['volver'] ?? '') === 'modulos';
        $programaVolver = (int)($_POST['volverPrograma'] ?? 0);

        if ($existe == true) {
            self::AvisoRegistroDocente('ERROR!', 'El Docente ya esta registrado en el sistema', 'error', $volverModulos, $programaVolver, false);
        } else {
            // Llama a la función del modelo con el array de datos (si algo falla, igual se avisa)
            try {
                $resultado = DocentesModelo::RegistrarDocenteModelo($DatosDocente);
            } catch (Throwable $e) {
                DocentesModelo::$UltimoError = $e->getMessage();
                error_log('Registrar docente: ' . $e->getMessage());
                $resultado = 'error';
            }

            if ($resultado == 'exitoso') {
                $mensaje = $volverModulos
                    ? 'Se registro al Docente. Ahora puede asignarlo al módulo.'
                    : 'Se registro al Docente';
                self::AvisoRegistroDocente('EXITOSO!', $mensaje, 'success', $volverModulos, $programaVolver, true);
            } else {
                self::AvisoRegistroDocente('ERROR!', 'No se registro al Docente. ' . self::MotivoErrorDocente(), 'error', $volverModulos, $programaVolver, false);
            }
        }
    }
    }

    /**
     * Motivo entendible del último error al guardar un docente (antes solo decía
     * "No se registro al Docente" y no se sabía qué campo fallaba).
     */
    private static function MotivoErrorDocente()
    {
        $error = DocentesModelo::$UltimoError;
        $campos = ['Correo' => 'el correo', 'Direccion' => 'la dirección', 'Nombre' => 'el nombre', 'Apaterno' => 'el apellido paterno',
                   'Amaterno' => 'el apellido materno', 'Tel' => 'el teléfono', 'Cel' => 'el celular', 'Ci' => 'el C.I.',
                   'CedulaProfesional' => 'la cédula profesional', 'MatriculaNacional' => 'la matrícula nacional', 'Region' => 'la región'];
        if (preg_match("/Data too long for column '(\w+)'/", $error, $m)) {
            return 'El campo ' . ($campos[$m[1]] ?? $m[1]) . ' es demasiado largo: acórtelo e intente de nuevo.';
        }
        if (preg_match("/Out of range value for column '(\w+)'/", $error, $m)) {
            return 'El campo ' . ($campos[$m[1]] ?? $m[1]) . ' tiene demasiados dígitos'
                . ($m[1] === 'Cel' ? ' (falta ejecutar en el servidor mantenimiento/docente_celular_extranjero.sql)' : '') . '.';
        }
        if (stripos($error, 'Duplicate entry') !== false && stripos($error, 'CedulaProfesional') !== false) {
            return 'La cédula profesional ya pertenece a otro docente.';
        }
        if (stripos($error, 'FechaNacimiento') !== false) {
            return 'Revise la fecha de nacimiento (si no la conoce, falta ejecutar en el servidor mantenimiento/docente_campos_largos.sql).';
        }
        return 'Revise los datos e intente de nuevo.';
    }

    /**
     * Aviso tras registrar un docente y a dónde se va después.
     * Si vino desde Módulos: con éxito vuelve a Módulos (con su programa); con error
     * se queda en Docentes con el formulario abierto otra vez para corregir.
     */
    private static function AvisoRegistroDocente($titulo, $mensaje, $tipo, $volverModulos, $programaVolver, $exito)
    {
        $destino = 'location.href="docentes";';
        if ($volverModulos) {
            $destino = $exito
                ? 'try { sessionStorage.setItem("programaIDSeleccionado", "' . $programaVolver . '"); } catch (e) {}
                   location.href="modulos";'
                : 'try { sessionStorage.setItem("volverAModulos", "' . $programaVolver . '"); } catch (e) {}
                   location.href="docentes";';
        }
        echo '
            <script src="vistas/recursos/sweetalert.min.js"></script>
            <script>
            swal(' . json_encode($titulo) . ', ' . json_encode($mensaje) . ', ' . json_encode($tipo) . ')
            .then(function () {
                ' . $destino . '
            });
            </script>';
    }
  

    /**
     * Editar Docente
     */
    public function EditarDocenteControlador()
    {
        if (isset($_POST["editarDocente"])) {
            $DatosDocente = array(
                "Ci"                => htmlspecialchars(trim($_POST['editCi'])),
                "Complemento"       => mb_strtoupper(htmlspecialchars(trim($_POST['editComplemento'])), 'UTF-8'),
                "Exp"               => mb_strtoupper(htmlspecialchars(trim($_POST['editExp'] ?? '')), 'UTF-8'),
                "Nombre"            => mb_strtoupper(htmlspecialchars(trim($_POST['editNombre'])), 'UTF-8'),
                "Apaterno"          => mb_strtoupper(htmlspecialchars(trim($_POST['editApaterno'])), 'UTF-8'),
                "Amaterno"          => mb_strtoupper(htmlspecialchars(trim($_POST['editAmaterno'])), 'UTF-8'),
                "Sexo"              => $_POST['editSexo'] ?? null,
                "FechaNacimiento"   => trim($_POST['editFechaNacimiento'] ?? '') !== '' ? htmlspecialchars(trim($_POST['editFechaNacimiento'])) : null,
                "CedulaProfesional" => !empty(trim($_POST['editCedulaProfesional'] ?? '')) ? mb_strtoupper(htmlspecialchars(trim($_POST['editCedulaProfesional'])), 'UTF-8') : null,
                "MatriculaNacional" => !empty(trim($_POST['editMatriculaNacional'] ?? '')) ? mb_strtoupper(htmlspecialchars(trim($_POST['editMatriculaNacional'])), 'UTF-8') : null,
                "Especialidad"      => mb_strtoupper(htmlspecialchars(trim($_POST['editEspecialidad'])), 'UTF-8'),
                "Menciones"         => self::ProcesarMencionesControlador($_POST['editMenciones'] ?? []),
                "Direccion"         => mb_strtoupper(htmlspecialchars(trim($_POST['editDireccion'])), 'UTF-8'),
                "Correo"            => htmlspecialchars(trim($_POST['editCorreo'])), // Correo en minúsculas
                "Tel"               => htmlspecialchars(trim($_POST['editTel'])),
                "Cel"               => htmlspecialchars(trim($_POST['editCel'])),
                "EsExtranjero"      => isset($_POST['editEsExtranjero']) && $_POST['editEsExtranjero'] == '1' ? 1 : 0,
                "Pais"              => isset($_POST['editPais']) ? mb_strtoupper(htmlspecialchars(trim($_POST['editPais'])), 'UTF-8') : null,
                "Region"            => isset($_POST['editRegion']) ? mb_strtoupper(htmlspecialchars(trim($_POST['editRegion'])), 'UTF-8') : null
            );

            try {
                $resultado = DocentesModelo::EditarDocenteModelo($DatosDocente);
            } catch (Throwable $e) {
                DocentesModelo::$UltimoError = $e->getMessage();
                error_log('Editar docente: ' . $e->getMessage());
                $resultado = 'error';
            }

            if ($resultado == 'exitoso') {
                echo '<script src="vistas/recursos/sweetalert.min.js"></script>
                      <script>
                      swal("EXITOSO!", "Datos del docente actualizados correctamente", "success")
                      .then(function () {
                          location.href="docentes";
                      });
                      </script>';
            } else {
                echo '<script src="vistas/recursos/sweetalert.min.js"></script>
                      <script>
                      swal("ERROR!", ' . json_encode('No se pudo actualizar los datos del docente. ' . self::MotivoErrorDocente()) . ', "error")
                      .then(function () {
                          location.href="docentes";
                      });
                      </script>';
            }
        }
    }

    /**
     * Dar de baja a Docente (solo si no tiene módulos asignados)
     */
    public function DarDeBajaDocenteControlador()
    {
        if (isset($_POST["darDeBajaDocente"])) {
            $docenteID = intval($_POST['docenteID']);

            // Verificar si tiene módulos asignados
            $tieneModulos = DocentesModelo::VerificarModulosAsignadosModelo($docenteID);

            if ($tieneModulos) {
                echo '<script src="vistas/recursos/sweetalert.min.js"></script>
                      <script>
                      swal("NO SE PUEDE DAR DE BAJA!", "Este docente tiene módulos asignados actualmente. Debe reasignar o desactivar los módulos primero.", "warning")
                      .then(function () {
                          location.href="docentes";
                      });
                      </script>';
            } else {
                $resultado = DocentesModelo::DarDeBajaDocenteModelo($docenteID);

                if ($resultado == 'exitoso') {
                    echo '<script src="vistas/recursos/sweetalert.min.js"></script>
                          <script>
                          swal("EXITOSO!", "Docente dado de baja correctamente", "success")
                          .then(function () {
                              location.href="docentes";
                          });
                          </script>';
                } else {
                    echo '<script src="vistas/recursos/sweetalert.min.js"></script>
                          <script>
                          swal("ERROR!", "No se pudo dar de baja al docente", "error")
                          .then(function () {
                              location.href="docentes";
                          });
                          </script>';
                }
            }
        }
    }

    /**
     * Bloquear o habilitar el acceso al sistema (login) de un Docente, sin
     * afectar sus datos academicos ni la asignacion de modulos.
     */
    public function CambiarEstadoUsuarioDocenteControlador()
    {
        if (isset($_POST["cambiarEstadoUsuarioDocente"])) {
            $docenteID = intval($_POST['docenteID']);
            $nuevoEstado = intval($_POST['nuevoEstado']) === 1 ? 1 : 0;

            $resultado = UsuarioModelos::CambiarEstadoUsuarioDocenteModelo($docenteID, $nuevoEstado);
            $accionTexto = $nuevoEstado === 1 ? 'habilitado' : 'bloqueado';

            if ($resultado == 'exitoso') {
                echo '<script src="vistas/recursos/sweetalert.min.js"></script>
                      <script>
                      swal("EXITOSO!", "Acceso al sistema ' . $accionTexto . ' correctamente", "success")
                      .then(function () {
                          location.href="docentes";
                      });
                      </script>';
            } else {
                echo '<script src="vistas/recursos/sweetalert.min.js"></script>
                      <script>
                      swal("ERROR!", "No se pudo cambiar el acceso del docente", "error")
                      .then(function () {
                          location.href="docentes";
                      });
                      </script>';
            }
        }
    }

    /**
     * Eliminar físicamente a un docente registrado por error. Solo procede
     * si no tiene módulos ni cursos asignados; en ese caso se bloquea y se
     * sugiere "Dar de baja" en su lugar.
     */
    public function EliminarDocenteControlador()
    {
        if (isset($_POST["eliminarDocente"])) {
            $docenteID = intval($_POST['docenteID']);

            $resultado = DocentesModelo::EliminarDocenteModelo($docenteID);

            if ($resultado['status'] == 'exitoso') {
                echo '<script src="vistas/recursos/sweetalert.min.js"></script>
                      <script>
                      swal("EXITOSO!", "' . $resultado['mensaje'] . '", "success")
                      .then(function () {
                          location.href="docentes";
                      });
                      </script>';
            } else {
                echo '<script src="vistas/recursos/sweetalert.min.js"></script>
                      <script>
                      swal("NO SE PUEDE ELIMINAR!", "' . $resultado['mensaje'] . '", "warning")
                      .then(function () {
                          location.href="docentes";
                      });
                      </script>';
            }
        }
    }

}
