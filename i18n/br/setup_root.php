<?php

return [
    'meta' => [
        'title' => 'O site abre a partir da pasta errada',
        'html_lang' => 'pt-BR',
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
        'exists' => ':label já existe e foi mantido como está.',
        'no_dir' => 'Diretório ausente: :dir',
        'not_writable' => 'Sem permissão de escrita: :dir',
        'write_failed' => 'Falha ao gravar :label',
        'created' => ':label criado',
        'runtime_partial' => 'Alguns diretórios falharam: :list',
        'runtime_detail' => 'criados: :created, corrigidos: :fixed',
        'runtime_ok_skip' => 'Todos os diretórios de runtime já existem e são graváveis',
        'runtime_created' => 'criados: :list',
        'runtime_perms' => 'permissões: :list',
        'no_fixes' => 'Nenhuma ação selecionada.',
        'unknown_fix' => 'Correção desconhecida: :id',
        'not_implemented' => 'Não implementado',
        'skip_suffix' => ' (ignorado)',
        'ok_suffix' => ':id: ok',
        'skip_id' => ':id: ignorado',
        'err_id' => ':id: erro',
    ],
    'ui' => [
        'h1' => 'O site abre a partir da pasta errada',
        'lead' => 'O servidor web serve a raiz do projeto. Ele deveria servir a pasta public.',
        'root_label' => 'Raiz do site',
        'now' => 'O servidor agora serve',
        'copy' => 'Copiar',
        'check_root_w' => 'a raiz do projeto é gravável',
        'check_public_w' => 'public/ é gravável',
        'check_htaccess' => '.htaccess redireciona para public/',
        'universal_btn' => 'Executar o site a partir daqui',
        'universal_d' => 'O site inicia imediatamente, sem alterar configurações do servidor. As pastas fechadas continuam fechadas. Definir public como raiz do site depois ainda é a melhor opção. Esta página permanece em ?flute_setup=1.',
        'universal_unsafe' => 'Este servidor entrega os arquivos da pasta storage a qualquer pessoa que os solicite. Se o site rodar a partir daqui, logs e backups poderão ser baixados. Defina a pasta public como raiz do site.',
        'bridge_done' => 'Pronto. Abrindo o site…',
        'bridge_no_app' => 'O app não está instalado: vendor ou public/index.php está ausente. Execute composer install primeiro.',
        'fix_btn' => 'Corrigir automaticamente',
        'fix_d' => 'O Flute cria os arquivos ausentes na pasta do projeto. Arquivos existentes não são sobrescritos.',
        'restart_d' => 'Pare o servidor com Ctrl+C e inicie-o novamente com a pasta public.',
        'check_again' => 'Verificar novamente',
        'tools_title' => 'Criar arquivos auxiliares',
        'tools_sub' => 'Os arquivos vão para a pasta do projeto. Arquivos existentes não são sobrescritos e as configurações do servidor não são alteradas.',
        'tools_none' => 'Nada a criar: os arquivos já existem ou a pasta não é gravável.',
        'apply_selected' => 'Criar selecionados',
        'already' => 'já existe',
        'no_perms' => 'sem permissão de escrita',
        'select_one' => 'Selecione pelo menos um arquivo.',
        'applying' => 'Processando…',
        'reloading' => 'Recarregando…',
        'request_fail' => 'A solicitação falhou. Tente novamente.',
        'done' => 'Concluído.',
        'error' => 'Algo deu errado.',
        'warn_htaccess' => 'O .htaccess na raiz do projeto já aponta para public, mas o servidor o ignora. Ative o mod_rewrite e o AllowOverride All, ou defina public como raiz do site.',
        'warn_ext' => 'Extensões PHP ausentes: :list. Ative-as no painel de hospedagem ou no php.ini.',
        'guide_over' => 'Como alterar a raiz do site',
        'guide_change' => 'Outro servidor',
        'guide_pick' => 'Escolha um servidor',
        'guide_general' => 'Qualquer servidor',
        'g_open' => 'Abra as configurações do site no painel',
        'g_field' => 'Coloque este caminho em :field',
        'g_save' => 'Salve e pressione “Verificar novamente”',
        'g_file' => 'Abra as configurações do servidor',
        'g_code' => 'Defina a pasta public como raiz',
        'g_restart' => 'Reinicie o servidor',
        'g_cli_stop' => 'Pare o servidor com Ctrl+C',
        'g_cli_run' => 'Inicie-o com a pasta public',
    ],
    'fixes' => [
        'root_htaccess' => [
            'label' => '.htaccess na raiz do projeto',
            'desc' => 'Para Apache e LiteSpeed: envia as requisições para public',
        ],
        'root_webconfig' => [
            'label' => 'web.config',
            'desc' => 'Para IIS: envia as requisições para public',
        ],
        'public_htaccess' => [
            'label' => 'public/.htaccess',
            'desc' => 'Regras de endereço dentro de public',
        ],
        'runtime_dirs' => [
            'label' => 'Pastas de trabalho',
            'desc' => 'storage e public/uploads, com permissão de escrita',
        ],
        'nginx_snippet' => [
            'label' => 'Exemplo de configuração do Nginx',
            'desc' => 'O arquivo flute.nginx.conf.example. Ele não é aplicado automaticamente',
        ],
        'caddy_snippet' => [
            'label' => 'Exemplo de Caddyfile',
            'desc' => 'O arquivo flute.Caddyfile.example. Ele não é aplicado automaticamente',
        ],
        'router_php' => [
            'label' => 'router.php',
            'desc' => 'Para php -S quando a pasta public não pode ser definida',
        ],
    ],
    'servers' => [
        'apache' => [
            'label' => 'Apache',
            'desc' => 'O mais comum; suporta .htaccess',
            'restart' => 'Reinicie o Apache pelo painel :stack',
            'restart_linux' => 'sudo systemctl restart apache2   # Debian/Ubuntu
sudo systemctl restart httpd    # RHEL/CentOS',
        ],
        'nginx' => [
            'label' => 'Nginx',
            'desc' => 'nginx.conf ou sites-available',
            'restart' => 'sudo nginx -t && sudo systemctl reload nginx',
            'restart_win' => 'nginx -s reload',
        ],
        'iis' => [
            'label' => 'IIS',
            'desc' => 'Windows Server, IIS Manager',
            'file' => 'IIS Manager → Sites → Basic Settings → Physical path',
            'restart' => 'iisreset',
        ],
        'caddy' => [
            'label' => 'Caddy',
            'desc' => 'Caddyfile',
            'restart' => 'sudo systemctl reload caddy',
        ],
        'litespeed' => [
            'label' => 'LiteSpeed',
            'desc' => 'WebAdmin Console / OpenLiteSpeed',
            'file' => 'WebAdmin → Virtual Hosts → General → Document Root',
            'restart' => 'sudo systemctl restart lsws',
        ],
        'php' => [
            'label' => 'PHP embutido',
            'desc' => 'php -S para desenvolvimento local',
            'file' => 'Comando de inicialização (terminal na raiz do projeto)',
            'restart' => 'Pare o servidor (Ctrl+C) e inicie novamente com -t public',
        ],
        'unknown' => [
            'label' => 'Outro',
            'desc' => 'Desconhecido ou fora da lista',
            'file' => 'Configuração do seu servidor web (virtual host)',
            'code' => 'Defina a raiz do virtual host como:
:path',
            'restart' => 'Reinicie o servidor web após salvar a configuração',
        ],
    ],
    'stack_hints' => [
        'docker' => 'Docker: aponte o servidor web para /public no compose e reconstrua o contêiner.',
        'openserver' => 'Open Server: domínio → pasta raiz → defina …/public (não a raiz do CMS).',
        'laragon' => 'Laragon: Menu → Apache/Nginx → sites → Document Root → …/public',
        'xampp' => 'XAMPP: httpd-vhosts.conf → DocumentRoot para …/public + AllowOverride All',
        'wamp' => 'Wamp: Virtual Hosts → Document Root → …/public',
        'mamp' => 'MAMP: Hosts → Document Root → …/public',
    ],
    'panel_common' => [
        'default_notes' => [
            0 => 'Como no Laravel: o servidor web deve servir apenas a pasta public, não a raiz do projeto.',
            1 => 'No painel, geralmente basta alterar o document root; editar nginx/apache manualmente raramente é necessário.',
            2 => 'Após alterar a raiz, salve o site. O painel recria as configurações do servidor sozinho.',
        ],
        'php_value' => ':php+ (8.3 preferencial, se disponível)',
        'generic_name' => 'Painel de hospedagem',
        'generic_hint' => 'No painel do site, altere o Document Root / diretório raiz para :path',
        'generic_crumbs' => [
            0 => 'Sites',
            1 => 'seu domínio',
            2 => 'Configurações',
        ],
        'generic_root' => 'Document Root (diretório raiz)',
        'generic_php' => 'Versão do PHP',
        'generic_ext' => 'Extensões do PHP',
        'generic_notes' => [
            0 => 'Procure um campo como Document Root, Diretório do site, Diretório de execução, Caminho público.',
            1 => 'O valor deve terminar com /public.',
        ],
    ],
    'panels' => [
        'fastpanel' => [
            'hint' => 'FASTPANEL: sites → site → Configurações → Diretório do site → Subdiretório → public',
            'crumbs' => [
                0 => 'Sites',
                1 => 'seu domínio',
                2 => 'Configurações',
                3 => 'Diretório do site',
            ],
            'root_label' => 'Subdiretório',
            'php_label' => 'PHP → versão do site',
            'ext_label' => 'PHP → extensões',
            'notes' => [
                0 => 'Site → Configurações → aba “Diretório do site”: defina “Subdiretório” como public.',
                1 => 'Site → Configurações → aba “Backend (PHP, proxy reverso etc.)”: o handler PHP-FPM e a versão ≥ :php.',
            ],
        ],
        'plesk' => [
            'hint' => 'Plesk: Sites e Domínios → domínio → Configurações de Hospedagem → Document root → :path',
            'crumbs' => [
                0 => 'Sites e Domínios',
                1 => 'domínio',
                2 => 'Hospedagem e DNS',
                3 => 'Configurações de Hospedagem',
            ],
            'root_label' => 'Document root',
            'php_label' => 'Versão do PHP',
            'ext_label' => 'Configurações / extensões do PHP',
            'notes' => [
                0 => 'Configurações de Hospedagem → Document root: escolha a pasta public (ou digite …/public).',
                1 => 'PHP: “aplicativo FPM servido pelo nginx” (ou Apache+FPM) e versão ≥ :php.',
                2 => 'Não defina open_basedir tão restrito a ponto de bloquear storage/ e vendor/.',
            ],
        ],
        'cpanel' => [
            'hint' => 'cPanel: Domínios → domínio → Document Root → :path',
            'crumbs' => [
                0 => 'Domínios',
                1 => 'seu domínio / subdomínio',
                2 => 'Document Root',
            ],
            'root_label' => 'Document Root',
            'php_label' => 'Selecionar Versão do PHP (MultiPHP / Seletor CloudLinux)',
            'ext_label' => 'Extensões em Selecionar Versão do PHP',
            'notes' => [
                0 => 'Domínios → lápis ao lado de Document Root → defina …/public (não a raiz do CMS em public_html).',
                1 => 'Se o domínio principal não puder alterar a raiz, coloque o CMS acima de public_html e mapeie public_html = public, ou use um subdomínio com Document Root = …/public.',
                2 => 'Selecionar Versão do PHP → Extensões: ative os módulos necessários; evite PHP 7 legado.',
            ],
        ],
        'directadmin' => [
            'hint' => 'DirectAdmin: Configuração de Domínio → Document Root → :path',
            'crumbs' => [
                0 => 'Gerenciador de Conta',
                1 => 'Configuração de Domínio',
                2 => 'domínio',
            ],
            'root_label' => 'Document Root / caminho public_html',
            'php_label' => 'Seletor de Versão do PHP',
            'ext_label' => 'Extensões do PHP (CustomBuild / Configurações do PHP)',
            'notes' => [
                0 => 'Prefira criar um domínio/subdomínio com Document Root já em …/public.',
                1 => 'PHP-FPM + versão ≥ :php em Configurações do PHP.',
            ],
        ],
        'ispmanager' => [
            'hint' => 'ISPmanager: WWW → Domínios WWW → Diretório → :path',
            'crumbs' => [
                0 => 'WWW',
                1 => 'Domínios WWW',
                2 => 'domínio',
                3 => 'Editar',
            ],
            'root_label' => 'Diretório inicial / Diretório',
            'php_label' => 'Versão do PHP / modo (PHP-FPM)',
            'ext_label' => 'Configurações do PHP → módulos',
            'notes' => [
                0 => 'Como nos guias do Laravel para ISPmanager: diretório do site = public, modo PHP = PHP-FPM (Nginx + PHP-FPM).',
                1 => 'Ao criar o domínio, defina …/public como diretório inicial imediatamente.',
                2 => 'Composer/CLI, se necessário, execute a partir da raiz do projeto (um nível acima de public).',
            ],
        ],
        'hestia' => [
            'hint' => 'HestiaCP: Web → Editar → Diretório raiz personalizado → :path',
            'crumbs' => [
                0 => 'Web',
                1 => 'domínio',
                2 => 'Editar',
            ],
            'root_label' => 'Diretório raiz personalizado / Document Root',
            'php_label' => 'Modelo de backend / versão do PHP',
            'ext_label' => 'Módulos do PHP',
            'notes' => [
                0 => 'Editar domínio → ativar Diretório raiz personalizado → Diretório = public (ou caminho completo …/public).',
                1 => 'Backend: PHP-FPM ≥ :php.',
            ],
        ],
        'vesta' => [
            'hint' => 'VestaCP: Web → Editar domínio → Document Root → :path',
            'crumbs' => [
                0 => 'Web',
                1 => 'domínio',
                2 => 'Editar',
            ],
            'root_label' => 'Document Root',
            'php_label' => 'Versão do PHP / modelo',
            'ext_label' => 'Módulos do PHP',
            'notes' => [
                0 => 'Defina o Document Root como …/public e salve. As configurações do servidor são atualizadas automaticamente.',
            ],
        ],
        'aapanel' => [
            'hint' => 'aaPanel: Site → Configurações → Diretório de execução / diretório do site → public',
            'crumbs' => [
                0 => 'Site',
                1 => 'Configurações',
                2 => 'Diretório do site',
            ],
            'root_label' => 'Diretório do site + Diretório de execução',
            'php_label' => 'Versão do PHP',
            'ext_label' => 'Loja de aplicativos / extensões do PHP',
            'notes' => [
                0 => 'Diretório do site = raiz do CMS; Diretório de execução = /public (padrão típico do Laravel no aaPanel).',
                1 => 'Ou defina o Diretório do site diretamente como …/public.',
                2 => 'Loja de software → PHP → Instalar extensões: intl, fileinfo, pdo, zip, gmp, bcmath…',
            ],
        ],
        'cyberpanel' => [
            'hint' => 'CyberPanel: Sites → Gerenciar → Alterar raiz → :path',
            'crumbs' => [
                0 => 'Sites',
                1 => 'Listar sites',
                2 => 'Gerenciar',
                3 => 'Rewrite / Caminho',
            ],
            'root_label' => 'Document Root',
            'php_label' => 'Versão do PHP (Selecionar PHP)',
            'ext_label' => 'Extensões do PHP (LiteSpeed / lsphp)',
            'notes' => [
                0 => 'Gerenciar → Alterar Document Root para …/public.',
                1 => 'Selecionar PHP → lsphp ≥ :php.',
            ],
        ],
        'cloudpanel' => [
            'hint' => 'CloudPanel: Sites → Diretório raiz → :path',
            'crumbs' => [
                0 => 'Sites',
                1 => 'site',
                2 => 'Configurações',
            ],
            'root_label' => 'Diretório raiz',
            'php_label' => 'Versão do PHP',
            'ext_label' => 'Extensões do PHP',
            'notes' => [
                0 => 'Diretório raiz = …/public (o CloudPanel cria o vhost).',
                1 => 'Versão do PHP ≥ :php com as extensões necessárias nas configurações do site.',
            ],
        ],
        'ispconfig' => [
            'hint' => 'ISPConfig: Sites → Site → Diretório raiz → :path',
            'crumbs' => [
                0 => 'Sites',
                1 => 'Site',
                2 => 'Opções / Básico',
            ],
            'root_label' => 'Raiz do documento',
            'php_label' => 'Versão do PHP / PHP-FPM',
            'ext_label' => 'Configurações do PHP',
            'notes' => [
                0 => 'Raiz do documento → …/public, PHP-FPM ativado. Nenhuma configuração para editar.',
            ],
        ],
        'cwp' => [
            'hint' => 'CWP: Domínios → Raiz do documento → :path',
            'crumbs' => [
                0 => 'Domínios',
                1 => 'Listar domínios',
                2 => 'Editar',
            ],
            'root_label' => 'Raiz do documento',
            'php_label' => 'Seletor de PHP',
            'ext_label' => 'Módulos do PHP',
            'notes' => [
                0 => 'Raiz do documento → …/public, Seletor de PHP ≥ :php.',
            ],
        ],
        'webmin' => [
            'hint' => 'Virtualmin: Configurar site → Raiz do documento → :path',
            'crumbs' => [
                0 => 'Virtualmin',
                1 => 'Serviços',
                2 => 'Configurar site',
            ],
            'root_label' => 'Raiz do documento',
            'php_label' => 'Versão do PHP / Modo de execução',
            'ext_label' => 'Configuração do PHP',
            'notes' => [
                0 => 'Configurar site → Raiz do documento = …/public; modo PHP-FPM.',
            ],
        ],
        'runcloud' => [
            'hint' => 'RunCloud: Aplicativo web → Caminho público → public',
            'crumbs' => [
                0 => 'Aplicativos web',
                1 => 'app',
                2 => 'Configurações',
            ],
            'root_label' => 'Caminho público',
            'php_label' => 'Versão do PHP',
            'ext_label' => 'Extensões do PHP',
            'notes' => [
                0 => 'Como no Laravel no RunCloud: raiz do app = raiz do CMS, Caminho público = public.',
                1 => 'Não deixe a Raiz do documento na raiz do repositório sem o Caminho público.',
            ],
        ],
        'serverpilot' => [
            'hint' => 'ServerPilot: Apps → pasta pública → public',
            'crumbs' => [
                0 => 'Apps',
                1 => 'app',
                2 => 'Configurações',
            ],
            'root_label' => 'Raiz do app / pasta pública',
            'php_label' => 'Versão do PHP',
            'ext_label' => 'Extensões do PHP',
            'notes' => [
                0 => 'Pasta pública = public (padrão para apps no estilo Laravel).',
            ],
        ],
        'froxlor' => [
            'hint' => 'Froxlor: Domínios → Raiz do documento → :path',
            'crumbs' => [
                0 => 'Domínios',
                1 => 'domínio',
                2 => 'Configurações',
            ],
            'root_label' => 'Raiz do documento',
            'php_label' => 'Configuração do PHP',
            'ext_label' => 'Extensões do PHP',
            'notes' => [
                0 => 'Raiz do documento = …/public.',
            ],
        ],
        'brainycp' => [
            'hint' => 'BrainyCP: WWW → Raiz do documento → :path',
            'crumbs' => [
                0 => 'WWW',
                1 => 'domínio',
                2 => 'Configurações',
            ],
            'root_label' => 'Raiz do documento',
            'php_label' => 'Versão do PHP',
            'ext_label' => 'Módulos do PHP',
            'notes' => [
                0 => 'Raiz do documento = …/public, PHP ≥ :php.',
            ],
        ],
    ],
    'docs' => [
        'nav_help' => 'Ajuda',
        'nav_check' => 'Verificação do servidor',
        'nav_diag' => 'Diagnósticos',
        'nav_docs' => 'Documentação',
        'nav_community' => 'Comunidade',
        'nav_support' => 'Falar com o suporte',
        'help_title' => 'Precisa de ajuda?',
        'help_text' => 'Se este guia não ajudou, entre em contato com o suporte.',
        'help_btn' => 'Falar com o suporte',
        'crumb_docs' => 'Documentação',
        'crumb_root' => 'Document Root',
        'tag_shared' => 'Hospedagem compartilhada',
        'tag_vhost' => 'Servidor virtual',
        'tag_windows' => 'Windows Server',
        'tag_local' => 'Desenvolvimento local',
        'tag_container' => 'Contêiner',
        'qa_title' => 'Ações rápidas',
        'qa_fix' => 'Correção automática',
        'qa_fix_d' => 'O Flute tentará criar arquivos auxiliares no projeto',
        'qa_guide' => 'Guia passo a passo',
        'qa_guide_d' => 'Passos detalhados com capturas de tela',
        'qa_copy' => 'Copiar mensagem',
        'qa_copy_d' => 'Para o suporte da hospedagem / equipe técnica',
        'pick_title' => 'Escolha o tipo de servidor',
        'pick_sub' => 'O guia vai corresponder ao painel ou à stack que você usa.',
        'pick_hint' => 'Não sabe o que escolher?',
        'pick_auto' => 'Detectar automaticamente',
        'checklist_title' => 'Checklist do Document Root',
        'checklist_sub' => 'Conclua os passos na ordem. Cerca de 2–3 minutos.',
        'checklist_note' => 'Depois de salvar as alterações, pode levar alguns segundos para o servidor aplicá-las.',
        'status_done' => 'Concluído',
        'status_fail' => 'Requer atenção',
        'status_progress' => 'Em andamento',
        'status_wait' => 'Aguardando',
        'back_hub' => 'Todos os servidores',
        'step_n' => 'Passo :n de :total',
        'finish' => 'Finalizar e verificar o site',
        'tip_path' => 'O caminho deve terminar com public:',
        'php_hint' => '8.2+',
        'shot_login_title' => 'Entre no :panel',
        'shot_root_title' => 'Defina o Document Root como public',
        'shot_save_title' => 'Salvar alterações',
        'shot_save_d' => 'Clique em Salvar e aguarde alguns segundos.',
        'shot_check_title' => 'Abra seu site',
        'shot_check_d' => 'Esta página de configuração deve desaparecer se o Document Root estiver correto.',
        'check' => [
            1 => [
                't' => 'Detectar servidor',
                'd' => 'Tipo de servidor detectado',
            ],
            2 => [
                't' => 'Obter caminho',
                'd' => 'o caminho public está pronto para copiar',
            ],
            3 => [
                't' => 'Abrir painel de hospedagem',
                'd' => 'Faça login e abra as configurações do site',
            ],
            4 => [
                't' => 'Alterar Document Root',
                'd' => 'Aponte para a pasta public',
            ],
            5 => [
                't' => 'Salvar alterações',
                'd' => 'Clique em Salvar no painel',
            ],
            6 => [
                't' => 'Verificar site',
                'd' => 'Recarregue e confirme que o site funciona',
            ],
        ],
        'steps' => [
            'generic' => [
                1 => [
                    't' => 'Faça login no painel',
                    'd' => 'Abra o painel de controle da sua hospedagem no navegador.',
                ],
                2 => [
                    't' => 'Abra Domínios / Sites',
                    'd' => 'Encontre a seção que lista seus sites ou domínios.',
                ],
                3 => [
                    't' => 'Abra o domínio',
                    'd' => 'Selecione o domínio e clique em Gerenciar / Editar / Configurações.',
                ],
                4 => [
                    't' => 'Alterar Document Root',
                    'd' => 'Defina a pasta raiz como :path',
                ],
                5 => [
                    't' => 'Salvar alterações',
                    'd' => 'Clique em Salvar e aguarde alguns segundos.',
                ],
                6 => [
                    't' => 'Verifique o site',
                    'd' => 'Volte aqui e clique em “Verificar novamente”. Esta página deve desaparecer.',
                ],
            ],
            'cpanel' => [
                1 => [
                    't' => 'Faça login no cPanel',
                    'd' => 'Abra o painel do cPanel no seu host.',
                ],
                2 => [
                    't' => 'Acesse Domínios',
                    'd' => 'Encontre Domínios (ou Domínios Adicionais / Subdomínios).',
                ],
                3 => [
                    't' => 'Abra o domínio',
                    'd' => 'Na lista, clique em Gerenciar ao lado do seu domínio.',
                ],
                4 => [
                    't' => 'Altere a Raiz do Documento',
                    'd' => 'Defina a Raiz do Documento como :path (deve terminar com public).',
                ],
                5 => [
                    't' => 'Salvar',
                    'd' => 'Salve as configurações do domínio.',
                ],
                6 => [
                    't' => 'Verificar',
                    'd' => 'Recarregue o site. Esta página de erro deve desaparecer.',
                ],
            ],
            'ispmanager' => [
                1 => [
                    't' => 'Faça login no ISPmanager',
                    'd' => 'Abra o ISPmanager no navegador.',
                ],
                2 => [
                    't' => 'WWW → Domínios WWW',
                    'd' => 'Abra a lista de sites.',
                ],
                3 => [
                    't' => 'Edite o domínio',
                    'd' => 'Selecione o domínio e abra as configurações.',
                ],
                4 => [
                    't' => 'Diretório inicial',
                    'd' => 'Defina o diretório do site como :path',
                ],
                5 => [
                    't' => 'Salvar',
                    'd' => 'Salve e aplique as alterações.',
                ],
                6 => [
                    't' => 'Verificar',
                    'd' => 'Recarregue o site e confirme que funciona.',
                ],
            ],
            'plesk' => [
                1 => [
                    't' => 'Faça login no Plesk',
                    'd' => 'Abra o painel do Plesk.',
                ],
                2 => [
                    't' => 'Sites e Domínios',
                    'd' => 'Abra a lista de domínios.',
                ],
                3 => [
                    't' => 'Configurações de Hospedagem',
                    'd' => 'Abra as Configurações de Hospedagem do domínio.',
                ],
                4 => [
                    't' => 'Raiz do documento',
                    'd' => 'Defina a Raiz do documento como :path',
                ],
                5 => [
                    't' => 'Aplicar / OK',
                    'd' => 'Salve as configurações de hospedagem.',
                ],
                6 => [
                    't' => 'Verificar',
                    'd' => 'Recarregue o site.',
                ],
            ],
            'fastpanel' => [
                1 => [
                    't' => 'Faça login no FASTPANEL',
                    'd' => 'Abra o FASTPANEL no navegador.',
                ],
                2 => [
                    't' => 'Sites',
                    'd' => 'Abra a lista de sites.',
                ],
                3 => [
                    't' => 'Configurações do site',
                    'd' => 'Abra Configurações → Básico do site.',
                ],
                4 => [
                    't' => 'Raiz do documento',
                    'd' => 'Defina “Raiz do documento / Корневая директория” como :path',
                ],
                5 => [
                    't' => 'Salvar',
                    'd' => 'Salve as configurações do site.',
                ],
                6 => [
                    't' => 'Verificar',
                    'd' => 'Recarregue o site.',
                ],
            ],
            'directadmin' => [
                1 => [
                    't' => 'Faça login no DirectAdmin',
                    'd' => 'Abra o DirectAdmin.',
                ],
                2 => [
                    't' => 'Configuração do Domínio',
                    'd' => 'Abra Gerenciador de Contas → Configuração do Domínio.',
                ],
                3 => [
                    't' => 'Selecione o domínio',
                    'd' => 'Abra o domínio que deseja corrigir.',
                ],
                4 => [
                    't' => 'Raiz do Documento',
                    'd' => 'Aponte a Raiz do Documento para :path',
                ],
                5 => [
                    't' => 'Salvar',
                    'd' => 'Salve as configurações de domínio.',
                ],
                6 => [
                    't' => 'Verificar',
                    'd' => 'Recarregue o site.',
                ],
            ],
            'apache' => [
                1 => [
                    't' => 'Abrir configuração do Apache',
                    'd' => 'Edite o virtual host (httpd.conf / sites-available).',
                ],
                2 => [
                    't' => 'Localizar DocumentRoot',
                    'd' => 'Localize o DocumentRoot e o Directory deste site.',
                ],
                3 => [
                    't' => 'Definir caminho para public',
                    'd' => 'O DocumentRoot deve ser :path',
                ],
                4 => [
                    't' => 'AllowOverride',
                    'd' => 'Defina AllowOverride All para esse Directory se você usa .htaccess.',
                ],
                5 => [
                    't' => 'Reiniciar o Apache',
                    'd' => 'Reinicie ou recarregue o Apache.',
                ],
                6 => [
                    't' => 'Verificar',
                    'd' => 'Recarregue o site no navegador.',
                ],
            ],
            'nginx' => [
                1 => [
                    't' => 'Abrir configuração do nginx',
                    'd' => 'Edite o server block deste site.',
                ],
                2 => [
                    't' => 'Localizar root',
                    'd' => 'Localize a diretiva root.',
                ],
                3 => [
                    't' => 'Definir root para public',
                    'd' => 'O root deve ser :path',
                ],
                4 => [
                    't' => 'Localização do PHP',
                    'd' => 'Mantenha o fastcgi SCRIPT_FILENAME apontando para o index.php em public.',
                ],
                5 => [
                    't' => 'Recarregar o nginx',
                    'd' => 'nginx -t && systemctl reload nginx',
                ],
                6 => [
                    't' => 'Verificar',
                    'd' => 'Recarregue o site.',
                ],
            ],
            'iis' => [
                1 => [
                    't' => 'Abrir o Gerenciador do IIS',
                    'd' => 'Abra o Gerenciador do Internet Information Services.',
                ],
                2 => [
                    't' => 'Selecione o site',
                    'd' => 'Escolha seu site em Sites.',
                ],
                3 => [
                    't' => 'Configurações básicas',
                    'd' => 'Abra Configurações básicas → Caminho físico.',
                ],
                4 => [
                    't' => 'Definir caminho físico',
                    'd' => 'Aponte para :path',
                ],
                5 => [
                    't' => 'Aplicar',
                    'd' => 'Salve e execute iisreset se necessário.',
                ],
                6 => [
                    't' => 'Verificar',
                    'd' => 'Recarregue o site.',
                ],
            ],
            'laragon' => [
                1 => [
                    't' => 'Abrir o Laragon',
                    'd' => 'Abra o aplicativo Laragon na bandeja do sistema.',
                ],
                2 => [
                    't' => 'Sites / Menu',
                    'd' => 'Abra Apache/Nginx → sites ou o menu do projeto.',
                ],
                3 => [
                    't' => 'Document Root',
                    'd' => 'Defina o Document Root para a pasta public.',
                ],
                4 => [
                    't' => 'Caminho',
                    'd' => 'Use :path',
                ],
                5 => [
                    't' => 'Recarregar serviços',
                    'd' => 'Recarregue o Apache/Nginx pelo Laragon.',
                ],
                6 => [
                    't' => 'Verificar',
                    'd' => 'Abra a URL do site novamente.',
                ],
            ],
            'openserver' => [
                1 => [
                    't' => 'Abrir o OpenServer',
                    'd' => 'Abra o painel de controle do Open Server.',
                ],
                2 => [
                    't' => 'Domínios',
                    'd' => 'Abra as configurações de domínio deste projeto.',
                ],
                3 => [
                    't' => 'Pasta raiz',
                    'd' => 'Defina a pasta raiz do site.',
                ],
                4 => [
                    't' => 'Use public',
                    'd' => 'A raiz deve ser :path',
                ],
                5 => [
                    't' => 'Salvar e reiniciar',
                    'd' => 'Salve e reinicie os módulos do servidor.',
                ],
                6 => [
                    't' => 'Verificar',
                    'd' => 'Recarregue o site.',
                ],
            ],
            'xampp' => [
                1 => [
                    't' => 'Abrir configuração do XAMPP',
                    'd' => 'Edite o httpd-vhosts.conf (ou use uma interface de vhost).',
                ],
                2 => [
                    't' => 'Encontre o vhost',
                    'd' => 'Encontre o VirtualHost deste site.',
                ],
                3 => [
                    't' => 'DocumentRoot',
                    'd' => 'Defina DocumentRoot como :path',
                ],
                4 => [
                    't' => 'AllowOverride',
                    'd' => 'AllowOverride All dentro de Directory.',
                ],
                5 => [
                    't' => 'Reinicie o Apache',
                    'd' => 'Reinicie o Apache pelo painel de controle do XAMPP.',
                ],
                6 => [
                    't' => 'Verificar',
                    'd' => 'Recarregue o site.',
                ],
            ],
            'docker' => [
                1 => [
                    't' => 'Abra a configuração do compose / imagem',
                    'd' => 'Encontre onde a raiz de documentos do servidor web está definida.',
                ],
                2 => [
                    't' => 'Aponte para public',
                    'd' => 'Monte ou defina a raiz como o diretório public.',
                ],
                3 => [
                    't' => 'Caminho',
                    'd' => 'Dentro do contêiner, geralmente é /var/www/html/public ou :path',
                ],
                4 => [
                    't' => 'Reconstrua / recrie',
                    'd' => 'Recrie o contêiner para que a alteração seja aplicada.',
                ],
                5 => [
                    't' => 'Verifique os logs',
                    'd' => 'Garanta que o nginx/apache inicie sem erros.',
                ],
                6 => [
                    't' => 'Verificar',
                    'd' => 'Abra a URL do site.',
                ],
            ],
            'php' => [
                1 => [
                    't' => 'Abra um terminal',
                    'd' => 'Acesse a pasta do projeto (onde está este index.php).',
                ],
                2 => [
                    't' => 'Execute com -t public',
                    'd' => 'php -S 127.0.0.1:8080 -t public',
                ],
                3 => [
                    't' => 'Não sirva a raiz do projeto',
                    'd' => 'Sem -t public você verá esta página de erro.',
                ],
                4 => [
                    't' => 'Roteador opcional',
                    'd' => 'Se necessário: php -S 127.0.0.1:8080 router.php',
                ],
                5 => [
                    't' => 'Abra a URL',
                    'd' => 'Acesse http://127.0.0.1:8080',
                ],
                6 => [
                    't' => 'Verificar',
                    'd' => 'Esta página de configuração não deve aparecer.',
                ],
            ],
        ],
    ],
];
