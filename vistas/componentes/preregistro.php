<?php
$Validar = new FuncionesControladores();
$Validar->ValidarSessionControlador();
date_default_timezone_set("America/La_Paz");

// Incluir controlador
require_once 'controladores/ordenpago.controlador.php';

// Procesar formulario (usa el mismo backend de preregistro: Estado = PENDIENTE, sin voucher)
$ordenPago = new OrdenPagoControladores();
$ordenPago->RegistrarOrdenPagoControlador();

// Cargar la tabla de preregistros pendientes directamente desde el servidor,
// para que se vea de una vez aunque el AJAX del navegador falle por algún motivo.
$listaPreregistrosInicial = (new OrdenPagoControladores())->ListarPreregistrosControlador();

// Sedes disponibles, para filtrar el select de programa en el PASO 2
$sedesDisponibles = ProgramasModelos::ListarSedesModelo();

// Profesiones disponibles, para el formulario de datos del estudiante en el PASO 1
$listaProfesionesInicial = ProfesionModelos::ListaprofesionModelos();

// Universidades disponibles (universidad de egreso), para el mismo formulario del PASO 1
$listaUniversidadesInicial = UniversidadModelos::ListarUniversidadesModelo();

function PintarFilaPreregistro($pr)
{
    $nombreCompleto = trim(($pr['Apaterno'] ?? '') . ' ' . ($pr['Amaterno'] ?? '') . ' ' . ($pr['Nombre'] ?? ''));

    $fechaCorta = !empty($pr['FechaGeneracion']) ? date('d/m/Y', strtotime($pr['FechaGeneracion'])) : '';

    $html = '<tr>';
    $html .= '<td class="text-center">' . (int)$pr['IdOrdenPago'] . '</td>';
    $html .= '<td>' . htmlspecialchars($nombreCompleto) . '</td>';
    $html .= '<td>' . htmlspecialchars($pr['Ci'] ?? '') . '</td>';
    $html .= '<td>' . htmlspecialchars($pr['NombrePrograma'] . ' (' . $pr['CodigoPrograma'] . ')') . '</td>';
    $html .= '<td>' . htmlspecialchars($pr['Sede'] ?? '') . '</td>';
    $html .= '<td>' . htmlspecialchars($fechaCorta) . '</td>';
    $html .= '<td class="text-center"><div class="acciones-preregistro">';
    $html .= '<button type="button" class="btn btn-accion btn-info btn-ver-detalle-preregistro" data-id="' . (int)$pr['IdOrdenPago'] . '" title="Ver Detalle"><i class="fa fa-eye"></i></button>';
    $html .= '<button type="button" class="btn btn-accion-texto btn-success btn-generar-orden" data-id="' . (int)$pr['IdOrdenPago'] . '" title="Generar Orden de Pago"><i class="fa fa-file-invoice"></i> Generar Orden</button>';
    $html .= '<a href="inscripcion?orden=' . (int)$pr['IdOrdenPago'] . '" class="btn btn-accion-texto btn-primary btn-validar-voucher" title="Validar el voucher en Inscripción"><i class="fa fa-check-circle"></i> Validar</a>';
    $html .= '<button type="button" class="btn btn-accion btn-warning btn-editar-preregistro" data-id="' . (int)$pr['IdOrdenPago'] . '" data-pagocompleto="' . (int)($pr['pagoCompleto'] ?? 0) . '" title="Editar"><i class="fa fa-edit"></i></button>';
    $html .= '<button type="button" class="btn btn-accion btn-danger btn-anular-preregistro" data-id="' . (int)$pr['IdOrdenPago'] . '" title="Anular"><i class="fa fa-trash"></i></button>';
    $html .= '</div></td></tr>';

    return $html;
}
?>

