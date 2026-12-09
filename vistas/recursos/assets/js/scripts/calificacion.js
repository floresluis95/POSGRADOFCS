/**
 * Sistema de Registro de Calificaciones - Flujo por pasos
 * 1. Seleccionar docente
 * 2. Mostrar asignaciones del docente
 * 3. Seleccionar módulo e ingresar calificaciones
 */

// Variables globales
let docenteSeleccionado = null;
let asignacionSeleccionada = null;
let estudiantesActuales = [];
let modulosCerrados = [];
// Módulo elegido en el filtro "Módulo" del paso 1: se resalta en el paso 2
let moduloFiltroID = '';
let moduloObjetivo = ''; // módulo a dejar elegido cuando terminen de cargar los del programa
let abrirModuloAlCargar = false; // camino A: avisar si el módulo elegido está cerrado una sola vez (no al recargar tras guardar)

// Formatear una fecha "YYYY-MM-DD" (tal como viene de la BD) a "DD/MM/AAAA"
function formatearFechaDDMMAAAA(fecha) {
    if (!fecha) return 'No registrada';
    const partes = fecha.split('-');
    if (partes.length !== 3) return fecha;
    return partes[2] + '/' + partes[1] + '/' + partes[0];
}

// Nombre del docente con sus menciones/títulos académicos adelante (ej. "Esp.
// Lic. JUAN PÉREZ"), igual que se muestra en el listado de Docentes. Se usa
// solo para lo que se imprime (PDF), no para el "Docente:" que se ve en pantalla.
function nombreDocenteParaImprimir() {
    if (!docenteSeleccionado) return '';
    return docenteSeleccionado.menciones
        ? docenteSeleccionado.menciones + ' ' + docenteSeleccionado.nombre
        : docenteSeleccionado.nombre;
}

$(document).ready(function() {
    // Inicializar Select2 (mismo tamaño/estilo para Sede, Programa y Docente)
    $('.select2-uniforme').select2({
        width: '100%'
    });

    // Paso 1, dos caminos independientes (2026-12-05):
    //  A) Programa → Módulo: al elegir el módulo se abre directamente la carga de notas.
    //  B) Docente: muestra todos sus módulos.
    cargarProgramasFiltroDocente('', false);

    $('#filtro-programa-docente').on('change', function() {
        cargarModulosFiltroDocente($(this).val());
    });

    $('#filtro-modulo-docente').on('change', function() {
        moduloFiltroID = $(this).val() || '';
        if (moduloFiltroID) irAModulo(moduloFiltroID, $('#filtro-programa-docente').val());
    });

    // Event Listeners
    $('#select-docente').on('change', function() {
        moduloFiltroID = ''; // camino B: sin módulo elegido de antemano
        seleccionarDocente.call(this);
    });
    $('#btn-cambiar-docente').on('click', volverPaso1);
    $('#btn-volver-asignaciones').on('click', volverPaso2);
    $('#btn-guardar-notas').on('click', guardarCalificaciones);

    // Las notas son enteras: no se deja escribir punto, coma ni exponente
    $(document).on('keydown', '.input-nota', function(e) {
        if (['.', ',', 'e', 'E', '+', '-'].indexOf(e.key) !== -1) e.preventDefault();
    });

    // Usar delegación de eventos para el botón de lista de asistencia
    $(document).on('click', '#btn-generar-lista-asistencia', generarListaAsistencia);

    // Planilla del módulo actualmente seleccionado (Paso 3): la misma ventana que el
    // botón "Planilla" de la tabla (generadas + imprimir con otra fecha)
    $(document).on('click', '#btn-imprimir-calificaciones', function() {
        if (!asignacionSeleccionada) return;
        abrirPlanillas(asignacionSeleccionada);
    });

    console.log('Event listeners registrados correctamente');
});

/**
 * ================================================================
 * PASO 1: SELECCIÓN DE DOCENTE
 * ================================================================
 */

function seleccionarDocente() {
    const docenteID = $(this).val();

    if (!docenteID) {
        return;
    }

    // Obtener datos del option seleccionado
    const option = $(this).find('option:selected');
    const nombreDocente = option.data('nombre');
    const ciDocente = option.data('ci');
    const especialidadDocente = option.data('especialidad');
    const mencionesDocente = option.data('menciones');

    docenteSeleccionado = {
        id: docenteID,
        nombre: nombreDocente,
        ci: ciDocente,
        especialidad: especialidadDocente,
        menciones: mencionesDocente
    };

    // Cargar asignaciones del docente
    cargarAsignacionesDocente(docenteID);
}

// Escapar texto para insertarlo de forma segura en HTML armado por
// concatenación de strings (nombre/CI/especialidad del docente, etc.).
function escaparHtml(valor) {
    const div = document.createElement('div');
    div.textContent = valor === null || valor === undefined ? '' : String(valor);
    // innerHTML no escapa comillas: hacen falta para usarlo dentro de atributos (data-...)
    return div.innerHTML.replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}

/**
 * Filtro previo a la selección de docente: Sede, Programa y Código de
 * Programa acotan el SELECT de Docente a solo aquellos con módulos asignados
 * que coincidan (el Programa se acota a la Sede elegida y el Código, al
 * Programa elegido).
 */
function cargarSedesFiltroDocente() {
    $.ajax({
        url: 'ajax/calificacion.ajax.php',
        method: 'POST',
        data: { accion: 'listarSedesAsignaciones' },
        dataType: 'json',
        success: function(response) {
            if (response.status !== 'success') return;

            const $sede = $('#filtro-sede-docente');
            let opciones = '<option value="">Todas las sedes</option>';
            response.data.forEach(function(fila) {
                opciones += '<option value="' + escaparHtml(fila.Sede) + '">' + escaparHtml(fila.Sede) + '</option>';
            });
            $sede.html(opciones);
        }
    });
}

// Programas (con su código) devueltos para la sede actual; de aquí se arman
// las opciones del filtro de Código sin volver a consultar al servidor.
let programasFiltroDocente = [];

function cargarProgramasFiltroDocente(sede, actualizarDocentes) {
    $.ajax({
        url: 'ajax/calificacion.ajax.php',
        method: 'POST',
        data: { accion: 'listarProgramasAsignaciones', sede: sede || '' },
        dataType: 'json',
        success: function(response) {
            const $programa = $('#filtro-programa-docente');
            let opciones = '<option value="">Seleccione un programa...</option>';

            programasFiltroDocente = response.status === 'success' ? response.data : [];
            programasFiltroDocente.forEach(function(p) {
                opciones += '<option value="' + p.ProgramaID + '">' +
                    escaparHtml(etiquetaPrograma(p, programasFiltroDocente)) + '</option>';
            });

            $programa.html(opciones).val('');
            actualizarCodigosFiltroDocente();
            cargarModulosFiltroDocente('');

            if (actualizarDocentes) {
                cargarDocentesFiltrados(sede, '', '');
            }
        }
    });
}

// El filtro de Código depende del Programa elegido: muestra solo el código
// de ese programa, o los de todos los programas de la sede si no hay uno.
function actualizarCodigosFiltroDocente() {
    const programaID = $('#filtro-programa-docente').val();

    const codigos = [...new Set(
        programasFiltroDocente
            .filter(p => !programaID || String(p.ProgramaID) === String(programaID))
            .map(p => p.CodigoPrograma)
            .filter(Boolean)
    )].sort();

    $('#filtro-codigo-docente')
        .html('<option value="">Todos los códigos</option>' +
            codigos.map(c => '<option value="' + escaparHtml(c) + '">' + escaparHtml(c) + '</option>').join(''))
        .val('')
        .trigger('change.select2');
}

