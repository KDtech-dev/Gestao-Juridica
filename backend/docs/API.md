# API do sistema

Referência da API Laravel. A definição executável das rotas está em [`routes/api.php`](../routes/api.php); validações completas estão em `app/Http/Requests`, formatos de saída em `app/Http/Resources` e regras de aplicação em `app/Services`.

## Convenções

- Prefixo padrão: `/api` (por exemplo, `GET /api/casos`).
- JSON: envie `Accept: application/json` e `Content-Type: application/json` para corpos JSON.
- Autenticação: Sanctum. O site usa um cookie `HttpOnly` (`gj_sessao`), pedido no login com `sessao: "cookie"`; nesse modo, `POST`, `PUT`, `PATCH` e `DELETE` exigem o cabeçalho `X-Requested-With: XMLHttpRequest`, e a falta dele responde `403` com `auth.csrf`. Outros clientes HTTP recebem o token no login e enviam `Authorization: Bearer <token>`.
- Uploads: envie `multipart/form-data`; os nomes aceitos estão descritos por endpoint e nos Form Requests.
- Datas de domínio usam ISO (`YYYY-MM-DD`); datas com horário usam ISO 8601 quando o campo se chama `starts_at`.
- A API normaliza respostas JSON com `success`, `message`, `data` e `meta`. Recursos paginados também retornam `links` e metadados Laravel. Alguns endpoints, como DJEN, têm estrutura própria descrita abaixo.

### Erros

Erros de validação retornam HTTP `422` e o envelope:

```json
{
  "success": false,
  "message": "The given data was invalid.",
  "code": 422,
  "errors": { "campo": ["mensagem ou chave de tradução"] },
  "data": null,
  "meta": null
}
```

Não autenticado retorna `401`; falta de permissão retorna `403`; recurso inexistente retorna `404`. Algumas mensagens de validação são chaves de tradução (`validation.*`), e o frontend resolve essas chaves via i18n.

### Papéis e permissões

Papéis atuais: `admin`, `advogado`, `funcionario`. Permissões granulares são verificadas por ação; possuir um papel por si só não garante todas as rotas, salvo rotas explicitamente limitadas a `admin` ou ao gerenciamento de permissões.

| Grupo | Permissões |
| --- | --- |
| Usuários | `usuarios.visualizar`, `usuarios.criar`, `usuarios.editar`, `usuarios.excluir` |
| Clientes | `clientes.visualizar`, `clientes.criar`, `clientes.editar`, `clientes.excluir` |
| Casos | `casos.visualizar`, `casos.criar`, `casos.editar`, `casos.excluir` |
| Compromissos | `compromissos.visualizar`, `compromissos.criar`, `compromissos.editar`, `compromissos.excluir` |
| Publicações | `publicacoes.visualizar`, `publicacoes.criar`, `publicacoes.editar`, `publicacoes.excluir` |
| DJEN | `djen.visualizar`, `djen.vincular`, `djen.sincronizar` |
| Controle de acesso | `permissoes.gerenciar` |

## Rotas públicas

| Método | Caminho | Descrição e parâmetros |
| --- | --- | --- |
| `POST` | `/api/auth/login` | Login com `identifier` (e-mail ou CPF) e `password`. CPF pode ser formatado. Retorna `data.token` e `data.user`. Com `sessao: "cookie"`, retorna só `data.user` e grava a sessão em cookie; `lembrar: true` mantém a sessão por `SANCTUM_EXPIRATION`, e sem ele a sessão vale `SESSAO_HORAS_SEM_LEMBRAR` horas (padrão 12). Conta desativada recebe `422` com `auth.login.inactive`; conta com e-mail ainda não confirmado recebe `422` com `auth.login.emailNotVerified`. Limite: 5 tentativas por minuto por identificador e IP, e 20 por minuto por IP; acima disso responde `429`. |
| `POST` | `/api/auth/forgot-password` | Solicita link de redefinição; corpo `email`. Responde sempre `200` com a mesma mensagem, exista ou não o e-mail; conta desativada não recebe e-mail. Limite: 5 por minuto por IP (`429`). |
| `POST` | `/api/auth/reset-password` | Redefine senha; corpo `token`, `email`, `password` e `password_confirmation`. Como o link chega pelo e-mail, também marca o e-mail como confirmado. Limite: 5 por minuto por IP (`429`). |
| `POST` | `/api/auth/definir-senha` | Aceita o convite: corpo `token`, `password` e `password_confirmation`. Define a senha, confirma o e-mail e encerra sessões antigas. O link vale 72 horas e só pode ser usado uma vez. Limite: 5 por minuto por IP (`429`). |
| `POST` | `/api/auth/confirmar-email` | Confirma o e-mail; corpo `token`. Na troca de e-mail, só então o novo endereço substitui o atual (`message: auth.invite.emailConfirmed`). Na conta criada com senha definida pelo administrador, libera o primeiro login (`message: auth.confirmEmail.accountConfirmed`; o link do e-mail traz `tipo=conta`). O link vale 72 horas e só pode ser usado uma vez. Limite: 5 por minuto por IP (`429`). |
| `GET` | `/api/categorias` | Lista categorias. |
| `GET` | `/api/advogados` | Lista dados públicos de advogados com usuário ativo e e-mail confirmado (convite ou confirmação pendente ficam de fora); filtro opcional `categoria`. A página `/advogados/{slug}` usa esta lista e responde 404 para quem não aparece nela. |
| `GET` | `/api/posts` | Lista publicações públicas, com `page` e `per_page` (1–100). Traz `trecho` e `tempo_leitura`, sem `conteudo`. |
| `GET` | `/api/posts/{post}` | Detalhe de publicação pública. |
| `GET` | `/api/posts/{post}/anexos/{anexo}` | Visualiza anexo de publicação publicada. |
| `GET` | `/api/posts/{post}/anexos/{anexo}/download` | Baixa anexo de publicação publicada. |