<body class="kt-page--loading-enabled kt-page--loading kt-quick-panel--right kt-demo-panel--right
kt-offcanvas-panel--right kt-header--fixed kt-header--minimize-menu kt-header-mobile--fixed
kt-subheader--enabled kt-subheader--transparent kt-aside--enabled kt-aside--left
kt-aside--fixed kt-page--loading">

  <!-- Header Mobile -->
  <div id="kt_header_mobile" class="kt-header-mobile kt-header-mobile--fixed">
    <div class="kt-header-mobile__logo">
      <a href="demo9/index.html">
        <img alt="<?php echo htmlspecialchars(InstitucionModelo::NombreSistema()); ?>" src="<?php echo InstitucionModelo::LogoUrl('LOGO_SISTEMA'); ?>" height="36" />
      </a>
    </div>
    <div class="kt-header-mobile__toolbar">
      <button class="kt-header-mobile__toolbar-toggler kt-header-mobile__toolbar-toggler--left" id="kt_aside_mobile_toggler">
        <span></span>
      </button>
      <button class="kt-header-mobile__toolbar-toggler" id="kt_header_mobile_toggler">
        <span></span>
      </button>
      <button class="kt-header-mobile__toolbar-topbar-toggler" id="kt_header_mobile_topbar_toggler">
        <i class="flaticon-more-1"></i>
      </button>
    </div>
  </div>
  <!-- End Header Mobile -->

  <div class="kt-grid kt-grid--hor kt-grid--root" style="background-color: #EAEAEA; font-size:12pt;">
    <div class="kt-grid__item kt-grid__item--fluid kt-grid kt-grid--ver kt-page">
      <div class="kt-grid__item kt-grid__item--fluid kt-grid kt-grid--hor kt-wrapper" id="kt_wrapper">

        <?php
          $NavBar = new FuncionesControladores();
          $NavBar->NavBarControlador();
        ?>

        <button class="kt-aside-close" id="kt_aside_close_btn">
          <i class="la la-close"></i>
        </button>

        <?php
          $Sidebar = new FuncionesControladores();
          $Sidebar->SidebarControlador();
        ?>

        <!-- Cuerpo principal -->
        <div class="kt-body kt-grid__item kt-grid__item--fluid kt-grid kt-grid--hor kt-grid--stretch" id="kt_body">
          <div class="kt-content kt-grid__item kt-grid__item--fluid kt-grid kt-grid--hor" id="kt_content">

            <!-- Subheader -->
            <div class="kt-subheader kt-grid__item" id="kt_subheader">
              <div class="kt-container">
                <div class="kt-subheader__main">
                  <h2>NUEVO PRE-REGISTRO</h2>
                  <span class="kt-subheader__separator kt-hidden"></span>
                  <div class="kt-subheader__breadcrumbs">
                    <a href="#" class="kt-subheader__breadcrumbs-home"><i class="flaticon2-shelter"></i></a>
                    <span class="kt-subheader__breadcrumbs-separator"></span>
                    <a href="#" class="kt-subheader__breadcrumbs-link">
                      <h3>GENERAR ORDEN DE PAGO DE MATRÍCULA</h3>
                    </a>
                  </div>
                </div>
                <div class="kt-subheader__toolbar">
                  <div class="kt-subheader__wrapper">
                    <div id="lafecha" style="font-size:13pt"></div>
                  </div>
                </div>
              </div>
            </div>

            <!-- Contenido principal -->
            <div class="kt-container kt-grid__item kt-grid__item--fluid">
              <div class="row">
                <div class="col-lg-12">

                  

                  <form method="POST" id="formPreregistro">

                  <!-- Campos que viajan por todo el asistente, sin importar el modal visible -->
                  <input type="hidden" name="idcliente" id="selectedEstudianteID" value="">
                  <input type="hidden" name="costoTotalPrograma" id="costoTotalPrograma" value="0">
                  <input type="hidden" name="costoMatriculaPrograma" id="costoMatriculaPrograma" value="0">
                  <input type="hidden" name="montoAPagar" id="montoAPagar" value="0">
                  <input type="hidden" name="pagoCompleto" value="0">
                  <input type="hidden" name="paginaRedirect" value="preregistro">

                  <!-- Punto de entrada del asistente: reemplaza el formulario largo en pantalla -->
                  <div class="pr-inicio">
                    <div class="pr-inicio-texto">
                      <div class="pr-inicio-titulo">Pre-Registro de matrícula</div>
                      <p>Registre al estudiante, elija su plan de pago y genere la orden en cuatro pasos.</p>
                      <ol class="pr-inicio-pasos">
                        <li><span>1</span> Estudiante</li>
                        <li><span>2</span> Programa</li>
                        <li><span>3</span> Plan de pago</li>
                        <li><span>4</span> Confirmar</li>
                      </ol>
                    </div>
                    <button type="button" class="btn pr-inicio-boton" data-toggle="modal" data-target="#modalPasoEstudiante">
                      <i class="fa fa-user-plus"></i> Nuevo Pre-Registro
                    </button>
                  </div>

                  </form>

                  <!-- Los 4 modales del asistente (Estudiante, Programa, Orden de Pago,
                       Confirmar) están más abajo, fuera de #kt_wrapper (junto a los demás
                       modales de esta vista) para que su position:fixed no se rompa por los
                       contenedores del layout. Sus campos usan form="formPreregistro" para
                       seguir enviándose con este formulario aunque ya no sean descendientes
                       suyos en el DOM. -->

                  <!-- TABLA DE PREREGISTROS PENDIENTES (Read + Update + Delete) -->
                  <div class="kt-portlet mt-4 kt-portlet-preregistros-pendientes">
                    <div class="kt-portlet__head" style="background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%);">
                      <div class="kt-portlet__head-label">
                        <h3 class="kt-portlet__head-title" style="color: white;">
                          <i class="flaticon2-list"></i> PRE-REGISTROS PENDIENTES
                        </h3>
                      </div>
                      <div class="kt-portlet__head-toolbar">
                        <div class="kt-portlet__head-actions">
                          <button type="button" class="btn btn-sm btn-light" id="btnRefrescarPreregistros">
                            <i class="flaticon2-refresh-button"></i> Actualizar
                          </button>
                        </div>
                      </div>
                    </div>
                    <div class="kt-portlet__body">

                      <!-- Filtros de búsqueda -->
                      <div class="row mb-3 align-items-end">
                        <div class="col-md-3 form-group mb-2 mb-md-0">
                          <label class="small font-weight-bold mb-1">Buscar</label>
                          <input type="text" class="form-control form-control-sm" id="filtroPreregistroCi" placeholder="CI, nombre o apellido...">
                        </div>
                        <div class="col-md-4 form-group mb-2 mb-md-0">
                          <label class="small font-weight-bold mb-1">Programa</label>
                          <select class="form-control select2-uniforme" id="filtroPreregistroPrograma">
                            <option value="">Todos los programas</option>
                          </select>
                        </div>
                        <div class="col-md-3 form-group mb-2 mb-md-0">
                          <label class="small font-weight-bold mb-1">Sede</label>
                          <select class="form-control select2-uniforme" id="filtroPreregistroSede">
                            <option value="">Todas las sedes</option>
                            <?php foreach ($sedesDisponibles as $sedeOpcion): ?>
                              <option value="<?php echo htmlspecialchars($sedeOpcion, ENT_QUOTES); ?>"><?php echo htmlspecialchars($sedeOpcion); ?></option>
                            <?php endforeach; ?>
                          </select>
                        </div>
                        <div class="col-md-2 form-group mb-0">
                          <button type="button" class="btn btn-sm btn-outline-secondary btn-block" id="btnLimpiarFiltrosPreregistro">
                            <i class="fa fa-times"></i> Limpiar
                          </button>
                        </div>
                      </div>
                      <small class="text-muted d-block mb-2" id="contadorPreregistros"></small>

                      <div class="table-responsive">
                        <table class="table table-striped table-bordered table-hover" id="tablaPreregistros" data-exportar="Pre-registros">
                          <thead style="background: #f4f4f4;">
                            <tr>
                              <th class="text-center" style="width: 40px;">#</th>
                              <th>Estudiante</th>
                              <th style="width: 110px;">CI</th>
                              <th>Programa</th>
                              <th style="width: 110px;">Sede</th>
                              <th style="width: 110px;">Fecha</th>
                              <th class="text-center" style="width: 190px;">Acciones</th>
                            </tr>
                          </thead>
                          <tbody id="tablaPreregistrosBody">
                            <?php
                              if (empty($listaPreregistrosInicial)) {
                                  echo '<tr><td colspan="7" class="text-center text-muted"><i class="flaticon2-information"></i> No hay preregistros pendientes</td></tr>';
                              } else {
                                  foreach ($listaPreregistrosInicial as $pr) {
                                      echo PintarFilaPreregistro($pr);
                                  }
                              }
                            ?>
                          </tbody>
                        </table>
                      </div>
                    </div>
                  </div>

                  <script id="datosPreregistrosIniciales" type="application/json"><?php echo json_encode($listaPreregistrosInicial, JSON_HEX_TAG | JSON_HEX_AMP); ?></script>

                </div>
              </div>
            </div>
          </div>
        </div>

        <?php
          $Footer = new FuncionesControladores();
          $Footer->FooterResumidoControlador();
        ?>
      </div>
    </div>
  </div>

                  <!-- ============================================ -->
                  <!-- MODAL PASO 1: ESTUDIANTE                      -->
                  <!-- ============================================ -->
                  <div class="modal fade" id="modalPasoEstudiante" tabindex="-1" role="dialog" data-backdrop="static" data-keyboard="false" aria-hidden="true">
                    <div class="modal-dialog modal-lg modal-dialog-scrollable" role="document">
                      <div class="modal-content ficha-modal">
                        <div class="modal-header wizard-modal-header">
                          <div>
                            <div class="wizard-paso-texto">Pre-Registro · Paso 1 de 4</div>
                            <h5 class="modal-title text-white">Datos del Estudiante</h5>
                          </div>
                          <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                        </div>
                        <div class="modal-body">

                          <!-- Búsqueda por CI: si existe se autocompletan sus datos; si no, se habilita el formulario para registrarlo -->
                          <div class="ficha-busqueda">
                            <label for="buscarPorCi" class="ficha-busqueda-titulo">Buscar estudiante por C.I.</label>
                            <div class="d-flex align-items-center flex-wrap" style="gap: 10px;">
                              <div class="input-group input-group-sm ficha-busqueda-campo">
                                <input type="text" class="form-control" id="buscarPorCi" placeholder="Número de C.I." maxlength="12">
                                <div class="input-group-append">
                                  <button type="button" class="btn btn-primary" id="btnBuscarPorCi">
                                    <i class="fa fa-search"></i> Buscar
                                  </button>
                                </div>
                              </div>
                              <button type="button" class="btn btn-sm btn-link ficha-enlace" id="btnLimpiarBusquedaCi">
                                <i class="fa fa-undo"></i> Limpiar
                              </button>
                              <span id="estadoBusquedaEstudiante"></span>
                            </div>
                          </div>

                          <!-- Datos del estudiante (se autocompletan si el CI ya existe; si no, se llenan aquí para registrarlo) -->
                          <div id="datosEstudianteForm" class="ficha-form">

                            <div class="ficha-seccion">
                              <div class="ficha-seccion-titulo">Identificación</div>
                              <div class="row">
                                <div class="col-md-4 form-group">
                                  <label for="inputCi">C.I. <span class="ficha-req">*</span></label>
                                  <input type="text" id="inputCi" name="Ci" form="formPreregistro" class="form-control form-control-sm"
                                         placeholder="1234567" required pattern="[0-9]{6,12}" maxlength="12">
                                </div>
                                <div class="col-md-4 form-group">
                                  <label for="inputComplemento">Complemento</label>
                                  <input type="text" id="inputComplemento" name="Complemento" form="formPreregistro"
                                         class="form-control form-control-sm text-uppercase" pattern="[A-Za-z0-9]{1,5}">
                                </div>
                                <div class="col-md-4 form-group">
                                  <label for="selectExpedido">Expedido <span class="ficha-req">*</span></label>
                                  <select class="form-control form-control-sm" id="selectExpedido" name="Exp" form="formPreregistro" required>
                                    <option value="" disabled selected>Seleccione...</option>
                                    <option value="LP">LA PAZ</option>
                                    <option value="CB">COCHABAMBA</option>
                                    <option value="SC">SANTA CRUZ</option>
                                    <option value="OR">ORURO</option>
                                    <option value="PT">POTOSÍ</option>
                                    <option value="CH">CHUQUISACA</option>
                                    <option value="TJ">TARIJA</option>
                                    <option value="BN">BENI</option>
                                    <option value="PD">PANDO</option>
                                    <option value="OTR">OTRO</option>
                                  </select>
                                </div>
                              </div>
                            </div>

                            <div class="ficha-seccion">
                              <div class="ficha-seccion-titulo">Datos personales</div>
                              <div class="row">
                                <div class="col-md-4 form-group">
                                  <label for="inputNombres">Nombre(s) <span class="ficha-req">*</span></label>
                                  <input type="text" id="inputNombres" name="Nombre" form="formPreregistro" class="form-control form-control-sm text-uppercase"
                                         required pattern="[A-Za-zñÑáéíóúÁÉÍÓÚ\s]{2,50}">
                                </div>
                                <div class="col-md-4 form-group">
                                  <label for="apaterno">Apellido paterno <span class="ficha-req">*</span></label>
                                  <input type="text" id="apaterno" name="Apaterno" form="formPreregistro" class="form-control form-control-sm text-uppercase" required>
                                </div>
                                <div class="col-md-4 form-group">
                                  <label for="amaterno">Apellido materno</label>
                                  <input type="text" id="amaterno" name="Amaterno" form="formPreregistro" class="form-control form-control-sm text-uppercase">
                                </div>
                              </div>
                              <div class="row">
                                <div class="col-md-3 form-group">
                                  <label for="Sexo">Sexo <span class="ficha-req">*</span></label>
                                  <select id="Sexo" name="Sexo" class="form-control form-control-sm" form="formPreregistro" required>
                                      <option value="" disabled selected>Seleccione...</option>
                                      <option value="M">MASCULINO</option>
                                      <option value="F">FEMENINO</option>
                                  </select>
                                </div>
                                <div class="col-md-3 form-group">
                                  <label for="fechaNacimiento">Fecha de nacimiento <span class="ficha-req">*</span></label>
                                  <input type="date" id="fechaNacimiento" name="FechaNacimiento" form="formPreregistro" class="form-control form-control-sm" required
                                         max="<?php echo date('Y-m-d'); ?>"
                                         min="<?php echo date('Y-m-d', strtotime('-100 years')); ?>">
                                </div>
                                <div class="col-md-3 form-group">
                                  <label for="Edad">Edad <span class="ficha-req">*</span></label>
                                  <input type="number" id="Edad" name="Edad" form="formPreregistro" class="form-control form-control-sm" required>
                                </div>
                                <div class="col-md-3 form-group">
                                  <label for="Lugarn">Lugar de nacimiento <span class="ficha-req">*</span></label>
                                  <select class="form-control form-control-sm" id="Lugarn" name="Lugarn" form="formPreregistro" required>
                                    <option value="" disabled selected>Seleccione...</option>
                                    <!-- El value va en MAYÚSCULAS porque así es como queda guardado en la BD
                                         (el backend aplica mb_strtoupper() al registrar/editar el estudiante).
                                         Si no coincide exactamente, el select no puede pre-seleccionar el
                                         valor guardado al cargar los datos de un estudiante existente. -->
                                    <option value="LA PAZ">LA PAZ</option>
                                    <option value="COCHABAMBA">COCHABAMBA</option>
                                    <option value="SANTA CRUZ">SANTA CRUZ</option>
                                    <option value="ORURO">ORURO</option>
                                    <option value="POTOSÍ">POTOSÍ</option>
                                    <option value="CHUQUISACA">CHUQUISACA</option>
                                    <option value="TARIJA">TARIJA</option>
                                    <option value="BENI">BENI</option>
                                    <option value="PANDO">PANDO</option>
                                    <option value="OTRO">OTRO</option>
                                  </select>
                                </div>
                              </div>
                            </div>

                            <div class="ficha-seccion">
                              <div class="ficha-seccion-titulo">Contacto</div>
                              <div class="row">
                                <div class="col-md-4 form-group">
                                  <label for="emailInput">Correo electrónico <span class="ficha-req">*</span></label>
                                  <input type="email" id="emailInput" name="Correo" form="formPreregistro" class="form-control form-control-sm" required maxlength="100">
                                </div>
                                <div class="col-md-4 form-group">
                                  <label for="inputCelular">Celular <span class="ficha-req">*</span></label>
                                  <input type="tel" id="inputCelular" name="Celular" form="formPreregistro" class="form-control form-control-sm"
                                         required pattern="[6-7][0-9]{7}">
                                </div>
                                <div class="col-md-4 form-group">
                                  <label for="inputTelefono">Teléfono</label>
                                  <input type="tel" id="inputTelefono" name="Telefono" form="formPreregistro" class="form-control form-control-sm" pattern="[0-9]{7,8}">
                                </div>
                              </div>
                              <div class="row">
                                <div class="col-md-12 form-group">
                                  <label for="direccionInput">Dirección domiciliaria</label>
                                  <input type="text" id="direccionInput" name="Direccion" form="formPreregistro" class="form-control form-control-sm text-uppercase" maxlength="100">
                                </div>
                              </div>
                            </div>

                            <!-- Universidad y fecha de egreso: obligatorias; la fecha no puede ser
                                 posterior a hoy (el servidor también lo valida). Si no trae su título,
                                 "Registrar después" en la universidad (deja también la fecha de egreso
                                 pendiente) y/o en la profesión; se completan luego en Estudiantes. -->
                            <div class="ficha-seccion">
                              <div class="ficha-seccion-titulo">Formación y trabajo</div>
                              <div class="row">
                                <div class="col-md-8 form-group">
                                  <label for="IdUniversidad">Universidad de egreso <span class="ficha-req">*</span></label>
                                  <div class="input-group input-group-sm">
                                    <select class="form-control form-control-sm" id="IdUniversidad" name="IdUniversidad" form="formPreregistro" required>
                                      <option value="">Seleccione una universidad...</option>
                                      <option value="PENDIENTE">⏳ REGISTRAR DESPUÉS (aún no trae su título)</option>
                                      <?php foreach ($listaUniversidadesInicial as $univ): ?>
                                        <option value="<?php echo (int)$univ['IdUniversidad']; ?>" data-tipo="<?php echo htmlspecialchars($univ['TipoUniversidad']); ?>"><?php echo htmlspecialchars($univ['NombreUniversidad']); ?></option>
                                      <?php endforeach; ?>
                                    </select>
                                    <div class="input-group-append">
                                      <button type="button" class="btn ficha-btn-nueva" id="btnNuevaUniversidad" title="Agregar una universidad que no está en la lista">
                                        <i class="fa fa-plus"></i> Nueva
                                      </button>
                                    </div>
                                  </div>
                                  <small class="form-text text-muted" id="IdUniversidadTipo"></small>
                                </div>
                                <div class="col-md-4 form-group">
                                  <label for="FechaEgreso">Fecha de egreso <span class="ficha-req">*</span></label>
                                  <input type="date" id="FechaEgreso" name="FechaEgreso" form="formPreregistro" class="form-control form-control-sm"
                                         max="<?php echo date('Y-m-d'); ?>" required>
                                </div>
                              </div>
                              <div class="row">
                                <div class="col-md-8 form-group">
                                  <label for="IdProfesion">Profesión <span class="ficha-req">*</span></label>
                                  <div class="input-group input-group-sm">
                                    <select class="form-control form-control-sm" id="IdProfesion" name="IdProfesion" form="formPreregistro" required>
                                      <option value="">Seleccione una profesión...</option>
                                      <option value="PENDIENTE">⏳ REGISTRAR DESPUÉS (aún no trae su título)</option>
                                      <?php foreach ($listaProfesionesInicial as $prof): ?>
                                        <option value="<?php echo (int)$prof['IdProfesion']; ?>"><?php echo htmlspecialchars($prof['NombreProfesion']); ?></option>
                                      <?php endforeach; ?>
                                    </select>
                                    <div class="input-group-append">
                                      <button type="button" class="btn ficha-btn-nueva" id="btnNuevaProfesion" title="Agregar una profesión que no está en la lista">
                                        <i class="fa fa-plus"></i> Nueva
                                      </button>
                                    </div>
                                  </div>
                                </div>
                                <div class="col-md-4 form-group">
                                  <label for="Trabajo">Trabajo actual</label>
                                  <input type="text" id="Trabajo" name="Trabajo" form="formPreregistro" class="form-control form-control-sm text-uppercase" maxlength="100">
                                </div>
                              </div>
                            </div>

                          </div>
                          <p class="ficha-nota"><span class="ficha-req">*</span> Campos obligatorios</p>
                        </div>
                        <div class="modal-footer">
                          <button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Cancelar</button>
                          <button type="button" class="btn btn-primary" id="btnWizardPaso1Siguiente">
                            Siguiente <i class="fa fa-arrow-right"></i>
                          </button>
                        </div>
                      </div>
                    </div>
                  </div>

                  <!-- ============================================ -->
                  <!-- MODAL PASO 2: PROGRAMA                        -->
                  <!-- ============================================ -->
                  <div class="modal fade" id="modalPasoPrograma" tabindex="-1" role="dialog" data-backdrop="static" data-keyboard="false" aria-hidden="true">
                    <div class="modal-dialog modal-lg modal-dialog-scrollable" role="document">
                      <div class="modal-content ficha-modal">
                        <div class="modal-header wizard-modal-header">
                          <div>
                            <div class="wizard-paso-texto">Pre-Registro · Paso 2 de 4</div>
                            <h5 class="modal-title text-white">Programa</h5>
                          </div>
                          <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                        </div>
                        <div class="modal-body">

                          <div class="preregistro-step" id="seccionPrograma" style="display: none;">
                            <div class="ficha-seccion-titulo">Selección del programa</div>
                            <div class="row">
                              <div class="col-md-6 form-group mb-2">
                                <label for="sedePrograma">Sede</label>
                                <select class="form-control form-control-sm" id="sedePrograma" name="sedePrograma" form="formPreregistro">
                                  <option value="">TODAS LAS SEDES</option>
                                  <?php foreach ($sedesDisponibles as $sedeOpcion): ?>
                                    <option value="<?php echo htmlspecialchars($sedeOpcion, ENT_QUOTES); ?>"><?php echo htmlspecialchars(mb_strtoupper($sedeOpcion, 'UTF-8')); ?></option>
                                  <?php endforeach; ?>
                                </select>
                              </div>
                              <div class="col-md-6 form-group mb-2">
                                <label for="gradoAcademico">Grado académico <span class="ficha-req">*</span></label>
                                <select class="form-control form-control-sm" id="gradoAcademico" name="gradoAcademico" form="formPreregistro" required>
                                  <option value="">Seleccione el grado...</option>
                                  <option value="DIPLOMADO">DIPLOMADO</option>
                                  <option value="MAESTRIA">MAESTRÍA</option>
                                  <option value="ESPECIALIDAD">ESPECIALIDAD</option>
                                  <option value="DOCTORADO">DOCTORADO</option>
                                </select>
                              </div>
                              <div class="col-12 form-group mb-2">
                                <label for="programa">Programa <span class="ficha-req">*</span></label>
                                <!-- Solo programas activos, el último registrado primero; cada opción muestra
                                     código, versión, inicio y estado para distinguir los del mismo nombre -->
                                <select class="form-control form-control-sm" id="programa" name="programa" form="formPreregistro" required>
                                  <option value="">Seleccione el grado primero...</option>
                                </select>
                              </div>
                            </div>

                            <!-- Detalle del programa elegido -->
                            <div id="tablaPrograma" class="programa-resumen" style="display: none;">
                              <div class="ficha-seccion-titulo">Detalle del programa</div>
                              <div class="programa-resumen-grid">
                                <div class="programa-resumen-item">
                                  <span class="programa-resumen-label">Sede</span>
                                  <span id="proSede"></span>
                                </div>
                                <div class="programa-resumen-item">
                                  <span class="programa-resumen-label">Módulos</span>
                                  <span id="proModulos"></span>
                                </div>
                                <div class="programa-resumen-item">
                                  <span class="programa-resumen-label">Costo matrícula</span>
                                  <strong class="text-primary" id="proMatricula"></strong>
                                </div>
                                <div class="programa-resumen-item">
                                  <span class="programa-resumen-label">Costo programa</span>
                                  <strong class="text-primary" id="proPrograma"></strong>
                                </div>
                              </div>
                            </div>
                          </div>

                        </div>
                        <div class="modal-footer">
                          <button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Cancelar</button>
                          <button type="button" class="btn btn-secondary" id="btnWizardPaso2Atras"><i class="fa fa-arrow-left"></i> Atrás</button>
                          <button type="button" class="btn btn-primary" id="btnWizardPaso2Siguiente">
                            Siguiente <i class="fa fa-arrow-right"></i>
                          </button>
                        </div>
                      </div>
                    </div>
                  </div>

                  <!-- ============================================ -->
                  <!-- MODAL PASO 3: ORDEN DE PAGO DE MATRÍCULA      -->
                  <!-- ============================================ -->
                  <div class="modal fade" id="modalPasoPago" tabindex="-1" role="dialog" data-backdrop="static" data-keyboard="false" aria-hidden="true">
                    <div class="modal-dialog modal-lg modal-dialog-scrollable" role="document">
                      <div class="modal-content ficha-modal">
                        <div class="modal-header wizard-modal-header">
                          <div>
                            <div class="wizard-paso-texto">Pre-Registro · Paso 3 de 4</div>
                            <h5 class="modal-title text-white">Plan de Pago</h5>
                          </div>
                          <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                        </div>
                        <div class="modal-body">

                          <div class="preregistro-step" id="seccionPago" style="display: none;">

                            <!-- El Paso 3 se llena de arriba abajo, en el orden en que se decide:
                                 1) plan, 2) matrícula, 3) programa, 4) cuotas y 5) dónde depositar.
                                 Cada bloque muestra el costo de lista, lo que se cambia y el resultado. -->

                            <!-- 1. Plan de pago: tres tarjetas grandes. Al elegir una aparecen solo sus campos,
                                 con los montos por defecto del programa (todos editables). -->
                            <div class="orden-subseccion">
                              <!-- Universidad privada, extranjera o de convenio: se avisa ANTES de elegir el plan
                                   que la matrícula puede subir (se llena en actualizarEditabilidadMatricula) -->
                              <div class="aviso-matricula-universidad" id="avisoUniversidadPrivadaPlan" role="note" style="display:none;">
                                <i class="fa fa-info-circle"></i>
                                <span id="avisoUniversidadPrivadaPlanTexto"></span>
                              </div>
                              <div class="orden-subseccion-titulo"><span class="orden-paso-num">1</span> Elija el plan de pago</div>
                              <input type="hidden" id="tipoPagoCodigo" name="tipoPagoCodigo" form="formPreregistro" value="">
                              <div class="planes-pago" role="radiogroup" aria-label="Plan de pago">
                                <button type="button" class="plan-tarjeta" data-plan="REGULAR" role="radio" aria-checked="false">
                                  <span class="plan-tarjeta-marca"><i class="fas fa-check-circle"></i></span>
                                  <i class="fas fa-calendar-alt plan-tarjeta-icono"></i>
                                  <span class="plan-tarjeta-titulo">A cuotas</span>
                                  <span class="plan-tarjeta-texto">Paga la matrícula y después el programa en cuotas</span>
                                </button>
                                <button type="button" class="plan-tarjeta" data-plan="CONTADO" role="radio" aria-checked="false">
                                  <span class="plan-tarjeta-marca"><i class="fas fa-check-circle"></i></span>
                                  <i class="fas fa-money-bill-wave plan-tarjeta-icono"></i>
                                  <span class="plan-tarjeta-titulo">Al contado</span>
                                  <span class="plan-tarjeta-texto">Todo el programa de una vez, con descuento</span>
                                </button>
                                <button type="button" class="plan-tarjeta" data-plan="GRUPAL" role="radio" aria-checked="false">
                                  <span class="plan-tarjeta-marca"><i class="fas fa-check-circle"></i></span>
                                  <i class="fas fa-users plan-tarjeta-icono"></i>
                                  <span class="plan-tarjeta-titulo">Grupal</span>
                                  <span class="plan-tarjeta-texto">Grupo de 4 o más, con descuento grupal en la cuota</span>
                                </button>
                              </div>
                              <div class="small text-muted mt-2" id="textoElegirPlan"><i class="fa fa-hand-point-up"></i> Elija un plan para ver y ajustar sus montos.</div>
                            </div>

                            <!-- 2. Montos del plan elegido. data-planes = en qué planes se ve cada campo. -->
                            <div class="orden-subseccion" id="bloqueMontosPlan" style="display:none;">
                              <div class="orden-subseccion-titulo"><span class="orden-paso-num">2</span> <span id="tituloMontosPlan">Montos</span></div>

                              <!-- Plan Grupal: primero el grupo (existente o nuevo) y quiénes lo forman -->
                              <div class="plan-campos grupo-plan" data-planes="GRUPAL">
                                <div class="row align-items-end">
                                  <div class="col-md-7 form-group mb-2">
                                    <label for="codigoGrupo">Grupo</label>
                                    <select class="form-control form-control-sm" id="codigoGrupo" name="codigoGrupo" form="formPreregistro">
                                      <option value="">NUEVO GRUPO</option>
                                    </select>
                                  </div>
                                  <div class="col-md-5 form-group mb-2">
                                    <label>Integrantes</label>
                                    <div class="form-control form-control-sm bg-light" id="conteoGrupo">-</div>
                                  </div>
                                </div>
                                <div class="grupo-miembros small" id="miembrosGrupo"></div>
                                <div class="small mt-1 mb-2" id="avisoGrupo"></div>
                              </div>

                              <div class="row">
                                <div class="col-md form-group mb-2">
                                  <label for="montoMatricula" class="text-nowrap">Matrícula</label>
                                  <div class="input-group input-group-sm">
                                    <div class="input-group-prepend"><span class="input-group-text">Bs.</span></div>
                                    <input type="number" class="form-control monto-plan" id="montoMatricula" name="montoMatricula" form="formPreregistro" min="0" step="0.01" inputmode="decimal">
                                  </div>
                                  <div class="small text-muted mt-1" id="ayudaMatricula"></div>
                                </div>
                                <!-- Total del programa: el costo registrado en Programas; se edita solo para un descuento o aumento -->
                                <div class="col-md form-group mb-2">
                                  <label for="montoColegiatura" class="text-nowrap">Total del programa</label>
                                  <div class="input-group input-group-sm">
                                    <div class="input-group-prepend"><span class="input-group-text">Bs.</span></div>
                                    <input type="number" class="form-control monto-plan font-weight-bold" id="montoColegiatura" name="montoColegiatura" form="formPreregistro" min="0.01" step="0.01" inputmode="decimal">
                                  </div>
                                  <div class="small text-muted mt-1" id="ayudaColegiatura"></div>
                                </div>
                                <div class="col-md form-group mb-2 plan-campos" data-planes="CONTADO">
                                  <label for="porcentajeContado" class="text-nowrap">Descuento</label>
                                  <div class="input-group input-group-sm">
                                    <input type="number" class="form-control monto-plan" id="porcentajeContado" name="porcentajeContado" form="formPreregistro" min="0" max="100" step="0.01" inputmode="decimal">
                                    <div class="input-group-append"><span class="input-group-text">%</span></div>
                                  </div>
                                  <div class="small text-muted mt-1" id="descuentoContadoBs">− Bs. 0,00</div>
                                </div>
                                <!-- Descuento (%) sobre el total del programa: A cuotas y Grupal -->
                                <div class="col-md form-group mb-2 plan-campos" data-planes="REGULAR GRUPAL">
                                  <label for="porcentajeGrupal" class="text-nowrap" id="etiquetaDescuentoPlan">Descuento</label>
                                  <div class="input-group input-group-sm">
                                    <input type="number" class="form-control monto-plan" id="porcentajeGrupal" form="formPreregistro" min="0" max="100" step="0.01" inputmode="decimal">
                                    <div class="input-group-append"><span class="input-group-text">%</span></div>
                                  </div>
                                  <div class="small text-muted mt-1">sobre el total del programa</div>
                                </div>
                                <!-- N° de cuotas: viene de Plan de pagos y se puede cambiar; solo cambia la cuota, nunca el total -->
                                <div class="col-md form-group mb-2 plan-campos" data-planes="REGULAR GRUPAL">
                                  <label for="numeroCuotas" class="text-nowrap">N° de cuotas</label>
                                  <input type="number" class="form-control form-control-sm font-weight-bold monto-plan" id="numeroCuotas" name="numeroCuotas" form="formPreregistro" min="1" max="60" step="1" inputmode="numeric">
                                  <div class="small text-muted mt-1" id="ayudaCuotas"></div>
                                </div>
                                <div class="col-md form-group mb-2 plan-campos" data-planes="REGULAR GRUPAL">
                                  <label for="montoCuota" class="text-nowrap">Monto por cuota</label>
                                  <div class="input-group input-group-sm">
                                    <div class="input-group-prepend"><span class="input-group-text">Bs.</span></div>
                                    <input type="text" class="form-control bg-light font-weight-bold" id="montoCuota" readonly tabindex="-1">
                                  </div>
                                  <div class="small text-muted mt-1" id="ayudaCuota">Total ÷ N° de cuotas</div>
                                </div>
                              </div>

                              <!-- Definir cada cuota: montos distintos (la última lleva lo que falta) -->
                              <div class="plan-campos cuotas-propias" data-planes="REGULAR GRUPAL">
                                <button type="button" class="btn btn-link btn-sm p-0" id="btnDefinirCuotas" aria-expanded="false">
                                  <i class="fa fa-chevron-right"></i> Definir cada cuota
                                </button>
                                <span class="badge badge-info ml-1" id="marcaCuotasPropias" style="display:none;">montos propios</span>
                                <div id="panelCuotas" style="display:none;">
                                  <div class="cuotas-grid" id="listaCuotas"></div>
                                  <div class="cuotas-pie">
                                    <span id="sumaCuotas"></span>
                                    <button type="button" class="btn btn-link btn-sm p-0" id="btnIgualarCuotas"><i class="fa fa-undo"></i> Iguales</button>
                                  </div>
                                </div>
                                <input type="hidden" id="montosCuotas" name="montosCuotas" form="formPreregistro" value="">
                              </div>

                              <!-- Total en vivo: se recalcula con cada tecla -->
                              <div class="plan-total" id="totalPlan">
                                <div class="plan-total-formula" id="formulaPlan"></div>
                                <div class="plan-total-monto"><span id="etiquetaTotalPlan">Total</span> <strong id="totalPlanMonto">Bs. 0,00</strong></div>
                                <div class="plan-total-detalle" id="detallePlan"></div>
                              </div>
                              <div class="small text-danger mt-1" id="errorPlan" style="display:none;"></div>
                              <div class="small text-warning mt-1" id="avisoUniversidadPrivada" style="display:none;">
                                <i class="fa fa-university"></i> Universidad privada, extranjera o de convenio: la matrícula suele subir. Escriba el monto que corresponde.
                              </div>
                              <div class="small mt-1" id="avisoModulosCuotas" style="display:none;"></div>
                            </div>

                            <!-- 5. Cuenta a la que se deposita la matrícula y fecha de la orden -->
                            <div class="orden-subseccion mb-0">
                              <div class="orden-subseccion-titulo"><span class="orden-paso-num">3</span> <span id="tituloDepositoPreregistro">Depósito de la matrícula</span></div>
                              <div class="row">
                                <div class="col-md-8 form-group mb-2 mb-md-0">
                                  <label for="cuentaPago">Cuenta de depósito</label>
                                  <select class="form-control form-control-sm" id="cuentaPago" name="ProgramaCuentaID" form="formPreregistro" required>
                                    <option value="">Seleccione un programa primero...</option>
                                  </select>
                                </div>
                                <div class="col-md-4 form-group mb-0">
                                  <label for="fechaOrdenPreregistro">Fecha de orden</label>
                                  <!-- Hoy por defecto; con "Modificar fecha" se puede poner otra (nunca futura) -->
                                  <input type="date" class="form-control form-control-sm" id="fechaOrdenPreregistro" name="fechaInscripcion" form="formPreregistro" value="<?php echo date('Y-m-d'); ?>" max="<?php echo date('Y-m-d'); ?>" readonly required>
                                  <div class="custom-control custom-checkbox mt-1">
                                    <input type="checkbox" class="custom-control-input" id="chkModificarFechaOrden">
                                    <label class="custom-control-label small" for="chkModificarFechaOrden">Modificar fecha</label>
                                  </div>
                                </div>
                              </div>
                            </div>

                          </div>

                        </div>
                        <div class="modal-footer">
                          <button type="reset" class="btn btn-outline-secondary">
                            <i class="flaticon2-reload"></i> Limpiar
                          </button>
                          <button type="button" class="btn btn-secondary" id="btnWizardPaso3Atras"><i class="fa fa-arrow-left"></i> Atrás</button>
                          <button type="button" class="btn btn-primary" id="btnWizardPaso3Revisar">
                            Revisar y Confirmar <i class="fa fa-arrow-right"></i>
                          </button>
                        </div>
                      </div>
                    </div>
                  </div>

                  <!-- ============================================ -->
                  <!-- MODAL PASO 4: CONFIRMAR Y GUARDAR             -->
                  <!-- ============================================ -->
                  <div class="modal fade" id="modalConfirmarPreregistro" tabindex="-1" role="dialog" data-backdrop="static" data-keyboard="false" aria-hidden="true">
                    <div class="modal-dialog modal-lg modal-dialog-scrollable" role="document">
                      <div class="modal-content ficha-modal">
                        <div class="modal-header wizard-modal-header">
                          <div>
                            <div class="wizard-paso-texto">Pre-Registro · Paso 4 de 4</div>
                            <h5 class="modal-title text-white">Confirmar Datos</h5>
                          </div>
                          <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
                        </div>
                        <div class="modal-body">
                          <p class="text-muted small mb-3">
                            <i class="flaticon2-information"></i> Revise que los datos sean correctos antes de guardar. Puede volver atrás para corregir cualquier sección.
                          </p>

                          <div class="resumen-confirmacion-seccion">
                            <div class="resumen-confirmacion-titulo">1. Estudiante</div>
                            <table class="table table-sm table-borderless mb-0 resumen-confirmacion-tabla">
                              <tbody>
                                <tr><td>Nombre completo</td><td id="resumenEstudianteNombre">-</td></tr>
                                <tr><td>C.I.</td><td id="resumenEstudianteCi">-</td></tr>
                                <tr><td>Correo</td><td id="resumenEstudianteCorreo">-</td></tr>
                                <tr><td>Celular</td><td id="resumenEstudianteCelular">-</td></tr>
                              </tbody>
                            </table>
                          </div>

                          <div class="resumen-confirmacion-seccion">
                            <div class="resumen-confirmacion-titulo">2. Programa</div>
                            <table class="table table-sm table-borderless mb-0 resumen-confirmacion-tabla">
                              <tbody>
                                <tr><td>Programa</td><td id="resumenProgramaNombre">-</td></tr>
                                <tr><td>Grado</td><td id="resumenProgramaGrado">-</td></tr>
                                <tr><td>Sede</td><td id="resumenProgramaSede">-</td></tr>
                              </tbody>
                            </table>
                          </div>

                          <!-- Lo que se guarda del Paso 3: el plan y esta orden de pago -->
                          <div class="resumen-confirmacion-seccion">
                            <div class="resumen-confirmacion-titulo">3. Plan de pago</div>
                            <table class="table table-sm table-borderless mb-0 resumen-confirmacion-tabla">
                              <tbody>
                                <tr><td>Plan</td><td id="resumenPlanPago">-</td></tr>
                                <tr class="resumen-grupo"><td>Grupo</td><td id="resumenGrupo">-</td></tr>
                                <tr class="resumen-grupo"><td>Ya en el grupo</td><td id="resumenIntegrantesGrupo">-</td></tr>
                                <tr><td>Matrícula</td><td id="resumenMatricula">-</td></tr>
                                <tr class="resumen-cuotas"><td>N° de cuotas</td><td id="resumenNumeroCuotas">-</td></tr>
                                <tr class="resumen-cuotas"><td>Monto de cuota</td><td id="resumenMontoCuota">-</td></tr>
                                <tr class="resumen-programa"><td>Total del programa</td><td id="resumenColegiatura">-</td></tr>
                                <tr class="resumen-contado"><td>Base (matrícula + programa)</td><td id="resumenBase">-</td></tr>
                                <tr><td>Descuento</td><td id="resumenDescuento">-</td></tr>
                                <tr class="resumen-confirmacion-total"><td id="resumenEtiquetaTotal">Total final</td><td id="resumenTotalFinal">Bs. 0,00</td></tr>
                              </tbody>
                            </table>
                          </div>

                          <div class="resumen-confirmacion-seccion">
                            <div class="resumen-confirmacion-titulo">4. Esta orden de pago</div>
                            <table class="table table-sm table-borderless mb-0 resumen-confirmacion-tabla">
                              <tbody>
                                <tr><td>Cobra</td><td id="resumenOrdenCobra">-</td></tr>
                                <tr><td>Cuenta de depósito</td><td id="resumenCuentaPago">-</td></tr>
                                <tr><td>Fecha de orden</td><td id="resumenFechaOrden">-</td></tr>
                                <tr class="resumen-confirmacion-total"><td>Monto de la orden</td><td id="resumenMontoOrden">Bs. 0,00</td></tr>
                              </tbody>
                            </table>
                          </div>
                        </div>
                        <div class="modal-footer">
                          <button type="button" class="btn btn-secondary" id="btnWizardPaso4Atras"><i class="fa fa-pen"></i> Corregir</button>
                          <button type="submit" name="registrarOrdenPago" form="formPreregistro" class="btn btn-primary">
                            <i class="fa fa-check"></i> Confirmar y guardar
                          </button>
                        </div>
                      </div>
                    </div>
                  </div>
  <!-- Modal: Editar Preregistro (CRUD - Update) -->
  <div class="modal fade" id="ModalEditarPreregistro" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
      <div class="modal-content" style="border-radius: 15px; box-shadow: 0 10px 40px rgba(0,0,0,0.2);">
        <div class="modal-header" style="background: linear-gradient(135deg, #52616e 0%, #37424a 100%); color: white; border-radius: 15px 15px 0 0;">
          <h5 class="modal-title text-white"><i class="flaticon2-edit"></i> Editar Pre-Registro</h5>
          <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar">
            <span aria-hidden="true">&times;</span>
          </button>
        </div>
        <form id="formEditarPreregistro">
          <input type="hidden" name="idOrdenPago" id="editIdOrdenPago">
          <input type="hidden" name="pagoCompleto" id="editPagoCompleto">
          <div class="modal-body">
            <div class="form-group">
              <label class="font-weight-bold">Monto a Pagar (Bs.) <span class="text-danger">*</span></label>
              <input type="number" step="0.01" min="0" class="form-control" name="montoPagado" id="editMontoPagado" required>
            </div>
            <div class="form-group">
              <label class="font-weight-bold">Fecha de Orden <span class="text-danger">*</span></label>
              <input type="date" class="form-control" name="fechaInscripcion" id="editFechaInscripcion" required>
            </div>
            <small class="text-muted"><i class="flaticon2-information"></i> Solo se pueden editar preregistros que sigan en estado PENDIENTE.</small>
          </div>
          <div class="modal-footer" style="background-color: #f5f5f5; border-radius: 0 0 15px 15px;">
            <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
            <button type="submit" class="btn btn-success"><i class="flaticon2-check-mark"></i> Guardar Cambios</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- Modal: Agregar una profesión nueva al select -->
  <div class="modal fade" id="ModalNuevaProfesion" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
      <div class="modal-content" style="border-radius: 15px; box-shadow: 0 10px 40px rgba(0,0,0,0.2);">
        <div class="modal-header" style="background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%); color: white; border-radius: 15px 15px 0 0;">
          <h5 class="modal-title text-white"><i class="fa fa-plus"></i> Nueva Profesión</h5>
          <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar">
            <span aria-hidden="true">&times;</span>
          </button>
        </div>
        <form id="formNuevaProfesion">
          <div class="modal-body">
            <div class="form-group">
              <label class="font-weight-bold">Nombre de la Profesión <span class="text-danger">*</span></label>
              <input type="text" class="form-control text-uppercase" id="inputNuevaProfesion" maxlength="100" required autofocus>
              <small class="form-text text-muted">Se agregará al select y quedará seleccionada.</small>
            </div>
          </div>
          <div class="modal-footer" style="background-color: #f5f5f5; border-radius: 0 0 15px 15px;">
            <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
            <button type="submit" class="btn btn-success"><i class="fa fa-save"></i> Agregar</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- Modal: Agregar una universidad nueva al select -->
  <div class="modal fade" id="ModalNuevaUniversidad" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
      <div class="modal-content" style="border-radius: 15px; box-shadow: 0 10px 40px rgba(0,0,0,0.2);">
        <div class="modal-header" style="background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%); color: white; border-radius: 15px 15px 0 0;">
          <h5 class="modal-title text-white"><i class="fa fa-plus"></i> Nueva Universidad</h5>
          <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar">
            <span aria-hidden="true">&times;</span>
          </button>
        </div>
        <form id="formNuevaUniversidad">
          <div class="modal-body">
            <div class="form-group">
              <label class="font-weight-bold">Nombre de la Universidad <span class="text-danger">*</span></label>
              <input type="text" class="form-control text-uppercase" id="inputNuevaUniversidad" maxlength="150" required autofocus>
              <small class="form-text text-muted">Se agregará al select y quedará seleccionada.</small>
            </div>
            <div class="form-group mb-0">
              <label class="font-weight-bold">Tipo de Universidad <span class="text-danger">*</span></label>
              <select class="form-control" id="selectNuevaUniversidadTipo" required>
                <option value="" disabled selected>Seleccione...</option>
                <option value="PUBLICA">PÚBLICA</option>
                <option value="PRIVADA">PRIVADA</option>
                <option value="EXTRANJERA">EXTRANJERA</option>
                <option value="CONVENIO">DE CONVENIO</option>
              </select>
            </div>
          </div>
          <div class="modal-footer" style="background-color: #f5f5f5; border-radius: 0 0 15px 15px;">
            <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
            <button type="submit" class="btn btn-success"><i class="fa fa-save"></i> Agregar</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- Modal: Detalle de la solicitud de orden de pago -->
  <div class="modal fade" id="ModalDetallePreregistro" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
      <div class="modal-content ficha-modal">
        <div class="modal-header wizard-modal-header">
          <div>
            <div class="wizard-paso-texto" id="detalleSolicitudOrden">Solicitud de pre-registro</div>
            <h5 class="modal-title text-white">Detalle de la Solicitud</h5>
          </div>
          <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar">
            <span aria-hidden="true">&times;</span>
          </button>
        </div>
        <div class="modal-body" id="detallePreregistroContenido">
          <div class="text-center p-4"><i class="fa fa-spinner fa-spin fa-2x text-primary"></i></div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Cerrar</button>
        </div>
      </div>
    </div>
  </div>

  <!-- Modal: Generar Orden de Pago (datos para la factura) -->
  <div class="modal fade" id="ModalGenerarOrdenPago" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog" role="document">
      <div class="modal-content" style="border-radius: 15px; box-shadow: 0 10px 40px rgba(0,0,0,0.2);">
        <div class="modal-header" style="background: linear-gradient(135deg, #1e7145 0%, #27ae60 100%); color: white; border-radius: 15px 15px 0 0;">
          <h5 class="modal-title text-white"><i class="fa fa-file-invoice"></i> Generar Orden de Pago</h5>
          <button type="button" class="close text-white" data-dismiss="modal" aria-label="Cerrar">
            <span aria-hidden="true">&times;</span>
          </button>
        </div>
        <form id="formGenerarOrdenPago" method="POST" target="_blank"
              action="vistas/componentes/generar-orden-pago-pdf.php">
          <input type="hidden" name="idOrdenPago" id="generarIdOrdenPago">
          <!-- Datos que se completan automáticamente (estudiante, programa, monto) para el PDF -->
          <input type="hidden" name="apaterno" id="generarApaterno">
          <input type="hidden" name="amaterno" id="generarAmaterno">
          <input type="hidden" name="nombres" id="generarNombres">
          <input type="hidden" name="correo" id="generarCorreo">
          <input type="hidden" name="ci" id="generarCi">
          <input type="hidden" name="celular" id="generarCelular">
          <input type="hidden" name="programa" id="generarPrograma">
          <input type="hidden" name="montoNumeral" id="generarMontoNumeral">
          <input type="hidden" name="montoLiteral" id="generarMontoLiteral">
          <input type="hidden" name="version" id="generarVersion">
          <input type="hidden" name="numeroTramite" id="generarNumeroTramite">
          <div class="modal-body">
            <small class="text-muted d-block mb-3">
              <i class="flaticon2-information"></i> Estos datos se usarán para la factura de la orden de pago. El resto de los datos (estudiante, programa y monto) se completan automáticamente.
            </small>
            <div class="form-group">
              <label class="font-weight-bold">Nombre para Factura</label>
              <input type="text" class="form-control" name="nombreFactura" id="generarNombreFactura" placeholder="Vacío = sale en blanco">
            </div>
            <div class="form-group">
              <label class="font-weight-bold">NIT o C.I.</label>
              <input type="text" class="form-control" name="nitCiFactura" id="generarNitCiFactura" placeholder="Vacío = sale en blanco">
            </div>
            <div class="form-group">
              <label class="font-weight-bold">Responsable de la Firma</label>
              <div class="input-group">
                <select class="form-control" name="firma" id="generarFirma">
                  <option value="">-- Seleccione --</option>
                </select>
                <div class="input-group-append">
                  <button type="button" class="btn btn-outline-secondary" id="btnAgregarFirmantePreregistro" title="Agregar nuevo nombre">
                    <i class="fa fa-plus"></i>
                  </button>
                </div>
              </div>
              <!-- Caja en línea (no SweetAlert): un popup con <input> lanzado sobre un modal
                   de Bootstrap ya abierto queda visible pero no recibe el foco del teclado
                   (el modal se lo roba de vuelta). -->
              <div id="nuevoFirmanteBoxPreregistro" class="input-group mt-2" style="display:none;">
                <input type="text" class="form-control text-uppercase" id="nuevoFirmanteNombrePreregistro" placeholder="Nombre completo" maxlength="150">
                <div class="input-group-append">
                  <button type="button" class="btn btn-success" id="btnGuardarFirmantePreregistro" title="Guardar"><i class="fa fa-check"></i></button>
                  <button type="button" class="btn btn-outline-secondary" id="btnCancelarFirmantePreregistro" title="Cancelar"><i class="fa fa-times"></i></button>
                </div>
              </div>
              <small class="form-text text-muted">Nombre que aparecerá en la línea de firma de la orden impresa</small>
            </div>
          </div>
          <div class="modal-footer" style="background-color: #f5f5f5; border-radius: 0 0 15px 15px;">
            <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancelar</button>
            <button type="submit" class="btn btn-success"><i class="fa fa-file-invoice"></i> Generar Orden de Pago</button>
          </div>
        </form>
      </div>
    </div>
  </div>

