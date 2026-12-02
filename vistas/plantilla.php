<?php
// Iniciar sesión si aún no se ha iniciado
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
ob_start();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <!-- Nota mínima de aprobación configurada por el ADM (tabla configuracion):
       la usan los scripts de calificaciones en lugar de un número fijo. -->
  <script>window.NOTA_APROBACION = <?php echo class_exists('ConfiguracionModelo') ? (int)ConfiguracionModelo::NotaAprobacion() : 76; ?>;</script>
  <!-- Datos y logos de la institución (Configuración): cabecera de las tablas que se imprimen y PDF exportados -->
  <script>window.INSTITUCION = <?php echo json_encode(InstitucionModelo::DatosJs(), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>;</script>
  <title>SISTEMA - POSGRADOFCS</title>
  <!-- Corte de internet: envíos sin duplicar, aviso y franja "sin conexión". En el <head>, antes que cualquier vista -->
  <script src="vistas/recursos/assets/js/scripts/control-envio.js?v=<?php echo filemtime(__DIR__ . '/recursos/assets/js/scripts/control-envio.js'); ?>" type="text/javascript"></script>
  <!-- Texto de los programas en los select (nombre · versión, 🟢 activo / ⚪ inactivo) -->
  <script src="vistas/recursos/assets/js/scripts/etiqueta-programa.js?v=<?php echo filemtime(__DIR__ . '/recursos/assets/js/scripts/etiqueta-programa.js'); ?>" type="text/javascript"></script>
  <meta name="description" content="Latest updates and statistic charts">
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
  <meta name="author" content="ING. EN SISTEMAS LUIS HERIBERTO UÑO FLORES - Contacto: 63650134">
  <meta name="description" content="Modal examples">

  <link rel="stylesheet" href="https://fonts.googleapis.com/css?family=Poppins:300,400,500,600,700">
  <link href="vistas/recursos/assets/css/demo9/pages/login/login-1.css" rel="stylesheet" type="text/css" />

  <link href="vistas/recursos/assets/vendors/custom/fullcalendar/fullcalendar.bundle.css" rel="stylesheet" type="text/css" />
   <link href="vistas/recursos/assets/vendors/custom/datatables/datatables.bundle.css" rel="stylesheet" type="text/css" />
  <!--begin:: Global Mandatory Vendors -->
 
  <link href="vistas/recursos/assets/vendors/general/perfect-scrollbar/css/perfect-scrollbar.css" rel="stylesheet" type="text/css" />
     <link href="vistas/recursos/assets/css/demo9/style.bundle.css" rel="stylesheet" type="text/css" />
   
  <!--end:: Global Mandatory Vendors -->
  <link href="vistas/recursos/assets/css/demo9/pages/wizard/wizard-1.css" rel="stylesheet" type="text/css" />

  <!--begin:: Global Optional Vendors -->
  <link href="vistas/recursos/assets/vendors/general/tether/dist/css/tether.css" rel="stylesheet" type="text/css" />
  <link href="vistas/recursos/assets/vendors/general/bootstrap-datepicker/dist/css/bootstrap-datepicker3.css" rel="stylesheet" type="text/css" />
  <link href="vistas/recursos/assets/vendors/general/bootstrap-datetime-picker/css/bootstrap-datetimepicker.css" rel="stylesheet" type="text/css" />
  <link href="vistas/recursos/assets/vendors/general/bootstrap-timepicker/css/bootstrap-timepicker.css" rel="stylesheet" type="text/css" />
  <link href="vistas/recursos/assets/vendors/general/bootstrap-daterangepicker/daterangepicker.css" rel="stylesheet" type="text/css" />
  <link href="vistas/recursos/assets/vendors/general/bootstrap-touchspin/dist/jquery.bootstrap-touchspin.css" rel="stylesheet" type="text/css" />
  <link href="vistas/recursos/assets/vendors/general/bootstrap-select/dist/css/bootstrap-select.css" rel="stylesheet" type="text/css" />
  <link href="vistas/recursos/assets/vendors/general/bootstrap-switch/dist/css/bootstrap3/bootstrap-switch.css" rel="stylesheet" type="text/css" />
  <link href="vistas/recursos/assets/vendors/general/select2/dist/css/select2.css" rel="stylesheet" type="text/css" />
  <link href="vistas/recursos/assets/vendors/general/ion-rangeslider/css/ion.rangeSlider.css" rel="stylesheet" type="text/css" />
  <link href="vistas/recursos/assets/vendors/general/nouislider/distribute/nouislider.css" rel="stylesheet" type="text/css" />
  <link href="vistas/recursos/assets/vendors/general/owl.carousel/dist/assets/owl.carousel.css" rel="stylesheet" type="text/css" />
  <link href="vistas/recursos/assets/vendors/general/owl.carousel/dist/assets/owl.theme.default.css" rel="stylesheet" type="text/css" />
  <link href="vistas/recursos/assets/vendors/general/dropzone/dist/dropzone.css" rel="stylesheet" type="text/css" />
  <link href="vistas/recursos/assets/vendors/general/quill/dist/quill.snow.css" rel="stylesheet" type="text/css" />
  <link href="vistas/recursos/assets/vendors/general/@yaireo/tagify/dist/tagify.css" rel="stylesheet" type="text/css" />
  <link href="vistas/recursos/assets/vendors/general/summernote/dist/summernote.css" rel="stylesheet" type="text/css" />
  <link href="vistas/recursos/assets/vendors/general/bootstrap-markdown/css/bootstrap-markdown.min.css" rel="stylesheet" type="text/css" />
  <link href="vistas/recursos/assets/vendors/general/animate.css/animate.css" rel="stylesheet" type="text/css" />
  <link href="vistas/recursos/assets/vendors/general/toastr/build/toastr.css" rel="stylesheet" type="text/css" />
  <link href="vistas/recursos/assets/vendors/general/dual-listbox/dist/dual-listbox.css" rel="stylesheet" type="text/css" />
  <link href="vistas/recursos/assets/vendors/general/morris.js/morris.css" rel="stylesheet" type="text/css" />
  <link href="vistas/recursos/assets/vendors/general/sweetalert2/dist/sweetalert2.css" rel="stylesheet" type="text/css" />
  <link href="vistas/recursos/assets/vendors/general/cropperjs/cropper.min.css" rel="stylesheet" type="text/css" />
  <link href="vistas/recursos/assets/css/captura-foto.css?v=<?php echo filemtime(__DIR__ . '/recursos/assets/css/captura-foto.css'); ?>" rel="stylesheet" type="text/css" />
  <link href="vistas/recursos/assets/css/voucher-partes.css?v=<?php echo filemtime(__DIR__ . '/recursos/assets/css/voucher-partes.css'); ?>" rel="stylesheet" type="text/css" />
  <link href="vistas/recursos/assets/vendors/general/socicon/css/socicon.css" rel="stylesheet" type="text/css" />
  <link href="vistas/recursos/assets/vendors/custom/vendors/line-awesome/css/line-awesome.css" rel="stylesheet" type="text/css" />
  <link href="vistas/recursos/assets/vendors/custom/vendors/flaticon/flaticon.css" rel="stylesheet" type="text/css" />
  <link href="vistas/recursos/assets/vendors/custom/vendors/flaticon2/flaticon.css" rel="stylesheet" type="text/css" />
  <link href="vistas/recursos/assets/vendors/general/@fortawesome/fontawesome-free/css/all.min.css" rel="stylesheet" type="text/css" />

  <!--end:: Global Optional Vendors -->

  <!--begin::Global Theme Styles(used by all pages) -->

  <link href="vistas/recursos/assets/css/demo9/style.bundle.css" rel="stylesheet" type="text/css" />
  <!--end::Global Theme Styles -->

  <!--begin::Tema institucional (paleta formal, colores por grado academico) -->
  <link href="vistas/recursos/assets/css/tema-institucional.css?v=<?php echo filemtime(__DIR__ . '/recursos/assets/css/tema-institucional.css'); ?>" rel="stylesheet" type="text/css" />
  <!-- Al pasar el mouse: un solo color (dorado institucional) en botones, enlaces, menús y pestañas -->
  <link href="vistas/recursos/assets/css/hover-uniforme.css?v=<?php echo filemtime(__DIR__ . '/recursos/assets/css/hover-uniforme.css'); ?>" rel="stylesheet" type="text/css" />
  <!--end::Tema institucional -->

  <!--begin::Layout Skins(used by all pages) -->
  <!--end::Layout Skins -->

  <link rel="shortcut icon" href="vistas/recursos/assets/media/logos/logo0.png" />
</head>
<!-- end::Head -->

<!-- begin::Body -->

    <?php
        $Enlaces = new EnlacesControladores();
        $Enlaces -> EnlacesControlador();
    ?>

<!-- end::Body -->
<!--ENd:: Chat-->
  <!-- begin::Global Config(global config for global JS sciprts) -->
  <script>
    var KTAppOptions = {
      "colors": {
        "state": {
          "brand": "#591df1",
          "light": "#ffffff",
          "dark": "#282a3c",
          "primary": "#5867dd",
          "success": "#34bfa3",
          "info": "#36a3f7",
          "warning": "#ffb822",
          "danger": "#fd3995"
        },
        "base": {
          "label": ["#c5cbe3", "#a1a8c3", "#3d4465", "#3e4466"],
          "shape": ["#f0f3ff", "#d9dffa", "#afb4d4", "#646c9a"]
        }
      }
    };
  </script>
  <!-- end::Global Config -->

  <!--begin:: Global Mandatory Vendors -->
  <script src="vistas/recursos/assets/vendors/general/jquery/dist/jquery.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/popper.js/dist/umd/popper.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/bootstrap/dist/js/bootstrap.min.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/js-cookie/src/js.cookie.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/moment/min/moment.min.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/tooltip.js/dist/umd/tooltip.min.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/perfect-scrollbar/dist/perfect-scrollbar.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/sticky-js/dist/sticky.min.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/wnumb/wNumb.js" type="text/javascript"></script>
  <!--end:: Global Mandatory Vendors -->

  <!--begin:: Global Optional Vendors -->
  <script src="vistas/recursos/assets/vendors/general/jquery-form/dist/jquery.form.min.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/block-ui/jquery.blockUI.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/bootstrap-datepicker/dist/js/bootstrap-datepicker.min.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/custom/js/vendors/bootstrap-datepicker.init.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/bootstrap-datetime-picker/js/bootstrap-datetimepicker.min.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/bootstrap-timepicker/js/bootstrap-timepicker.min.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/custom/js/vendors/bootstrap-timepicker.init.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/bootstrap-daterangepicker/daterangepicker.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/bootstrap-touchspin/dist/jquery.bootstrap-touchspin.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/bootstrap-maxlength/src/bootstrap-maxlength.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/custom/vendors/bootstrap-multiselectsplitter/bootstrap-multiselectsplitter.min.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/bootstrap-select/dist/js/bootstrap-select.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/bootstrap-switch/dist/js/bootstrap-switch.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/custom/js/vendors/bootstrap-switch.init.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/select2/dist/js/select2.full.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/ion-rangeslider/js/ion.rangeSlider.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/typeahead.js/dist/typeahead.bundle.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/handlebars/dist/handlebars.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/inputmask/dist/jquery.inputmask.bundle.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/inputmask/dist/inputmask/inputmask.date.extensions.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/inputmask/dist/inputmask/inputmask.numeric.extensions.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/nouislider/distribute/nouislider.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/owl.carousel/dist/owl.carousel.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/autosize/dist/autosize.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/clipboard/dist/clipboard.min.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/dropzone/dist/dropzone.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/custom/js/vendors/dropzone.init.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/quill/dist/quill.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/@yaireo/tagify/dist/tagify.polyfills.min.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/@yaireo/tagify/dist/tagify.min.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/summernote/dist/summernote.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/markdown/lib/markdown.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/bootstrap-markdown/js/bootstrap-markdown.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/custom/js/vendors/bootstrap-markdown.init.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/bootstrap-notify/bootstrap-notify.min.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/custom/js/vendors/bootstrap-notify.init.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/jquery-validation/dist/jquery.validate.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/jquery-validation/dist/additional-methods.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/custom/js/vendors/jquery-validation.init.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/toastr/build/toastr.min.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/dual-listbox/dist/dual-listbox.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/raphael/raphael.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/morris.js/morris.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/chart.js/dist/Chart.bundle.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/custom/vendors/bootstrap-session-timeout/dist/bootstrap-session-timeout.min.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/custom/vendors/jquery-idletimer/idle-timer.min.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/waypoints/lib/jquery.waypoints.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/counterup/jquery.counterup.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/es6-promise-polyfill/promise.min.js" type="text/javascript"></script>
  <!-- Foto del voucher: cámara y recorte (input type="file" data-captura-foto) -->
  <script src="vistas/recursos/assets/vendors/general/cropperjs/cropper.min.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/js/scripts/captura-foto.js?v=<?php echo filemtime(__DIR__ . '/recursos/assets/js/scripts/captura-foto.js'); ?>" type="text/javascript"></script>
  <!-- N° de voucher en dos partes, largo - corto (input data-voucher-partes) -->
  <script src="vistas/recursos/assets/js/scripts/voucher-partes.js?v=<?php echo filemtime(__DIR__ . '/recursos/assets/js/scripts/voucher-partes.js'); ?>" type="text/javascript"></script>
  <script src="vistas/recursos/assets/js/scripts/select-texto-largo.js?v=<?php echo filemtime(__DIR__ . '/recursos/assets/js/scripts/select-texto-largo.js'); ?>" type="text/javascript"></script>
  <!-- Exportar listas a Excel (.xlsx) con JSZip de datatables.bundle.js: window.exportarExcel -->
  <script src="vistas/recursos/assets/js/scripts/exportar-excel.js?v=<?php echo filemtime(__DIR__ . '/recursos/assets/js/scripts/exportar-excel.js'); ?>" type="text/javascript"></script>
  <!-- Botones "Excel | PDF" junto a las tablas <table data-exportar="Título">; window.exportarPdf -->
  <script src="vistas/recursos/assets/js/scripts/exportar-tabla.js?v=<?php echo filemtime(__DIR__ . '/recursos/assets/js/scripts/exportar-tabla.js'); ?>" type="text/javascript"></script>
  <!-- Registrar la cuenta de un programa sin salir de Pre-Registro / cuotas / clínica: window.CuentaRapida
       (registrar cuentas es solo de ADM y SEC, igual que en Programas › Cuentas) -->
  <script>window.PUEDE_REGISTRAR_CUENTA = <?php echo in_array($_SESSION['Tipo'] ?? '', ['ADM', 'SEC'], true) ? 'true' : 'false'; ?>;</script>
  <script src="vistas/recursos/assets/js/scripts/cuenta-rapida.js?v=<?php echo filemtime(__DIR__ . '/recursos/assets/js/scripts/cuenta-rapida.js'); ?>" type="text/javascript"></script>
  <?php
  // No cargar SweetAlert2 en páginas que usan SweetAlert v1
  $action = isset($_GET['action']) ? $_GET['action'] : '';
  if ($action !== 'ordenpago' && $action !== 'orden-generada' && $action !== 'preregistro' && $action !== 'inscripcion' && $action !== 'docentes'):
  ?>
  <script src="vistas/recursos/assets/vendors/general/sweetalert2/dist/sweetalert2.min.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/custom/js/vendors/sweetalert2.init.js" type="text/javascript"></script>
  <?php endif; ?>
  <script src="vistas/recursos/assets/vendors/general/jquery.repeater/src/lib.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/jquery.repeater/src/jquery.input.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/jquery.repeater/src/repeater.js" type="text/javascript"></script>
  <script src="vistas/recursos/assets/vendors/general/dompurify/dist/purify.js" type="text/javascript"></script>
  <!--end:: Global Optional Vendors -->

  <!--begin::Global Theme Bundle(used by all pages) -->

  <script src="vistas/recursos/assets/js/demo9/scripts.bundle.js" type="text/javascript"></script>
  <!--end::Global Theme Bundle -->

  <!--begin::Page Vendors(used by this page) -->
  <script src="vistas/recursos/assets/vendors/custom/fullcalendar/fullcalendar.bundle.js" type="text/javascript"></script>
  <!--end::Page Vendors -->

  <!--begin::Page Scripts(used by this page) -->
  <!-- dashboard.js (demo de Keen) retirado: ninguna vista lo usa y mostraba
       un aviso falso "Loading ..." de 3 s que desbordaba la página en móviles. -->
  <!--end::Page Scripts -->
  
<!-- begin::Global Config(global config for global JS sciprts) -->
<script>
var KTAppOptions = {"colors":{"state":{"brand":"#591df1","light":"#ffffff","dark":"#282a3c","primary":"#5867dd","success":"#34bfa3","info":"#36a3f7","warning":"#ffb822","danger":"#fd3995"},"base":{"label":["#c5cbe3","#a1a8c3","#3d4465","#3e4466"],"shape":["#f0f3ff","#d9dffa","#afb4d4","#646c9a"]}}};
</script>
<!-- end::Global Config -->


<!--begin::Global Theme Bundle(used by all pages) -->

<script src="vistas/recursos/assets/js/demo9/scripts.bundle.js" type="text/javascript"></script>
<!--end::Global Theme Bundle -->


 <!--begin::Page Scripts(used by this page) -->
         <script src="vistas/recursos/assets/js/demo9/pages/login/login-general.js" type="text/javascript"></script>
     <!--end::Page Scripts -->

 <!--etables -->
      <script src="vistas/recursos/assets/vendors/custom/datatables/datatables.bundle.js" type="text/javascript"></script>                  
      <script src="vistas/recursos/assets/js/demo9/pages/crud/datatables/extensions/buttons.js" type="text/javascript"></script>
                        <!--end::Page Scripts -->
                        <script src="vistas/recursos/assets/js/demo9/pages/wizard/wizard-1.js" type="text/javascript"></script>
                        <script src="vistas/recursos/assets/js/scripts/app.js" type="text/javascript"></script>
                        <script src="vistas/recursos/assets/js/scripts/usuarios.js?v=<?php echo filemtime(__DIR__ . '/recursos/assets/js/scripts/usuarios.js'); ?>" type="text/javascript"></script>
                        <script src="vistas/recursos/assets/js/demo9/pages/crud/forms/widgets/bootstrap-datepicker.js" type="text/javascript"></script>
                        <script src="vistas/recursos/assets/js/demo9/pages/crud/forms/widgets/bootstrap-touchspin.js" type="text/javascript"></script>
                        <script src="vistas/recursos/assets/js/demo9/scripts.bundle.js" type="text/javascript"></script>
                        <?php if ($action !== 'ordenpago' && $action !== 'orden-generada' && $action !== 'preregistro' && $action !== 'inscripcion' && $action !== 'docentes'): ?>
                        <script src="vistas/recursos/assets/js/demo9/pages/components/extended/sweetalert2.js" type="text/javascript"></script>
                        <?php endif; ?>

                         <!--Scripts-paginaposgrado -->

                        <script src="vistas/recursos/assets/js/scripts/programas.js?v=<?php echo filemtime('vistas/recursos/assets/js/scripts/programas.js'); ?>" type="text/javascript"></script>
                       
                        
                        <!--/Scripts-paginaposgrado -->
                        
<script>
  $('.TablaNotaDetalle').on('click', 'button#btnKit', function(){
    let Codigo = $(this).attr('IdKit');
    window.location = 'index.php?action=notadetalle&CodRecepcion='+Codigo;
  });
</script>   


<script src="vistas/recursos/assets/vendors/general/select2/dist/js/select2.full.js" type="text/javascript"></script>
<script src="vistas/recursos/assets/js/demo9/pages/crud/forms/widgets/select2.js" type="text/javascript"></script>

</html>
<?php
ob_end_flush();
?>

      