## Rotas autenticadas

### Auditoria do sistema (somente `admin`)

| Método | Caminho | Descrição |
| --- | --- | --- |
| `GET` | `/api/activity-logs` | Lista movimentações com paginação `page`, `per_page` (1–100) e filtros opcionais `date` (dia `YYYY-MM-DD`), `from`, `to`, `module`, `event`, `actor` (nome) e `search` (registro). |

Cada item informa responsável, módulo, ação, registro relacionado, nomes dos campos alterados, IP, agente do navegador e horário. O histórico não guarda valores de senhas, documentos ou conteúdo dos casos.

São registrados eventos de criação, edição e exclusão em usuários, clientes, casos, compromissos e publicações, login/logout e mudanças de papéis e permissões. As consultas retornam os registros do mais recente para o mais antigo. A API não expõe operações para editar ou apagar o histórico.

Exemplo de consulta para ver todas as movimentações de um dia:

```http
GET /api/activity-logs?date=2026-10-28&per_page=25
Authorization: Bearer <token>
Accept: application/json
```

Os filtros podem ser combinados, por exemplo `?from=2026-10-01&to=2026-10-28&module=cases&event=updated&actor=Maria&search=contrato`. A resposta segue a paginação Laravel (`data`, `meta` e `links`); cada item inclui `actor_name`, `module`, `event`, `subject_label`, `changed_fields`, `ip_address` e `created_at`.

### Sessão e perfil

| Método | Caminho | Permissão/descrição |
| --- | --- | --- |
| `POST` | `/api/auth/logout` | Sanctum. Revoga a sessão atual e apaga o cookie. |
| `POST` | `/api/auth/refresh` | Sanctum. Troca a sessão atual por outra: em cookie ou em `data.token`, conforme a autenticação usada. |
| `GET` | `/api/profile` | Perfil do usuário autenticado. |
| `PUT` | `/api/profile` | Atualiza os dados permitidos do próprio perfil. Não aceita alteração de papel, ID ou perfil de outro usuário. `celular` (do usuário) só é aceito para administradores; os demais usam o celular do perfil de advogado ou funcionário. |
| `POST` | `/api/profile/foto` | Atualiza a própria foto (`foto_perfil`, imagem). |
| `PUT` | `/api/profile/password` | Altera a própria senha; consulte `UpdateProfilePasswordRequest`. |
| `GET` | `/api/profile/available-colors` | Retorna paleta e cores em uso, excluindo a do usuário autenticado. |
| `GET` | `/api/anexos/{anexo}/visualizar` | Visualiza anexo autorizado de caso, cliente ou publicação. |
| `GET` | `/api/anexos/{anexo}/download` | Baixa anexo autorizado de caso, cliente ou publicação. |

Logout e refresh usam a sessão da própria requisição; o corpo pode ser vazio.

### Usuários (somente `admin`)