// Módulos (con docente asignado) del programa elegido. Sin programa el
// filtro queda deshabilitado.
function cargarModulosFiltroDocente(programaID) {
    const $modulo = $('#filtro-modulo-docente');
    moduloFiltroID = '';

    if (!programaID) {
        $modulo.html('<option value="">Primero elija un programa</option>')
            .prop('disabled', true).val('').trigger('change.select2');
        return;
    }

    $modulo.html('<option value="">Cargando módulos...</option>').prop('disabled', true).trigger('change.select2');

    $.ajax({
        url: 'ajax/calificacion.ajax.php',
        method: 'POST',
        data: { accion: 'listarModulosAsignaciones', programaID: programaID },
        dataType: 'json',
        success: function(response) {
            // Si mientras tanto cambiaron de programa, esta respuesta ya no sirve
            if (String($('#filtro-programa-docente').val()) !== String(programaID)) return;

            const modulos = response.status === 'success' ? response.data : [];
            let opciones = '<option value="">' +
                (modulos.length ? 'Seleccione un módulo...' : 'Este programa no tiene módulos con docente') + '</option>';
            modulos.forEach(function(m) {
                const cerrado = m.EstadoModulo === 'VALIDADO' || m.EstadoModulo === 'CERRADO';
                opciones += '<option value="' + m.Idmodulo + '">' +
                    escaparHtml(m.codigomodulo) + ' - ' + escaparHtml(m.nombremodulo) +
                    (cerrado ? ' (cerrado)' : '') + '</option>';
            });
            $modulo.html(opciones).prop('disabled', modulos.length === 0).val('').trigger('change.select2');
            if (moduloObjetivo && $modulo.find('option[value="' + moduloObjetivo + '"]').length) {
                $modulo.val(String(moduloObjetivo)).trigger('change.select2');
            }
            moduloObjetivo = '';
        },
        error: function() {
            $modulo.html('<option value="">No se pudieron cargar los módulos</option>').trigger('change.select2');
        }
    });
}

function cargarDocentesFiltrados(sede, programaID, codigoPrograma, moduloID) {
    $.ajax({
        url: 'ajax/calificacion.ajax.php',
        method: 'POST',
        data: {
            accion: 'listarDocentesFiltrados',
            sede: sede || '',
            programaID: programaID || '',
            codigoPrograma: codigoPrograma || '',
            moduloID: moduloID || ''
        },
        dataType: 'json',
        success: function(response) {
            const $docente = $('#select-docente');
            const hayDocentes = response.status === 'success' && response.data.length > 0;
            let opciones = '<option value="">' +
                (hayDocentes ? '-- Seleccione un docente --' : 'Ningún docente tiene asignaciones con este filtro') +
                '</option>';

            if (hayDocentes) {
                response.data.forEach(function(d) {
                    opciones += '<option value="' + d.DocenteID + '"' +
                        ' data-nombre="' + escaparHtml(d.NombreCompleto) + '"' +
                        ' data-ci="' + escaparHtml(d.CI) + '"' +
                        ' data-especialidad="' + escaparHtml(d.Especialidad) + '"' +
                        ' data-menciones="' + escaparHtml(d.Menciones) + '">' +
                        escaparHtml(d.NombreCompleto) + ' - ' + escaparHtml(d.CI) +
                        '</option>';
                });
            }

            // Con un módulo elegido hay un único docente: se selecciona solo
            // y pasa directo a sus módulos (con el elegido resaltado)
            const unicoDocente = moduloID && hayDocentes && response.data.length === 1
                ? String(response.data[0].DocenteID) : '';

            $docente.html(opciones).prop('disabled', !hayDocentes).val(unicoDocente).trigger('change');
        }
    });
}

/**
 * Camino A del paso 1: con el módulo elegido se busca su docente y se muestra su tabla
 * de módulos con la fila de moduloFiltroID resaltada (las notas, con su botón Evaluar).
 */
function irAModulo(moduloID, programaID) {
    moduloFiltroID = String(moduloID || '');
    if (!moduloFiltroID) return;

    $.ajax({
        url: 'ajax/calificacion.ajax.php',
        method: 'POST',
        dataType: 'json',
        data: { accion: 'listarDocentesFiltrados', sede: '', programaID: programaID || '', codigoPrograma: '', moduloID: moduloFiltroID },
        success: function(response) {
            const d = response.status === 'success' && response.data.length ? response.data[0] : null;
            if (!d) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Módulo sin docente',
                    text: 'Este módulo no tiene un docente asignado. Asígnelo en Módulos para poder registrar las notas.',
                    confirmButtonColor: '#1e3c72'
                });
                return;
            }
            docenteSeleccionado = {
                id: String(d.DocenteID),
                nombre: d.NombreCompleto,
                ci: d.CI,
                especialidad: d.Especialidad,
                menciones: d.Menciones
            };
            abrirModuloAlCargar = true;
            cargarAsignacionesDocente(d.DocenteID);
        },
        error: function() {
            Swal.fire({ icon: 'error', title: 'Error', text: 'No se pudo abrir el módulo' });
        }
    });
}

// "Calificar" desde la lista de Calificaciones pendientes (calificacion-pendientes.js):
// deja elegidos el programa y el módulo en el paso 1 y abre la carga de notas.
window.rnIrACalificar = function(programaID, moduloID) {
    const $programa = $('#filtro-programa-docente');
    if (String($programa.val()) !== String(programaID) && $programa.find('option[value="' + programaID + '"]').length) {
        moduloObjetivo = String(moduloID);
        $programa.val(String(programaID)).trigger('change.select2');
        cargarModulosFiltroDocente(programaID);
    } else {
        $('#filtro-modulo-docente').val(String(moduloID)).trigger('change.select2');
    }
    irAModulo(moduloID, programaID);
    $('html, body').animate({ scrollTop: $('.rn-pasos').offset().top - 90 }, 250);
};

/**
 * ================================================================
 * PASO 2: ASIGNACIONES DEL DOCENTE
 * ================================================================
 */

function cargarAsignacionesDocente(docenteID) {
    console.log('=== CARGAR ASIGNACIONES ===');
    console.log('DocenteID:', docenteID);

    $.ajax({
        url: 'ajax/calificacion.ajax.php',
        method: 'POST',
        data: {
            accion: 'obtenerAsignaciones',
            docenteID: docenteID
        },
        dataType: 'json',
        beforeSend: function() {
            console.log('Enviando petición AJAX...');
            Swal.fire({
                title: 'Cargando asignaciones...',
                text: 'Por favor espere',
                allowOutsideClick: false,
                didOpen: function() {
                    Swal.showLoading();
                }
            });
        },
        success: function(response) {
            console.log('Respuesta recibida:', response);
            console.log('Status:', response.status);
            console.log('Data:', response.data);
            console.log('Data length:', response.data ? response.data.length : 0);

            Swal.close();

            if (response.status === 'success' && response.data && response.data.length > 0) {
                console.log('Mostrando asignaciones...');
                mostrarAsignaciones(response.data);
            } else {
                console.log('No hay asignaciones');
                Swal.fire({
                    icon: 'info',
                    title: 'Sin módulos asignados',
                    text: 'Este docente aún no tiene módulos asignados. Solicite al administrador que le asigne un módulo desde "Asignación de Docentes".',
                    confirmButtonText: 'Entendido'
                });
                volverPaso1();
            }
        },
        error: function(xhr, status, error) {
            console.log('ERROR en AJAX');
            console.log('XHR:', xhr);
            console.log('Status:', status);
            console.log('Error:', error);
            console.log('Response Text:', xhr.responseText);

            Swal.close();
            Swal.fire({
                icon: 'error',
                title: 'Error',
                text: 'No se pudieron cargar las asignaciones del docente. Intente nuevamente.',
                confirmButtonText: 'Cerrar'
            });
        }
    });
}

function mostrarAsignaciones(asignaciones) {
    // Separar módulos abiertos y cerrados
    const modulosAbiertos = [];
    modulosCerrados = []; // Reset global variable

    asignaciones.forEach(function(asig) {
        // Considerar cerrado si EstadoModulo es 'VALIDADO' o 'CERRADO'
        if (asig.EstadoModulo === 'VALIDADO' || asig.EstadoModulo === 'CERRADO') {
            modulosCerrados.push(asig);
        } else {
            modulosAbiertos.push(asig);
        }
    });

    // Ocultar paso 1 y mostrar paso 2
    $('#paso1-container').slideUp();
    $('#paso2-container').slideDown();

    // Mostrar información del docente
    $('#docente-nombre').text(docenteSeleccionado.nombre);
    $('#docente-ci').text(docenteSeleccionado.ci);
    $('#docente-especialidad').text(docenteSeleccionado.especialidad);
    $('#total-asignaciones').text(modulosAbiertos.length);

    renderTablaAsignacionesAbiertas(modulosAbiertos);

    // Módulo elegido en el filtro: llevar la vista a su fila, o avisar si
    // está cerrado (no figura en la tabla de abiertos)
    if (moduloFiltroID) {
        const cerrado = modulosCerrados.some(m => String(m.Idmodulo) === String(moduloFiltroID));
        if (cerrado) {
            if (!abrirModuloAlCargar) return; // solo al elegirlo, no al recargar la lista
            abrirModuloAlCargar = false;
            Swal.fire({
                icon: 'info',
                title: 'Módulo cerrado',
                text: 'El módulo elegido ya está cerrado. Puede verlo en "Ver Módulos Cerrados".',
                confirmButtonText: 'Entendido'
            });
        } else {
            // Se muestra primero la tabla con la fila del módulo elegido resaltada; las
            // notas se cargan con su botón "Evaluar"/"Editar" (pedido 2026-12-09)
            abrirModuloAlCargar = false;
            setTimeout(function() {
                const fila = document.querySelector('#asignaciones-container tr.rn-fila-elegida');
                if (fila) fila.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }, 450);
        }
    }
}

