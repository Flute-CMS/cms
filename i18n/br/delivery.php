<?php

return [
    'section' => 'Entrega de páginas',
    'snippet' => 'Trecho de configuração: :target',
    'recheck' => 'Verificar de novo',
    'rechecked' => 'Verificação de entrega concluída',
    'ioncube_paths' => [
        'title' => 'Definir os caminhos do ionCube Loader',
        'text' => 'Limite a verificação do Loader aos diretórios que contêm módulos criptografados. Adicione esta linha às configurações de PHP do site.',
    ],
    'builtin_server' => [
        'title' => 'O site roda no servidor embutido do PHP',
        'text' => 'Ele é para desenvolvimento: uma requisição por vez, sem HTTP/2, sem compressão. Para um site no ar, use nginx ou Apache com PHP-FPM, ou FrankenPHP.',
    ],
    'zlib_output' => [
        'title' => 'zlib.output_compression está ativado',
        'text' => 'O PHP comprime a saída sozinho, então o Flute e o servidor não mexem nas páginas para não comprimi-las duas vezes. Desative-o e o Flute ou o servidor assume.',
    ],
    'unchecked' => [
        'title' => 'A entrega ainda não foi verificada',
        'text' => 'A verificação roda sozinha a cada seis horas, depois que um visitante recebe a página. Rode agora com “Verificar de novo”.',
    ],
    'probe_failed' => [
        'title' => 'Não foi possível verificar a entrega',
        'text' => 'O site não respondeu a si mesmo no endereço das configurações (:reason). Verifique se o endereço do site está certo e se o servidor consegue abri-lo.',
    ],
    'probe_status' => [
        'title' => 'A página inicial respondeu :status',
        'text' => 'A verificação lê a página inicial. Enquanto ela não responder 200 (manutenção, redirecionamento), não dá para verificar compressão e cache.',
    ],
    'double_compression' => [
        'title' => 'As páginas são comprimidas duas vezes',
        'text' => 'O navegador recebe uma página ilegível. A compressão está ativada tanto no PHP quanto no servidor por cima: mantenha uma, desative a compressão de saída do PHP ou o filtro extra na configuração do servidor.',
    ],
    'html_by_server' => [
        'title' => 'O servidor comprime as páginas (:encoding)',
        'text' => 'O Flute percebeu e não as comprime sozinho.',
    ],
    'html_uncompressed' => [
        'title' => 'As páginas saem sem compressão',
        'text' => 'Cada página pesa de 4 a 6 vezes mais do que precisa. Ative a compressão no servidor — o Flute vê isso na próxima verificação e para de comprimir sozinho.',
    ],
    'html_brotli' => [
        'title' => 'O PHP comprime as páginas (:encoding)',
        'text' => 'Funciona, mas brotli e zstd ficam 15–25% menores, e este PHP não tem extensão para eles. Ative-os no servidor — o Flute vê isso na próxima verificação e para de comprimir sozinho.',
    ],
    'html_by_php' => [
        'title' => 'O PHP comprime as páginas (:encoding)',
        'text' => 'O servidor não comprime as páginas, então o Flute faz isso.',
    ],
    'asset_cache' => [
        'title' => 'Estilos e scripts não ficam muito tempo em cache',
        'text' => 'Um arquivo com versão no endereço (?v=) deveria ter “public, max-age=31536000, immutable”, mas recebe “:value”. O navegador baixa de novo a cada visita. Normalmente o servidor não lê o public/.htaccess ou sobrescreve o cabeçalho.',
    ],
    'asset_uncompressed' => [
        'title' => 'Estilos e scripts saem sem compressão',
        'text' => 'Os arquivos chegam de 3 a 5 vezes mais pesados. Ative a compressão de arquivos estáticos no servidor; o Flute já mantém cópias .br prontas ao lado deles.',
    ],
    'asset_ok' => [
        'title' => 'Estilos e scripts estão comprimidos (:encoding) e em cache por um ano',
        'text' => '',
    ],
    'asset_precompressed' => [
        'title' => 'Estilos e scripts são comprimidos em tempo real (:encoding)',
        'text' => 'O servidor os comprime a cada requisição, embora haja cópias .br prontas ao lado, cerca de 30% mais leves. Deixe o servidor de arquivos enviá-las.',
    ],
    'html_cache_header' => [
        'title' => 'O cabeçalho de cache das páginas é substituído',
        'text' => 'O Flute envia “no-cache” com um ETag, mas o navegador recebe “:value”. :edge ou o servidor o altera — remova lá a regra própria de Cache-Control para páginas.',
    ],
    'html_etag' => [
        'title' => 'O ETag da página se perde no caminho',
        'text' => 'Sem ele o navegador não consegue perguntar “mudou?” e baixa a página inteira toda vez. :edge ou o servidor o remove.',
    ],
    'html_304' => [
        'title' => 'Uma requisição repetida da página não recebe 304',
        'text' => 'O ETag chega, mas a resposta “não modificado” não chega ao navegador: :edge ou o servidor a intercepta.',
    ],
    'html_revalidate' => [
        'title' => 'As páginas são revalidadas por ETag',
        'text' => 'Uma página sem alterações volta como 304 sem corpo.',
    ],
    'http2' => [
        'title' => 'O site roda em HTTP/1.1',
        'text' => 'Em HTTP/2, estilos, scripts e fontes carregam em paralelo por uma única conexão, e o 103 Early Hints funciona. Ative o HTTP/2 junto com o HTTPS.',
    ],
    'hints_103' => [
        'title' => 'O 103 Early Hints está ativado',
        'text' => 'Enquanto a página é montada, o navegador já baixa as fontes e os estilos principais.',
    ],
    'hints_cloudflare' => [
        'title' => 'Ative o Early Hints no Cloudflare',
        'text' => 'O Flute lista fontes e estilos no cabeçalho Link, e o Cloudflare o transforma em um 103 para os próximos visitantes: Speed → Optimization → Content Optimization → Early Hints.',
    ],
    'hints_link' => [
        'title' => 'Fontes e estilos são declarados no cabeçalho Link',
        'text' => 'Um proxy ou CDN na frente do site pode enviá-los cedo ao navegador como um 103.',
    ],
    'hints_need_http2' => [
        'title' => 'O Early Hints espera pelo HTTPS',
        'text' => 'O FrankenPHP consegue enviar 103, mas os navegadores só aceitam em HTTP/2 e HTTP/3 — abra o site por https.',
    ],
    'hints_unavailable' => [
        'title' => 'O 103 Early Hints não está disponível neste servidor',
        'text' => 'O PHP-FPM não consegue enviar um 103 antes da resposta. O FrankenPHP (também atrás do nginx com early_hints) ou uma CDN como o Cloudflare conseguem.',
    ],
    'environment' => [
        'title' => 'O site é servido por :server, :protocol',
        'text' => 'O Flute decide sozinho quem comprime as páginas e como fontes e estilos saem cedo; abaixo está o que o servidor ainda poderia fazer melhor.',
    ],
    'environment_edge' => [
        'title' => 'O site é servido por :server, :protocol, atrás de :edge',
        'text' => 'O Flute decide sozinho quem comprime as páginas e como fontes e estilos saem cedo; abaixo está o que o servidor ainda poderia fazer melhor.',
    ],
    'images_no_gd' => [
        'title' => 'Variantes de imagem não são criadas',
        'text' => 'Este PHP não tem GD com WebP ou AVIF, então as miniaturas saem como originais em tamanho real. Instale a extensão GD (pacote php-gd) e o Flute cria cópias leves sozinho.',
    ],
    'images_no_avif' => [
        'title' => 'As imagens são redimensionadas só para WebP',
        'text' => 'O GD deste PHP foi compilado sem AVIF, que é mais 20–30% mais leve que WebP. É preciso PHP 8.1+ com GD compilado com libavif.',
    ],
    'images_ok' => [
        'title' => 'Variantes de imagem: :formats',
        'text' => '',
    ],
    'variants_unwritable' => [
        'title' => 'A pasta de variantes de imagem não tem permissão de escrita',
        'text' => 'O PHP não consegue gravar cópias redimensionadas em :path, então os visitantes recebem os originais. Dê permissão de escrita ao usuário com que o PHP roda.',
    ],
    'avif_type' => [
        'title' => 'O servidor envia AVIF como “:type”',
        'text' => 'O navegador não vai mostrar essa imagem. Adicione o tipo image/avif à configuração do servidor.',
    ],
    'variants_cache' => [
        'title' => 'Variantes de imagem não ficam muito tempo em cache',
        'text' => 'Uma cópia nunca muda (o nome dela traz a data do original), mas chega com “:value” e o navegador pede de novo. Deixe o servidor ler o public/.htaccess ou defina o cabeçalho você mesmo.',
    ],
    'private_public' => [
        'title' => 'Os arquivos privados estão abertos a todos: :folders',
        'text' => 'Os arquivos privados e os backups compartilham o bucket, e o bucket inteiro pode ser lido por qualquer pessoa: quem souber um caminho consegue baixá-los. Abra apenas assets/ com a política de bucket abaixo ou dê aos arquivos privados e backups um bucket próprio.',
    ],
    'probe_running' => [
        'title' => 'A entrega está sendo verificada',
        'text' => 'A verificação está rodando agora e leva alguns segundos — recarregue a página.',
    ],
    'state_unwritable' => [
        'title' => 'A pasta :path não tem permissão de escrita',
        'text' => 'O Flute guarda ali o que a verificação de entrega encontrou. Enquanto o PHP não puder gravar nela, compressão e cache não são verificados.',
    ],
    'assets_unwritable' => [
        'title' => 'Não é possível salvar os estilos e scripts compilados',
        'text' => 'O Flute os grava, com cópias brotli prontas, em :path. Torne o usuário com que o PHP roda o dono dessa pasta.',
    ],
    'memory_limit' => [
        'title' => 'O limite de memória do PHP está baixo',
        'text' => 'Importações, relatórios e atualizações podem parar no meio. Agora :value, defina 128M ou mais.',
    ],
    'max_execution_time' => [
        'title' => 'O limite de tempo de execução está curto',
        'text' => 'Operações longas (importação, backup, atualização) são interrompidas. Agora :value s, defina 30 ou mais.',
    ],
    'upload_max_filesize' => [
        'title' => 'O limite de tamanho de upload está pequeno',
        'text' => 'Avatares, banners e arquivos de módulos maiores que :value não podem ser enviados.',
    ],
    'post_max_size' => [
        'title' => 'O limite de tamanho do POST está pequeno',
        'text' => 'Formulários e uploads grandes são cortados. Agora :value.',
    ],
    'performance_mode' => [
        'title' => 'O modo de desempenho está desativado',
        'text' => 'Ative-o nas configurações do site: o contêiner DI é compilado e a configuração e as rotas ficam em cache — um ganho perceptível em cada requisição.',
    ],
    'opcache' => [
        'title' => 'O OPcache está desativado',
        'text' => 'Sem OPcache, o PHP recompila cada arquivo a cada requisição. É a aceleração mais barata que existe — ative a extensão.',
    ],
    'jit' => [
        'title' => 'O JIT está desativado',
        'text' => 'Opcional: uma pequena aceleração para cálculos pesados.',
    ],
    'jit_no_opcache' => [
        'title' => 'O JIT não está disponível',
        'text' => 'O JIT só funciona junto com o OPcache, e a extensão não está instalada.',
    ],
    'opcache_validate' => [
        'title' => 'O OPcache verifica os arquivos a cada requisição',
        'text' => 'O PHP verifica se cada arquivo mudou a cada requisição. Desative isso — o Flute limpa o cache sozinho depois de salvamentos e atualizações.',
    ],
    'opcache_memory' => [
        'title' => 'A memória do OPcache está baixa',
        'text' => 'Sob carga, o cache de código reinicia e o site fica lento. Agora :value MB, defina 128 ou mais.',
    ],
    'opcache_files' => [
        'title' => 'O OPcache tem poucos espaços para arquivos',
        'text' => 'Parte do código não fica em cache. Agora :value, defina 10000 ou mais.',
    ],
    'opcache_interned' => [
        'title' => 'O buffer de strings do OPcache está pequeno',
        'text' => 'Opcional: menos memória para strings repetidas. Agora :value MB.',
    ],
    'cache_array' => [
        'title' => 'O cache não sobrevive a uma requisição',
        'text' => 'O driver de cache é “array”. Configurações, widgets e dados compilados são refeitos a cada requisição. Use Redis ou arquivos.',
    ],
    'cache_file' => [
        'title' => 'O cache fica em arquivos',
        'text' => 'Funciona, mas o Redis é muito mais rápido sob carga. Instale o Redis no servidor (ou peça à hospedagem), depois defina CACHE_DRIVER=redis e REDIS_HOST, ou o driver em config/cache.php.',
    ],
    'cache_apcu' => [
        'title' => 'O cache fica no APCu',
        'text' => 'O APCu é memória dentro do PHP do servidor web: o agendador e os comandos de console têm sua própria cópia ou nenhuma, então o site não vê o que eles guardam em cache e «php flute cache:clear» não o limpa. Use Redis ou arquivos.',
    ],
    'cache_fallback' => [
        'title' => 'O backend de cache está inacessível',
        'text' => 'O driver configurado é “:driver”, mas a conexão falhou — o Flute passou para o cache em arquivos. Verifique se o :driver está rodando e acessível.',
    ],
    'sapi' => [
        'title' => 'O PHP roda como módulo do Apache',
        'text' => 'O mod_php (geralmente com prefork) consome muita memória e bloqueia os workers. Mude para PHP-FPM com o MPM event para usar menos RAM e atender mais requisições ao mesmo tempo.',
    ],
    'open_basedir' => [
        'title' => 'open_basedir está ativado',
        'text' => 'Com ele o PHP não guarda os caminhos dos arquivos e as páginas demoram cerca do dobro para abrir. Se o servidor tem apenas os seus sites, desative-o no painel da hospedagem ou peça ao suporte.',
    ],
    'realpath_cache' => [
        'title' => 'O cache de caminhos do sistema de arquivos está pequeno',
        'text' => 'Opcional: menos acessos ao disco. Agora :value.',
    ],
    'realpath_cache_ttl' => [
        'title' => 'A validade do cache de caminhos está curta',
        'text' => 'Opcional: menos acessos ao disco em produção. Agora :value s.',
    ],
    'expose_php' => [
        'title' => 'O PHP divulga sua versão',
        'text' => 'Cada resposta informa aos scanners a sua versão do PHP.',
    ],
    'display_errors' => [
        'title' => 'Os erros são mostrados aos visitantes',
        'text' => 'O display_errors está ativado em produção: o texto do erro pode expor caminhos, consultas e chaves. Desative-o — os erros continuam nos logs.',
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
        'text' => 'Ele responde em :where sem senha, então outros sites deste servidor poderiam ler o cache e as sessões. O Flute fica com arquivos até o Redis ter uma senha ou um socket que só o site consegue abrir.',
    ],
];