| Método | Caminho | Permissão/descrição |
| --- | --- | --- |
| `GET` | `/api/users` | Lista usuários, exceto o usuário autenticado. Aceita `page`, `per_page` (1–100), `search` (nome, e-mail ou CPF) e `role` (`admin`, `advogado`, `funcionario`). Usuários desativados ficam de fora, a menos que se envie `desativados=1`; cada item traz `desativado_em`. |
| `POST` | `/api/users` | Cria usuário. `modo_senha` escolhe o acesso inicial: `convite` (padrão) envia o convite por e-mail para a pessoa definir a própria senha e recusa `password`; `definir` exige `password` e `password_confirmation` (mínimo 8, letras e números), grava a senha e envia um e-mail para confirmar o endereço (`meta.confirmacao_enviada`). Nos dois modos o login só funciona depois da confirmação do e-mail. Campos-base: `name`, `email`, `cpf`, `role`, `cor_perfil`; aceita objetos `endereco`, `funcionario` ou `advogado` conforme o papel e `permissions` (extras; `usuarios.*` responde `422` com `validation.permissions.notExtra`). `meta.convite_enviado` (modo `convite`) ou `meta.confirmacao_enviada` (modo `definir`) indica se o e-mail saiu. |
| `GET` | `/api/users/{user}` | Detalhe de usuário. |
| `PUT` | `/api/users/{user}` | Atualiza usuário; consulte `UpdateUserRequest`. Trocar o `email` de quem já confirmou grava `email_pendente` e envia confirmação ao novo endereço; o atual continua valendo até a confirmação. Enviar o e-mail atual cancela a troca. Com o convite ainda pendente, o e-mail é corrigido direto e o convite é reenviado. Trocar o próprio papel devolve `403` com `error_code: self_role_change`. Não aceita `password` (`422` com `validation.password.prohibited`): a senha só muda por `PUT /api/users/{user}/reset-password`, que encerra as sessões. |
| `POST` | `/api/users/{user}/reenviar-convite` | Reenvia o convite (convite pendente), a confirmação de e-mail (conta com senha definida pelo administrador e e-mail ainda não confirmado) ou a confirmação da troca de e-mail; o link anterior deixa de valer. `422` se não houver nada pendente ou se o usuário estiver desativado (`internal.users.deactivation.errors.inactive`). Limite: 1 por minuto por usuário (`429`). |
| `DELETE` | `/api/users/{user}` | Remove usuário. A própria conta devolve `403` com `error_code: self_deletion`; o último administrador devolve `422` com `error_code: last_admin`. Quem tem dados vinculados (compromissos, publicações, casos como advogado, histórico como autor ou sincronizações do DJEN iniciadas) devolve `422` com `error_code: user_has_data` e `message: internal.users.errors.hasData`; nesse caso, desative. |
| `POST` | `/api/users/{user}/desativar` | Desativa o usuário: bloqueia o login, encerra as sessões, invalida convite, confirmação, troca de e-mail e redefinição de senha pendentes e registra `user_deactivated` no histórico. Nada é apagado nem reatribuído. A própria conta devolve `422` com `error_code: self_deactivation`. |
| `POST` | `/api/users/{user}/reativar` | Reativa o usuário e registra `user_reactivated`. Links enviados antes da desativação continuam inválidos. |
| `GET` | `/api/users/{user}/responsabilidades` | `data.compromissos_futuros` (pendentes de hoje em diante, como responsável) e `data.casos_abertos` (status `aberto` ou `em_andamento`, como advogado). |
| `GET` | `/api/users/available-colors` | Paleta e cores usadas; query opcional `exclude_user_id`. |
| `POST` | `/api/users/{user}/foto` | Atualiza foto de usuário (`foto_perfil`). |
| `DELETE` | `/api/users/{user}/foto` | Remove foto de usuário. |
| `PUT` | `/api/users/{user}/reset-password` | Administrador redefine senha; corpo validado por `ResetUserPasswordRequest`. Encerra as sessões do usuário. Se o e-mail dele ainda não foi confirmado (por exemplo, convite pendente), o convite deixa de valer e um e-mail de confirmação é enviado; `meta.confirmacao_enviada` é `true`/`false` nesse caso e `null` quando o e-mail já estava confirmado. Senha do administrador errada responde `422` com `internal.users.resetPasswordModal.errors.adminPassword`; usuário desativado responde `422` com `error_code: user_deactivated`. |

### Controle de acesso (`permissoes.gerenciar`)

| Método | Caminho | Corpo/retorno |
| --- | --- | --- |
| `GET` | `/api/access-control/permissions` | Catálogo de permissões. Cada item traz `extra_allowed`: `false` nas permissões `usuarios.*`, que só o papel `admin` concede. |
| `GET` | `/api/access-control/roles` | Papéis e permissões associadas. |
| `GET` | `/api/access-control/roles/{role}/permissions` | Permissões do papel. |
| `PUT` | `/api/access-control/roles/{role}/permissions` | Sincroniza lista `permissions: string[]`. No papel `admin`, a lista precisa conter todas as permissões do catálogo; faltando qualquer uma, responde `422` com `errors.permissions: ["validation.permissions.adminLocked"]`. |
| `POST` | `/api/access-control/roles/{role}/permissions` | Adiciona `permission: string`. |
| `DELETE` | `/api/access-control/roles/{role}/permissions/{permission}` | Remove uma permissão do papel. Remover qualquer permissão do papel `admin` responde `422` com `errors.permission: ["validation.permissions.adminLocked"]`. |
| `GET` | `/api/access-control/users/{user}/permissions` | Permissões diretas do usuário. |
| `PUT` | `/api/access-control/users/{user}/permissions` | Sincroniza `permissions: string[]`. Permissões que o papel já concede são ignoradas; `usuarios.*` como extra responde `422` com `errors.permissions: ["validation.permissions.notExtra"]`. |
| `POST` | `/api/access-control/users/{user}/permissions` | Adiciona `permission: string`. Permissão que o papel já concede não é gravada como extra; `usuarios.*` responde `422` com `errors.permission: ["validation.permissions.notExtra"]`. |
| `DELETE` | `/api/access-control/users/{user}/permissions/{permission}` | Remove permissão direta do usuário. |

