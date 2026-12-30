<?php
class EstudiantesControladores
{ 
    /**
     * Celda "Profesión" de la lista: la profesión, o el aviso de lo que quedó para
     * registrar después (profesión y/o universidad con fecha de egreso).
     */
    private static function CeldaFormacion(array $e)
    {
        $html = !empty($e['NombreProfesion'])
            ? htmlspecialchars($e['NombreProfesion'])
            : '<span class="badge badge-warning" title="Se eligió &quot;Registrar después&quot;: complételo con Editar">⏳ Profesión por registrar</span>';
        if (empty($e['IdUniversidad']) || empty($e['FechaEgreso'])) {
            $html .= '<br><span class="badge badge-warning" title="Falta la universidad o la fecha de egreso: complételo con Editar">⏳ Universidad / egreso por registrar</span>';
        }
        return $html;
    }

    public function ListaEstudianteControladores()
    {
        $Listae = EstudiantesModelos::ListaEstudianteActivoModelo();
        $contador = 0;

        foreach ($Listae as $Estudiante) {
            $contador++;

            $nombreCompleto = $Estudiante['Apaterno'] . ' ' . $Estudiante['Amaterno'] . ' ' . $Estudiante['Nombre'];
            $ciCompleto = $Estudiante['Ci'] . ($Estudiante['Complemento'] ? '-' . $Estudiante['Complemento'] : '') . ' ' . $Estudiante['Exp'];

            // Verificar si tiene usuario
            $tieneUsuario = !empty($Estudiante['Usuario']);
            $estadoUsuarioBadge = '';
            $botonUsuario = '';
            $botonBloqueo = '';

            if ($tieneUsuario) {
                $estadoActivo = $Estudiante['EstadoUsuario'] == '1';
                $estadoUsuarioBadge = $estadoActivo
                    ? '<span class="badge badge-success"><i class="fa fa-check"></i> ' . $Estudiante['Usuario'] . '</span>'
                    : '<span class="badge badge-danger"><i class="fa fa-times"></i> ' . $Estudiante['Usuario'] . ' (Inactivo)</span>';
                $botonUsuario = '';

                // Bloquear/Habilitar el acceso del estudiante al sistema (no borra ni
                // afecta sus datos academicos, solo su capacidad de iniciar sesion).
                $botonBloqueo = $estadoActivo
                    ? '<button type="button" class="btn btn-secondary btn-sm btnBloquearAccesoEstudiante" title="Bloquear acceso al sistema"
                            data-estudiante-id="' . $Estudiante['EstudianteID'] . '"
                            data-nombre-completo="' . htmlspecialchars($nombreCompleto) . '"
                            data-nuevo-estado="0">
                            <i class="fa fa-lock"></i>
                        </button>'
                    : '<button type="button" class="btn btn-success btn-sm btnBloquearAccesoEstudiante" title="Habilitar acceso al sistema"
                            data-estudiante-id="' . $Estudiante['EstudianteID'] . '"
                            data-nombre-completo="' . htmlspecialchars($nombreCompleto) . '"
                            data-nuevo-estado="1">
                            <i class="fa fa-unlock"></i>
                        </button>';
            } else {
                $estadoUsuarioBadge = '<span class="badge badge-warning"><i class="fa fa-exclamation-triangle"></i> Sin usuario</span>';
                $botonUsuario = !UsuarioControladores::PuedeGestionarCuentas('estudiante') ? '' : '<button
                                    data-toggle="modal"
                                    data-target="#ModalAsignarUsuario"
                                    type="button"
                                    class="btn btn-success btn-sm btnAsignarUsuario"
                                    data-estudiante-id="' . $Estudiante['EstudianteID'] . '"
                                    data-ci="' . $Estudiante['Ci'] . '"
                                    data-ci-completo="' . $ciCompleto . '"
                                    data-nombre-completo="' . $nombreCompleto . '"
                                    data-nombre-pila="' . $Estudiante['Nombre'] . '"
                                    data-correo="' . ($Estudiante['Correo'] ? $Estudiante['Correo'] : '') . '"
                                    title="Asignar usuario">
                                    <i class="fa fa-user-plus"></i> Asignar
                                </button>';
            }

            $botonEditar = '<button
                                type="button"
                                class="btn btn-primary btn-sm btnEditarEstudiante"
                                data-estudiante-id="' . $Estudiante['EstudianteID'] . '"
                                title="Editar datos del estudiante">
                                <i class="fa fa-pencil-alt"></i>
                            </button>';

            // Solo para estudiantes registrados por error (sin actividad real):
            // el backend verifica dependencias antes de borrar.
            $botonEliminar = '<button
                                type="button"
                                class="btn btn-danger btn-sm btnEliminarEstudiante"
                                data-estudiante-id="' . $Estudiante['EstudianteID'] . '"
                                data-nombre-completo="' . htmlspecialchars($nombreCompleto) . '"
                                title="Eliminar registro (solo si no tiene actividad)">
                                <i class="fa fa-trash"></i>
                            </button>';

            // Botón "Ver Detalle": agrupa correo, profesión, celular, usuario y
            // contraseña en un modal, igual que en Docentes.
            $estadoUsuarioTexto = !$tieneUsuario ? 'Sin usuario asignado' : ($Estudiante['EstadoUsuario'] == '1' ? 'Activo' : 'Bloqueado');
            $botonDetalle = '<button type="button" class="btn btn-info btn-sm btnVerDetalleEstudiante" title="Ver detalle"
                                data-toggle="modal" data-target="#ModalDetalleEstudiante"
                                data-estudiante-id="' . $Estudiante['EstudianteID'] . '"
                                data-tiene-usuario="' . ($tieneUsuario ? '1' : '0') . '"
                                data-nombre-completo="' . htmlspecialchars($nombreCompleto) . '"
                                data-ci-completo="' . htmlspecialchars($ciCompleto) . '"
                                data-correo="' . htmlspecialchars($Estudiante['Correo'] ? $Estudiante['Correo'] : 'No registrado') . '"
                                data-profesion="' . htmlspecialchars($Estudiante['NombreProfesion'] ?: 'No registrada') . '"
                                data-celular="' . htmlspecialchars($Estudiante['Celular'] ?: 'No registrado') . '"
                                data-usuario="' . htmlspecialchars($tieneUsuario ? $Estudiante['Usuario'] : 'No asignado') . '"
                                data-estado-usuario="' . htmlspecialchars($estadoUsuarioTexto) . '">
                                <i class="fa fa-eye"></i>
                            </button>';

            echo '<tr>
                    <td class="text-center">' . $contador . '</td>
                    <td class="text-center"><strong>' . $ciCompleto . '</strong></td>
                    <td>' . $nombreCompleto . '</td>
                    <td>' . self::CeldaFormacion($Estudiante) . '</td>
                    <td>' . ($Estudiante['Correo'] ? $Estudiante['Correo'] : '<span class="text-muted">No registrado</span>') . '</td>
                    <td class="text-center">' . $Estudiante['Celular'] . '</td>
                    <td class="text-center">' . $estadoUsuarioBadge . '</td>
                    <td class="text-center">' . $botonDetalle . ' ' . $botonEditar . ' ' . $botonUsuario . ' ' . $botonBloqueo . ' ' . $botonEliminar . '</td>
                  </tr>';
        }
    }