function renderTablaAsignacionesAbiertas(modulosAbiertos) {
    // Renderizar tabla de asignaciones (solo módulos abiertos)
    let html = `
        <div class="table-responsive">
            <table class="table table-bordered table-hover table-calificaciones">
                <thead>
                    <tr>
                        <th style="width: 5%;">#</th>
                        <th style="width: 12%;">Grado Académico</th>
                        <th>Programa</th>
                        <th>Módulo</th>
                        <th style="width: 10%;">Código</th>
                        <th style="width: 8%;">Estudiantes</th>
                        <th style="width: 15%;">Estado Calificación</th>
                        <th style="width: 16%;">Acción</th>
                    </tr>
                </thead>
                <tbody>
    `;

    if (modulosAbiertos.length === 0) {
        html += '<tr><td colspan="8" class="text-center text-muted py-3">Este docente no tiene módulos abiertos</td></tr>';
    }

    modulosAbiertos.forEach(function(asig, index) {
        // Determinar estado de calificación
        var totalEstudiantes = parseInt(asig.TotalEstudiantes) || 0;
        var totalCalificados = parseInt(asig.TotalCalificados) || 0;
        var porcentaje = totalEstudiantes > 0 ? Math.round((totalCalificados / totalEstudiantes) * 100) : 0;

        var estadoBadgeClass = '';
        var estadoTexto = '';
        var estadoIcono = '';

        if (totalCalificados === 0) {
            estadoBadgeClass = 'kt-badge--secondary';
            estadoTexto = 'Sin calificar';
            estadoIcono = 'la la-clock-o';
        } else if (totalCalificados < totalEstudiantes) {
            estadoBadgeClass = 'kt-badge--warning';
            estadoTexto = 'Parcial (' + totalCalificados + '/' + totalEstudiantes + ')';
            estadoIcono = 'la la-hourglass-half';
        } else {
            estadoBadgeClass = 'kt-badge--success';
            estadoTexto = 'Completo (' + totalCalificados + '/' + totalEstudiantes + ')';
            estadoIcono = 'la la-check-circle';
        }

        var fechaInfo = '';
        if (asig.UltimaCalificacion) {
            fechaInfo = '<br><small class="text-muted"><i class="la la-calendar"></i> ' + asig.UltimaCalificacion + '</small>';
        }

        // Información de quién registró
        if (asig.RegistradoPor) {
            var tipoUsuario = asig.TipoUsuarioRegistro || '';
            var iconoTipo = '';
            if (tipoUsuario === 'ADM' || tipoUsuario === 'Administrador') {
                iconoTipo = '<i class="la la-user-shield" style="color: #fd397a;"></i> ';
            } else if (tipoUsuario === 'DOC' || tipoUsuario === 'Docente') {
                iconoTipo = '<i class="la la-user" style="color: #5867dd;"></i> ';
            } else if (tipoUsuario === 'EST' || tipoUsuario === 'Estudiante') {
                iconoTipo = '<i class="la la-graduation-cap" style="color: #1dc9b7;"></i> ';
            }
            fechaInfo += '<br><small class="text-muted">' + iconoTipo + 'Por: ' + asig.RegistradoPor + '</small>';
        }

        // Ya terminó y faltan notas: se marca (lo mismo que lista "Calificaciones pendientes")
        var hoy = new Date().toLocaleDateString('en-CA');
        var faltaCalificar = !!asig.FechaFinal && asig.FechaFinal < hoy && totalEstudiantes > 0 && totalCalificados < totalEstudiantes;
        if (faltaCalificar) {
            fechaInfo += '<br><span class="rn-marca-pendiente"><i class="fa fa-exclamation-circle"></i> Falta calificar · terminó el ' + formatearFechaDDMMAAAA(asig.FechaFinal) + '</span>';
        }

        var esElegido = !!moduloFiltroID && String(asig.Idmodulo) === String(moduloFiltroID);
        if (esElegido) {
            fechaInfo += '<br><span class="rn-marca-elegida"><i class="fa fa-filter"></i> Módulo elegido en el filtro</span>';
        }

        html += '<tr class="asignacion-row' + (esElegido ? ' rn-fila-elegida' : (faltaCalificar ? ' rn-fila-pendiente' : '')) + '">';
        html += '<td class="text-center">' + (index + 1) + '</td>';
        html += '<td><span class="kt-badge kt-badge--inline kt-badge--primary">' + asig.GradoAcademico + '</span></td>';
        html += '<td><strong>' + asig.NombrePrograma + '</strong><br><small class="text-muted">' + asig.CodigoPrograma + '</small></td>';
        html += '<td>' + escaparHtml(asig.nombremodulo) + '</td>';
        html += '<td class="text-center"><span class="kt-badge kt-badge--dark kt-badge--inline">' + asig.codigomodulo + '</span></td>';
        html += '<td class="text-center"><span class="kt-badge kt-badge--' + (totalEstudiantes > 0 ? 'success' : 'secondary') + ' kt-badge--inline kt-badge--bold">' + totalEstudiantes + '</span></td>';
        html += '<td class="text-center">';
        html += '<span class="kt-badge kt-badge--inline ' + estadoBadgeClass + ' kt-badge--bold">';
        html += '<i class="' + estadoIcono + '"></i> ' + estadoTexto;
        html += '</span>' + fechaInfo;
        html += '</td>';
        html += '<td class="text-center">';
        html += '<div class="btn-group" role="group">';

        // Botón de evaluar/editar
        html += '<button class="btn btn-sm btn-brand btn-evaluar" ';
        html += 'data-modulo-id="' + asig.Idmodulo + '" ';
        html += 'data-programa-id="' + asig.ProgramaID + '" ';
        html += 'data-modulo-nombre="' + escaparHtml(asig.nombremodulo) + '" ';
        html += 'data-modulo-codigo="' + escaparHtml(asig.codigomodulo) + '" ';
        html += 'data-programa-nombre="' + escaparHtml(asig.NombrePrograma) + '" ';
        html += 'data-grado="' + asig.GradoAcademico + '" ';
        html += 'data-fecha-inicio="' + (asig.FechaInicio || '') + '" ';
        html += 'data-fecha-final="' + (asig.FechaFinal || '') + '" ';
        html += 'data-fecha-aprobacion="' + (asig.FechaAprobacion || '') + '" ';
        html += 'data-sigla="' + (asig.Sigla || '') + '" ';
        html += 'title="' + (totalCalificados > 0 ? 'Editar calificaciones' : 'Evaluar estudiantes') + '">';
        html += '<i class="la la-edit"></i> ' + (totalCalificados > 0 ? 'Editar' : 'Evaluar');
        html += '</button>';

        // Planilla de calificaciones: abre las ya generadas (para reimprimir tal cual)
        // y desde ahí se genera una nueva o se imprime con otra fecha
        html += '<button class="btn btn-sm btn-success btn-planilla-asignacion" ';
        html += 'data-modulo-id="' + asig.Idmodulo + '" ';
        html += 'data-programa-id="' + asig.ProgramaID + '" ';
        html += 'data-modulo-nombre="' + escaparHtml(asig.nombremodulo) + '" ';
        html += 'data-modulo-codigo="' + escaparHtml(asig.codigomodulo) + '" ';
        html += 'data-programa-nombre="' + escaparHtml(asig.NombrePrograma) + '" ';
        html += 'data-grado="' + asig.GradoAcademico + '" ';
        html += 'data-fecha-inicio="' + (asig.FechaInicio || '') + '" ';
        html += 'data-fecha-final="' + (asig.FechaFinal || '') + '" ';
        html += 'data-fecha-aprobacion="' + (asig.FechaAprobacion || '') + '" ';
        html += 'data-sigla="' + (asig.Sigla || '') + '" ';
        html += 'title="Planilla de calificaciones (generadas e imprimir)">';
        html += '<i class="fa fa-print"></i> Planilla';
        html += '</button>';

        // Botón de lista de asistencia
        html += '<button class="btn btn-sm btn-danger btn-asistencia-asignacion" ';
        html += 'data-modulo-id="' + asig.Idmodulo + '" ';
        html += 'data-programa-id="' + asig.ProgramaID + '" ';
        html += 'data-modulo-nombre="' + escaparHtml(asig.nombremodulo) + '" ';
        html += 'data-modulo-codigo="' + escaparHtml(asig.codigomodulo) + '" ';
        html += 'data-programa-nombre="' + escaparHtml(asig.NombrePrograma) + '" ';
        html += 'data-grado="' + asig.GradoAcademico + '" ';
        html += 'data-total-estudiantes="' + totalEstudiantes + '" ';
        html += 'title="Lista de asistencia">';
        html += '<i class="fa fa-file-pdf"></i>';
        html += '</button>';

        html += '</div>';
        html += '</td>';
        html += '</tr>';
    });

    html += `
                </tbody>
            </table>
        </div>
    `;

    // Agregar botón para ver módulos cerrados si hay alguno
    if (modulosCerrados.length > 0) {
        html += `
            <div class="alert alert-light border mt-3 text-center">
                <button class="btn btn-outline-info btn-sm" id="btn-ver-modulos-cerrados">
                    <i class="la la-lock"></i> Ver Módulos Cerrados
                    <span class="kt-badge kt-badge--info kt-badge--inline kt-badge--bold">${modulosCerrados.length}</span>
                </button>
            </div>
        `;
    }

    $('#asignaciones-container').html(html);
}