### Clientes

| Método | Caminho | Permissão/descrição |
| --- | --- | --- |
| `GET` | `/api/clientes` | `clientes.visualizar`; aceita `page`, `per_page` (1–100) e `search` (nome, e-mail ou CPF/CNPJ). `excluidos=1` lista os excluídos e exige `clientes.excluir`. |
| `POST` | `/api/clientes` | `clientes.criar`; campos definidos em `StoreClienteRequest`; aceita `foto_perfil` em multipart. |
| `GET` | `/api/clientes/{cliente}` | `clientes.visualizar`. |
| `PUT` | `/api/clientes/{cliente}` | `clientes.editar`; campos parciais definidos em `UpdateClienteRequest`. |
| `DELETE` | `/api/clientes/{cliente}` | `clientes.excluir`; pode ser desfeito. |
| `POST` | `/api/clientes/{cliente}/restaurar` | `clientes.excluir`; restaura um cliente excluído. |

### Casos

| Método | Caminho | Permissão/descrição |
| --- | --- | --- |
| `GET` | `/api/casos` | `casos.visualizar`; paginação `page`, `per_page` (1–100), busca `search` (título, número CNJ ou categoria), filtros `status`, `categoria_id`, `advogado_id` e `abertos=1` (status `aberto` ou `em_andamento`). `excluidos=1` lista os excluídos e exige `casos.excluir`. Cada item traz `advogado.desativado`. |
| `GET` | `/api/casos/responsaveis` | `casos.criar` ou `casos.editar`; lista `id` e `name` dos usuários ativos. `incluir={id}` acrescenta esse usuário mesmo desativado. |
| `POST` | `/api/casos` | `casos.criar`; campos em `StoreCasoRequest`; `advogado_id` de usuário desativado responde `422` com `validation.advogado_id.inactive` (na edição, manter o valor atual é aceito). Para anexos use multipart `anexos[]`; pode incluir `categorias[]` e `clientes[index][id/papel]`. |
| `GET` | `/api/casos/{caso}` | `casos.visualizar`. |
| `PUT` | `/api/casos/{caso}` | `casos.editar`; aceita os campos de atualização, `categorias[]`, `clientes[index][id/papel]` (substitui a lista), `anexos[]` e `anexos_remover[]`, tudo em uma única gravação. Campo opcional enviado vazio é limpo. |
| `DELETE` | `/api/casos/{caso}` | `casos.excluir`; pode ser desfeito. |
| `POST` | `/api/casos/{caso}/restaurar` | `casos.excluir`; restaura um caso excluído. |
| `POST` | `/api/casos/{caso}/clientes` | `casos.editar`; associa clientes usando `clientes: [{id, papel}]`. |
| `PUT` | `/api/casos/{caso}/clientes` | `casos.editar`; sincroniza a lista de clientes (a lista pode ser vazia). |
| `DELETE` | `/api/casos/{caso}/clientes/{cliente}` | `casos.editar`; desvincula cliente. |
| `GET` | `/api/casos/{caso}/anexos/{anexo}` | `casos.visualizar`; visualiza anexo protegido. |
| `GET` | `/api/casos/{caso}/anexos/{anexo}/download` | `casos.visualizar`; baixa anexo protegido. |
| `POST` | `/api/casos/{caso}/sincronizar-djen` | `djen.sincronizar`; limita a 6 solicitações por minuto. |

Status de caso: `aberto`, `em_andamento`, `encerrado`, `arquivado`. O status `encerrado` exige `data_encerramento` (`422` com `validation.data_encerramento.required`); casos encerrados sem data antes desta regra continuam editáveis. Papéis de cliente no caso: `autor`, `réu`, `interveniente`, `testemunha`.

### Compromissos

