<?php
/*
 * Menú del personal (ADM, SEC y AUX) armado desde UNA sola lista: cada opción dice qué roles
 * la ven, así los tres menús usan los mismos nombres, el mismo orden y no se repiten opciones.
 * Orden de las secciones por uso: primero Matriculación, Personal y Configuración al final.
 * Cada página nueva va también en la lista blanca (controladores/enlaces.controlador.php).
 * Reparto acordado con Luis (2026-10-22): SEC sin Usuarios, Certificados ni registrar notas;
 * AUX sin Programas, Módulos, Docentes, Asignación, Usuarios, Certificados ni Reportes PDF.
 */
if (in_array($_SESSION["Tipo"] ?? '', ['ADM', 'SEC', 'AUX'], true)) {
    $rolMenu = $_SESSION["Tipo"];
    $todos = ['ADM', 'SEC', 'AUX'];
    $menuPersonal = [
        ['MATRICULACIÓN', 'flaticon2-writing', '#6f94c9', [
            ['solicitudesinscripcion', 'flaticon2-mail', 'Solicitudes de inscripción', $todos],
            ['preregistro', 'flaticon2-file-2', 'Pre-registro / Orden de pago', $todos],
            // Valida el voucher de matrícula de un pre-registro (antes "Nueva Inscripción")
            ['inscripcion', 'flaticon2-add-1', 'Validar matrícula', $todos],
            ['matriculados', 'flaticon2-group', 'Matriculados', $todos],
        ]],
        ['PAGOS', 'flaticon-coins', '#4fb39b', [
            // Todo lo cobrado (matrícula, cuotas, clínicas y certificados)
            ['pagos', 'flaticon-coins', 'Pagos recibidos', ['ADM', 'SEC']],
            // Historial de pagos (corregir un pago) ya no tiene opción propia: se abre desde
            // Matriculados, en el menú de cada estudiante y en su ventana Pagos
            ['ordenespago', 'flaticon2-printer', 'Órdenes de pago', $todos],
        ]],
        ['CALIFICACIONES', 'flaticon2-chart2', '#a9b4bd', [
            ['rnotasestudiante', 'flaticon2-edit', 'Registrar notas', ['ADM', 'AUX']],
            ['reportenotas', 'flaticon2-document', 'Reporte de notas', $todos],
            // Notas de un estudiante; desde ahí también la Situación académica (PDF)
            ['bnotaestudiante', 'flaticon2-search-1', 'Buscar por estudiante', $todos],
        ]],
        ['CERTIFICADOS', 'flaticon-medal', '#d9a941', [
            ['certificadocalificaciones', 'flaticon2-document', 'Certificado de calificaciones', ['ADM']],
            ['certificadohistorialacademico', 'flaticon2-list-3', 'Historial académico', ['ADM']],
            ['certificadoaprobacionmonografia', 'flaticon2-contract', 'Aprobación programa de posgrado', ['ADM']],
            ['certificadomediomagnetico', 'flaticon2-paper-plane', 'Medio magnético', ['ADM']],
            ['certificadorevision', 'flaticon2-checking', 'Certificado de revisión', ['ADM']],
            ['certificadotramite', 'flaticon2-writing', 'Trámite A/B', ['ADM']],
            ['registrodocumentos', 'flaticon2-checking', 'Registro de documentos', ['ADM']],
            ['cargamasiva', 'flaticon2-download', 'Carga masiva (Excel)', ['ADM']],
        ]],
        ['REPORTES', 'flaticon2-printer', '#c49bbb', [
            ['reportemodulos', 'flaticon2-file-1', 'Reporte general de programas', $todos],
            ['reportes', 'flaticon2-file-2', 'Reportes PDF', ['ADM', 'SEC']],
        ]],
        ['PROGRAMAS DE POSGRADO', 'flaticon2-layers-1', '#6f94c9', [
            ['programas', 'flaticon2-box-1', 'Programas', ['ADM', 'SEC']],
            ['modulos', 'flaticon2-layers-2', 'Módulos', ['ADM', 'SEC']],
            ['asignaciondocente', 'flaticon2-add-1', 'Asignación de módulos', ['ADM', 'SEC']],
        ]],
        ['AGENDA', 'flaticon2-calendar-3', '#6f94c9', [
            ['calendario', 'flaticon2-calendar-3', 'Calendario académico', $todos],
            ['bibliotecatesis', 'flaticon2-open-text-book', 'Biblioteca de tesis', $todos],
        ]],
        ['PERSONAL', 'flaticon2-user', '#9c27b0', [
            ['estudiantes', 'flaticon2-group', 'Estudiantes', $todos],
            ['docentes', 'flaticon2-avatar', 'Docentes', ['ADM', 'SEC']],
        ]],
        // Lo que se ajusta pocas veces (solo ADM)
        ['CONFIGURACIÓN', 'flaticon2-gear', '#8a9bb0', [
            ['autoridades', 'flaticon2-correct', 'Datos de la institución', ['ADM']],
            ['usuario', 'flaticon2-user-1', 'Usuarios', ['ADM']],
            ['requisitos', 'flaticon2-checking', 'Catálogo de requisitos', ['ADM']],
            ['costoscertificados', 'flaticon2-percentage', 'Costos de certificados', ['ADM']],
            ['catalogos', 'flaticon2-list-3', 'Universidades y profesiones', ['ADM']],
            // Descarga un .sql con toda la base (ajax/backup.php)
            ['ajax/backup.php', 'flaticon2-download', 'Respaldo de la base de datos', ['ADM']],
        ]],
    ];

    // Préstamos de tesis por atender o vencidos: aviso solo para el ADM (es quien los gestiona)
    $btAvisos = 0;
    if ($rolMenu === 'ADM') {
        require_once __DIR__ . "/../../../modelos/prestamotesis.modelo.php";
        $btAvisos = PrestamoTesisModelo::Contadores();
        $btAvisos = $btAvisos["pendientes"] + $btAvisos["vencidas"];
    }
 ?>
        <div class="kt-aside kt-aside--fixed kt-grid__item kt-grid kt-grid--desktop kt-grid--hor-desktop" id="kt_aside" style="background: linear-gradient(180deg, #2c3e50 0%, #34495e 100%);">
          <!-- begin:: Aside Menu -->
          <div class="kt-aside-menu-wrapper kt-grid__item kt-grid__item--fluid" id="kt_aside_menu_wrapper">
            <div id="kt_aside_menu" class="kt-aside-menu" data-ktmenu-vertical="1" data-ktmenu-scroll="1">

              <ul class="kt-menu__nav">
<?php
    foreach ($menuPersonal as [$seccion, $iconoSeccion, $color, $opciones]) {
        $visibles = array_filter($opciones, function ($o) use ($rolMenu) { return in_array($rolMenu, $o[3], true); });
        if (!$visibles) continue; // sección sin opciones para este rol
 ?>
                <li class="kt-menu__section">
                  <h4 class="kt-menu__section-text" style="color: #fff; font-weight: 600; font-size: 11px; letter-spacing: 1px;">
                    <i class="<?php echo $iconoSeccion; ?>" style="color: <?php echo $color; ?>;"></i> <?php echo $seccion; ?>
                  </h4>
                </li>
<?php
        foreach ($visibles as [$enlace, $icono, $texto]) {
 ?>
                <li class="kt-menu__item menu-item-modern" aria-haspopup="true">
                  <a href="<?php echo $enlace; ?>" class="kt-menu__link"<?php echo $enlace === 'ajax/backup.php' ? ' id="btn-backup-bd"' : ''; ?>>
                    <i class="kt-menu__link-icon <?php echo $icono; ?>" style="color: <?php echo $color; ?>;"></i>
                    <span class="kt-menu__link-text"><?php echo $texto; ?></span>
<?php if ($enlace === 'bibliotecatesis' && $btAvisos > 0): ?>
                    <span class="kt-menu__link-badge"><span class="kt-badge kt-badge--danger kt-badge--inline" title="Préstamos de tesis por atender o vencidos"><?php echo $btAvisos; ?></span></span>
<?php endif; ?>
                  </a>
                </li>
<?php
        }
    }
 ?>
              </ul>
            </div>
          </div>
          <!-- end:: Aside Menu -->
        </div>
        <!-- end:: Aside -->
<?php if ($rolMenu === 'ADM'): ?>
        <script>
        document.getElementById('btn-backup-bd').addEventListener('click', function(e) {
          e.preventDefault();
          var url = this.href;
          var descargar = function() { window.location.href = url; };
          if (!window.Swal) {
            if (confirm('¿Descargar un respaldo completo de la base de datos?')) descargar();
            return;
          }
          Swal.fire({
            title: 'Respaldo de la base de datos',
            text: 'Se descargará un archivo .sql con todos los datos del sistema. Guárdelo en un lugar seguro.',
            type: 'question',
            showCancelButton: true,
            confirmButtonText: 'Descargar',
            cancelButtonText: 'Cancelar'
          }).then(function(r) {
            if (r.isConfirmed || r.value) descargar();
          });
        });
        </script>
<?php endif; ?>
<?php
}
 ?>