// Delegados (la tabla de asignaciones se vuelve a renderizar completa cada vez
// que se aplica un filtro, así que estos manejadores se registran una sola vez
// sobre document en vez de re-atarse a mano en cada render).
$(document).on('click', '.btn-evaluar', function() {
    const moduloID = $(this).data('modulo-id');
    const programaID = $(this).data('programa-id');

    asignacionSeleccionada = {
        moduloID: moduloID,
        programaID: programaID,
        moduloNombre: $(this).data('modulo-nombre'),
        moduloCodigo: $(this).data('modulo-codigo'),
        programaNombre: $(this).data('programa-nombre'),
        grado: $(this).data('grado'),
        fechaInicio: $(this).data('fecha-inicio'),
        fechaFinal: $(this).data('fecha-final'),
        fechaAprobacion: $(this).data('fecha-aprobacion') || '',
        sigla: $(this).data('sigla')
    };

    cargarEstudiantes(moduloID, programaID);
});

/**
 * Datos de un módulo para su planilla, desde los data-* de un botón.
 */
function datosPlanillaDeBoton($btn) {
    return {
        moduloID: $btn.data('modulo-id'),
        programaID: $btn.data('programa-id'),
        moduloNombre: $btn.data('modulo-nombre'),
        moduloCodigo: $btn.data('modulo-codigo'),
        programaNombre: $btn.data('programa-nombre'),
        grado: $btn.data('grado'),
        fechaInicio: $btn.data('fecha-inicio') || '',
        fechaFinal: $btn.data('fecha-final') || '',
        fechaAprobacion: $btn.data('fecha-aprobacion') || '',
        sigla: $btn.data('sigla') || ''
    };
}

/**
 * Ventana "Planilla de calificaciones" de un módulo:
 *  - lista de planillas ya generadas: "Abrir" la reimprime tal como salió;
 *  - botón "Generar planilla" (si no hay ninguna) o "Imprimir con otra fecha", que
 *    abre el cuadro de fechas con la fecha de aprobación precargada.
 */
function abrirPlanillas(d) {
    const aprobacion = String(d.fechaAprobacion || '').substring(0, 10);
    return mostrarPlanillasGeneradas({
        url: 'ajax/calificacion.ajax.php',
        datos: {
            accion: 'listarPlanillasGuardadas',
            moduloID: d.moduloID,
            programaID: d.programaID,
            moduloCodigo: d.moduloCodigo
        },
        moduloNombre: d.moduloNombre,
        titulo: 'Planilla de calificaciones',
        subtitulo: aprobacion
            ? 'Fecha de aprobación de las notas: <strong>' + formatearFechaDDMMAAAA(aprobacion) + '</strong>'
            : 'El módulo todavía no tiene notas registradas.',
        accion: function(hayGeneradas) {
            return {
                texto: hayGeneradas ? '<i class="fa fa-print"></i> Imprimir con otra fecha' : '<i class="fa fa-print"></i> Generar planilla',
                alElegir: function() {
                    imprimirReporteCalificaciones(d.moduloID, d.programaID, d.moduloNombre, d.moduloCodigo,
                        d.programaNombre, d.grado, nombreDocenteParaImprimir(), d.fechaInicio, d.fechaFinal,
                        d.sigla, '', aprobacion);
                }
            };
        }
    });
}

$(document).on('click', '#btn-ver-modulos-cerrados', mostrarModalModulosCerrados);

// Planilla del módulo directamente desde la tabla, sin entrar al módulo (Paso 3)
$(document).on('click', '.btn-planilla-asignacion', function() {
    abrirPlanillas(datosPlanillaDeBoton($(this)));
});

// Lista de asistencia directamente desde la tabla de asignaciones.
$(document).on('click', '.btn-asistencia-asignacion', function() {
    const $btn = $(this);
    const totalEstudiantes = parseInt($btn.data('total-estudiantes'), 10) || 0;

    if (totalEstudiantes === 0) {
        Swal.fire({
            icon: 'warning',
            title: 'Sin estudiantes',
            text: 'No hay estudiantes inscritos en este módulo para generar la lista de asistencia'
        });
        return;
    }

    const url = 'vistas/componentes/generar-lista-asistencia-pdf.php?' +
        'moduloID=' + $btn.data('modulo-id') +
        '&programaID=' + $btn.data('programa-id') +
        '&moduloNombre=' + encodeURIComponent($btn.data('modulo-nombre')) +
        '&moduloCodigo=' + encodeURIComponent($btn.data('modulo-codigo')) +
        '&programaNombre=' + encodeURIComponent($btn.data('programa-nombre')) +
        '&grado=' + encodeURIComponent($btn.data('grado')) +
        '&docenteNombre=' + encodeURIComponent(nombreDocenteParaImprimir());

    const ventana = window.open(url, '_blank');
    if (!ventana) {
        Swal.fire({
            icon: 'error',
            title: 'Ventana bloqueada',
            html: 'El navegador bloqueó la ventana emergente.<br>Por favor, permita ventanas emergentes para este sitio.',
            confirmButtonText: 'Entendido'
        });
    }
});

/**
 * ================================================================
 * PASO 3: CARGAR ESTUDIANTES Y CALIFICACIONES
 * ================================================================
 */

function cargarEstudiantes(moduloID, programaID) {
    $.ajax({
        url: 'ajax/calificacion.ajax.php',
        method: 'POST',
        data: {
            accion: 'obtenerEstudiantes',
            moduloID: moduloID,
            programaID: programaID
        },
        dataType: 'json',
        beforeSend: function() {
            Swal.fire({
                title: 'Cargando estudiantes...',
                text: 'Por favor espere',
                allowOutsideClick: false,
                onOpen: function() {
                    Swal.showLoading();
                }
            });
        },
        success: function(response) {
            Swal.close();

            if (response.status === 'success') {
                estudiantesActuales = response.data;
                mostrarFormularioCalificaciones(response.data);
            } else {
                Swal.fire({
                    type: 'error',
                    title: 'Error',
                    text: 'Error al cargar los estudiantes'
                });
            }
        },
        error: function() {
            Swal.close();
            Swal.fire({
                type: 'error',
                title: 'Error',
                text: 'Error al conectar con el servidor'
            });
        }
    });
}

