/**
 * Script para Reporte de Notas
 * Maneja la visualización de módulos, generación de PDF y panel de auditoría
 */

$(document).ready(function() {
    // Select2 en Sede y Grado (Programa tiene el suyo, con el código en la lista)
    $('.select2-uniforme').select2({ width: '100%' });

    // Distribución de DataTables (Bootstrap 4) con la tabla dentro de una caja con
    // scroll propio (.rnt-scroll): los títulos quedan fijos al bajar, y el buscador
    // y la paginación quedan fuera de la caja, siempre a la vista.
    const DOM_TITULOS_FIJOS = "<'row'<'col-sm-12 col-md-6'l><'col-sm-12 col-md-6'f>>" +
        "<'row'<'col-sm-12'<'rnt-scroll'tr>>>" +
        "<'row'<'col-sm-12 col-md-5'i><'col-sm-12 col-md-7'p>>";

    // Inicializar DataTables
    const tablaProgramas = $('#tablaProgramas').DataTable({
        dom: DOM_TITULOS_FIJOS,
        language: {
            search: "Buscar:",
            lengthMenu: "Mostrar _MENU_ registros",
            info: "Mostrando _START_ a _END_ de _TOTAL_ registros",
            paginate: {
                first: "Primero",
                last: "Último",
                next: "Siguiente",
                previous: "Anterior"
            },
            emptyTable: "No hay programas disponibles",
            zeroRecords: "No se encontraron resultados"
        }
    });

    // Filtros con el formato de Matriculados: Sede, Grado académico y Programa.
    // Se filtra por los data-* de cada fila (programa por su ID: dos versiones con el
    // mismo nombre ya no se mezclan). Sede y Grado acotan la lista de programas.
    $.fn.dataTable.ext.search.push(function(settings, datos, indice) {
        if (settings.nTable.id !== 'tablaProgramas') return true;
        const fila = settings.aoData[indice].nTr;
        const sede = $('#filtroSedeReporte').val() || '';
        const grado = $('#filtroGradoReporte').val() || '';
        const programa = $('#filtroProgramaReporte').val() || '';
        if (sede && fila.getAttribute('data-sede') !== sede) return false;
        if (grado && fila.getAttribute('data-grado') !== grado) return false;
        if (programa && fila.getAttribute('data-programa-id') !== programa) return false;
        return true;
    });

    function aplicarFiltrosReporte() {
        tablaProgramas.draw();
    }

    // Programa: nombre · versión; el código va pequeño en la lista y también se busca por él
    $('#filtroProgramaReporte').select2({
        width: '100%',
        templateResult: function(opcion) {
            const codigo = opcion.element ? $(opcion.element).attr('data-codigo') : '';
            if (!codigo) return opcion.text;
            return $('<span>').text(opcion.text).append($('<small class="rnt-opcion-codigo">').text(codigo));
        },
        matcher: function(params, data) {
            const buscado = $.trim(params.term || '').toUpperCase();
            if (!buscado) return data;
            const $op = $(data.element || []);
            const texto = (data.text + ' ' + ($op.attr('data-codigo') || '') + ' ' + ($op.attr('data-sede') || '')).toUpperCase();
            return texto.indexOf(buscado) !== -1 ? data : null;
        }
    });

    // Sede y Grado: la lista de Programa muestra solo los de esa sede y ese grado
    const $opcionesPrograma = $('#filtroProgramaReporte option').clone();
    function programasDelFiltro() {
        const grado = $('#filtroGradoReporte').val() || '';
        const sede = $('#filtroSedeReporte').val() || '';
        const $sel = $('#filtroProgramaReporte');
        const elegido = $sel.val();
        $sel.empty().append($opcionesPrograma.filter(function() {
            return !this.value || ((!grado || $(this).attr('data-grado') === grado) &&
                                   (!sede || $(this).attr('data-sede') === sede));
        }).clone());
        $sel.val($sel.find('option[value="' + elegido + '"]').length ? elegido : '').trigger('change.select2');
    }

    $('#filtroSedeReporte, #filtroGradoReporte').on('change', function() {
        programasDelFiltro();
        aplicarFiltrosReporte();
    });
    $('#filtroProgramaReporte').on('change', aplicarFiltrosReporte);

    $('#btnLimpiarFiltroReporte').on('click', function() {
        $('#filtroSedeReporte, #filtroGradoReporte').val('').trigger('change.select2');
        programasDelFiltro();
        $('#filtroProgramaReporte').val('').trigger('change.select2');
        aplicarFiltrosReporte();
    });

    // Evento: Ver módulos del programa
    // Escapar texto de la BD para usarlo dentro de HTML o de un atributo data-*
    // (un nombre con comillas rompía el botón de imprimir)
    function escAttr(valor) {
        return $('<div>').text(valor == null ? '' : String(valor)).html().replace(/"/g, '&quot;');
    }

    // Último "Ver Módulos" pulsado: para recargar la lista tras resetear notas
    let $ultimoVerModulos = null;

    // 'AAAA-MM-DD' -> 'DD/MM/AAAA'
    function fechaCorta(ymd) {
        const p = String(ymd || '').substring(0, 10).split('-');
        return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : '';
    }

    // Celda "Fecha de aprobación": la que sale en el Historial Académico. Queda al
    // guardar las notas por primera vez (o la cambia el ADM con Editar); en módulos de
    // antes, es la fecha en que se registraron las notas (la última).
    function celdaFechaAprobacion(modulo, programaID, calificados) {
        if (calificados === 0) {
            return '<span class="text-muted">—</span>';
        }
        const editada = modulo.FechaAprobacionNotas || '';
        let html = editada
            ? '<strong>' + fechaCorta(editada) + '</strong>'
            : fechaCorta(modulo.FechaUltimaNota) + '<br><small class="text-muted">registro de notas</small>';
        // La aprobación no puede ser antes de que termine el módulo: se marca para corregirla
        const fechaFinal = String(modulo.FechaFinal || '').substring(0, 10);
        const vigente = String(editada || modulo.FechaUltimaNota || '').substring(0, 10);
        if (fechaFinal && vigente && vigente <= fechaFinal) {
            html += '<br><small class="text-danger" title="El módulo termina el ' + fechaCorta(fechaFinal) + '">' +
                    '<i class="fas fa-exclamation-triangle"></i> no es posterior al fin del módulo (' + fechaCorta(fechaFinal) + ')</small>';
        }
        if (window.esAdminReporteNotas) {
            html += '<br><button type="button" class="btn btn-outline-primary btn-sm mt-1 btnEditarFechaAprobacion" ' +
                    'data-modulo-id="' + modulo.Idmodulo + '" ' +
                    'data-programa-id="' + (modulo.ProgramaId || programaID) + '" ' +
                    'data-modulo-nombre="' + escAttr(modulo.nombremodulo) + '" ' +
                    'data-fecha-editada="' + escAttr(editada) + '" ' +
                    'data-fecha-registro="' + escAttr(modulo.FechaUltimaNota || '') + '" ' +
                    'data-fecha-final="' + escAttr(fechaFinal) + '" ' +
                    'title="Cambiar la fecha de aprobación (Historial Académico)">' +
                    '<i class="fas fa-calendar-alt"></i> Editar' +
                    '</button>';
        }
        return html;
    }

    $(document).on('click', '.btnVerModulos', function() {
        $ultimoVerModulos = $(this);
        const programaID = $(this).data('programa-id');
        const programaNombre = $(this).data('programa-nombre');

        $('#nombreProgramaModal').text(programaNombre);
        $('#loadingModulos').show();
        $('#contenedorModulos').html('');

        // Petición AJAX para obtener módulos
        $.ajax({
            url: 'ajax/reportenotas.ajax.php',
            type: 'POST',
            data: {
                action: 'obtenerModulos',
                programaID: programaID
            },
            dataType: 'json',
            success: function(response) {
                $('#loadingModulos').hide();

                if (response.status === 'success' && response.data.length > 0) {
                    let html = '<div class="table-responsive"><table class="table table-sm table-striped table-bordered rnt-tabla-modulos">';
                    html += '<thead class="thead-light">';
                    html += '<tr>';
                    html += '<th class="text-center" style="width: 5%;">Nº</th>';
                    html += '<th>Código</th>';
                    html += '<th>Módulo</th>';
                    html += '<th>Docente</th>';
                    html += '<th class="text-center">Inscritos</th>';
                    html += '<th class="text-center" title="Cursan el módulo: activos y abandonos que aún lo llevaron o tienen nota en él">Activos</th>';
                    html += '<th class="text-center">Calificados</th>';
                    html += '<th class="text-center" title="Ya habían abandonado el programa al llegar a este módulo">Abandonos</th>';
                    html += '<th class="text-center">Estado</th>';
                    html += '<th class="text-center" title="La que sale en Fecha de Aprob. del Historial Académico">Fecha de aprobación</th>';
                    html += '<th class="text-center">Acciones</th>';
                    html += '</tr>';
                    html += '</thead><tbody>';

                    let contador = 0;
                    response.data.forEach(function(modulo) {
                        contador++;
                        const inscritos = parseInt(modulo.TotalInscritos) || 0;
                        const calificados = parseInt(modulo.TotalCalificados) || 0;
                        // Activos / abandonos del módulo (misma regla que la planilla:
                        // MatriculaModelos::SqlCursaModulo). El avance de notas se mide
                        // contra los activos: un abandono no se califica.
                        const activos = parseInt(modulo.TotalActivos) || 0;
                        const abandonos = parseInt(modulo.TotalAbandonos) || 0;
                        const porcentaje = activos > 0 ? Math.min(100, Math.round((calificados / activos) * 100)) : 0;

                        let estadoBadge = '';
                        if (calificados === 0) {
                            estadoBadge = '<span class="badge badge-secondary rnt-estado">Sin calificar</span>';
                        } else if (calificados < activos) {
                            estadoBadge = '<span class="badge badge-warning rnt-estado">Parcial ' + porcentaje + '%</span>';
                        } else {
                            estadoBadge = '<span class="badge badge-success rnt-estado">Completo</span>';
                        }

                        html += '<tr>';
                        html += '<td class="text-center">' + contador + '</td>';
                        html += '<td><strong>' + escAttr(modulo.codigomodulo || 'N/A') + '</strong></td>';
                        html += '<td>' + escAttr(modulo.nombremodulo) + '</td>';
                        html += '<td>' + (modulo.NombreDocente ? escAttr(modulo.NombreDocente) : '<span class="text-muted">Sin docente</span>') + '</td>';
                        html += '<td class="text-center"><span class="badge badge-info">' + inscritos + '</span></td>';
                        html += '<td class="text-center"><span class="badge badge-success">' + activos + '</span></td>';
                        html += '<td class="text-center"><span class="badge badge-primary">' + calificados + '</span></td>';
                        html += '<td class="text-center">' + (abandonos > 0
                            ? '<span class="badge badge-danger">' + abandonos + '</span>'
                            : '<span class="text-muted">0</span>') + '</td>';
                        html += '<td class="text-center">' + estadoBadge + '</td>';
                        html += '<td class="text-center rnt-fecha-aprob">' + celdaFechaAprobacion(modulo, programaID, calificados) + '</td>';
                        html += '<td class="text-center">';

                        // Lista de asistencia del módulo (mismo PDF que en Módulos); sale aunque aún no haya notas
                        const btnAsistencia = '<a class="btn btn-outline-success btn-sm" target="_blank" rel="noopener" ' +
                                   'href="vistas/componentes/generar-lista-asistencia-pdf.php?moduloID=' + encodeURIComponent(modulo.Idmodulo) +
                                   '&programaID=' + encodeURIComponent(modulo.ProgramaId || programaID) + '" ' +
                                   'title="Lista de asistencia (PDF)">' +
                                   '<i class="fas fa-clipboard-list"></i> Asistencia' +
                                   '</a>' +
                                   // Planilla de calificaciones en blanco, en Word, para que el docente la llene a mano
                                   '<a class="btn btn-outline-primary btn-sm" ' +
                                   'href="vistas/componentes/generar-planilla-blanco-word.php?moduloID=' + encodeURIComponent(modulo.Idmodulo) +
                                   '&programaID=' + encodeURIComponent(modulo.ProgramaId || programaID) + '" ' +
                                   'title="Planilla de calificaciones en blanco (Word) para llenar a mano">' +
                                   '<i class="fas fa-file-word"></i> En blanco' +
                                   '</a>';

                        // Acciones en cuadrícula de 2 x 2 (Resetear, solo ADM, ocupa la fila de abajo)
                        if (calificados > 0) {
                            html += '<div class="rnt-acciones">';
                            html += btnAsistencia;
                            html += '<button type="button" class="btn btn-danger btn-sm btnGenerarPDF" ' +
                                   'data-modulo-id="' + modulo.Idmodulo + '" ' +
                                   'data-programa-id="' + (modulo.ProgramaId || programaID) + '" ' +
                                   'data-modulo-nombre="' + escAttr(modulo.nombremodulo) + '" ' +
                                   'data-modulo-codigo="' + escAttr((modulo.codigomodulo || '')) + '" ' +
                                   'data-programa-nombre="' + escAttr((modulo.NombrePrograma || programaNombre)) + '" ' +
                                   'data-docente-nombre="' + escAttr((modulo.NombreDocente || '')) + '" ' +
                                   'data-menciones-docente="' + escAttr((modulo.MencionesDocente || '')) + '" ' +
                                   'data-grado="' + escAttr((modulo.GradoAcademico || '')) + '" ' +
                                   'data-fecha-inicio="' + (modulo.FechaInicio || '') + '" ' +
                                   'data-fecha-final="' + (modulo.FechaFinal || '') + '" ' +
                                   // Fecha de aprobación vigente (la editada o, si no, la del registro de notas)
                                   'data-fecha-aprobacion="' + escAttr(String(modulo.FechaAprobacionNotas || modulo.FechaUltimaNota || '').substring(0, 10)) + '" ' +
                                   'data-sigla="' + escAttr((modulo.Sigla || '')) + '" ' +
                                   'title="Imprimir Planilla de Calificaciones">' +
                                   '<i class="fas fa-print"></i> Imprimir' +
                                   '</button>';
                            html += '<button type="button" class="btn btn-outline-secondary btn-sm btnPlanillasGeneradas" ' +
                                   'data-modulo-id="' + modulo.Idmodulo + '" ' +
                                   'data-programa-id="' + (modulo.ProgramaId || programaID) + '" ' +
                                   'data-modulo-nombre="' + escAttr(modulo.nombremodulo) + '" ' +
                                   'data-modulo-codigo="' + escAttr((modulo.codigomodulo || '')) + '" ' +
                                   'title="Volver a abrir e imprimir una planilla ya generada">' +
                                   '<i class="fas fa-folder-open"></i> Generadas' +
                                   '</button>';
                            html += '<button type="button" class="btn btn-info btn-sm btnVerAuditoria" ' +
                                   'data-modulo-id="' + modulo.Idmodulo + '" ' +
                                   'data-programa-id="' + (modulo.ProgramaId || programaID) + '" ' +
                                   'data-modulo-nombre="' + escAttr(modulo.nombremodulo) + '" ' +
                                   'title="Ver Panel de Auditoría">' +
                                   '<i class="fas fa-history"></i> Auditoría' +
                                   '</button>';
                            if (window.esAdminReporteNotas) {
                                html += '<button type="button" class="btn btn-outline-danger btn-sm btnResetearNotas" ' +
                                       'data-modulo-id="' + modulo.Idmodulo + '" ' +
                                       'data-programa-id="' + (modulo.ProgramaId || programaID) + '" ' +
                                       'data-modulo-nombre="' + escAttr(modulo.nombremodulo) + '" ' +
                                       'data-calificados="' + calificados + '" ' +
                                       'title="Borrar todas las notas del módulo para cargarlas de nuevo">' +
                                       '<i class="fas fa-undo-alt"></i> Resetear' +
                                       '</button>';
                            }
                            html += '</div>';
                        } else {
                            html += '<div class="rnt-acciones">';
                            html += btnAsistencia;
                            html += '<button type="button" class="btn btn-secondary btn-sm" disabled>' +
                                   '<i class="fas fa-ban"></i> Sin notas' +
                                   '</button>';
                            html += '</div>';
                        }

                        html += '</td>';
                        html += '</tr>';
                    });

                    html += '</tbody></table></div>';
                    $('#contenedorModulos').html(html);
                } else {
                    $('#contenedorModulos').html('<div class="rnt-vacio">' +
                        '<i class="fas fa-book"></i> Este programa no tiene módulos registrados.' +
                        '</div>');
                }
            },
            error: function() {
                $('#loadingModulos').hide();
                $('#contenedorModulos').html('<div class="alert alert-danger text-center">' +
                    '<i class="fas fa-times-circle"></i> Error al cargar los módulos.' +
                    '</div>');
            }
        });
    });

    // Evento: Generar PDF con selección de fecha. Usa el mismo generador
    // (vistas/componentes/generar-pdf-calificaciones-tcpdf.php, por GET) y la
    // misma secuencia de 3 fechas que "Registro de Calificaciones" y
    // "Reporte de Calificaciones" del docente.
    //
    // El formulario se muestra en un modal de SweetAlert2 EN ESTA MISMA
    // pantalla. Al confirmar, el PDF se abre en OTRA pestaña (para imprimir
    // sin perder Reporte de Notas). Como abrir una ventana después de la
    // Promesa del SweetAlert puede quedar bloqueado en algunos navegadores,
    // si window.open falla se muestra un enlace "Abrir planilla" (clic
    // directo del usuario, que nunca se bloquea).
    $(document).on('click', '.btnGenerarPDF', function() {
        const moduloID = $(this).data('modulo-id');
        const programaID = $(this).data('programa-id');
        const moduloNombre = $(this).data('modulo-nombre');
        const moduloCodigo = $(this).data('modulo-codigo');
        const programaNombre = $(this).data('programa-nombre');
        const docenteNombre = $(this).data('docente-nombre');
        const mencionesDocente = $(this).data('menciones-docente');
        const grado = $(this).data('grado');
        const fechaInicioDB = $(this).data('fecha-inicio');
        const fechaFinalDB = $(this).data('fecha-final');
        const sigla = $(this).data('sigla');

        // Nombre del docente con sus menciones/títulos académicos adelante
        // (ej. "Esp. Lic. JUAN PÉREZ"), igual que en el PDF de las otras
        // dos planillas.
        const docenteNombreParaPDF = mencionesDocente
            ? mencionesDocente + ' ' + docenteNombre
            : docenteNombre;

        // "Fecha de impresión" viene precargada con la fecha de aprobación ya
        // registrada del módulo (editable igual). Si no hay, la de hoy.
        const hoyISO = new Date().toLocaleDateString('sv-SE');
        const fechaImpresionSugerida = String($(this).data('fecha-aprobacion') || '') || hoyISO;

        // Este botón vive dentro del modal de Bootstrap "Módulos del
        // Programa" (ya abierto). Mientras ese modal sigue abierto, Bootstrap
        // atrapa el foco dentro de él y le pelea el foco al cuadro de
        // SweetAlert2 (que se agrega en el <body>), así que los clics y el
        // tipeo dentro del cuadro de fechas dejaban de registrarse ("no pasa
        // nada" al confirmar). Esto solo pasa en esta pantalla porque acá el
        // botón está DENTRO de un modal ya abierto (en las otras dos
        // pantallas no lo está). La solución: cerrar el modal de módulos y
        // ESPERAR a que termine de cerrarse del todo (su evento
        // "hidden.bs.modal", después de la animación de ~300ms y de que
        // Bootstrap limpie el backdrop) antes de mostrar el cuadro de
        // fechas; mostrarlo de inmediato hacía que los dos overlays se
        // pisaran mientras Bootstrap todavía estaba a mitad de la animación
        // de cierre. Si cancela, se vuelve a abrir el modal de módulos.
        const $modalModulos = $('#ModalModulosPrograma');

        $modalModulos.one('hidden.bs.modal', function mostrarDialogoFechas() {
            Swal.fire({
            // Mismo formato que el cuadro "Editar fecha de aprobación"
            title: '<i class="fas fa-print"></i> Fechas del módulo',
            html:
                '<div style="text-align:left">' +
                '<p style="margin-bottom:12px"><strong>' + escAttr(moduloNombre) + '</strong></p>' +
                '<label for="fechaInicioPDF" style="font-weight:600;display:block;margin-bottom:5px">Fecha de inicio:</label>' +
                '<input type="date" id="fechaInicioPDF" class="swal2-input" style="width:100%;margin:0 0 12px" value="' + escAttr(fechaInicioDB || '') + '">' +
                '<label for="fechaFinPDF" style="font-weight:600;display:block;margin-bottom:5px">Fecha de finalización:</label>' +
                '<input type="date" id="fechaFinPDF" class="swal2-input" style="width:100%;margin:0 0 12px" value="' + escAttr(fechaFinalDB || '') + '">' +
                '<label for="fechaImpresionPDF" style="font-weight:600;display:block;margin-bottom:5px">Fecha de impresión del documento:</label>' +
                '<input type="date" id="fechaImpresionPDF" class="swal2-input" style="width:100%;margin:0" value="' + escAttr(fechaImpresionSugerida) + '">' +
                '<small class="text-muted" style="display:block;margin-top:8px">La fecha de impresión sale en la firma ' +
                '<strong>"Oruro, ..."</strong> de la planilla; viene con la fecha de aprobación registrada.</small>' +
                '</div>',
            showCancelButton: true,
            confirmButtonText: '<i class="fas fa-print"></i> Generar PDF',
            cancelButtonText: 'Cancelar',
            focusConfirm: false,
            preConfirm: () => {
                const fechaInicio = document.getElementById('fechaInicioPDF').value;
                const fechaFin = document.getElementById('fechaFinPDF').value;
                const fechaImpresion = document.getElementById('fechaImpresionPDF').value;

                if (!fechaInicio || !fechaFin || !fechaImpresion) {
                    Swal.showValidationMessage('Por favor, complete las tres fechas');
                    return false;
                }
                if (fechaInicio > fechaFin) {
                    Swal.showValidationMessage('La fecha de inicio debe ser anterior o igual a la fecha de finalización');
                    return false;
                }
                return { fechaInicio, fechaFin, fechaImpresion };
            }
            }).then((result) => {
                if (!result.value) { // SweetAlert2 v8: no tiene isConfirmed (value trae las fechas)
                    // Canceló: volver a abrir el modal de módulos donde estaba.
                    $modalModulos.modal('show');
                    return;
                }

                const { fechaInicio, fechaFin, fechaImpresion } = result.value;

                const url = 'vistas/componentes/generar-pdf-calificaciones-tcpdf.php?' +
                    'moduloID=' + moduloID +
                    '&programaID=' + programaID +
                    '&moduloNombre=' + encodeURIComponent(moduloNombre) +
                    '&moduloCodigo=' + encodeURIComponent(moduloCodigo) +
                    '&programaNombre=' + encodeURIComponent(programaNombre) +
                    '&gradoAcademico=' + encodeURIComponent(grado || '') +
                    '&docenteNombre=' + encodeURIComponent(docenteNombreParaPDF || '') +
                    '&fechaInicio=' + encodeURIComponent(fechaInicio) +
                    '&fechaFin=' + encodeURIComponent(fechaFin) +
                    '&fechaGeneracion=' + encodeURIComponent(fechaImpresion) +
                    '&sigla=' + encodeURIComponent(sigla || '');

                // El PDF se abre en OTRA pestaña para imprimirlo sin salir
                // de Reporte de Notas. Si el navegador bloquea la ventana
                // (se abre después de la Promesa del cuadro), se ofrece un
                // enlace: un clic directo del usuario nunca se bloquea.
                const ventana = window.open(url, '_blank');
                if (ventana) {
                    $modalModulos.modal('show');
                    return;
                }
                Swal.fire({
                    type: 'info',
                    title: 'Planilla lista',
                    html: '<a href="' + escAttr(url) + '" target="_blank" rel="noopener" id="lnkAbrirPlanillaPDF" ' +
                          'class="btn btn-primary"><i class="fas fa-file-pdf"></i> Abrir planilla para imprimir</a>',
                    showConfirmButton: false,
                    showCloseButton: true,
                    onOpen: function() {
                        $('#lnkAbrirPlanillaPDF').on('click', function() { Swal.close(); });
                    }
                }).then(function() {
                    $modalModulos.modal('show');
                });
            });
        });

        $modalModulos.modal('hide');
    });

    // Evento: Planillas ya generadas del módulo. Lista las copias guardadas en
    // pdfs_generados/ (la más reciente primero) y cada una se abre tal como
    // salió, en otra pestaña, para volver a imprimirla. Igual que al imprimir,
    // se cierra primero el modal de módulos y al terminar se vuelve a él.
    $(document).on('click', '.btnPlanillasGeneradas', function() {
        const $btn = $(this);
        const $modalModulos = $('#ModalModulosPrograma');

        $modalModulos.one('hidden.bs.modal', function() {
            // Ventana compartida con "Reporte de calificaciones" del docente
            // (vistas/recursos/assets/js/scripts/planillas-generadas.js)
            mostrarPlanillasGeneradas({
                url: 'ajax/reportenotas.ajax.php',
                moduloNombre: $btn.data('modulo-nombre'),
                datos: {
                    action: 'listarPlanillasGuardadas',
                    moduloID: $btn.data('modulo-id'),
                    programaID: $btn.data('programa-id'),
                    moduloCodigo: $btn.data('modulo-codigo')
                }
            }).then(function() {
                $modalModulos.modal('show');
            });
        });

        $modalModulos.modal('hide');
    });

    // Evento: Editar la fecha de aprobación de las notas del módulo (la que sale en
    // "Fecha de Aprob." del Historial Académico de todos sus estudiantes). Solo ADM.
    // Igual que al imprimir, se cierra primero el modal de módulos para que
    // Bootstrap no le robe el foco al cuadro de la fecha.
    $(document).on('click', '.btnEditarFechaAprobacion', function() {
        const $btn = $(this);
        const moduloID = $btn.data('modulo-id');
        const programaID = $btn.data('programa-id');
        const moduloNombre = $btn.data('modulo-nombre');
        const fechaEditada = String($btn.data('fecha-editada') || '');
        const fechaRegistro = String($btn.data('fecha-registro') || '');
        const fechaFinal = String($btn.data('fecha-final') || '');
        // Valor sugerido: el actual (si no es posterior al fin del módulo, vacío para elegir)
        let fechaSugerida = fechaEditada || fechaRegistro;
        if (fechaFinal && fechaSugerida && fechaSugerida <= fechaFinal) fechaSugerida = '';
        // Primer día permitido: el siguiente al fin del módulo
        let minimo = '';
        if (fechaFinal) {
            const d = new Date(fechaFinal + 'T00:00:00');
            d.setDate(d.getDate() + 1);
            minimo = d.toLocaleDateString('sv-SE');
        }
        const hoyISO = new Date().toLocaleDateString('sv-SE');
        const $modalModulos = $('#ModalModulosPrograma');

        $modalModulos.one('hidden.bs.modal', function() {
            Swal.fire({
                title: '<i class="fas fa-calendar-alt"></i> Fecha de aprobación',
                html:
                    '<div style="text-align:left">' +
                    '<p style="margin-bottom:12px"><strong>' + escAttr(moduloNombre) + '</strong></p>' +
                    '<label for="fechaAprobacionNotas" style="font-weight:600;display:block;margin-bottom:5px">' +
                    'Fecha en que se aprobaron las calificaciones:</label>' +
                    '<input type="date" id="fechaAprobacionNotas" class="swal2-input" style="width:100%;margin:0" ' +
                    (minimo ? 'min="' + escAttr(minimo) + '" ' : '') +
                    'max="' + hoyISO + '" value="' + escAttr(fechaSugerida) + '">' +
                    '<small class="text-muted" style="display:block;margin-top:8px">Sale en <strong>Fecha de Aprob.</strong> del ' +
                    'Historial Académico de todos los estudiantes del módulo.' +
                    (fechaFinal ? ' El módulo termina el <strong>' + fechaCorta(fechaFinal) + '</strong>: la aprobación debe ser posterior.' : '') +
                    ' No puede ser domingo, feriado ni posterior a hoy.' +
                    (fechaRegistro ? ' Las notas se registraron el ' + fechaCorta(fechaRegistro) + '.' : '') + '</small>' +
                    (fechaEditada
                        ? '<label style="display:flex;align-items:center;gap:6px;margin-top:12px;font-weight:normal">' +
                          '<input type="checkbox" id="volverFechaRegistro"> Volver a la fecha en que se registró cada nota</label>'
                        : '') +
                    '</div>',
                showCancelButton: true,
                confirmButtonText: '<i class="fas fa-save"></i> Guardar',
                cancelButtonText: 'Cancelar',
                focusConfirm: false,
                showLoaderOnConfirm: true,
                preConfirm: function() {
                    const volver = $('#volverFechaRegistro').is(':checked');
                    const fecha = volver ? '' : $('#fechaAprobacionNotas').val();
                    if (!volver && !fecha) {
                        Swal.showValidationMessage('Elija una fecha');
                        return false;
                    }
                    if (fecha && fecha > hoyISO) {
                        Swal.showValidationMessage('La fecha no puede ser posterior a hoy');
                        return false;
                    }
                    if (fecha && fechaFinal && fecha <= fechaFinal) {
                        Swal.showValidationMessage('La fecha debe ser posterior a la fecha final del módulo (' + fechaCorta(fechaFinal) + ')');
                        return false;
                    }
                    return $.ajax({
                        url: 'ajax/reportenotas.ajax.php',
                        type: 'POST',
                        dataType: 'json',
                        data: { action: 'guardarFechaAprobacion', moduloID: moduloID, programaID: programaID, fecha: fecha }
                    }).then(function(resp) {
                        if (!resp || resp.status !== 'success') {
                            Swal.showValidationMessage((resp && resp.message) || 'No se pudo guardar la fecha');
                            return false;
                        }
                        return resp;
                    }, function() {
                        Swal.showValidationMessage('No se pudo guardar la fecha');
                        return false;
                    });
                },
                allowOutsideClick: function() { return !Swal.isLoading(); }
            }).then(function(result) {
                if (result.value) {
                    Swal.fire({ type: 'success', title: 'Listo', text: result.value.message, timer: 1800, showConfirmButton: false });
                }
                // Volver al modal de módulos con la lista recargada
                if ($ultimoVerModulos) {
                    $ultimoVerModulos.trigger('click');
                } else {
                    $modalModulos.modal('show');
                }
            });
        });

        $modalModulos.modal('hide');
    });

    // Evento: Resetear (borrar) las notas de un módulo para cargarlas de nuevo.
    // Solo ADM. Igual que al imprimir, se cierra primero el modal de módulos
    // para que Bootstrap no le robe el foco al cuadro del motivo.
    $(document).on('click', '.btnResetearNotas', function() {
        const moduloID = $(this).data('modulo-id');
        const programaID = $(this).data('programa-id');
        const moduloNombre = $(this).data('modulo-nombre');
        const calificados = $(this).data('calificados');
        const $modalModulos = $('#ModalModulosPrograma');

        $modalModulos.one('hidden.bs.modal', function() {
            Swal.fire({
                type: 'warning',
                title: 'Resetear calificaciones',
                html: 'Se borrarán las <strong>' + calificados + ' nota(s)</strong> del módulo<br><strong>' + escAttr(moduloNombre) + '</strong>' +
                      '<br><small class="text-muted">El docente podrá cargarlas de nuevo. Queda una copia con el motivo.</small>',
                input: 'textarea',
                inputPlaceholder: 'Motivo del reseteo (obligatorio)',
                inputValidator: function(valor) {
                    if (!valor || valor.trim().length < 5) return 'Indique el motivo del reseteo';
                },
                showCancelButton: true,
                confirmButtonText: 'Sí, borrar notas',
                cancelButtonText: 'Cancelar',
                confirmButtonColor: '#d33',
                showLoaderOnConfirm: true,
                preConfirm: function(motivo) {
                    return $.ajax({
                        url: 'ajax/reportenotas.ajax.php',
                        type: 'POST',
                        dataType: 'json',
                        data: { action: 'resetearCalificaciones', moduloID: moduloID, programaID: programaID, motivo: motivo.trim() }
                    }).then(function(resp) {
                        if (!resp || resp.status !== 'success') {
                            Swal.showValidationMessage((resp && resp.message) || 'No se pudieron resetear las calificaciones');
                            return false;
                        }
                        return resp;
                    }, function() {
                        Swal.showValidationMessage('No se pudieron resetear las calificaciones');
                        return false;
                    });
                },
                allowOutsideClick: function() { return !Swal.isLoading(); }
            }).then(function(result) {
                if (result.value) {
                    Swal.fire({ type: 'success', title: 'Listo', text: result.value.message, timer: 1800, showConfirmButton: false });
                }
                // Volver al modal de módulos con la lista recargada
                if ($ultimoVerModulos) {
                    $ultimoVerModulos.trigger('click');
                } else {
                    $modalModulos.modal('show');
                }
            });
        });

        $modalModulos.modal('hide');
    });

    // Evento: Ver Panel de Auditoría
    $(document).on('click', '.btnVerAuditoria', function() {
        const moduloID = $(this).data('modulo-id');
        const programaID = $(this).data('programa-id');
        const moduloNombre = $(this).data('modulo-nombre');

        $('#nombreModuloAuditoria').text(moduloNombre);
        $('#loadingAuditoria').show();
        $('#resumenAuditoria').html('');
        $('#contenedorAuditoria').html('');

        // Mostrar el modal
        $('#ModalAuditoria').modal('show');

        // Petición AJAX para obtener auditoría
        $.ajax({
            url: 'ajax/reportenotas.ajax.php',
            type: 'POST',
            data: {
                action: 'obtenerAuditoria',
                moduloID: moduloID,
                programaID: programaID
            },
            dataType: 'json',
            success: function(response) {
                $('#loadingAuditoria').hide();

                if (response.status === 'success') {
                    // Mostrar resumen
                    if (response.resumen) {
                        const r = response.resumen;
                        const modificadas = parseInt(r.TotalModificadas) || 0;
                        let resumenHTML = '<div class="rnt-resumen">' +
                            '<div class="rnt-resumen-item"><span>Calificaciones</span><strong>' + (parseInt(r.TotalCalificaciones) || 0) + '</strong></div>' +
                            '<div class="rnt-resumen-item' + (modificadas > 0 ? ' is-alerta' : '') + '"><span>Modificadas</span><strong>' + modificadas + '</strong></div>' +
                            '<div class="rnt-resumen-item"><span>Primer registro</span><strong class="is-texto">' + escAttr(r.PrimeraFechaRegistro || 'N/A') + '</strong></div>' +
                            '<div class="rnt-resumen-item"><span>Última modificación</span><strong class="is-texto">' + escAttr(r.UltimaModificacion || 'N/A') + '</strong></div>' +
                        '</div>';
                        $('#resumenAuditoria').html(resumenHTML);
                    }

                    // Mostrar tabla de auditoría
                    if (response.data && response.data.length > 0) {
                        let html = '<div class="table-responsive"><table class="table table-striped table-bordered table-hover" id="tablaAuditoria">';
                        html += '<thead>';
                        html += '<tr>';
                        html += '<th class="text-center" style="width: 5%;">Nº</th>';
                        html += '<th>Estudiante</th>';
                        html += '<th class="text-center">Nota</th>';
                        html += '<th>Registrado Por</th>';
                        html += '<th class="text-center">Fecha Registro</th>';
                        html += '<th>Modificado Por</th>';
                        html += '<th class="text-center">Fecha Modificación</th>';
                        html += '<th class="text-center">Estado</th>';
                        html += '</tr>';
                        html += '</thead><tbody>';

                        let contador = 0;
                        response.data.forEach(function(item) {
                            contador++;

                            let badgeModificado = item.FueModificado === 'SÍ'
                                ? '<span class="badge badge-warning">MODIFICADO</span>'
                                : '<span class="badge badge-success">ORIGINAL</span>';

                            html += '<tr>';
                            html += '<td class="text-center">' + contador + '</td>';
                            html += '<td>' + escAttr(item.NombreEstudiante) + '</td>';
                            html += '<td class="text-center"><strong>' + escAttr(item.Nota || 'N/A') + '</strong></td>';
                            html += '<td>' + (item.UsuarioRegistro ? escAttr(item.UsuarioRegistro) : '<span class="text-muted">No registrado</span>');
                            if (item.TipoUsuarioRegistro) {
                                html += ' <span class="badge badge-secondary badge-sm">' + item.TipoUsuarioRegistro + '</span>';
                            }
                            html += '</td>';
                            html += '<td class="text-center">' + (item.FechaRegistro || 'N/A') + '</td>';
                            html += '<td>' + (item.UsuarioModificacion ? escAttr(item.UsuarioModificacion) : '<span class="text-muted">No modificado</span>');
                            if (item.TipoUsuarioModificacion) {
                                html += ' <span class="badge badge-secondary badge-sm">' + item.TipoUsuarioModificacion + '</span>';
                            }
                            html += '</td>';
                            html += '<td class="text-center">' + (item.FechaModificacion || '<span class="text-muted">-</span>') + '</td>';
                            html += '<td class="text-center">' + badgeModificado + '</td>';
                            html += '</tr>';
                        });

                        html += '</tbody></table></div>';
                        $('#contenedorAuditoria').html(html);

                        // Inicializar DataTable
                        $('#tablaAuditoria').DataTable({
                            dom: DOM_TITULOS_FIJOS, // títulos fijos al bajar
                            language: {
                                search: "Buscar:",
                                lengthMenu: "Mostrar _MENU_ registros",
                                info: "Mostrando _START_ a _END_ de _TOTAL_ registros",
                                paginate: {
                                    first: "Primero",
                                    last: "Último",
                                    next: "Siguiente",
                                    previous: "Anterior"
                                },
                                emptyTable: "No hay datos de auditoría",
                                zeroRecords: "No se encontraron resultados"
                            },
                            order: [[6, 'desc']], // Ordenar por fecha de modificación descendente
                            pageLength: 10
                        });
                    } else {
                        $('#contenedorAuditoria').html('<div class="rnt-vacio">' +
                            '<i class="fas fa-history"></i> No hay datos de auditoría para este módulo.' +
                            '</div>');
                    }
                } else {
                    $('#contenedorAuditoria').html('<div class="alert alert-danger text-center">' +
                        '<i class="fas fa-times-circle"></i> ' + (response.message || 'Error al cargar la auditoría') +
                        '</div>');
                }
            },
            error: function() {
                $('#loadingAuditoria').hide();
                $('#contenedorAuditoria').html('<div class="alert alert-danger text-center">' +
                    '<i class="fas fa-times-circle"></i> Error al cargar la auditoría.' +
                    '</div>');
            }
        });
    });

    // Actualizar fecha
    function actualizarFecha() {
        const opciones = { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' };
        const fecha = new Date().toLocaleDateString('es-ES', opciones);
        $('#lafecha').text(fecha.charAt(0).toUpperCase() + fecha.slice(1));
    }
    actualizarFecha();
    setInterval(actualizarFecha, 60000);
});