| Método | Caminho | Permissão/descrição |
| --- | --- | --- |
| `GET` | `/api/compromissos` | `compromissos.visualizar`; aceita `visao=pessoal`, `periodo=today|week|month|upcoming|overdue|all` (`upcoming`: de hoje em diante; `overdue`: pendentes com data ou hora vencida; `all`: todos, do mais novo ao mais antigo), `de` e `ate` (`YYYY-MM-DD`), `tipo`, `responsavel_id`, `status`, `page` e `per_page` (padrão e máximo 100). `criador.desativado` marca responsável desativado. |
| `GET` | `/api/compromissos/responsaveis` | `compromissos.criar` ou `compromissos.editar`; lista `id` e `name` dos usuários ativos. `incluir={id}` acrescenta esse usuário mesmo desativado, com `desativado: true`. |
| `POST` | `/api/compromissos` | `compromissos.criar`; requer `titulo`, `data`, `tipo`; aceita `descricao`, `hora`, `status`, `user_id` (responsável desativado responde `422` com `validation.user_id.inactive`; na edição, manter o atual é aceito), `anexo` (PDF, DOC, DOCX, JPG, JPEG ou PNG, até 10 MB) ou `starts_at`. |
| `GET` | `/api/compromissos/{compromisso}` | `compromissos.visualizar`. |
| `PUT` | `/api/compromissos/{compromisso}` | `compromissos.editar`; campos parciais equivalentes ao cadastro. A agenda é compartilhada: quem tem a permissão edita compromissos de qualquer responsável. |
| `DELETE` | `/api/compromissos/{compromisso}` | `compromissos.excluir`. |
| `GET` | `/api/compromissos/{compromisso}/anexo/visualizar` | `compromissos.visualizar`; transmite o arquivo privado. |
| `GET` | `/api/compromissos/{compromisso}/anexo/download` | `compromissos.visualizar`; baixa o arquivo privado. |

Tipos: `COMPROMISSO`, `LEMBRETE`, `AUDIENCIA`, `PRAZO`, `REUNIAO`. Status: `PENDENTE`, `CONCLUIDO`, `CANCELADO`. A passagem da data ou do horário não altera o status automaticamente: o compromisso permanece pendente até um usuário com a permissão `compromissos.editar` marcá-lo como concluído ou cancelado. Os lembretes WhatsApp são enviados somente ao usuário definido como responsável no compromisso. Responsável desativado não recebe lembretes no sistema nem no WhatsApp. `starts_at` é aceito em ISO 8601 e preenche `data` e `hora`.

### Publicações internas

Estas rotas são autenticadas e usam permissões `publicacoes.*`. Para leitura pública use `/api/posts`.

| Método | Caminho | Permissão/descrição |
| --- | --- | --- |
| `GET` | `/api/publicacoes` | `publicacoes.visualizar`; `page` e `per_page` (1–100). Traz `trecho` e `tempo_leitura`, sem `conteudo`. |
| `POST` | `/api/publicacoes` | `publicacoes.criar`; consulte `StorePublicacaoRequest`. |
| `GET` | `/api/publicacoes/{publicacao}` | `publicacoes.visualizar`. |
| `PUT` | `/api/publicacoes/{publicacao}` | `publicacoes.editar`; pode receber anexos e lista `anexos_remover`. |
| `DELETE` | `/api/publicacoes/{publicacao}` | `publicacoes.excluir`. |
| `GET` | `/api/publicacoes/{publicacao}/anexos` | `publicacoes.visualizar`; lista anexos da publicação proprietária. |
| `POST` | `/api/publicacoes/{publicacao}/anexos` | `publicacoes.editar`; upload `arquivo`. |
| `DELETE` | `/api/publicacoes/{publicacao}/anexos/{anexo}` | `publicacoes.editar`. |
| `POST` | `/api/publicacoes/{publicacao}/banner` | `publicacoes.editar`; upload de imagem `imagem`. |

Status: `rascunho`, `publicado`, `arquivado`. Limites e formatos de arquivos estão nos Form Requests e no controller.

### Notificações (sempre do usuário autenticado)

| Método | Caminho | Descrição |
| --- | --- | --- |
| `GET` | `/api/notificacoes` | Lista até 30 notificações recentes. Os lembretes são criados pelo agendador e ao gravar compromissos. |
| `PATCH` | `/api/notificacoes/{notificacao}/lida` | Marca uma notificação própria como lida. |
| `PATCH` | `/api/notificacoes/lidas` | Marca todas as notificações próprias como lidas. |
| `DELETE` | `/api/notificacoes` | Descarta notificações próprias, que deixam de aparecer; corpo opcional `ids: string[]`. Sem `ids`, descarta todas as próprias. |

### Integração WhatsApp (somente `admin`)