function mostrarFormularioCalificaciones(estudiantes) {
    // Ocultar paso 2 y mostrar paso 3
    $('#paso2-container').slideUp();
    $('#paso3-container').slideDown();

    // Mostrar información del módulo
    $('#modulo-nombre').text(asignacionSeleccionada.moduloNombre);
    $('#modulo-codigo').text(asignacionSeleccionada.moduloCodigo);
    $('#programa-nombre').text(asignacionSeleccionada.programaNombre);
    $('#grado-nombre').text(asignacionSeleccionada.grado);
    $('#modulo-fecha-inicio').text(formatearFechaDDMMAAAA(asignacionSeleccionada.fechaInicio));
    $('#modulo-fecha-final').text(formatearFechaDDMMAAAA(asignacionSeleccionada.fechaFinal));

    // Renderizar tabla de estudiantes
    if (estudiantes.length === 0) {
        $('#estudiantes-container').html(`
            <div class="alert alert-warning text-center">
                <i class="flaticon-warning"></i> No hay estudiantes inscritos en este módulo
            </div>
        `);
        $('#footer-guardar').hide();
        return;
    }

    let html = `
        <div class="table-responsive">
            <table class="table table-bordered table-hover table-calificaciones">
                <thead>
                    <tr>
                        <th style="width: 5%;">#</th>
                        <th style="width: 10%;">C.I.</th>
                        <th>Estudiante</th>
                        <th style="width: 15%;">Nota Final</th>
                        <th style="width: 15%;">Estado</th>
                    </tr>
                </thead>
                <tbody>
    `;

    estudiantes.forEach(function(estudiante, index) {
        const nombreCompleto = `${estudiante.Nombre} ${estudiante.Apaterno} ${estudiante.Amaterno}`;
        const notaActual = estudiante.Nota !== null ? Math.round(parseFloat(estudiante.Nota)) : '';
        const estadoClass = getEstadoClass(notaActual);
        const estadoTexto = getEstadoTexto(notaActual);
        const notaInputClass = getNotaInputClass(notaActual);

        html += `
            <tr>
                <td class="text-center">${index + 1}</td>
                <td class="text-center">${estudiante.Ci}</td>
                <td>${nombreCompleto}</td>
                <td>
                    <input
                        type="number"
                        class="form-control input-nota ${notaInputClass}"
                        value="${notaActual}"
                        min="0"
                        max="100"
                        step="1"
                        data-estudiante-id="${estudiante.EstudianteID}"
                        onchange="validarNota(this)"
                        placeholder="0"
                        required
                    >
                </td>
                <td class="text-center">
                    <span class="kt-badge kt-badge--inline kt-badge--pill kt-badge--bold ${estadoClass}" data-estudiante-id="${estudiante.EstudianteID}">
                        ${estadoTexto}
                    </span>
                </td>
            </tr>
        `;
    });

    html += `
                </tbody>
            </table>
        </div>
    `;

    $('#estudiantes-container').html(html);
    $('#footer-guardar').slideDown();
}

/**
 * ================================================================
 * UTILIDADES Y VALIDACIONES
 * ================================================================
 */

function getEstadoClass(nota) {
    if (nota === '' || nota === null) return 'kt-badge--secondary';
    return parseInt(nota) >= (window.NOTA_APROBACION || 76) ? 'kt-badge--success' : 'kt-badge--danger';
}

function getEstadoTexto(nota) {
    if (nota === '' || nota === null) return 'Pendiente';
    return parseInt(nota) >= (window.NOTA_APROBACION || 76) ? 'Aprobado' : 'Reprobado';
}

function getNotaInputClass(nota) {
    if (nota === '' || nota === null) return '';
    return parseInt(nota) >= (window.NOTA_APROBACION || 76) ? 'is-valid' : 'is-invalid';
}

/** Nota entera de 0 a 100 (sin decimales); NaN si no es válida */
function leerNotaEntera(valor) {
    valor = String(valor).trim();
    return /^\d{1,3}$/.test(valor) && parseInt(valor, 10) <= 100 ? parseInt(valor, 10) : NaN;
}

function validarNota(input) {
    const nota = leerNotaEntera(input.value);
    const estudianteID = $(input).data('estudiante-id');
    const estadoBadge = $(`.kt-badge[data-estudiante-id="${estudianteID}"]`);

    // Limpiar clases
    $(input).removeClass('is-valid is-invalid');

    // Validar rango
    if (isNaN(nota) || nota < 0 || nota > 100) {
        $(input).addClass('is-invalid');
        estadoBadge.removeClass('kt-badge--success kt-badge--danger kt-badge--secondary')
                   .addClass('kt-badge--warning')
                   .text('Inválida');
        return;
    }

    // Validar aprobado/reprobado (nota mínima configurable: window.NOTA_APROBACION)
    if (nota >= (window.NOTA_APROBACION || 76)) {
        $(input).addClass('is-valid');
        estadoBadge.removeClass('kt-badge--danger kt-badge--warning kt-badge--secondary')
                   .addClass('kt-badge--success')
                   .text('Aprobado');
    } else {
        $(input).addClass('is-invalid');
        estadoBadge.removeClass('kt-badge--success kt-badge--warning kt-badge--secondary')
                   .addClass('kt-badge--danger')
                   .text('Reprobado');
    }
}

/**
 * ================================================================
 * GUARDAR CALIFICACIONES
 * ================================================================
 */

function guardarCalificaciones() {
    // Recolectar calificaciones
    const calificaciones = [];
    let hayErrores = false;

    $('.input-nota').each(function() {
        const estudianteID = $(this).data('estudiante-id');
        const nota = leerNotaEntera($(this).val());

        // Validar que tenga nota entera de 0 a 100 (sin decimales)
        if ($(this).val() === '' || isNaN(nota)) {
            hayErrores = true;
            $(this).addClass('is-invalid');
            return;
        }

        // Validar rango
        if (nota < 0 || nota > 100) {
            hayErrores = true;
            $(this).addClass('is-invalid');
            return;
        }

        calificaciones.push({
            estudianteID: estudianteID,
            nota: nota
        });
    });

    if (hayErrores) {
        Swal.fire({
            type: 'error',
            title: 'Error de validación',
            text: 'Hay calificaciones inválidas o vacías. Las notas son números enteros de 0 a 100, sin decimales. Corrija antes de guardar.'
        });
        return;
    }

    if (calificaciones.length === 0) {
        Swal.fire({
            type: 'warning',
            title: 'Sin datos',
            text: 'No hay calificaciones para guardar'
        });
        return;
    }

    const fechaFinal = String(asignacionSeleccionada.fechaFinal || '').substring(0, 10);
    const hoyISO = fechaISOLocal(new Date());
    const minimo = fechaFinal ? sumarDiasISO(fechaFinal, 1) : '';

    // El módulo todavía no terminó: no hay fecha posible
    if (minimo && minimo > hoyISO) {
        Swal.fire({
            type: 'warning',
            title: 'El módulo aún no termina',
            html: 'El módulo termina el <strong>' + formatearFechaDDMMAAAA(fechaFinal) + '</strong>.<br>' +
                  'Las calificaciones se registran con una fecha posterior a la fecha final del módulo.'
        });
        return;
    }

    // Fecha sugerida: la que ya tienen las notas del módulo (al editar) o hoy, si sirven
    const registradas = (estudiantesActuales || [])
        .map(function(e) { return String(e.FechaRegistro || '').substring(0, 10); })
        .filter(Boolean).sort();
    let sugerida = registradas.length ? registradas[registradas.length - 1] : hoyISO;
    if (problemaFechaRegistro(sugerida, fechaFinal, hoyISO)) sugerida = '';

    // Formulario de fecha de registro (mismo formato que "Fecha de aprobación")
    Swal.fire({
        title: '<i class="fas fa-calendar-alt"></i> Guardar calificaciones',
        html:
            '<div style="text-align:left">' +
            '<p style="margin-bottom:12px">Se guardarán <strong>' + calificaciones.length + '</strong> calificaciones del módulo:<br>' +
            '<strong>' + escaparHtml(asignacionSeleccionada.moduloNombre) + '</strong></p>' +
            '<label for="fechaRegistroNotas" style="font-weight:600;display:block;margin-bottom:5px">Fecha de registro:</label>' +
            '<input type="date" id="fechaRegistroNotas" class="swal2-input" style="width:100%;margin:0" ' +
            (minimo ? 'min="' + minimo + '" ' : '') + 'max="' + hoyISO + '" value="' + sugerida + '">' +
            '<small id="avisoFechaRegistroNotas" class="text-danger" style="display:block;margin-top:6px;font-weight:600"></small>' +
            '<small class="text-muted" style="display:block;margin-top:6px">' +
            (fechaFinal ? 'El módulo termina el <strong>' + formatearFechaDDMMAAAA(fechaFinal) + '</strong>: la fecha debe ser posterior. ' : '') +
            'No puede ser domingo, feriado ni posterior a hoy.' +
            (registradas.length === 0
                ? ' Por ser el primer registro, también queda como <strong>fecha de aprobación</strong> del Historial Académico (se puede cambiar en Reporte de Notas).'
                : '') +
            '</small>' +
            '</div>',
        showCancelButton: true,
        confirmButtonColor: '#1dc9b7',
        cancelButtonColor: '#fd397a',
        confirmButtonText: '<i class="fas fa-save"></i> Guardar',
        cancelButtonText: 'Cancelar',
        focusConfirm: false,
        onOpen: function() {
            // Avisar apenas se elige un domingo o feriado, sin esperar a Guardar
            $('#fechaRegistroNotas').on('change input', function() {
                const f = $(this).val();
                $('#avisoFechaRegistroNotas').text(f ? (problemaFechaRegistro(f, fechaFinal, hoyISO) || '') : '');
            });
        },
        preConfirm: function() {
            const fecha = $('#fechaRegistroNotas').val();
            const problema = fecha ? problemaFechaRegistro(fecha, fechaFinal, hoyISO) : 'Elija la fecha de registro';
            if (problema) {
                Swal.showValidationMessage(problema);
                return false;
            }
            return fecha;
        }
    }).then(function(result) {
        if (result.value) {
            enviarCalificaciones(calificaciones, result.value, registradas.length === 0);
        }
    });
}

