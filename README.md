![HPanel](.github/banner.png)

# HPanel

Painel para gerenciar todos os seus sites da Hostinger em um só lugar, sem navegar pelo hPanel a cada operação.

![PHP](https://img.shields.io/badge/PHP-8.1+-777BB4?logo=php&logoColor=white)
![License](https://img.shields.io/badge/License-MIT-green)

**Ver demonstração:** rode o painel localmente (veja [Instalação](#-instalação)) e clique em **Ver demonstração** na página inicial — tudo funciona com dados fictícios, sem conta na Hostinger.

![Dashboard](assets/img/dashboard-preview.webp)

### ✨ Funcionalidades

- **📊 Visão geral de servidores** - Todos os planos de hospedagem com estatísticas de uso
- **⚠️ Atenção** - Destaca servidores com disco ou inodes ≥ 80 % (≥ 90 % em vermelho)
- **⭐ Favoritos** - Fixe os sites que você mais usa no topo do dashboard
- **🔎 Busca Ctrl+K** - Paleta de busca rápida por sites e servidores em toda a conta
- **🌐 Websites** - Domínios, subdomínios e addons de cada servidor; **Adicionar site** (vazio) com um domínio da conta ou outro domínio
- **🗂️ Domínios** - Página com todos os domínios da conta: registrados na Hostinger (vencimento, grátis, em transferência) e os que têm site, com o servidor de cada um; filtros "Sem site", "Registrados fora" e "Vencendo"
- **🖥️ VPS** - Página com os servidores virtuais da conta e, em cada um: iniciar, parar, reiniciar, console web, visão geral (CPU, memória, disco, tráfego, detalhes do servidor e do plano), configurações (senha root, nome do host, resolvedores DNS, redefinir firewall/SSH, limpar logs), endereços IP (somente leitura), chaves SSH e firewall
- **📁 Gerenciador de Arquivos** - Link direto para cada domínio ou para a raiz da conta (botão no topo do servidor)
- **🗄️ Bancos de dados** - Aba **Bancos** com todos os bancos da conta e o site vinculado a cada um; na linha de cada site, os bancos dele. Criar (banco + usuário vinculados a um site), trocar senha, permissões, trocar o site vinculado, reparar, excluir e phpMyAdmin
- **🌍 MySQL remoto** - Na aba **Bancos**: liberar e remover IPs (ou qualquer host) para conectar no MySQL de fora da Hostinger
- **🐘 Versão PHP** - Modal na linha do site: troca a versão do PHP daquele domínio
- **🔑 Chave SSH (Git)** - Aba **Ferramentas** do servidor (é da conta inteira): veja, crie ou recrie a chave SSH de deploy
- **🌿 Git e auto deploy** - Repositórios de cada domínio: criar, implantar na hora, ver a saída do último deploy, copiar o webhook e excluir
- **🌐 Registros DNS** - Zona de cada domínio: ver os registros e os nameservers, criar, editar e excluir (A, AAAA, CNAME, MX, TXT, NS, SRV, CAA)
- **📈 Uso** - Disco, inodes, RAM, CPU; respostas em cache na aba (exibe na hora e atualiza em segundo plano)
- **📉 Gráficos de recursos** - CPU, memória, PHP workers, processos, I/O e IOPS em 1 h / 6 h / 24 h / 7 dias / 30 dias, com média, pico, limite do plano e marcação de quando o limite foi atingido
- **🛡️ Antimalware** - Status do Monarx na visão geral do servidor (protegido, arquivos suspeitos, último scan)
- **⏰ Cron jobs** - Aba própria em cada servidor: buscar, criar (script PHP ou comando), status da última execução, executar agora (acompanhando até terminar), ver o resultado da última execução e excluir
- **✨ Assistente IA** - Painel lateral (botão ✨ no topo) para conversar com a Kodee, a IA da Hostinger, com a resposta aparecendo enquanto é escrita; na página de um servidor, a pergunta vai com o contexto do site principal dele
- **⏱️ Sessão** - Indicador no cabeçalho com a validade da sessão (cookie `jwt_exp` da Hostinger, quando disponível); renovação automática e em 1 clique
- **🧩 Conectar via extensão** - Opcional: a extensão HPanel Conector traz o token da sua sessão no hPanel (login só no site da Hostinger) e o mantém renovado junto com ela
- **🤝 Contas compartilhadas** - Em Configurações, quando outra conta Hostinger lhe deu acesso: **Gerenciar serviços** dela e **Sair** para voltar à sua; enquanto isso, um aviso no topo mostra de quem são os serviços exibidos
- **🌓 Tema** - Claro, escuro ou seguir o sistema (em Configurações)

---

## 🧪 Modo demonstração

O botão **Ver demonstração** na página inicial abre o painel completo com dados fictícios (`lib/demo/fixtures.json`, domínios `.example`). Nenhuma chamada é feita à Hostinger e ações que alteram algo (versão PHP, chave SSH, Git, cron jobs, registros DNS, adicionar site) ficam indisponíveis. O **Assistente IA** responde sempre com uma resposta fictícia. Para sair, use **Conectar sua conta** ou **Sair do demo**.

## ⌨️ Busca Ctrl+K

`Ctrl+K` (ou `⌘K`, ou `/` fora de campos de texto) abre a paleta de busca. Use `↑`/`↓` para navegar, `Enter` para abrir e `Esc` para fechar. Em um site, `Tab` mostra as ações rápidas — **Visitar**, **hPanel**, **Arquivos**, **Servidor** — escolhidas com `←`/`→`. Os itens abertos recentemente e os favoritos ficam salvos no navegador (só aparecem os da conta carregada); **Limpar favoritos e recentes** fica em Configurações.

## 🌿 Git e auto deploy

O botão de Git na lista de sites abre o gerenciador de repositórios **do domínio**. Como na Hostinger o Git é configurado por vhost, os subdomínios são gerenciados pelo domínio pai — por isso o botão só aparece nas linhas de domínio.

Dentro da modal dá para:

- **Criar** um repositório (URL, branch e diretório; em branco = `public_html`). A pasta de destino precisa estar vazia, e repositórios privados exigem a chave SSH do servidor cadastrada no GitHub/GitLab (aba **Ferramentas**).
- **Implantar** na hora (o mesmo `git pull` que o webhook dispara).
- Ver a **saída do último deploy**.
- **Copiar o webhook** de auto deploy — ele fica mascarado por padrão. Trate o token como senha: quem o tiver dispara um deploy nesse site.
- **Excluir** o repositório (os arquivos já publicados permanecem no servidor).

## 🗄️ Bancos de dados

- **Criar banco**: na aba **Bancos** (escolhendo o site vinculado) ou ao final da lista de bancos de um site (com o site já fixado). Nome e usuário recebem o prefixo `<usuário>_` da conta (até 14 caracteres depois dele); o usuário acompanha o nome até ser editado. A senha precisa de 8+ caracteres com minúscula, maiúscula e número — há botão para gerar uma senha forte e copiar.
- **Site vinculado**: só organiza a lista (o banco e as credenciais não mudam). Bancos antigos podem estar **sem site**; eles aparecem só na aba **Bancos**, onde dá para vinculá-los.
- **Permissões**: os 18 privilégios MySQL do usuário, com atalhos "Marcar todas" e "Só leitura". O painel sempre envia a lista completa — a Hostinger revoga tudo quando recebe um privilégio desconhecido.
- **Reparar** (tabelas corrompidas), **trocar senha** e **excluir** (apaga banco, tabelas e usuário; sem volta).
- **MySQL remoto**: libere um IPv4/IPv6 ou qualquer host (`%`) por banco. Conecte no host do banco (Visão geral), porta 3306.

## 🌐 Registros DNS

O botão de DNS na lista de sites abre a zona **do domínio** (só nas linhas de domínio: subdomínio não tem zona própria, seus registros ficam na zona do pai).

A Hostinger agrupa a zona por **nome + tipo**, e é esse conjunto que o painel edita: um conteúdo por linha, todos com o mesmo TTL. Na edição, nome e tipo ficam travados — mudá-los criaria outro conjunto sem apagar o atual; para isso, exclua e crie de novo. Excluir remove o conjunto inteiro.

Conteúdos de TXT/SPF são exibidos e gravados sem as aspas que a Hostinger adiciona. O MX leva a prioridade no próprio conteúdo (`10 mx1.hostinger.com`), assim como SRV (`10 5 5060 sip.exemplo.com`) e CAA (`0 issue "letsencrypt.org"`).

## ⏰ Cron jobs

Na Hostinger o cron é da **conta** (vale para todos os sites do servidor), por isso fica numa aba do servidor, não na lista de sites. A visão geral mostra quantas tarefas existem e leva direto para a aba.

- **Criar**: **Script PHP** (caminho a partir de `/home/<usuário>/`, executado com `/usr/bin/php`) ou **Comando personalizado** (qualquer comando de uma linha, como `wget -O /dev/null https://site.com/cron.php`). A frequência vem de um preset ou dos 5 campos (minuto, hora, dia, mês, dia da semana), com a descrição em português ao lado.
- **Status**: data e hora da última execução (no seu fuso), "Executando…" enquanto roda ou "Ainda não executada".
- **Executar agora**: roda a tarefa fora do horário. O painel acompanha a lista (a cada 2, 4, 8 e 15 s, por até 2 min) e avisa quando ela termina; se a Hostinger não iniciar a execução, avisa também. Uma tarefa já em execução não é disparada de novo.
- **Resultado**: saída da última execução — útil para achar URLs que respondem erro 500 ou domínios que não resolvem mais.
- **Buscar** por comando ou horário quando há muitas tarefas, e **excluir** com confirmação.

A Hostinger não tem edição de tarefa: para mudar o horário ou o comando, crie a nova e exclua a antiga.

## ✨ Assistente IA

O botão ✨ no topo abre a conversa com a **Kodee**, o assistente de IA do próprio hPanel, usando a sua sessão — as perguntas vão só para a Hostinger.

- A resposta chega aos poucos (etapas, ferramentas consultadas e o texto conforme é escrito); **Parar** interrompe.
- Na página de um servidor, a pergunta leva o contexto do site principal dele (como se você estivesse naquele site no hPanel); nas demais páginas, o da conta.
- A conversa fica na aba do navegador (`sessionStorage`) e é apagada ao sair, conectar outra conta ou clicar na lixeira. A própria Hostinger pode lembrar do contexto entre perguntas.
- Se a Kodee transferir a conversa para o atendimento humano, continue pelo chat do hPanel.
- Respostas de IA podem errar: confira antes de alterar algo no servidor.

## 🗂️ Domínios e novos sites

A página **Domínios** (ícone de globo no topo, ou "Domínios" no Ctrl+K) junta os domínios **registrados na Hostinger** com os que **têm site** em algum servidor da conta. Subdomínios aparecem como sites dentro de cada servidor, não nesta lista. Registrar, renovar ou transferir domínio continua no hPanel (botão **Registrar no hPanel**), porque envolve pagamento.

**Adicionar site** (na página Domínios, no botão **Criar site** de um domínio sem site ou na aba **Sites** do servidor) cria um site **vazio** no servidor:

- **Da conta**: um domínio da conta (registrado na Hostinger ou que já tem site), com um **subdomínio opcional** na frente — `loja` + `meusite.com` cria o site `loja.meusite.com`, que a Hostinger reconhece e vincula ao domínio da conta. Domínio que já tem site só aceita subdomínio; na página Domínios, o botão **Subdomínio** de cada linha abre direto nesse caso.
- **Outro domínio**: qualquer domínio ou subdomínio. Se ele pertence a **outra conta da Hostinger**, a Hostinger exige um registro **TXT** no DNS dele; o painel mostra o valor e verifica de novo quando você pedir.
- A Hostinger termina a configuração em segundo plano; o painel acompanha por até 4 min e avisa quando o site aparece no servidor. Domínio registrado fora da Hostinger só responde depois de apontar os nameservers (ou o registro A) para a Hostinger.
- O limite de sites do plano vale: acima dele, a Hostinger recusa e a mensagem aparece no formulário.

## ⭐ Favoritos

Clique na estrela de um site para fixá-lo na seção **Favoritos** do dashboard. A lista fica no `localStorage` do navegador (nada vai para o servidor).

## ⚠️ Atenção

A seção **Atenção** no dashboard lista os servidores com disco ou inodes a partir de 80 % de uso (aviso) e 90 % (crítico), os mais graves primeiro, com link para o servidor.

---

## 🔐 Autenticação

O dashboard usa o **token JWT** da sua própria sessão no hPanel. Você cola o token na página **Conectar** e ele passa a ficar só no servidor — o navegador nunca mais o vê.

- O token é **cifrado com AES-256-GCM** e gravado em `storage/sessions/`.
- A chave de cifragem é derivada do cookie `hp_sid` (HttpOnly) do seu navegador: **sem o seu navegador, o arquivo é ilegível**, mesmo para quem tiver acesso à pasta.
- **Sair** apaga o token do servidor de verdade (não apenas do navegador).
- Sessões paradas por **7 dias** são removidas automaticamente.

> ⚠️ O token JWT expira a cada **~1 hora**, mas é **renovado automaticamente pelo servidor** (veja abaixo). Só é preciso colá-lo de novo se ele expirar de vez.

---

## 📦 Instalação

### Requisitos

- PHP 8.1 ou superior, com as extensões `curl` e `openssl`
- Certificados de CA configurados no PHP (`curl.cainfo` no `php.ini`, apontando para um `cacert.pem`). Sem isso a conexão com a Hostinger falha com "A Hostinger não respondeu" e o log mostra `unable to get local issuer certificate`.
- Servidor web (Apache, Nginx, Laragon, XAMPP, etc.)

### Passos

1. **Clone os arquivos** no servidor:
```bash
git clone https://github.com/arismarioneves/HPanel.git
cd HPanel
```

2. **Configuração**: o `config.php` é criado sozinho no primeiro acesso (a pasta precisa de permissão de escrita). Se preferir, crie manualmente:
```bash
cp config.exemplo.php config.php
```
   - Ajuste `base` (ex.: `'/hpanel/'`) se o painel estiver em uma subpasta.
   - Recomendado: aponte `storage_dir` para uma pasta **fora** da pasta pública. Nesse caso, crie dentro dela as subpastas `sessions/` e `ratelimit/` com permissão de escrita para o PHP — o painel não cria diretórios (no repositório elas já vêm em `storage/`).

3. **Abra o painel** no navegador e clique em **Conectar** (ou **Ver demonstração**).

### Nginx

No Apache o `.htaccess` já bloqueia tudo que não é público, serve as páginas e a API sem `.php` na URL (`/connect`, `/server?orderId=…`, `/api/session`) e entrega os assets versionados (`/assets/v/<versão>/…` → `/assets/…`, para que um deploy novo nunca misture JS/CSS novo com antigo do cache); um endereço com `.php` digitado recebe 301 para a forma sem extensão. No Nginx, use o bloco equivalente (instalação na **raiz** do domínio, `base => '/'`):

```nginx
location ~ ^/(storage|lib|partials|tests|tools|vendor|docs|extension)(/|$) { deny all; }
location ~ ^/(config(\.exemplo)?\.php|composer\.(json|lock)|package\.json|phpunit\.xml)$ { deny all; }
location ~ /\. { deny all; }
location ~ ^/assets/v/[0-9a-f]+/(.+)$ { try_files /assets/$1 =404; }
location / { try_files $uri $uri/ $uri.php?$query_string; }
```

Em **subpasta**, prefixe as regras com o mesmo caminho de `base`. Exemplo para `'base' => '/hpanel/'`:

```nginx
location ~ ^/hpanel/(storage|lib|partials|tests|tools|vendor|docs|extension)(/|$) { deny all; }
location ~ ^/hpanel/(config(\.exemplo)?\.php|composer\.(json|lock)|package\.json|phpunit\.xml)$ { deny all; }
location ~ /\. { deny all; }
location ~ ^/hpanel/assets/v/[0-9a-f]+/(.+)$ { try_files /hpanel/assets/$1 =404; }
location /hpanel/ { try_files $uri $uri/ $uri.php?$query_string; }
```

O painel só gera URLs sem `.php`, então o `try_files` acima basta; o redirecionamento 301 de endereços antigos com `.php` existe apenas no `.htaccess`.

### Desenvolvimento

```bash
composer install
vendor/bin/phpunit
node --test tests/js/        # requer Node 18+
php -S 127.0.0.1:8099 tools/dev-router.php
```

---

## ⚙️ Configuração do Token JWT

### Passo a passo

1. Acesse [hpanel.hostinger.com](https://hpanel.hostinger.com) e faça login
2. Abra o DevTools (`F12`)
3. Vá para **Application** → **Cookies** → **hpanel.hostinger.com**
4. Encontre o cookie chamado `jwt` e copie seu valor
5. Cole na página **Conectar** do painel (botão **Conectar** na página inicial) e salve

### Dica

O token começa com `eyJ` e é uma string longa. Exemplo:

```
eyJ0eXAiOiJKV1QiLCJhbGciOiJSUzI1NiJ9.eyJpYXQiOjE3Mzc...
```

### Atalho: extensão HPanel Conector (opcional)

Em vez de copiar o cookie à mão, a extensão (Chrome ou Edge, Manifest V3, pasta `extension/`) lê o `jwt` da sua sessão no hPanel e o entrega ao painel.

1. Na página **Conectar**, clique em **Baixar extensão (.zip)** (`download-extension` empacota a pasta `extension/`) e descompacte.
2. Em `chrome://extensions` (ou `edge://extensions`), ative o **Modo do desenvolvedor** e use **Carregar sem compactação** na pasta `hpanel-conector`.
3. Abra o seu HPanel, clique no ícone da extensão e em **Autorizar este painel**. A página recarrega e aparece o botão **Conectar via extensão**.
4. Clique nele: se você já estiver logado no hPanel, conecta na hora; senão, abre o login da Hostinger numa janela própria (no domínio da Hostinger, com a barra de endereço visível) e conecta assim que o login termina.

Como funciona:

- O login é feito só no site da Hostinger. A extensão não captura requisições nem formulários: apenas lê os cookies `jwt` (HttpOnly, por isso só uma extensão alcança) e `jwt_exp` (validade da sessão) com a API `chrome.cookies`.
- Permissões: `cookies` e acesso a `hpanel.hostinger.com` e `hostinger.com` (o cookie `jwt` pode valer para o domínio inteiro, e o navegador só avisa mudanças de cookie nos domínios com permissão); o endereço do seu painel é uma permissão opcional, pedida só quando você clica em **Autorizar este painel** (revogável no próprio popup).
- O token vai do content script direto para a API do painel (mesma origem, com o cabeçalho anti-CSRF); o JavaScript da página nunca o vê.

---

## 🔑 Chave SSH (Git)

Na página de cada servidor há a seção **Chave SSH (Git)**, que gerencia a chave pública usada nos deploys via Git da conta:

- **Ver** - Exibe a chave pública atual (com botão de copiar)
- **Criar** - Gera o par de chaves quando a conta ainda não tem
- **Recriar** - Remove a chave atual e gera uma nova (a antiga deixa de funcionar)

> ⚠️ Nem todo servidor usa SSH para deploy — alguns usam GitHub App. Ao **criar** uma chave SSH, o próprio hPanel volta a exibir a interface de deploy via SSH para os sites daquela conta.

---

## 🔄 Renovação do Token

O JWT do hPanel usa **sessão deslizante**: enquanto ainda não expirou de vez, o endpoint `/auth/refresh` devolve um token novo válido por mais ~1h, usando apenas o próprio JWT.

**Validade da sessão**: junto com o `jwt`, a Hostinger grava o cookie `jwt_exp`, com o fim real da sessão. Quando ele é conhecido (lido pela extensão ou recebido no refresh feito pelo servidor), é ele que define o tempo restante mostrado no painel, quando a sessão é dada como encerrada e a limpeza de sessões antigas. Sem ele (token colado à mão), vale o `exp` do próprio JWT. A troca do token segue o que vencer primeiro entre o `exp` do JWT e o `jwt_exp`.

- **Automática**: em qualquer chamada à API do dashboard, se faltam **≤ 15 min** para o token expirar (o `exp` do JWT ou o `jwt_exp`, o que vier primeiro), o **servidor** o renova antes de responder — sem cron e sem nada rodando no navegador.
- **Renovar agora**: botão na página de Configurações, útil depois de muito tempo sem usar.
- **Conectado via extensão**: o servidor **não** chama o refresh, porque ele troca o token e derrubaria o seu login no hPanel. Quem renova é a extensão, no próprio navegador (direto ou, se a Hostinger recusar, dentro de uma aba do hPanel), e o painel recebe o token novo em `api/token`. Quando o hPanel renova a sessão por conta própria (cookies `jwt` ou `jwt_exp` mudam), a extensão repassa o token e a validade aos painéis abertos. Assim o painel e o hPanel usam sempre o mesmo token.
- **Sair**: também em Configurações; apaga o token do servidor.

> ⚠️ Se o token **expirar de vez**, o refresh falha e é preciso **colar o JWT novamente** na página Conectar (ou, com a extensão, fazer login de novo no hPanel).

---

## 📁 Estrutura do Projeto

```
HPanel/
├── index.php            # Landing (sem sessão) ou dashboard: Atenção, Favoritos, servidores
├── domains.php          # Domínios da conta (registrados e com site) e "Adicionar site"
├── connect.php          # Conectar: colar o token JWT
├── server.php           # Servidor em abas (visão geral, sites, bancos, cron jobs, ferramentas)
├── settings.php         # Configurações (sessão, renovar, sair, contas compartilhadas, tema)
├── download-extension.php  # Entrega a pasta extension/ como .zip
├── extension/           # Extensão HPanel Conector (Manifest V3; servida só pelo .zip)
├── config.exemplo.php   # Modelo de configuração local
├── .htaccess            # Bloqueia tudo que não é público
├── lib/                 # Núcleo: sessão cifrada, HTTP, cliente Hostinger, validação
│   ├── DemoSource.php   # Fonte de dados do modo demonstração
│   └── demo/
│       └── fixtures.json  # Dados fictícios do demo
├── api/                 # Endpoints JSON (envelope único, CSRF, sem CORS)
│   └── demo.php         # Entra no modo demonstração
├── partials/            # Layout, cabeçalho e páginas renderizadas no servidor
├── assets/
│   ├── css/             # Estilos (tema claro/escuro)
│   ├── js/              # Módulos ES (sem scripts inline)
│   │   ├── palette.js   # Busca Ctrl+K (+ fuzzy.js)
│   │   ├── favorites.js # Favoritos (localStorage)
│   │   ├── attention.js # Seção Atenção
│   │   ├── add-site.js  # Modal "Adicionar site" (+ domains-view.js: junção e filtros de domínios)
│   │   ├── swr.js       # Cache stale-while-revalidate (sessionStorage)
│   │   ├── chart.js     # Gráficos SVG da visão geral (sem biblioteca)
│   │   ├── cron.js      # Aba Cron jobs (+ cron-expr.js: presets, validação e descrição; cron-run.js: acompanhamento do "Executar agora")
│   │   ├── databases.js # Bancos: lista, modais (criar, senha, permissões, site) e MySQL remoto (+ db-rules.js)
│   │   ├── dns.js       # Modal de registros DNS do domínio
│   │   ├── php.js       # Modal da versão do PHP do domínio
│   │   ├── assistant.js # Painel do Assistente IA (+ markdown.js: markdown das respostas, sem HTML)
│   │   ├── session-pill.js / session-status.js  # Validade do token
│   │   ├── jwt.js       # Leitura/validação do token colado
│   │   ├── extension.js # Ponte com a extensão (postMessage)
│   │   ├── managing.js  # Aviso de conta gerenciada e entrar/sair do gerenciamento
│   │   └── demo.js      # Botão "Ver demonstração"
│   ├── img/             # Imagens (preview do dashboard)
│   ├── fonts/           # Fonte Inter local
│   └── icons.svg        # Sprite de ícones
├── .github/banner.png   # Banner do README
├── storage/             # Sessões cifradas e rate limit (fora da web)
├── tools/               # dev-router.php para o servidor embutido do PHP
└── tests/               # PHPUnit + testes JS (node --test)
```

---

## 🛡️ Segurança

- Cookie de sessão `hp_sid` **HttpOnly** e **SameSite=Strict**
- Token **cifrado** (AES-256-GCM) no servidor, com chave derivada do cookie
- **CSRF**: checagem de origem + header obrigatório nas chamadas à API
- **CSP restrita**, sem scripts ou estilos inline; fonte servida localmente
- **Sem CORS**: a API só atende o próprio painel
- **Rate limit** na conexão (colar token) e na troca de token pela extensão
- **Extensão**: só atua nos painéis que você autorizou, o token não passa pelo JavaScript da página e o login nunca sai do domínio da Hostinger
- Checagem de **posse** do servidor/site antes de qualquer operação
- **GC de sessões**: sessões paradas por 7 dias são apagadas; "Sair" remove o token
- `storage/`, `lib/`, `config.php` e afins bloqueados na web (`.htaccess` / Nginx)
- Nenhum dado é enviado para serviços externos além da própria Hostinger


## 📝 Notas Técnicas

### APIs Utilizadas

O dashboard usa APIs internas do hPanel (não oficiais):

- `/api/wh-api/api/hapi/v1/orders/websites` - Lista servidores (paginado)
- `/api/rest-hosting/v3/account` - Detalhes e uso da conta
- `/api/wh-api/api/hapi/v1/accounts/{username}/databases` - Bancos (GET lista paginada: `onlyAssigned=1&vhost=` só os do site, sem `vhost` a conta toda; POST cria com `vhost`, `name`, `user`, `password`)
- `/api/wh-api/api/hapi/v1/accounts/{username}/databases/{db}` - DELETE exclui; PATCH `/change-password`, `/change-permissions`, `/repair`, `/change-vhost`
- `/api/wh-api/api/hapi/v1/accounts/{username}/databases/remote-connections` - MySQL remoto (GET lista; `/{db}/remote-connections` POST/DELETE com `ip`)
- `/api/wh-api/api/hapi/v1/accounts/{username}/vhosts/{domain}/php/version` - Versão PHP
- `/api/wh-api/api/hapi/v1/accounts/{username}/git-key` - Chave SSH de Git (GET/POST/DELETE)
- `/api/auth/api/external/v1/profile` - Perfil; `access.manager` preenchido indica que outra conta está sendo gerenciada (o e-mail exibido é o `contact.email` dela)
- `/api/auth/api/external/v1/access` - Contas que deram acesso a você (`managed_by_me`); POST `/{id}/impersonate` passa a gerenciar uma delas e POST `/exit-impersonation` volta para a sua. As duas respondem com um cookie `jwt` novo e invalidam o anterior; conectado pela extensão, quem faz essas chamadas é a extensão, no navegador
- `/api/auth/api/external/v1/auth/refresh` - Renovação do JWT (sessão deslizante); com a extensão, chamada pelo navegador, não pelo servidor
- `/api/wh-api/api/hapi/v1/accounts/{username}/metrics/lve` - Séries de CPU, memória, I/O, IOPS, PHP workers e processos
- `/api/wh-api/api/hapi/v1/accounts/{username}/malware/overview` - Status do antimalware
- `/api/wh-api/api/hapi/v1/accounts/{username}/cron-jobs` - Cron jobs (GET lista com `status` e `lastRunAt`; POST cria; `/{pwkey}` DELETE; `/{pwkey}/run` POST executa agora, 409 se já está rodando; `/{pwkey}/output` saída da última execução)
- `/api/dns/v1/direct/zone/resource-records` - Zona DNS do domínio (GET lista; PATCH grava, com `overwrite` na edição; DELETE remove por nome + tipo)
- `/api/dns/v1/direct/nameservers` - Nameservers do domínio
- `/api/wh-api/api/hapi/v1/accounts/{username}/file-browser-link` - Gerenciador de arquivos (com `vhost` = pasta do site; sem = raiz da conta)
- `/api/domains/api/direct/resources/pro` - Domínios registrados na Hostinger (comprados, grátis e em transferência)
- `/api/wh-api/api/hapi/v1/domains` - Domínios com site nos servidores (`types[]=main|addon|parked`)
- `/api/wh-api/api/hapi/v1/domains/verify-ownership` - Se o domínio pode receber site nesta conta (`txtToVerify` quando é de outra conta)
- `/api/wh-api/api/hapi/v1/orders/{orderId}/onboardings` - Cria site vazio (POST `{domain}`; 409 se já existe); `/hapi/v1/onboardings?orderId=&domain=` acompanha
- `/api/message-hub/api/v2/jwt/conversation` - Assistente de IA (Kodee): POST com a pergunta e `current_url` (contexto do site); resposta em `text/event-stream`
- `/api/vps/v1/virtual-machine` - VPS da conta; `/{id}/overview-stats`, `/{id}/schedule` e `/{id}/monarx/check` completam a visão geral
- `/api/vps/v2/virtual-machine/{id}/metrics/daily` - CPU, memória, tráfego e uptime do VPS nas últimas 24 h
- `/api/vps/v1/data-centers` - Cidade do servidor
- `/api/vps/v1/virtual-machine/{id}/…` - PATCH `reset-root-password`, `set-hostname`, `set-nameservers`; POST `start`, `stop`, `restart`, `reset-firewall`, `reset-ssh`, `disk-cleanup`; GET `enable-vnc` devolve o link temporário do console web
- `/api/vps/v1/virtual-machine/{id}/ssh-keys` - Chaves SSH do VPS (GET; POST/DELETE com `keys`)
- `/api/vps/v1/firewall` - Firewalls da conta (GET/POST; `/{id}` PATCH/DELETE; `/{id}/rules` POST; `/{id}/rules/{ruleId}` PATCH/DELETE)
- `/api/vps/v1/virtual-machine/{id}/firewall/{firewallId}/{activate|deactivate|sync}` - Firewall num VPS (POST)

### Limitações

- As APIs podem mudar sem aviso (são internas)
- VPS: sistema operacional, backups, modo de emergência e registros PTR continuam no hPanel. A data de validade só aparece quando a API a informa atualizada
- Tokens JWT expiram após ~1 hora (mitigado pela renovação manual/automática)
- Se o token expirar de vez sem renovar, é preciso recolar o JWT via login
- A extensão é instalada em modo desenvolvedor (não está na Chrome Web Store) e não se atualiza sozinha: baixe o .zip de novo após atualizar o painel (trocar de conta compartilhada exige a versão 1.1.0 ou superior)
- O assistente de IA usa a resposta em stream: se o servidor web ou um proxy segurar a saída do PHP (buffer, gzip), a resposta aparece só no fim, de uma vez
- Conectado com token colado, a troca de conta compartilhada é feita pelo servidor e invalida o token anterior: se ele foi copiado do seu navegador, o login no hPanel desse navegador cai
- O DELETE da chave SSH não é documentado pelo hPanel; se a API rejeitar, a mensagem de erro é exibida e a chave permanece intacta

---

## ⚖️ Legalidade e Uso Responsável

Este projeto **não burla nem contorna** nenhum controle da Hostinger. Ele apenas reaproveita o **token JWT da sua própria sessão** — o mesmo que o seu navegador já usa ao acessar o hPanel — para consultar e gerenciar **exclusivamente os recursos da sua própria conta**, aos quais você já tem acesso legítimo.

- Não há quebra de autenticação, escalada de privilégios nem acesso a contas ou dados de terceiros.
- As chamadas usam as mesmas APIs e o mesmo token que o próprio hPanel usa no seu navegador.
- O token permanece apenas no seu servidor; nada é enviado para serviços externos.

Na prática, é equivalente a automatizar ações que você mesmo faria manualmente no hPanel, dentro do seu próprio ambiente. Ainda assim, por utilizar **APIs internas não oficiais** (que podem mudar sem aviso), use por sua conta e risco e em conformidade com os Termos de Serviço da Hostinger.

---

## 📄 Licença

MIT License - Veja [LICENSE](LICENSE) para detalhes.

---

## 🤝 Contribuição

Contribuições são bem-vindas! Sinta-se à vontade para enviar um Pull Request.