| Método | Caminho | Descrição |
| --- | --- | --- |
| `GET` | `/api/admin/whatsapp/settings` | Consulta se os lembretes automáticos estão ativos, o horário padrão `HH:MM` e as opções de conteúdo da mensagem. |
| `PUT` | `/api/admin/whatsapp/settings` | Atualiza `lembretes_ativos`, o horário padrão e os booleanos `mensagem.incluir_nome`, `incluir_tipo`, `incluir_data` e `incluir_hora`. Quando `lembretes_ativos` é `false`, novos lembretes não são enfileirados e jobs pendentes são marcados como pausados; envios já iniciados podem terminar. Reativar não envia os lembretes pausados; o envio manual de teste permanece disponível. |
| `GET` | `/api/admin/whatsapp/messages` | Lista os últimos 30 lembretes com status, destinatário e horários de envio, entrega ou leitura. Falhas trazem `erro_codigo` (`missing_phone`, `not_configured`, `send_failed` ou `user_inactive`, quando o responsável foi desativado antes do envio). |
| `POST` | `/api/admin/whatsapp/messages/{notificacao}/retry` | Reenfileira um lembrete com falha, se os lembretes estiverem ativos e o responsável tiver celular e estiver ativo. |
| `GET` | `/api/admin/whatsapp/status` | Estado da conexão Baileys, telefone pareado e `qr_pending` (verdadeiro quando há QR aguardando leitura). |
| `GET` | `/api/admin/whatsapp/qr` | QR temporário para parear a sessão; disponível enquanto o serviço aguarda leitura. |
| `POST` | `/api/admin/whatsapp/disconnect` | Desconecta o aparelho pareado; para voltar a enviar é preciso ler um novo QR. |
| `POST` | `/api/admin/whatsapp/test-message` | Envia uma mensagem de teste; corpo `phone` e `message` com o texto. O número segue a mesma regra dos lembretes; se for inválido, responde `422`. |

Os lembretes de compromisso do dia são enviados ao responsável por meio da fila `whatsapp`. O número usado é o celular do perfil (advogado ou funcionário); se estiver vazio, vale o `celular` do usuário, que só pode ser cadastrado para administradores (`POST/PUT /api/users` e `PUT /api/profile`; em outro papel a API responde `422` com `validation.celular.prohibited`). O horário padrão pode ser alterado na tela administrativa do WhatsApp; antes da primeira alteração, o sistema usa `COMPROMISSO_LEMBRETE_HORARIO` (padrão `07:00`). Configure também `BAILEYS_SERVICE_URL` e `BAILEYS_SERVICE_TOKEN` no Laravel e no processo Node em `backend/whatsapp`. Instruções para iniciar o serviço e parear a sessão estão em [`whatsapp/README.md`](../whatsapp/README.md).

Regra do número de WhatsApp: zeros à esquerda são removidos; números com 10 ou 11 dígitos (DDD + número) recebem o código 55; números com 12 ou 13 dígitos só são aceitos se começarem com 55; números estrangeiros precisam começar com `+`. Fora disso, o envio é recusado sem nova tentativa.

O processo Baileys envia confirmações de status para `POST /api/internal/whatsapp/delivery`, autenticado pelo mesmo token compartilhado, com `status` 1 (enviada ao servidor do WhatsApp), 2 (entregue no aparelho) ou 3 (lida, ou áudio/vídeo reproduzido). O serviço Node converte os códigos do Baileys (2, 3, 4 e 5) para esses valores e ignora os demais. Configure `BAILEYS_CALLBACK_URL` no ambiente Node se a API Laravel não estiver em `http://127.0.0.1:8000`.

### DJEN

| Método | Caminho | Permissão/descrição |
| --- | --- | --- |
| `GET` | `/api/comunicacoes-djen` | `djen.visualizar`; filtros: `por_pagina` (1–100), `caso_id`, `sigla_tribunal`, `data_inicio`, `data_fim`, `somente_nao_lidas`. |
| `GET` | `/api/comunicacoes-djen/{comunicacaoDjen}` | `djen.visualizar`. |
| `PATCH` | `/api/comunicacoes-djen/{comunicacaoDjen}/lida` | `djen.visualizar`; marca como lida. |
| `POST` | `/api/comunicacoes-djen/{comunicacaoDjen}/vincular` | `djen.vincular`; corpo `caso_id` UUID existente. |
| `POST` | `/api/casos/{caso}/sincronizar-djen` | `djen.sincronizar`; enfileira a sincronização do caso e retorna HTTP `202` com a execução criada. Uma execução pendente/em andamento existente é retornada com HTTP `200`. |
| `POST` | `/api/advogados/{advogado}/sincronizar-djen` | `djen.sincronizar`; enfileira a sincronização do advogado; advogado com usuário desativado responde `422` com `internal.djen.errors.lawyerInactive`; limita a 6 solicitações por minuto. |
| `GET` | `/api/djen-sync-runs/resumo` | `djen.sincronizar`; devolve `ultima_concluida` (alvo, `concluida_em`, `itens_criados`), `falhas` dos últimos 7 dias (alvo, `codigo`, `ocorrida_em`) e `em_andamento` (execuções na fila ou rodando). |
| `GET` | `/api/djen-sync-runs/{djenSyncRun}` | `djen.visualizar` ou `djen.sincronizar`; consulta progresso e resultado da execução. Somente o iniciador ou um administrador pode consultar. |

