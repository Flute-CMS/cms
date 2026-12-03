<?php

return [
    'locked' => 'Este site já está instalado, mas as definições foram substituídas. Reponha a pasta config a partir de uma cópia de segurança. Para instalar de raiz, elimine o ficheiro storage/.installed.',
    'title' => 'Instalação do Flute',
    'error_back' => 'Voltar à configuração',
    'requirements' => [
        'installed' => 'instalado',
        'not_installed' => 'não instalado',
        'writable' => 'com permissão de escrita',
        'not_writable' => 'sem permissão de escrita',
    ],
    'common' => [
        'next' => 'Continuar',
        'back' => 'Voltar',
        'change' => 'Alterar',
        'copy' => 'Copiar',
        'language' => 'Idioma da instalação',
        'checking' => 'A verificar',
        'lost' => 'O servidor não respondeu. Verifique a sua ligação e tente novamente.',
        'skip' => 'Ignorar',
    ],
    'lang' => [
        'title' => 'Escolha um idioma',
    ],
    'host' => [
        'title' => 'Onde está alojado o site',
        'lead' => 'Mostramos-lhe onde clicar no seu próprio painel.',
        'detected' => 'Parece ser :panel. Se não for, escolha o seu.',
        'own_hint' => 'sem painel, acesso por SSH',
        'unsure' => 'Não tem a certeza? A ligação para o seu painel está no e-mail do seu alojamento.',
        'label' => 'Alojamento',
    ],
    'check' => [
        'extensions' => 'Extensões: :passed de :total',
        'folders' => 'Pastas para ficheiros',
        'title' => 'O servidor precisa de um ajuste',
        'lead' => ':passed de :total verificações concluídas com sucesso. O site não arranca sem as restantes.',
        'again' => 'Verificar novamente',
        'still' => 'Ainda não está corrigido. Se acabou de alterar as definições, aguarde um minuto: o alojamento aplica-as com algum atraso.',
        'guide' => 'Como ativar uma extensão PHP',
        'advice_title' => 'O servidor está pronto, e pode ser mais rápido',
        'advice_lead' => 'Nada disto impede a instalação. Corrija o que conseguir enquanto o painel de alojamento está aberto, ou continue.',
        'advice_more' => 'Também vale a pena corrigir — isto não impede a instalação:',
        'advice_later' => 'Depois da instalação, a administração verifica também a compressão e a cache no site em produção e guarda esta lista em «Sobre o sistema».',
        'speed_guide' => 'Onde tornar o site mais rápido',
        'ext' => [
            'title' => 'A extensão PHP «:name» não está ativada',
            'text' => 'Ativa-se nas definições de PHP do seu alojamento.',
        ],
        'php' => [
            'title' => 'É necessário PHP :name ou mais recente',
            'text' => 'O site está a funcionar com PHP :current. A versão altera-se nas definições do site, no seu alojamento.',
        ],
        'dir' => [
            'title' => 'A pasta «:name» não tem permissão de escrita',
            'text' => 'O site guarda ficheiros nessa pasta. Torne o utilizador com que o site funciona o proprietário desta pasta.',
        ],
    ],
    'db' => [
        'title' => 'Ligue uma base de dados',
        'lead' => 'É nela que o site guarda os jogadores, as compras e as definições. Criar uma base de dados no painel do seu alojamento demora um minuto.',
        'kind' => 'Tipo de base de dados',
        'name' => 'Nome da base de dados',
        'user' => 'Utilizador da base de dados',
        'password' => 'Palavra-passe da base de dados',
        'password_ph' => 'Cole a palavra-passe — nós verificamos',
        'owner_password' => 'Senha da conta do proprietário',
        'host' => 'Servidor da base de dados',
        'port' => 'Porta',
        'busy' => 'A verificar a ligação',
        'saved' => 'A base de dados já está ligada. Não é preciso introduzir a palavra-passe outra vez.',
        'guide' => 'Onde obter estes dados',
        'guide_note' => 'Não tem acesso ao painel? O seu alojamento envia os mesmos dados por e-mail depois de a base de dados ser criada.',
        'prefix_note' => 'O painel coloca «:prefix» antes do nome da base de dados e do utilizador — introduza-os por completo.',
        'ok' => [
            'empty' => 'Ligado: :server, a base de dados está vazia.',
            'used' => 'Ligado: :server. A base de dados já tem tabelas (:count) — o site acrescenta as suas ao lado.',
            'missing' => 'Ligado: :server. Ainda não existe a base de dados «:database» — a instalação vai criá-la.',
        ],
        'err' => [
            'name' => 'O nome de uma base de dados só pode conter letras latinas, algarismos e sublinhados.',
            'name_empty' => 'Introduza o nome da base de dados.',
            'user_empty' => 'Introduza o utilizador da base de dados.',
            'host' => 'O endereço do servidor da base de dados tem caracteres a mais. Normalmente é localhost.',
            'port' => 'A porta é um número: normalmente 3306 para MySQL e 5432 para PostgreSQL.',
            'driver' => 'A extensão PHP «:driver» não está ativada no servidor; sem ela, o site não consegue aceder a este tipo de base de dados.',
            'denied' => 'O utilizador ou a palavra-passe não funcionaram. Verifique-os no painel do seu alojamento, na secção das bases de dados.',
            'unreachable' => 'O servidor da base de dados não responde. Verifique o endereço e a porta: o mais habitual é localhost e 3306.',
            'no_access' => 'A palavra-passe está certa, mas o utilizador não tem acesso à base de dados «:database». Dê-lhe acesso no painel do seu alojamento.',
            'cannot_create' => 'Não existe a base de dados «:database» e este utilizador não a pode criar. Crie-a no painel do seu alojamento e tente novamente.',
            'old' => ':server :current é demasiado antigo. É necessária a versão :required ou mais recente.',
            'taken' => 'Já existe um site Flute instalado nesta base de dados. Escolha uma base de dados vazia ou remova dela as tabelas antigas.',
            'unknown' => 'Não foi possível ligar à base de dados. Verifique o endereço do servidor, o nome da base de dados, o utilizador e a palavra-passe.',
        ],
    ],
    'you' => [
        'title' => 'Você e o seu site',
        'lead' => 'É com esta conta que vai iniciar sessão como proprietário.',
        'email' => 'E-mail',
        'password' => 'Palavra-passe',
        'password_ph' => 'Pelo menos 8 caracteres',
        'generate' => 'Gerar',
        'site' => 'Nome do site',
        'site_ph' => 'Por exemplo, Arena Community',
        'login' => 'Nome de utilizador',
        'url' => 'Endereço do site',
        'timezone' => 'Fuso horário',
        'language' => 'Idioma do site',
        'key_ok' => 'A chave foi guardada. O site vai ligar-se quando a instalação terminar.',
        'key_bad' => 'A chave não funcionou. Copie-a outra vez da sua conta flute-cms.com.',
        'preview' => 'Um esboço do seu site. Vai sendo preenchido à medida que responde.',
        'owner' => 'proprietário',
        'err' => [
            'email' => 'Verifique o e-mail: o endereço tem um erro.',
            'login' => 'O nome de utilizador tem entre 6 e 20 letras latinas, algarismos, pontos, hífenes ou sublinhados.',
            'password' => 'A palavra-passe tem de ter pelo menos 8 caracteres.',
            'name' => 'Introduza o nome do site, até 100 caracteres.',
            'url' => 'O endereço do site tem de começar por http:// ou https://.',
            'timezone' => 'Não foi possível detetar o fuso horário.',
            'owner' => 'A conta do proprietário já existe. Introduza a respetiva palavra-passe para continuar a instalação.',
        ],
    ],
    'game' => [
        'title' => 'O que joga a sua comunidade',
        'lead' => 'Preparamos um aspeto e páginas prontos para este jogo. Pode alterá-los mais tarde.',
        'database' => 'Base de dados',
        'owner' => 'Proprietário',
        'install' => 'Instalar',
        'welcome' => 'Comunidade de :game',
        'none' => 'Não há conjuntos prontos. O site será instalado limpo; configure o aspeto no Studio.',
    ],
    'key' => [
        'title' => 'Chave Flute',
        'lead' => 'A chave da sua conta flute-cms.com desbloqueia as atualizações do motor e o catálogo de módulos. Pode ignorar este passo e adicionar a chave mais tarde, na administração.',
        'label' => 'Chave',
        'mods_title' => 'O que instalar com o site',
        'mods_wait' => 'Introduza a chave — mostramos os módulos que pode instalar de imediato.',
        'mods_lead' => 'Os módulos assinalados são instalados logo a seguir ao site.',
        'mods_none' => 'O catálogo de módulos não está disponível neste momento. Pode instalar módulos mais tarde, na administração.',
        'mods_later' => 'A chave está ligada. Instale os módulos na administração, em «Extensões».',
        'mods_recommended' => 'Recomendados para o seu jogo',
    ],
    'server' => [
        'title' => 'Adicione um servidor de jogo',
        'lead' => 'O site vai mostrar o estado, o mapa e os jogadores do servidor. Pode ignorar este passo e adicionar um servidor mais tarde.',
        'address' => 'Endereço do servidor',
        'map' => 'Mapa',
        'players' => 'Jogadores',
        'card_wait' => 'O seu servidor vai aparecer aqui',
        'online' => 'O servidor responde: :name.',
        'offline' => 'O servidor não respondeu. Vamos adicioná-lo na mesma — pode corrigir o endereço e a porta na administração.',
        'bad' => 'Um endereço tem este aspeto: 1.2.3.4:27015 ou play.example.com.',
    ],
    'steam' => [
        'title' => 'Iniciar sessão com o Steam',
        'lead' => 'Os jogadores vão poder iniciar sessão através do Steam, e poderá associar a sua própria conta logo após a instalação. Para isso é necessária uma chave Steam Web API, que é gratuita. Pode ignorar este passo.',
        'label' => 'Chave Steam Web API',
        'get' => 'Obter uma chave no site do Steam',
        'domain' => 'Introduza :host no campo «Domain Name».',
        'ok' => 'A chave tem o formato certo. O Steam verifica-a no primeiro início de sessão.',
        'bad' => 'Uma chave Steam tem 32 caracteres: algarismos e letras de A a F.',
    ],
    'cron' => [
        'title' => 'Ative as tarefas em segundo plano',
        'lead' => 'Sem elas, os e-mails e as notificações não são enviados, as atualizações não são instaladas e nada do que fica para mais tarde acontece: as compras não expiram, as exportações de dados não são feitas. Adicione ao agendador do seu alojamento uma tarefa que seja executada a cada minuto.',
        'guide' => 'Onde adicionar a tarefa',
        'waiting' => 'A aguardar a primeira execução. Normalmente demora até um minuto.',
        'ok' => 'As tarefas em segundo plano estão a funcionar.',
        'later' => 'Pode continuar e ativá-las mais tarde — a administração deixa um lembrete.',
        'skip' => 'Faço isto mais tarde',
        'added' => 'O instalador já adicionou a tarefa ao agendador do painel, não é preciso fazer nada. É executada uma vez por minuto.',
    ],
    'connect' => [
        'via' => 'Através do :panel',
        'manual' => 'Faço eu',
        'lead' => 'O instalador cria a base de dados e adiciona as tarefas em segundo plano sozinho. Para isso, precisa dos seus dados de acesso ao painel.',
        'address' => 'Endereço do painel',
        'site' => 'Site',
        'pick' => 'O painel tem vários sites. Escolha o que está a instalar e clique outra vez.',
        'no_sites' => 'O painel não mostrou nenhum site para estes dados de acesso.',
        'login' => 'Nome de utilizador do painel',
        'secret' => 'Palavra-passe do painel',
        'hint_hestia' => 'É necessário o administrador do painel. Uma chave de acesso serve em vez da palavra-passe.',
        'hint_plesk' => 'Qualquer utilizador do Plesk pode criar a base de dados; só o administrador do servidor adiciona a tarefa e as extensões. Uma chave de API serve em vez da palavra-passe.',
        'guide' => 'O que o instalador vai fazer',
        'steps' => 'Criar uma base de dados e o respetivo utilizador com uma palavra-passe forte.
Adicionar ao agendador uma tarefa que é executada a cada minuto.
Preencher aqui sozinho os dados da base de dados — não é preciso copiar nada.',
        'note' => 'Os dados de acesso são usados uma única vez e não ficam guardados em lado nenhum.',
        'go' => 'Criar a base de dados',
        'busy' => 'A criar a base de dados no painel…',
        'made' => 'A base de dados «:name» foi criada através do :panel.',
        'made_cron' => 'As tarefas em segundo plano também foram adicionadas.',
        'ext_via' => 'Ativar através do :panel',
        'ext_go' => 'Ativar extensões',
        'ext_busy' => 'O painel está a instalar as extensões. Normalmente demora menos de um minuto; a página atualiza-se sozinha.',
        'ext_left' => 'O painel não tem estas extensões: :names. Ative-as seguindo as instruções à direita.',
        'err' => [
            'auth' => 'O painel não aceitou o nome de utilizador ou a palavra-passe.',
            'address' => 'O instalador só comunica com um painel neste mesmo servidor. Indique 127.0.0.1 com a porta do painel, por exemplo 127.0.0.1:8888.',
            'unreachable' => 'O painel não responde neste servidor. Faça este passo por si — as instruções estão à direita.',
            'rights' => 'O painel não permite isto a este utilizador. Inicie sessão como administrador do servidor ou faça o passo por si.',
            'limit' => 'O seu plano no painel atingiu o limite de bases de dados ou de tarefas agendadas.',
            'exists' => 'Já existe uma base de dados com este nome. Crie uma por si, com outro nome.',
            'twofa' => 'O painel pede um código de início de sessão, e o instalador não consegue entrar dessa forma. Faça o passo por si.',
            'hestia_blocked' => 'O HestiaCP não aceita pedidos vindos do próprio servidor. Execute nele como root: v-add-sys-api-ip 127.0.0.1 — e clique outra vez.',
            'hestia_off' => 'A API está desligada no HestiaCP. Ative-a: «Server settings», «System», «API».',
            'unknown' => 'O painel respondeu com um erro. Faça o passo por si — as instruções estão à direita.',
        ],
    ],
    'run' => [
        'title' => 'A instalar',
        'lead' => 'Normalmente demora menos de um minuto. Se algo interromper, abra esta página outra vez — continuamos do mesmo ponto.',
        'database' => 'A ligar a base de dados',
        'schema' => 'A preparar a base de dados',
        'tables' => 'A criar tabelas e funções',
        'account' => 'A criar a sua conta e o seu site',
        'starter' => 'A preparar as páginas e o aspeto',
        'extras' => 'A adicionar o servidor e o início de sessão com o Steam',
        'finish' => 'A verificar se tudo funciona',
        'failed' => 'A instalação parou',
        'retry' => 'Tentar novamente',
        'fix' => 'Corrigir as respostas',
        'building' => 'A construir o site.',
        'slow' => 'Ainda a decorrer, há :time.',
        'err' => [
            'unknown' => 'Essa etapa da instalação não existe.',
            'order' => 'A etapa anterior tem de ser concluída primeiro. Recarregue a página.',
            'database' => 'Não foi possível guardar a ligação à base de dados. Verifique se a pasta config tem permissão de escrita.',
            'schema' => 'Não foi possível preparar a base de dados. Os detalhes estão em storage/logs. Tente novamente.',
            'tables' => 'Não foi possível criar as tabelas. Os detalhes estão em storage/logs. Tente novamente.',
            'account' => 'Não foi possível criar a conta. Os detalhes estão em storage/logs. Tente novamente.',
            'starter' => 'Não foi possível preparar as páginas.',
            'extras' => 'Não foi possível adicionar o servidor e o Steam. Pode configurá-los mais tarde, na administração.',
            'finish' => 'Não foi possível concluir a instalação. Os detalhes estão em storage/logs.',
            'no_owner' => 'A conta do proprietário não tem permissões. Volte a «Você e o seu site» e crie-a de novo.',
            'db_locked' => 'A conta do proprietário já está nesta base de dados, por isso a base não pode ser alterada agora.',
            'db_lost' => 'O banco de dados não responde. Digite a senha da conta do proprietário para conectar outro.',
            'db_lost_old' => 'O banco de dados não responde e esta instalação não guarda registro do proprietário para conferir a senha. Corrija a conexão em config/database.php.',
        ],
    ],
    'done' => [
        'title' => '«:name» está instalado',
        'ready' => 'O seu site está pronto',
        'lead_in' => 'Já tem sessão iniciada como proprietário.',
        'lead_out' => 'Inicie sessão no site com o e-mail e a palavra-passe que acabou de introduzir — a administração abre depois de entrar.',
        'admin' => 'Abrir a administração',
        'draft' => 'As páginas e o aspeto para :game estão guardados como rascunho. Abra o editor, reveja-os e publique.',
        'studio' => 'Abrir o editor',
        'steam' => 'Associar o Steam',
        'mods_run' => 'A instalar módulos, :at de :count: :name',
        'mods_ok' => 'Módulos instalados: :count.',
        'mods_unbound' => 'Os módulos não foram instalados: o site ainda não está ligado ao Flute. Ligue-o na administração, em «Extensões».',
        'mods_bad' => 'Não foram instalados: :names. Instale-os a partir da administração, que mostra o motivo.',
        'site' => 'Abrir o site',
        'next' => '«Primeiros passos» está à sua espera na barra lateral da administração: logótipo, pagamentos, funções.',
        'link_title' => 'Ligue o servidor ao site',
        'link_text' => 'Instale o plugin no servidor de jogo e execute o comando na consola do servidor. O comando é mostrado uma única vez — copie-o agora.',
        'link_download' => 'Transferir o plugin',
    ],
    'panels' => [
        'last' => 'Copie o nome, o utilizador e a palavra-passe para os campos à esquerda.',
        'back' => 'Volte aqui e clique em «Verificar novamente».',
        'fast' => [
            'db' => 'Abra «Management» no menu e depois «Databases».
Clique em «New database». Defina um nome e uma palavra-passe — o painel preenche sozinho o nome do utilizador.',
            'ext' => 'Abra «Management» no menu e depois «PHP».
No separador «PHP modules», escolha a versão de PHP do seu site, procure a extensão e clique no ícone de instalação na respetiva linha.',
            'cron' => 'Abra «Management» no menu, depois «Scheduler», e clique em «New task».
Mude para «Classic mode» e cole a linha inteira no campo «Task».',
            'speed' => 'Abra o cartão do site, depois «Settings», o separador «Backend (PHP, Reverse proxy, etc.)», e escolha o handler PHP-FPM.
No separador «Static content», marque «Enable Gzip», defina o nível de compressão 5 e um «Caching period (days)», por exemplo 30.
No separador «HTTPS», escolha um certificado em «SSL certificate (https)» — depois disso fica disponível «Enable HTTP2».
Instale o Redis em «Applications» e depois, por SSH, abra-o ao site através de um socket, não por TCP sem palavra-passe: assim o instalador guarda lá a cache do site.
O OPcache já está ligado no PHP do painel. Para que não volte a verificar os ficheiros, abra «PHP settings» no cartão do site, procure opcache.validate_timestamps e defina 0.',
        ],
        'isp' => [
            'db' => 'Abra «Databases» e clique em «Create a database».
Defina um nome, um utilizador e uma palavra-passe. O painel pode gerar a palavra-passe.',
            'ext' => 'Abra «PHP» e escolha a versão de PHP do seu site.
Em «Extensions», clique em «Install» ou «Enable» junto da que precisa.',
            'cron' => 'Abra «CRON jobs» e crie uma tarefa.',
            'speed' => 'Nas definições do site, escolha o modo do PHP «FastCGI (Nginx + PHP-FPM)».
Nas mesmas definições, ative a compressão no nível 5 e a cache para os ficheiros estáticos.
Em «PHP», escolha a versão do site e ative o opcache em «Extensions».
O administrador ativa o HTTP/2 nas definições do servidor web — todos os sites com certificado SSL passam a usá-lo.',
        ],
        'hestia' => [
            'db' => 'Abra o separador «DB» e clique em «Add Database».
Defina um nome, um utilizador e uma palavra-passe.',
            'ext' => 'Ligue-se ao servidor por SSH.
Execute o comando abaixo.',
            'cron' => 'Abra o separador «CRON» e clique em «Add Cron Job».',
            'speed' => 'Abra «Web», edite o site e ative o SSL com Let\'s Encrypt.
As definições do PHP ficam no pool PHP-FPM do site ou no .user.ini: adicione as linhas abaixo e reinicie o PHP.
Instale o Redis por SSH (apt install redis-server) e abra-o ao site apenas por socket, não por TCP sem palavra-passe: assim o instalador guarda lá a cache do site.',
        ],
        'cpanel' => [
            'db' => 'Em «Databases», abra «Database Wizard».
Crie uma base de dados e um utilizador. No passo dos privilégios, assinale «All privileges».',
            'ext' => 'Em «Software», abra «Select PHP Version» e assinale a extensão.
Se essa opção não existir, é o suporte do seu alojamento que ativa as extensões — escreva-lhes.',
            'cron' => 'Em «Advanced», abra «Cron Jobs» e clique em «Add New Cron Job».',
            'speed' => 'Em «Software», abra «Optimize Website» e escolha «Compress All Content».
O OPcache e o HTTP/2 são configurados pelo administrador do servidor no WHM, «EasyApache 4»: a extensão opcache e o módulo mod_http2. Num alojamento partilhado, contacte o suporte.
No cPanel, o Redis também é instalado pelo administrador.',
        ],
        'plesk' => [
            'db' => 'Em «Websites & Domains», abra «Databases» e clique em «Add Database».
Crie um utilizador e uma palavra-passe na mesma janela.',
            'ext' => 'Abra «Tools & Settings» e depois «PHP Settings».
Escolha a versão de PHP do seu site e assinale a extensão no separador «Extensions». Só o administrador do servidor vê esta secção.',
            'cron' => 'Em «Websites & Domains», abra «Scheduled Tasks» e clique em «Add Task».
Em «Run», escolha «Cron style» e introduza * * * * *.',
            'speed' => 'Em «Websites & Domains», abra as definições «PHP» do site e ative o opcache.enable.
Emita um certificado SSL para o site: com ele, o Plesk serve as páginas por HTTP/2 e comprime-as com brotli sozinho.
O administrador pode afinar o PHP e o nginx de uma só vez: «Tools & Settings», «Performance Booster».
O Redis é instalado pelo administrador do servidor (por SSH ou com a extensão Docker); o instalador só o usa através de um socket fechado às outras contas ou com palavra-passe.',
        ],
        'own' => [
            'name' => 'Servidor próprio',
            'db' => 'Ligue-se ao servidor por SSH e abra a consola do MySQL.
Execute os comandos abaixo com a sua própria palavra-passe.',
            'ext' => 'Ligue-se ao servidor por SSH.
Execute o comando abaixo.',
            'cron' => 'Execute crontab -e como o utilizador do site e adicione a linha.',
            'speed' => 'Coloque as linhas de PHP abaixo num ficheiro na pasta conf.d do seu PHP (por exemplo, 99-flute.ini) e reinicie o PHP-FPM.
Instale o Redis (apt install redis-server) e abra-o ao site apenas por socket, não por TCP sem palavra-passe: assim o instalador guarda lá a cache do site.
Ative HTTPS e HTTP/2 no nginx ou no Apache. Depois da instalação, a administração mostra linhas prontas para o seu servidor.',
        ],
    ],
];
