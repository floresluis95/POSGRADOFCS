<?php
    class EnlacesControladores
    {
        // Páginas que son de UN solo rol: a cualquier otro se le muestra el error 404
        // (no el panel), p. ej. el registro de notas del docente abierto por el ADM.
        const PAGINAS_EXCLUSIVAS = ['reportecalificaciones' => 'DOC'];

        // Páginas que puede abrir cualquier usuario con sesión
        const PAGINAS_COMUNES = ['index', 'inicio', 'ingreso', 'salir', '404', 'panel', 'calendario', 'autoinscripcion'];

        // Páginas de cada rol (además de las comunes; el ADM ve todas las del personal,
        // incluidas Autoridades y el Catálogo de Requisitos). Es una LISTA BLANCA: lo que no
        // está aquí no se abre aunque se escriba la URL a mano (antes las vistas solo
        // exigían sesión, así un estudiante podía abrir "usuario" o "matriculados").
        // Al agregar una página nueva, agregarla también aquí al rol que corresponda.
        // Reparto acordado con Luis (2026-10-22): el ADM configura el sistema y maneja las
        // cuentas del personal; Secretaría lleva la operación (sin Usuarios: podía crear un
        // Administrador; sin Certificados ni registrar notas: solo las consulta e imprime);
        // el Auxiliar atiende matrícula, cobros y notas.
        const PAGINAS_POR_ROL = [
            'SEC' => [
                'programas', 'modulos', 'reportemodulos', 'preregistro', 'inscripcion', 'matriculados',
                'historialpagos', 'pagos', 'planpagos', 'ordenespago', 'solicitudesinscripcion', 'reportenotas',
                'bnotaestudiante', 'asignaciondocente',
                'estudiantes', 'docentes', 'reportes',
                'orden-generada', 'bibliotecatesis',
            ],
            // Auxiliar: matrícula, cobros, estudiantes y notas. Sin Programas, Módulos, Docentes,
            // Asignación docente, Usuarios, Certificados ni Reportes PDF
            'AUX' => [
                'reportemodulos', 'preregistro', 'inscripcion', 'matriculados',
                'historialpagos', 'ordenespago', 'solicitudesinscripcion', 'rnotasestudiante', 'reportenotas',
                'bnotaestudiante',
                'estudiantes',
                'orden-generada', 'bibliotecatesis',
            ],
            // Biblioteca de tesis también para docentes y estudiantes: consultan y piden préstamos (2026-11-11)
            'DOC' => ['reportecalificaciones', 'bibliotecatesis'],
            'EST' => ['historialnotaestudiante', 'historialmodulosestudiante', 'historialreciboestudiante', 'misordenespago', 'misrequisitos', 'miscertificados', 'bibliotecatesis'],
        ];

        // Carga rápida de pagos: Secretaría la abre solo si el ADM no la bloqueó (botón
        // "Secretaría" en la misma página; tabla configuracion). Sin el valor: habilitada.
        const CLAVE_PAGOS_RAPIDOS_SEC = 'PAGOS_RAPIDOS_SECRETARIA';

        /**
         * ¿Secretaría puede usar la Carga rápida de pagos? (2026-12-11)
         */
        public static function PagosRapidosSecretaria()
        {
            require_once __DIR__ . '/../modelos/configuracion.modelo.php';
            return (string) ConfiguracionModelo::Obtener(self::CLAVE_PAGOS_RAPIDOS_SEC, '1') === '1';
        }

        // Certificados (Registro de documentos y la pantalla de cada certificado): Secretaría
        // entra solo si el ADM la habilita (botón "Secretaría" en Certificados; tabla
        // configuracion). Sin el valor: bloqueada, como estaba antes (2026-12-17).
        const CLAVE_CERTIFICADOS_SEC = 'CERTIFICADOS_SECRETARIA';
        const PAGINAS_CERTIFICADOS = [
            'registrodocumentos', 'certificadocalificaciones', 'certificadohistorialacademico',
            'certificadoaprobacionmonografia', 'certificadomediomagnetico', 'certificadorevision',
            'certificadotramite',
        ];

        /**
         * ¿Secretaría puede usar Certificados? (2026-12-17)
         */
        public static function CertificadosSecretaria()
        {
            require_once __DIR__ . '/../modelos/configuracion.modelo.php';
            return (string) ConfiguracionModelo::Obtener(self::CLAVE_CERTIFICADOS_SEC, '0') === '1';
        }

        /**
         * ¿El tipo de usuario puede abrir esa página?
         */
        public static function PuedeVerPagina($tipo, $enlace)
        {
            if (in_array($enlace, self::PAGINAS_COMUNES, true)) {
                return true;
            }
            if (isset(self::PAGINAS_EXCLUSIVAS[$enlace])) {
                return $tipo === self::PAGINAS_EXCLUSIVAS[$enlace];
            }
            if ($tipo === 'ADM') {
                // El ADM ve todo lo del personal; las páginas del estudiante no le sirven (Mis
                // calificaciones solo carga las notas del estudiante con sesión: al personal no le muestra nada)
                return !in_array($enlace, self::PAGINAS_POR_ROL['EST'], true) || $enlace === 'bibliotecatesis';
            }
            if ($tipo === 'SEC' && $enlace === 'pagosrapidos') {
                return self::PagosRapidosSecretaria();
            }
            if ($tipo === 'SEC' && in_array($enlace, self::PAGINAS_CERTIFICADOS, true)) {
                return self::CertificadosSecretaria();
            }
            return in_array($enlace, self::PAGINAS_POR_ROL[$tipo] ?? [], true);
        }

        public function EnlacesControlador()
        {
            if (isset($_GET["action"]))
            {
                $enlace = $_GET["action"];
            }
            else
            {
                $enlace = "index";
            }

            if (session_status() === PHP_SESSION_NONE) {
                session_start();
            }
            // Si al personal le cambiaron el rol o lo dieron de baja, la sesión se cierra
            // (la vista lo manda al login) y al volver a ingresar entra con el rol nuevo
            require_once __DIR__ . '/../core/sesion-vigente.php';
            SesionPersonalVigente();

            // Con sesión iniciada, cada rol solo abre sus páginas; si escribe otra
            // URL a mano se le muestra el panel. (Sin sesión, cada vista ya manda al login.)
            $tipoSesion = $_SESSION['Tipo'] ?? '';
            if (!empty($_SESSION['Validar']) && $tipoSesion !== '' && !self::PuedeVerPagina($tipoSesion, $enlace)) {
                $enlace = isset(self::PAGINAS_EXCLUSIVAS[$enlace]) ? '404' : 'panel';
            }

            $respuesta = EnlacesModelos::EnlacesModelo($enlace);
            include $respuesta;

        }
    }
