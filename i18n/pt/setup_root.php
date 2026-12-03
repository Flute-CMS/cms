<?php

return [
    'meta' => [
        'title' => 'O site abre a partir da pasta errada',
        'html_lang' => 'pt',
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
        'no_dir' => 'Diretório em falta: :dir',
        'not_writable' => 'Sem permissão de escrita: :dir',
        'write_failed' => 'Falha ao escrever :label',
        'created' => ':label criado',
        'runtime_partial' => 'Alguns diretórios falharam: :list',
        'runtime_detail' => 'criados: :created, corrigidos: :fixed',
        'runtime_ok_skip' => 'Todos os diretórios de execução já existem e têm permissão de escrita',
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
        'lead' => 'O servidor web serve a raiz do projeto. Deveria servir a pasta public.',
        'root_label' => 'Raiz do site',
        'now' => 'O servidor agora serve',
        'copy' => 'Copiar',
        'check_root_w' => 'a raiz do projeto tem permissão de escrita',
        'check_public_w' => 'public/ tem permissão de escrita',
        'check_htaccess' => '.htaccess encaminha para public/',
        'universal_btn' => 'Executar o site a partir daqui',
        'universal_d' => 'O site arranca de imediato, sem alterar definições do servidor. As pastas fechadas continuam fechadas. Definir public como raiz do site mais tarde continua a ser a melhor opção. Esta página permanece em ?flute_setup=1.',
        'universal_unsafe' => 'Este servidor entrega os ficheiros da pasta storage a qualquer pessoa que os peça. Se o site correr a partir daqui, os registos e as cópias de segurança podem ser descarregados. Define a pasta public como raiz do site.',
        'bridge_done' => 'Concluído. A abrir o site…',
        'bridge_no_app' => 'A aplicação não está instalada: falta vendor ou public/index.php. Executa primeiro composer install.',
        'fix_btn' => 'Corrigir automaticamente',
        'fix_d' => 'O Flute cria os ficheiros em falta na pasta do projeto. Os ficheiros existentes não são substituídos.',
        'restart_d' => 'Para o servidor com Ctrl+C e inicia-o novamente com a pasta public.',
        'check_again' => 'Verificar novamente',
        'tools_title' => 'Criar ficheiros auxiliares',
        'tools_sub' => 'Os ficheiros são colocados na pasta do projeto. Os ficheiros existentes não são substituídos e as definições do servidor não são alteradas.',
        'tools_none' => 'Nada a criar: os ficheiros já existem ou a pasta não tem permissão de escrita.',
        'apply_selected' => 'Criar selecionados',
        'already' => 'já existe',
        'no_perms' => 'sem permissão de escrita',
        'select_one' => 'Seleciona pelo menos um ficheiro.',
        'applying' => 'A processar…',
        'reloading' => 'A recarregar…',
        'request_fail' => 'O pedido falhou. Tenta novamente.',
        'done' => 'Concluído.',
        'error' => 'Algo correu mal.',
        'warn_htaccess' => 'O .htaccess na raiz do projeto já aponta para public, mas o servidor ignora-o. Ativa o mod_rewrite e o AllowOverride All, ou define public como raiz do site.',
        'warn_ext' => 'Faltam extensões PHP: :list. Ativa-as no painel de alojamento ou no php.ini.',
        'guide_over' => 'Como alterar a raiz do site',
        'guide_change' => 'Outro servidor',
        'guide_pick' => 'Escolhe um servidor',
        'guide_general' => 'Qualquer servidor',
        'g_open' => 'Abre as definições do site no painel',
        'g_field' => 'Coloca este caminho em :field',
        'g_save' => 'Guarda e prime “Verificar novamente”',
        'g_file' => 'Abre as definições do servidor',
        'g_code' => 'Define a pasta public como raiz',
        'g_restart' => 'Reinicia o servidor',
        'g_cli_stop' => 'Para o servidor com Ctrl+C',
        'g_cli_run' => 'Inicia-o com a pasta public',
    ],
    'fixes' => [
        'root_htaccess' => [
            'label' => '.htaccess na raiz do projeto',
            'desc' => 'Para Apache e LiteSpeed: envia os pedidos para public',
        ],
        'root_webconfig' => [
            'label' => 'web.config',
            'desc' => 'Para IIS: envia os pedidos para public',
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
            'label' => 'Exemplo de configuração Nginx',
            'desc' => 'O ficheiro flute.nginx.conf.example. Não é aplicado automaticamente',
        ],
        'caddy_snippet' => [
            'label' => 'Exemplo de Caddyfile',
            'desc' => 'O ficheiro flute.Caddyfile.example. Não é aplicado automaticamente',
        ],
        'router_php' => [
            'label' => 'router.php',
            'desc' => 'Para php -S quando não é possível definir a pasta public',
        ],
    ],
    'servers' => [
        'apache' => [
            'label' => 'Apache',
            'desc' => 'O mais comum; suporta .htaccess',
            'restart' => 'Reinicia o Apache a partir do painel :stack',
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
            'desc' => 'Windows Server, Gestor do IIS',
            'file' => 'Gestor do IIS → Sites → Definições Básicas → Caminho físico',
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
            'file' => 'WebAdmin → Virtual Hosts → General → Document Root',
            'restart' => 'sudo systemctl restart lsws',
        ],
        'php' => [
            'label' => 'PHP integrado',
            'desc' => 'php -S para desenvolvimento local',
            'file' => 'Comando de arranque (terminal na raiz do projeto)',
            'restart' => 'Para o servidor (Ctrl+C) e inicia novamente com -t public',
        ],
        'unknown' => [
            'label' => 'Outro',
            'desc' => 'Desconhecido ou não está na lista',
            'file' => 'Configuração do teu servidor web (virtual host)',
            'code' => 'Define a raiz do virtual host como:
:path',
            'restart' => 'Reinicia o servidor web depois de guardar a configuração',
        ],
    ],
    'stack_hints' => [
        'docker' => 'Docker: aponte o servidor web para /public no compose e reconstrua o contentor.',
        'openserver' => 'Open Server: domínio → pasta raiz → defina …/public (não a raiz do CMS).',
        'laragon' => 'Laragon: Menu → Apache/Nginx → sites → Document Root → …/public',
        'xampp' => 'XAMPP: httpd-vhosts.conf → DocumentRoot para …/public + AllowOverride All',
        'wamp' => 'Wamp: Virtual Hosts → Document Root → …/public',
        'mamp' => 'MAMP: Hosts → Document Root → …/public',
    ],
    'panel_common' => [
        'default_notes' => [
            0 => 'Como no Laravel: o servidor web deve servir apenas a pasta public, não a raiz do projeto.',
            1 => 'No painel, normalmente basta alterar o document root; raramente é preciso editar o nginx/apache à mão.',
            2 => 'Depois de alterar a raiz, guarde o site. O painel recria as definições do servidor sozinho.',
        ],
        'php_value' => ':php+ (8.3 preferencial, se disponível)',
        'generic_name' => 'Painel de alojamento',
        'generic_hint' => 'No painel do site, altere o Document Root / diretório raiz para :path',
        'generic_crumbs' => [
            0 => 'Sites',
            1 => 'o seu domínio',
            2 => 'Definições',
        ],
        'generic_root' => 'Document Root (diretório raiz)',
        'generic_php' => 'Versão de PHP',
        'generic_ext' => 'Extensões PHP',
        'generic_notes' => [
            0 => 'Procure um campo como Document Root, Website directory, Running directory, Public path.',
            1 => 'O valor deve terminar em /public.',
        ],
    ],
    'panels' => [
        'fastpanel' => [
            'hint' => 'FASTPANEL: sites → site → Settings → Site directory → Subdirectory → public',
            'crumbs' => [
                0 => 'Sites',
                1 => 'o seu domínio',
                2 => 'Definições',
                3 => 'Site directory',
            ],
            'root_label' => 'Subdirectory',
            'php_label' => 'PHP → versão para o site',
            'ext_label' => 'PHP → extensões',
            'notes' => [
                0 => 'Site → Settings → separador “Site directory”: defina “Subdirectory” como public.',
                1 => 'Site → Settings → separador “Backend (PHP, Reverse proxy, etc.)”: o handler PHP-FPM e a versão ≥ :php.',
            ],
        ],
        'plesk' => [
            'hint' => 'Plesk: Websites & Domains → domínio → Hosting Settings → Document root → :path',
            'crumbs' => [
                0 => 'Websites & Domains',
                1 => 'domínio',
                2 => 'Hosting & DNS',
                3 => 'Hosting Settings',
            ],
            'root_label' => 'Document root',
            'php_label' => 'Versão de PHP',
            'ext_label' => 'Definições / extensões PHP',
            'notes' => [
                0 => 'Hosting Settings → Document root: escolha a pasta public (ou escreva …/public).',
                1 => 'PHP: “FPM application served by nginx” (ou Apache+FPM) e versão ≥ :php.',
                2 => 'Não defina open_basedir de forma tão restrita que exclua storage/ e vendor/.',
            ],
        ],
        'cpanel' => [
            'hint' => 'cPanel: Domains → domínio → Document Root → :path',
            'crumbs' => [
                0 => 'Domains',
                1 => 'o seu domínio / subdomínio',
                2 => 'Document Root',
            ],
            'root_label' => 'Document Root',
            'php_label' => 'Select PHP Version (MultiPHP / CloudLinux Selector)',
            'ext_label' => 'Extensões em Select PHP Version',
            'notes' => [
                0 => 'Domains → lápis junto a Document Root → defina …/public (não a raiz do CMS em public_html).',
                1 => 'Se o domínio principal não puder alterar a raiz, coloque o CMS acima de public_html e mapeie public_html = public, ou use um subdomínio com Document Root = …/public.',
                2 => 'Select PHP Version → Extensions: ative os módulos necessários; evite PHP 7 antigo.',
            ],
        ],
        'directadmin' => [
            'hint' => 'DirectAdmin: Domain Setup → Document Root → :path',
            'crumbs' => [
                0 => 'Account Manager',
                1 => 'Domain Setup',
                2 => 'domínio',
            ],
            'root_label' => 'Document Root / caminho public_html',
            'php_label' => 'PHP Version Selector',
            'ext_label' => 'Extensões PHP (CustomBuild / PHP Settings)',
            'notes' => [
                0 => 'Prefira criar um domínio/subdomínio com o Document Root já em …/public.',
                1 => 'PHP-FPM + versão ≥ :php em PHP Settings.',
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
            'ext_label' => 'Definições do PHP → módulos',
            'notes' => [
                0 => 'Como nos guias do Laravel para o ISPmanager: diretório do site = public, modo PHP = PHP-FPM (Nginx + PHP-FPM).',
                1 => 'Ao criar o domínio, defina logo …/public como diretório inicial.',
                2 => 'Composer/CLI, se necessário, execute a partir da raiz do projeto (um nível acima de public).',
            ],
        ],
        'hestia' => [
            'hint' => 'HestiaCP: Web → Editar → Raiz de documentos personalizada → :path',
            'crumbs' => [
                0 => 'Web',
                1 => 'domínio',
                2 => 'Editar',
            ],
            'root_label' => 'Raiz de documentos personalizada / Document Root',
            'php_label' => 'Modelo de backend / versão do PHP',
            'ext_label' => 'Módulos do PHP',
            'notes' => [
                0 => 'Editar domínio → ativar Raiz de documentos personalizada → Diretório = public (ou caminho completo …/public).',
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
                0 => 'Defina o Document Root como …/public e guarde. As definições do servidor atualizam-se sozinhas.',
            ],
        ],
        'aapanel' => [
            'hint' => 'aaPanel: Website → Definições → Diretório de execução / diretório do site → public',
            'crumbs' => [
                0 => 'Website',
                1 => 'Definições',
                2 => 'Diretório do site',
            ],
            'root_label' => 'Diretório do website + Diretório de execução',
            'php_label' => 'Versão do PHP',
            'ext_label' => 'App Store / Extensões do PHP',
            'notes' => [
                0 => 'Diretório do website = raiz do CMS; Diretório de execução = /public (padrão típico do Laravel no aaPanel).',
                1 => 'Ou defina o Diretório do website diretamente como …/public.',
                2 => 'Software Store → PHP → Instalar extensões: intl, fileinfo, pdo, zip, gmp, bcmath…',
            ],
        ],
        'cyberpanel' => [
            'hint' => 'CyberPanel: Websites → Gerir → Alterar raiz → :path',
            'crumbs' => [
                0 => 'Websites',
                1 => 'Lista de websites',
                2 => 'Gerir',
                3 => 'Rewrite / Caminho',
            ],
            'root_label' => 'Document Root',
            'php_label' => 'Versão do PHP (Selecionar PHP)',
            'ext_label' => 'Extensões do PHP (LiteSpeed / lsphp)',
            'notes' => [
                0 => 'Gerir → Alterar Document Root para …/public.',
                1 => 'Selecionar PHP → lsphp ≥ :php.',
            ],
        ],
        'cloudpanel' => [
            'hint' => 'CloudPanel: Sites → Diretório raiz → :path',
            'crumbs' => [
                0 => 'Sites',
                1 => 'site',
                2 => 'Definições',
            ],
            'root_label' => 'Diretório raiz',
            'php_label' => 'Versão do PHP',
            'ext_label' => 'Extensões do PHP',
            'notes' => [
                0 => 'Diretório raiz = …/public (o CloudPanel cria o vhost).',
                1 => 'Versão do PHP ≥ :php com as extensões necessárias nas definições do site.',
            ],
        ],
        'ispconfig' => [
            'hint' => 'ISPConfig: Sites → Website → Raiz de documentos → :path',
            'crumbs' => [
                0 => 'Sites',
                1 => 'Website',
                2 => 'Opções / Básico',
            ],
            'root_label' => 'Raiz do documento',
            'php_label' => 'Versão do PHP / PHP-FPM',
            'ext_label' => 'Definições do PHP',
            'notes' => [
                0 => 'Raiz do documento → …/public, PHP-FPM ativo. Sem configurações para editar.',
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
            'ext_label' => 'Módulos PHP',
            'notes' => [
                0 => 'Raiz do documento → …/public, Seletor de PHP ≥ :php.',
            ],
        ],
        'webmin' => [
            'hint' => 'Virtualmin: Configurar website → Raiz do documento → :path',
            'crumbs' => [
                0 => 'Virtualmin',
                1 => 'Serviços',
                2 => 'Configurar website',
            ],
            'root_label' => 'Raiz do documento',
            'php_label' => 'Versão do PHP / Modo de execução',
            'ext_label' => 'Configuração do PHP',
            'notes' => [
                0 => 'Configurar website → Raiz do documento = …/public; modo PHP-FPM.',
            ],
        ],
        'runcloud' => [
            'hint' => 'RunCloud: Aplicação web → Caminho público → public',
            'crumbs' => [
                0 => 'Aplicações web',
                1 => 'app',
                2 => 'Definições',
            ],
            'root_label' => 'Caminho público',
            'php_label' => 'Versão do PHP',
            'ext_label' => 'Extensões PHP',
            'notes' => [
                0 => 'Como o Laravel no RunCloud: raiz da app = raiz do CMS, Caminho público = public.',
                1 => 'Não deixes a Raiz do documento na raiz do repositório sem Caminho público.',
            ],
        ],
        'serverpilot' => [
            'hint' => 'ServerPilot: Apps → pasta pública → public',
            'crumbs' => [
                0 => 'Apps',
                1 => 'app',
                2 => 'Definições',
            ],
            'root_label' => 'Raiz da app / pasta pública',
            'php_label' => 'Versão do PHP',
            'ext_label' => 'Extensões PHP',
            'notes' => [
                0 => 'Pasta pública = public (padrão para apps ao estilo Laravel).',
            ],
        ],
        'froxlor' => [
            'hint' => 'Froxlor: Domínios → Raiz do documento → :path',
            'crumbs' => [
                0 => 'Domínios',
                1 => 'domínio',
                2 => 'Definições',
            ],
            'root_label' => 'Raiz do documento',
            'php_label' => 'Configuração do PHP',
            'ext_label' => 'Extensões PHP',
            'notes' => [
                0 => 'Raiz do documento = …/public.',
            ],
        ],
        'brainycp' => [
            'hint' => 'BrainyCP: WWW → Raiz do documento → :path',
            'crumbs' => [
                0 => 'WWW',
                1 => 'domínio',
                2 => 'Definições',
            ],
            'root_label' => 'Raiz do documento',
            'php_label' => 'Versão do PHP',
            'ext_label' => 'Módulos PHP',
            'notes' => [
                0 => 'Raiz do documento = …/public, PHP ≥ :php.',
            ],
        ],
    ],
    'docs' => [
        'nav_help' => 'Ajuda',
        'nav_check' => 'Verificação do servidor',
        'nav_diag' => 'Diagnóstico',
        'nav_docs' => 'Documentação',
        'nav_community' => 'Comunidade',
        'nav_support' => 'Contactar o suporte',
        'help_title' => 'Precisa de ajuda?',
        'help_text' => 'Se este guia não ajudou, contacte o suporte.',
        'help_btn' => 'Contactar o suporte',
        'crumb_docs' => 'Documentação',
        'crumb_root' => 'Document Root',
        'tag_shared' => 'Alojamento partilhado',
        'tag_vhost' => 'Virtual host',
        'tag_windows' => 'Windows Server',
        'tag_local' => 'Desenvolvimento local',
        'tag_container' => 'Contentor',
        'qa_title' => 'Ações rápidas',
        'qa_fix' => 'Correção automática',
        'qa_fix_d' => 'O Flute vai tentar criar ficheiros auxiliares no projeto',
        'qa_guide' => 'Guia passo a passo',
        'qa_guide_d' => 'Passos detalhados com capturas de ecrã',
        'qa_copy' => 'Copiar mensagem',
        'qa_copy_d' => 'Para o suporte de alojamento / equipa técnica',
        'pick_title' => 'Escolha o tipo de servidor',
        'pick_sub' => 'O guia vai corresponder ao painel ou stack que utiliza.',
        'pick_hint' => 'Não sabe o que escolher?',
        'pick_auto' => 'Detetar automaticamente',
        'checklist_title' => 'Lista de verificação do Document Root',
        'checklist_sub' => 'Conclua os passos por ordem. Cerca de 2–3 minutos.',
        'checklist_note' => 'Após guardar as alterações, o servidor pode demorar alguns segundos a aplicá-las.',
        'status_done' => 'Concluído',
        'status_fail' => 'Requer atenção',
        'status_progress' => 'Em curso',
        'status_wait' => 'A aguardar',
        'back_hub' => 'Todos os servidores',
        'step_n' => 'Passo :n de :total',
        'finish' => 'Terminar e verificar o site',
        'tip_path' => 'O caminho deve terminar em public:',
        'php_hint' => '8.2+',
        'shot_login_title' => 'Inicie sessão em :panel',
        'shot_root_title' => 'Defina o Document Root para public',
        'shot_save_title' => 'Guardar alterações',
        'shot_save_d' => 'Clique em Guardar e aguarde alguns segundos.',
        'shot_check_title' => 'Abra o seu site',
        'shot_check_d' => 'Esta página de configuração deve desaparecer se o Document Root estiver correto.',
        'check' => [
            1 => [
                't' => 'Detetar servidor',
                'd' => 'Tipo de servidor detetado',
            ],
            2 => [
                't' => 'Obter caminho',
                'd' => 'o caminho public está pronto a copiar',
            ],
            3 => [
                't' => 'Abrir painel de alojamento',
                'd' => 'Inicie sessão e abra as definições do site',
            ],
            4 => [
                't' => 'Alterar Document Root',
                'd' => 'Aponte-o para a pasta public',
            ],
            5 => [
                't' => 'Guardar alterações',
                'd' => 'Clique em Guardar no painel',
            ],
            6 => [
                't' => 'Verificar site',
                'd' => 'Recarregue e confirme que o site funciona',
            ],
        ],
        'steps' => [
            'generic' => [
                1 => [
                    't' => 'Inicie sessão no painel',
                    'd' => 'Abra o painel de controlo do alojamento no navegador.',
                ],
                2 => [
                    't' => 'Abra Domínios / Sites',
                    'd' => 'Encontre a secção que lista os seus sites ou domínios.',
                ],
                3 => [
                    't' => 'Abra o domínio',
                    'd' => 'Selecione o domínio e clique em Gerir / Editar / Definições.',
                ],
                4 => [
                    't' => 'Alterar Document Root',
                    'd' => 'Defina a pasta raiz para :path',
                ],
                5 => [
                    't' => 'Guardar alterações',
                    'd' => 'Clique em Guardar e aguarde alguns segundos.',
                ],
                6 => [
                    't' => 'Verifique o site',
                    'd' => 'Volte aqui e clique em “Verificar novamente”. Esta página deve desaparecer.',
                ],
            ],
            'cpanel' => [
                1 => [
                    't' => 'Inicie sessão no cPanel',
                    'd' => 'Abra o painel do cPanel a partir do seu alojamento.',
                ],
                2 => [
                    't' => 'Vá a Domínios',
                    'd' => 'Encontre Domínios (ou Domínios Adicionais / Subdomínios).',
                ],
                3 => [
                    't' => 'Abra o domínio',
                    'd' => 'Na lista, clique em Gerir junto ao seu domínio.',
                ],
                4 => [
                    't' => 'Altere a Raiz do Documento',
                    'd' => 'Defina a Raiz do Documento como :path (tem de terminar em public).',
                ],
                5 => [
                    't' => 'Guardar',
                    'd' => 'Guarde as definições do domínio.',
                ],
                6 => [
                    't' => 'Verificar',
                    'd' => 'Recarregue o site. Esta página de erro deve desaparecer.',
                ],
            ],
            'ispmanager' => [
                1 => [
                    't' => 'Inicie sessão no ISPmanager',
                    'd' => 'Abra o ISPmanager no navegador.',
                ],
                2 => [
                    't' => 'WWW → Domínios WWW',
                    'd' => 'Abra a lista de sites.',
                ],
                3 => [
                    't' => 'Edite o domínio',
                    'd' => 'Selecione o domínio e abra as definições.',
                ],
                4 => [
                    't' => 'Diretório inicial',
                    'd' => 'Defina o diretório do site como :path',
                ],
                5 => [
                    't' => 'Guardar',
                    'd' => 'Guarde e aplique as alterações.',
                ],
                6 => [
                    't' => 'Verificar',
                    'd' => 'Recarregue o site e confirme que funciona.',
                ],
            ],
            'plesk' => [
                1 => [
                    't' => 'Inicie sessão no Plesk',
                    'd' => 'Abra o painel Plesk.',
                ],
                2 => [
                    't' => 'Sites e Domínios',
                    'd' => 'Abra a lista de domínios.',
                ],
                3 => [
                    't' => 'Definições de Alojamento',
                    'd' => 'Abra as Definições de Alojamento do domínio.',
                ],
                4 => [
                    't' => 'Raiz do documento',
                    'd' => 'Defina a Raiz do documento como :path',
                ],
                5 => [
                    't' => 'Aplicar / OK',
                    'd' => 'Guarde as definições de alojamento.',
                ],
                6 => [
                    't' => 'Verificar',
                    'd' => 'Recarregue o site.',
                ],
            ],
            'fastpanel' => [
                1 => [
                    't' => 'Inicie sessão no FASTPANEL',
                    'd' => 'Abra o FASTPANEL no navegador.',
                ],
                2 => [
                    't' => 'Sites',
                    'd' => 'Abra a lista de sites.',
                ],
                3 => [
                    't' => 'Definições do site',
                    'd' => 'Abra Definições → Básico do site.',
                ],
                4 => [
                    't' => 'Raiz do documento',
                    'd' => 'Defina “Document root / Корневая директория” como :path',
                ],
                5 => [
                    't' => 'Guardar',
                    'd' => 'Guarde as definições do site.',
                ],
                6 => [
                    't' => 'Verificar',
                    'd' => 'Recarregue o site.',
                ],
            ],
            'directadmin' => [
                1 => [
                    't' => 'Inicie sessão no DirectAdmin',
                    'd' => 'Abra o DirectAdmin.',
                ],
                2 => [
                    't' => 'Configuração do Domínio',
                    'd' => 'Abra Gestor de Conta → Configuração do Domínio.',
                ],
                3 => [
                    't' => 'Selecionar domínio',
                    'd' => 'Abra o domínio que pretende corrigir.',
                ],
                4 => [
                    't' => 'Raiz do Documento',
                    'd' => 'Aponte a Raiz do Documento para :path',
                ],
                5 => [
                    't' => 'Guardar',
                    'd' => 'Guardar definições do domínio.',
                ],
                6 => [
                    't' => 'Verificar',
                    'd' => 'Recarregar o site.',
                ],
            ],
            'apache' => [
                1 => [
                    't' => 'Abrir configuração do Apache',
                    'd' => 'Editar o virtual host (httpd.conf / sites-available).',
                ],
                2 => [
                    't' => 'Localizar DocumentRoot',
                    'd' => 'Localizar DocumentRoot e Directory para este site.',
                ],
                3 => [
                    't' => 'Definir caminho para public',
                    'd' => 'DocumentRoot deve ser :path',
                ],
                4 => [
                    't' => 'AllowOverride',
                    'd' => 'Definir AllowOverride All para esse Directory se usares .htaccess.',
                ],
                5 => [
                    't' => 'Reiniciar Apache',
                    'd' => 'Reiniciar ou recarregar o Apache.',
                ],
                6 => [
                    't' => 'Verificar',
                    'd' => 'Recarregar o site no navegador.',
                ],
            ],
            'nginx' => [
                1 => [
                    't' => 'Abrir configuração do nginx',
                    'd' => 'Editar o bloco server para este site.',
                ],
                2 => [
                    't' => 'Localizar root',
                    'd' => 'Localizar a diretiva root.',
                ],
                3 => [
                    't' => 'Definir root para public',
                    'd' => 'root deve ser :path',
                ],
                4 => [
                    't' => 'Localização do PHP',
                    'd' => 'Manter o fastcgi SCRIPT_FILENAME a apontar para o index.php em public.',
                ],
                5 => [
                    't' => 'Recarregar nginx',
                    'd' => 'nginx -t && systemctl reload nginx',
                ],
                6 => [
                    't' => 'Verificar',
                    'd' => 'Recarregar o site.',
                ],
            ],
            'iis' => [
                1 => [
                    't' => 'Abrir o Gestor do IIS',
                    'd' => 'Iniciar o Gestor de Serviços de Informação da Internet.',
                ],
                2 => [
                    't' => 'Selecionar o site',
                    'd' => 'Escolher o teu website em Sites.',
                ],
                3 => [
                    't' => 'Definições Básicas',
                    'd' => 'Abrir Definições Básicas → Caminho físico.',
                ],
                4 => [
                    't' => 'Definir caminho físico',
                    'd' => 'Apontá-lo para :path',
                ],
                5 => [
                    't' => 'Aplicar',
                    'd' => 'Guardar e executar iisreset se necessário.',
                ],
                6 => [
                    't' => 'Verificar',
                    'd' => 'Recarregar o site.',
                ],
            ],
            'laragon' => [
                1 => [
                    't' => 'Abrir o Laragon',
                    'd' => 'Abrir a aplicação de bandeja do Laragon.',
                ],
                2 => [
                    't' => 'Sites / Menu',
                    'd' => 'Abrir Apache/Nginx → sites ou o menu do projeto.',
                ],
                3 => [
                    't' => 'Document Root',
                    'd' => 'Definir Document Root para a pasta public.',
                ],
                4 => [
                    't' => 'Caminho',
                    'd' => 'Usar :path',
                ],
                5 => [
                    't' => 'Recarregar serviços',
                    'd' => 'Recarregar Apache/Nginx a partir do Laragon.',
                ],
                6 => [
                    't' => 'Verificar',
                    'd' => 'Abrir novamente o URL do site.',
                ],
            ],
            'openserver' => [
                1 => [
                    't' => 'Abrir o OpenServer',
                    'd' => 'Abrir o painel de controlo do Open Server.',
                ],
                2 => [
                    't' => 'Domínios',
                    'd' => 'Abrir as definições de domínio deste projeto.',
                ],
                3 => [
                    't' => 'Pasta raiz',
                    'd' => 'Definir a pasta raiz do site.',
                ],
                4 => [
                    't' => 'Usar public',
                    'd' => 'A raiz deve ser :path',
                ],
                5 => [
                    't' => 'Guardar e reiniciar',
                    'd' => 'Guarda e reinicia os módulos do servidor.',
                ],
                6 => [
                    't' => 'Verificar',
                    'd' => 'Recarrega o site.',
                ],
            ],
            'xampp' => [
                1 => [
                    't' => 'Abrir a configuração do XAMPP',
                    'd' => 'Edita o httpd-vhosts.conf (ou usa uma interface de vhosts).',
                ],
                2 => [
                    't' => 'Encontra o vhost',
                    'd' => 'Encontra o VirtualHost deste site.',
                ],
                3 => [
                    't' => 'DocumentRoot',
                    'd' => 'Define o DocumentRoot como :path',
                ],
                4 => [
                    't' => 'AllowOverride',
                    'd' => 'AllowOverride All dentro de Directory.',
                ],
                5 => [
                    't' => 'Reiniciar o Apache',
                    'd' => 'Reinicia o Apache a partir do painel de controlo do XAMPP.',
                ],
                6 => [
                    't' => 'Verificar',
                    'd' => 'Recarrega o site.',
                ],
            ],
            'docker' => [
                1 => [
                    't' => 'Abrir a configuração do compose / imagem',
                    'd' => 'Encontra onde está definida a raiz de documentos do servidor web.',
                ],
                2 => [
                    't' => 'Apontar para public',
                    'd' => 'Monta ou define a raiz como o diretório public.',
                ],
                3 => [
                    't' => 'Caminho',
                    'd' => 'Dentro do contentor, isto costuma ser /var/www/html/public ou :path',
                ],
                4 => [
                    't' => 'Reconstruir / recriar',
                    'd' => 'Recria o contentor para que a alteração tenha efeito.',
                ],
                5 => [
                    't' => 'Verificar os registos',
                    'd' => 'Garante que o nginx/apache arranca sem erros.',
                ],
                6 => [
                    't' => 'Verificar',
                    'd' => 'Abre o URL do site.',
                ],
            ],
            'php' => [
                1 => [
                    't' => 'Abrir um terminal',
                    'd' => 'Entra na pasta do projeto (onde está este index.php).',
                ],
                2 => [
                    't' => 'Executar com -t public',
                    'd' => 'php -S 127.0.0.1:8080 -t public',
                ],
                3 => [
                    't' => 'Não servir a raiz do projeto',
                    'd' => 'Sem -t public vais ver esta página de erro.',
                ],
                4 => [
                    't' => 'Router opcional',
                    'd' => 'Se for necessário: php -S 127.0.0.1:8080 router.php',
                ],
                5 => [
                    't' => 'Abrir o URL',
                    'd' => 'Visita http://127.0.0.1:8080',
                ],
                6 => [
                    't' => 'Verificar',
                    'd' => 'Esta página de configuração não deve aparecer.',
                ],
            ],
        ],
    ],
];
