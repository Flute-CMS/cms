<?php

return [
    'locked' => 'Este sitio ya está instalado, pero su configuración se ha sobrescrito. Restaura la carpeta config desde una copia de seguridad. Para instalarlo de cero, elimina el archivo storage/.installed.',
    'title' => 'Instalación de Flute',
    'error_back' => 'Volver a la configuración',
    'requirements' => [
        'installed' => 'instalado',
        'not_installed' => 'no instalado',
        'writable' => 'con permiso de escritura',
        'not_writable' => 'sin permiso de escritura',
    ],
    'common' => [
        'next' => 'Continuar',
        'back' => 'Atrás',
        'change' => 'Cambiar',
        'copy' => 'Copiar',
        'language' => 'Idioma de la instalación',
        'checking' => 'Comprobando',
        'lost' => 'El servidor no ha respondido. Comprueba tu conexión e inténtalo de nuevo.',
        'skip' => 'Omitir',
    ],
    'lang' => [
        'title' => 'Elige un idioma',
    ],
    'host' => [
        'title' => 'Dónde está alojado el sitio',
        'lead' => 'Te mostraremos dónde hacer clic en tu propio panel.',
        'detected' => 'Parece que es :panel. Si no lo es, elige el tuyo.',
        'own_hint' => 'sin panel, acceso por SSH',
        'unsure' => '¿No lo tienes claro? El enlace a tu panel está en el correo de tu proveedor de alojamiento.',
        'label' => 'Alojamiento',
    ],
    'check' => [
        'extensions' => 'Extensiones: :passed de :total',
        'folders' => 'Carpetas para archivos',
        'title' => 'El servidor necesita un ajuste',
        'lead' => 'Se han superado :passed de :total comprobaciones. El sitio no arrancará sin las demás.',
        'again' => 'Comprobar de nuevo',
        'still' => 'Aún no está corregido. Si acabas de cambiar los ajustes, espera un minuto: el alojamiento los aplica con cierto retraso.',
        'guide' => 'Cómo activar una extensión de PHP',
        'advice_title' => 'El servidor está listo, y puede ir más rápido',
        'advice_lead' => 'Nada de esto frena la instalación. Corrige lo que puedas mientras el panel del alojamiento está abierto, o continúa.',
        'advice_more' => 'También conviene corregir — esto no frena la instalación:',
        'advice_later' => 'Tras la instalación, la administración también comprueba la compresión y la caché en el sitio en línea y guarda esta lista en «Acerca del sistema».',
        'speed_guide' => 'Dónde acelerar el sitio',
        'ext' => [
            'title' => 'La extensión de PHP «:name» no está activada',
            'text' => 'Se activa en los ajustes de PHP de tu alojamiento.',
        ],
        'php' => [
            'title' => 'Se necesita PHP :name o posterior',
            'text' => 'El sitio funciona con PHP :current. La versión se cambia en los ajustes del sitio de tu alojamiento.',
        ],
        'dir' => [
            'title' => 'No se puede escribir en la carpeta «:name»',
            'text' => 'El sitio guarda archivos ahí. Haz que el usuario con el que funciona el sitio sea el propietario de esta carpeta.',
        ],
    ],
    'db' => [
        'title' => 'Conecta una base de datos',
        'lead' => 'El sitio guarda en ella los jugadores, las compras y los ajustes. Crear una base de datos en el panel de tu alojamiento lleva un minuto.',
        'kind' => 'Tipo de base de datos',
        'name' => 'Nombre de la base de datos',
        'user' => 'Usuario de la base de datos',
        'password' => 'Contraseña de la base de datos',
        'password_ph' => 'Pega la contraseña: la comprobamos nosotros',
        'owner_password' => 'Contraseña de la cuenta del propietario',
        'host' => 'Servidor de la base de datos',
        'port' => 'Puerto',
        'busy' => 'Comprobando la conexión',
        'saved' => 'La base de datos ya está conectada. No hace falta volver a escribir la contraseña.',
        'guide' => 'Dónde conseguir estos datos',
        'guide_note' => '¿No tienes acceso al panel? Tu proveedor de alojamiento envía estos mismos datos por correo después de crear la base de datos.',
        'prefix_note' => 'El panel añade «:prefix» delante del nombre de la base de datos y del usuario: escríbelos completos.',
        'ok' => [
            'empty' => 'Conectado: :server, la base de datos está vacía.',
            'used' => 'Conectado: :server. La base de datos ya tiene tablas (:count); el sitio añadirá las suyas junto a ellas.',
            'missing' => 'Conectado: :server. Todavía no existe la base de datos «:database»; la instalación la creará.',
        ],
        'err' => [
            'name' => 'El nombre de una base de datos solo puede contener letras latinas, números y guiones bajos.',
            'name_empty' => 'Escribe el nombre de la base de datos.',
            'user_empty' => 'Escribe el usuario de la base de datos.',
            'host' => 'La dirección del servidor de la base de datos tiene caracteres de más. Normalmente es localhost.',
            'port' => 'El puerto es un número: normalmente 3306 para MySQL y 5432 para PostgreSQL.',
            'driver' => 'La extensión de PHP «:driver» no está activada en el servidor; sin ella, el sitio no puede acceder a este tipo de base de datos.',
            'denied' => 'El usuario o la contraseña no han funcionado. Compruébalos en el panel de tu alojamiento, en la sección de bases de datos.',
            'unreachable' => 'El servidor de la base de datos no responde. Comprueba la dirección y el puerto: lo más habitual es localhost y 3306.',
            'no_access' => 'La contraseña es correcta, pero el usuario no tiene acceso a la base de datos «:database». Dale acceso en el panel de tu alojamiento.',
            'cannot_create' => 'No existe la base de datos «:database» y este usuario no puede crearla. Créala en el panel de tu alojamiento e inténtalo de nuevo.',
            'old' => ':server :current es demasiado antiguo. Se necesita la versión :required o posterior.',
            'taken' => 'Ya hay un sitio de Flute instalado en esta base de datos. Elige una base de datos vacía o elimina de ella las tablas antiguas.',
            'unknown' => 'No se ha podido conectar con la base de datos. Comprueba la dirección del servidor, el nombre de la base de datos, el usuario y la contraseña.',
        ],
    ],
    'you' => [
        'title' => 'Tú y tu sitio',
        'lead' => 'Con esta cuenta entrarás como propietario.',
        'email' => 'Correo electrónico',
        'password' => 'Contraseña',
        'password_ph' => 'Al menos 8 caracteres',
        'generate' => 'Generar',
        'site' => 'Nombre del sitio',
        'site_ph' => 'Por ejemplo, Arena Community',
        'login' => 'Nombre de usuario',
        'url' => 'Dirección del sitio',
        'timezone' => 'Zona horaria',
        'language' => 'Idioma del sitio',
        'key_ok' => 'La clave se ha guardado. El sitio se conectará cuando termine la instalación.',
        'key_bad' => 'La clave no ha funcionado. Cópiala otra vez desde tu cuenta de flute-cms.com.',
        'preview' => 'Un boceto de tu sitio. Se va completando a medida que respondes.',
        'owner' => 'propietario',
        'err' => [
            'email' => 'Revisa el correo electrónico: la dirección tiene un error.',
            'login' => 'El nombre de usuario tiene entre 6 y 20 letras latinas, números, puntos, guiones o guiones bajos.',
            'password' => 'La contraseña debe tener al menos 8 caracteres.',
            'name' => 'Escribe el nombre del sitio, de hasta 100 caracteres.',
            'url' => 'La dirección del sitio debe empezar por http:// o https://.',
            'timezone' => 'No se ha podido detectar la zona horaria.',
            'owner' => 'La cuenta del propietario ya existe. Introduce su contraseña para continuar la instalación.',
        ],
    ],
    'game' => [
        'title' => 'A qué juega tu comunidad',
        'lead' => 'Prepararemos un diseño y unas páginas ya listos para este juego. Podrás cambiarlos más adelante.',
        'database' => 'Base de datos',
        'owner' => 'Propietario',
        'install' => 'Instalar',
        'welcome' => 'Comunidad de :game',
        'none' => 'No hay conjuntos ya preparados. El sitio se instalará vacío; configura el diseño en Studio.',
    ],
    'key' => [
        'title' => 'Clave de Flute',
        'lead' => 'La clave de tu cuenta de flute-cms.com da acceso a las actualizaciones del motor y al catálogo de módulos. Puedes omitir este paso y añadir la clave más adelante en el panel de administración.',
        'label' => 'Clave',
        'mods_title' => 'Qué instalar junto con el sitio',
        'mods_wait' => 'Escribe la clave y te mostraremos los módulos que puedes instalar enseguida.',
        'mods_lead' => 'Los módulos marcados se instalarán justo después del sitio.',
        'mods_none' => 'El catálogo de módulos no está disponible ahora mismo. Puedes instalar módulos más adelante en el panel de administración.',
        'mods_later' => 'La clave está conectada. Instala los módulos en el panel de administración, en «Extensiones».',
        'mods_recommended' => 'Recomendados para tu juego',
    ],
    'server' => [
        'title' => 'Añade un servidor de juego',
        'lead' => 'El sitio mostrará su estado, su mapa y sus jugadores. Puedes omitir este paso y añadir un servidor más adelante.',
        'address' => 'Dirección del servidor',
        'map' => 'Mapa',
        'players' => 'Jugadores',
        'card_wait' => 'Tu servidor aparecerá aquí',
        'online' => 'El servidor responde: :name.',
        'offline' => 'El servidor no ha respondido. Lo añadiremos igualmente; podrás corregir la dirección y el puerto en el panel de administración.',
        'bad' => 'Una dirección tiene este aspecto: 1.2.3.4:27015 o play.example.com.',
    ],
    'steam' => [
        'title' => 'Entrar con Steam',
        'lead' => 'Los jugadores podrán entrar con Steam, y tú vincularás tu propia cuenta justo después de la instalación. Para ello hace falta una clave de Steam Web API, que es gratuita. Puedes omitir este paso.',
        'label' => 'Clave de Steam Web API',
        'get' => 'Obtener una clave en el sitio de Steam',
        'domain' => 'Escribe :host en el campo «Domain Name».',
        'ok' => 'La clave tiene el formato correcto. Steam la comprobará la primera vez que alguien entre.',
        'bad' => 'Una clave de Steam tiene 32 caracteres: números y letras de la A a la F.',
    ],
    'cron' => [
        'title' => 'Activa las tareas en segundo plano',
        'lead' => 'Sin ellas no se envían los correos ni las notificaciones, no se instalan las actualizaciones y no ocurre nada de lo aplazado: las compras no caducan, las exportaciones de datos no se ejecutan. Añade al programador de tareas de tu alojamiento una tarea que se ejecute cada minuto.',
        'guide' => 'Dónde añadir la tarea',
        'waiting' => 'Esperando la primera ejecución. Suele tardar hasta un minuto.',
        'ok' => 'Las tareas en segundo plano funcionan.',
        'later' => 'Puedes continuar y activarlas más adelante: el panel de administración te lo recordará.',
        'skip' => 'Lo haré más adelante',
        'added' => 'El instalador ya ha añadido la tarea al programador de tareas del panel; no tienes que hacer nada. Se ejecuta una vez por minuto.',
    ],
    'connect' => [
        'via' => 'A través de :panel',
        'manual' => 'Lo haré yo',
        'lead' => 'El instalador crea la base de datos y añade las tareas en segundo plano por sí mismo. Para ello necesita tu acceso al panel.',
        'address' => 'Dirección del panel',
        'site' => 'Sitio',
        'pick' => 'El panel tiene varios sitios. Elige el que estás instalando y pulsa de nuevo.',
        'no_sites' => 'El panel no ha mostrado ningún sitio para este acceso.',
        'login' => 'Usuario del panel',
        'secret' => 'Contraseña del panel',
        'hint_hestia' => 'Hace falta el administrador del panel. En lugar de la contraseña sirve una clave de acceso.',
        'hint_plesk' => 'Cualquier usuario de Plesk puede crear la base de datos; solo el administrador del servidor añade la tarea y las extensiones. En lugar de la contraseña sirve una clave de API.',
        'guide' => 'Qué hará el instalador',
        'steps' => 'Creará una base de datos y su usuario con una contraseña segura.
Añadirá al programador de tareas una tarea que se ejecute cada minuto.
Rellenará aquí él mismo los datos de la base de datos: no hay que copiar nada.',
        'note' => 'El acceso se usa una sola vez y no se guarda en ningún sitio.',
        'go' => 'Crear la base de datos',
        'busy' => 'Creando la base de datos en el panel…',
        'made' => 'La base de datos «:name» se ha creado a través de :panel.',
        'made_cron' => 'También se han añadido las tareas en segundo plano.',
        'ext_via' => 'Activar a través de :panel',
        'ext_go' => 'Activar las extensiones',
        'ext_busy' => 'El panel está instalando las extensiones. Suele tardar menos de un minuto; la página se actualiza sola.',
        'ext_left' => 'El panel no tiene estas extensiones: :names. Actívalas con la guía de la derecha.',
        'err' => [
            'auth' => 'El panel no ha aceptado el usuario o la contraseña.',
            'address' => 'El instalador solo se conecta a un panel en este mismo servidor. Indica 127.0.0.1 con el puerto del panel, por ejemplo 127.0.0.1:8888.',
            'unreachable' => 'El panel no responde en este servidor. Haz este paso por tu cuenta: la guía está a la derecha.',
            'rights' => 'El panel no permite a este usuario hacer eso. Entra como administrador del servidor o haz el paso por tu cuenta.',
            'limit' => 'A tu plan en el panel no le quedan bases de datos o tareas programadas.',
            'exists' => 'Ya existe una base de datos con este nombre. Crea una por tu cuenta con otro nombre.',
            'twofa' => 'El panel pide un código para entrar, y el instalador no puede entrar así. Haz el paso por tu cuenta.',
            'hestia_blocked' => 'HestiaCP no acepta peticiones desde el propio servidor. Ejecuta en él como root: v-add-sys-api-ip 127.0.0.1 y pulsa de nuevo.',
            'hestia_off' => 'La API está desactivada en HestiaCP. Actívala: «Server settings», «System», «API».',
            'unknown' => 'El panel ha respondido con un error. Haz el paso por tu cuenta: la guía está a la derecha.',
        ],
    ],
    'run' => [
        'title' => 'Instalando',
        'lead' => 'Normalmente tarda menos de un minuto. Si algo lo interrumpe, vuelve a abrir esta página: continuaremos desde el mismo punto.',
        'database' => 'Conectando la base de datos',
        'schema' => 'Preparando la base de datos',
        'tables' => 'Creando tablas y roles',
        'account' => 'Creando tu cuenta y tu sitio',
        'starter' => 'Preparando las páginas y el diseño',
        'extras' => 'Añadiendo el servidor y el acceso con Steam',
        'finish' => 'Comprobando que todo funciona',
        'failed' => 'La instalación se ha detenido',
        'retry' => 'Intentar de nuevo',
        'fix' => 'Corregir las respuestas',
        'building' => 'Construyendo el sitio.',
        'slow' => 'Sigue en curso, lleva :time.',
        'err' => [
            'unknown' => 'No existe esa etapa de la instalación.',
            'order' => 'Primero debe completarse la etapa anterior. Recarga la página.',
            'database' => 'No se ha podido guardar la conexión con la base de datos. Comprueba que se puede escribir en la carpeta config.',
            'schema' => 'No se ha podido preparar la base de datos. Los detalles están en storage/logs. Inténtalo de nuevo.',
            'tables' => 'No se han podido crear las tablas. Los detalles están en storage/logs. Inténtalo de nuevo.',
            'account' => 'No se ha podido crear la cuenta. Los detalles están en storage/logs. Inténtalo de nuevo.',
            'starter' => 'No se han podido preparar las páginas.',
            'extras' => 'No se han podido añadir el servidor y Steam. Puedes configurarlos más adelante en el panel de administración.',
            'finish' => 'No se ha podido terminar la instalación. Los detalles están en storage/logs.',
            'no_owner' => 'La cuenta del propietario no tiene permisos. Vuelve a «Tú y tu sitio» y créala de nuevo.',
            'db_locked' => 'La cuenta del propietario ya está en esta base de datos, así que ahora no se puede cambiar la base.',
            'db_lost' => 'La base de datos no responde. Introduce la contraseña de la cuenta del propietario para conectar otra.',
            'db_lost_old' => 'La base de datos no responde y esta instalación no guarda ningún registro del propietario con el que comprobar la contraseña. Corrige la conexión en config/database.php.',
        ],
    ],
    'done' => [
        'title' => '«:name» está instalado',
        'ready' => 'Tu sitio está listo',
        'lead_in' => 'Ya has entrado como propietario.',
        'lead_out' => 'Inicia sesión en el sitio con el correo electrónico y la contraseña que acabas de indicar; el panel de administración se abre después.',
        'admin' => 'Abrir la administración',
        'draft' => 'Las páginas y el diseño para :game están guardados como borrador. Abre el editor, revísalos y publícalos.',
        'studio' => 'Abrir el editor',
        'steam' => 'Vincular Steam',
        'mods_run' => 'Instalando módulos, :at de :count: :name',
        'mods_ok' => 'Módulos instalados: :count.',
        'mods_unbound' => 'Los módulos no se instalaron: el sitio aún no está conectado a Flute. Conéctalo en el panel, en «Extensiones».',
        'mods_bad' => 'No se han instalado: :names. Instálalos desde el panel de administración; allí verás el motivo.',
        'site' => 'Abrir el sitio',
        'next' => '«Primeros pasos» te espera en el menú lateral del panel de administración: logotipo, pagos, roles.',
        'link_title' => 'Vincula el servidor con el sitio',
        'link_text' => 'Instala el plugin en el servidor de juego y ejecuta el comando en su consola. El comando se muestra una sola vez: cópialo ahora.',
        'link_download' => 'Descargar el plugin',
    ],
    'panels' => [
        'last' => 'Copia el nombre, el usuario y la contraseña en los campos de la izquierda.',
        'back' => 'Vuelve aquí y pulsa «Comprobar de nuevo».',
        'fast' => [
            'db' => 'Abre «Management» en el menú y luego «Databases».
Pulsa «New database». Indica un nombre y una contraseña; el panel rellena por sí mismo el nombre del usuario.',
            'ext' => 'Abre «Management» en el menú y luego «PHP».
En la pestaña «PHP modules», elige la versión de PHP de tu sitio, busca la extensión y pulsa el icono de instalar de su fila.',
            'cron' => 'Abre «Management» en el menú, luego «Scheduler», y pulsa «New task».
Cambia a «Classic mode» y pega la línea completa en el campo «Task».',
            'speed' => 'Abre la ficha del sitio, luego «Settings», la pestaña «Backend (PHP, Reverse proxy, etc.)», y elige el handler PHP-FPM.
En la pestaña «Static content» marca «Enable Gzip», pon el nivel de compresión en 5 e indica un «Caching period (days)», por ejemplo 30.
En la pestaña «HTTPS» elige un certificado en «SSL certificate (https)»: después se habilita «Enable HTTP2».
Instala Redis en «Applications» y luego, por SSH, ábrelo al sitio mediante un socket, no por TCP sin contraseña: así el instalador guardará allí la caché del sitio.
OPcache ya está activado en el PHP del panel. Para que no vuelva a comprobar los archivos, abre «PHP settings» en la ficha del sitio, busca opcache.validate_timestamps y ponlo en 0.',
        ],
        'isp' => [
            'db' => 'Abre «Databases» y pulsa «Create a database».
Indica un nombre, un usuario y una contraseña. El panel puede generar la contraseña.',
            'ext' => 'Abre «PHP» y elige la versión de PHP de tu sitio.
En «Extensions», pulsa «Install» o «Enable» junto a la que necesitas.',
            'cron' => 'Abre «CRON jobs» y crea una tarea.',
            'speed' => 'En los ajustes del sitio elige el modo de PHP «FastCGI (Nginx + PHP-FPM)».
En esos mismos ajustes activa la compresión con nivel 5 y la caché para los archivos estáticos.
En «PHP» elige la versión del sitio y activa opcache en «Extensions».
El administrador activa HTTP/2 en los ajustes del servidor web; lo recibe cada sitio con certificado SSL.',
        ],
        'hestia' => [
            'db' => 'Abre la pestaña «DB» y pulsa «Add Database».
Indica un nombre, un usuario y una contraseña.',
            'ext' => 'Conéctate al servidor por SSH.
Ejecuta el comando de abajo.',
            'cron' => 'Abre la pestaña «CRON» y pulsa «Add Cron Job».',
            'speed' => 'Abre «Web», edita el sitio y activa SSL con Let\'s Encrypt.
Los ajustes de PHP van en el pool PHP-FPM del sitio o en .user.ini: añade las líneas de abajo y reinicia PHP.
Instala Redis por SSH (apt install redis-server) y ábrelo al sitio solo por socket, no por TCP sin contraseña: así el instalador guarda allí la caché del sitio.',
        ],
        'cpanel' => [
            'db' => 'En «Databases», abre «Database Wizard».
Crea una base de datos y un usuario. En el paso de privilegios, marca «All privileges».',
            'ext' => 'En «Software», abre «Select PHP Version» y marca la extensión.
Si no existe esa opción, las extensiones las activa el soporte de tu alojamiento: escríbeles.',
            'cron' => 'En «Advanced», abre «Cron Jobs» y pulsa «Add New Cron Job».',
            'speed' => 'En «Software» abre «Optimize Website» y elige «Compress All Content».
OPcache y HTTP/2 los configura el administrador del servidor en WHM, «EasyApache 4»: la extensión opcache y el módulo mod_http2. En un alojamiento compartido, escribe al soporte.
En cPanel, Redis también lo instala el administrador.',
        ],
        'plesk' => [
            'db' => 'En «Websites & Domains», abre «Databases» y pulsa «Add Database».
Crea un usuario y una contraseña en la misma ventana.',
            'ext' => 'Abre «Tools & Settings» y luego «PHP Settings».
Elige la versión de PHP de tu sitio y marca la extensión en la pestaña «Extensions». Solo el administrador del servidor ve esta sección.',
            'cron' => 'En «Websites & Domains», abre «Scheduled Tasks» y pulsa «Add Task».
En «Run», elige «Cron style» y escribe * * * * *.',
            'speed' => 'En «Websites & Domains» abre los ajustes «PHP» del sitio y activa opcache.enable.
Emite un certificado SSL para el sitio: con él, Plesk sirve las páginas por HTTP/2 y las comprime con brotli por sí mismo.
El administrador puede ajustar PHP y nginx de una vez: «Tools & Settings», «Performance Booster».
Redis lo instala el administrador del servidor (por SSH o con la extensión Docker); el instalador solo lo usa a través de un socket cerrado a otras cuentas o con contraseña.',
        ],
        'own' => [
            'name' => 'Servidor propio',
            'db' => 'Conéctate al servidor por SSH y abre la consola de MySQL.
Ejecuta los comandos de abajo con tu propia contraseña.',
            'ext' => 'Conéctate al servidor por SSH.
Ejecuta el comando de abajo.',
            'cron' => 'Ejecuta crontab -e como el usuario del sitio y añade la línea.',
            'speed' => 'Pon las líneas de PHP de abajo en un archivo de la carpeta conf.d de tu PHP (por ejemplo, 99-flute.ini) y reinicia PHP-FPM.
Instala Redis (apt install redis-server) y ábrelo al sitio solo por socket, no por TCP sin contraseña: así el instalador guarda allí la caché del sitio.
Activa HTTPS y HTTP/2 en nginx o Apache. Tras la instalación, la administración muestra líneas listas para tu servidor.',
        ],
    ],
];