<!-- DOCENTES -->
<?php
if ($_SESSION["Tipo"] == "DOC") {
 ?>
        <div class="kt-aside kt-aside--fixed kt-grid__item kt-grid kt-grid--desktop kt-grid--hor-desktop" id="kt_aside" style="background: linear-gradient(180deg, #2c3e50 0%, #34495e 100%);">
          <!-- begin:: Aside Menu -->
          <div class="kt-aside-menu-wrapper kt-grid__item kt-grid__item--fluid" id="kt_aside_menu_wrapper">
            <div id="kt_aside_menu" class="kt-aside-menu" data-ktmenu-vertical="1" data-ktmenu-scroll="1">

              <ul class="kt-menu__nav">

                <!-- CALENDARIO ACADÉMICO -->
                <li class="kt-menu__section">
                  <h4 class="kt-menu__section-text" style="color: #fff; font-weight: 600; font-size: 11px; letter-spacing: 1px;">
                    <i class="flaticon2-calendar-3" style="color: #36a3f7;"></i> AGENDA
                  </h4>
                </li>
                <li class="kt-menu__item menu-item-modern" aria-haspopup="true">
                  <a href="calendario" class="kt-menu__link">
                    <i class="kt-menu__link-icon flaticon2-calendar-3" style="color: #36a3f7;"></i>
                    <span class="kt-menu__link-text">Mi Calendario de Clases</span>
                  </a>
                </li>

                <!-- DOCENTES -->
                <li class="kt-menu__section">
                  <h4 class="kt-menu__section-text" style="color: #fff; font-weight: 600; font-size: 11px; letter-spacing: 1px;">
                    <i class="flaticon2-user-outline-symbol" style="color: #36a3f7;"></i> DOCENTES
                  </h4>
                </li>

                <li class="kt-menu__item menu-item-modern" aria-haspopup="true">
                  <a href="reportecalificaciones" class="kt-menu__link">
                    <i class="kt-menu__link-icon flaticon2-add-1" style="color: #36a3f7;"></i>
                    <span class="kt-menu__link-text">Reporte de calificaciones</span>
                  </a>
                </li>

                <!-- BIBLIOTECA -->
                <li class="kt-menu__section">
                  <h4 class="kt-menu__section-text" style="color: #fff; font-weight: 600; font-size: 11px; letter-spacing: 1px;">
                    <i class="flaticon2-open-text-book" style="color: #36a3f7;"></i> BIBLIOTECA
                  </h4>
                </li>
                <li class="kt-menu__item menu-item-modern" aria-haspopup="true">
                  <a href="bibliotecatesis" class="kt-menu__link">
                    <i class="kt-menu__link-icon flaticon2-open-text-book" style="color: #36a3f7;"></i>
                    <span class="kt-menu__link-text">Biblioteca de Tesis</span>
                  </a>
                </li>
              </ul>
            </div>
          </div>
          <!-- end:: Aside Menu -->
        </div>
        <!-- end:: Aside -->
<?php
}
 ?>

