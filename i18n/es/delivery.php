<?php

return [
    'section' => 'Entrega de páginas',
    'snippet' => 'Fragmento de configuración: :target',
    'recheck' => 'Comprobar de nuevo',
    'rechecked' => 'Comprobación de entrega terminada',
    'ioncube_paths' => [
        'title' => 'Configurar las rutas del ionCube Loader',
        'text' => 'Limita la comprobación del Loader a los directorios que contienen módulos cifrados. Añade esta línea a la configuración PHP del sitio.',
    ],
    'builtin_server' => [
        'title' => 'El sitio funciona con el servidor integrado de PHP',
        'text' => 'Es para desarrollo: una petición a la vez, sin HTTP/2 y sin compresión. Para un sitio en producción usa nginx o Apache con PHP-FPM, o FrankenPHP.',
    ],
    'zlib_output' => [
        'title' => 'zlib.output_compression está activado',
        'text' => 'PHP comprime la salida por sí mismo, así que Flute y el servidor no tocan las páginas para no comprimirlas dos veces. Desactívalo y Flute o el servidor se encargarán.',
    ],
    'unchecked' => [
        'title' => 'La entrega aún no se ha comprobado',
        'text' => 'La comprobación se ejecuta sola cada seis horas, después de que un visitante reciba la página. Ejecútala ahora con «Comprobar de nuevo».',
    ],
    'probe_failed' => [
        'title' => 'No se pudo comprobar la entrega',
        'text' => 'El sitio no se respondió a sí mismo en la dirección de los ajustes (:reason). Comprueba que la dirección del sitio es correcta y que el servidor puede abrirla.',
    ],
    'probe_status' => [
        'title' => 'La página de inicio respondió :status',
        'text' => 'La comprobación lee la página de inicio. Mientras no responda 200 (mantenimiento, redirección), no se pueden comprobar la compresión ni la caché.',
    ],
    'double_compression' => [
        'title' => 'Las páginas se comprimen dos veces',
        'text' => 'El navegador recibe una página ilegible. La compresión está activada tanto en PHP como en el servidor por encima: deja una, desactiva la compresión de salida de PHP o el filtro extra en la configuración del servidor.',
    ],
    'html_by_server' => [
        'title' => 'El servidor comprime las páginas (:encoding)',
        'text' => 'Flute lo ha detectado y no las comprime por sí mismo.',
    ],
    'html_uncompressed' => [
        'title' => 'Las páginas salen sin comprimir',
        'text' => 'Cada página pesa de 4 a 6 veces más de lo necesario. Activa la compresión en el servidor: Flute lo verá en la próxima comprobación y dejará de comprimir por sí mismo.',
    ],
    'html_brotli' => [
        'title' => 'PHP comprime las páginas (:encoding)',
        'text' => 'Funciona, pero brotli y zstd ocupan un 15–25 % menos, y este PHP no tiene extensión para ellos. Actívalos en el servidor: Flute lo verá en la próxima comprobación y dejará de comprimir por sí mismo.',
    ],
    'html_by_php' => [
        'title' => 'PHP comprime las páginas (:encoding)',
        'text' => 'El servidor no comprime las páginas, así que lo hace Flute.',
    ],
    'asset_cache' => [
        'title' => 'Los estilos y scripts no se guardan en caché mucho tiempo',
        'text' => 'Un archivo con versión en su dirección (?v=) debería llevar «public, max-age=31536000, immutable», pero recibe «:value». El navegador lo descarga de nuevo en cada visita. Normalmente el servidor no lee public/.htaccess o sobrescribe la cabecera.',
    ],
    'asset_uncompressed' => [
        'title' => 'Los estilos y scripts salen sin comprimir',
        'text' => 'Los archivos llegan de 3 a 5 veces más pesados. Activa la compresión de archivos estáticos en el servidor; Flute ya guarda copias .br listas junto a ellos.',
    ],
    'asset_ok' => [
        'title' => 'Los estilos y scripts están comprimidos (:encoding) y se guardan en caché un año',
        'text' => '',
    ],
    'asset_precompressed' => [
        'title' => 'Los estilos y scripts se comprimen al vuelo (:encoding)',
        'text' => 'El servidor los comprime en cada petición aunque al lado hay copias .br listas, unos 30 % más ligeras. Deja que el servidor de archivos las envíe.',
    ],
    'html_cache_header' => [
        'title' => 'La cabecera de caché de las páginas se reemplaza',
        'text' => 'Flute envía «no-cache» con un ETag, pero el navegador recibe «:value». :edge o el servidor la cambian: quita allí su propia regla Cache-Control para las páginas.',
    ],
    'html_etag' => [
        'title' => 'El ETag de la página se pierde por el camino',
        'text' => 'Sin él, el navegador no puede preguntar «ha cambiado» y descarga la página entera cada vez. :edge o el servidor lo eliminan.',
    ],
    'html_304' => [
        'title' => 'Una petición repetida de la página no recibe 304',
        'text' => 'El ETag llega, pero la respuesta «no modificado» no llega al navegador: :edge o el servidor la interceptan.',
    ],
    'html_revalidate' => [
        'title' => 'Las páginas se revalidan por ETag',
        'text' => 'Una página sin cambios vuelve como 304 sin cuerpo.',
    ],
    'http2' => [
        'title' => 'El sitio funciona con HTTP/1.1',
        'text' => 'Con HTTP/2, los estilos, scripts y fuentes se cargan en paralelo por una sola conexión, y 103 Early Hints funciona. Activa HTTP/2 junto con HTTPS.',
    ],
    'hints_103' => [
        'title' => '103 Early Hints está activado',
        'text' => 'Mientras se genera la página, el navegador ya descarga las fuentes y los estilos principales.',
    ],
    'hints_cloudflare' => [
        'title' => 'Activa Early Hints en Cloudflare',
        'text' => 'Flute indica las fuentes y estilos en la cabecera Link, y Cloudflare la convierte en un 103 para los siguientes visitantes: Speed → Optimization → Content Optimization → Early Hints.',
    ],
    'hints_link' => [
        'title' => 'Las fuentes y estilos se declaran en la cabecera Link',
        'text' => 'Un proxy o CDN delante del sitio puede enviarlos al navegador antes como un 103.',
    ],
    'hints_need_http2' => [
        'title' => 'Early Hints espera a HTTPS',
        'text' => 'FrankenPHP puede enviar 103, pero los navegadores solo lo aceptan con HTTP/2 y HTTP/3: abre el sitio por https.',
    ],
    'hints_unavailable' => [
        'title' => '103 Early Hints no está disponible en este servidor',
        'text' => 'PHP-FPM no puede enviar un 103 antes de la respuesta. FrankenPHP (también detrás de nginx con early_hints) o un CDN como Cloudflare sí pueden.',
    ],
    'environment' => [
        'title' => 'El sitio lo sirve :server, :protocol',
        'text' => 'Flute decide por sí mismo quién comprime las páginas y cómo salen antes las fuentes y los estilos; abajo está lo que el servidor aún podría hacer mejor.',
    ],
    'environment_edge' => [
        'title' => 'El sitio lo sirve :server, :protocol, detrás de :edge',
        'text' => 'Flute decide por sí mismo quién comprime las páginas y cómo salen antes las fuentes y los estilos; abajo está lo que el servidor aún podría hacer mejor.',
    ],
    'images_no_gd' => [
        'title' => 'No se crean variantes de imágenes',
        'text' => 'Este PHP no tiene GD con WebP o AVIF, así que las miniaturas salen como originales a tamaño completo. Instala la extensión GD (paquete php-gd) y Flute creará copias ligeras por sí mismo.',
    ],
    'images_no_avif' => [
        'title' => 'Las imágenes solo se redimensionan a WebP',
        'text' => 'GD en este PHP está compilado sin AVIF, que pesa otro 20–30 % menos que WebP. Hace falta PHP 8.1+ con GD compilado con libavif.',
    ],
    'images_ok' => [
        'title' => 'Variantes de imágenes: :formats',
        'text' => '',
    ],
    'variants_unwritable' => [
        'title' => 'La carpeta de variantes de imágenes no tiene permiso de escritura',
        'text' => 'PHP no puede guardar copias redimensionadas en :path, así que los visitantes reciben los originales. Da permiso de escritura al usuario con el que se ejecuta PHP.',
    ],
    'avif_type' => [
        'title' => 'El servidor envía AVIF como «:type»',
        'text' => 'El navegador no mostrará esa imagen. Añade el tipo image/avif a la configuración del servidor.',
    ],
    'variants_cache' => [
        'title' => 'Las variantes de imágenes no se guardan en caché mucho tiempo',
        'text' => 'Una copia nunca cambia (su nombre lleva la fecha del original), pero llega con «:value» y el navegador la vuelve a pedir. Deja que el servidor lea public/.htaccess o pon la cabecera tú mismo.',
    ],
    'private_public' => [
        'title' => 'Los archivos privados están abiertos a todos: :folders',
        'text' => 'Los archivos privados y las copias de seguridad comparten el bucket, y todo el bucket es legible públicamente: cualquiera que conozca una ruta puede descargarlos. Abra solo assets/ con la política de bucket de abajo o dé a los archivos privados y copias un bucket propio.',
    ],
    'probe_running' => [
        'title' => 'Se está comprobando la entrega',
        'text' => 'La comprobación está en marcha ahora mismo y tarda unos segundos: recarga la página.',
    ],
    'state_unwritable' => [
        'title' => 'La carpeta :path no tiene permiso de escritura',
        'text' => 'Flute guarda allí lo que encontró la comprobación de entrega. Hasta que PHP pueda escribir en ella, no se comprueban la compresión ni la caché.',
    ],
    'assets_unwritable' => [
        'title' => 'No se pueden guardar los estilos y scripts compilados',
        'text' => 'Flute los escribe, con copias brotli listas, en :path. Haz que el usuario con el que se ejecuta PHP sea el propietario de esa carpeta.',
    ],
    'memory_limit' => [
        'title' => 'El límite de memoria de PHP es bajo',
        'text' => 'Las importaciones, informes y actualizaciones pueden detenerse a medias. Ahora :value, pon 128M o más.',
    ],
    'max_execution_time' => [
        'title' => 'El límite de tiempo de ejecución es corto',
        'text' => 'Las operaciones largas (importación, copia de seguridad, actualización) se cortan. Ahora :value s, pon 30 o más.',
    ],
    'upload_max_filesize' => [
        'title' => 'El límite de tamaño de subida es pequeño',
        'text' => 'No se pueden subir avatares, banners ni archivos de módulos de más de :value.',
    ],
    'post_max_size' => [
        'title' => 'El límite de tamaño de POST es pequeño',
        'text' => 'Los formularios y subidas grandes se truncan. Ahora :value.',
    ],
    'performance_mode' => [
        'title' => 'El modo de rendimiento está desactivado',
        'text' => 'Actívalo en los ajustes del sitio: el contenedor DI se compila y la configuración y las rutas se guardan en caché, una mejora notable en cada petición.',
    ],
    'opcache' => [
        'title' => 'OPcache está desactivado',
        'text' => 'Sin OPcache, PHP vuelve a compilar cada archivo en cada petición. Es la aceleración más barata que existe: activa la extensión.',
    ],
    'jit' => [
        'title' => 'JIT está desactivado',
        'text' => 'Opcional: una pequeña aceleración para cálculos pesados.',
    ],
    'jit_no_opcache' => [
        'title' => 'JIT no está disponible',
        'text' => 'JIT solo funciona junto con OPcache, y la extensión no está instalada.',
    ],
    'opcache_validate' => [
        'title' => 'OPcache vuelve a comprobar los archivos en cada petición',
        'text' => 'PHP comprueba si cada archivo ha cambiado en cada petición. Desactívalo: Flute vacía la caché por sí mismo tras guardar y actualizar.',
    ],
    'opcache_memory' => [
        'title' => 'La memoria de OPcache es baja',
        'text' => 'Con carga, la caché de código se reinicia y el sitio se ralentiza. Ahora :value MB, pon 128 o más.',
    ],
    'opcache_files' => [
        'title' => 'OPcache tiene pocas ranuras para archivos',
        'text' => 'Parte del código no se guarda en caché. Ahora :value, pon 10000 o más.',
    ],
    'opcache_interned' => [
        'title' => 'El búfer de cadenas de OPcache es pequeño',
        'text' => 'Opcional: menos memoria para cadenas repetidas. Ahora :value MB.',
    ],
    'cache_array' => [
        'title' => 'La caché no sobrevive a una petición',
        'text' => 'El driver de caché es «array». Los ajustes, widgets y datos compilados se reconstruyen en cada petición. Usa Redis o archivos.',
    ],
    'cache_file' => [
        'title' => 'La caché se guarda en archivos',
        'text' => 'Funciona, pero Redis es mucho más rápido con carga. Instala Redis en el servidor (o pídelo al hosting) y luego pon CACHE_DRIVER=redis y REDIS_HOST, o el driver en config/cache.php.',
    ],
    'cache_apcu' => [
        'title' => 'La caché está en APCu',
        'text' => 'APCu es memoria dentro del PHP del servidor web: el programador de tareas y los comandos de consola tienen su propia copia o ninguna, así que el sitio no ve lo que ellos guardan en caché y «php flute cache:clear» no la vacía. Use Redis o archivos.',
    ],
    'cache_fallback' => [
        'title' => 'El backend de caché no está disponible',
        'text' => 'El driver configurado es «:driver», pero la conexión falló: Flute ha pasado a la caché en archivos. Comprueba que :driver está en marcha y accesible.',
    ],
    'sapi' => [
        'title' => 'PHP se ejecuta como módulo de Apache',
        'text' => 'mod_php (normalmente con prefork) consume mucha memoria y bloquea los workers. Pasa a PHP-FPM con el MPM event para usar menos RAM y atender más peticiones a la vez.',
    ],
    'open_basedir' => [
        'title' => 'open_basedir está activado',
        'text' => 'Con él PHP no recuerda las rutas de los archivos y las páginas tardan cerca del doble en abrirse. Si en el servidor solo están tus sitios, desactívalo en el panel del hosting o pídelo a soporte.',
    ],
    'realpath_cache' => [
        'title' => 'La caché de rutas del sistema de archivos es pequeña',
        'text' => 'Opcional: menos accesos al disco. Ahora :value.',
    ],
    'realpath_cache_ttl' => [
        'title' => 'La vida de la caché de rutas es corta',
        'text' => 'Opcional: menos accesos al disco en producción. Ahora :value s.',
    ],
    'expose_php' => [
        'title' => 'PHP anuncia su versión',
        'text' => 'Cada respuesta indica tu versión de PHP a los escáneres.',
    ],
    'display_errors' => [
        'title' => 'Los errores se muestran a los visitantes',
        'text' => 'display_errors está activado en producción: el texto del error puede revelar rutas, consultas y claves. Desactívalo: los errores se quedan en los logs.',
    ],
    'svg_renderer' => [
        'title' => 'El logotipo SVG no se convirtió en iconos',
        'text' => 'ImageMagick en este servidor dibuja SVG sin librsvg: los degradados salen negros y los trazos desaparecen, así que Flute no generó iconos PNG a partir del logotipo. Instale el delegado librsvg o suba el icono en PNG.',
    ],
    'storage_sdk' => [
        'title' => 'Los archivos no llegan a S3',
        'text' => 'El disco de almacenamiento es s3, pero el SDK de AWS para Flysystem no está instalado, así que Flute guarda los archivos en el disco local. Instala el paquete desde la carpeta del sitio.',
    ],
    'redis_shared' => [
        'title' => 'Aquí Redis está abierto a todas las cuentas del servidor',
        'text' => 'Responde en :where sin contraseña, así que otros sitios de este servidor podrían leer la caché y las sesiones. Flute seguirá con archivos hasta que Redis tenga contraseña o un socket que solo el sitio pueda abrir.',
    ],
];
