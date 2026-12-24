# Backend

Backend HTTP do sistema, implementado em Laravel 12. Expõe a API REST consumida pelo frontend Next.js e concentra autenticação, autorização, validação, acesso a dados, uploads e integrações.

## Documentação

- [Referência da API](docs/API.md): endpoints, autenticação, permissões, parâmetros, formatos e exemplos.
- Interface web local: [`http://localhost:8000/api/docs/`](http://localhost:8000/api/docs/), servida pelo Laravel fora de produção (com `APP_ENV=production` responde 404).
- [`routes/api.php`](routes/api.php): fonte executável da tabela de rotas.
- `app/Http/Requests`: regras de entrada e validação.
- `app/Http/Resources`: estrutura serializada das respostas.
- `app/Services`: regras de aplicação e coordenação de persistência.
- `app/Enums`: papéis, permissões e estados de domínio.

### Como consultar e usar

1. Inicie o backend com `php artisan serve`.
2. Abra `http://localhost:8000/api/docs/` e expanda o grupo (por exemplo, **Clientes**) e a operação (por exemplo, **POST /api/clientes**).
3. Confira permissão exigida, parâmetros, formato do corpo e os exemplos JSON de resposta.
4. Para endpoints autenticados fora do navegador, obtenha um token em `POST /api/auth/login` e envie `Authorization: Bearer <token>` no Postman, curl ou cliente HTTP equivalente.

A página apresenta a documentação para leitura; ela não executa chamadas nem substitui um cliente HTTP. O arquivo `docs/API.md` é a fonte textual que alimenta a página.

## Organização

```text
app/
  Console/Commands/    comandos de manutenção
  Enums/               papéis, permissões e estados
  Http/Controllers/Api endpoints HTTP
  Http/Requests/       validação das entradas
  Http/Resources/      contratos de saída
  Models/              modelos Eloquent
  Services/            lógica de aplicação e integrações
database/
  migrations/          evolução do esquema
  seeders/             dados iniciais
routes/api.php         rotas versionadas pelo prefixo /api
tests/                 testes Laravel
```

Os papéis de usuário atuais são `admin`, `advogado` e `funcionario`. A API usa Sanctum para as sessões (cookie `HttpOnly` no site, bearer token em outros clientes) e Spatie Permission para permissões granulares.

### Movimentações e auditoria

Administradores podem consultar a tela **Movimentações** em `/admin/logs`. Ela lista as ações mais recentes e permite filtrar por dia, intervalo de datas, módulo, ação, responsável e registro. A tela consome `GET /api/activity-logs`, endpoint autenticado e restrito ao papel `admin`.

A trilha registra criação, edição e exclusão de usuários, clientes, casos, compromissos e publicações, além de entradas/saídas de sessão e alterações de papéis e permissões. Cada item contém responsável, data/hora, módulo, ação, registro afetado, nomes dos campos alterados e metadados técnicos da requisição. Valores sensíveis dos campos não são armazenados. A tabela `activity_logs` é criada pela migration `2026_10_28_000002_create_activity_logs_table.php`; em uma instalação nova, `php artisan migrate --seed` cria a tabela junto das demais.

## Desenvolvimento local

Requisitos: PHP 8.3+, Composer e um banco compatível com a configuração Laravel.

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

A API fica disponível em `http://127.0.0.1:8000`; suas rotas começam com `/api` e a documentação fica em `/api/docs/`. Configure conexão de banco, URL da aplicação, e-mail e integrações no `.env` conforme o ambiente. Para listar rotas instaladas:

```bash
php artisan route:list --path=api
```

Para desenvolvimento com o frontend, veja [`../README.md`](../README.md). Ao criar ou alterar um endpoint, atualize `routes/api.php`, as Requests e Resources aplicáveis e os exemplos correspondentes em `docs/API.md`; a página `/api/docs/` usa esse Markdown.

Os arquivos de autocompletar do IDE (`_ide_helper.php` e `.phpstorm.meta.php`) são gerados localmente e ficam fora do Git. Para recriá-los:

```bash
php artisan ide-helper:generate
php artisan ide-helper:meta
```

## Testes

Execute a suíte Laravel com:

```bash
php artisan test
```

Os testes de integração usam SQLite em memória para não alterar o banco de desenvolvimento. O PHP precisa ter `pdo_sqlite` habilitado. A suíte inclui verificações de autorização e filtros para movimentações, além de fluxos de perfil, publicações, anexos e dados públicos.

Os testes de DJEN simulam as respostas HTTP e verificam paginação, retry de erro temporário, idempotência, checkpoint incremental, enfileiramento e consulta de progresso sem acessar o serviço externo.

### Worker DJEN

Com `QUEUE_CONNECTION=database`, mantenha um worker em execução para processar sincronizações, envios WhatsApp e tentativas:

```bash
php artisan queue:work --queue=djen,whatsapp,default --tries=3 --timeout=1800
```

O envio de lembretes usa um serviço Node separado com Baileys. Consulte [`whatsapp/README.md`](whatsapp/README.md) para instalar, iniciar e parear a sessão. Os endpoints administrativos da API exibem o estado e o QR da conexão.

O horário padrão do lembrete WhatsApp é definido na tela administrativa `/admin/whatsapp`; antes da primeira alteração, usa `COMPROMISSO_LEMBRETE_HORARIO` (padrão `07:00`). O horário usa o fuso `APP_TIMEZONE`. A sincronização ao abrir a tela de notificações não envia WhatsApp; o envio é disparado pelo comando agendado, que roda a cada minuto e faz a rodada do dia na primeira execução a partir desse horário. Se o servidor, o cron ou o scheduler estiverem parados no horário, a rodada acontece assim que voltarem, uma vez por dia (a data da última rodada fica em `configuracoes_sistema`, chave `lembretes_ultima_rodada`). A rodada só coloca na fila os lembretes que nunca tentaram envio ou que estavam pausados; falhas não são reenviadas automaticamente.

A cada 5 minutos, `whatsapp:verificar-conexao` consulta o `/status` do serviço Node (só quando `BAILEYS_SERVICE_URL` e `BAILEYS_SERVICE_TOKEN` estão configurados). Serviço sem resposta, `disconnected`, `logged_out` ou aguardando a leitura do QR contam como problema. Depois de duas verificações seguidas com problema, cada administrador ativo recebe uma notificação com o motivo; quando a conexão volta, recebe outra. O estado fica em `configuracoes_sistema` (`whatsapp_conexao_falhas_seguidas` e `whatsapp_conexao_queda_avisada`). Um compromisso criado para hoje, ou com a data mudada para hoje, depois do horário da rodada recebe o lembrete na hora (se os lembretes estiverem ativos). Editar outros campos de um compromisso de hoje atualiza o texto do lembrete, mas não reenvia o WhatsApp que já foi enviado ou que falhou. Em desenvolvimento, mantenha `php artisan schedule:work` e o worker da fila em execução; em produção, configure o cron do Laravel Scheduler para rodar a cada minuto. Se alterar o valor de fallback no `.env`, limpe o cache de configuração (`php artisan config:clear`).

A gestão pode pausar ou reativar os lembretes automáticos na mesma tela. A pausa marca os jobs pendentes como pausados, e a reativação não envia esses lembretes retroativamente. Uma mensagem cujo envio já esteja em andamento no momento da pausa pode terminar. Falhas definitivas continuam disponíveis para reenvio manual quando os lembretes estiverem ativos; o teste manual permanece habilitado durante a pausa.

O estado do WhatsApp é mantido na notificação: fila, envio, confirmação de entrega/leitura e falha. A tela administrativa lista os envios recentes e permite reenfileirar falhas quando há celular cadastrado. A reivindicação atômica evita que execuções concorrentes enfileirem a mesma notificação.

Falhas temporárias de conexão, HTTP 408, 425, 429 e respostas 5xx recebem até três novas tentativas, após 15 segundos, 1 minuto e 3 minutos. Erros permanentes (outras respostas 4xx e serviço sem configuração) encerram o job imediatamente e ficam disponíveis para reenvio manual depois da correção. O limite é quatro tentativas no total, contando a inicial.

Entre um envio e outro, o job espera pelo menos `WHATSAPP_SEND_INTERVAL_MS` milissegundos (padrão 3000), mesmo com mais de um worker: cada envio reserva o próximo horário livre sob um lock do cache, para não disparar várias mensagens seguidas no mesmo número. Use `0` para desligar a espera. O cache precisa suportar locks (`database`, `redis` ou `file`).

Por privacidade, o job persistido na fila contém somente o ID da notificação; telefone e texto são carregados no momento do envio. O rastreamento WhatsApp e registros antigos de falhas de fila são removidos após 90 dias (`WHATSAPP_RETENTION_DAYS`), diariamente às 03:30. A limpeza mantém a notificação e seu texto para o histórico interno do usuário, e não apaga o telefone do cadastro de contato. O painel de envios é restrito a administradores.

Na mesma tela administrativa, o conteúdo dos lembretes pode incluir ou ocultar o primeiro nome do responsável, o tipo, a data e o horário do compromisso. O título do compromisso e o período do lembrete permanecem na mensagem; a descrição não é enviada.

O comando agendado `php artisan djen:sincronizar` cria uma execução por caso que não esteja encerrado nem arquivado (status `aberto` ou `em_andamento`) e por advogado com OAB válida. A tabela `djen_sync_runs` mantém status, início/fim, data inicial consultada, progresso, contagens e erro da última tentativa. Consulte o estado pela API `GET /api/djen-sync-runs/{id}`. Quando uma execução falha (DJEN fora do ar, 403 por servidor fora do Brasil ou limite de páginas), os administradores ativos recebem uma notificação com o motivo, uma por motivo e por dia. A tela de triagem do DJEN mostra, para quem pode sincronizar, a última sincronização concluída e as falhas dos últimos 7 dias (`GET /api/djen-sync-runs/resumo`).

A primeira sincronização de um caso ou advogado, e a primeira depois de trocar o número do processo ou a OAB, busca os últimos `DJEN_BACKFILL_DAYS` dias (padrão 60). As seguintes partem da última sincronização concluída, com três dias de sobreposição; sincronizações concluídas antes desta regra continuam valendo como ponto de partida. Para buscar os últimos `DJEN_BACKFILL_DAYS` dias de todos os casos e advogados uma única vez, rode `php artisan djen:sincronizar --retroativo`.

O campo `texto` guarda a comunicação exatamente como veio do DJEN (registro oficial; muitos tribunais enviam HTML). Na gravação, uma versão legível vai para `texto_limpo`: sem estilos e scripts, com quebras de linha nos parágrafos, blocos e `<br>`, células de tabela separadas por ` | ` e entidades decodificadas. Texto sem marcação é copiado como está. A tela mostra `texto_limpo` e oferece "Ver texto original". Para preencher `texto_limpo` nas comunicações gravadas antes desta versão, rode `php artisan djen:limpar-textos --dry-run` para ver quantas serão afetadas e depois `php artisan djen:limpar-textos`; o comando não altera `texto` nem `payload`.

O limite padrão é de 20 páginas por consulta (`DJEN_MAX_PAGES`). Cada consulta vai até a data de hoje. Se o período tiver mais páginas que o limite (pelo total informado pelo DJEN ou porque a última página permitida veio cheia), a busca é dividida em períodos menores e continua; comunicações já gravadas não se repetem. A execução só fica `failed` se um único dia passar do limite: nesse caso `last_error` mostra o dia e o checkpoint é preservado, para que a sincronização não aparente sucesso parcial. `DB_QUEUE_RETRY_AFTER` deve ficar acima do timeout do worker.

## Produção: origens e proxy

- `FRONTEND_ALLOWED_ORIGINS`: lista, separada por vírgula, das origens do frontend que podem chamar a API (aceita curinga, como `https://*.dominio.com`). Os valores são lidos da configuração, então valem também com `php artisan config:cache`. Se a variável estiver vazia ou ausente, nenhuma origem cruzada é aceita: as respostas saem sem `Access-Control-Allow-Origin`. Só com `APP_ENV=local` e a variável ausente valem os padrões `http://localhost:3000` e `http://127.0.0.1:3000`. Não há curinga de túnel embutido; para testar por um túnel, inclua a origem exata dele na lista.
- `REVERB_ALLOWED_ORIGINS`: hosts, separados por vírgula, que podem abrir conexão WebSocket com o Reverb (por exemplo `app.dominio.com`; aceita curinga e URL completa, da qual só o host é usado). Vazia, o Reverb recusa todas as origens; só com `APP_ENV=local` e a variável ausente vale `localhost`. O limite de mensagens por conexão fica ligado por padrão (`REVERB_APP_RATE_LIMITING_ENABLED=true`, `REVERB_APP_RATE_LIMIT_MAX_ATTEMPTS=60` em `REVERB_APP_RATE_LIMIT_DECAY_SECONDS=60`). O `.env.example` vem sem `REVERB_APP_SECRET`: gere um valor longo e aleatório (`openssl rand -hex 32`). O broadcaster padrão continua `log` (`BROADCAST_CONNECTION=log`).
- `SANCTUM_EXPIRATION`: validade dos tokens de acesso, em minutos (padrão `10080`, 7 dias). Depois disso o usuário precisa entrar de novo.
- `TRUSTED_PROXIES`: endereços dos proxies reversos cujos cabeçalhos `X-Forwarded-*` são aceitos. O padrão `127.0.0.1,::1` serve para nginx ou Apache na mesma máquina. Se o proxy ou balanceador estiver em outra máquina, informe o IP ou a faixa dele (por exemplo `10.0.0.0/8`). Evite `*`: com ele, qualquer cliente pode forjar o próprio IP e escapar dos limites de tentativas de login e de redefinição de senha.

## Produção: servidor web

Os arquivos de `backend/deploy` são modelos. Troque `app.example.com` pelo domínio e ajuste os caminhos.

| Arquivo | Destino |
| --- | --- |
| `nginx.conf` | `/etc/nginx/sites-available/advocacia-gestao`, com link em `sites-enabled` |
| `php.ini` | `/etc/php/8.3/fpm/conf.d/99-advocacia-gestao.ini` |
| `advocacia-frontend.service` | `/etc/systemd/system/advocacia-frontend.service` |

O nginx entrega `/api`, `/up` e `/storage` pelo Laravel e o restante pelo Next, que escuta só em `127.0.0.1:3000`. Assim os envios de arquivo não passam pelo Next.

**Limites de envio.** Cada envio aceita até 10 anexos de 10 MB e 95 MB no total, contando a imagem da publicação. O total fica abaixo dos 100 MB por requisição que a Cloudflare aceita nos planos Free e Pro. O PHP vem com 2 MB por arquivo e 8 MB por envio, e recusaria esses anexos; o `php.ini` do modelo corrige isso. Se mudar um limite, mude também `client_max_body_size` no nginx, `proxyClientMaxBodySize` em `frontend/next.config.ts`, `frontend/src/constants/anexos.ts` e `app/Rules/TamanhoTotalDoEnvio.php`.

**Variáveis do frontend.** `NEXT_PUBLIC_API_URL` e `SITE_URL` ficam em `frontend/.env.local`. Refaça o build ao mudar a primeira e reinicie o serviço ao mudar a segunda.

**Endereço interno.** Em `/etc/hosts` do servidor, aponte o domínio para a própria máquina (`127.0.0.1 app.example.com`). O Next consulta a API pelo domínio público e, sem essa linha, as visitas às páginas públicas dividiriam um único limite de requisições por IP.

**Retorno do WhatsApp.** Com este modelo, use `BAILEYS_CALLBACK_URL=https://app.example.com/api/internal/whatsapp/delivery`. O nginx recusa `/api/internal` para quem está fora do servidor.

**Atrás de um túnel da Cloudflare.** O túnel já entrega HTTPS e chega ao nginx por `127.0.0.1`. Nesse caso:

- escute só em `127.0.0.1` e restaure o IP do visitante com `set_real_ip_from 127.0.0.1;` e `real_ip_header CF-Connecting-IP;`. Sem isso, todos os visitantes dividem o mesmo limite de tentativas e a regra de `/api/internal` do modelo libera o acesso externo;
- responda 404 em `/api/internal` no site do túnel e use em `BAILEYS_CALLBACK_URL` um endereço interno do Laravel, como `http://127.0.0.1:8000/api/internal/whatsapp/delivery`;
- envie `X-Forwarded-Proto: https` ao Laravel e ao Next;
- se o Laravel tiver um endereço interno em `127.0.0.1:8000`, deixe `NEXT_PUBLIC_API_URL` vazia e defina `ASSET_URL` no `backend/.env` com o domínio público. Sem `ASSET_URL`, as imagens das páginas públicas apontariam para `127.0.0.1`.

**Certificado.** Emita antes de ativar o site, por exemplo com `certbot certonly`, e confira os caminhos no `nginx.conf`. Depois:

```bash
sudo nginx -t && sudo systemctl reload nginx
sudo systemctl restart php8.3-fpm
sudo systemctl daemon-reload
sudo systemctl enable --now advocacia-frontend.service
curl -fsS https://app.example.com/up > /dev/null && echo "API no ar"
```

**Registros.** Com `LOG_STACK=daily`, `LOG_LEVEL=warning` e `LOG_DAILY_DAYS=14`, o Laravel grava um arquivo por dia em `storage/logs` e apaga os antigos. Erros isolados não geram aviso: confira os arquivos ao menos uma vez por semana.

```bash
grep -hE '\.(ERROR|CRITICAL|ALERT|EMERGENCY):' storage/logs/laravel-*.log | tail -n 50
journalctl --no-pager -u advocacia-frontend.service -p warning --since "7 days ago"
```

## Produção: primeira atualização de um sistema já no ar

Ensaie antes em uma cópia do banco. Vale para versões anteriores ao `publicar.sh`; nelas, `php artisan down` não bloqueia a API, por isso o PHP-FPM é parado.

```bash
set -euo pipefail
cd /var/www/advocacia-gestao
test -z "$(git status --porcelain --untracked-files=no)"
test ! -e backend/scripts
git fetch origin
git merge-base --is-ancestor HEAD origin/main
git rev-parse HEAD | tee "$HOME/versao-anterior.txt"

sudo systemctl stop php8.3-fpm
git archive origin/main backend/scripts | tar -x
backend/scripts/backup.sh /var/backups/advocacia-gestao
rm -r backend/scripts
```

Pare também os workers das filas, o cron do agendador e o serviço do WhatsApp, se existirem. Copie o backup para fora do servidor antes de continuar. Depois ajuste os `.env`, instale os modelos de `backend/deploy` e rode:

```bash
set -euo pipefail
cd /var/www/advocacia-gestao
git merge --ff-only origin/main
cd backend
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan anexos:privatizar
(cd whatsapp && npm ci --omit=dev)
cd ../frontend && npm ci && npm run build
```

Revise a lista de `anexos:privatizar` e repita com `--apply`. Inicie o PHP-FPM e os demais serviços e rode `php artisan sistema:verificar-saude`. Todos os usuários precisam entrar de novo.

**Voltar à versão anterior.** Decida antes de liberar o acesso: o que for gravado depois do backup se perde. Não use `migrate:rollback`. Pare os serviços, restaure o backup em um banco vazio com `backend/scripts/restaurar.sh`, volte o código para o commit de `versao-anterior.txt` (`git switch --detach`), aponte `DB_DATABASE` para o banco restaurado, devolva os arquivos restaurados a `backend/`, reinstale as dependências e refaça o build e os caches.

## Produção: anexos

Anexos de casos, compromissos e publicações ficam no disco privado. Em uma instalação que já tinha anexos no disco público, faça um backup e rode `php artisan anexos:privatizar` para ver o que será movido e `php artisan anexos:privatizar --apply` para mover. `php artisan anexos:limpar-orfaos` lista arquivos de publicações já excluídas; só apaga com `--apply`.

## Produção: backup, restauração, publicação e saúde

Os scripts ficam em `backend/scripts` e leem a conexão do banco do próprio `.env`. Exigem MySQL ou MariaDB, `mysqldump`, `mysql`, `gzip`, `tar` e `flock`.

**Backup.** Rode todos os dias com o usuário do servidor web. O exemplo guarda 14 dias e nunca deixa menos de 3 cópias:

```cron
30 2 * * * BACKUP_RETENCAO_DIAS=14 /var/www/advocacia-gestao/backend/scripts/backup.sh /var/backups/advocacia-gestao
```

Cada cópia tem o banco, os anexos (`storage/app`), a sessão do WhatsApp e as somas de verificação. O `.env` fica de fora: guarde-o, com a `APP_KEY`, em um cofre de senhas. A cópia contém dados pessoais e não é cifrada; leve-a para fora do servidor em um destino cifrado e com acesso restrito.

**Restauração.** O script só grava em um banco vazio e em uma pasta vazia, e confere as somas antes. O usuário do banco precisa de acesso ao banco de destino:

```bash
backend/scripts/restaurar.sh /var/backups/advocacia-gestao/2026-12-01_023000 advocacia_restaurado /tmp/arquivos-restaurados
```

Confira as contagens exibidas. Para usar a cópia, coloque o sistema em manutenção, aponte `DB_DATABASE` para o banco restaurado, copie os arquivos para `backend/` e rode `php artisan config:cache`. Ensaie a restauração ao menos uma vez por trimestre.

**Publicação.** O script recusa alterações locais e versões que não continuem a atual, entra em manutenção, faz o backup, atualiza código, dependências, migrations, caches e frontend, reinicia filas e serviços e verifica a saúde:

```bash
BACKUP_DIR=/var/backups/advocacia-gestao SERVICOS="php8.3-fpm.service advocacia-frontend.service advocacia-whatsapp.service advocacia-fila-djen.service advocacia-fila-whatsapp.service" backend/scripts/publicar.sh origin/main
```

O usuário que publica precisa de `sudo` sem senha para reiniciar os serviços de `SERVICOS`. Se o código pertence a um usuário e os arquivos enviados a outro, informe `USUARIO_WEB=www-data`: o Artisan e o backup rodam como ele, e a pasta de backup precisa ser dele. Nesse caso, rode `sudo -v` antes ou libere também os comandos desse usuário. Rode a partir de uma versão que já tenha o script; a primeira vez está em [Primeira atualização de um sistema já no ar](#produção-primeira-atualização-de-um-sistema-já-no-ar). Se uma etapa falhar, o sistema continua em manutenção e o script mostra a versão anterior e o backup.

**Saúde.** `php artisan sistema:verificar-saude` confere banco, agendador, filas, jobs com falha, idade do backup, disco, API e site, e termina com erro se algo estiver fora do normal. Defina `BACKUP_DIR` no `.env`. Rode pelo cron, fora do agendador do Laravel, e ligue a saída a um aviso:

```cron
MAILTO=responsavel@example.com
*/10 * * * * cd /var/www/advocacia-gestao/backend && php artisan sistema:verificar-saude 2>&1 | grep -v "Tudo certo"
```

Se o servidor inteiro cair, esse aviso também para: mantenha um monitor externo consultando `/up`.

## Produção: fila e agendador

Em produção, além do PHP-FPM, precisam ficar ativos o cron do Laravel Scheduler, os workers das filas `djen` e `whatsapp` e o serviço Node do WhatsApp (`backend/whatsapp`).

| Recurso | Agendador | Worker |
| --- | --- | --- |
| Sincronização DJEN: `djen:sincronizar` (diário, nos horários de `DJEN_SYNC_TIMES`, padrão 07:00 e 13:00) e os botões de sincronizar caso ou advogado | Só o comando diário | Sim: jobs `SyncDjenRunJob` (fila `djen`) |
| Lembretes de compromisso: `compromissos:sincronizar-lembretes` (a cada minuto; a rodada do dia acontece uma vez, a partir do horário configurado) | Sim | Sim: jobs `EnviarNotificacaoWhatsAppJob` (fila `whatsapp`) |
| `whatsapp:verificar-conexao` (a cada 5 minutos): consulta o serviço do WhatsApp e avisa os administradores quando a conexão cai ou volta | Sim | Não |
| `whatsapp:limpar-historico` (diário, 03:30) | Sim | Não |
| `compromissos:sincronizar-lembretes --sem-whatsapp` (diário, 00:05): cria os lembretes do dia no sistema | Sim | Não |
| `operacao:agendador` (a cada minuto): registra que o agendador está rodando | Sim | Não |
| `auditoria:limpar` (diário, 04:00): apaga movimentações mais antigas que `AUDITORIA_RETENCAO_DIAS`; sem prazo definido, não apaga nada | Sim | Não |
| `sanctum:prune-expired --hours=24` (diário, 03:45): apaga tokens de acesso vencidos | Sim | Não |
| E-mail de redefinição de senha | Não | Não: o envio é síncrono, na própria requisição |

A sincronização DJEN agendada só enfileira jobs com `DJEN_SYNC_ENABLED=true`. O padrão é `false`, para que ambientes de desenvolvimento e teste não consultem o DJEN nem gravem comunicações reais. Ative a variável apenas em produção. Os horários ficam em `DJEN_SYNC_TIMES`, separados por vírgula no formato `HH:MM` e no fuso de Brasília (padrão `07:00,13:00`); horários inválidos são ignorados e, se nenhum for válido, vale o padrão.

Cron do agendador (usuário do servidor web, a cada minuto):

```cron
* * * * * cd /var/www/advocacia-gestao/backend && php artisan schedule:run >> /dev/null 2>&1
```

### Serviços systemd

Use três serviços: o processo Node do WhatsApp e um worker para cada fila. Workers separados evitam que um lembrete de WhatsApp espere atrás de uma sincronização longa do DJEN (que pode levar até 30 minutos). Os exemplos usam `/var/www/advocacia-gestao` e o usuário `www-data`; ajuste os caminhos, o usuário e o caminho do `node` (`which node`) ao servidor.

`/etc/systemd/system/advocacia-whatsapp.service` (serviço Node com Baileys). Ele lê `BAILEYS_SERVICE_TOKEN` e `BAILEYS_CALLBACK_URL` de `backend/.env` (o `../.env` do diretório de trabalho) e grava a sessão em `backend/whatsapp/storage/auth` (ou em `BAILEYS_AUTH_DIR`); o usuário do serviço precisa de escrita nessa pasta. Instale as dependências antes com `npm ci --omit=dev` em `backend/whatsapp`:

```ini
[Unit]
Description=Gestão Jurídica - serviço WhatsApp (Baileys)
After=network-online.target
Wants=network-online.target

[Service]
Type=simple
User=www-data
WorkingDirectory=/var/www/advocacia-gestao/backend/whatsapp
ExecStart=/usr/bin/node src/server.mjs
Environment=NODE_ENV=production
Environment=HOST=127.0.0.1
Environment=PORT=3100
Restart=always
RestartSec=5

[Install]
WantedBy=multi-user.target
```

`/etc/systemd/system/advocacia-fila-djen.service`:

```ini
[Unit]
Description=Gestão Jurídica - fila djen
After=network-online.target
Wants=network-online.target

[Service]
Type=simple
User=www-data
WorkingDirectory=/var/www/advocacia-gestao/backend
ExecStart=/usr/bin/php artisan queue:work --queue=djen --tries=3 --timeout=1800 --sleep=3 --max-time=3600
Restart=always
RestartSec=5
TimeoutStopSec=1860

[Install]
WantedBy=multi-user.target
```

`/etc/systemd/system/advocacia-fila-whatsapp.service`:

```ini
[Unit]
Description=Gestão Jurídica - fila whatsapp
After=network-online.target advocacia-whatsapp.service
Wants=network-online.target

[Service]
Type=simple
User=www-data
WorkingDirectory=/var/www/advocacia-gestao/backend
ExecStart=/usr/bin/php artisan queue:work --queue=whatsapp,default --tries=3 --timeout=120 --sleep=1 --max-time=3600
Restart=always
RestartSec=5
TimeoutStopSec=150

[Install]
WantedBy=multi-user.target
```

Ative e confira:

```bash
sudo systemctl daemon-reload
sudo systemctl enable --now advocacia-whatsapp.service advocacia-fila-djen.service advocacia-fila-whatsapp.service
systemctl --no-pager status advocacia-whatsapp.service advocacia-fila-djen.service advocacia-fila-whatsapp.service
journalctl --no-pager -u advocacia-whatsapp.service -n 50
```

`DB_QUEUE_RETRY_AFTER` (padrão `1900`) precisa ficar acima do maior `--timeout` (1800, da fila `djen`), e `TimeoutStopSec` acima do `--timeout` de cada worker, para que um job em andamento termine antes de o processo parar. O envio WhatsApp define quatro tentativas no próprio job; o `--tries=3` vale para os demais. Depois de cada deploy, rode `php artisan queue:restart` (os workers terminam o job atual e o systemd os reinicia com o código novo) e `sudo systemctl restart advocacia-whatsapp.service` se `backend/whatsapp` mudou.

### Alternativa: Supervisor

Worker com Supervisor, em `/etc/supervisor/conf.d/advocacia-gestao-worker.conf`:

```ini
[program:advocacia-gestao-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/advocacia-gestao/backend/artisan queue:work --queue=djen,whatsapp,default --tries=3 --timeout=1800 --sleep=3 --max-time=3600
directory=/var/www/advocacia-gestao/backend
user=www-data
numprocs=1
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
stopwaitsecs=1860
redirect_stderr=true
stdout_logfile=/var/www/advocacia-gestao/backend/storage/logs/worker.log
```

Ative com:

```bash
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl status advocacia-gestao-worker:*
```

Ajuste os caminhos e o usuário ao servidor. `DB_QUEUE_RETRY_AFTER` (padrão `1900`) precisa ficar acima do `--timeout` do worker, e `stopwaitsecs` acima do `--timeout`, para que um job em andamento termine antes de o processo parar. O `--tries=3` vale para jobs sem limite próprio; o envio WhatsApp define quatro tentativas no próprio job. Depois de cada deploy, rode `php artisan queue:restart` para o worker carregar o código novo.

Com um único worker para `djen,whatsapp,default`, os lembretes esperam o fim de cada sincronização do DJEN; prefira dois programas, um por fila, com os mesmos comandos das units acima. O serviço Node também precisa de um programa próprio (`command=/usr/bin/node src/server.mjs`, `directory=/var/www/advocacia-gestao/backend/whatsapp`).

## Produção: checklist do servidor

- **Servidor no Brasil.** A API do DJEN responde `403` a acessos de fora do Brasil. Nesse caso cada sincronização falha com o motivo `geo_block` e os administradores recebem o aviso.
- **Número de WhatsApp dedicado.** Use um chip só para o sistema, pareado na tela WhatsApp. A integração Baileys não é oficial: mantenha o volume baixo (o intervalo `WHATSAPP_SEND_INTERVAL_MS` ajuda) e envie só lembretes esperados.
- **Backups.** Diários, guardados fora do servidor:
  - o banco de dados (por exemplo `mysqldump --single-transaction`);
  - `backend/storage/app` (anexos privados e arquivos enviados);
  - `backend/whatsapp/storage/auth` (sessão do WhatsApp; sem ela é preciso parear de novo). Trate como credencial: acesso restrito e cópia cifrada.
- **Processos.** Cron do `schedule:run` a cada minuto e os três serviços systemd acima.
- **Depois do primeiro deploy desta versão:**
  1. `php artisan migrate --force`;
  2. `php artisan djen:limpar-textos --dry-run` e depois `php artisan djen:limpar-textos`, para preencher o texto legível das comunicações já gravadas;
  3. opcional: `php artisan djen:sincronizar --retroativo`, para buscar os últimos `DJEN_BACKFILL_DAYS` dias de todos os casos e advogados.
- **Deploy de rotina.** `composer install --no-dev --optimize-autoloader`, `php artisan migrate --force`, `php artisan config:cache`, `php artisan queue:restart` e, no frontend, `npm ci` e `npm run build`.

### Variáveis de produção

| Variável | Valor em produção |
| --- | --- |
| `APP_ENV` / `APP_DEBUG` | `production` / `false` |
| `APP_KEY` | gere com `php artisan key:generate` (o `.env.example` vem sem chave) |
| `APP_URL` / `APP_TIMEZONE` | URL pública da API / `America/Sao_Paulo` |
| `DB_*` | banco e usuário próprios do sistema (nunca `root`) |
| `DB_QUEUE_RETRY_AFTER` | `1900` (acima do maior `--timeout` dos workers) |
| `QUEUE_CONNECTION` | `database` |
| `CACHE_STORE` | `database`, `redis` ou `file` (precisa suportar locks, usados no intervalo entre envios do WhatsApp) |
| `SESSION_DOMAIN` / `SESSION_SECURE_COOKIE` | domínio do sistema / `true` |
| `SANCTUM_STATEFUL_DOMAINS` / `SANCTUM_EXPIRATION` | domínio do frontend / validade dos tokens em minutos |
| `FRONTEND_URL` / `FRONTEND_ALLOWED_ORIGINS` | URL do frontend / origens permitidas (vazia: nenhuma origem cruzada é aceita) |
| `TRUSTED_PROXIES` | IP do proxy reverso (veja a seção anterior) |
| `REVERB_APP_SECRET` / `REVERB_ALLOWED_ORIGINS` | segredo aleatório / host do frontend, se o Reverb for usado |
| `MAIL_MAILER`, `RESEND_API_KEY`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | provedor de e-mail e remetente |
| `DJEN_SYNC_ENABLED` | `true` (só em produção) |
| `DJEN_SYNC_TIMES` | `07:00,13:00` ou outros horários `HH:MM` |
| `DJEN_BACKFILL_DAYS`, `DJEN_MAX_PAGES` | `60` e `20`, salvo necessidade |
| `BAILEYS_SERVICE_URL` | `http://127.0.0.1:3100` (o serviço Node não deve ficar exposto na internet) |
| `BAILEYS_SERVICE_TOKEN` | token longo e aleatório (`openssl rand -hex 32`), o mesmo para o Laravel e o Node |
| `BAILEYS_CALLBACK_URL` | endereço interno da API para os recibos de entrega, terminando em `/api/internal/whatsapp/delivery` |
| `WHATSAPP_SEND_INTERVAL_MS` | `3000` |
| `WHATSAPP_RETENTION_DAYS` | `90` |
| `COMPROMISSO_LEMBRETE_HORARIO` | horário inicial dos lembretes (depois vale o da tela WhatsApp) |
| `LOG_STACK` / `LOG_LEVEL` / `LOG_DAILY_DAYS` | `daily` / `warning` / `14` |
| `BACKUP_DIR` | pasta das cópias, usada na verificação de saúde |
| `ASSET_URL` | domínio público com `https://`, quando o Next chama o Laravel por um endereço interno |
| `NEXT_PUBLIC_API_URL` (frontend) | `https://` e o domínio público, sem barra no fim; definida antes do `npm run build` |
| `SITE_URL` (frontend) | o mesmo domínio público, usado no `sitemap.xml` e no `robots.txt` |

## Anexos privados

Novos anexos de casos e compromissos são gravados no disco privado e servidos pelas rotas autenticadas documentadas na API. Para localizar os arquivos legados que ainda estão no disco público, rode `php artisan anexos:privatizar` (prévia sem alterações). Depois de revisar a saída, `php artisan anexos:privatizar --apply` copia e valida os arquivos privados antes de remover as cópias públicas.