Listagem DJEN retorna `data.items` e `data.pagination` (`current_page`, `per_page`, `last_page`, `total`).

Cada comunicação traz `texto` (original do DJEN, muitas vezes em HTML) e `texto_limpo` (versão legível gerada na gravação; `null` nas comunicações antigas até rodar `php artisan djen:limpar-textos`).

As execuções têm status `queued`, `running`, `completed` ou `failed`, contadores de páginas/comunicações criadas/atualizadas e `last_error` quando falham. A primeira execução de um caso ou advogado, e a primeira depois de trocar o número do processo ou a OAB, busca os últimos `DJEN_BACKFILL_DAYS` dias (padrão 60). Após uma execução bem-sucedida, o próximo pedido usa o checkpoint concluído com sobreposição de três dias para capturar publicações atrasadas; a chave externa `djen_id` mantém a gravação idempotente. Os jobs usam a fila `djen`, com até três tentativas e espera progressiva. O padrão limita cada consulta a 20 páginas (`DJEN_MAX_PAGES`); acima disso, o período é dividido em partes menores e a busca continua. A execução só falha, sem avançar o checkpoint, se um único dia passar do limite.

Toda falha grava `error_code`: `geo_block` (403, servidor fora do Brasil), `http_error` (outro erro HTTP), `unavailable` (sem conexão), `page_limit` (um dia acima do limite), `lawyer_removed`, `expired` (execução parada na fila por mais de 24 horas ou rodando há mais de 2 horas, liberada para nova tentativa) ou `unknown`. 403, demais erros 4xx e limite de páginas falham na hora, sem novas tentativas; erros 5xx, 408, 425, 429 e falhas de conexão usam as tentativas do job. Na falha final, cada administrador ativo recebe a notificação `DJEN_SINCRONIZACAO_FALHOU` com `dados.motivo`, `dados.dia` e `dados.quantidade`: uma por motivo e por dia, cujo contador sobe a cada nova falha. Advogado removido não gera notificação.

Para processar os jobs, configure `QUEUE_CONNECTION=database`, aplique as migrations e mantenha um worker ativo, por exemplo `php artisan queue:work --queue=djen,whatsapp,default --tries=3 --timeout=1800`. O comando diário `php artisan djen:sincronizar` também apenas enfileira as execuções, e só quando `DJEN_SYNC_ENABLED=true`. Exemplos de Supervisor e do cron estão no `README.md` do backend.

## Exemplos

Os exemplos abaixo mostram o envelope JSON produzido pela API. Troque `{id}` pelos identificadores retornados e use `Authorization: Bearer <token>` nas operações protegidas.

### Clientes

#### `POST /api/clientes` — cadastrar cliente

Requer `clientes.criar`. Envie JSON para os campos textuais; para enviar `foto_perfil`, use `multipart/form-data`.

Entrada (`application/json`):

```json
{
  "name": "Ana Silva",
  "cpf_cnpj": "12345678901",
  "email": "ana.silva@example.com",
  "telefone": "+55 11 99999-1234",
  "data_nascimento": "1992-06-15",
  "endereco_id": null
}
```

Saída (`201 Created`):

```json
{
  "success": true,
  "message": null,
  "data": {
    "id": "8f5f4f87-5c84-4f57-a184-12213344abcd",
    "name": "Ana Silva",
    "cpf_cnpj": "12345678901",
    "email": "ana.silva@example.com",
    "telefone": "+55 11 99999-1234",
    "data_nascimento": "1992-06-15",
    "foto_perfil_url": null,
    "created_at": "28/10/2026 14:30"
  },
  "meta": null
}
```

#### `GET /api/clientes` — listar e buscar

Parâmetros opcionais: `page`, `per_page` (padrão `15`, máximo `100`) e `search`. A busca é feita no servidor e considera nome, e-mail e CPF/CNPJ.

Exemplo: `GET /api/clientes?page=1&per_page=10&search=ana`.

Saída resumida: `data` contém a página de clientes; `meta.total` informa quantos resultados correspondem à busca e `links` traz as URLs de paginação.

#### `GET /api/clientes/{cliente}` — consultar cliente

Resposta `200 OK`: envelope `success`, `message`, `data` e `meta`. `data` tem os campos do recurso de cliente e inclui `endereco` quando a relação foi carregada; um cliente sem endereço pode retornar `endereco: null`.

#### `PUT /api/clientes/{cliente}` — atualizar cliente