/**
 * Fecha de registro de notas: devuelve el motivo por el que no sirve, o null.
 * Misma regla que CalificacionControlador::ValidarFechaRegistro (feriados en window.FERIADOS).
 */
function problemaFechaRegistro(fecha, fechaFinal, hoyISO) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(fecha)) return 'Elija la fecha de registro';
    if (fecha > hoyISO) return 'La fecha no puede ser posterior a hoy';
    if (fechaFinal && fecha <= fechaFinal) {
        return 'La fecha debe ser posterior a la fecha final del módulo (' + formatearFechaDDMMAAAA(fechaFinal) + ')';
    }
    if (new Date(fecha + 'T00:00:00').getDay() === 0) return 'La fecha no puede ser domingo';
    const feriados = window.FERIADOS || {};
    if (feriados[fecha]) return 'La fecha no puede ser feriado (' + feriados[fecha] + ')';
    return null;
}

function fechaISOLocal(d) {
    return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
}

function sumarDiasISO(fecha, dias) {
    const d = new Date(fecha + 'T00:00:00');
    d.setDate(d.getDate() + dias);
    return fechaISOLocal(d);
}

function enviarCalificaciones(calificaciones, fechaRegistro, primerRegistro) {
    $.ajax({
        url: 'ajax/calificacion.ajax.php',
        method: 'POST',
        data: {
            accion: 'guardarCalificaciones',
            programaID: asignacionSeleccionada.programaID,
            moduloID: asignacionSeleccionada.moduloID,
            calificaciones: JSON.stringify(calificaciones),
            fechaRegistro: fechaRegistro
        },
        dataType: 'json',
        beforeSend: function() {
            Swal.fire({
                title: 'Guardando calificaciones...',
                text: 'Por favor espere',
                allowOutsideClick: false,
                onOpen: function() {
                    Swal.showLoading();
                }
            });
        },
        success: function(response) {
            if (response.status === 'success') {
                // Primer registro del módulo: la fecha elegida quedó como fecha de aprobación;
                // se ofrece generar la planilla con esa fecha de firma ("Oruro, ..."). Queda en
                // "Planilla" > generadas para reimprimirla; con otra fecha, desde ahí.
                const asig = asignacionSeleccionada;
                const aviso = primerRegistro
                    ? Swal.fire({
                        type: 'success',
                        title: 'Calificaciones guardadas',
                        html: 'Es el primer registro de notas de este módulo: la fecha <strong>' + formatearFechaDDMMAAAA(fechaRegistro) +
                              '</strong> quedó como fecha de aprobación.<br>¿Desea generar la <strong>planilla de calificaciones</strong> con esa fecha?',
                        showCancelButton: true,
                        confirmButtonColor: '#1dc9b7',
                        confirmButtonText: '<i class="fa fa-print"></i> Generar planilla',
                        cancelButtonText: 'Ahora no'
                    }).then(function(r) {
                        if (!r.value) return;
                        if (asig.fechaInicio && asig.fechaFinal) {
                            abrirPDFPlanilla(asig, asig.fechaInicio, asig.fechaFinal, fechaRegistro);
                        } else {
                            // Sin fechas del módulo: se piden en el cuadro (se espera a que se cierre)
                            return imprimirReporteCalificaciones(asig.moduloID, asig.programaID, asig.moduloNombre, asig.moduloCodigo,
                                asig.programaNombre, asig.grado, nombreDocenteParaImprimir(), asig.fechaInicio, asig.fechaFinal,
                                asig.sigla, fechaRegistro, fechaRegistro);
                        }
                    })
                    : Swal.fire({
                        type: 'success',
                        title: 'Éxito',
                        text: 'Calificaciones guardadas correctamente',
                        timer: 1500,
                        showConfirmButton: false
                    });
                aviso.then(function() {
                    // Cerrar el panel de registro de notas (paso 3)
                    $('#paso3-container').slideUp(300, function() {
                        // Después de cerrar, volver al paso 2
                        $('#paso2-container').slideDown(300);

                        // Recargar las asignaciones para mostrar el estado actualizado
                        if (docenteSeleccionado && docenteSeleccionado.id) {
                            cargarAsignacionesDocente(docenteSeleccionado.id);
                        }
                    });

                    // Limpiar datos del módulo actual
                    asignacionSeleccionada = null;
                    estudiantesActuales = [];
                });
            } else {
                Swal.fire({
                    type: 'error',
                    title: 'Error',
                    text: response.message || 'Error al guardar las calificaciones'
                });
            }
        },
        error: function() {
            Swal.fire({
                type: 'error',
                title: 'Error',
                text: 'Error al conectar con el servidor'
            });
        }
    });
}

/**
 * ================================================================
 * NAVEGACIÓN ENTRE PASOS
 * ================================================================
 */

function volverPaso1() {
    $('#paso2-container, #paso3-container').slideUp();
    $('#paso1-container').slideDown();
    $('#select-docente').val('').trigger('change.select2');
    $('#filtro-modulo-docente').val('').trigger('change.select2');
    moduloFiltroID = '';
    docenteSeleccionado = null;
    asignacionSeleccionada = null;
}

function volverPaso2() {
    $('#paso3-container').slideUp();
    $('#paso2-container').slideDown();
    asignacionSeleccionada = null;
    estudiantesActuales = [];
}

/**
 * ================================================================
 * IMPRIMIR REPORTE DE CALIFICACIONES
 * ================================================================
 */

/**
 * Abre el PDF de la planilla en otra pestaña (el generador guarda una copia que luego
 * aparece en "Planilla" > generadas). d = datos del módulo (ver datosPlanillaDeBoton).
 */
function abrirPDFPlanilla(d, fechaInicio, fechaFin, fechaGeneracion) {
    const url = 'vistas/componentes/generar-pdf-calificaciones-tcpdf.php?' +
        'moduloID=' + d.moduloID +
        '&programaID=' + d.programaID +
        '&moduloNombre=' + encodeURIComponent(d.moduloNombre) +
        '&moduloCodigo=' + encodeURIComponent(d.moduloCodigo) +
        '&programaNombre=' + encodeURIComponent(d.programaNombre) +
        '&gradoAcademico=' + encodeURIComponent(d.grado) +
        '&docenteNombre=' + encodeURIComponent(nombreDocenteParaImprimir()) +
        '&fechaInicio=' + encodeURIComponent(fechaInicio) +
        '&fechaFin=' + encodeURIComponent(fechaFin) +
        '&fechaGeneracion=' + encodeURIComponent(fechaGeneracion) +
        '&sigla=' + encodeURIComponent(d.sigla || '');

    if (!window.open(url, '_blank')) {
        Swal.fire({
            type: 'error',
            title: 'Ventana bloqueada',
            html: 'El navegador bloqueó la ventana emergente.<br>Por favor, permita ventanas emergentes para este sitio.',
            confirmButtonText: 'Entendido'
        });
    }
}

/**
 * Cuadro de fechas para generar la planilla (nueva o con otra fecha de firma).
 * fechaFirmaSugerida (opcional, 'AAAA-MM-DD'): fecha de impresión precargada.
 * fechaAprobacion (opcional): fecha de aprobación de las notas del módulo; si no se
 * sugiere otra, es la precargada. La fecha de impresión no puede ser anterior a ella ni a
 * la fecha fin del módulo. Solo sale en el PDF: no cambia la fecha de aprobación guardada.
 * Devuelve la promesa del cuadro de fechas (se resuelve al cerrarlo).
 */