    public function ListarEstudiantesProgramasControladores()
    {
        $ListaEstudiantes = EstudiantesModelos::ListarEstudianteProgramaModelo();

        foreach ($ListaEstudiantes as $Estudiante) {
            echo '<tr>
                    <td WIDTH="30" HEIGHT="30">' . $Estudiante['EstudianteID'] . '</td>
                    <td>' . $Estudiante['Ci'] . ' ' . $Estudiante['Complemento'] . ' ' . $Estudiante['Exp'] . '</td>
                    <td>' . $Estudiante['Nombre'] . ' ' . $Estudiante['Apaterno'] . ' ' . $Estudiante['Amaterno'] . '</td>
                  
                    <td>' . $Estudiante['Celular'] . ' / ' . $Estudiante['Telefono'] . '</td>
                    <td>' . $Estudiante['NombrePrograma'] . '</td>
                    <td>' . $Estudiante['FechaInscripcion'] . '</td>
                  </tr>';
        }
    }

  // Formulario "Nuevo Estudiante" (página Estudiantes). Todo va dentro de try: si algo falla
  // (p. ej. MySQL estricto en el servidor), se avisa en lugar de cortar la página a la mitad,
  // que quedaba sin buscador ni tabla y sin guardar.
  public function RegistarEstudianteControlador()
  {
      if (!isset($_POST['Ci'])) return;
      try {
          $this->RegistrarNuevoEstudiante();
      } catch (Throwable $e) {
          error_log('RegistarEstudianteControlador: ' . $e->getMessage());
          self::AvisoErrorNuevoEstudiante('No se pudo guardar al estudiante por un error del sistema. Intente de nuevo; si se repite, avise al administrador.');
      }
  }