<!-- ESTUDIANTES -->
<?php
if ($_SESSION["Tipo"] == "EST") {
 ?>
        <div class="kt-aside kt-aside--fixed kt-grid__item kt-grid kt-grid--desktop kt-grid--hor-desktop" id="kt_aside" style="background: linear-gradient(180deg, #2c3e50 0%, #34495e 100%);">
          <!-- begin:: Aside Menu -->
          <div class="kt-aside-menu-wrapper kt-grid__item kt-grid__item--fluid" id="kt_aside_menu_wrapper">
            <div id="kt_aside_menu" class="kt-aside-menu" data-ktmenu-vertical="1" data-ktmenu-scroll="1">

              <ul class="kt-menu__nav">
                <!-- CALENDARIO ACADÉMICO -->
                <li class="kt-menu__section">
                  <h4 class="kt-menu__section-text" style="color: #fff; font-weight: 600; font-size: 11px; letter-spacing: 1px;">
                    <i class="flaticon2-calendar-3" style="color: #fd397a;"></i> AGENDA
                  </h4>
                </li>
                <li class="kt-menu__item menu-item-modern" aria-haspopup="true">
                  <a href="calendario" class="kt-menu__link">
                    <i class="kt-menu__link-icon flaticon2-calendar-3" style="color: #fd397a;"></i>
                    <span class="kt-menu__link-text">Calendario Académico</span>
                  </a>
                </li>

                <!-- NOTAS ESTUDIANTES -->
                <li class="kt-menu__section">
                  <h4 class="kt-menu__section-text" style="color: #fff; font-weight: 600; font-size: 11px; letter-spacing: 1px;">
                    <i class="flaticon2-analytics-1" style="color: #fd397a;"></i> CONSULTA DE NOTAS
                  </h4>
                </li>  
                <li class="kt-menu__item menu-item-modern" aria-haspopup="true">
                  <a href="historialnotaestudiante" class="kt-menu__link">
                    <i class="kt-menu__link-icon flaticon2-list-3" style="color: #fd397a;"></i>
                    <span class="kt-menu__link-text">CALIFICACIONES</span>
                  </a>
                </li>

                  <li class="kt-menu__section">
                  <h4 class="kt-menu__section-text" style="color: #fff; font-weight: 600; font-size: 11px; letter-spacing: 1px;">
                    <i class="flaticon2-analytics-1" style="color: #fd397a;"></i> DETALLE DE PAGOS
                  </h4>
                </li>  
                 <li class="kt-menu__item menu-item-modern" aria-haspopup="true">
                  <a href="misordenespago" class="kt-menu__link">
                    <i class="kt-menu__link-icon flaticon2-print" style="color: #fd397a;"></i>
                    <span class="kt-menu__link-text">MIS ÓRDENES DE PAGO</span>
                  </a>
                </li>
                <li class="kt-menu__item menu-item-modern" aria-haspopup="true">
                  <a href="historialmodulosestudiante" class="kt-menu__link">
                    <i class="kt-menu__link-icon flaticon2-list-3" style="color: #fd397a;"></i>
                    <span class="kt-menu__link-text">HISTORIAL DE PAGOS</span>
                  </a>
                </li>

                <li class="kt-menu__section">
                  <h4 class="kt-menu__section-text" style="color: #fff; font-weight: 600; font-size: 11px; letter-spacing: 1px;">
                    <i class="flaticon2-checking" style="color: #fd397a;"></i> MI MATRÍCULA
                  </h4>
                </li>
                <li class="kt-menu__item menu-item-modern" aria-haspopup="true">
                  <a href="misrequisitos" class="kt-menu__link">
                    <i class="kt-menu__link-icon flaticon2-checking" style="color: #fd397a;"></i>
                    <span class="kt-menu__link-text">MIS REQUISITOS</span>
                  </a>
                </li>
                <li class="kt-menu__item menu-item-modern" aria-haspopup="true">
                  <a href="miscertificados" class="kt-menu__link">
                    <i class="kt-menu__link-icon flaticon2-document" style="color: #fd397a;"></i>
                    <span class="kt-menu__link-text">MIS CERTIFICADOS</span>
                  </a>
                </li>

                <!-- BIBLIOTECA -->
                <li class="kt-menu__section">
                  <h4 class="kt-menu__section-text" style="color: #fff; font-weight: 600; font-size: 11px; letter-spacing: 1px;">
                    <i class="flaticon2-open-text-book" style="color: #fd397a;"></i> BIBLIOTECA
                  </h4>
                </li>
                <li class="kt-menu__item menu-item-modern" aria-haspopup="true">
                  <a href="bibliotecatesis" class="kt-menu__link">
                    <i class="kt-menu__link-icon flaticon2-open-text-book" style="color: #fd397a;"></i>
                    <span class="kt-menu__link-text">BIBLIOTECA DE TESIS</span>
                  </a>
                </li>
               
              </ul>
            </div>
          </div>
          <!-- end:: Aside Menu -->
        </div>
        <!-- end:: Aside -->
<?php
}
 ?>