function imprimirReporteCalificaciones(moduloID, programaID, moduloNombre, moduloCodigo, programaNombre, gradoAcademico, docenteNombre, fechaInicioDB, fechaFinDB, sigla, fechaFirmaSugerida, fechaAprobacion) {
    fechaAprobacion = String(fechaAprobacion || '').substring(0, 10);
    const fechaFinModulo = String(fechaFinDB || '').substring(0, 10);
    // Precargada: la sugerida o la de aprobación (en módulos antiguos con notas registradas
    // antes del fin del módulo, se corre a la fecha fin); si no hay, hoy
    let fechaFirmaInicial = fechaFirmaSugerida || fechaAprobacion || new Date().toLocaleDateString('sv-SE');
    if ((fechaFirmaSugerida || fechaAprobacion) && fechaFinModulo && fechaFirmaInicial < fechaFinModulo) fechaFirmaInicial = fechaFinModulo;

    return Swal.fire({
        title: '<i class="la la-calendar"></i> Fechas de la planilla',
        html: `
            <div style="text-align: left; padding: 20px;">
                <h5 style="color: #5867dd; margin-bottom: 15px;">
                    <i class="la la-book"></i> ${escaparHtml(moduloNombre)}
                </h5>
                <p style="margin-bottom: 20px; color: #666;">
                    <strong>Código:</strong> ${escaparHtml(moduloCodigo)}<br>
                    <strong>Programa:</strong> ${escaparHtml(programaNombre)}
                </p>

                <div class="form-group" style="margin-bottom: 15px;">
                    <label for="fechaInicio" style="font-weight: bold; color: #333; display: block; margin-bottom: 5px;">
                        <i class="la la-calendar-check-o"></i> Fecha de Inicio:
                    </label>
                    <input type="date" id="fechaInicio" class="swal2-input" style="width: 100%; padding: 10px; margin: 0;" value="${fechaInicioDB || ''}">
                </div>

                <div class="form-group" style="margin-bottom: 15px;">
                    <label for="fechaFin" style="font-weight: bold; color: #333; display: block; margin-bottom: 5px;">
                        <i class="la la-calendar-times-o"></i> Fecha de Finalización:
                    </label>
                    <input type="date" id="fechaFin" class="swal2-input" style="width: 100%; padding: 10px; margin: 0;" value="${fechaFinDB || ''}">
                </div>

                <div class="form-group" style="margin-bottom: 15px;">
                    <label for="fechaGeneracion" style="font-weight: bold; color: #333; display: block; margin-bottom: 5px;">
                        <i class="la la-print"></i> Fecha de impresión del documento (para la firma "Oruro, ..."):
                    </label>
                    <input type="date" id="fechaGeneracion" class="swal2-input" style="width: 100%; padding: 10px; margin: 0;" value="${fechaFirmaInicial}">
                    <small style="display:block;margin-top:5px;color:#666;">${fechaAprobacion
                        ? 'Viene con la fecha de aprobación de las notas (' + formatearFechaDDMMAAAA(fechaAprobacion) + '). Puede cambiarla para esta impresión: no puede ser anterior a esa fecha ni a la fecha fin del módulo. La fecha de aprobación no cambia.'
                        : 'No puede ser anterior a la fecha fin del módulo.'}</small>
                </div>
            </div>
        `,
        showCancelButton: true,
        confirmButtonColor: '#5867dd',
        cancelButtonColor: '#6c757d',
        confirmButtonText: '<i class="la la-print"></i> Generar PDF',
        cancelButtonText: 'Cancelar',
        focusConfirm: false,
        preConfirm: () => {
            const fechaInicio = document.getElementById('fechaInicio').value;
            const fechaFin = document.getElementById('fechaFin').value;
            const fechaGeneracion = document.getElementById('fechaGeneracion').value;

            if (!fechaInicio || !fechaFin || !fechaGeneracion) {
                Swal.showValidationMessage('Por favor, complete las tres fechas');
                return false;
            }
            if (fechaInicio > fechaFin) {
                Swal.showValidationMessage('La fecha de inicio debe ser anterior o igual a la fecha de finalización');
                return false;
            }
            // La fecha de impresión no puede ser antes del fin del módulo (el registrado y el
            // del cuadro) ni antes de la fecha de aprobación de las notas
            const fines = [fechaFin, fechaFinModulo].filter(Boolean).sort();
            const finMayor = fines.length ? fines[fines.length - 1] : '';
            if (finMayor && fechaGeneracion < finMayor) {
                Swal.showValidationMessage('La fecha de impresión no puede ser anterior a la fecha fin del módulo (' + formatearFechaDDMMAAAA(finMayor) + ')');
                return false;
            }
            if (fechaAprobacion && fechaGeneracion < fechaAprobacion) {
                Swal.showValidationMessage('La fecha de impresión no puede ser anterior a la fecha de aprobación de las notas (' + formatearFechaDDMMAAAA(fechaAprobacion) + ')');
                return false;
            }
            return { fechaInicio: fechaInicio, fechaFin: fechaFin, fechaGeneracion: fechaGeneracion };
        }
    }).then((result) => {
        if (result.value && !result.dismiss) {
            abrirPDFPlanilla({
                moduloID: moduloID, programaID: programaID, moduloNombre: moduloNombre, moduloCodigo: moduloCodigo,
                programaNombre: programaNombre, grado: gradoAcademico, sigla: sigla
            }, result.value.fechaInicio, result.value.fechaFin, result.value.fechaGeneracion);
        }
    });
}

/**
 * ================================================================
 * MODAL DE MÓDULOS CERRADOS
 * ================================================================
 */

function mostrarModalModulosCerrados() {
    console.log('Mostrar modal de módulos cerrados:', modulosCerrados);

    if (!modulosCerrados || modulosCerrados.length === 0) {
        Swal.fire({
            type: 'info',
            title: 'Sin módulos cerrados',
            text: 'No hay módulos cerrados para mostrar'
        });
        return;
    }

    // Generar HTML de la tabla
    let html = `
        <div class="table-responsive" style="max-height: 500px; overflow-y: auto;">
            <table class="table table-bordered table-hover table-sm">
                <thead style="position: sticky; top: 0; background: white; z-index: 10;">
                    <tr>
                        <th style="width: 5%;">#</th>
                        <th style="width: 12%;">Grado</th>
                        <th>Programa</th>
                        <th>Módulo</th>
                        <th style="width: 10%;">Código</th>
                        <th style="width: 10%;">Estado</th>
                        <th style="width: 10%;">Acción</th>
                    </tr>
                </thead>
                <tbody>
    `;

    modulosCerrados.forEach(function(asig, index) {
        const totalEstudiantes = parseInt(asig.TotalEstudiantes) || 0;
        const totalCalificados = parseInt(asig.TotalCalificados) || 0;

        // Información de validación
        let validacionInfo = '';
        if (asig.FechaValidacion && asig.NombreValidador) {
            validacionInfo = `<br><small class="text-muted">
                <i class="la la-check-circle"></i> Cerrado por: ${asig.NombreValidador}
                <br><i class="la la-calendar"></i> ${asig.FechaValidacion}
            </small>`;
        }

        html += `<tr>`;
        html += `<td class="text-center">${index + 1}</td>`;
        html += `<td><span class="kt-badge kt-badge--inline kt-badge--primary">${asig.GradoAcademico}</span></td>`;
        html += `<td><strong>${asig.NombrePrograma}</strong><br><small class="text-muted">${asig.CodigoPrograma}</small></td>`;
        html += `<td>${escaparHtml(asig.nombremodulo)}${validacionInfo}</td>`;
        html += `<td class="text-center"><span class="kt-badge kt-badge--dark kt-badge--inline">${asig.codigomodulo}</span></td>`;
        html += `<td class="text-center">`;
        html += `<span class="kt-badge kt-badge--danger kt-badge--inline"><i class="la la-lock"></i> CERRADO</span>`;
        html += `<br><small class="text-muted">${totalCalificados}/${totalEstudiantes} calif.</small>`;
        html += `</td>`;
        html += `<td class="text-center">`;
        html += `<div class="btn-group" role="group">`;

        // Botón de imprimir (siempre visible)
        html += `<button class="btn btn-sm btn-success btn-imprimir-cerrado" `;
        html += `data-modulo-id="${asig.Idmodulo}" `;
        html += `data-programa-id="${asig.ProgramaID}" `;
        html += `data-modulo-nombre="${escaparHtml(asig.nombremodulo)}" `;
        html += `data-modulo-codigo="${escaparHtml(asig.codigomodulo)}" `;
        html += `data-programa-nombre="${escaparHtml(asig.NombrePrograma)}" `;
        html += `data-grado="${asig.GradoAcademico}" `;
        html += `data-docente-nombre="${nombreDocenteParaImprimir()}" `;
        html += `data-fecha-inicio="${asig.FechaInicio || ''}" `;
        html += `data-fecha-final="${asig.FechaFinal || ''}" `;
        html += `data-fecha-aprobacion="${asig.FechaAprobacion || ''}" `;
        html += `data-sigla="${asig.Sigla || ''}" `;
        html += `title="Planilla de calificaciones (generadas e imprimir)">`;
        html += `<i class="la la-print"></i> Planilla`;
        html += `</button>`;

        // Botón de reabrir (solo para administradores)
        if (typeof esAdministrador !== 'undefined' && esAdministrador === true) {
            html += `<button class="btn btn-sm btn-warning btn-reabrir-modulo" `;
            html += `data-modulo-id="${asig.Idmodulo}" `;
            html += `data-modulo-nombre="${escaparHtml(asig.nombremodulo)}" `;
            html += `data-modulo-codigo="${escaparHtml(asig.codigomodulo)}" `;
            html += `title="Reabrir módulo (solo administradores)">`;
            html += `<i class="la la-unlock"></i> Reabrir`;
            html += `</button>`;
        }

        html += `</div>`;
        html += `</td>`;
        html += `</tr>`;
    });

    html += `
                </tbody>
            </table>
        </div>
    `;

    // Mostrar en modal de SweetAlert2
    Swal.fire({
        title: '<i class="la la-lock"></i> Módulos Cerrados',
        html: html,
        width: '90%',
        showCloseButton: true,
        showConfirmButton: false,
        customClass: {
            container: 'swal-wide'
        },
        onOpen: function() {
            // Agregar evento a los botones de imprimir
            // Planilla del módulo cerrado: la misma ventana que en la tabla de abiertos
            $('.btn-imprimir-cerrado').on('click', function() {
                abrirPlanillas(datosPlanillaDeBoton($(this)));
            });

            // Agregar evento a los botones de reabrir (solo para administradores)
            $('.btn-reabrir-modulo').on('click', function() {
                const moduloID = $(this).data('modulo-id');
                const moduloNombre = $(this).data('modulo-nombre');
                const moduloCodigo = $(this).data('modulo-codigo');

                reabrirModuloDesdeEstudiante(moduloID, moduloNombre, moduloCodigo);
            });
        }
    });
}

