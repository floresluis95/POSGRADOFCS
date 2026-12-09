<?php
    $Validar = new FuncionesControladores();
    $Validar -> ValidarSessionControlador();
    date_default_timezone_set("America/La_Paz");
?>

<body class="kt-page--loading-enabled kt-page--loading kt-quick-panel--right kt-demo-panel--right kt-offcanvas-panel--right kt-header--fixed kt-header--minimize-menu kt-header-mobile--fixed kt-subheader--enabled kt-subheader--transparent kt-aside--enabled kt-aside--left kt-aside--fixed kt-page--loading">
<!-- Estilos compartidos de las pantallas de gestión (tarjeta, tabla), al inicio para que no se vea sin estilo al cargar -->
<link rel="stylesheet" href="vistas/recursos/assets/css/gestion-registros.css?v=<?php echo filemtime(__DIR__ . '/../recursos/assets/css/gestion-registros.css'); ?>">
    <div id="kt_header_mobile" class="kt-header-mobile  kt-header-mobile--fixed ">
        <div class="kt-header-mobile__logo">
            <a href="demo9/index.html">
            <img alt="<?php echo htmlspecialchars(InstitucionModelo::NombreSistema()); ?>" src="<?php echo InstitucionModelo::LogoUrl('LOGO_SISTEMA'); ?>" height="36" />
            </a>
        </div>
        <div class="kt-header-mobile__toolbar">
            <button class="kt-header-mobile__toolbar-toggler kt-header-mobile__toolbar-toggler--left" id="kt_aside_mobile_toggler"><span></span></button>
            <button class="kt-header-mobile__toolbar-toggler" id="kt_header_mobile_toggler"><span></span></button>
            <button class="kt-header-mobile__toolbar-topbar-toggler" id="kt_header_mobile_topbar_toggler"><i class="flaticon-more-1"></i></button>
        </div>
    </div>
    <div class="kt-grid kt-grid--hor kt-grid--root" style="background:#E0DEDE;">
        <div class="kt-grid__item kt-grid__item--fluid kt-grid kt-grid--ver kt-page">
            <div class="kt-grid__item kt-grid__item--fluid kt-grid kt-grid--hor kt-wrapper" id="kt_wrapper">
            
            <?php
                $NavBar = new FuncionesControladores();
                $NavBar -> NavBarControlador();
            ?>
            <button class="kt-aside-close " id="kt_aside_close_btn"><i class="la la-close"></i></button>
            <?php
                $Sidebar = new FuncionesControladores();
                $Sidebar -> SidebarControlador();
            ?>

                <div class="kt-body kt-grid__item kt-grid__item--fluid kt-grid kt-grid--hor kt-grid--stretch" id="kt_body">
                    <div class="kt-content  kt-grid__item kt-grid__item--fluid kt-grid kt-grid--hor" id="kt_content">

                        <div class="kt-subheader   kt-grid__item" id="kt_subheader">
                            <div class="kt-container ">
                                <div class="kt-subheader__main">
                                    <h2 class="kt-subheader__title">
                                        CALIFICACIONES FINALES
                                    </h2>
                                    <span class="kt-subheader__separator kt-hidden"></span>
                                    <div class="kt-subheader__breadcrumbs">
                                        <a href="#" class="kt-subheader__breadcrumbs-home"><i class="flaticon2-shelter"></i></a>
                                        <span class="kt-subheader__breadcrumbs-separator"></span>
                                        <h4>
                                            RESULTADOS ACADÉMICOS
                                        </h4>
                                    </div>
                                </div>
                                <div class="kt-subheader__toolbar">
                                    <div class="kt-subheader__wrapper">
                                        <div id="lafecha" style="font-size:13pt"></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="kt-container kt-grid__item kt-grid__item--fluid">

                            <!-- Mismo formato que Estudiantes, Docentes y Usuarios (gestion-registros.css):
                                 tarjeta blanca, encabezado claro y acentos en el azul institucional. -->
                            <div class="card shadow-sm bn-tarjeta">
                                <div class="card-header bg-gradient-primary">
                                    <h4 class="card-title mb-0">
                                        <i class="fas fa-graduation-cap"></i> Calificaciones finales por estudiante
                                    </h4>
                                    <span class="bn-contador" id="results_counter">0 resultados</span>
                                </div>
                                <div class="card-body card-dashboard">

                                    <!-- Un solo buscador: C.I., nombre o apellido (en cualquier orden). El
                                         programa no se filtra antes: aparece en cada resultado, agrupado. -->
                                    <div class="bn-buscador">
                                        <label class="bn-etiqueta" for="input_filtro_valor">C.I., nombre o apellido del estudiante</label>
                                        <div class="d-flex flex-wrap" style="gap:8px;">
                                            <div class="input-group bn-campo">
                                                <div class="input-group-prepend">
                                                    <span class="input-group-text"><i class="fa fa-search"></i></span>
                                                </div>
                                                <input type="text" class="form-control" id="input_filtro_valor" name="input_filtro_valor"
                                                       placeholder="Ej.: 7456178 · Ala Valdivia · Ilsen" autocomplete="off">
                                            </div>
                                            <button type="button" class="btn bn-btn-buscar" id="btn_buscar_calificaciones">
                                                <i class="fa fa-search"></i> Buscar
                                            </button>
                                        </div>
                                        <small class="text-muted d-block mt-1" id="ayuda_busqueda">Escriba al menos 3 caracteres; los resultados aparecen mientras escribe.</small>
                                    </div>

                                    <div class="table-responsive">
                                        <table class="table table-bordered align-middle mb-0 bn-tabla" id="tabla_calificaciones_finales">
                                            <thead class="thead-dark">
                                                <tr>
                                                    <th style="width:14%;">Código</th>
                                                    <th>Módulo</th>
                                                    <th class="text-center" style="width:11%;">Nota</th>
                                                    <th class="text-center" style="width:13%;">Estado</th>
                                                    <th class="text-center" style="width:15%;">Fecha de aprobación</th>
                                                </tr>
                                            </thead>
                                            <tbody id="contenido_calificaciones">
                                                <tr class="empty-state">
                                                    <td colspan="5">
                                                        <div class="empty-state__content">
                                                            <div class="empty-state__icon"><i class="fa fa-search"></i></div>
                                                            <h4>No hay resultados para mostrar</h4>
                                                            <p>Escriba el C.I., nombre o apellido del estudiante para ver sus calificaciones</p>
                                                        </div>
                                                    </td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php
                            $Footer = new FuncionesControladores();
                            $Footer -> FooterResumidoControlador();
                        ?>

                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Scripts necesarios -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="vistas/recursos/assets/js/scripts/buscar-calificaciones.js?v=<?php echo filemtime(__DIR__ . '/../recursos/assets/js/scripts/buscar-calificaciones.js'); ?>"></script>

    <style>
        /* Calificaciones finales: formato sobrio del sistema (sin degradados ni animaciones).
           Azul institucional #1e3c72 para acentos; verde/rojo apagados solo para el estado. */
        .bn-contador {
            font-size: 12.5px; font-weight: 600; color: #1e3c72;
            background: #eef2f9; border-radius: 14px; padding: 5px 12px;
        }

        /* Buscador */
        .bn-buscador { margin-bottom: 18px; }
        .bn-etiqueta { font-size: 12px; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: .4px; margin-bottom: 6px; display: block; }
        .bn-campo { flex: 1 1 320px; max-width: 640px; }
        .bn-campo .input-group-text { background: #f8fafc; border-color: #e3e7ef; color: #64748b; }
        .bn-campo .form-control { border-color: #e3e7ef; height: 40px; }
        .bn-campo .form-control:focus { border-color: #1e3c72; box-shadow: 0 0 0 3px rgba(30, 60, 114, .12); }
        .bn-btn-buscar { background: #1e3c72; color: #fff; height: 40px; padding: 0 22px; border-radius: 6px; font-weight: 600; }
        .bn-btn-buscar:hover, .bn-btn-buscar:focus { background: #0f6674; color: #fff; }

        /* Cabecera de cada estudiante + programa (la arma buscar-calificaciones.js) */
        .bn-tabla .fila-grupo-estudiante td {
            background: #f4f6fa; border-top: 2px solid #1e3c72; padding: 12px 14px;
        }
        .bn-tabla .fila-grupo-estudiante:hover td { background: #f4f6fa; }
        .bn-grupo-nombre { font-size: 14.5px; font-weight: 700; color: #1f2937; }
        .bn-grupo-ci { color: #64748b; margin-left: 8px; font-size: 13px; }
        .bn-grupo-programa { display: block; font-size: 12.5px; color: #1e3c72; font-weight: 600; margin-top: 2px; }
        .bn-grupo-resumen { font-size: 12.5px; color: #475569; display: flex; flex-wrap: wrap; align-items: center; gap: 6px 16px; justify-content: flex-end; }
        .bn-grupo-resumen strong { color: #1f2937; }
        .bn-btn-pdf {
            border: 1px solid #1e3c72; color: #1e3c72; background: #fff; border-radius: 6px;
            padding: 4px 12px; font-size: 12.5px; font-weight: 600; text-decoration: none;
        }
        .bn-btn-pdf:hover { background: #0f6674; border-color: #0f6674; color: #fff; text-decoration: none; }

        /* Filas de módulos */
        .bn-tabla .bn-codigo { color: #64748b; padding-left: 24px; font-size: 12.5px; }
        .bn-tabla .bn-nota { font-size: 15px; font-weight: 700; color: #1f2937; }
        .bn-tabla .bn-nota.is-reprobado { color: #9b1c1c; }

        /* Etiquetas de estado: tonos apagados, texto oscuro (formal y legible) */
        .bn-estado { display: inline-block; border-radius: 4px; padding: 2px 10px; font-size: 11px; font-weight: 700; letter-spacing: .4px; border: 1px solid; }
        .bn-estado.is-aprobado { background: #ecf6ef; color: #1e5631; border-color: #b9dcc4; }
        .bn-estado.is-reprobado { background: #fbeeee; color: #8a1c1c; border-color: #ebc0c0; }
        .bn-estado.is-parcial { background: #fdf6e7; color: #7a4f05; border-color: #ecd9a8; }
        .bn-estado.is-abandono { background: #fbeeee; color: #8a1c1c; border-color: #ebc0c0; margin-left: 6px; }

        /* Estado vacío */
        .empty-state td { padding: 48px 20px !important; border: 0 !important; }
        .empty-state:hover td { background: transparent; }
        .empty-state__content { text-align: center; }
        .empty-state__icon {
            width: 56px; height: 56px; border-radius: 50%; background: #eef2f9; color: #1e3c72;
            display: flex; align-items: center; justify-content: center; margin: 0 auto 12px; font-size: 22px;
        }
        .empty-state__content h4 { font-size: 15px; font-weight: 700; color: #1f2937; margin-bottom: 4px; }
        .empty-state__content p { font-size: 13px; color: #64748b; margin: 0; }

        @media (max-width: 767px) {
            .bn-grupo-resumen { justify-content: flex-start; margin-top: 6px; }
        }
    </style>

    </body>
