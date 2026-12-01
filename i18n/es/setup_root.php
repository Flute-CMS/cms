<?php

return [
    'meta' => [
        'title' => 'El sitio se abre desde la carpeta incorrecta',
        'html_lang' => 'es',
    ],
    'lang' => [
        'label' => 'Idioma',
        'names' => [
            'en' => 'English',
            'ru' => 'Русский',
            'uk' => 'Українська',
            'de' => 'Deutsch',
            'es' => 'Español',
            'fr' => 'Français',
            'pl' => 'Polski',
            'pt' => 'Português',
            'cs' => 'Čeština',
            'ja' => '日本語',
            'zh' => '中文',
            'bg' => 'Български',
            'sv' => 'Svenska',
            'uz' => 'Oʻzbekcha',
            'br' => 'Português (BR)',
        ],
    ],
    'api' => [
        'exists' => ':label ya existe y se dejó tal cual.',
        'no_dir' => 'Falta el directorio: :dir',
        'not_writable' => 'Sin permiso de escritura: :dir',
        'write_failed' => 'No se pudo escribir :label',
        'created' => ':label creado',
        'runtime_partial' => 'Algunos directorios fallaron: :list',
        'runtime_detail' => 'creados: :created, corregidos: :fixed',
        'runtime_ok_skip' => 'Todos los directorios de ejecución ya existen y tienen permiso de escritura',
        'runtime_created' => 'creados: :list',
        'runtime_perms' => 'permisos: :list',
        'no_fixes' => 'No se seleccionó ninguna acción.',
        'unknown_fix' => 'Corrección desconocida: :id',
        'not_implemented' => 'No implementado',
        'skip_suffix' => ' (omitido)',
        'ok_suffix' => ':id: ok',
        'skip_id' => ':id: omitido',
        'err_id' => ':id: error',
    ],
    'ui' => [
        'h1' => 'El sitio se abre desde la carpeta incorrecta',
        'lead' => 'El servidor web sirve la raíz del proyecto. Debería servir la carpeta public.',
        'root_label' => 'Raíz del sitio',
        'now' => 'El servidor ahora sirve',
        'copy' => 'Copiar',
        'check_root_w' => 'la raíz del proyecto tiene permiso de escritura',
        'check_public_w' => 'public/ tiene permiso de escritura',
        'check_htaccess' => '.htaccess redirige a public/',
        'universal_btn' => 'Ejecutar el sitio desde aquí',
        'universal_d' => 'El sitio arranca de inmediato, sin cambiar la configuración del servidor. Las carpetas cerradas siguen cerradas. Aun así, establecer public como raíz del sitio sigue siendo la mejor opción. Esta página permanece en ?flute_setup=1.',
        'universal_unsafe' => 'Este servidor entrega los archivos de la carpeta storage a cualquiera que los solicite. Si el sitio se ejecuta desde aquí, los registros y las copias de seguridad se pueden descargar. Establece la carpeta public como raíz del sitio.',
        'bridge_done' => 'Listo. Abriendo el sitio…',
        'bridge_no_app' => 'La aplicación no está instalada: falta vendor o public/index.php. Ejecuta composer install primero.',
        'fix_btn' => 'Corregir automáticamente',
        'fix_d' => 'Flute crea los archivos que faltan en la carpeta del proyecto. Los archivos existentes no se sobrescriben.',
        'restart_d' => 'Detén el servidor con Ctrl+C y vuelve a iniciarlo con la carpeta public.',
        'check_again' => 'Comprobar de nuevo',
        'tools_title' => 'Crear archivos auxiliares',
        'tools_sub' => 'Los archivos se colocan en la carpeta del proyecto. Los archivos existentes no se sobrescriben y la configuración del servidor no se modifica.',
        'tools_none' => 'Nada que crear: los archivos ya existen o la carpeta no tiene permiso de escritura.',
        'apply_selected' => 'Crear seleccionados',
        'already' => 'ya existe',
        'no_perms' => 'sin permiso de escritura',
        'select_one' => 'Selecciona al menos un archivo.',
        'applying' => 'Procesando…',
        'reloading' => 'Recargando…',
        'request_fail' => 'La solicitud falló. Inténtalo de nuevo.',
        'done' => 'Hecho.',
        'error' => 'Algo salió mal.',
        'warn_htaccess' => 'El .htaccess en la raíz del proyecto ya apunta a public, pero el servidor lo ignora. Activa mod_rewrite y AllowOverride All, o establece public como raíz del sitio.',
        'warn_ext' => 'Faltan extensiones de PHP: :list. Actívalas en el panel de hosting o en php.ini.',
        'guide_over' => 'Cómo cambiar la raíz del sitio',
        'guide_change' => 'Otro servidor',
        'guide_pick' => 'Elige un servidor',
        'guide_general' => 'Cualquier servidor',
        'g_open' => 'Abre la configuración del sitio en el panel',
        'g_field' => 'Introduce esta ruta en :field',
        'g_save' => 'Guarda y pulsa «Comprobar de nuevo»',
        'g_file' => 'Abre la configuración del servidor',
        'g_code' => 'Establece la carpeta public como raíz',
        'g_restart' => 'Reinicia el servidor',
        'g_cli_stop' => 'Detén el servidor con Ctrl+C',
        'g_cli_run' => 'Inícialo con la carpeta public',
    ],
    'fixes' => [
        'root_htaccess' => [
            'label' => '.htaccess en la raíz del proyecto',
            'desc' => 'Para Apache y LiteSpeed: envía las solicitudes a public',
        ],
        'root_webconfig' => [
            'label' => 'web.config',
            'desc' => 'Para IIS: envía las solicitudes a public',
        ],
        'public_htaccess' => [
            'label' => 'public/.htaccess',
            'desc' => 'Reglas de direcciones dentro de public',
        ],
        'runtime_dirs' => [
            'label' => 'Carpetas de trabajo',
            'desc' => 'storage y public/uploads, con permisos de escritura',
        ],
        'nginx_snippet' => [
            'label' => 'Ejemplo de configuración de Nginx',
            'desc' => 'El archivo flute.nginx.conf.example. No se aplica por sí solo',
        ],
        'caddy_snippet' => [
            'label' => 'Ejemplo de Caddyfile',
            'desc' => 'El archivo flute.Caddyfile.example. No se aplica por sí solo',
        ],
        'router_php' => [
            'label' => 'router.php',
            'desc' => 'Para php -S cuando no se puede establecer la carpeta public',
        ],
    ],
    'servers' => [
        'apache' => [
            'label' => 'Apache',
            'desc' => 'El más común; admite .htaccess',
            'restart' => 'Reinicia Apache desde el panel de :stack',
            'restart_linux' => 'sudo systemctl restart apache2   # Debian/Ubuntu
sudo systemctl restart httpd    # RHEL/CentOS',
        ],
        'nginx' => [
            'label' => 'Nginx',
            'desc' => 'nginx.conf o sites-available',
            'restart' => 'sudo nginx -t && sudo systemctl reload nginx',
            'restart_win' => 'nginx -s reload',
        ],
        'iis' => [
            'label' => 'IIS',
            'desc' => 'Windows Server, Administrador de IIS',
            'file' => 'Administrador de IIS → Sitios → Configuración básica → Ruta física',
            'restart' => 'iisreset',
        ],
        'caddy' => [
            'label' => 'Caddy',
            'desc' => 'Caddyfile',
            'restart' => 'sudo systemctl reload caddy',
        ],
        'litespeed' => [
            'label' => 'LiteSpeed',
            'desc' => 'Consola WebAdmin / OpenLiteSpeed',
            'file' => 'WebAdmin → Hosts virtuales → General → Raíz de documentos',
            'restart' => 'sudo systemctl restart lsws',
        ],
        'php' => [
            'label' => 'PHP integrado',
            'desc' => 'php -S para desarrollo local',
            'file' => 'Comando de inicio (terminal en la raíz del proyecto)',
            'restart' => 'Detén el servidor (Ctrl+C) y vuelve a iniciarlo con -t public',
        ],
        'unknown' => [
            'label' => 'Otro',
            'desc' => 'Desconocido o no está en la lista',
            'file' => 'Configuración de tu servidor web (host virtual)',
            'code' => 'Establece la raíz del host virtual en:
:path',
            'restart' => 'Reinicia el servidor web después de guardar la configuración',
        ],
    ],
    'stack_hints' => [
        'docker' => 'Docker: apunta el servidor web a /public en compose y reconstruye el contenedor.',
        'openserver' => 'Open Server: dominio → carpeta raíz → establece …/public (no la raíz del CMS).',
        'laragon' => 'Laragon: Menú → Apache/Nginx → sites → Document Root → …/public',
        'xampp' => 'XAMPP: httpd-vhosts.conf → DocumentRoot a …/public + AllowOverride All',
        'wamp' => 'Wamp: Virtual Hosts → Document Root → …/public',
        'mamp' => 'MAMP: Hosts → Document Root → …/public',
    ],
    'panel_common' => [
        'default_notes' => [
            0 => 'Como en Laravel: el servidor web debe servir solo la carpeta public, no la raíz del proyecto.',
            1 => 'En el panel normalmente basta con cambiar el document root; rara vez hace falta editar nginx/apache a mano.',
            2 => 'Tras cambiar la raíz, guarda el sitio. El panel regenera la configuración del servidor por sí solo.',
        ],
        'php_value' => ':php+ (se prefiere 8.3 si está disponible)',
        'generic_name' => 'Panel de hosting',
        'generic_hint' => 'En el panel del sitio cambia Document Root / directorio raíz a :path',
        'generic_crumbs' => [
            0 => 'Sitios',
            1 => 'tu dominio',
            2 => 'Ajustes',
        ],
        'generic_root' => 'Document Root (directorio raíz)',
        'generic_php' => 'Versión de PHP',
        'generic_ext' => 'Extensiones de PHP',
        'generic_notes' => [
            0 => 'Busca un campo como Document Root, Directorio del sitio web, Directorio de ejecución, Ruta pública.',
            1 => 'El valor debe terminar en /public.',
        ],
    ],
    'panels' => [
        'fastpanel' => [
            'hint' => 'FASTPANEL: sitios → sitio → Ajustes → Directorio del sitio → Subdirectorio → public',
            'crumbs' => [
                0 => 'Sitios',
                1 => 'tu dominio',
                2 => 'Ajustes',
                3 => 'Directorio del sitio',
            ],
            'root_label' => 'Subdirectorio',
            'php_label' => 'PHP → versión para el sitio',
            'ext_label' => 'PHP → extensiones',
            'notes' => [
                0 => 'Sitio → Ajustes → pestaña «Directorio del sitio»: pon «Subdirectorio» en public.',
                1 => 'Sitio → Ajustes → pestaña «Backend (PHP, proxy inverso, etc.)»: el handler PHP-FPM y versión ≥ :php.',
            ],
        ],
        'plesk' => [
            'hint' => 'Plesk: Sitios web y dominios → dominio → Configuración de hosting → Document root → :path',
            'crumbs' => [
                0 => 'Sitios web y dominios',
                1 => 'dominio',
                2 => 'Hosting y DNS',
                3 => 'Configuración de hosting',
            ],
            'root_label' => 'Document root',
            'php_label' => 'Versión de PHP',
            'ext_label' => 'Ajustes / extensiones de PHP',
            'notes' => [
                0 => 'Configuración de hosting → Document root: elige la carpeta public (o escribe …/public).',
                1 => 'PHP: «Aplicación FPM servida por nginx» (o Apache+FPM) y versión ≥ :php.',
                2 => 'No configures open_basedir tan restrictivo que deje fuera storage/ y vendor/.',
            ],
        ],
        'cpanel' => [
            'hint' => 'cPanel: Dominios → dominio → Document Root → :path',
            'crumbs' => [
                0 => 'Dominios',
                1 => 'tu dominio / subdominio',
                2 => 'Document Root',
            ],
            'root_label' => 'Document Root',
            'php_label' => 'Seleccionar versión de PHP (MultiPHP / Selector de CloudLinux)',
            'ext_label' => 'Extensiones en Seleccionar versión de PHP',
            'notes' => [
                0 => 'Dominios → lápiz junto a Document Root → establece …/public (no la raíz del CMS en public_html).',
                1 => 'Si el dominio principal no puede cambiar de raíz, coloca el CMS por encima de public_html y mapea public_html = public, o usa un subdominio con Document Root = …/public.',
                2 => 'Seleccionar versión de PHP → Extensiones: activa los módulos necesarios; evita PHP 7 antiguo.',
            ],
        ],
        'directadmin' => [
            'hint' => 'DirectAdmin: Configuración de dominio → Document Root → :path',
            'crumbs' => [
                0 => 'Administrador de cuentas',
                1 => 'Configuración de dominio',
                2 => 'dominio',
            ],
            'root_label' => 'Document Root / ruta de public_html',
            'php_label' => 'Selector de versión de PHP',
            'ext_label' => 'Extensiones de PHP (CustomBuild / Ajustes de PHP)',
            'notes' => [
                0 => 'Mejor crea un dominio/subdominio con Document Root ya en …/public.',
                1 => 'PHP-FPM + versión ≥ :php en Ajustes de PHP.',
            ],
        ],
        'ispmanager' => [
            'hint' => 'ISPmanager: WWW → Dominios WWW → Directorio → :path',
            'crumbs' => [
                0 => 'WWW',
                1 => 'Dominios WWW',
                2 => 'dominio',
                3 => 'Editar',
            ],
            'root_label' => 'Directorio raíz / Directorio',
            'php_label' => 'Versión de PHP / modo (PHP-FPM)',
            'ext_label' => 'Ajustes de PHP → módulos',
            'notes' => [
                0 => 'Como en las guías de Laravel para ISPmanager: directorio del sitio = public, modo PHP = PHP-FPM (Nginx + PHP-FPM).',
                1 => 'Al crear el dominio, establece …/public como directorio raíz de inmediato.',
                2 => 'Composer/CLI, si es necesario, ejecútalo desde la raíz del proyecto (un nivel por encima de public).',
            ],
        ],
        'hestia' => [
            'hint' => 'HestiaCP: Web → Editar → Document root personalizado → :path',
            'crumbs' => [
                0 => 'Web',
                1 => 'dominio',
                2 => 'Editar',
            ],
            'root_label' => 'Document root personalizado / Document Root',
            'php_label' => 'Plantilla de backend / versión de PHP',
            'ext_label' => 'Módulos de PHP',
            'notes' => [
                0 => 'Editar dominio → activar Document root personalizado → Directorio = public (o ruta completa …/public).',
                1 => 'Backend: PHP-FPM ≥ :php.',
            ],
        ],
        'vesta' => [
            'hint' => 'VestaCP: Web → Editar dominio → Document Root → :path',
            'crumbs' => [
                0 => 'Web',
                1 => 'dominio',
                2 => 'Editar',
            ],
            'root_label' => 'Document Root',
            'php_label' => 'Versión de PHP / plantilla',
            'ext_label' => 'Módulos de PHP',
            'notes' => [
                0 => 'Establece Document Root en …/public y guarda. La configuración del servidor se actualiza sola.',
            ],
        ],
        'aapanel' => [
            'hint' => 'aaPanel: Sitio web → Ajustes → Directorio de ejecución / directorio del sitio → public',
            'crumbs' => [
                0 => 'Sitio web',
                1 => 'Ajustes',
                2 => 'Directorio del sitio',
            ],
            'root_label' => 'Directorio del sitio web + Directorio de ejecución',
            'php_label' => 'Versión de PHP',
            'ext_label' => 'Tienda de aplicaciones / extensiones de PHP',
            'notes' => [
                0 => 'Directorio del sitio web = raíz del CMS; Directorio de ejecución = /public (patrón típico de Laravel en aaPanel).',
                1 => 'O establece el Directorio del sitio web directamente en …/public.',
                2 => 'Tienda de software → PHP → Instalar extensiones: intl, fileinfo, pdo, zip, gmp, bcmath…',
            ],
        ],
        'cyberpanel' => [
            'hint' => 'CyberPanel: Sitios web → Gestionar → Cambiar raíz → :path',
            'crumbs' => [
                0 => 'Sitios web',
                1 => 'Lista de sitios web',
                2 => 'Gestionar',
                3 => 'Rewrite / Ruta',
            ],
            'root_label' => 'Document Root',
            'php_label' => 'Versión de PHP (Seleccionar PHP)',
            'ext_label' => 'Extensiones de PHP (LiteSpeed / lsphp)',
            'notes' => [
                0 => 'Gestionar → Cambiar Document Root a …/public.',
                1 => 'Seleccionar PHP → lsphp ≥ :php.',
            ],
        ],
        'cloudpanel' => [
            'hint' => 'CloudPanel: Sitios → Directorio raíz → :path',
            'crumbs' => [
                0 => 'Sitios',
                1 => 'sitio',
                2 => 'Ajustes',
            ],
            'root_label' => 'Directorio raíz',
            'php_label' => 'Versión de PHP',
            'ext_label' => 'Extensiones de PHP',
            'notes' => [
                0 => 'Directorio raíz = …/public (CloudPanel genera el vhost).',
                1 => 'Versión de PHP ≥ :php con las extensiones necesarias en los ajustes del sitio.',
            ],
        ],
        'ispconfig' => [
            'hint' => 'ISPConfig: Sitios → Sitio web → Document root → :path',
            'crumbs' => [
                0 => 'Sitios',
                1 => 'Sitio web',
                2 => 'Opciones / Básico',
            ],
            'root_label' => 'Raíz del documento',
            'php_label' => 'Versión de PHP / PHP-FPM',
            'ext_label' => 'Ajustes de PHP',
            'notes' => [
                0 => 'Raíz del documento → …/public, PHP-FPM activo. Sin configuraciones que editar.',
            ],
        ],
        'cwp' => [
            'hint' => 'CWP: Dominios → Raíz del documento → :path',
            'crumbs' => [
                0 => 'Dominios',
                1 => 'Listar dominios',
                2 => 'Editar',
            ],
            'root_label' => 'Raíz del documento',
            'php_label' => 'Selector de PHP',
            'ext_label' => 'Módulos de PHP',
            'notes' => [
                0 => 'Raíz del documento → …/public, Selector de PHP ≥ :php.',
            ],
        ],
        'webmin' => [
            'hint' => 'Virtualmin: Configurar sitio web → Raíz del documento → :path',
            'crumbs' => [
                0 => 'Virtualmin',
                1 => 'Servicios',
                2 => 'Configurar sitio web',
            ],
            'root_label' => 'Raíz del documento',
            'php_label' => 'Versión de PHP / Modo de ejecución',
            'ext_label' => 'Configuración de PHP',
            'notes' => [
                0 => 'Configurar sitio web → Raíz del documento = …/public; modo PHP-FPM.',
            ],
        ],
        'runcloud' => [
            'hint' => 'RunCloud: Aplicación web → Ruta pública → public',
            'crumbs' => [
                0 => 'Aplicaciones web',
                1 => 'app',
                2 => 'Ajustes',
            ],
            'root_label' => 'Ruta pública',
            'php_label' => 'Versión de PHP',
            'ext_label' => 'Extensiones de PHP',
            'notes' => [
                0 => 'Como Laravel en RunCloud: raíz de la app = raíz del CMS, Ruta pública = public.',
                1 => 'No dejes la Raíz del documento en la raíz del repositorio sin Ruta pública.',
            ],
        ],
        'serverpilot' => [
            'hint' => 'ServerPilot: Apps → carpeta pública → public',
            'crumbs' => [
                0 => 'Apps',
                1 => 'app',
                2 => 'Ajustes',
            ],
            'root_label' => 'Raíz de la app / carpeta pública',
            'php_label' => 'Versión de PHP',
            'ext_label' => 'Extensiones de PHP',
            'notes' => [
                0 => 'Carpeta pública = public (estándar para apps tipo Laravel).',
            ],
        ],
        'froxlor' => [
            'hint' => 'Froxlor: Dominios → Raíz del documento → :path',
            'crumbs' => [
                0 => 'Dominios',
                1 => 'dominio',
                2 => 'Ajustes',
            ],
            'root_label' => 'Raíz del documento',
            'php_label' => 'Configuración de PHP',
            'ext_label' => 'Extensiones de PHP',
            'notes' => [
                0 => 'Raíz del documento = …/public.',
            ],
        ],
        'brainycp' => [
            'hint' => 'BrainyCP: WWW → Raíz del documento → :path',
            'crumbs' => [
                0 => 'WWW',
                1 => 'dominio',
                2 => 'Ajustes',
            ],
            'root_label' => 'Raíz del documento',
            'php_label' => 'Versión de PHP',
            'ext_label' => 'Módulos de PHP',
            'notes' => [
                0 => 'Raíz del documento = …/public, PHP ≥ :php.',
            ],
        ],
    ],
    'docs' => [
        'nav_help' => 'Ayuda',
        'nav_check' => 'Comprobación del servidor',
        'nav_diag' => 'Diagnóstico',
        'nav_docs' => 'Documentación',
        'nav_community' => 'Comunidad',
        'nav_support' => 'Contactar con soporte',
        'help_title' => '¿Necesitas ayuda?',
        'help_text' => 'Si esta guía no te ha ayudado, contacta con el soporte.',
        'help_btn' => 'Contactar con soporte',
        'crumb_docs' => 'Documentación',
        'crumb_root' => 'Raíz del documento',
        'tag_shared' => 'Alojamiento compartido',
        'tag_vhost' => 'Host virtual',
        'tag_windows' => 'Windows Server',
        'tag_local' => 'Desarrollo local',
        'tag_container' => 'Contenedor',
        'qa_title' => 'Acciones rápidas',
        'qa_fix' => 'Corrección automática',
        'qa_fix_d' => 'Flute intentará crear archivos auxiliares en el proyecto',
        'qa_guide' => 'Guía paso a paso',
        'qa_guide_d' => 'Pasos detallados con capturas de pantalla',
        'qa_copy' => 'Copiar mensaje',
        'qa_copy_d' => 'Para el soporte del hosting / equipo técnico',
        'pick_title' => 'Elige tu tipo de servidor',
        'pick_sub' => 'La guía se adaptará al panel o stack que uses.',
        'pick_hint' => '¿No sabes qué elegir?',
        'pick_auto' => 'Detectar automáticamente',
        'checklist_title' => 'Lista de comprobación de la raíz del documento',
        'checklist_sub' => 'Completa los pasos en orden. Unos 2–3 minutos.',
        'checklist_note' => 'Tras guardar los cambios, el servidor puede tardar unos segundos en aplicarlos.',
        'status_done' => 'Hecho',
        'status_fail' => 'Requiere atención',
        'status_progress' => 'En curso',
        'status_wait' => 'En espera',
        'back_hub' => 'Todos los servidores',
        'step_n' => 'Paso :n de :total',
        'finish' => 'Finalizar y comprobar el sitio',
        'tip_path' => 'La ruta debe terminar en public:',
        'php_hint' => '8.2+',
        'shot_login_title' => 'Inicia sesión en :panel',
        'shot_root_title' => 'Establece la raíz del documento en public',
        'shot_save_title' => 'Guardar cambios',
        'shot_save_d' => 'Haz clic en Guardar y espera unos segundos.',
        'shot_check_title' => 'Abre tu sitio web',
        'shot_check_d' => 'Esta página de configuración debería desaparecer si la raíz del documento es correcta.',
        'check' => [
            1 => [
                't' => 'Detectar servidor',
                'd' => 'Tipo de servidor detectado',
            ],
            2 => [
                't' => 'Obtener ruta',
                'd' => 'la ruta public está lista para copiar',
            ],
            3 => [
                't' => 'Abrir panel de hosting',
                'd' => 'Inicia sesión y abre la configuración del sitio',
            ],
            4 => [
                't' => 'Cambiar la raíz del documento',
                'd' => 'Apúntala a la carpeta public',
            ],
            5 => [
                't' => 'Guardar cambios',
                'd' => 'Haz clic en Guardar en el panel',
            ],
            6 => [
                't' => 'Verificar sitio',
                'd' => 'Recarga y confirma que el sitio funciona',
            ],
        ],
        'steps' => [
            'generic' => [
                1 => [
                    't' => 'Inicia sesión en el panel',
                    'd' => 'Abre el panel de control de tu hosting en el navegador.',
                ],
                2 => [
                    't' => 'Abre Dominios / Sitios',
                    'd' => 'Busca la sección que lista tus sitios web o dominios.',
                ],
                3 => [
                    't' => 'Abre el dominio',
                    'd' => 'Selecciona el dominio y haz clic en Gestionar / Editar / Configuración.',
                ],
                4 => [
                    't' => 'Cambiar la raíz del documento',
                    'd' => 'Establece la carpeta raíz en :path',
                ],
                5 => [
                    't' => 'Guardar cambios',
                    'd' => 'Haz clic en Guardar y espera unos segundos.',
                ],
                6 => [
                    't' => 'Comprueba el sitio',
                    'd' => 'Vuelve aquí y haz clic en «Comprobar de nuevo». Esta página debería desaparecer.',
                ],
            ],
            'cpanel' => [
                1 => [
                    't' => 'Inicia sesión en cPanel',
                    'd' => 'Abre el panel de cPanel desde tu proveedor de hosting.',
                ],
                2 => [
                    't' => 'Ve a Dominios',
                    'd' => 'Busca Dominios (o Dominios adicionales / Subdominios).',
                ],
                3 => [
                    't' => 'Abre el dominio',
                    'd' => 'En la lista, haz clic en Gestionar junto a tu dominio.',
                ],
                4 => [
                    't' => 'Cambia la raíz del documento',
                    'd' => 'Establece la raíz del documento en :path (debe terminar en public).',
                ],
                5 => [
                    't' => 'Guardar',
                    'd' => 'Guarda la configuración del dominio.',
                ],
                6 => [
                    't' => 'Verificar',
                    'd' => 'Recarga el sitio. Esta página de error debería haber desaparecido.',
                ],
            ],
            'ispmanager' => [
                1 => [
                    't' => 'Inicia sesión en ISPmanager',
                    'd' => 'Abre ISPmanager en el navegador.',
                ],
                2 => [
                    't' => 'WWW → Dominios WWW',
                    'd' => 'Abre la lista de sitios web.',
                ],
                3 => [
                    't' => 'Edita el dominio',
                    'd' => 'Selecciona el dominio y abre la configuración.',
                ],
                4 => [
                    't' => 'Directorio raíz',
                    'd' => 'Establece el directorio del sitio en :path',
                ],
                5 => [
                    't' => 'Guardar',
                    'd' => 'Guarda y aplica los cambios.',
                ],
                6 => [
                    't' => 'Verificar',
                    'd' => 'Recarga el sitio y confirma que funciona.',
                ],
            ],
            'plesk' => [
                1 => [
                    't' => 'Inicia sesión en Plesk',
                    'd' => 'Abre el panel de Plesk.',
                ],
                2 => [
                    't' => 'Sitios web y dominios',
                    'd' => 'Abre la lista de dominios.',
                ],
                3 => [
                    't' => 'Configuración de hosting',
                    'd' => 'Abre la configuración de hosting del dominio.',
                ],
                4 => [
                    't' => 'Raíz del documento',
                    'd' => 'Establece la raíz del documento en :path',
                ],
                5 => [
                    't' => 'Aplicar / Aceptar',
                    'd' => 'Guarda la configuración de hosting.',
                ],
                6 => [
                    't' => 'Verificar',
                    'd' => 'Recarga el sitio.',
                ],
            ],
            'fastpanel' => [
                1 => [
                    't' => 'Inicia sesión en FASTPANEL',
                    'd' => 'Abre FASTPANEL en el navegador.',
                ],
                2 => [
                    't' => 'Sitios',
                    'd' => 'Abre la lista de sitios.',
                ],
                3 => [
                    't' => 'Configuración del sitio',
                    'd' => 'Abre Configuración → Básica del sitio.',
                ],
                4 => [
                    't' => 'Raíz del documento',
                    'd' => 'Establece «Document root / Корневая директория» en :path',
                ],
                5 => [
                    't' => 'Guardar',
                    'd' => 'Guarda la configuración del sitio.',
                ],
                6 => [
                    't' => 'Verificar',
                    'd' => 'Recarga el sitio.',
                ],
            ],
            'directadmin' => [
                1 => [
                    't' => 'Inicia sesión en DirectAdmin',
                    'd' => 'Abre DirectAdmin.',
                ],
                2 => [
                    't' => 'Configuración del dominio',
                    'd' => 'Abre Gestor de cuentas → Configuración del dominio.',
                ],
                3 => [
                    't' => 'Selecciona el dominio',
                    'd' => 'Abre el dominio que quieres corregir.',
                ],
                4 => [
                    't' => 'Raíz del documento',
                    'd' => 'Apunta la raíz del documento a :path',
                ],
                5 => [
                    't' => 'Guardar',
                    'd' => 'Guardar la configuración del dominio.',
                ],
                6 => [
                    't' => 'Verificar',
                    'd' => 'Recargar el sitio.',
                ],
            ],
            'apache' => [
                1 => [
                    't' => 'Abrir la configuración de Apache',
                    'd' => 'Edita el host virtual (httpd.conf / sites-available).',
                ],
                2 => [
                    't' => 'Buscar DocumentRoot',
                    'd' => 'Localiza DocumentRoot y Directory para este sitio.',
                ],
                3 => [
                    't' => 'Establecer la ruta a public',
                    'd' => 'DocumentRoot debe ser :path',
                ],
                4 => [
                    't' => 'AllowOverride',
                    'd' => 'Establece AllowOverride All para ese Directory si usas .htaccess.',
                ],
                5 => [
                    't' => 'Reiniciar Apache',
                    'd' => 'Reinicia o recarga Apache.',
                ],
                6 => [
                    't' => 'Verificar',
                    'd' => 'Recarga el sitio en el navegador.',
                ],
            ],
            'nginx' => [
                1 => [
                    't' => 'Abrir la configuración de nginx',
                    'd' => 'Edita el bloque server de este sitio.',
                ],
                2 => [
                    't' => 'Buscar root',
                    'd' => 'Localiza la directiva root.',
                ],
                3 => [
                    't' => 'Establecer root a public',
                    'd' => 'root debe ser :path',
                ],
                4 => [
                    't' => 'Ubicación de PHP',
                    'd' => 'Mantén fastcgi SCRIPT_FILENAME apuntando al index.php de public.',
                ],
                5 => [
                    't' => 'Recargar nginx',
                    'd' => 'nginx -t && systemctl reload nginx',
                ],
                6 => [
                    't' => 'Verificar',
                    'd' => 'Recarga el sitio.',
                ],
            ],
            'iis' => [
                1 => [
                    't' => 'Abrir el Administrador de IIS',
                    'd' => 'Inicia el Administrador de Internet Information Services.',
                ],
                2 => [
                    't' => 'Seleccionar el sitio',
                    'd' => 'Elige tu sitio web en Sitios.',
                ],
                3 => [
                    't' => 'Configuración básica',
                    'd' => 'Abre Configuración básica → Ruta física.',
                ],
                4 => [
                    't' => 'Establecer la ruta física',
                    'd' => 'Apúntala a :path',
                ],
                5 => [
                    't' => 'Aplicar',
                    'd' => 'Guarda y ejecuta iisreset si es necesario.',
                ],
                6 => [
                    't' => 'Verificar',
                    'd' => 'Recarga el sitio.',
                ],
            ],
            'laragon' => [
                1 => [
                    't' => 'Abrir Laragon',
                    'd' => 'Abre la aplicación de bandeja del menú de Laragon.',
                ],
                2 => [
                    't' => 'Sitios / Menú',
                    'd' => 'Abre Apache/Nginx → sitios o el menú del proyecto.',
                ],
                3 => [
                    't' => 'Document Root',
                    'd' => 'Establece Document Root en la carpeta public.',
                ],
                4 => [
                    't' => 'Ruta',
                    'd' => 'Usa :path',
                ],
                5 => [
                    't' => 'Recargar servicios',
                    'd' => 'Recarga Apache/Nginx desde Laragon.',
                ],
                6 => [
                    't' => 'Verificar',
                    'd' => 'Abre de nuevo la URL del sitio.',
                ],
            ],
            'openserver' => [
                1 => [
                    't' => 'Abrir OpenServer',
                    'd' => 'Abre el panel de control de Open Server.',
                ],
                2 => [
                    't' => 'Dominios',
                    'd' => 'Abre la configuración de dominios de este proyecto.',
                ],
                3 => [
                    't' => 'Carpeta raíz',
                    'd' => 'Establece la carpeta raíz del sitio.',
                ],
                4 => [
                    't' => 'Usa public',
                    'd' => 'La raíz debe ser :path',
                ],
                5 => [
                    't' => 'Guardar y reiniciar',
                    'd' => 'Guarda y reinicia los módulos del servidor.',
                ],
                6 => [
                    't' => 'Verificar',
                    'd' => 'Recarga el sitio.',
                ],
            ],
            'xampp' => [
                1 => [
                    't' => 'Abrir la configuración de XAMPP',
                    'd' => 'Edita httpd-vhosts.conf (o usa una interfaz de vhosts).',
                ],
                2 => [
                    't' => 'Encuentra el vhost',
                    'd' => 'Localiza el VirtualHost de este sitio.',
                ],
                3 => [
                    't' => 'DocumentRoot',
                    'd' => 'Establece DocumentRoot en :path',
                ],
                4 => [
                    't' => 'AllowOverride',
                    'd' => 'AllowOverride All dentro de Directory.',
                ],
                5 => [
                    't' => 'Reinicia Apache',
                    'd' => 'Reinicia Apache desde el panel de control de XAMPP.',
                ],
                6 => [
                    't' => 'Verificar',
                    'd' => 'Recarga el sitio.',
                ],
            ],
            'docker' => [
                1 => [
                    't' => 'Abre la configuración de compose / imagen',
                    'd' => 'Localiza dónde se define el document root del servidor web.',
                ],
                2 => [
                    't' => 'Apunta a public',
                    'd' => 'Monta o establece la raíz en el directorio public.',
                ],
                3 => [
                    't' => 'Ruta',
                    'd' => 'Dentro del contenedor suele ser /var/www/html/public o :path',
                ],
                4 => [
                    't' => 'Recompilar / recrear',
                    'd' => 'Recrea el contenedor para que se aplique el cambio.',
                ],
                5 => [
                    't' => 'Revisa los logs',
                    'd' => 'Asegúrate de que nginx/apache arranca sin errores.',
                ],
                6 => [
                    't' => 'Verificar',
                    'd' => 'Abre la URL del sitio.',
                ],
            ],
            'php' => [
                1 => [
                    't' => 'Abre una terminal',
                    'd' => 'Entra en la carpeta del proyecto (donde está este index.php).',
                ],
                2 => [
                    't' => 'Ejecuta con -t public',
                    'd' => 'php -S 127.0.0.1:8080 -t public',
                ],
                3 => [
                    't' => 'No sirvas la raíz del proyecto',
                    'd' => 'Sin -t public verás esta página de error.',
                ],
                4 => [
                    't' => 'Router opcional',
                    'd' => 'Si hace falta: php -S 127.0.0.1:8080 router.php',
                ],
                5 => [
                    't' => 'Abre la URL',
                    'd' => 'Visita http://127.0.0.1:8080',
                ],
                6 => [
                    't' => 'Verificar',
                    'd' => 'Esta página de configuración no debería aparecer.',
                ],
            ],
        ],
    ],
];