<!-- Estilos CSS personalizados para el sidebar mejorado -->
<style>
/* Sidebar moderno con gradiente */
.kt-aside {
  box-shadow: 4px 0 20px rgba(0, 0, 0, 0.1);
}

/* Asegurar visibilidad de todos los enlaces */
.kt-aside .kt-menu__link {
  color: #ffffff !important;
}

.kt-aside .kt-menu__link * {
  color: inherit;
}

/* Mejorar contraste general */
.kt-aside .kt-menu__nav {
  background: transparent;
}

/* Secciones del menú */
.kt-menu__section {
  margin-top: 20px;
  margin-bottom: 10px;
  padding: 12px 20px 8px;
  border-radius: 8px;
  margin-left: 10px;
  margin-right: 10px;
  border-left: 4px solid;
  background: rgba(255, 255, 255, 0.05);
  transition: all 0.3s ease;
}

.kt-menu__section:hover {
  background: rgba(255, 255, 255, 0.08);
  transform: translateX(3px);
}

.kt-menu__section-text {
  display: flex;
  align-items: center;
  gap: 8px;
  text-transform: uppercase;
  color: #ffffff !important;
  font-weight: 600 !important;
  font-size: 11px;
  letter-spacing: 1px;
}

/* Colores por categoría - Secciones */
.kt-menu__section:nth-child(1) { border-left-color: #6f94c9; } /* Programas */
.kt-menu__section:nth-child(5) { border-left-color: #6f94c9; } /* Matriculación */
.kt-menu__section:nth-child(9) { border-left-color: #a9b4bd; } /* Calificaciones */
.kt-menu__section:nth-child(13) { border-left-color: #fd397a; } /* Consulta Notas */
.kt-menu__section:nth-child(17) { border-left-color: #36a3f7; } /* Docentes */
.kt-menu__section:nth-child(21) { border-left-color: #c49bbb; } /* Reportes */
.kt-menu__section:nth-child(24) { border-left-color: #9c27b0; } /* Personal */

/* Items del menú modernos */
.menu-item-modern .kt-menu__link {
  padding: 12px 20px;
  border-radius: 8px;
  margin: 4px 10px;
  transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
  position: relative;
  overflow: hidden;
  border-left: 3px solid transparent;
}

.menu-item-modern .kt-menu__link::before {
  content: '';
  position: absolute;
  left: 0;
  top: 0;
  height: 100%;
  width: 100%;
  opacity: 0;
  transition: opacity 0.3s ease;
}

.menu-item-modern .kt-menu__link:hover::before,
.menu-item-modern.kt-menu__item--active .kt-menu__link::before {
  opacity: 1;
}

.menu-item-modern .kt-menu__link:hover {
  transform: translateX(5px);
  box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
}

/* Colores por categoría - Items de Programas de Posgrado */
.kt-menu__nav > li:nth-child(2) .kt-menu__link,
.kt-menu__nav > li:nth-child(3) .kt-menu__link,
.kt-menu__nav > li:nth-child(4) .kt-menu__link {
  border-left-color: #6f94c9;
}
.kt-menu__nav > li:nth-child(2) .kt-menu__link:hover,
.kt-menu__nav > li:nth-child(3) .kt-menu__link:hover,
.kt-menu__nav > li:nth-child(4) .kt-menu__link:hover {
  background: rgba(111, 148, 201, 0.2);
}
.kt-menu__nav > li:nth-child(2).kt-menu__item--active .kt-menu__link,
.kt-menu__nav > li:nth-child(3).kt-menu__item--active .kt-menu__link,
.kt-menu__nav > li:nth-child(4).kt-menu__item--active .kt-menu__link {
  background: rgba(111, 148, 201, 0.3);
  box-shadow: 0 4px 12px rgba(111, 148, 201, 0.4);
}

/* Colores por categoría - Items de Matriculación */
.kt-menu__nav > li:nth-child(6) .kt-menu__link,
.kt-menu__nav > li:nth-child(7) .kt-menu__link {
  border-left-color: #6f94c9;
}
.kt-menu__nav > li:nth-child(6) .kt-menu__link:hover,
.kt-menu__nav > li:nth-child(7) .kt-menu__link:hover {
  background: rgba(111, 148, 201, 0.2);
}
.kt-menu__nav > li:nth-child(6).kt-menu__item--active .kt-menu__link,
.kt-menu__nav > li:nth-child(7).kt-menu__item--active .kt-menu__link {
  background: rgba(111, 148, 201, 0.3);
  box-shadow: 0 4px 12px rgba(111, 148, 201, 0.4);
}

/* Colores por categoría - Items de Calificaciones */
.kt-menu__nav > li:nth-child(10) .kt-menu__link,
.kt-menu__nav > li:nth-child(11) .kt-menu__link {
  border-left-color: #a9b4bd;
}
.kt-menu__nav > li:nth-child(10) .kt-menu__link:hover,
.kt-menu__nav > li:nth-child(11) .kt-menu__link:hover {
  background: rgba(169, 180, 189, 0.2);
}
.kt-menu__nav > li:nth-child(10).kt-menu__item--active .kt-menu__link,
.kt-menu__nav > li:nth-child(11).kt-menu__item--active .kt-menu__link {
  background: rgba(169, 180, 189, 0.3);
  box-shadow: 0 4px 12px rgba(169, 180, 189, 0.4);
}

/* Colores por categoría - Items de Consulta de Notas */
.kt-menu__nav > li:nth-child(14) .kt-menu__link,
.kt-menu__nav > li:nth-child(15) .kt-menu__link {
  border-left-color: #fd397a;
}
.kt-menu__nav > li:nth-child(14) .kt-menu__link:hover,
.kt-menu__nav > li:nth-child(15) .kt-menu__link:hover {
  background: rgba(253, 57, 122, 0.2);
}
.kt-menu__nav > li:nth-child(14).kt-menu__item--active .kt-menu__link,
.kt-menu__nav > li:nth-child(15).kt-menu__item--active .kt-menu__link {
  background: rgba(253, 57, 122, 0.3);
  box-shadow: 0 4px 12px rgba(253, 57, 122, 0.4);
}

/* Colores por categoría - Items de Docentes */
.kt-menu__nav > li:nth-child(18) .kt-menu__link,
.kt-menu__nav > li:nth-child(19) .kt-menu__link {
  border-left-color: #36a3f7;
}
.kt-menu__nav > li:nth-child(18) .kt-menu__link:hover,
.kt-menu__nav > li:nth-child(19) .kt-menu__link:hover {
  background: rgba(54, 163, 247, 0.2);
}
.kt-menu__nav > li:nth-child(18).kt-menu__item--active .kt-menu__link,
.kt-menu__nav > li:nth-child(19).kt-menu__item--active .kt-menu__link {
  background: rgba(54, 163, 247, 0.3);
  box-shadow: 0 4px 12px rgba(54, 163, 247, 0.4);
}

/* Colores por categoría - Items de Certificados */
.kt-menu__nav a[href="certificadocalificaciones"] {
  border-left-color: #d9a941;
}
.kt-menu__nav a[href="certificadocalificaciones"]:hover {
  background: rgba(217, 169, 65, 0.2);
}
.kt-menu__item--active > a[href="certificadocalificaciones"] {
  background: rgba(217, 169, 65, 0.3);
  box-shadow: 0 4px 12px rgba(217, 169, 65, 0.4);
}
.kt-menu__nav a[href="certificadohistorialacademico"] {
  border-left-color: #d9a941;
}
.kt-menu__nav a[href="certificadohistorialacademico"]:hover {
  background: rgba(217, 169, 65, 0.2);
}
.kt-menu__item--active > a[href="certificadohistorialacademico"] {
  background: rgba(217, 169, 65, 0.3);
  box-shadow: 0 4px 12px rgba(217, 169, 65, 0.4);
}
.kt-menu__nav a[href="certificadoaprobacionmonografia"] {
  border-left-color: #d9a941;
}
.kt-menu__nav a[href="certificadoaprobacionmonografia"]:hover {
  background: rgba(217, 169, 65, 0.2);
}
.kt-menu__item--active > a[href="certificadoaprobacionmonografia"] {
  background: rgba(217, 169, 65, 0.3);
  box-shadow: 0 4px 12px rgba(217, 169, 65, 0.4);
}
.kt-menu__nav a[href="certificadomediomagnetico"] {
  border-left-color: #d9a941;
}
.kt-menu__nav a[href="certificadomediomagnetico"]:hover {
  background: rgba(217, 169, 65, 0.2);
}
.kt-menu__item--active > a[href="certificadomediomagnetico"] {
  background: rgba(217, 169, 65, 0.3);
  box-shadow: 0 4px 12px rgba(217, 169, 65, 0.4);
}
.kt-menu__nav a[href="certificadorevision"] {
  border-left-color: #d9a941;
}
.kt-menu__nav a[href="certificadorevision"]:hover {
  background: rgba(217, 169, 65, 0.2);
}
.kt-menu__item--active > a[href="certificadorevision"] {
  background: rgba(217, 169, 65, 0.3);
  box-shadow: 0 4px 12px rgba(217, 169, 65, 0.4);
}
.kt-menu__nav a[href="certificadotramite"] {
  border-left-color: #d9a941;
}
.kt-menu__nav a[href="certificadotramite"]:hover {
  background: rgba(217, 169, 65, 0.2);
}
.kt-menu__item--active > a[href="certificadotramite"] {
  background: rgba(217, 169, 65, 0.3);
  box-shadow: 0 4px 12px rgba(217, 169, 65, 0.4);
}
.kt-menu__nav a[href="registrodocumentos"] {
  border-left-color: #d9a941;
}
.kt-menu__nav a[href="registrodocumentos"]:hover {
  background: rgba(217, 169, 65, 0.2);
}
.kt-menu__item--active > a[href="registrodocumentos"] {
  background: rgba(217, 169, 65, 0.3);
  box-shadow: 0 4px 12px rgba(217, 169, 65, 0.4);
}

/* Colores por categoría - Items de Reportes */
.kt-menu__nav > li:nth-child(22) .kt-menu__link {
  border-left-color: #c49bbb;
}
.kt-menu__nav > li:nth-child(22) .kt-menu__link:hover {
  background: rgba(196, 155, 187, 0.2);
}
.kt-menu__nav > li:nth-child(22).kt-menu__item--active .kt-menu__link {
  background: rgba(196, 155, 187, 0.3);
  box-shadow: 0 4px 12px rgba(196, 155, 187, 0.4);
}

/* Colores por categoría - Items de Personal */
.kt-menu__nav > li:nth-child(25) .kt-menu__link,
.kt-menu__nav > li:nth-child(26) .kt-menu__link {
  border-left-color: #9c27b0;
}
.kt-menu__nav > li:nth-child(25) .kt-menu__link:hover,
.kt-menu__nav > li:nth-child(26) .kt-menu__link:hover {
  background: rgba(156, 39, 176, 0.2);
}
.kt-menu__nav > li:nth-child(25).kt-menu__item--active .kt-menu__link,
.kt-menu__nav > li:nth-child(26).kt-menu__item--active .kt-menu__link {
  background: rgba(156, 39, 176, 0.3);
  box-shadow: 0 4px 12px rgba(156, 39, 176, 0.4);
}

/* Iconos del menú */
.kt-menu__link-icon {
  font-size: 1.3rem;
  margin-right: 12px;
  transition: all 0.3s ease;
  opacity: 1 !important;
}

.menu-item-modern .kt-menu__link:hover .kt-menu__link-icon {
  transform: scale(1.1) rotate(5deg);
  filter: brightness(1.2);
}

/* Texto del menú */
.kt-menu__link-text {
  color: #ffffff !important;
  font-weight: 500;
  font-size: 13px;
  transition: color 0.3s ease;
}

.menu-item-modern .kt-menu__link:hover .kt-menu__link-text {
  color: #ffffff !important;
}

.menu-item-modern.kt-menu__item--active .kt-menu__link-text {
  color: #ffffff !important;
  font-weight: 600;
}

/* Badge para items especiales */
.kt-menu__link-badge {
  margin-left: auto;
}

.kt-badge--dot {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  animation: pulse 2s infinite;
}

@keyframes pulse {
  0%, 100% {
    opacity: 1;
    transform: scale(1);
  }
  50% {
    opacity: 0.7;
    transform: scale(1.2);
  }
}

/* Scrollbar personalizado para el sidebar */
.kt-aside-menu::-webkit-scrollbar {
  width: 6px;
}

.kt-aside-menu::-webkit-scrollbar-track {
  background: rgba(255, 255, 255, 0.05);
  border-radius: 10px;
}

.kt-aside-menu::-webkit-scrollbar-thumb {
  background: rgba(111, 148, 201, 0.5);
  border-radius: 10px;
  transition: background 0.3s ease;
}

.kt-aside-menu::-webkit-scrollbar-thumb:hover {
  background: rgba(111, 148, 201, 0.8);
}

/* Responsive */
@media (max-width: 1024px) {
  .menu-item-modern .kt-menu__link {
    padding: 10px 15px;
    margin: 3px 8px;
  }

  .kt-menu__link-text {
    font-size: 12px;
  }
}
</style>

<!-- ===== Sección actual en el menú lateral =====
     Marca la opción de la página abierta (y el título de su sección) y desplaza
     el menú hasta ella, para no perderse entre tantas secciones. -->
<style>
.kt-aside .menu-item-modern.menu-item-actual > .kt-menu__link {
  background: rgba(255, 255, 255, 0.16) !important;
  border-left: 4px solid #ffd166 !important;
  box-shadow: 0 4px 12px rgba(0, 0, 0, 0.18);
}
.kt-aside .menu-item-modern.menu-item-actual > .kt-menu__link .kt-menu__link-text {
  font-weight: 700 !important;
  color: #ffffff !important;
}
.kt-aside .menu-item-modern.menu-item-actual > .kt-menu__link .kt-menu__link-icon {
  color: #ffd166 !important;
}
.kt-aside .kt-menu__section.seccion-actual {
  background: rgba(255, 209, 102, 0.14);
  border-left-color: #ffd166 !important;
}
</style>
<script>
(function () {
  // Página abierta (index.php?action=... o URL amigable /pagina)
  var parametros = new URLSearchParams(window.location.search);
  var pagina = parametros.get('action') || window.location.pathname.split('/').pop() || 'panel';
  if (pagina === 'index.php' || pagina === '') pagina = 'panel';

  // Páginas que no están en el menú: se marca la opción con la que se relacionan
  var relacionadas = {
    'orden-generada': 'preregistro',
    'historialreciboestudiante': 'historialmodulosestudiante'
  };
  pagina = relacionadas[pagina] || pagina;

  var enlace = document.querySelector('#kt_aside_menu a.kt-menu__link[href="' + pagina + '"]');
  if (!enlace) return;

  var item = enlace.closest('.kt-menu__item');
  item.classList.add('menu-item-actual', 'kt-menu__item--active');

  // Título de la sección: el primer .kt-menu__section que aparece antes de la opción
  var anterior = item.previousElementSibling;
  while (anterior && !anterior.classList.contains('kt-menu__section')) {
    anterior = anterior.previousElementSibling;
  }
  if (anterior) anterior.classList.add('seccion-actual');

  // Desplazar el menú hasta la opción (después de que el tema arme su barra de desplazamiento)
  window.addEventListener('load', function () {
    setTimeout(function () {
      var menu = document.getElementById('kt_aside_menu');
      if (!menu) return;
      // Posición de la opción dentro del menú, para dejarla al centro
      var desdeArriba = item.getBoundingClientRect().top - menu.getBoundingClientRect().top + menu.scrollTop;
      menu.scrollTop = Math.max(0, desdeArriba - menu.clientHeight / 2 + item.offsetHeight / 2);
      // La barra del tema (perfect-scrollbar) se actualiza con el evento scroll
      menu.dispatchEvent(new Event('scroll'));
    }, 150);
  });
})();
</script>