/**
 * Reabrir módulo cerrado (solo administradores)
 */
function reabrirModuloDesdeEstudiante(moduloID, moduloNombre, moduloCodigo) {
    console.log('Reabrir módulo:', moduloID, moduloNombre);

    // Verificar que es administrador
    if (typeof esAdministrador === 'undefined' || !esAdministrador) {
        Swal.fire({
            type: 'error',
            title: 'Acceso denegado',
            text: 'Solo los administradores pueden reabrir módulos cerrados'
        });
        return;
    }

    // Confirmar reapertura
    Swal.fire({
        title: '¿Reabrir este módulo?',
        html: `
            <div style="text-align: left;">
                <p><strong>Módulo:</strong> ${escaparHtml(moduloNombre)}</p>
                <p><strong>Código:</strong> ${moduloCodigo}</p>
                <br>
                <p style="color: #fd397a;">
                    <i class="la la-warning"></i>
                    Al reabrir el módulo, los docentes podrán volver a editar las calificaciones.
                </p>
            </div>
        `,
        type: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#ffb822',
        cancelButtonColor: '#6c757d',
        confirmButtonText: '<i class="la la-unlock"></i> Sí, reabrir módulo',
        cancelButtonText: 'Cancelar'
    }).then(function(result) {
        if (result.value) {
            ejecutarReaperturaModulo(moduloID, moduloNombre);
        }
    });
}

/**
 * Ejecutar la reapertura del módulo via AJAX
 */
function ejecutarReaperturaModulo(moduloID, moduloNombre) {
    $.ajax({
        url: 'ajax/calificacion.ajax.php',
        method: 'POST',
        data: {
            accion: 'reabrirModulo',
            moduloID: moduloID
        },
        dataType: 'json',
        beforeSend: function() {
            Swal.fire({
                title: 'Reabriendo módulo...',
                text: 'Por favor espere',
                allowOutsideClick: false,
                onOpen: function() {
                    Swal.showLoading();
                }
            });
        },
        success: function(response) {
            console.log('Respuesta de reapertura:', response);

            if (response.status === 'success') {
                Swal.fire({
                    type: 'success',
                    title: 'Módulo reabierto',
                    html: `
                        <p>El módulo <strong>${escaparHtml(moduloNombre)}</strong> ha sido reabierto exitosamente.</p>
                        <p>Los docentes ahora pueden editar las calificaciones.</p>
                    `,
                    timer: 2000,
                    showConfirmButton: false
                }).then(function() {
                    // Recargar las asignaciones para actualizar la vista
                    if (docenteSeleccionado && docenteSeleccionado.id) {
                        cargarAsignacionesDocente(docenteSeleccionado.id);
                    }
                });
            } else {
                Swal.fire({
                    type: 'error',
                    title: 'Error al reabrir',
                    text: response.message || 'No se pudo reabrir el módulo'
                });
            }
        },
        error: function(xhr, status, error) {
            console.error('Error en AJAX:', xhr, status, error);
            Swal.fire({
                type: 'error',
                title: 'Error de conexión',
                text: 'No se pudo conectar con el servidor. Por favor, intente nuevamente.'
            });
        }
    });
}

/**
 * ================================================================
 * GENERAR LISTA DE ASISTENCIA
 * ================================================================
 */

function generarListaAsistencia() {
    console.log('');
    console.log('========================================');
    console.log('=== GENERAR LISTA DE ASISTENCIA ===');
    console.log('========================================');
    console.log('Función llamada correctamente');
    console.log('asignacionSeleccionada:', asignacionSeleccionada);
    console.log('docenteSeleccionado:', docenteSeleccionado);
    console.log('estudiantesActuales:', estudiantesActuales);
    console.log('estudiantesActuales.length:', estudiantesActuales ? estudiantesActuales.length : 0);

    // Verificar que hay una asignación seleccionada
    if (!asignacionSeleccionada) {
        console.log('Error: No hay asignación seleccionada');
        Swal.fire({
            icon: 'warning',
            title: 'Atención',
            text: 'Por favor, seleccione primero un módulo'
        });
        return;
    }

    // Verificar que hay estudiantes cargados
    if (!estudiantesActuales || estudiantesActuales.length === 0) {
        console.log('Error: No hay estudiantes');
        Swal.fire({
            icon: 'warning',
            title: 'Sin estudiantes',
            text: 'No hay estudiantes inscritos en este módulo para generar la lista de asistencia'
        });
        return;
    }

    // Generar el PDF con los datos actuales
    const url = 'vistas/componentes/generar-lista-asistencia-pdf.php?' +
        'moduloID=' + asignacionSeleccionada.moduloID +
        '&programaID=' + asignacionSeleccionada.programaID +
        '&moduloNombre=' + encodeURIComponent(asignacionSeleccionada.moduloNombre) +
        '&moduloCodigo=' + encodeURIComponent(asignacionSeleccionada.moduloCodigo) +
        '&programaNombre=' + encodeURIComponent(asignacionSeleccionada.programaNombre) +
        '&grado=' + encodeURIComponent(asignacionSeleccionada.grado) +
        '&docenteNombre=' + encodeURIComponent(nombreDocenteParaImprimir());

    console.log('URL generada:', url);

    // Abrir en nueva ventana
    console.log('Abriendo ventana...');
    const ventana = window.open(url, '_blank');

    if (!ventana) {
        console.error('El navegador bloqueó la ventana emergente');
        Swal.fire({
            icon: 'error',
            title: 'Ventana bloqueada',
            html: 'El navegador bloqueó la ventana emergente.<br>Por favor, permita ventanas emergentes para este sitio.<br><br>URL: <small>' + url + '</small>',
            confirmButtonText: 'Entendido'
        });
    } else {
        console.log('Ventana abierta exitosamente');
    }
}