  /**
   * Error al registrar: se avisa y, al cerrar el aviso, se vuelve a abrir el formulario con lo
   * que se había escrito (antes se recargaba la página y había que llenar todo otra vez).
   */
  private static function AvisoErrorNuevoEstudiante($mensaje)
  {
      $ids = ['Ci' => 'inputCi', 'Complemento' => 'inputComplemento', 'Exp' => 'selectExpedido', 'Nombre' => 'inputNombres',
          'Apaterno' => 'apaterno', 'Amaterno' => 'amaterno', 'Sexo' => 'Sexo', 'FechaNacimiento' => 'fechaNacimiento', 'Edad' => 'Edad',
          'Lugarn' => 'Lugarn', 'Correo' => 'emailInput', 'IdProfesion' => 'IdProfesion', 'Trabajo' => 'Trabajo',
          'Direccion' => 'direccionInput', 'Telefono' => 'inputTelefono', 'Celular' => 'inputCelular',
          'IdUniversidad' => 'IdUniversidad', 'FechaEgreso' => 'FechaEgreso'];
      $valores = [];
      foreach ($ids as $campo => $id) {
          $valores[$id] = mb_substr(trim((string) ($_POST[$campo] ?? '')), 0, 200);
      }
      $json = json_encode(['mensaje' => (string) $mensaje, 'valores' => $valores],
          JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
      echo '<script src="vistas/recursos/sweetalert.min.js"></script>
            <script>
            (function () {
                var d = ' . $json . ';
                // al recargar (F5) no se vuelve a enviar el formulario
                if (window.history && history.replaceState) history.replaceState(null, "", location.href);
                function reabrir() {
                    Object.keys(d.valores).forEach(function (id) {
                        var el = document.getElementById(id);
                        if (el && d.valores[id] !== "") { el.value = d.valores[id]; if (window.jQuery) jQuery(el).trigger("change"); }
                    });
                    if (window.jQuery) jQuery("#ModalInsertarEstudiante").modal("show");
                }
                swal("No se guardó", d.mensaje, "error").then(function () {
                    // el formulario se vuelve a abrir cuando la página ya cargó del todo
                    if (document.readyState === "complete") setTimeout(reabrir, 200);
                    else window.addEventListener("load", function () { setTimeout(reabrir, 200); });
                });
            })();
            </script>';
  }

  private function RegistrarNuevoEstudiante()
  {
    if (isset($_POST["Ci"])) {

        // Profesión, universidad y egreso (admiten "Registrar después")
        $formacion = EstudiantesModelos::DatosFormacionModelo($_POST);
        if ($formacion['error'] !== null) {
            self::AvisoErrorNuevoEstudiante($formacion['error']);
            return;
        }

        $DatosEstudiante = array(
            "Ci"              => htmlspecialchars(trim($_POST['Ci'])),
            "Complemento"     => mb_strtoupper(htmlspecialchars(trim($_POST['Complemento'])), 'UTF-8'),
            "Exp"             => mb_strtoupper(htmlspecialchars(trim($_POST['Exp'])), 'UTF-8'),
            "Nombre"          => mb_strtoupper(htmlspecialchars(trim($_POST['Nombre'])), 'UTF-8'),
            "Apaterno"        => mb_strtoupper(htmlspecialchars(trim($_POST['Apaterno'])), 'UTF-8'),
            "Amaterno"        => mb_strtoupper(htmlspecialchars(trim($_POST['Amaterno'])), 'UTF-8'),
            "Sexo"            => $_POST['Sexo'] ?? null, // M, F o vacío (SexoModelo lo normaliza)
            "FechaNacimiento" => htmlspecialchars(trim($_POST['FechaNacimiento'])),
            "Edad"            => (int)htmlspecialchars(trim($_POST['Edad'])),
            "Lugarn"          => mb_strtoupper(htmlspecialchars(trim($_POST['Lugarn'])), 'UTF-8'),
            "Correo"          => strtolower(htmlspecialchars(trim($_POST['Correo']))), // Correo en minúsculas
            "IdProfesion"     => $formacion['IdProfesion'],
            "Trabajo"         => mb_strtoupper(htmlspecialchars(trim($_POST['Trabajo'])), 'UTF-8'),
            "Direccion"       => mb_strtoupper(htmlspecialchars(trim($_POST['Direccion'])), 'UTF-8'),
            "Telefono"        => htmlspecialchars(trim($_POST['Telefono'])),
            "Celular"         => htmlspecialchars(trim($_POST['Celular'])),
            "IdUniversidad"   => $formacion['IdUniversidad'],
            "FechaEgreso"     => $formacion['FechaEgreso'],
        );

            $ciestudiante = $DatosEstudiante['Ci'];
        $existe = EstudiantesModelos::BuscarEstudianteModelo($ciestudiante);

        if ($existe) {
            self::AvisoErrorNuevoEstudiante(EstudiantesModelos::MotivoDatoRepetidoModelo($ciestudiante, null) ?? 'El estudiante ya está registrado en el sistema');
            return;
        }

        try {
            $resultado = EstudiantesModelos::RegistrarEstudianteModelo($DatosEstudiante);
        } catch (Throwable $e) {
            // Sin esto, un error de MySQL cortaba la página a la mitad (sin buscador ni tabla)
            error_log('RegistarEstudianteControlador: ' . $e->getMessage());
            $resultado = 'Error de la base de datos. Revise que los datos no sean demasiado largos e intente de nuevo.';
        }

        if ($resultado === 'exitoso') {
            echo '<script src="vistas/recursos/sweetalert.min.js"></script>
                  <script>
                  swal("EXITOSO!", "Se registro al estudiante", "success")
                  .then(function () { location.href="estudiantes"; });
                  </script>';
        } else {
            self::AvisoErrorNuevoEstudiante('No se registró al estudiante: ' . $resultado);
        }
    }
}
  public function RegistarEstudianteControlador2()
{
  
    if (isset($_POST["Ci"])) {

        // Página a la que se debe regresar tras procesar el formulario (por defecto 'inscripcion')
        $paginaRedirect = isset($_POST['paginaRedirect'])
            ? preg_replace('/[^a-zA-Z0-9_-]/', '', $_POST['paginaRedirect'])
            : 'inscripcion';
        if ($paginaRedirect === '') {
            $paginaRedirect = 'inscripcion';
        }

        // Validaciones mínimas
        if (empty($_POST["IdProfesion"]) || !is_numeric($_POST["IdProfesion"])) {
            echo '<script src="vistas/recursos/sweetalert.min.js"></script>
                  <script>
                  swal("ERROR!", "Seleccione una profesión válida", "error")
                  .then(function () { location.href="' . $paginaRedirect . '"; });
                  </script>';
            return;
        }

        $errorEgreso = EstudiantesModelos::ValidarDatosEgresoModelo($_POST['IdUniversidad'] ?? '', $_POST['FechaEgreso'] ?? '', $_POST['FechaNacimiento'] ?? '');
        if ($errorEgreso !== null) {
            echo '<script src="vistas/recursos/sweetalert.min.js"></script>
                  <script>
                  swal("ERROR!", "' . addslashes($errorEgreso) . '", "error")
                  .then(function () { location.href="' . $paginaRedirect . '"; });
                  </script>';
            return;
        }

        $DatosEstudiante = array(
            "Ci"              => htmlspecialchars(trim($_POST['Ci'])),
            "Complemento"     => mb_strtoupper(htmlspecialchars(trim($_POST['Complemento'])), 'UTF-8'),
            "Exp"             => mb_strtoupper(htmlspecialchars(trim($_POST['Exp'])), 'UTF-8'),
            "Nombre"          => mb_strtoupper(htmlspecialchars(trim($_POST['Nombre'])), 'UTF-8'),
            "Apaterno"        => mb_strtoupper(htmlspecialchars(trim($_POST['Apaterno'])), 'UTF-8'),
            "Amaterno"        => mb_strtoupper(htmlspecialchars(trim($_POST['Amaterno'])), 'UTF-8'),
            "Sexo"            => $_POST['Sexo'] ?? null, // M, F o vacío (SexoModelo lo normaliza)
            "FechaNacimiento" => htmlspecialchars(trim($_POST['FechaNacimiento'])),
            "Edad"            => (int)htmlspecialchars(trim($_POST['Edad'])),
            "Lugarn"          => mb_strtoupper(htmlspecialchars(trim($_POST['Lugarn'])), 'UTF-8'),
            "Correo"          => strtolower(htmlspecialchars(trim($_POST['Correo']))), // Correo en minúsculas
            "IdProfesion"     => (int)$_POST["IdProfesion"],
            "Trabajo"         => mb_strtoupper(htmlspecialchars(trim($_POST['Trabajo'])), 'UTF-8'),
            "Direccion"       => mb_strtoupper(htmlspecialchars(trim($_POST['Direccion'])), 'UTF-8'),
            "Telefono"        => htmlspecialchars(trim($_POST['Telefono'])),
            "Celular"         => htmlspecialchars(trim($_POST['Celular'])),
            "IdUniversidad"   => (!empty($_POST['IdUniversidad']) && is_numeric($_POST['IdUniversidad'])) ? (int)$_POST['IdUniversidad'] : null,
            "FechaEgreso"     => !empty($_POST['FechaEgreso']) ? htmlspecialchars(trim($_POST['FechaEgreso'])) : null,
        );

            $ciestudiante = $DatosEstudiante['Ci']; 
        $existe = EstudiantesModelos::BuscarEstudianteModelo($ciestudiante);

        if ($existe) {
            echo '<script src="vistas/recursos/sweetalert.min.js"></script>
                  <script>
                  swal("ERROR!", "' . addslashes(EstudiantesModelos::MotivoDatoRepetidoModelo($ciestudiante, null) ?? 'El estudiante ya está registrado en el sistema') . '", "error")
                  .then(function () { location.href="' . $paginaRedirect . '"; });
                  </script>';
            return;
        }

        // Verificar que la profesión existe en la tabla profesion (previene FK fail)
        $existeProf = ProfesionModelos::ObtenerPorId($DatosEstudiante['IdProfesion']);
        if (!$existeProf) {
            echo '<script src="vistas/recursos/sweetalert.min.js"></script>
                  <script>
                  swal("ERROR!", "Profesión no válida (no existe)", "error")
                  .then(function () { location.href="' . $paginaRedirect . '"; });
                  </script>';
            return;
        }

        try {
            $resultado = EstudiantesModelos::RegistrarEstudianteModelo($DatosEstudiante);
        } catch (Throwable $e) {
            // un error de MySQL ya no corta la página a la mitad
            error_log('RegistarEstudianteControlador2: ' . $e->getMessage());
            $resultado = 'error del sistema. Intente de nuevo; si se repite, avise al administrador.';
        }

        if ($resultado === 'exitoso') {
            // Se incluye el CI en la URL de retorno para que la página de origen
            // pueda preseleccionar automáticamente al estudiante recién creado.
            $redirectUrl = $paginaRedirect . '?nuevoEstudianteCi=' . urlencode($DatosEstudiante['Ci']);
            echo '<script src="vistas/recursos/sweetalert.min.js"></script>
                  <script>
                  swal("EXITOSO!", "Se registro al estudiante", "success")
                  .then(function () { location.href="' . $redirectUrl . '"; });
                  </script>';
        } else {
            // Si $resultado trae mensaje de error, mostrarlo (útil para debugging)
            $msg = addslashes($resultado);
            echo '<script src="vistas/recursos/sweetalert.min.js"></script>
                  <script>
                  swal("ERROR!", "No se registro al estudiante: ' . $msg . '", "error")
                  .then(function () { location.href="' . $paginaRedirect . '"; });
                  </script>';
        }
    }
}


    public function EstudianteActivoControlador()
    {
        $TraerListaEstudianteActivo = EstudiantesModelos::ListaEstudianteActivoModelo();

        foreach ($TraerListaEstudianteActivo as $value) {
            echo '<option value="' . $value["EstudianteID"] . '">' .
                 $value["Ci"] . ' -> ' . $value["Nombre"] . ' ' .
                 $value["Apaterno"] . ' ' . $value["Amaterno"] .
                 '</option>';
        }
    }

  

    public function EstadoEstudianteControlador()
    {
        if (isset($_POST["Ci"])) {

            $idusr = $_POST["Ci"];

            // ❗ CORREGIDO: antes usabas $Ci (NO existe)
            $ed = UsuarioModelos::CambiarEstadoUsuario($idusr);

            if ($ed == 'exitoso') {
                echo '<script src="vistas/recursos/sweetalert.min.js"></script>
                      <script>
                      swal("EXITOSO!", "El usuario ya no tiene acceso al sistema", "success")
                      .then(function () { location.href="usuario"; });
                      </script>';
                     
            } else {
                echo '<script src="vistas/recursos/sweetalert.min.js"></script>
                      <script>
                      swal("ERROR!", "No se realizo el cambio", "error")
                      .then(function () { location.href="usuario"; });
                      </script>';
            }
        }
    }

    /**
     * Bloquear o habilitar el acceso al sistema (login) de un Estudiante, sin
     * afectar sus datos academicos ni sus inscripciones/pagos.
     */
    public function CambiarEstadoUsuarioEstudianteControlador()
    {
        if (isset($_POST["cambiarEstadoUsuarioEstudiante"])) {
            $estudianteID = intval($_POST['estudianteID']);
            $nuevoEstado = intval($_POST['nuevoEstado']) === 1 ? 1 : 0;

            $resultado = UsuarioModelos::CambiarEstadoUsuarioEstudianteModelo($estudianteID, $nuevoEstado);
            $accionTexto = $nuevoEstado === 1 ? 'habilitado' : 'bloqueado';

            if ($resultado == 'exitoso') {
                echo '<script src="vistas/recursos/sweetalert.min.js"></script>
                      <script>
                      swal("EXITOSO!", "Acceso al sistema ' . $accionTexto . ' correctamente", "success")
                      .then(function () {
                          location.href="estudiantes";
                      });
                      </script>';
            } else {
                echo '<script src="vistas/recursos/sweetalert.min.js"></script>
                      <script>
                      swal("ERROR!", "No se pudo cambiar el acceso del estudiante", "error")
                      .then(function () {
                          location.href="estudiantes";
                      });
                      </script>';
            }
        }
    }

    /**
     * Eliminar físicamente a un estudiante registrado por error. Solo
     * procede si no tiene actividad real (inscripciones, planes de pago,
     * notas u órdenes de pago confirmadas); las órdenes sin confirmar se
     * borran de paso. Si tiene actividad real, se bloquea y se sugiere
     * "Dar de baja" en su lugar.
     */
    public function EliminarEstudianteControlador()
    {
        if (isset($_POST["eliminarEstudiante"])) {
            $estudianteID = intval($_POST['estudianteID']);

            $resultado = EstudiantesModelos::EliminarEstudianteModelo($estudianteID);

            if ($resultado['status'] == 'exitoso') {
                echo '<script src="vistas/recursos/sweetalert.min.js"></script>
                      <script>
                      swal("EXITOSO!", "' . $resultado['mensaje'] . '", "success")
                      .then(function () {
                          location.href="estudiantes";
                      });
                      </script>';
            } else {
                echo '<script src="vistas/recursos/sweetalert.min.js"></script>
                      <script>
                      swal("NO SE PUEDE ELIMINAR!", "' . $resultado['mensaje'] . '", "warning")
                      .then(function () {
                          location.href="estudiantes";
                      });
                      </script>';
            }
        }
    }
}


class ProfesionControlador {
    public function ListaProfesionControlador() {
        $ListaProfesion = ProfesionModelos::ListaprofesionModelos();

        if ($ListaProfesion && count($ListaProfesion) > 0) {
            foreach ($ListaProfesion as $value) {
                // value debe ser el ID
                echo '<option value="'.$value["IdProfesion"].'">'.$value["NombreProfesion"].'</option>';
            }
        } else {
            echo '<option value="">⚠️ No se encontraron profesiones</option>';
        }
    }
}

class UniversidadControlador {
    // data-tipo en cada <option> permite mostrar el tipo (pública/privada/...)
    // en el formulario sin otra consulta, apenas se selecciona la universidad.
    public function ListaUniversidadControlador() {
        $ListaUniversidad = UniversidadModelos::ListarUniversidadesModelo();

        if ($ListaUniversidad && count($ListaUniversidad) > 0) {
            foreach ($ListaUniversidad as $value) {
                echo '<option value="' . $value["IdUniversidad"] . '" data-tipo="' . $value["TipoUniversidad"] . '">'
                    . htmlspecialchars($value["NombreUniversidad"]) . '</option>';
            }
        } else {
            echo '<option value="">⚠️ No se encontraron universidades</option>';
        }
    }
}