<!-- Scripts adicionales (jQuery y Select2 ya se cargan globalmente en vistas/plantilla.php) -->
<script src="vistas/recursos/sweetalert.min.js"></script>

<script>
// IMPORTANTE: se usa un listener nativo de DOMContentLoaded (en vez de $(document).ready)
// a propósito. Varios scripts globales del tema (cargados en vistas/plantilla.php en TODAS
// las páginas, ej. wizard-1.js) asumen elementos que no existen aquí y lanzan errores dentro
// de su propio $(document).ready(). jQuery dispara todos los .ready() registrados en una sola
// cola: si uno de ellos lanza una excepción, corta la cola y los .ready() registrados después
// (como el de esta vista) nunca llegan a ejecutarse. Un listener nativo queda aislado de eso.
function iniciarPreregistro() {

    console.log('=== INICIANDO PRE-REGISTRO ===');
    console.log('jQuery version:', $.fn.jquery);
    console.log('Select2 disponible:', typeof $.fn.select2);

    // ============================================
    // PASO 1: BUSCAR ESTUDIANTE POR CI (autocompleta si existe, o habilita el
    // formulario para registrarlo ahí mismo si no existe)
    // ============================================

    // Profesión y Universidad con buscador (las listas crecen con el tiempo).
    // dropdownParent: dentro de un modal de Bootstrap, si la lista se dibuja fuera
    // de él, el cuadro de búsqueda no recibe el foco. Si el valor se cambia por
    // código, hay que avisarle con .trigger('change.select2').
    $('#IdProfesion, #IdUniversidad').each(function() {
        $(this).select2({
            width: 'style',
            dropdownParent: $('#modalPasoEstudiante'),
            placeholder: $(this).find('option[value=""]').text(),
            language: { noResults: function() { return 'Sin resultados: use el botón "Nueva"'; } }
        });
    });

    // Hasta que se haga una búsqueda, el formulario de datos permanece bloqueado.
    // Incluye los botones "+" de Nueva Profesión y Nueva Universidad: si el
    // estudiante ya está registrado, sus datos quedan de solo lectura, así que
    // tampoco debe poder agregarse un valor nuevo en esos selects desde ahí.
    function habilitarCamposEstudiante(habilitar) {
        $('#datosEstudianteForm input, #datosEstudianteForm select').prop('disabled', !habilitar);
        $('#btnNuevaProfesion').prop('disabled', !habilitar);
        $('#btnNuevaUniversidad').prop('disabled', !habilitar);
    }
    habilitarCamposEstudiante(false);

    function autocompletarEstudiante(est) {
        $('#inputCi').val(est.Ci || '');
        $('#inputComplemento').val(est.Complemento || '');
        $('#selectExpedido').val(est.Exp || '');
        $('#inputNombres').val(est.Nombre || '');
        $('#apaterno').val(est.Apaterno || '');
        $('#amaterno').val(est.Amaterno || '');
        $('#Sexo').val(est.Sexo || '').trigger('change.select2');
        $('#fechaNacimiento').val(est.FechaNacimiento ? est.FechaNacimiento.substring(0, 10) : '');
        $('#Edad').val(est.Edad || '');
        $('#Lugarn').val(est.Lugarn || '');
        $('#emailInput').val(est.Correo || '');
        $('#inputTelefono').val(est.Telefono || '');
        $('#inputCelular').val(est.Celular || '');
        // Sin profesión o universidad registradas = "Registrar después"
        $('#IdProfesion').val(est.IdProfesion || 'PENDIENTE').trigger('change.select2');
        $('#Trabajo').val(est.Trabajo || '');
        $('#direccionInput').val(est.Direccion || '');
        $('#IdUniversidad').val(est.IdUniversidad || 'PENDIENTE').trigger('change.select2');
        actualizarTipoUniversidad();
        $('#FechaEgreso').val(est.FechaEgreso ? est.FechaEgreso.substring(0, 10) : '');
        validarFechaEgreso();
    }

    function limpiarCamposEstudiante(ciPrellenado) {
        $('#datosEstudianteForm input[type="text"], #datosEstudianteForm input[type="email"], #datosEstudianteForm input[type="tel"], #datosEstudianteForm input[type="number"], #datosEstudianteForm input[type="date"]').val('');
        $('#datosEstudianteForm select').val('').trigger('change.select2');
        $('#inputCi').val(ciPrellenado || '');
        actualizarTipoUniversidad();
        validarFechaEgreso();
    }

    // El C.I. es de un DOCENTE: se llenan sus datos personales (editables). Universidad,
    // profesión, fecha de egreso, etc. no están en docente y se completan a mano.
    function llenarDesdeDocente(d) {
        var celular = String(d.Celular || '');
        $('#inputCi').val(d.Ci || '');
        $('#inputComplemento').val(d.Complemento || '');
        if (d.Exp && $('#selectExpedido option[value="' + d.Exp + '"]').length) $('#selectExpedido').val(d.Exp);
        $('#inputNombres').val(d.Nombre || '');
        $('#apaterno').val(d.Apaterno || '');
        $('#amaterno').val(d.Amaterno || '');
        if (d.Sexo) $('#Sexo').val(d.Sexo).trigger('change');
        if (d.FechaNacimiento) $('#fechaNacimiento').val(String(d.FechaNacimiento).substring(0, 10)).trigger('change');
        $('#emailInput').val(d.Correo || '');
        $('#inputTelefono').val(d.Telefono || '');
        // el celular del estudiante es de Bolivia (8 dígitos): uno extranjero se deja para escribirlo
        $('#inputCelular').val(/^[67][0-9]{7}$/.test(celular) ? celular : '');
        $('#direccionInput').val(d.Direccion || '');
    }
    function avisoDocenteComoEstudiante(d) {
        return 'Este C.I. es del docente ' + [d.Nombre, d.Apaterno, d.Amaterno].filter(Boolean).join(' ') +
            '. Se llenaron sus datos personales: revíselos y complete universidad, profesión y fecha de egreso.' +
            (d.EsExtranjero == '1' ? ' Es extranjero: revise el expedido y el celular.' : '') +
            ' Su cuenta de estudiante será aparte de la de docente.';
    }

    function buscarEstudiantePorCi() {
        const ci = $('#buscarPorCi').val().trim();

        if (!ci) {
            swal("Atención", "Ingrese un CI para buscar", "warning");
            return;
        }

        $('#estadoBusquedaEstudiante').html('<i class="fa fa-spinner fa-spin"></i> Buscando...');

        $.ajax({
            url: 'ajax/ordenpago.ajax.php',
            type: 'POST',
            data: { accion: 'buscarEstudiantePorCi', ci: ci },
            dataType: 'json',
            success: function(resp) {
                if (!resp.success) {
                    $('#estadoBusquedaEstudiante').html('<span class="text-danger">Error al buscar</span>');
                    swal("Error", resp.mensaje || "No se pudo buscar el estudiante", "error");
                    return;
                }

                if (resp.encontrado) {
                    autocompletarEstudiante(resp.estudiante);
                    habilitarCamposEstudiante(false);
                    $('#selectedEstudianteID').val(resp.estudiante.EstudianteID);
                    $('#estadoBusquedaEstudiante').html('<span class="badge badge-success"><i class="fa fa-check"></i> Estudiante encontrado, datos autocompletados</span>');
                    // Sus datos aquí son de solo lectura: lo pendiente se completa en Estudiantes
                    // (solo se avisa; no impide el pre-registro)
                    const faltan = [];
                    if (!resp.estudiante.IdProfesion) faltan.push('profesión');
                    if (!resp.estudiante.IdUniversidad || !resp.estudiante.FechaEgreso) faltan.push('universidad y fecha de egreso');
                    if (faltan.length) {
                        swal("Datos por registrar", "Este estudiante tiene pendiente: " + faltan.join(' y ') + ". Puede seguir con el pre-registro; complételo cuando traiga su título en Estudiantes > Editar.", "info");
                    }
                } else {
                    limpiarCamposEstudiante(ci);
                    habilitarCamposEstudiante(true);
                    $('#selectedEstudianteID').val('');
                    if (resp.docente) {
                        llenarDesdeDocente(resp.docente);
                        $('#estadoBusquedaEstudiante').html('<span class="badge badge-info"><i class="fa fa-chalkboard-teacher"></i> Es docente: datos traídos, complete los que faltan</span>');
                        swal("Docente registrado", avisoDocenteComoEstudiante(resp.docente), "info");
                    } else {
                        $('#estadoBusquedaEstudiante').html('<span class="badge badge-warning"><i class="fa fa-info-circle"></i> No existe, complete los datos para registrarlo</span>');
                    }
                }

                $('#seccionPrograma').slideDown();
            },
            error: function() {
                $('#estadoBusquedaEstudiante').html('<span class="text-danger">Error al buscar</span>');
                swal("Error", "No se pudo buscar el estudiante", "error");
            }
        });
    }

    $('#btnBuscarPorCi').on('click', buscarEstudiantePorCi);

    $('#buscarPorCi').on('keypress', function(e) {
        if (e.which === 13) {
            e.preventDefault();
            buscarEstudiantePorCi();
        }
    });

    $('#btnLimpiarBusquedaCi').on('click', function() {
        $('#buscarPorCi').val('');
        $('#selectedEstudianteID').val('');
        limpiarCamposEstudiante('');
        habilitarCamposEstudiante(false);
        $('#estadoBusquedaEstudiante').html('');
        $('#seccionPrograma').slideUp();
        $('#seccionPago').slideUp();
    });

    // FIX: modales "anidados" (Nueva Profesión / Nueva Universidad, abiertos con
    // el botón "+" desde dentro del modal "Paso 1: Datos del Estudiante", que a
    // su vez es scrollable). Bootstrap 4 tiene un bug conocido: al cerrarse un
    // modal abierto encima de otro, quita la clase "modal-open" del <body>
    // aunque el modal de atrás siga visible. Esa clase es la que le da
    // "overflow-y: auto" al modal (ver CSS ".modal-open .modal"); sin ella, el
    // modal de atrás vuelve a su "overflow: hidden" por defecto y ya no se
    // puede hacer scroll para llegar al botón de continuar/guardar. Se
    // restaura la clase a mano si, al cerrarse, todavía queda algún modal abierto.
    $('#ModalNuevaProfesion, #ModalNuevaUniversidad').on('hidden.bs.modal', function() {
        if ($('.modal.show').length) {
            $('body').addClass('modal-open');
        }
    });

    // Agregar una profesión que no está en el select (botón "+")
    // Nombre comparable: sin tildes, sin espacios de más y en mayúsculas (igual que
    // compara la base), para no registrar dos veces la misma profesión/universidad.
    function nombreComparable(texto) {
        return String(texto).normalize('NFD').replace(/[\u0300-\u036f]/g, '')
            .replace(/\s+/g, ' ').trim().toUpperCase();
    }

    // Universidad: además se ignora la sigla entre paréntesis y los signos, y cuenta
    // como la misma si coincide la sigla o si se escribió solo la sigla (igual que
    // UniversidadModelos::BuscarParecidaModelo en el servidor).
    function claveUniversidad(texto) {
        return nombreComparable(String(texto).replace(/\([^)]*\)/g, ' ')).replace(/[^A-Z0-9Ñ ]+/g, ' ').replace(/\s+/g, ' ').trim();
    }
    function siglaUniversidad(texto) {
        const m = String(texto).match(/\(([^)]*)\)/);
        return m ? claveUniversidad(m[1]) : '';
    }
    function mismaUniversidad(escrito, existente) {
        const clave = claveUniversidad(escrito), sigla = siglaUniversidad(escrito), siglaExistente = siglaUniversidad(existente);
        return (clave !== '' && clave === claveUniversidad(existente)) ||
            (siglaExistente !== '' && (siglaExistente === sigla || siglaExistente === clave));
    }

    // Si el nombre escrito ya está en el select, no se registra de nuevo: se
    // selecciona el existente y se avisa. Devuelve true si ya existía.
    function seleccionarSiYaExiste(selector, nombre, etiqueta, modal, esLaMisma) {
        esLaMisma = esLaMisma || function(a, b) { return nombreComparable(a) === nombreComparable(b); };
        const opcion = $(selector).find('option').filter(function() {
            return this.value !== '' && this.value !== 'PENDIENTE' && esLaMisma(nombre, $(this).text());
        }).first();
        if (!opcion.length) return false;

        $(selector).val(opcion.val()).trigger('change.select2');
        if (selector === '#IdUniversidad') actualizarTipoUniversidad(); // tipo + fecha de egreso
        $(modal).modal('hide');
        swal('Ya está registrada', 'La ' + etiqueta + ' "' + opcion.text() + '" ya existe en la lista: se seleccionó, no se registra de nuevo.', 'warning');
        return true;
    }

    $('#btnNuevaProfesion').on('click', function() {
        $('#formNuevaProfesion')[0].reset();
        $('#ModalNuevaProfesion').modal('show');
    });

    $('#formNuevaProfesion').on('submit', function(e) {
        e.preventDefault();

        const nombre = $('#inputNuevaProfesion').val().trim();
        if (!nombre) {
            return;
        }
        if (seleccionarSiYaExiste('#IdProfesion', nombre, 'profesión', '#ModalNuevaProfesion')) {
            return;
        }

        const btnSubmit = $(this).find('button[type="submit"]');
        btnSubmit.prop('disabled', true);

        $.ajax({
            url: 'ajax/ordenpago.ajax.php',
            type: 'POST',
            data: { accion: 'registrarProfesionRapida', nombreProfesion: nombre },
            dataType: 'json',
            success: function(resp) {
                btnSubmit.prop('disabled', false);

                if (!resp.success) {
                    swal('Error', resp.mensaje || 'No se pudo agregar la profesión', 'error');
                    return;
                }

                const prof = resp.profesion;
                const yaExiste = $('#IdProfesion option[value="' + prof.IdProfesion + '"]').length > 0;
                if (!yaExiste) {
                    $('#IdProfesion').append(
                        $('<option></option>').attr('value', prof.IdProfesion).text(prof.NombreProfesion)
                    );
                }
                $('#IdProfesion').val(prof.IdProfesion).trigger('change.select2');

                $('#ModalNuevaProfesion').modal('hide');
                if (resp.duplicado) {
                    swal('Ya está registrada', 'Esa profesión ya existía: se seleccionó del listado, no se registró de nuevo.', 'warning');
                }
            },
            error: function() {
                btnSubmit.prop('disabled', false);
                swal('Error', 'No se pudo agregar la profesión', 'error');
            }
        });
    });

    // ============================================
    // UNIVERSIDAD DE EGRESO: mostrar su tipo (pública/privada/extranjera/convenio)
    // apenas se selecciona, y agregar una nueva al select (botón "+"), igual que
    // con Profesión. Cada universidad del catálogo tiene un tipo fijo que se
    // define al agregarla.
    // ============================================
    const etiquetasTipoUniversidad = {
        PUBLICA: 'PÚBLICA',
        PRIVADA: 'PRIVADA',
        EXTRANJERA: 'EXTRANJERA',
        CONVENIO: 'DE CONVENIO'
    };

    function actualizarTipoUniversidad() {
        const tipo = $('#IdUniversidad').find('option:selected').data('tipo');
        $('#IdUniversidadTipo').text(tipo ? ('TIPO: ' + (etiquetasTipoUniversidad[tipo] || tipo)) : '');
        actualizarEditabilidadMatricula(tipo);
        aplicarEgresoPendiente();
    }

    // "Registrar después" en la universidad: la fecha de egreso también queda pendiente
    // (vacía, bloqueada y sin ser obligatoria). Con una universidad elegida vuelve a pedirse.
    function aplicarEgresoPendiente() {
        const pendiente = $('#IdUniversidad').val() === 'PENDIENTE';
        const $egreso = $('#FechaEgreso');
        if (pendiente) $egreso.val('');
        $egreso.prop('required', !pendiente)
            .attr('placeholder', pendiente ? 'Por registrar' : '');
        // si todo el formulario está bloqueado (estudiante ya registrado), no se habilita aquí
        if (!$('#IdUniversidad').prop('disabled')) $egreso.prop('disabled', pendiente);
    }

    $('#IdUniversidad').on('change', actualizarTipoUniversidad);

    // Universidad PRIVADA, EXTRANJERA o DE CONVENIO: la matrícula suele subir. Solo se avisa;
    // el monto se escribe a mano (la matrícula se puede editar en todos los planes).
    const tiposUniversidadMatriculaEditable = ['PRIVADA', 'EXTRANJERA', 'CONVENIO'];
    var universidadConAumento = false; // var: actualizarPlan la lee
    function actualizarEditabilidadMatricula(tipoUniversidad) {
        universidadConAumento = tiposUniversidadMatriculaEditable.includes(tipoUniversidad);
        $('#avisoUniversidadPrivada').toggle(universidadConAumento && !!$('#tipoPagoCodigo').val());
        // Aviso arriba de las tarjetas del plan: se ve antes de elegirlo
        if (universidadConAumento) {
            $('#avisoUniversidadPrivadaPlanTexto').text(
                'Universidad ' + (etiquetasTipoUniversidad[tipoUniversidad] || tipoUniversidad).toLowerCase() +
                ': el costo de la matrícula puede variar.'
            );
        }
        $('#avisoUniversidadPrivadaPlan').toggle(universidadConAumento);
    }

    // Si el estudiante ya está seleccionado (autocompletado) al cargar la pestaña de pago
    actualizarEditabilidadMatricula($('#IdUniversidad').find('option:selected').data('tipo'));

    $('#btnNuevaUniversidad').on('click', function() {
        $('#formNuevaUniversidad')[0].reset();
        $('#ModalNuevaUniversidad').modal('show');
    });

    $('#formNuevaUniversidad').on('submit', function(e) {
        e.preventDefault();

        const nombre = $('#inputNuevaUniversidad').val().trim();
        const tipo = $('#selectNuevaUniversidadTipo').val();
        if (!nombre || !tipo) {
            return;
        }
        if (seleccionarSiYaExiste('#IdUniversidad', nombre, 'universidad', '#ModalNuevaUniversidad', mismaUniversidad)) {
            actualizarTipoUniversidad();
            return;
        }

        const btnSubmit = $(this).find('button[type="submit"]');
        btnSubmit.prop('disabled', true);

        $.ajax({
            url: 'ajax/ordenpago.ajax.php',
            type: 'POST',
            data: { accion: 'registrarUniversidadRapida', nombreUniversidad: nombre, tipoUniversidad: tipo },
            dataType: 'json',
            success: function(resp) {
                btnSubmit.prop('disabled', false);

                if (!resp.success) {
                    swal('Error', resp.mensaje || 'No se pudo agregar la universidad', 'error');
                    return;
                }

                const univ = resp.universidad;
                const yaExiste = $('#IdUniversidad option[value="' + univ.IdUniversidad + '"]').length > 0;
                if (!yaExiste) {
                    $('#IdUniversidad').append(
                        $('<option></option>').attr('value', univ.IdUniversidad).attr('data-tipo', univ.TipoUniversidad).text(univ.NombreUniversidad)
                    );
                }
                $('#IdUniversidad').val(univ.IdUniversidad).trigger('change.select2');
                actualizarTipoUniversidad();

                $('#ModalNuevaUniversidad').modal('hide');
                if (resp.duplicado) {
                    swal('Ya está registrada', 'La universidad ya existe como "' + univ.NombreUniversidad + '": se seleccionó del listado, no se registró de nuevo.', 'warning');
                }
            },
            error: function() {
                btnSubmit.prop('disabled', false);
                swal('Error', 'No se pudo agregar la universidad', 'error');
            }
        });
    });

    // ============================================
    // PASO 2: SELECCIONAR SEDE, GRADO Y PROGRAMA
    // ============================================
    function cargarProgramasPorSedeYGrado() {
        const grado = $('#gradoAcademico').val();
        const sede = $('#sedePrograma').val();

        $('#tablaPrograma').slideUp();
        $('#seccionPago').slideUp();

        if (!grado) {
            $('#programa').empty().append('<option value="">Seleccione el grado primero...</option>').trigger('change.select2');
            return;
        }

        $.ajax({
            url: 'ajax/programa.ajax.php',
            type: 'POST',
            data: { grado: grado, sede: sede },
            dataType: 'json',
            success: function(response) {
                $('#programa').empty().append('<option value=""></option>');

                // Ya vienen el último registrado primero. Los datos extra (código, versión,
                // inicio, estado) sirven para distinguir programas con el mismo nombre.
                response.forEach(function(p) {
                    $('<option></option>')
                        .val(p.ProgramaID)
                        .text(etiquetaPrograma(p, response))
                        .attr('data-detalle', [p.Codigo, p.Version, p.Sede, 'Inicio ' + mesAnio(p.FechaInicio)].filter(Boolean).join(' · '))
                        .attr('data-estado', p.EstadoClave || '')
                        .attr('data-estado-texto', p.EstadoEtiqueta || '')
                        .appendTo('#programa');
                });
                $('#programa').trigger('change.select2');
            },
            error: function() {
                swal("Error", "No se pudieron obtener los programas", "error");
            }
        });
    }

    $('#gradoAcademico').on('change', cargarProgramasPorSedeYGrado);
    $('#sedePrograma').on('change', cargarProgramasPorSedeYGrado);

    // "2024-03-01" => "03/2024"
    function mesAnio(fecha) {
        return fecha ? fecha.substring(5, 7) + '/' + fecha.substring(0, 4) : '';
    }

    // Paso 2 con buscador. En la lista, cada programa muestra debajo su código,
    // versión, sede, inicio y estado; ya elegido, solo el nombre y su versión/inicio.
    function opcionPrograma(opcion) {
        if (!opcion.id) return opcion.text;
        const $o = $(opcion.element);
        return $('<div class="opcion-programa"></div>')
            .append($('<div class="opcion-programa-nombre"></div>').text(opcion.text))
            .append($('<div class="opcion-programa-detalle"></div>').text($o.data('detalle') || '')
                .append($o.data('estado-texto')
                    ? $('<span class="badge-estado-programa"></span>').addClass('estado-' + $o.data('estado')).text($o.data('estado-texto'))
                    : ''));
    }
    function programaElegido(opcion) {
        if (!opcion.id) return opcion.text;
        const $o = $(opcion.element);
        const detalle = String($o.data('detalle') || '').split(' · ');
        const texto = opcion.text + (detalle.length > 1 ? '  (' + detalle[1] + ' · ' + detalle[detalle.length - 1] + ')' : '');
        // Ya elegido, solo se marca si está concluido (en rojo)
        return $o.data('estado') === 'concluido'
            ? $('<span></span>').text(texto).append($('<span class="badge-estado-programa estado-concluido"></span>').text($o.data('estado-texto')))
            : texto;
    }
    $('#sedePrograma, #gradoAcademico').select2({ width: '100%', dropdownParent: $('#modalPasoPrograma') });
    $('#programa').select2({
        width: '100%',
        dropdownParent: $('#modalPasoPrograma'),
        templateResult: opcionPrograma,
        templateSelection: programaElegido,
        placeholder: 'Seleccione el programa...',
        language: { noResults: function() { return 'No hay programas activos con ese grado/sede'; } }
    });

    // ============================================
    // PASO 3: PLAN DE PAGO (A cuotas / Al contado / Grupal)
    // Se elige el plan con una tarjeta; aparecen solo sus campos, con los montos por
    // defecto del programa (todos editables) y el total se recalcula al escribir.
    // El servidor (OrdenPagoModelos::CalcularPlanPreregistro) hace las mismas cuentas
    // y no guarda si su total no es el que se ve aquí.
    // ============================================
    const MINIMO_GRUPO = 4;
    const MAX_CUOTAS = 60;
    const NOMBRES_PLAN = { REGULAR: 'Plan a cuotas', CONTADO: 'Plan al contado', GRUPAL: 'Plan grupal' };
    let modulosPrograma = 0;
    let numeroCuotasPrograma = 0;          // N° de cuotas definido en Plan de pagos (0 = sin definir)
    let numeroCuotasDefinido = false;
    let gruposPrograma = [];   // grupos del programa con sus integrantes (listarGruposPrograma)
    let codigoGrupoNuevo = ''; // código que llevará un grupo nuevo (GR-n-SIGLA)
    let montosPropios = null;  // "Definir cada cuota": montos de las cuotas 1..N-1 (null = iguales)
    let cuotasPintadas = '';   // qué cuotas hay dibujadas ("N|monto" o "N|propios"), para no redibujar al escribir

    function r2(valor) {
        return Math.round(valor * 100) / 100;
    }
    function formatoBs(valor) {
        return 'Bs. ' + valor.toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    function formatoPorcentaje(valor) {
        return valor.toLocaleString('es-BO', { maximumFractionDigits: 2 }) + ' %';
    }
    // Cuánto sube o baja un monto frente a su base: "descuento de 10 % (− Bs. 150,00)"; null si son iguales
    function variacion(base, valor) {
        const diferencia = r2(valor - base);
        if (base <= 0 || Math.abs(diferencia) < 0.005) return null;
        const porcentaje = r2(Math.abs(diferencia) * 100 / base);
        return {
            sube: diferencia > 0,
            texto: (diferencia > 0 ? 'aumento de ' : 'descuento de ') + formatoPorcentaje(porcentaje) +
                ' (' + (diferencia > 0 ? '+ ' : '− ') + formatoBs(Math.abs(diferencia)) + ')'
        };
    }
    // Número escrito en un campo; null si está vacío o no es número
    function numeroCampo(selector) {
        const texto = String($(selector).val() || '').trim();
        return texto === '' || isNaN(Number(texto)) ? null : r2(Number(texto));
    }
    function planElegido() {
        return $('#tipoPagoCodigo').val() || '';
    }
    // Al contado la orden cobra el programa completo (cuenta de CUOTAS)
    function esProgramaCompleto() {
        return planElegido() === 'CONTADO';
    }
    function costoMatriculaPrograma() {
        return parseFloat($('#costoMatriculaPrograma').val()) || 0;
    }
    function costoPrograma() {
        return parseFloat($('#costoTotalPrograma').val()) || 0;
    }
    // N° de cuotas del programa: el de Plan de pagos o, sin definir, uno por módulo
    function cuotasPorDefecto() {
        return numeroCuotasPrograma || modulosPrograma || 1;
    }
    // Cuota redondeada (misma regla que el servidor, PagoProgramaModelos::CuotaRedondeada):
    // exacta si alcanza; si no, sube a múltiplos de 10 (o de 1) y la última ajusta
    function cuotaRedondeada(total, n) {
        total = r2(total);
        if (n <= 1 || total <= 0) return total;
        const base = total / n;
        if (Math.abs(base - Math.round(base)) < 0.005) return r2(base);
        for (const multiplo of [10, 1]) {
            const cuota = Math.ceil(Math.round(base * 1e6) / 1e6 / multiplo) * multiplo;
            if (r2(total - cuota * (n - 1)) > 0) return cuota;
        }
        return r2(base);
    }
    // "12 cuotas de Bs. 2.500,00" o "11 cuotas de Bs. 2.730,00 y la última de Bs. 2.700,00"
    function textoCuotas(n, cuota, ultima) {
        if (n === 1) return '1 cuota de ' + formatoBs(cuota);
        if (Math.abs(ultima - cuota) < 0.005) return n + ' cuotas de ' + formatoBs(cuota);
        return (n - 1) + (n - 1 === 1 ? ' cuota' : ' cuotas') + ' de ' + formatoBs(cuota) + ' y la última de ' + formatoBs(ultima);
    }

    // Las cuentas del plan con lo escrito: { error } o los montos
    function calcularPlan() {
        const plan = planElegido();
        if (!plan) return { error: 'Elija el plan de pago: A cuotas, Al contado o Grupal.' };
        const costoMat = costoMatriculaPrograma(), costoProg = costoPrograma();
        const matricula = numeroCampo('#montoMatricula');
        if (matricula === null) return { error: 'Escriba el monto de la matrícula (0 si no se cobra).' };
        if (matricula < 0) return { error: 'La matrícula no puede ser negativa.' };
        if (costoMat > 0 && matricula - costoMat * 2 > 0.005) {
            return { error: 'La matrícula no puede pasar del doble de su costo (' + formatoBs(costoMat * 2) + ').' };
        }

        const colegiatura = numeroCampo('#montoColegiatura');
        if (colegiatura === null || colegiatura <= 0) return { error: 'Escriba el total del programa, mayor a 0.' };
        if (costoProg > 0 && colegiatura - costoProg * 2 > 0.005) {
            return { error: 'El total del programa no puede pasar del doble de su costo (' + formatoBs(costoProg * 2) + ').' };
        }

        if (plan === 'CONTADO') {
            let porcentaje = numeroCampo('#porcentajeContado');
            if (porcentaje === null) porcentaje = 0;
            if (porcentaje < 0 || porcentaje > 100) return { error: 'El descuento debe estar entre 0 y 100 %.' };
            const base = r2(matricula + colegiatura);
            const descuento = r2(base * porcentaje / 100);
            const total = r2(base - descuento);
            if (total <= 0) return { error: 'El total a pagar debe ser mayor a 0.' };
            return { plan: plan, matricula: matricula, colegiatura: colegiatura, porcentaje: porcentaje,
                     base: base, descuento: descuento, total: total, orden: total };
        }

        // A cuotas y Grupal: N° de cuotas (de Plan de pagos, editable) y cuota calculada; el
        // total del programa no cambia con el N° de cuotas (la última cuota ajusta)
        const textoN = String($('#numeroCuotas').val() || '').trim();
        if (!/^\d+$/.test(textoN) || +textoN < 1 || +textoN > 60) {
            return { error: 'El N° de cuotas debe ser un número entero entre 1 y 60.' };
        }
        const n = parseInt(textoN, 10);
        const cuota = cuotaRedondeada(colegiatura, n);
        let ultima = r2(colegiatura - cuota * (n - 1));
        // Montos definidos a mano (cuotas 1..N-1); la última lleva lo que falta del total
        let montos = null;
        if (montosPropios && montosPropios.length === n - 1 && n > 1) {
            for (let i = 0; i < montosPropios.length; i++) {
                if (montosPropios[i] === null || montosPropios[i] <= 0) return { error: 'El monto de la cuota ' + (i + 1) + ' debe ser mayor a 0.' };
            }
            const suma = r2(montosPropios.reduce(function(a, b) { return a + b; }, 0));
            if (r2(colegiatura - suma) <= 0) {
                return { error: 'Las cuotas 1 a ' + (n - 1) + ' suman ' + formatoBs(suma) + ' y no dejan nada para la última (total ' + formatoBs(colegiatura) + ').' };
            }
            ultima = r2(colegiatura - suma);
            if (montosPropios.some(function(m) { return Math.abs(m - cuota) >= 0.005; })) montos = montosPropios.slice();
        }
        return { plan: plan, matricula: matricula, n: n, cuota: cuota, ultima: ultima, montos: montos, totalPrograma: colegiatura,
                 total: r2(matricula + colegiatura), orden: matricula,
                 porcentaje: numeroCampo('#porcentajeGrupal') || 0 };
    }
    function errorPlan() {
        return calcularPlan().error || '';
    }

    // Muestra los campos del plan elegido y recalcula el total en vivo
    function actualizarPlan() {
        const plan = planElegido();
        $('.plan-tarjeta').each(function() {
            const activa = $(this).data('plan') === plan;
            $(this).toggleClass('activa', activa).attr('aria-checked', activa ? 'true' : 'false');
        });
        $('#textoElegirPlan').toggle(!plan);
        $('#bloqueMontosPlan').toggle(!!plan);
        $('.plan-campos').each(function() {
            $(this).toggle(String($(this).data('planes')).split(' ').indexOf(plan) !== -1);
        });
        $('#tituloMontosPlan').text(NOMBRES_PLAN[plan] || 'Montos');
        $('#ayudaMatricula').text('Costo: ' + formatoBs(costoMatriculaPrograma()) + ' · 0 = no se cobra');
        $('#ayudaColegiatura').text('Costo en Programas: ' + formatoBs(costoPrograma()));
        const nPantalla = parseInt($('#numeroCuotas').val(), 10);
        $('#ayudaCuotas').text(nPantalla && nPantalla !== cuotasPorDefecto()
            ? 'Cambiado (' + (numeroCuotasDefinido ? 'Plan de pagos' : 'uno por módulo') + ': ' + cuotasPorDefecto() + ')'
            : (numeroCuotasDefinido ? 'De Plan de pagos' : 'Uno por módulo (sin definir en Plan de pagos)'));
        $('#avisoUniversidadPrivada').toggle(!!plan && universidadConAumento);

        const c = calcularPlan();
        const conError = !!plan && !!c.error;
        $('#errorPlan').toggle(conError).html(conError ? '<i class="fa fa-exclamation-circle"></i> ' + c.error : '');
        $('#totalPlan').toggleClass('con-error', conError);
        $('#etiquetaDescuentoPlan').text(plan === 'GRUPAL' ? 'Descuento grupal' : 'Descuento');
        pintarCuotasPropias(c);
        if (!c.error && c.plan !== 'CONTADO' && c.montos) {
            $('#montoCuota').val('Varía');
            $('#ayudaCuota').text('Definidas a mano');
        } else if (!c.error && c.plan !== 'CONTADO') {
            $('#montoCuota').val(c.cuota.toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 }));
            $('#ayudaCuota').text(Math.abs(c.ultima - c.cuota) < 0.005 ? 'Total ÷ N° de cuotas' : 'La última: ' + formatoBs(c.ultima));
        } else {
            $('#montoCuota').val('');
            $('#ayudaCuota').text('Total ÷ N° de cuotas');
        }
        if (c.error) {
            $('#formulaPlan').text('');
            $('#totalPlanMonto').text('—');
            $('#detallePlan').text('');
            $('#descuentoContadoBs').text('− Bs. 0,00');
            $('#montoAPagar').val('0');
        } else if (c.plan === 'CONTADO') {
            $('#descuentoContadoBs').text('− ' + formatoBs(c.descuento));
            $('#formulaPlan').html('Base: ' + formatoBs(c.matricula) + ' + ' + formatoBs(c.colegiatura) + ' = <strong>' + formatoBs(c.base) + '</strong>' +
                (c.descuento > 0 ? ' · Descuento ' + formatoPorcentaje(c.porcentaje) + ': <strong>− ' + formatoBs(c.descuento) + '</strong>' : ' · Sin descuento'));
            $('#etiquetaTotalPlan').text('Total a pagar');
            $('#totalPlanMonto').text(formatoBs(c.total));
            $('#detallePlan').text('Una sola orden por matrícula + programa. Al validar el voucher el programa queda pagado.');
            $('#montoAPagar').val(c.orden.toFixed(2));
        } else {
            $('#formulaPlan').html('Matrícula ' + formatoBs(c.matricula) + ' + <strong>total del programa ' + formatoBs(c.totalPrograma) + '</strong>' +
                ' en ' + (c.montos ? c.n + ' cuotas de montos distintos' : textoCuotas(c.n, c.cuota, c.ultima)) +
                (c.porcentaje > 0 ? ' · descuento ' + formatoPorcentaje(c.porcentaje) : ''));
            $('#etiquetaTotalPlan').text('Total');
            $('#totalPlanMonto').text(formatoBs(c.total));
            $('#detallePlan').text(c.matricula > 0
                ? 'Esta orden cobra la matrícula (' + formatoBs(c.matricula) + '); las cuotas se pagan después, una orden por cuota.'
                : 'La matrícula no se cobra: esta orden queda en Bs. 0,00; las cuotas se pagan después.');
            $('#montoAPagar').val(c.orden.toFixed(2));
        }

        // Cuotas frente a módulos, para ver si cada cuota cubre un módulo
        const $aviso = $('#avisoModulosCuotas');
        if (c.error || c.plan === 'CONTADO' || !modulosPrograma) {
            $aviso.hide();
        } else if (c.n === modulosPrograma) {
            $aviso.removeClass('text-warning').addClass('text-success').show()
                .html('<i class="fa fa-check-circle"></i> Una cuota por módulo.');
        } else {
            $aviso.removeClass('text-success').addClass('text-warning').show()
                .html('<i class="fa fa-exclamation-triangle"></i> El programa tiene ' + modulosPrograma + (modulosPrograma === 1 ? ' módulo' : ' módulos') +
                    ' y se eligieron ' + c.n + (c.n === 1 ? ' cuota' : ' cuotas') + ': los pagos no coinciden uno a uno con los módulos.');
        }

        if (plan === 'GRUPAL') mostrarGrupo();

        // Al contado se deposita en la cuenta de CUOTAS; en los otros planes, en la de MATRÍCULA
        if (programaCuentasCargadas && tipoCuentaDeposito() !== tipoCuentaCargada) {
            cargarCuentasPrograma(programaCuentasCargadas);
        } else {
            actualizarTituloDeposito();
        }
    }

    // ---------- "Definir cada cuota": una casilla por cuota; la última es lo que falta
    function pintarCuotasPropias(c) {
        const plan = planElegido();
        const n = parseInt($('#numeroCuotas').val(), 10) || 0;
        const total = numeroCampo('#montoColegiatura') || 0;
        const valido = (plan === 'REGULAR' || plan === 'GRUPAL') && n > 1 && n <= MAX_CUOTAS && total > 0;
        if (montosPropios && montosPropios.length !== n - 1) montosPropios = null; // cambió el N° de cuotas
        $('#montosCuotas').val(c && c.montos ? JSON.stringify(c.montos) : '');
        $('#marcaCuotasPropias').toggle(!!(c && c.montos));
        $('#btnDefinirCuotas').prop('disabled', !valido);
        if (!valido) {
            $('#listaCuotas').empty();
            $('#sumaCuotas').text('');
            cuotasPintadas = '';
            return;
        }
        const cuota = cuotaRedondeada(total, n);
        const clave = n + '|' + (montosPropios ? 'propios' : cuota);
        if (clave !== cuotasPintadas) {
            const $lista = $('#listaCuotas').empty();
            for (let i = 0; i < n - 1; i++) {
                const valor = montosPropios ? montosPropios[i] : cuota;
                $lista.append($('<label class="cuota-celda">')
                    .append($('<span class="cuota-num">').text(i + 1))
                    .append($('<input type="number" class="form-control form-control-sm cuota-monto" min="0.01" step="0.01" inputmode="decimal">')
                        .attr('data-i', i).val(valor === null ? '' : Number(valor).toFixed(2))));
            }
            $lista.append($('<div class="cuota-celda cuota-ultima" title="La última cuota es lo que falta del total del programa">')
                .append($('<span class="cuota-num">').text(n))
                .append($('<span class="cuota-resto" id="cuotaUltima">')));
            cuotasPintadas = clave;
        }
        const suma = montosPropios
            ? r2(montosPropios.reduce(function(a, b) { return a + (b || 0); }, 0))
            : r2(cuota * (n - 1));
        const ultima = r2(total - suma);
        $('#cuotaUltima').text(formatoBs(ultima)).toggleClass('text-danger', ultima <= 0);
        $('#sumaCuotas').html('La cuota ' + n + ' lleva lo que falta · suman <strong>' + formatoBs(total) + '</strong> (total del programa)');
        $('#btnIgualarCuotas').toggle(!!montosPropios);
    }
    $('#btnDefinirCuotas').on('click', function() {
        const abierto = !$('#panelCuotas').is(':visible');
        $('#panelCuotas').slideToggle(150);
        $(this).attr('aria-expanded', abierto ? 'true' : 'false')
            .find('i').toggleClass('fa-chevron-right', !abierto).toggleClass('fa-chevron-down', abierto);
    });
    $('#listaCuotas').on('input', '.cuota-monto', function() {
        montosPropios = $('#listaCuotas .cuota-monto').map(function() {
            const v = String($(this).val() || '').trim();
            return v === '' || isNaN(Number(v)) ? null : r2(Number(v));
        }).get();
        cuotasPintadas = (montosPropios.length + 1) + '|propios'; // no redibujar: se pierde el cursor
        actualizarPlan();
    });
    $('#listaCuotas').on('keydown', '.cuota-monto', function(e) {
        if (['-', '+', 'e', 'E'].indexOf(e.key) !== -1) e.preventDefault();
    });
    $('#btnIgualarCuotas').on('click', function() {
        montosPropios = null;
        actualizarPlan();
    });

    // Montos por defecto del programa (al elegir plan o programa); todos editables
    function cargarValoresPorDefecto() {
        montosPropios = null;
        $('#montoMatricula').val(costoMatriculaPrograma().toFixed(2));
        $('#montoColegiatura').val(costoPrograma().toFixed(2));
        $('#numeroCuotas').val(cuotasPorDefecto());
        $('#porcentajeContado').val('0');
        $('#porcentajeGrupal').val('0');
        if (planElegido() === 'GRUPAL') aplicarPlanDelGrupo();
        actualizarPlan();
    }

    // ---------- Plan Grupal: grupos del programa e integrantes
    function cargarGruposPrograma(programaId) {
        const $select = $('#codigoGrupo');
        gruposPrograma = [];
        codigoGrupoNuevo = '';
        $select.html('<option value="">NUEVO GRUPO</option>');
        mostrarGrupo();
        if (!programaId) return;
        $.ajax({
            url: 'ajax/ordenpago.ajax.php',
            type: 'POST',
            data: { accion: 'listarGruposPrograma', programaID: programaId },
            dataType: 'json',
            success: function(resp) {
                if (String($('#programa').val()) !== String(programaId)) return; // se cambió de programa
                gruposPrograma = resp.grupos || [];
                codigoGrupoNuevo = resp.siguienteCodigo || '';
                $select.empty().append($('<option value="">').text('NUEVO GRUPO' + (codigoGrupoNuevo ? ' (' + codigoGrupoNuevo + ')' : '')));
                gruposPrograma.forEach(function(g) {
                    $select.append($('<option>').val(g.CodigoGrupo)
                        .text(g.CodigoGrupo + ' · ' + g.Cantidad + (Number(g.Cantidad) === 1 ? ' integrante' : ' integrantes')));
                });
                mostrarGrupo();
            }
        });
    }
    function grupoElegido() {
        const codigo = $('#codigoGrupo').val();
        return gruposPrograma.find(function(g) { return g.CodigoGrupo === codigo; }) || null;
    }
    // Quiénes ya están en el grupo (nombre y C.I.), cuántos serán y si llega al mínimo
    function mostrarGrupo() {
        const g = grupoElegido();
        const miembros = g && g.Miembros ? g.Miembros : [];
        const total = miembros.length + 1; // con este estudiante
        $('#conteoGrupo').text(miembros.length + (miembros.length === 1 ? ' ya inscrito' : ' ya inscritos') + ' · ' + total + ' con este estudiante');
        const $lista = $('#miembrosGrupo').empty();
        if (!miembros.length) {
            $lista.append($('<div class="text-muted">').text('Grupo nuevo' + (codigoGrupoNuevo && !g ? ' (' + codigoGrupoNuevo + ')' : '') +
                ': este estudiante será el primer integrante.'));
        } else {
            const $ol = $('<ol class="mb-0 pl-3">');
            miembros.forEach(function(m) {
                $ol.append($('<li>').text(m.Nombre + ' · C.I. ' + (m.Ci || '-')));
            });
            $lista.append($ol);
        }
        const completo = total >= MINIMO_GRUPO;
        $('#avisoGrupo').toggleClass('text-success', completo).toggleClass('text-warning', !completo).html(completo
            ? '<i class="fa fa-check-circle"></i> El grupo tendrá ' + total + ' integrantes (mínimo ' + MINIMO_GRUPO + ').'
            : '<i class="fa fa-exclamation-triangle"></i> El grupo tendrá ' + total + (total === 1 ? ' integrante' : ' integrantes') +
              ': el Plan Grupal pide más de 3 (mínimo ' + MINIMO_GRUPO + '). Se puede guardar; faltan ' + (MINIMO_GRUPO - total) + ' para completarlo.');
    }
    // Al sumarse a un grupo ya armado se proponen sus mismos montos (siguen editables)
    function aplicarPlanDelGrupo() {
        const g = grupoElegido();
        if (!g || !g.Plan) return;
        if (g.Plan.Matricula !== null) $('#montoMatricula').val(Number(g.Plan.Matricula).toFixed(2));
        if (g.Plan.NumeroCuotas) $('#numeroCuotas').val(g.Plan.NumeroCuotas);
        if (g.Plan.MontoPrograma) {
            $('#montoColegiatura').val(Number(g.Plan.MontoPrograma).toFixed(2));
            const costo = costoPrograma();
            $('#porcentajeGrupal').val(costo > 0 ? Math.max(0, r2((costo - g.Plan.MontoPrograma) * 100 / costo)) : 0);
        }
    }

    // ---------- Eventos
    $('.plan-tarjeta').on('click', function() {
        const plan = $(this).data('plan');
        if (plan !== planElegido()) $('#tipoPagoCodigo').val(plan).trigger('change');
    });
    $('#tipoPagoCodigo').on('change', function() {
        if (planElegido() === 'GRUPAL') cargarGruposPrograma($('#programa').val());
        cargarValoresPorDefecto();
    });
    $('#codigoGrupo').on('change', function() {
        if (grupoElegido()) aplicarPlanDelGrupo();
        actualizarPlan();
    });
    // Descuento (%) de A cuotas y Grupal → total del programa; total escrito a mano → su %
    // equivalente. Con cuotas definidas a mano, la última absorbe el cambio del total.
    $('#porcentajeGrupal').on('input', function() {
        const p = numeroCampo('#porcentajeGrupal');
        if (p !== null && p >= 0 && p <= 100) $('#montoColegiatura').val(r2(costoPrograma() * (1 - p / 100)).toFixed(2));
        actualizarPlan();
    });
    $('#montoColegiatura').on('input', function() {
        if (planElegido() === 'GRUPAL' || planElegido() === 'REGULAR') {
            const total = numeroCampo('#montoColegiatura'), costo = costoPrograma();
            if (total !== null && costo > 0) $('#porcentajeGrupal').val(Math.max(0, r2((costo - total) * 100 / costo)));
        }
        actualizarPlan();
    });
    // El N° de cuotas solo cambia la cuota: el total del programa queda igual
    $('#montoMatricula, #porcentajeContado, #numeroCuotas').on('input', actualizarPlan);
    // Montos: sin signo ni exponente (no se aceptan negativos)
    $('.monto-plan').on('keydown', function(e) {
        if (['-', '+', 'e', 'E'].indexOf(e.key) !== -1 || (this.id === 'numeroCuotas' && ['.', ','].indexOf(e.key) !== -1)) e.preventDefault();
    });

    actualizarPlan();
    // Fecha de la orden: hoy y bloqueada; con la casilla se puede cambiar. Al
    // desmarcarla (o con "Limpiar") vuelve a hoy.
    const hoyOrden = $('#fechaOrdenPreregistro').attr('max');
    function bloquearFechaOrden(editable) {
        $('#fechaOrdenPreregistro').prop('readonly', !editable);
        if (!editable) $('#fechaOrdenPreregistro').val(hoyOrden).trigger('change');
    }
    $('#chkModificarFechaOrden').on('change', function() {
        bloquearFechaOrden(this.checked);
        if (this.checked) $('#fechaOrdenPreregistro').trigger('focus');
    });
    $('#formPreregistro').on('reset', function() {
        $('#chkModificarFechaOrden').prop('checked', false);
        setTimeout(function() { bloquearFechaOrden(false); }, 0);
    });

    $('#programa').on('change', function() {
        const programaId = $(this).val();

        if (programaId) {
            $.ajax({
                url: 'ajax/programa.ajax.php',
                type: 'POST',
                data: { idprograma: programaId },
                dataType: 'json',
                success: function(respuesta) {
                    // Detalle: solo sede, módulos y costos
                    $('#proModulos').text(respuesta.Modulos);
                    $('#proSede').text(respuesta.Sede);

                    const costoMatricula = parseFloat(respuesta.CostoMatricula) || 0;
                    const costoPrograma = parseFloat(respuesta.Costo) || 0;

                    $('#proMatricula').text('Bs. ' + costoMatricula.toFixed(2));
                    $('#proPrograma').text('Bs. ' + costoPrograma.toFixed(2));

                    // Guardar en campos hidden
                    $('#costoMatriculaPrograma').val(costoMatricula.toFixed(2));
                    $('#costoTotalPrograma').val(costoPrograma.toFixed(2));
                    modulosPrograma = parseInt(respuesta.Modulos, 10) || 0;
                    // N° de cuotas definido en Plan de pagos (migración 44); sin definir, uno por módulo
                    numeroCuotasPrograma = parseInt(respuesta.NumeroCuotas, 10) || 0;
                    numeroCuotasDefinido = numeroCuotasPrograma > 0;

                    // Mostrar tabla y siguiente sección
                    $('#tablaPrograma').slideDown();
                    $('#seccionPago').slideDown();

                    // Montos por defecto del programa en el plan elegido
                    cargarValoresPorDefecto();

                    // Cuentas del programa: de MATRÍCULA, o de CUOTAS si es Al contado
                    cargarCuentasPrograma(programaId);

                    // Los grupos son por programa: al cambiar de programa se recargan
                    if ($('#tipoPagoCodigo').val() === 'GRUPAL') {
                        cargarGruposPrograma(programaId);
                    }
                },
                error: function() {
                    swal("Error", "No se pudieron obtener los detalles del programa", "error");
                }
            });
        } else {
            $('#tablaPrograma').slideUp();
            $('#seccionPago').slideUp();
        }
    });

    // Cuenta de depósito según lo que se paga: la matrícula va a la cuenta de MATRÍCULA;
    // al Contado sin matrícula la orden cobra el programa completo → cuenta de CUOTAS.
    var programaCuentasCargadas = null, tipoCuentaCargada = null; // var: se usa antes de esta línea al iniciar
    function actualizarResumenCuentaPreregistro() {
        $('#resumenCuentaPago').text($('#cuentaPago').val() ? $('#cuentaPago option:selected').text() : '-');
    }
    function actualizarTituloDeposito() {
        $('#tituloDepositoPreregistro').text(tipoCuentaDeposito() === 'CUOTAS' ? 'Depósito del programa (cuenta de cuotas)' : 'Depósito de la matrícula');
    }
    function tipoCuentaDeposito() {
        return esProgramaCompleto() ? 'CUOTAS' : 'MATRICULA';
    }
    function cargarCuentasPrograma(programaId) {
        const tipo = tipoCuentaDeposito();
        programaCuentasCargadas = programaId;
        tipoCuentaCargada = tipo;
        actualizarTituloDeposito();
        $('#cuentaPago').html('<option value="">Cargando cuentas...</option>');
        $.ajax({
            url: 'ajax/programacuenta.ajax.php',
            type: 'POST',
            data: { accion: 'listarOptionsHtml', ProgramaID: programaId, TipoCuenta: tipo },
            success: function(html) {
                if (tipo !== tipoCuentaCargada) return; // se cambió el plan mientras cargaba
                $('#cuentaPago').html(html);
                // Si falta la cuenta, se registra aquí mismo sin perder lo llenado
                CuentaRapida.preparar('#cuentaPago', programaId, tipo);
                actualizarResumenCuentaPreregistro();
            },
            error: function() {
                $('#cuentaPago').html('<option value="">No se pudieron cargar las cuentas</option>');
            }
        });
    }

    // ============================================
    // VALIDACIÓN Y ENVÍO DEL FORMULARIO
    // ============================================
    const formPreregistroEl = document.getElementById('formPreregistro');
    // El botón vive en el modal de confirmación (fuera de #formPreregistro en el
    // DOM, aunque asociado a él vía form="formPreregistro"), por eso se busca
    // por su name en toda la página en vez de como descendiente del form.
    const btnRegistrarOrdenPago = document.querySelector('button[name="registrarOrdenPago"]');
    let envioEnCurso = false;

    // Dispara el envío real haciendo click en el botón (así el navegador sí incluye
    // su name="registrarOrdenPago" en el POST; form.submit() por script NO lo haría).
    function enviarFormularioPreregistro() {
        envioEnCurso = true;
        btnRegistrarOrdenPago.click();
    }

    $('#formPreregistro').on('submit', function(e) {

        if (envioEnCurso) {
            // Reenvío nativo ya autorizado tras crear al estudiante (ver más abajo)
            return true;
        }

        e.preventDefault();

        const fechaMatricula = $('input[name="fechaInscripcion"]').val();
        if (!fechaMatricula) {
            swal("Error", "Por favor seleccione la fecha de orden", "error");
            return false;
        }

        const programaID = $('#programa').val();
        if (!programaID) {
            swal("Error", "Por favor seleccione un programa", "error");
            return false;
        }

        if (!$('#cuentaPago').val()) {
            swal("Error", "Por favor seleccione la cuenta a la que el estudiante debe depositar", "error");
            return false;
        }

        // Plan de pago: mismas cuentas que hará el servidor
        const errorDelPlan = errorPlan();
        if (errorDelPlan) {
            swal("Error", errorDelPlan, "error");
            return false;
        }

        const estudianteID = $('#selectedEstudianteID').val();

        if (estudianteID) {
            // Estudiante ya existente: se envía el formulario tal cual
            enviarFormularioPreregistro();
            return false;
        }

        // Estudiante nuevo: se deben haber completado sus datos en el PASO 1
        if (!formPreregistroEl.checkValidity()) {
            formPreregistroEl.reportValidity();
            return false;
        }

        // Se registra primero al estudiante (vía AJAX) y recién con su ID se envía la orden
        $.ajax({
            url: 'ajax/ordenpago.ajax.php',
            type: 'POST',
            data: {
                accion: 'registrarEstudianteRapido',
                Ci: $('#inputCi').val(),
                Complemento: $('#inputComplemento').val(),
                Exp: $('#selectExpedido').val(),
                Nombre: $('#inputNombres').val(),
                Apaterno: $('#apaterno').val(),
                Amaterno: $('#amaterno').val(),
                Sexo: $('#Sexo').val(),
                FechaNacimiento: $('#fechaNacimiento').val(),
                Edad: $('#Edad').val(),
                Lugarn: $('#Lugarn').val(),
                Correo: $('#emailInput').val(),
                IdProfesion: $('#IdProfesion').val(),
                Trabajo: $('#Trabajo').val(),
                Direccion: $('#direccionInput').val(),
                Telefono: $('#inputTelefono').val(),
                Celular: $('#inputCelular').val(),
                IdUniversidad: $('#IdUniversidad').val(),
                FechaEgreso: $('#FechaEgreso').val()
            },
            dataType: 'json',
            success: function(resp) {
                if (resp.success) {
                    $('#selectedEstudianteID').val(resp.estudianteID);
                    enviarFormularioPreregistro();
                } else {
                    swal("Error", resp.mensaje || "No se pudo registrar al estudiante", "error");
                }
            },
            error: function() {
                swal("Error", "No se pudo registrar al estudiante", "error");
            }
        });

        return false;
    });

    // ============================================
    // RESET FORM
    // ============================================
    $('button[type="reset"]').on('click', function() {
        location.reload();
    });

    // Convertir texto a mayúsculas automáticamente
    $('#inputComplemento, #inputNombres, #apaterno, #amaterno').on('input', function() {
        this.value = this.value.toUpperCase();
    });

    // Validar solo números en CI, Teléfono y Celular
    $('#inputCi, #inputTelefono, #inputCelular').on('keypress', function(e) {
        if (e.which < 48 || e.which > 57) {
            e.preventDefault();
        }
    });

    // Validar solo letras en nombres y apellidos
    $('#inputNombres, #apaterno, #amaterno').on('keypress', function(e) {
        const char = String.fromCharCode(e.which);
        if (!/[A-Za-zñÑáéíóúÁÉÍÓÚ\s]/.test(char)) {
            e.preventDefault();
        }
    });

    // Validar edad mínima (debe ser mayor de 15 años)
    $('#fechaNacimiento').on('change', function() {
        const birthDate = new Date(this.value);
        const today = new Date();

        let edad = today.getFullYear() - birthDate.getFullYear();
        const mes = today.getMonth() - birthDate.getMonth();
        if (mes < 0 || (mes === 0 && today.getDate() < birthDate.getDate())) {
            edad--;
        }

        if (edad < 15) {
            alert('El estudiante debe tener al menos 15 años de edad.');
            this.value = '';
        } else {
            $('#Edad').val(edad);
        }
    });

    // Fecha de egreso: como mínimo a los 15 años de edad (nacimiento + 15 años) y como
    // máximo hoy (atributo max). Se marca inválida con un mensaje propio para que
    // "Siguiente" no deje avanzar; el servidor aplica la misma regla.
    const EDAD_MINIMA_EGRESO = 15;
    function validarFechaEgreso() {
        const $egreso = $('#FechaEgreso');
        const nacimiento = $('#fechaNacimiento').val();
        let mensaje = '';

        if (nacimiento) {
            const [anio, mes, dia] = nacimiento.split('-');
            const minima = (parseInt(anio, 10) + EDAD_MINIMA_EGRESO) + '-' + mes + '-' + dia;
            $egreso.attr('min', minima);
            if ($egreso.val() && $egreso.val() < minima) {
                mensaje = 'La fecha de egreso debe ser al menos ' + EDAD_MINIMA_EGRESO +
                    ' años posterior a la fecha de nacimiento (desde el ' + [dia, mes, parseInt(anio, 10) + EDAD_MINIMA_EGRESO].join('/') + ').';
            }
        } else {
            $egreso.removeAttr('min');
        }
        $egreso[0].setCustomValidity(mensaje);
    }
    $('#fechaNacimiento, #FechaEgreso').on('change', validarFechaEgreso);

    // ============================================
    // TABLA DE PREREGISTROS PENDIENTES (CRUD)
    // ============================================

    function renderTablaPreregistros(lista) {
        if (!lista || lista.length === 0) {
            $('#tablaPreregistrosBody').html('<tr><td colspan="7" class="text-center text-muted"><i class="flaticon2-information"></i> No hay preregistros que coincidan con la búsqueda</td></tr>');
            return;
        }

        let html = '';
        lista.forEach(function(pr, idx) {
            const nombreCompleto = ((pr.Apaterno || '') + ' ' + (pr.Amaterno || '') + ' ' + (pr.Nombre || '')).trim();
            const fechaCorta = pr.FechaGeneracion ? pr.FechaGeneracion.substring(0, 10).split('-').reverse().join('/') : '';

            html += '<tr>' +
                '<td class="text-center">' + (idx + 1) + '</td>' +
                '<td>' + nombreCompleto + '</td>' +
                '<td>' + (pr.Ci || '') + '</td>' +
                '<td>' + pr.NombrePrograma + ' (' + pr.CodigoPrograma + ')</td>' +
                '<td>' + (pr.Sede || '') + '</td>' +
                '<td>' + fechaCorta + '</td>' +
                '<td class="text-center"><div class="acciones-preregistro">' +
                    '<button type="button" class="btn btn-accion btn-info btn-ver-detalle-preregistro" data-id="' + pr.IdOrdenPago + '" title="Ver Detalle"><i class="fa fa-eye"></i></button>' +
                    '<button type="button" class="btn btn-accion-texto btn-success btn-generar-orden" data-id="' + pr.IdOrdenPago + '" title="Generar Orden de Pago"><i class="fa fa-file-invoice"></i> Generar Orden</button>' +
                    '<a href="inscripcion?orden=' + pr.IdOrdenPago + '" class="btn btn-accion-texto btn-primary btn-validar-voucher" title="Validar el voucher en Inscripción"><i class="fa fa-check-circle"></i> Validar</a>' +
                    '<button type="button" class="btn btn-accion btn-warning btn-editar-preregistro" data-id="' + pr.IdOrdenPago + '" data-pagocompleto="' + pr.pagoCompleto + '" title="Editar"><i class="fa fa-edit"></i></button>' +
                    '<button type="button" class="btn btn-accion btn-danger btn-anular-preregistro" data-id="' + pr.IdOrdenPago + '" title="Anular"><i class="fa fa-trash"></i></button>' +
                '</div></td>' +
            '</tr>';
        });

        $('#tablaPreregistrosBody').html(html);
    }

    // Dataset completo en memoria (se filtra en el cliente). Se precarga desde el
    // servidor para que los filtros funcionen de una vez, sin esperar un refresh.
    let preregistrosData = [];
    try {
        const datosIniciales = document.getElementById('datosPreregistrosIniciales');
        preregistrosData = datosIniciales ? (JSON.parse(datosIniciales.textContent) || []) : [];
    } catch (e) {
        preregistrosData = [];
    }

    function poblarFiltroProgramas() {
        const seleccionActual = $('#filtroPreregistroPrograma').val();
        const vistos = {};
        let opciones = '<option value="">Todos los programas</option>';

        const unicos = [];
        preregistrosData.forEach(function(pr) {
            const clave = pr.ProgramaID || (pr.NombrePrograma + '|' + pr.CodigoPrograma);
            if (vistos[clave]) return;
            vistos[clave] = true;
            unicos.push({ clave: clave, NombrePrograma: pr.NombrePrograma, Version: pr.VersionPrograma, Estado: pr.EstadoPrograma, Sede: pr.Sede });
        });
        unicos.forEach(function(u) {
            const etiqueta = $('<div>').text(etiquetaPrograma(u, unicos)).html();
            opciones += '<option value="' + $('<div>').text(u.clave).html() + '">' + etiqueta + '</option>';
        });

        // trigger('change') es necesario para que Select2 actualice el texto
        // visible (un .val() plano no repinta el widget).
        $('#filtroPreregistroPrograma').html(opciones).val(seleccionActual || '').trigger('change');
    }

    function quitarAcentosPreregistro(texto) {
        return (texto || '').toString().normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
    }

    function aplicarFiltrosPreregistro() {
        // Busca por CI, nombre o apellidos: cada palabra escrita debe aparecer
        // en alguno de esos datos (en cualquier orden, sin importar tildes).
        const palabras = quitarAcentosPreregistro($('#filtroPreregistroCi').val().trim())
            .split(/\s+/).filter(Boolean);
        const programa = $('#filtroPreregistroPrograma').val();
        const sede = $('#filtroPreregistroSede').val();

        const filtrada = preregistrosData.filter(function(pr) {
            if (palabras.length) {
                const texto = quitarAcentosPreregistro([pr.Ci, pr.Apaterno, pr.Amaterno, pr.Nombre].join(' '));
                if (!palabras.every(function(p) { return texto.indexOf(p) !== -1; })) return false;
            }
            if (sede && (pr.Sede || '') !== sede) return false;
            if (programa) {
                const clave = pr.ProgramaID || (pr.NombrePrograma + '|' + pr.CodigoPrograma);
                if (String(clave) !== String(programa)) return false;
            }
            return true;
        });

        renderTablaPreregistros(filtrada);
        $('#contadorPreregistros').text(filtrada.length + ' de ' + preregistrosData.length + ' preregistro(s)');
    }

    $('#filtroPreregistroCi').on('input', aplicarFiltrosPreregistro);
    $('#filtroPreregistroPrograma, #filtroPreregistroSede').on('change', aplicarFiltrosPreregistro);
    $('#btnLimpiarFiltrosPreregistro').on('click', function() {
        $('#filtroPreregistroCi').val('');
        $('#filtroPreregistroPrograma').val('').trigger('change');
        $('#filtroPreregistroSede').val('').trigger('change');
        aplicarFiltrosPreregistro();
    });

    poblarFiltroProgramas();
    $('.select2-uniforme').select2({ width: '100%' });
    aplicarFiltrosPreregistro();

    function cargarPreregistros() {
        $('#tablaPreregistrosBody').html('<tr><td colspan="7" class="text-center"><i class="fa fa-spinner fa-spin"></i> Cargando...</td></tr>');

        $.ajax({
            url: 'ajax/ordenpago.ajax.php',
            type: 'POST',
            data: { accion: 'listarPreregistros' },
            dataType: 'json',
            success: function(resp) {
                if (resp.success) {
                    preregistrosData = resp.preregistros || [];
                    poblarFiltroProgramas();
                    aplicarFiltrosPreregistro();
                } else {
                    $('#tablaPreregistrosBody').html('<tr><td colspan="7" class="text-center text-danger">Error al cargar los preregistros</td></tr>');
                }
            },
            error: function() {
                $('#tablaPreregistrosBody').html('<tr><td colspan="7" class="text-center text-danger">Error al cargar los preregistros</td></tr>');
            }
        });
    }

    $('#btnRefrescarPreregistros').on('click', cargarPreregistros);

    // Ver el detalle completo de la solicitud de orden de pago (estudiante, programa,
    // montos, plan propuesto) sin tener que abrir el modal de generar/editar.
    $(document).on('click', '.btn-ver-detalle-preregistro', function() {
        const id = $(this).data('id');

        $('#detallePreregistroContenido').html('<div class="text-center p-4"><i class="fa fa-spinner fa-spin fa-2x text-primary"></i></div>');
        $('#ModalDetallePreregistro').modal('show');

        $.ajax({
            url: 'ajax/ordenpago.ajax.php',
            type: 'POST',
            data: { accion: 'obtenerPreregistro', idOrdenPago: id },
            dataType: 'json',
            success: function(resp) {
                if (!resp.success) {
                    $('#detallePreregistroContenido').html('<div class="alert alert-danger">' + (resp.mensaje || 'No se pudo cargar el detalle') + '</div>');
                    return;
                }

                const p = resp.preregistro;
                const nombreCompleto = ((p.Apaterno || '') + ' ' + (p.Amaterno || '') + ' ' + (p.Nombre || '')).trim();
                const fechaCorta = p.FechaGeneracion ? p.FechaGeneracion.substring(0, 10).split('-').reverse().join('/') : '';

                const esc = function(texto) { return $('<span>').text(texto == null ? '' : String(texto)).html(); };
                const monto = parseFloat(p.MontoFinal || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                const nombresPlan = { REGULAR: 'Regular (en cuotas)', CONTADO: 'Al contado', GRUPAL: 'Grupal' };
                const porcentaje = function(valor) { return (parseFloat(valor) || 0).toString().replace(/\.0+$/, '') + '%'; };
                const exonerada = parseFloat(p.MontoFinal || 0) <= 0 && p.PagoCompleto != 1;
                const fila = function(etiqueta, valor) {
                    return '<div class="detalle-sol-item"><span class="detalle-sol-label">' + etiqueta + '</span>' +
                        '<span class="detalle-sol-valor">' + valor + '</span></div>';
                };

                $('#detalleSolicitudOrden').text('Orden N° ' + (p.NumeroOrden || '-'));

                // Lo que hay que depositar, a qué cuenta, y en qué estado está
                const cuenta = p.CuentaNumero
                    ? '<div class="detalle-sol-cuenta"><span>Cuenta</span> <strong>' + esc(p.CuentaNumero) + '</strong>' +
                        (p.CuentaBanco ? ' · ' + esc(p.CuentaBanco) : '') + '</div>'
                    : '<div class="detalle-sol-cuenta text-warning"><i class="fa fa-exclamation-triangle"></i> El programa no tiene cuenta de matrícula (Programas &gt; Cuentas)</div>';
                const htmlMonto = '' +
                    '<div class="detalle-sol-monto">' +
                        '<div>' +
                            '<div class="detalle-sol-label">' + (exonerada ? 'Matrícula' : 'Monto a depositar') + '</div>' +
                            '<div class="detalle-sol-cifra">' + (exonerada ? 'Exonerada' : 'Bs. ' + monto) + '</div>' +
                            cuenta +
                        '</div>' +
                        '<span class="detalle-sol-estado">' + esc(p.Estado || 'PENDIENTE') + '</span>' +
                    '</div>';

                // Ficha: solo lo necesario para identificar la solicitud
                const plan = nombresPlan[p.PlanPropuestoTipo] || '-';
                // % del programa negativo = aumento
                const porcentajePrograma = parseFloat(p.PlanPropuestoPorcentaje) || 0;
                const descuentos = 'Matrícula ' + porcentaje(p.PorcentajeDescuento) + ' · Programa ' +
                    (porcentajePrograma < 0 ? 'aumento de ' + porcentaje(-porcentajePrograma) : porcentaje(porcentajePrograma));
                const htmlFicha = '' +
                    '<div class="detalle-sol-grid">' +
                        fila('Estudiante', '<strong>' + esc(nombreCompleto) + '</strong><br><small>C.I. ' + esc(p.CiCompleto) + '</small>') +
                        fila('Contacto', esc(p.Celular || '-') + '<br><small>' + esc(p.Correo || '-') + '</small>') +
                        fila('Programa', '<strong>' + esc(p.NombrePrograma) + '</strong><br><small>' + esc(p.CodigoPrograma) + ' · ' + esc(p.Sede || '-') + '</small>') +
                        fila('Plan de pago', esc(plan) + (p.PlanPropuestoCodigoGrupo ? ' · ' + esc(p.PlanPropuestoCodigoGrupo) : '') +
                            (p.PlanPropuestoNumeroCuotas ? ' · ' + esc(p.PlanPropuestoNumeroCuotas) + (p.PlanPropuestoNumeroCuotas == 1 ? ' cuota' : ' cuotas') : '') +
                            '<br><small>' + descuentos + '</small>') +
                        fila('Fecha de solicitud', esc(fechaCorta)) +
                    '</div>';

                $('#detallePreregistroContenido').html(htmlMonto + htmlFicha);
            },
            error: function() {
                $('#detallePreregistroContenido').html('<div class="alert alert-danger">No se pudo cargar el detalle</div>');
            }
        });
    });

    // Abrir modal para generar la orden de pago (pide datos de facturación; el resto
    // de los datos necesarios para el PDF se traen y se guardan en campos ocultos).
    // Se reutiliza tanto para el clic manual del botón "Generar Orden" como para el
    // auto-abrir justo después de registrar un preregistro (ver ?ordenGenerada= abajo).
    function abrirModalGenerarOrden(id) {
        $.ajax({
            url: 'ajax/ordenpago.ajax.php',
            type: 'POST',
            data: { accion: 'obtenerPreregistro', idOrdenPago: id },
            dataType: 'json',
            success: function(resp) {
                if (resp.success) {
                    const p = resp.preregistro;
                    $('#generarIdOrdenPago').val(p.IdOrdenPago);
                    // Vacío a propósito ('') se respeta; sin dato (null) se proponen los del estudiante
                    $('#generarNombreFactura').val(p.NombreFactura != null ? p.NombreFactura : (p.Apaterno + ' ' + p.Amaterno + ' ' + p.Nombre).trim());
                    $('#generarNitCiFactura').val(p.NitCiFactura != null ? p.NitCiFactura : p.CiCompleto);
                    cargarOpcionesFirmantePreregistro(p.Firma || '');

                    $('#generarApaterno').val(p.Apaterno || '');
                    $('#generarAmaterno').val(p.Amaterno || '');
                    $('#generarNombres').val(p.Nombre || '');
                    $('#generarCorreo').val(p.Correo || '');
                    $('#generarCi').val(p.CiCompleto || '');
                    $('#generarCelular').val(p.Celular || '');
                    $('#generarPrograma').val(p.ProgramaTexto || '');
                    $('#generarMontoNumeral').val(parseFloat(p.MontoFinal).toFixed(2));
                    $('#generarMontoLiteral').val(p.MontoLiteral || '');
                    $('#generarVersion').val(p.Version || '');
                    $('#generarNumeroTramite').val(p.NumeroTramite || '');

                    $('#ModalGenerarOrdenPago').modal('show');
                } else {
                    swal('Error', resp.mensaje || 'No se pudo cargar el preregistro', 'error');
                }
            },
            error: function() {
                swal('Error', 'No se pudo cargar el preregistro', 'error');
            }
        });
    }

    $(document).on('click', '.btn-generar-orden', function() {
        abrirModalGenerarOrden($(this).data('id'));
    });

    // Responsable de la Firma: catálogo de nombres (independiente del usuario que
    // generó la orden en el sistema, que se captura solo del lado del servidor).
    function cargarOpcionesFirmantePreregistro(seleccionar) {
        $.ajax({
            url: 'ajax/ordenpago.ajax.php',
            type: 'POST',
            data: { accion: 'listarFirmantes' },
            dataType: 'json',
            success: function(resp) {
                const firmantes = (resp && resp.success) ? resp.firmantes : [];
                let opciones = '<option value="">-- Seleccione --</option>';
                firmantes.forEach(function(f) {
                    opciones += '<option value="' + f.Nombre + '">' + f.Nombre + '</option>';
                });
                $('#generarFirma').html(opciones);
                if (seleccionar) {
                    $('#generarFirma').val(seleccionar);
                }
            },
            error: function() {
                $('#generarFirma').html('<option value="">No se pudieron cargar los nombres</option>');
            }
        });
    }

    $(document).on('click', '#btnAgregarFirmantePreregistro', function() {
        $('#nuevoFirmanteBoxPreregistro').show();
        $('#nuevoFirmanteNombrePreregistro').val('').focus();
    });

    $(document).on('click', '#btnCancelarFirmantePreregistro', function() {
        $('#nuevoFirmanteBoxPreregistro').hide();
        $('#nuevoFirmanteNombrePreregistro').val('');
    });

    $(document).on('keydown', '#nuevoFirmanteNombrePreregistro', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            $('#btnGuardarFirmantePreregistro').click();
        } else if (e.key === 'Escape') {
            $('#btnCancelarFirmantePreregistro').click();
        }
    });

    $(document).on('click', '#btnGuardarFirmantePreregistro', function() {
        const nombre = ($('#nuevoFirmanteNombrePreregistro').val() || '').trim();
        if (!nombre) {
            $('#nuevoFirmanteNombrePreregistro').focus();
            return;
        }

        const $btn = $(this);
        $btn.prop('disabled', true);

        $.ajax({
            url: 'ajax/ordenpago.ajax.php',
            type: 'POST',
            data: { accion: 'registrarFirmante', nombre: nombre },
            dataType: 'json',
            success: function(resp) {
                $btn.prop('disabled', false);
                if (resp.success) {
                    cargarOpcionesFirmantePreregistro(resp.nombre);
                    $('#nuevoFirmanteBoxPreregistro').hide();
                    $('#nuevoFirmanteNombrePreregistro').val('');
                } else {
                    swal('Error', resp.mensaje || 'No se pudo agregar el nombre', 'error');
                }
            },
            error: function() {
                $btn.prop('disabled', false);
                swal('Error', 'No se pudo agregar el nombre', 'error');
            }
        });
    });

    // Justo después de registrar un preregistro, el controlador redirige de vuelta
    // a esta misma vista con ?ordenGenerada=<id> (en vez de a una pantalla aparte):
    // se abre directo el modal para generar el PDF de la orden recién creada.
    (function abrirOrdenRecienGenerada() {
        const params = new URLSearchParams(window.location.search);
        const idGenerado = params.get('ordenGenerada');
        if (idGenerado) {
            abrirModalGenerarOrden(idGenerado);
            params.delete('ordenGenerada');
            const queryRestante = params.toString();
            const nuevaUrl = window.location.pathname + (queryRestante ? '?' + queryRestante : '');
            window.history.replaceState({}, document.title, nuevaUrl);
        }
    })();

    // Al enviar: guarda los datos de facturación por AJAX (en paralelo) y deja que el
    // formulario haga su envío normal hacia el generador de PDF (target="_blank"),
    // igual que en orden-generada.php, para que el navegador no bloquee la apertura.
    $('#formGenerarOrdenPago').on('submit', function() {
        $.ajax({
            url: 'ajax/ordenpago.ajax.php',
            type: 'POST',
            data: {
                accion: 'actualizarFacturacion',
                idOrdenPago: $('#generarIdOrdenPago').val(),
                nombreFactura: $('#generarNombreFactura').val(),
                nitCiFactura: $('#generarNitCiFactura').val(),
                firma: $('#generarFirma').val()
            }
        }).catch(function() { /* no bloquea la generación del PDF si falla */ });

        $('#ModalGenerarOrdenPago').modal('hide');
        // No se hace preventDefault: el formulario sigue su envío normal hacia el PDF
    });

    // Abrir modal de edición precargado con los datos del preregistro
    $(document).on('click', '.btn-editar-preregistro', function() {
        const id = $(this).data('id');

        $.ajax({
            url: 'ajax/ordenpago.ajax.php',
            type: 'POST',
            data: { accion: 'obtenerPreregistro', idOrdenPago: id },
            dataType: 'json',
            success: function(resp) {
                if (resp.success) {
                    const p = resp.preregistro;
                    $('#editIdOrdenPago').val(p.IdOrdenPago);
                    $('#editPagoCompleto').val(p.PagoCompleto);
                    $('#editMontoPagado').val(parseFloat(p.MontoFinal).toFixed(2));
                    $('#editFechaInscripcion').val(p.FechaGeneracion ? p.FechaGeneracion.substring(0, 10) : '');
                    $('#ModalEditarPreregistro').modal('show');
                } else {
                    swal('Error', resp.mensaje || 'No se pudo cargar el preregistro', 'error');
                }
            },
            error: function() {
                swal('Error', 'No se pudo cargar el preregistro', 'error');
            }
        });
    });

    // Guardar cambios del preregistro (Update)
    $('#formEditarPreregistro').on('submit', function(e) {
        e.preventDefault();

        $.ajax({
            url: 'ajax/ordenpago.ajax.php',
            type: 'POST',
            data: $(this).serialize() + '&accion=actualizarPreregistro',
            dataType: 'json',
            success: function(resp) {
                if (resp.success) {
                    $('#ModalEditarPreregistro').modal('hide');
                    swal('Éxito', resp.mensaje, 'success');
                    cargarPreregistros();
                } else {
                    swal('Error', resp.mensaje, 'error');
                }
            },
            error: function() {
                swal('Error', 'No se pudo actualizar el preregistro', 'error');
            }
        });
    });

    // Anular preregistro (Delete lógico)
    $(document).on('click', '.btn-anular-preregistro', function() {
        const id = $(this).data('id');

        swal({
            title: '¿Anular este preregistro?',
            text: 'El preregistro quedará como ANULADO. Esta acción no se puede deshacer desde esta pantalla.',
            icon: 'warning',
            buttons: ['Cancelar', 'Sí, anular'],
            dangerMode: true
        }).then((confirmado) => {
            if (confirmado) {
                $.ajax({
                    url: 'ajax/ordenpago.ajax.php',
                    type: 'POST',
                    data: { accion: 'anularPreregistro', idOrdenPago: id },
                    dataType: 'json',
                    success: function(resp) {
                        if (resp.success) {
                            swal('Anulado', resp.mensaje, 'success');
                            cargarPreregistros();
                        } else {
                            swal('Error', resp.mensaje, 'error');
                        }
                    },
                    error: function() {
                        swal('Error', 'No se pudo anular el preregistro', 'error');
                    }
                });
            }
        });
    });

    // ============================================
    // ASISTENTE POR PASOS (solo navegación entre modales y armado del resumen
    // final; no reemplaza ni duplica las validaciones/envío ya existentes,
    // que siguen corriendo tal cual al enviar el formulario en el PASO 4).
    // ============================================

    // Pasa de un modal al siguiente evitando el problema de doble backdrop de
    // Bootstrap 4 al encadenar modales (se espera a que el actual termine de
    // ocultarse antes de mostrar el próximo).
    function irAlSiguienteModal(idModalActual, idModalSiguiente) {
        $('#' + idModalActual).one('hidden.bs.modal', function() {
            $('#' + idModalSiguiente).modal('show');
        });
        $('#' + idModalActual).modal('hide');
    }

    // Validación puramente mecánica: usa los mismos required/pattern ya
    // declarados en los campos (constraint validation nativa del navegador),
    // solo para no dejar avanzar el asistente con un paso a medio llenar. No
    // agrega ninguna regla de negocio nueva.
    function pasoTieneCamposValidos($contenedor) {
        let esValido = true;
        $contenedor.find('input, select, textarea').each(function() {
            if (this.disabled) return;
            if (!this.checkValidity()) {
                this.reportValidity();
                esValido = false;
                return false;
            }
        });
        return esValido;
    }

    $('#btnWizardPaso1Siguiente').on('click', function() {
        if (!pasoTieneCamposValidos($('#modalPasoEstudiante .modal-body'))) return;
        irAlSiguienteModal('modalPasoEstudiante', 'modalPasoPrograma');
    });

    $('#btnWizardPaso2Atras').on('click', function() {
        irAlSiguienteModal('modalPasoPrograma', 'modalPasoEstudiante');
    });

    $('#btnWizardPaso2Siguiente').on('click', function() {
        if (!pasoTieneCamposValidos($('#modalPasoPrograma .modal-body'))) return;
        irAlSiguienteModal('modalPasoPrograma', 'modalPasoPago');
    });

    $('#btnWizardPaso3Atras').on('click', function() {
        irAlSiguienteModal('modalPasoPago', 'modalPasoPrograma');
    });

    // Arma la tabla de revisión del PASO 4 leyendo los valores ya cargados en
    // pantalla (no recalcula ni valida nada de negocio, solo los muestra).
    function construirResumenConfirmacion() {
        const nombreCompleto = ($('#inputNombres').val() + ' ' + $('#apaterno').val() + ' ' + $('#amaterno').val())
            .replace(/\s+/g, ' ').trim();

        $('#resumenEstudianteNombre').text(nombreCompleto || '-');
        $('#resumenEstudianteCi').text($('#inputCi').val() || '-');
        $('#resumenEstudianteCorreo').text($('#emailInput').val() || '-');
        $('#resumenEstudianteCelular').text($('#inputCelular').val() || '-');

        // Nombre y "código · versión · sede · inicio" del programa elegido (paso 2)
        const $programa = $('#programa option:selected');
        const detallePrograma = $programa.val() ? String($programa.data('detalle') || '') : '';
        $('#resumenProgramaNombre').text(($programa.val() ? $programa.text() : '-') + (detallePrograma ? ' (' + detallePrograma.split(' · ')[0] + ')' : ''));
        $('#resumenProgramaGrado').text($('#gradoAcademico option:selected').text() || '-');
        $('#resumenProgramaSede').text($('#proSede').text() || '-');

        // Plan de pago: lo más relevante de lo que se va a guardar
        const c = calcularPlan();
        const grupal = c.plan === 'GRUPAL', contado = c.plan === 'CONTADO';
        $('#resumenPlanPago').text(NOMBRES_PLAN[c.plan] || '-');
        $('#modalConfirmarPreregistro .resumen-grupo').toggle(grupal);
        $('#modalConfirmarPreregistro .resumen-cuotas').toggle(!contado);
        $('#modalConfirmarPreregistro .resumen-contado').toggle(contado);
        $('#modalConfirmarPreregistro .resumen-programa').show();
        if (grupal) {
            const g = grupoElegido();
            const miembros = g && g.Miembros ? g.Miembros : [];
            const total = miembros.length + 1;
            $('#resumenGrupo').text((g ? g.CodigoGrupo : (codigoGrupoNuevo || 'Grupo nuevo') + ' (nuevo)') + ' · ' + total +
                (total === 1 ? ' integrante' : ' integrantes') + ' con este estudiante' + (total < MINIMO_GRUPO ? ' (mínimo ' + MINIMO_GRUPO + ')' : ''));
            const $integrantes = $('#resumenIntegrantesGrupo').empty();
            if (!miembros.length) $integrantes.text('Nadie todavía: este estudiante es el primero');
            miembros.forEach(function(m) {
                $integrantes.append($('<div>').text(m.Nombre + ' · C.I. ' + (m.Ci || '-')));
            });
        }
        const vMatricula = c.error ? null : variacion(costoMatriculaPrograma(), c.matricula);
        $('#resumenMatricula').text(c.error ? '-' : c.matricula <= 0 ? 'No se cobra (Bs. 0,00)'
            : formatoBs(c.matricula) + (vMatricula ? ' · ' + vMatricula.texto + ' frente a su costo' : ''));
        $('#resumenNumeroCuotas').text(c.n ? String(c.n) + (c.n !== cuotasPorDefecto()
            ? ' (cambiado; ' + (numeroCuotasDefinido ? 'Plan de pagos' : 'uno por módulo') + ': ' + cuotasPorDefecto() + ')'
            : (numeroCuotasDefinido ? ' (de Plan de pagos)' : ' (una por módulo)')) : '-');
        $('#resumenMontoCuota').text(!c.cuota ? '-' : c.montos
            ? c.montos.map(function(m, i) { return (i + 1) + ': ' + formatoBs(m); }).join(' · ') + ' · ' + c.n + ': ' + formatoBs(c.ultima)
            : textoCuotas(c.n, c.cuota, c.ultima));
        $('#resumenColegiatura').text(c.error ? '-' : formatoBs(c.colegiatura || c.totalPrograma) +
            (costoPrograma() > 0 && Math.abs((c.colegiatura || c.totalPrograma) - costoPrograma()) >= 0.005 ? ' (costo en Programas: ' + formatoBs(costoPrograma()) + ')' : ''));
        $('#resumenBase').text(contado ? formatoBs(c.base) : '-');
        if (contado) {
            $('#resumenDescuento').text(c.descuento > 0 ? formatoPorcentaje(c.porcentaje) + ' sobre la base: − ' + formatoBs(c.descuento) : 'Sin descuento');
        } else if (grupal) {
            $('#resumenDescuento').text(c.porcentaje > 0 ? 'Grupal ' + formatoPorcentaje(c.porcentaje) + ' sobre el total del programa (' + formatoBs(costoPrograma()) + ')' : 'Sin descuento grupal');
        } else if (c.porcentaje > 0) {
            $('#resumenDescuento').text(formatoPorcentaje(c.porcentaje) + ' sobre el total del programa (' + formatoBs(costoPrograma()) + ')');
        } else {
            const vPrograma = c.error ? null : variacion(costoPrograma(), c.totalPrograma);
            $('#resumenDescuento').text(vPrograma ? 'Programa: ' + vPrograma.texto + ' frente a su costo (' + formatoBs(costoPrograma()) + ')' : 'Sin descuento');
        }
        $('#resumenEtiquetaTotal').text(contado ? 'Total a pagar' : 'Total final (matrícula + cuotas)');
        $('#resumenTotalFinal').text(c.error ? '-' : formatoBs(c.total));
        $('#resumenOrdenCobra').text(contado ? 'Matrícula + programa completo, en una sola orden'
            : c.matricula > 0 ? 'Solo la matrícula (las cuotas se generan después)' : 'Nada por ahora: la matrícula no se cobra');
        $('#resumenMontoOrden').text(c.error ? '-' : formatoBs(c.orden));

        actualizarResumenCuentaPreregistro();
        const fechaOrden = String($('input[name="fechaInscripcion"]').val() || '').split('-');
        $('#resumenFechaOrden').text(fechaOrden.length === 3 ? fechaOrden[2] + '/' + fechaOrden[1] + '/' + fechaOrden[0] : '-');
    }

    $('#btnWizardPaso3Revisar').on('click', function() {
        const errorDelPlan = errorPlan();
        if (errorDelPlan) {
            swal("Revise el plan de pago", errorDelPlan, "warning");
            return;
        }
        if (!pasoTieneCamposValidos($('#modalPasoPago .modal-body'))) return;
        construirResumenConfirmacion();
        irAlSiguienteModal('modalPasoPago', 'modalConfirmarPreregistro');
    });

    $('#btnWizardPaso4Atras').on('click', function() {
        irAlSiguienteModal('modalConfirmarPreregistro', 'modalPasoPago');
    });

    console.log('=== PRE-REGISTRO INICIALIZADO CORRECTAMENTE ===');

}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', iniciarPreregistro);
} else {
    iniciarPreregistro();
}
</script>

