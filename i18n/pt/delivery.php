<?php

return [
    'section' => 'Entrega de páginas',
    'snippet' => 'Excerto de configuração: :target',
    'recheck' => 'Verificar novamente',
    'rechecked' => 'Verificação da entrega concluída',
    'ioncube_paths' => [
        'title' => 'Definir os caminhos do ionCube Loader',
        'text' => 'Limitar a verificação do Loader aos diretórios que contêm módulos encriptados. Adicione esta linha às definições de PHP do site.',
    ],
    'builtin_server' => [
        'title' => 'O site corre no servidor integrado do PHP',
        'text' => 'Serve para desenvolvimento: um pedido de cada vez, sem HTTP/2, sem compressão. Para um site em produção, use nginx ou Apache com PHP-FPM, ou FrankenPHP.',
    ],
    'zlib_output' => [
        'title' => 'zlib.output_compression está ativado',
        'text' => 'O PHP comprime a saída sozinho, por isso o Flute e o servidor não mexem nas páginas para não as comprimir duas vezes. Desative-o e o Flute ou o servidor assume.',
    ],
    'unchecked' => [
        'title' => 'A entrega ainda não foi verificada',
        'text' => 'A verificação corre sozinha de seis em seis horas, depois de um visitante receber a página. Execute-a agora com «Verificar novamente».',
    ],
    'probe_failed' => [
        'title' => 'Não foi possível verificar a entrega',
        'text' => 'O site não respondeu a si próprio no endereço das definições (:reason). Verifique se o endereço do site está certo e se o servidor o consegue abrir.',
    ],
    'probe_status' => [
        'title' => 'A página inicial respondeu :status',
        'text' => 'A verificação lê a página inicial. Enquanto não responder 200 (manutenção, redirecionamento), a compressão e a cache não podem ser verificadas.',
    ],
    'double_compression' => [
        'title' => 'As páginas são comprimidas duas vezes',
        'text' => 'O navegador recebe uma página ilegível. A compressão está ativa tanto no PHP como no servidor por cima: mantenha uma, desative a compressão de saída do PHP ou o filtro a mais na configuração do servidor.',
    ],
    'html_by_server' => [
        'title' => 'O servidor comprime as páginas (:encoding)',
        'text' => 'O Flute reparou e não as comprime sozinho.',
    ],
    'html_uncompressed' => [
        'title' => 'As páginas saem sem compressão',
        'text' => 'Cada página pesa 4 a 6 vezes mais do que precisa. Ative a compressão no servidor — o Flute vê isso na próxima verificação e deixa de comprimir sozinho.',
    ],
    'html_brotli' => [
        'title' => 'O PHP comprime as páginas (:encoding)',
        'text' => 'Funciona, mas brotli e zstd são 15–25% mais pequenos, e este PHP não tem extensão para eles. Ative-os no servidor — o Flute vê isso na próxima verificação e deixa de comprimir sozinho.',
    ],
    'html_by_php' => [
        'title' => 'O PHP comprime as páginas (:encoding)',
        'text' => 'O servidor não comprime as páginas, por isso o Flute fá-lo.',
    ],
    'asset_cache' => [
        'title' => 'Estilos e scripts não ficam muito tempo em cache',
        'text' => 'Um ficheiro com versão no endereço (?v=) devia ter «public, max-age=31536000, immutable», mas recebe «:value». O navegador volta a descarregá-lo em cada visita. Normalmente o servidor não lê o public/.htaccess ou substitui o cabeçalho.',
    ],
    'asset_uncompressed' => [
        'title' => 'Estilos e scripts saem sem compressão',
        'text' => 'Os ficheiros chegam 3 a 5 vezes mais pesados. Ative a compressão de ficheiros estáticos no servidor; o Flute já guarda cópias .br prontas ao lado deles.',
    ],
    'asset_ok' => [
        'title' => 'Estilos e scripts estão comprimidos (:encoding) e em cache durante um ano',
        'text' => '',
    ],
    'asset_precompressed' => [
        'title' => 'Estilos e scripts são comprimidos em tempo real (:encoding)',
        'text' => 'O servidor comprime-os a cada pedido, embora existam cópias .br prontas ao lado, cerca de 30% mais leves. Deixe o servidor de ficheiros enviá-las.',
    ],
    'html_cache_header' => [
        'title' => 'O cabeçalho de cache das páginas é substituído',
        'text' => 'O Flute envia «no-cache» com um ETag, mas o navegador recebe «:value». :edge ou o servidor altera-o — remova lá a regra própria de Cache-Control para páginas.',
    ],
    'html_etag' => [
        'title' => 'O ETag da página perde-se pelo caminho',
        'text' => 'Sem ele o navegador não consegue perguntar «mudou?» e descarrega a página inteira sempre. :edge ou o servidor remove-o.',
    ],
    'html_304' => [
        'title' => 'Um pedido repetido da página não recebe 304',
        'text' => 'O ETag chega, mas a resposta «não modificado» não chega ao navegador: :edge ou o servidor interceta-a.',
    ],
    'html_revalidate' => [
        'title' => 'As páginas são revalidadas por ETag',
        'text' => 'Uma página sem alterações volta como 304 sem corpo.',
    ],
    'http2' => [
        'title' => 'O site corre em HTTP/1.1',
        'text' => 'Em HTTP/2, estilos, scripts e tipos de letra carregam em paralelo numa só ligação, e o 103 Early Hints funciona. Ative o HTTP/2 juntamente com o HTTPS.',
    ],
    'hints_103' => [
        'title' => 'O 103 Early Hints está ativo',
        'text' => 'Enquanto a página é construída, o navegador já descarrega os tipos de letra e os estilos principais.',
    ],
    'hints_cloudflare' => [
        'title' => 'Ative o Early Hints no Cloudflare',
        'text' => 'O Flute indica os tipos de letra e estilos no cabeçalho Link, e o Cloudflare transforma-o num 103 para os visitantes seguintes: Speed → Optimization → Content Optimization → Early Hints.',
    ],
    'hints_link' => [
        'title' => 'Tipos de letra e estilos estão declarados no cabeçalho Link',
        'text' => 'Um proxy ou CDN à frente do site pode enviá-los cedo ao navegador como um 103.',
    ],
    'hints_need_http2' => [
        'title' => 'O Early Hints espera pelo HTTPS',
        'text' => 'O FrankenPHP consegue enviar 103, mas os navegadores só o aceitam em HTTP/2 e HTTP/3 — abra o site por https.',
    ],
    'hints_unavailable' => [
        'title' => 'O 103 Early Hints não está disponível neste servidor',
        'text' => 'O PHP-FPM não consegue enviar um 103 antes da resposta. O FrankenPHP (também atrás do nginx com early_hints) ou uma CDN como o Cloudflare conseguem.',
    ],
    'environment' => [
        'title' => 'O site é servido por :server, :protocol',
        'text' => 'O Flute decide sozinho quem comprime as páginas e como os tipos de letra e estilos saem cedo; abaixo está o que o servidor ainda podia fazer melhor.',
    ],
    'environment_edge' => [
        'title' => 'O site é servido por :server, :protocol, atrás de :edge',
        'text' => 'O Flute decide sozinho quem comprime as páginas e como os tipos de letra e estilos saem cedo; abaixo está o que o servidor ainda podia fazer melhor.',
    ],
    'images_no_gd' => [
        'title' => 'As variantes de imagem não são criadas',
        'text' => 'Este PHP não tem GD com WebP ou AVIF, por isso as miniaturas saem como originais em tamanho real. Instale a extensão GD (pacote php-gd) e o Flute cria cópias leves sozinho.',
    ],
    'images_no_avif' => [
        'title' => 'As imagens são redimensionadas só para WebP',
        'text' => 'O GD deste PHP foi compilado sem AVIF, que é mais 20–30% leve do que WebP. É preciso PHP 8.1+ com GD compilado com libavif.',
    ],
    'images_ok' => [
        'title' => 'Variantes de imagem: :formats',
        'text' => '',
    ],
    'variants_unwritable' => [
        'title' => 'A pasta de variantes de imagem não tem permissão de escrita',
        'text' => 'O PHP não consegue guardar cópias redimensionadas em :path, por isso os visitantes recebem os originais. Dê permissão de escrita ao utilizador com que o PHP corre.',
    ],
    'avif_type' => [
        'title' => 'O servidor envia AVIF como «:type»',
        'text' => 'O navegador não mostra essa imagem. Adicione o tipo image/avif à configuração do servidor.',
    ],
    'variants_cache' => [
        'title' => 'As variantes de imagem não ficam muito tempo em cache',
        'text' => 'Uma cópia nunca muda (o nome tem a data do original), mas chega com «:value» e o navegador volta a pedi-la. Deixe o servidor ler o public/.htaccess ou defina o cabeçalho você mesmo.',
    ],
    'private_public' => [
        'title' => 'Os arquivos privados estão abertos a todos: :folders',
        'text' => 'Os arquivos privados e os backups partilham o bucket, e todo o bucket é legível publicamente: quem souber um caminho pode descarregá-los. Abra apenas assets/ com a política de bucket abaixo ou dê aos arquivos privados e backups um bucket próprio.',
    ],
    'probe_running' => [
        'title' => 'A entrega está a ser verificada',
        'text' => 'A verificação está a correr agora e demora alguns segundos — recarregue a página.',
    ],
    'state_unwritable' => [
        'title' => 'A pasta :path não tem permissão de escrita',
        'text' => 'O Flute guarda lá o que a verificação da entrega encontrou. Enquanto o PHP não puder escrever lá, a compressão e a cache não são verificadas.',
    ],
    'assets_unwritable' => [
        'title' => 'Não é possível guardar os estilos e scripts compilados',
        'text' => 'O Flute escreve-os, com cópias brotli prontas, em :path. Torne o utilizador com que o PHP corre o dono dessa pasta.',
    ],
    'memory_limit' => [
        'title' => 'O limite de memória do PHP é baixo',
        'text' => 'Importações, relatórios e atualizações podem parar a meio. Agora :value, defina 128M ou mais.',
    ],
    'max_execution_time' => [
        'title' => 'O limite de tempo de execução é curto',
        'text' => 'Operações longas (importação, cópia de segurança, atualização) são interrompidas. Agora :value s, defina 30 ou mais.',
    ],
    'upload_max_filesize' => [
        'title' => 'O limite de tamanho de carregamento é pequeno',
        'text' => 'Avatares, banners e arquivos de módulos maiores do que :value não podem ser carregados.',
    ],
    'post_max_size' => [
        'title' => 'O limite de tamanho do POST é pequeno',
        'text' => 'Formulários e carregamentos grandes são cortados. Agora :value.',
    ],
    'performance_mode' => [
        'title' => 'O modo de desempenho está desligado',
        'text' => 'Ative-o nas definições do site: o contentor DI é compilado e a configuração e as rotas ficam em cache — um ganho visível em cada pedido.',
    ],
    'opcache' => [
        'title' => 'O OPcache está desligado',
        'text' => 'Sem OPcache, o PHP recompila cada ficheiro em cada pedido. É a aceleração mais barata que existe — ative a extensão.',
    ],
    'jit' => [
        'title' => 'O JIT está desligado',
        'text' => 'Opcional: uma pequena aceleração para cálculos pesados.',
    ],
    'jit_no_opcache' => [
        'title' => 'O JIT não está disponível',
        'text' => 'O JIT só funciona juntamente com o OPcache, e a extensão não está instalada.',
    ],
    'opcache_validate' => [
        'title' => 'O OPcache volta a verificar os ficheiros em cada pedido',
        'text' => 'O PHP verifica se cada ficheiro mudou em cada pedido. Desative isto — o Flute limpa a cache sozinho depois de guardar e de atualizações.',
    ],
    'opcache_memory' => [
        'title' => 'A memória do OPcache é pouca',
        'text' => 'Sob carga, a cache de código reinicia e o site fica lento. Agora :value MB, defina 128 ou mais.',
    ],
    'opcache_files' => [
        'title' => 'O OPcache tem poucos espaços para ficheiros',
        'text' => 'Parte do código não fica em cache. Agora :value, defina 10000 ou mais.',
    ],
    'opcache_interned' => [
        'title' => 'O buffer de strings do OPcache é pequeno',
        'text' => 'Opcional: menos memória para strings repetidas. Agora :value MB.',
    ],
    'cache_array' => [
        'title' => 'A cache não sobrevive a um pedido',
        'text' => 'O driver de cache é «array». Definições, widgets e dados compilados são reconstruídos em cada pedido. Use Redis ou ficheiros.',
    ],
    'cache_file' => [
        'title' => 'A cache é guardada em ficheiros',
        'text' => 'Funciona, mas o Redis é muito mais rápido sob carga. Instale o Redis no servidor (ou peça ao alojamento), depois defina CACHE_DRIVER=redis e REDIS_HOST, ou o driver em config/cache.php.',
    ],
    'cache_apcu' => [
        'title' => 'A cache está no APCu',
        'text' => 'O APCu é memória dentro do PHP do servidor web: o agendador e os comandos de consola têm a sua própria cópia ou nenhuma, por isso o site não vê o que eles guardam em cache e «php flute cache:clear» não a limpa. Use Redis ou ficheiros.',
    ],
    'cache_fallback' => [
        'title' => 'O backend de cache não está acessível',
        'text' => 'O driver configurado é «:driver», mas a ligação falhou — o Flute passou para a cache em ficheiros. Verifique se o :driver está a correr e acessível.',
    ],
    'sapi' => [
        'title' => 'O PHP corre como módulo do Apache',
        'text' => 'O mod_php (normalmente com prefork) gasta muita memória e bloqueia os workers. Mude para PHP-FPM com o MPM event para menos RAM e mais pedidos em simultâneo.',
    ],
    'open_basedir' => [
        'title' => 'open_basedir está ativado',
        'text' => 'Com ele o PHP não guarda os caminhos dos ficheiros e as páginas demoram cerca do dobro a abrir. Se o servidor só tem os seus sites, desative-o no painel do alojamento ou peça ao suporte.',
    ],
    'realpath_cache' => [
        'title' => 'A cache de caminhos do sistema de ficheiros é pequena',
        'text' => 'Opcional: menos acessos ao disco. Agora :value.',
    ],
    'realpath_cache_ttl' => [
        'title' => 'A validade da cache de caminhos é curta',
        'text' => 'Opcional: menos acessos ao disco em produção. Agora :value s.',
    ],
    'expose_php' => [
        'title' => 'O PHP anuncia a sua versão',
        'text' => 'Cada resposta indica aos scanners a sua versão do PHP.',
    ],
    'display_errors' => [
        'title' => 'Os erros são mostrados aos visitantes',
        'text' => 'O display_errors está ativo em produção: o texto do erro pode expor caminhos, consultas e chaves. Desative-o — os erros ficam nos registos.',
    ],
    'svg_renderer' => [
        'title' => 'O logotipo SVG não virou ícones',
        'text' => 'O ImageMagick deste servidor desenha SVG sem librsvg: os degradês saem pretos e os contornos somem, por isso o Flute não gerou ícones PNG a partir do logotipo. Instale o delegado librsvg ou envie o ícone em PNG.',
    ],
    'storage_sdk' => [
        'title' => 'Os arquivos não chegam ao S3',
        'text' => 'O disco de armazenamento é s3, mas o SDK da AWS para Flysystem não está instalado, então o Flute mantém os arquivos no disco local. Instale o pacote a partir da pasta do site.',
    ],
    'redis_shared' => [
        'title' => 'Aqui o Redis está aberto a todas as contas do servidor',
        'text' => 'Responde em :where sem palavra-passe, por isso outros sites deste servidor poderiam ler a cache e as sessões. O Flute mantém os ficheiros até o Redis ter uma palavra-passe ou um socket que só o site consegue abrir.',
    ],
];
