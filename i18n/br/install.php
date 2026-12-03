<?php

return [
    'locked' => 'Este site já está instalado, mas as configurações foram sobrescritas. Restaure a pasta config de um backup. Para instalar do zero, exclua o arquivo storage/.installed.',
    'title' => 'Instalação do Flute',
    'error_back' => 'Voltar para a configuração',
    'requirements' => [
        'installed' => 'instalado',
        'not_installed' => 'não instalado',
        'writable' => 'com permissão de gravação',
        'not_writable' => 'sem permissão de gravação',
    ],
    'common' => [
        'next' => 'Continuar',
        'back' => 'Voltar',
        'change' => 'Alterar',
        'copy' => 'Copiar',
        'language' => 'Idioma da instalação',
        'checking' => 'Verificando',
        'lost' => 'O servidor não respondeu. Verifique sua conexão e tente de novo.',
        'skip' => 'Pular',
    ],
    'lang' => [
        'title' => 'Escolha um idioma',
    ],
    'host' => [
        'title' => 'Onde o site está hospedado',
        'lead' => 'Vamos mostrar onde clicar no seu próprio painel.',
        'detected' => 'Parece ser :panel. Se não for, escolha o seu.',
        'own_hint' => 'sem painel, acesso por SSH',
        'unsure' => 'Não tem certeza? O link do seu painel está no e-mail da sua hospedagem.',
        'label' => 'Hospedagem',
    ],
    'check' => [
        'extensions' => 'Extensões: :passed de :total',
        'folders' => 'Pastas para arquivos',
        'title' => 'O servidor precisa de um ajuste',
        'lead' => ':passed de :total verificações aprovadas. O site não vai iniciar sem as demais.',
        'again' => 'Verificar de novo',
        'still' => 'Ainda não foi corrigido. Se você acabou de mudar as configurações, espere um minuto: a hospedagem demora um pouco para aplicá-las.',
        'guide' => 'Como ativar uma extensão do PHP',
        'advice_title' => 'O servidor está pronto, e pode ficar mais rápido',
        'advice_lead' => 'Nada disso impede a instalação. Corrija o que der enquanto o painel da hospedagem está aberto, ou continue.',
        'advice_more' => 'Também vale corrigir — isso não impede a instalação:',
        'advice_later' => 'Depois da instalação, o painel de administração também verifica a compressão e o cache no site no ar e guarda esta lista em “Sobre o sistema”.',
        'speed_guide' => 'Onde deixar o site mais rápido',
        'ext' => [
            'title' => 'A extensão do PHP “:name” não está ativada',
            'text' => 'Ela é ativada nas configurações de PHP da sua hospedagem.',
        ],
        'php' => [
            'title' => 'É necessário o PHP :name ou mais recente',
            'text' => 'O site está rodando no PHP :current. A versão é alterada nas configurações do site, na sua hospedagem.',
        ],
        'dir' => [
            'title' => 'A pasta “:name” não tem permissão de gravação',
            'text' => 'O site salva arquivos nela. Defina como dono desta pasta o usuário com que o site roda.',
        ],
    ],
    'db' => [
        'title' => 'Conecte um banco de dados',
        'lead' => 'É nele que o site guarda jogadores, compras e configurações. Criar um banco de dados no painel da sua hospedagem leva um minuto.',
        'kind' => 'Tipo de banco de dados',
        'name' => 'Nome do banco de dados',
        'user' => 'Usuário do banco de dados',
        'password' => 'Senha do banco de dados',
        'password_ph' => 'Cole a senha — nós mesmos verificamos',
        'owner_password' => 'Senha da conta do proprietário',
        'host' => 'Servidor do banco de dados',
        'port' => 'Porta',
        'busy' => 'Verificando a conexão',
        'saved' => 'O banco de dados já está conectado. Não é preciso digitar a senha de novo.',
        'guide' => 'Onde conseguir esses dados',
        'guide_note' => 'Sem acesso ao painel? Sua hospedagem envia os mesmos dados por e-mail depois que o banco de dados é criado.',
        'prefix_note' => 'O painel coloca “:prefix” na frente do nome do banco de dados e do usuário — digite-os por completo.',
        'ok' => [
            'empty' => 'Conectado: :server, o banco de dados está vazio.',
            'used' => 'Conectado: :server. O banco de dados já tem tabelas (:count) — o site vai adicionar as dele ao lado.',
            'missing' => 'Conectado: :server. Ainda não existe o banco de dados “:database” — a instalação vai criá-lo.',
        ],
        'err' => [
            'name' => 'O nome de um banco de dados só pode ter letras latinas, números e sublinhados.',
            'name_empty' => 'Informe o nome do banco de dados.',
            'user_empty' => 'Informe o usuário do banco de dados.',
            'host' => 'O endereço do servidor do banco de dados tem caracteres a mais. Normalmente é localhost.',
            'port' => 'A porta é um número: normalmente 3306 para MySQL e 5432 para PostgreSQL.',
            'driver' => 'A extensão do PHP “:driver” não está ativada no servidor; sem ela, o site não consegue acessar esse tipo de banco de dados.',
            'denied' => 'O usuário ou a senha não funcionaram. Confira os dois no painel da sua hospedagem, na seção de bancos de dados.',
            'unreachable' => 'O servidor do banco de dados não responde. Confira o endereço e a porta: o mais comum é localhost e 3306.',
            'no_access' => 'A senha está certa, mas o usuário não tem acesso ao banco de dados “:database”. Libere o acesso no painel da sua hospedagem.',
            'cannot_create' => 'Não existe o banco de dados “:database”, e este usuário não pode criá-lo. Crie-o no painel da sua hospedagem e tente de novo.',
            'old' => ':server :current é antigo demais. É necessária a versão :required ou mais recente.',
            'taken' => 'Já existe um site Flute instalado neste banco de dados. Escolha um banco de dados vazio ou remova dele as tabelas antigas.',
            'unknown' => 'Não foi possível conectar ao banco de dados. Confira o endereço do servidor, o nome do banco de dados, o usuário e a senha.',
        ],
    ],
    'you' => [
        'title' => 'Você e seu site',
        'lead' => 'É com esta conta que você vai entrar como dono.',
        'email' => 'E-mail',
        'password' => 'Senha',
        'password_ph' => 'Pelo menos 8 caracteres',
        'generate' => 'Gerar',
        'site' => 'Nome do site',
        'site_ph' => 'Por exemplo, Arena Community',
        'login' => 'Nome de usuário',
        'url' => 'Endereço do site',
        'timezone' => 'Fuso horário',
        'language' => 'Idioma do site',
        'key_ok' => 'A chave foi salva. O site vai se conectar quando a instalação terminar.',
        'key_bad' => 'A chave não funcionou. Copie-a mais uma vez da sua conta em flute-cms.com.',
        'preview' => 'Um esboço do seu site. Ele vai sendo preenchido conforme você responde.',
        'owner' => 'dono',
        'err' => [
            'email' => 'Confira o e-mail: o endereço tem um erro.',
            'login' => 'O nome de usuário tem de 6 a 20 letras latinas, números, pontos, hifens ou sublinhados.',
            'password' => 'A senha precisa ter pelo menos 8 caracteres.',
            'name' => 'Informe o nome do site, com até 100 caracteres.',
            'url' => 'O endereço do site precisa começar com http:// ou https://.',
            'timezone' => 'Não foi possível detectar o fuso horário.',
            'owner' => 'A conta do proprietário já existe. Digite a senha dela para continuar a instalação.',
        ],
    ],
    'game' => [
        'title' => 'O que a sua comunidade joga',
        'lead' => 'Vamos montar um visual e páginas prontos para este jogo. Você pode mudar tudo depois.',
        'database' => 'Banco de dados',
        'owner' => 'Dono',
        'install' => 'Instalar',
        'welcome' => 'Comunidade de :game',
        'none' => 'Não há conjuntos prontos. O site será instalado em branco; ajuste o visual no Studio.',
    ],
    'key' => [
        'title' => 'Chave do Flute',
        'lead' => 'A chave da sua conta em flute-cms.com libera as atualizações do motor e o catálogo de módulos. Você pode pular esta etapa e adicionar a chave depois, no painel de administração.',
        'label' => 'Chave',
        'mods_title' => 'O que instalar junto com o site',
        'mods_wait' => 'Informe a chave — mostraremos os módulos que você pode instalar agora mesmo.',
        'mods_lead' => 'Os módulos marcados são instalados logo depois do site.',
        'mods_none' => 'O catálogo de módulos não está disponível no momento. Você pode instalar módulos depois, no painel de administração.',
        'mods_later' => 'A chave está conectada. Instale os módulos no painel de administração, em “Extensões”.',
        'mods_recommended' => 'Recomendados para o seu jogo',
    ],
    'server' => [
        'title' => 'Adicione um servidor de jogo',
        'lead' => 'O site vai mostrar o status, o mapa e os jogadores do servidor. Você pode pular esta etapa e adicionar um servidor depois.',
        'address' => 'Endereço do servidor',
        'map' => 'Mapa',
        'players' => 'Jogadores',
        'card_wait' => 'Seu servidor vai aparecer aqui',
        'online' => 'O servidor responde: :name.',
        'offline' => 'O servidor não respondeu. Vamos adicioná-lo mesmo assim — você pode corrigir o endereço e a porta no painel de administração.',
        'bad' => 'Um endereço tem este formato: 1.2.3.4:27015 ou play.example.com.',
    ],
    'steam' => [
        'title' => 'Entrar com o Steam',
        'lead' => 'Os jogadores vão poder entrar pelo Steam, e você vincula a sua própria conta logo depois da instalação. Para isso é preciso uma chave da Steam Web API, que é gratuita. Você pode pular esta etapa.',
        'label' => 'Chave da Steam Web API',
        'get' => 'Obter uma chave no site do Steam',
        'domain' => 'Informe :host no campo “Domain Name”.',
        'ok' => 'A chave está no formato certo. O Steam vai verificá-la no primeiro login.',
        'bad' => 'Uma chave do Steam tem 32 caracteres: números e letras de A a F.',
    ],
    'cron' => [
        'title' => 'Ative as tarefas em segundo plano',
        'lead' => 'Sem elas, e-mails e notificações não são enviados, atualizações não são instaladas e nada do que fica para depois acontece: compras não expiram, exportações de dados não são feitas. Adicione ao agendador da sua hospedagem uma tarefa que rode a cada minuto.',
        'guide' => 'Onde adicionar a tarefa',
        'waiting' => 'Aguardando a primeira execução. Costuma levar até um minuto.',
        'ok' => 'As tarefas em segundo plano estão funcionando.',
        'later' => 'Você pode continuar e ativá-las depois — o painel de administração vai lembrar você.',
        'skip' => 'Faço isso depois',
        'added' => 'O instalador já adicionou a tarefa ao agendador do painel, não é preciso fazer nada. Ela roda uma vez por minuto.',
    ],
    'connect' => [
        'via' => 'Via :panel',
        'manual' => 'Faço por conta própria',
        'lead' => 'O instalador cria o banco de dados e adiciona as tarefas em segundo plano sozinho. Para isso, ele precisa do seu acesso ao painel.',
        'address' => 'Endereço do painel',
        'site' => 'Site',
        'pick' => 'O painel tem vários sites. Escolha o que você está instalando e clique de novo.',
        'no_sites' => 'O painel não mostrou nenhum site para este acesso.',
        'login' => 'Login do painel',
        'secret' => 'Senha do painel',
        'hint_hestia' => 'É preciso o administrador do painel. Uma chave de acesso serve no lugar da senha.',
        'hint_plesk' => 'Qualquer usuário do Plesk pode criar o banco de dados; só o administrador do servidor adiciona a tarefa e as extensões. Uma chave de API serve no lugar da senha.',
        'guide' => 'O que o instalador vai fazer',
        'steps' => 'Criar um banco de dados e o usuário dele com uma senha forte.
Adicionar ao agendador uma tarefa que roda a cada minuto.
Preencher sozinho os dados do banco aqui — não é preciso copiar nada.',
        'note' => 'O acesso é usado uma única vez e não fica salvo em lugar nenhum.',
        'go' => 'Criar o banco de dados',
        'busy' => 'Criando o banco de dados no painel…',
        'made' => 'O banco de dados “:name” foi criado via :panel.',
        'made_cron' => 'As tarefas em segundo plano também foram adicionadas.',
        'ext_via' => 'Ativar via :panel',
        'ext_go' => 'Ativar extensões',
        'ext_busy' => 'O painel está instalando as extensões. Costuma levar menos de um minuto; a página atualiza sozinha.',
        'ext_left' => 'O painel não tem estas extensões: :names. Ative-as seguindo as instruções à direita.',
        'err' => [
            'auth' => 'O painel não aceitou o login ou a senha.',
            'address' => 'O instalador só se conecta a um painel neste mesmo servidor. Informe 127.0.0.1 com a porta do painel, por exemplo 127.0.0.1:8888.',
            'unreachable' => 'O painel não responde neste servidor. Faça esta etapa por conta própria — as instruções estão à direita.',
            'rights' => 'O painel não permite isso a este usuário. Entre como administrador do servidor ou faça a etapa por conta própria.',
            'limit' => 'O seu plano no painel atingiu o limite de bancos de dados ou de tarefas agendadas.',
            'exists' => 'Já existe um banco de dados com este nome. Crie um por conta própria, com outro nome.',
            'twofa' => 'O painel pede um código de acesso, e o instalador não consegue entrar assim. Faça a etapa por conta própria.',
            'hestia_blocked' => 'O HestiaCP não aceita requisições vindas do próprio servidor. Execute nele como root: v-add-sys-api-ip 127.0.0.1 — e clique de novo.',
            'hestia_off' => 'A API está desativada no HestiaCP. Ative-a: “Server settings”, “System”, “API”.',
            'unknown' => 'O painel respondeu com um erro. Faça a etapa por conta própria — as instruções estão à direita.',
        ],
    ],
    'run' => [
        'title' => 'Instalando',
        'lead' => 'Normalmente leva menos de um minuto. Se algo interromper, abra esta página de novo — continuamos do mesmo ponto.',
        'database' => 'Conectando o banco de dados',
        'schema' => 'Preparando o banco de dados',
        'tables' => 'Criando tabelas e cargos',
        'account' => 'Criando sua conta e seu site',
        'starter' => 'Preparando as páginas e o visual',
        'extras' => 'Adicionando o servidor e o login pelo Steam',
        'finish' => 'Verificando se tudo funciona',
        'failed' => 'A instalação parou',
        'retry' => 'Tentar de novo',
        'fix' => 'Corrigir as respostas',
        'building' => 'Montando o site.',
        'slow' => 'Ainda em andamento, :time decorridos.',
        'err' => [
            'unknown' => 'Essa etapa da instalação não existe.',
            'order' => 'A etapa anterior precisa ser concluída primeiro. Recarregue a página.',
            'database' => 'Não foi possível salvar a conexão com o banco de dados. Confira se a pasta config tem permissão de gravação.',
            'schema' => 'Não foi possível preparar o banco de dados. Os detalhes estão em storage/logs. Tente de novo.',
            'tables' => 'Não foi possível criar as tabelas. Os detalhes estão em storage/logs. Tente de novo.',
            'account' => 'Não foi possível criar a conta. Os detalhes estão em storage/logs. Tente de novo.',
            'starter' => 'Não foi possível preparar as páginas.',
            'extras' => 'Não foi possível adicionar o servidor e o Steam. Você pode configurá-los depois, no painel de administração.',
            'finish' => 'Não foi possível concluir a instalação. Os detalhes estão em storage/logs.',
            'no_owner' => 'A conta do dono está sem permissões. Volte para “Você e seu site” e crie-a de novo.',
            'db_locked' => 'A conta do proprietário já está neste banco de dados, então não dá para trocar o banco agora.',
            'db_lost' => 'O banco de dados não responde. Digite a senha da conta do proprietário para conectar outro.',
            'db_lost_old' => 'O banco de dados não responde e esta instalação não guarda registro do proprietário para conferir a senha. Corrija a conexão em config/database.php.',
        ],
    ],
    'done' => [
        'title' => '“:name” está instalado',
        'ready' => 'Seu site está pronto',
        'lead_in' => 'Você já entrou como dono.',
        'lead_out' => 'Entre no site com o e-mail e a senha que você acabou de informar — o painel de administração abre depois do login.',
        'admin' => 'Abrir a administração',
        'draft' => 'As páginas e o visual para :game foram salvos como rascunho. Abra o editor, confira e publique.',
        'studio' => 'Abrir o editor',
        'steam' => 'Vincular o Steam',
        'mods_run' => 'Instalando módulos, :at de :count: :name',
        'mods_ok' => 'Módulos instalados: :count.',
        'mods_unbound' => 'Os módulos não foram instalados: o site ainda não está conectado ao Flute. Conecte-o no painel, em “Extensões”.',
        'mods_bad' => 'Não foram instalados: :names. Instale-os pelo painel de administração, lá aparece o motivo.',
        'site' => 'Abrir o site',
        'next' => '“Primeiros passos” espera por você no menu lateral do painel de administração: logo, pagamentos, cargos.',
        'link_title' => 'Conecte o servidor ao site',
        'link_text' => 'Instale o plugin no servidor de jogo e execute o comando no console dele. O comando aparece uma única vez — copie agora.',
        'link_download' => 'Baixar o plugin',
    ],
    'panels' => [
        'last' => 'Copie o nome, o usuário e a senha para os campos à esquerda.',
        'back' => 'Volte aqui e clique em “Verificar de novo”.',
        'fast' => [
            'db' => 'Abra “Management” no menu e depois “Databases”.
Clique em “New database”. Defina um nome e uma senha — o painel preenche sozinho o login do usuário.',
            'ext' => 'Abra “Management” no menu e depois “PHP”.
Na aba “PHP modules”, escolha a versão do PHP do seu site, encontre a extensão e clique no ícone de instalar na linha dela.',
            'cron' => 'Abra “Management” no menu, depois “Scheduler”, e clique em “New task”.
Mude para “Classic mode” e cole a linha inteira no campo “Task”.',
            'speed' => 'Abra o cartão do site, depois “Settings”, a aba “Backend (PHP, Reverse proxy, etc.)”, e escolha o handler PHP-FPM.
Na aba “Static content”, marque “Enable Gzip”, defina o nível de compressão 5 e um “Caching period (days)”, por exemplo 30.
Na aba “HTTPS”, escolha um certificado em “SSL certificate (https)” — depois disso “Enable HTTP2” fica disponível.
Instale o Redis em “Applications” e depois, por SSH, abra-o para o site por um socket, não por TCP sem senha: assim o instalador guarda lá o cache do site.
O OPcache já está ligado no PHP do painel. Para ele não verificar os arquivos de novo, abra “PHP settings” no cartão do site, procure opcache.validate_timestamps e defina 0.',
        ],
        'isp' => [
            'db' => 'Abra “Databases” e clique em “Create a database”.
Defina um nome, um usuário e uma senha. O painel pode gerar a senha.',
            'ext' => 'Abra “PHP” e escolha a versão do PHP do seu site.
Em “Extensions”, clique em “Install” ou “Enable” ao lado da que você precisa.',
            'cron' => 'Abra “CRON jobs” e crie uma tarefa.',
            'speed' => 'Nas configurações do site, escolha o modo do PHP “FastCGI (Nginx + PHP-FPM)”.
Nas mesmas configurações, ative a compressão no nível 5 e o cache para arquivos estáticos.
Em “PHP”, escolha a versão do site e ative o opcache em “Extensions”.
O administrador ativa o HTTP/2 nas configurações do servidor web — todo site com certificado SSL passa a usá-lo.',
        ],
        'hestia' => [
            'db' => 'Abra a aba “DB” e clique em “Add Database”.
Defina um nome, um usuário e uma senha.',
            'ext' => 'Conecte-se ao servidor por SSH.
Execute o comando abaixo.',
            'cron' => 'Abra a aba “CRON” e clique em “Add Cron Job”.',
            'speed' => 'Abra “Web”, edite o site e ative o SSL com Let\'s Encrypt.
As configurações do PHP ficam no pool PHP-FPM do site ou no .user.ini: adicione as linhas abaixo e reinicie o PHP.
Instale o Redis via SSH (apt install redis-server) e libere-o para o site só por socket, não por TCP sem senha: assim o instalador guarda ali o cache do site.',
        ],
        'cpanel' => [
            'db' => 'Em “Databases”, abra “Database Wizard”.
Crie um banco de dados e um usuário. Na etapa de privilégios, marque “All privileges”.',
            'ext' => 'Em “Software”, abra “Select PHP Version” e marque a extensão.
Se essa opção não existir, é o suporte da sua hospedagem que ativa as extensões — escreva para eles.',
            'cron' => 'Em “Advanced”, abra “Cron Jobs” e clique em “Add New Cron Job”.',
            'speed' => 'Em “Software”, abra “Optimize Website” e escolha “Compress All Content”.
O OPcache e o HTTP/2 são configurados pelo administrador do servidor no WHM, “EasyApache 4”: a extensão opcache e o módulo mod_http2. Em hospedagem compartilhada, fale com o suporte.
No cPanel, o Redis também é instalado pelo administrador.',
        ],
        'plesk' => [
            'db' => 'Em “Websites & Domains”, abra “Databases” e clique em “Add Database”.
Crie um usuário e uma senha na mesma janela.',
            'ext' => 'Abra “Tools & Settings” e depois “PHP Settings”.
Escolha a versão do PHP do seu site e marque a extensão na aba “Extensions”. Só o administrador do servidor vê esta seção.',
            'cron' => 'Em “Websites & Domains”, abra “Scheduled Tasks” e clique em “Add Task”.
Em “Run”, escolha “Cron style” e digite * * * * *.',
            'speed' => 'Em “Websites & Domains”, abra as configurações de “PHP” do site e ative o opcache.enable.
Emita um certificado SSL para o site: com ele, o Plesk entrega as páginas por HTTP/2 e as comprime com brotli sozinho.
O administrador pode ajustar o PHP e o nginx de uma vez: “Tools & Settings”, “Performance Booster”.
O Redis é instalado pelo administrador do servidor (via SSH ou com a extensão Docker); o instalador só o usa por um socket fechado às outras contas ou com senha.',
        ],
        'own' => [
            'name' => 'Servidor próprio',
            'db' => 'Conecte-se ao servidor por SSH e abra o console do MySQL.
Execute os comandos abaixo com a sua própria senha.',
            'ext' => 'Conecte-se ao servidor por SSH.
Execute o comando abaixo.',
            'cron' => 'Execute crontab -e como o usuário do site e adicione a linha.',
            'speed' => 'Coloque as linhas de PHP abaixo em um arquivo na pasta conf.d do seu PHP (por exemplo, 99-flute.ini) e reinicie o PHP-FPM.
Instale o Redis (apt install redis-server) e libere-o para o site só por socket, não por TCP sem senha: assim o instalador guarda ali o cache do site.
Ative HTTPS e HTTP/2 no nginx ou no Apache. Depois da instalação, o painel de administração mostra linhas prontas para o seu servidor.',
        ],
    ],
];