<style>
/* Paso 3: tarjetas de plan de pago (hover verde petróleo, como el resto del sistema) */
.planes-pago { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; }
@media (max-width: 575px) { .planes-pago { grid-template-columns: 1fr; } }
.plan-tarjeta { position: relative; display: flex; flex-direction: column; align-items: center; text-align: center; gap: 4px;
    padding: 14px 10px 12px; border: 2px solid #d6dde3; border-radius: 12px; background: #fff; color: #2f3e4d; cursor: pointer;
    transition: background .15s, border-color .15s, box-shadow .15s; }
.plan-tarjeta-icono { font-size: 1.6rem; color: #0f6674; margin-bottom: 2px; }
/* Definir cada cuota: casillas chicas en cuadrícula; la última (lo que falta) solo se ve */
.cuotas-propias { margin: 2px 0 8px; }
.cuotas-propias .btn-link { font-weight: 600; color: #0f6674; background: transparent; border: 1px dashed #0f6674;
    border-radius: 6px; padding: 1px 10px; text-decoration: none; box-shadow: none; }
.cuotas-propias #btnIgualarCuotas { border-color: transparent; }
.cuotas-propias .btn-link:focus { background: transparent; color: #0f6674; box-shadow: none; }
.cuotas-propias .btn-link:hover { background: #0f6674; border-color: #0f6674; color: #fff; }
.cuotas-propias #btnDefinirCuotas[disabled] { color: #adb5bd; border-color: #ced4da; background: transparent; }
.cuotas-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(118px, 1fr)); gap: 6px; margin-top: 6px; }
.cuota-celda { display: flex; align-items: center; gap: 4px; margin: 0; border: 1px solid #dee2e6; border-radius: 6px; padding: 3px 5px; background: #fff; }
.cuota-celda .cuota-num { min-width: 18px; font-size: .75rem; font-weight: 700; color: #6c757d; text-align: right; }
.cuota-celda .cuota-monto { border: 0; padding: 0 2px; height: 24px; box-shadow: none; text-align: right; }
.cuota-celda .cuota-monto:focus { background: #e8f4f6; }
.cuota-celda.cuota-ultima { background: #f1f3f5; }
.cuota-celda .cuota-resto { flex: 1; text-align: right; font-size: .85rem; font-weight: 700; padding-right: 2px; }
.cuotas-pie { display: flex; justify-content: space-between; align-items: center; font-size: .8rem; color: #6c757d; margin-top: 4px; }
/* Aviso de matrícula por universidad privada/extranjera/de convenio (arriba de los planes) */
.aviso-matricula-universidad { display: flex; align-items: center; gap: 8px; margin-bottom: 10px; padding: 7px 12px;
    background: #e8f4f6; border-left: 4px solid #0f6674; border-radius: 4px; color: #0f6674; font-size: .9rem; font-weight: 500; }
.aviso-matricula-universidad .fa { font-size: 1.05rem; }
.plan-tarjeta-titulo { font-weight: 700; font-size: 1rem; }
.plan-tarjeta-texto { font-size: .78rem; color: #6c757d; line-height: 1.25; }
.plan-tarjeta-marca { position: absolute; top: 6px; right: 9px; color: #0f6674; display: none; }
.plan-tarjeta.activa { border-color: #0f6674; background: #e8f4f6; box-shadow: 0 0 0 3px rgba(15, 102, 116, .15); }
.plan-tarjeta.activa .plan-tarjeta-marca { display: block; }
.plan-tarjeta:hover, .plan-tarjeta:focus { background: #0f6674; border-color: #0f6674; color: #fff; outline: none; }
.plan-tarjeta:hover .plan-tarjeta-icono, .plan-tarjeta:hover .plan-tarjeta-texto, .plan-tarjeta:hover .plan-tarjeta-marca,
.plan-tarjeta:focus .plan-tarjeta-icono, .plan-tarjeta:focus .plan-tarjeta-texto, .plan-tarjeta:focus .plan-tarjeta-marca { color: #fff; }
.plan-total { margin-top: 4px; padding: 10px 14px; border-radius: 10px; background: #f3f8f9; border: 1px solid #cfe3e7;
    display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 4px 16px; }
.plan-total-formula { font-size: .85rem; color: #495057; }
.plan-total-monto { font-size: 1.3rem; font-weight: 700; color: #0f6674; white-space: nowrap; }
.plan-total-monto span { font-size: .75rem; font-weight: 600; color: #6c757d; margin-right: 6px; text-transform: uppercase; }
.plan-total-detalle { flex-basis: 100%; font-size: .78rem; color: #6c757d; }
.plan-total.con-error { background: #fff5f5; border-color: #f5c2c7; }
.plan-total.con-error .plan-total-monto { color: #adb5bd; }
.grupo-miembros { max-height: 130px; overflow-y: auto; background: #fafbfc; border: 1px solid #e3e7eb; border-radius: 8px; padding: 6px 10px; }
#bloqueMontosPlan .form-group label { font-weight: 600; }

/* Paso 2: Select2 del alto de los campos pequeños, y opciones de programa en dos líneas */
#seccionPrograma .select2-container .select2-selection--single {
    height: 32px !important;
}
#seccionPrograma .select2-container .select2-selection--single .select2-selection__rendered {
    line-height: 30px !important;
    font-size: .875rem;
}
.opcion-programa-nombre {
    font-weight: 600;
}
.opcion-programa-detalle {
    font-size: .8rem;
    opacity: .75;
}
.badge-estado-programa {
    margin-left: .5rem;
    padding: 0 .4rem;
    border-radius: 3px;
    font-size: .7rem;
    font-weight: 600;
    background: #e8f0fe;
    color: #2c5bd8;
}
.badge-estado-programa.estado-en-curso { background: #e6f6ee; color: #1a7f4b; }
/* Concluido en rojo: todavía se puede elegir (para pruebas), pero debe notarse */
.badge-estado-programa.estado-concluido { background: #fde8e8; color: #c62828; }

/* Paso 3: casilla "¿Pagar matrícula?" dentro de un recuadro del alto de un campo */
.casilla-matricula {
    display: flex;
    align-items: center;
}
.casilla-matricula .custom-control {
    margin: 0;
}

/* ---------- Inicio de la página: acción principal "Nuevo Pre-Registro" ---------- */
.pr-inicio {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 16px 24px;
    background: #fff;
    border: 1px solid #e6e9ef;
    border-left: 4px solid #1e3c72;
    border-radius: 8px;
    padding: 18px 24px;
    margin-bottom: 8px;
    box-shadow: 0 1px 3px rgba(16, 24, 40, .04);
}
.pr-inicio-titulo { font-size: 17px; font-weight: 700; color: #1e3c72; }
.pr-inicio-texto p { margin: 2px 0 10px; font-size: 13px; color: #6b7280; }
.pr-inicio-pasos {
    display: flex;
    flex-wrap: wrap;
    gap: 6px 18px;
    list-style: none;
    padding: 0;
    margin: 0;
    font-size: 12px;
    color: #4a5568;
}
.pr-inicio-pasos li { display: inline-flex; align-items: center; gap: 6px; }
.pr-inicio-pasos span {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 20px;
    height: 20px;
    border-radius: 50%;
    background: #eef2f8;
    color: #1e3c72;
    font-size: 11px;
    font-weight: 700;
}
.btn.pr-inicio-boton {
    background: #1e3c72 !important;
    border: 1px solid #1e3c72 !important;
    border-bottom: 3px solid #c9a227 !important;
    color: #fff !important;
    font-size: 15px;
    font-weight: 600;
    padding: 12px 26px;
    border-radius: 6px;
    box-shadow: 0 4px 12px rgba(30, 60, 114, .25);
    white-space: nowrap;
}
.btn.pr-inicio-boton:hover { background: #2a5298 !important; border-color: #2a5298 !important; }
.btn.pr-inicio-boton i { color: #fff !important; margin-right: 6px; }
@media (max-width: 575px) {
    .btn.pr-inicio-boton { width: 100%; }
}

/* ---------- Paso 1: ficha del estudiante (estilo formal) ---------- */
.ficha-modal { border: 0; border-radius: 10px; overflow: hidden; }
.ficha-modal .wizard-modal-header {
    background: #1e3c72;
    padding: 16px 24px;
    border-bottom: 3px solid #c9a227;
    border-radius: 0;
}
.ficha-modal .wizard-paso-texto {
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: 1.2px;
    color: rgba(255, 255, 255, .7);
    margin-bottom: 2px;
}
.ficha-modal .modal-title { font-size: 18px; font-weight: 600; letter-spacing: .2px; }
.ficha-modal .modal-body { padding: 16px 24px 8px; background: #fff; }
.ficha-modal .modal-footer { background: #f8f9fb; border-top: 1px solid #e6e9ef; padding: 12px 24px; }

/* Búsqueda por C.I.: franja propia arriba del formulario */
.ficha-busqueda {
    margin: -16px -24px 6px;
    padding: 14px 24px;
    background: #f5f7fa;
    border-bottom: 1px solid #e6e9ef;
}
.ficha-busqueda-titulo {
    display: block;
    font-size: 12px;
    font-weight: 600;
    color: #1e3c72;
    margin-bottom: 6px;
}
.ficha-busqueda-campo { width: 280px; max-width: 100%; }
.ficha-busqueda-campo .form-control { background: #fff; border-color: #cfd6e0; }
.ficha-busqueda-campo .btn { background: #1e3c72; border-color: #1e3c72; }
.ficha-enlace { color: #5b6b80; text-decoration: none !important; }
.ficha-enlace:hover { color: #1e3c72; }

/* Secciones con título pequeño en mayúsculas y línea fina */
.ficha-seccion { padding-top: 14px; }
.ficha-seccion-titulo {
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 1px;
    color: #1e3c72;
    padding-bottom: 6px;
    margin-bottom: 10px;
    border-bottom: 1px solid #e6e9ef;
}
.ficha-modal .form-group { margin-bottom: 10px; }
.ficha-modal .modal-body label:not(.custom-control-label) {
    font-size: 12px;
    font-weight: 500;
    color: #4a5568;
    margin-bottom: 3px;
}
.ficha-req { color: #b42318; }
.ficha-modal .modal-body .form-control {
    background-color: #fff;
    border: 1px solid #cfd6e0;
    border-radius: 4px;
    color: #1f2937;
}
.ficha-modal .modal-body .form-control:focus {
    border-color: #1e3c72;
    box-shadow: 0 0 0 2px rgba(30, 60, 114, .12);
}
/* Bloqueado hasta buscar el C.I. (o de solo lectura si el estudiante ya existe) */
.ficha-modal .modal-body .form-control:disabled,
.ficha-modal .modal-body .form-control[readonly] { background-color: #f7f8fa; color: #6b7280; }
.ficha-btn-nueva {
    background: #fff;
    border: 1px solid #cfd6e0;
    border-left: 0;
    color: #1e3c72;
    font-weight: 500;
}
.ficha-btn-nueva:hover:not(:disabled) { background: #1e3c72; border-color: #1e3c72; color: #fff; }
.ficha-btn-nueva:disabled { color: #9aa5b5; background: #f7f8fa; }
/* Pasos 2 a 4 con el mismo estilo: subsecciones sin caja, títulos como en el paso 1 */
.ficha-modal .orden-subseccion { border: 0; border-radius: 0; padding: 0; margin-bottom: 16px; }
/* Paso 3: "Descuento/Aumento" del programa pegado al % */
.ajuste-programa { flex: 0 0 auto; width: auto; border-top-right-radius: 0; border-bottom-right-radius: 0; }
/* Paso 3: número de cada bloque (1 plan, 2 matrícula, 3 programa, 4 cuotas, 5 depósito) */
.orden-paso-num {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 18px;
    height: 18px;
    margin-right: 6px;
    border-radius: 50%;
    background: #1e3c72;
    color: #fff;
    font-size: 10px;
    letter-spacing: 0;
}
.ficha-modal .orden-subseccion-titulo,
.ficha-modal .resumen-confirmacion-titulo {
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 1px;
    color: #1e3c72;
    padding-bottom: 6px;
    margin-bottom: 10px;
    border-bottom: 1px solid #e6e9ef;
}
.ficha-modal .programa-resumen,
.ficha-modal .orden-resumen {
    background: #f5f7fa;
    border: 1px solid #e6e9ef;
    border-left: 3px solid #1e3c72;
    border-radius: 4px;
    margin-top: 6px;
}
.ficha-modal .programa-resumen .ficha-seccion-titulo { border-bottom-color: #dfe3ea; }
.ficha-modal .programa-resumen-label,
.ficha-modal .orden-resumen-label { color: #6b7280; font-weight: 600; letter-spacing: .6px; }
.ficha-modal .modal-body .orden-resumen-monto input[readonly] { color: #1e3c72; font-weight: 700; background: #fff; }
.ficha-modal .input-group-text { background: #f5f7fa; border-color: #cfd6e0; color: #4a5568; }
.ficha-modal .casilla-matricula { background: #fff; }
.ficha-modal .resumen-confirmacion-seccion { border-bottom: 0; }
.ficha-modal .resumen-confirmacion-tabla td:first-child { color: #6b7280; }

/* Resultado de la búsqueda: aviso sobrio en vez de la etiqueta de color fuerte */
#estadoBusquedaEstudiante .badge {
    font-size: 12px;
    font-weight: 500;
    padding: 5px 10px;
    border-radius: 4px;
}
#estadoBusquedaEstudiante .badge-success { background: #e8f3ec; color: #1f6b3a; border: 1px solid #c5e1cf; }
#estadoBusquedaEstudiante .badge-warning { background: #fdf4e3; color: #8a5a00; border: 1px solid #f1dcae; }
.ficha-nota { font-size: 11.5px; color: #6b7280; margin: 4px 0 10px; }
#datosEstudianteForm .select2-container .select2-selection--single { border-color: #cfd6e0 !important; }

/* Profesión / Universidad (Select2) junto al botón "Nueva": ocupan el ancho
   restante y tienen la misma altura que los demás campos pequeños */
#datosEstudianteForm .input-group > .select2-container {
    flex: 1 1 auto;
    width: 1% !important;
}
#datosEstudianteForm .select2-container .select2-selection--single {
    height: 32px !important;
    border-top-right-radius: 0;
    border-bottom-right-radius: 0;
}
#datosEstudianteForm .select2-container .select2-selection--single .select2-selection__rendered {
    line-height: 30px !important;
    font-size: .875rem;
}
#datosEstudianteForm .select2-container--disabled .select2-selection--single {
    background-color: #f7f8fa;
}

.card {
    transition: all 0.3s ease;
}

.card:hover {
    transform: translateY(-5px);
    box-shadow: 0 5px 20px rgba(0,0,0,0.1);
}

.kt-portlet__head {
    border-radius: 4px 4px 0 0;
}

/* La tarjeta "PRE-REGISTROS PENDIENTES" se recorta a sus bordes redondeados:
   sin esto, el fondo degradado del encabezado y la tabla ancha se salen del recuadro. */
.kt-portlet-preregistros-pendientes {
    overflow: hidden;
}

.kt-portlet-preregistros-pendientes .table-responsive {
    max-width: 100%;
    overflow-x: auto;
}

/* El script de altura "stretched" del tema a veces falla en esta vista y deja
   una altura fija incorrecta en estos contenedores. */
#kt_body,
#kt_content {
    height: auto !important;
    min-height: 0 !important;
}

/* kt-portlet--height-fluid le da a la tarjeta una altura fija en base al
   contenedor padre (calc(100% - 20px)), sin relacion con la cantidad de filas
   de la tabla. Con muchos preregistros el contenido excede esa altura fija y
   se dibuja encima del footer. Esta vista no necesita altura tipo dashboard,
   así que la tarjeta debe crecer segun su contenido real. */
.kt-portlet-preregistros-pendientes {
    height: auto !important;
}

.table th {
    font-weight: 600;
}

.custom-control-label {
    cursor: pointer;
    width: 100%;
}

/* Formulario compacto de pre-registro */
.preregistro-step {
    padding: 6px 0;
}

.step-title {
    font-size: 14px;
    font-weight: 700;
    color: #3b3f5c;
    margin-bottom: 10px;
}

.step-num {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 22px;
    height: 22px;
    border-radius: 50%;
    background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%);
    color: #fff;
    font-size: 12px;
    margin-right: 6px;
}

.step-divider {
    margin: 12px 0;
    border-top: 1px dashed #dfe1ea;
}

.chip-summary {
    margin-top: 10px;
    padding: 8px 12px;
    background: #f4f6fb;
    border-left: 3px solid #1e3c72;
    border-radius: 6px;
}

.chip-summary-row {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    font-size: 13px;
    color: #444;
}

/* Resumen del programa seleccionado (PASO 2) */
.programa-resumen {
    margin-top: 12px;
    padding: 12px 16px;
    background: #f4f6fb;
    border: 1px solid #e2e6f2;
    border-left: 3px solid #1e3c72;
    border-radius: 6px;
}

.programa-resumen-titulo {
    font-size: 14px;
    font-weight: 700;
    color: #1e3c72;
    margin-bottom: 10px;
}

.programa-resumen-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(130px, 1fr));
    gap: 10px 20px;
}

.programa-resumen-item {
    display: flex;
    flex-direction: column;
    font-size: 13px;
    color: #3b3f5c;
}

.programa-resumen-label {
    font-size: 10.5px;
    text-transform: uppercase;
    letter-spacing: 0.4px;
    color: #8a8fa3;
    font-weight: 700;
    margin-bottom: 2px;
}

/* PASO 3: Orden de Pago de Matrícula, organizada en subsecciones */
.orden-subseccion {
    background: #fff;
    border: 1px solid #e9ecf5;
    border-radius: 6px;
    padding: 12px 14px;
    margin-bottom: 12px;
}

.orden-subseccion-titulo {
    font-size: 12px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.4px;
    color: #52618a;
    margin-bottom: 10px;
}

.orden-subseccion-titulo i {
    color: #1e3c72;
    margin-right: 4px;
}

.orden-resumen {
    display: flex;
    flex-wrap: wrap;
    gap: 24px;
    background: #f4f6fb;
    border-left: 3px solid #27ae60;
    border-radius: 6px;
    padding: 12px 16px;
    margin-bottom: 10px;
}

.orden-resumen-item {
    min-width: 200px;
    flex: 1;
}

.orden-resumen-label {
    display: block;
    font-size: 10.5px;
    text-transform: uppercase;
    letter-spacing: 0.4px;
    color: #8a8fa3;
    font-weight: 700;
    margin-bottom: 4px;
}

.orden-resumen-monto input {
    font-size: 15px;
    color: #1e3c72;
}

/* Asistente de Pre-Registro por pasos (modales) */
.wizard-modal-header {
    background: linear-gradient(135deg, #1e3c72 0%, #2a5298 100%);
    border-radius: 0.3rem 0.3rem 0 0;
}

.wizard-step-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 26px;
    height: 26px;
    border-radius: 50%;
    background: #fff;
    color: #1e3c72;
    font-weight: 700;
    font-size: 13px;
    margin-right: 8px;
    vertical-align: middle;
}

/* PASO 4: tabla de revisión antes de guardar */
.resumen-confirmacion-seccion {
    margin-bottom: 16px;
    padding-bottom: 12px;
    border-bottom: 1px dashed #dfe1ea;
}

.resumen-confirmacion-seccion:last-child {
    border-bottom: none;
    margin-bottom: 0;
    padding-bottom: 0;
}

/* Modal "Detalle de la Solicitud": monto y cuenta arriba, ficha compacta abajo */
.detalle-sol-monto {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
    background: #f5f7fa;
    border: 1px solid #e6e9ef;
    border-left: 3px solid #1e3c72;
    border-radius: 4px;
    padding: 12px 16px;
    margin-bottom: 16px;
}
.detalle-sol-cifra {
    font-size: 24px;
    font-weight: 700;
    color: #1e3c72;
    line-height: 1.2;
}
.detalle-sol-cuenta { font-size: 13px; color: #4a5568; margin-top: 4px; }
.detalle-sol-cuenta span { color: #6b7280; }
.detalle-sol-estado {
    font-size: 11px;
    font-weight: 600;
    letter-spacing: .6px;
    text-transform: uppercase;
    color: #8a5a00;
    background: #fdf4e3;
    border: 1px solid #f1dcae;
    border-radius: 4px;
    padding: 3px 8px;
    white-space: nowrap;
}
.detalle-sol-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 14px 20px;
    padding-bottom: 6px;
}
.detalle-sol-label {
    display: block;
    font-size: 10.5px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: .6px;
    color: #6b7280;
    margin-bottom: 2px;
}
.detalle-sol-valor { font-size: 13px; color: #1f2937; line-height: 1.4; }
.detalle-sol-valor small { color: #6b7280; font-size: 12px; }
@media (max-width: 575px) {
    .detalle-sol-grid { grid-template-columns: 1fr; }
}

.resumen-confirmacion-titulo {
    font-size: 12px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.4px;
    color: #1e3c72;
    margin-bottom: 4px;
}

.resumen-confirmacion-tabla td {
    padding: 4px 6px;
    font-size: 13px;
    vertical-align: top;
}

.resumen-confirmacion-tabla td:first-child {
    color: #8a8fa3;
    width: 45%;
    font-weight: 600;
}

.resumen-confirmacion-total td {
    font-weight: 700;
    color: #1e3c72;
    font-size: 14px;
    border-top: 1px solid #e2e6f2 !important;
}

.btn-xs {
    padding: 2px 8px;
    font-size: 11px;
    line-height: 1.5;
}

.acciones-preregistro {
    display: flex;
    align-items: center;
    justify-content: center;
    flex-wrap: wrap;
    gap: 6px;
}

.btn-accion {
    width: 30px;
    height: 30px;
    padding: 0;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 6px;
    font-size: 13px;
    line-height: 1;
}

.btn-accion-texto {
    height: 30px;
    padding: 0 10px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 5px;
    border-radius: 6px;
    font-size: 11px;
    font-weight: 600;
    line-height: 1;
    white-space: nowrap;
    color: #ffffff;
}
</style>

</body>
</html>