Requer `clientes.editar`. Envie somente os campos que deseja alterar. Exemplo:

```json
{
  "telefone": "+55 11 98888-4321",
  "data_nascimento": null
}
```

Retorna `200 OK` com o recurso atualizado em `data`, no mesmo formato de `GET /api/clientes/{cliente}`.

#### `DELETE /api/clientes/{cliente}` — remover cliente

Requer `clientes.excluir`. Retorna `200 OK`:

```json
{
  "success": true,
  "message": "Cliente removido com sucesso.",
  "data": null,
  "meta": null
}
```

### Casos

#### `POST /api/casos` — criar caso

Requer `casos.criar`. O exemplo sem arquivos pode ser enviado como JSON. Para anexos, envie `multipart/form-data` com cada arquivo em `anexos[]`.

Entrada:

```json
{
  "titulo": "Ação de cobrança",
  "numero_processo": "0000000-00.2026.8.26.0100",
  "descricao": "Cobrança contratual.",
  "status": "aberto",
  "data_abertura": "2026-10-28",
  "data_encerramento": null,
  "advogado_id": "0c2fecec-2e9c-4b42-8aca-267db77ce001",
  "categorias": [1],
  "clientes": [
    { "id": "8f5f4f87-5c84-4f57-a184-12213344abcd", "papel": "autor" }
  ]
}
```

Resposta (`201 Created`):

```json
{
  "success": true,
  "message": null,
  "data": {
    "id": "d010d37b-4485-42a4-a010-000000000001",
    "numero_processo": "00000000020268260100",
    "titulo": "Ação de cobrança",
    "descricao": "Cobrança contratual.",
    "status": "aberto",
    "data_abertura": "2026-10-28",
    "data_encerramento": null,
    "advogado": { "id": "0c2fecec-2e9c-4b42-8aca-267db77ce001", "name": "João Advogado" },
    "categorias": [{ "id": 1, "nome": "Direito Civil" }],
    "clientes": [{
      "id": "8f5f4f87-5c84-4f57-a184-12213344abcd",
      "name": "Ana Silva",
      "email": "ana.silva@example.com",
      "telefone": "+55 11 99999-1234",
      "papel": "autor"
    }],
    "anexos": [],
    "created_at": "2026-10-28 14:30:00",
    "updated_at": "2026-10-28 14:30:00"
  },
  "meta": null
}
```

Quando houver anexos, `data.anexos` inclui nome e URLs autenticadas de visualização e download.

### Compromissos

#### `POST /api/compromissos` — cadastrar compromisso

Requer `compromissos.criar`. Entrada JSON:

```json
{
  "titulo": "Reunião com cliente",
  "descricao": "Analisar documentos do caso.",
  "data": "2026-11-02",
  "hora": "14:30",
  "tipo": "REUNIAO",
  "status": "PENDENTE"
}
```

Resposta `200 OK`:

```json
{
  "success": true,
  "message": null,
  "data": {
    "id": "4b1eb141-310e-4ff9-a622-ef02003e3134",
    "titulo": "Reunião com cliente",
    "descricao": "Analisar documentos do caso.",
    "data": "2026-11-02",
    "hora": "14:30",
    "tipo": "REUNIAO",
    "status": "PENDENTE",
    "anexo": null,
    "criador": {
      "id": "0c2fecec-2e9c-4b42-8aca-267db77ce001",
      "nome": "João Advogado",
      "cor_perfil": "#3b82f6"
    },
    "can": { "update": true, "delete": true }
  },
  "meta": null
}
```

Para enviar um anexo, use `multipart/form-data` com o campo `anexo`. A URL retornada aponta para a rota autenticada de visualização do arquivo.

### Login

```bash
curl -X POST "$API_URL/api/auth/login" \
  -H 'Accept: application/json' -H 'Content-Type: application/json' \
  -d '{"identifier":"usuario@exemplo.com","password":"senha"}'
```

### Chamada autenticada

```bash
curl "$API_URL/api/casos?page=1&per_page=10&search=contrato" \
  -H 'Accept: application/json' \
  -H "Authorization: Bearer $TOKEN"
```

### Sincronização de clientes em um caso

```json
{
  "clientes": [
    { "id": "UUID-DO-CLIENTE", "papel": "autor" }
  ]
}
```

## Paginação e fontes do contrato

Use os parâmetros `page` e `per_page` e leia o total em `meta.total`. Limite atual de `per_page`: 100 nas listagens que aceitam paginação. `GET /api/notificacoes` é a exceção: não tem paginação e limita a lista a 30.

Para conferir as rotas instaladas no ambiente:

```bash
cd backend
php artisan route:list --path=api
```

Ao alterar rotas, validações, resources, permissões ou enums, atualize esta referência junto da implementação.
