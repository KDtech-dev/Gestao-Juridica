# Sistema de Gestão para Advocacia

Plataforma web para gestão administrativa de escritórios de advocacia, com área pública institucional, autenticação por perfil e módulos internos para clientes, publicações, agenda/compromissos e notificações.

O projeto está organizado como um monorepo com:

- `backend/`: API REST em Laravel 12.
- `frontend/`: aplicação web em Next.js 16.

## Sumário

- [Visão geral](#visão-geral)
- [Funcionalidades](#funcionalidades)
- [Tecnologias](#tecnologias)
- [Arquitetura](#arquitetura)
- [Pré-requisitos](#pré-requisitos)
- [Configuração e execução](#configuração-e-execução)
- [Documentação da API](#documentação-da-api)
- [Documentação adicional](#documentação-adicional)

## Visão geral

O sistema atende dois contextos principais:

1. **Site público do escritório**: página inicial, publicações/artigos jurídicos e perfis públicos individuais de advogados.
2. **Dashboard interno**: autenticação, gestão de clientes, agenda, compromissos, publicações, notificações e áreas administrativas.

A autenticação é feita pela API Laravel usando Laravel Sanctum. O frontend armazena o token no navegador e envia as requisições autenticadas com `Authorization: Bearer <token>`.

## Funcionalidades

### Área pública

- Página institucional com apresentação do escritório.
- Listagem de publicações públicas.
- Página de detalhe de publicação.
- Perfis públicos individuais de advogados.
- Suporte a internacionalização base (`pt`, `en`, `es`).

### Área autenticada

- Login com CPF ou e-mail.
- Redirecionamento por perfil de usuário.
- Gestão de clientes.
- Gestão de publicações com status:
  - `rascunho`
  - `publicado`
  - `arquivado`
- Categorias jurídicas para classificar casos e publicações.
- Agenda de compromissos.
- Notificações de compromissos do dia/semana.
- Consulta e sincronização de comunicações DJEN por caso e advogado, processadas em fila com estado e checkpoint incremental.
- Layout administrativo com sidebar, header, tema e toast.
- Telas administrativas para usuários e equipe no frontend.
- Auditoria de movimentações acessível a administradores em `/admin/logs`, com filtros por dia, módulo, ação, responsável e registro.

### Perfis de acesso

O backend trabalha com os papéis:

- `admin`
- `advogado`
- `funcionario`

O histórico administrativo registra criação, edição e exclusão de registros dos módulos principais, entradas e saídas de sessão e mudanças de papel e permissões. Ele armazena os nomes dos campos alterados, sem guardar valores de campos sensíveis. A tabela `activity_logs` é criada pelas migrations do backend.

## Tecnologias

### Backend

- PHP `^8.3`
- Laravel `^12.0`
- Laravel Sanctum `^4.3`
- Laravel Reverb `^1.10`
- Spatie Laravel Permission `^7.2`
- PHPUnit `^11.5`
- Laravel Pint
- Banco relacional via Eloquent: MySQL
### Frontend

- Next.js `^16.5.2`
- React `19.2.4`
- TypeScript `^5`
- Material UI `^7.3`
- MUI X Date Pickers `^9.2`
- Axios `^1.22`
- React Hook Form `^7.75`
- Zod `^4.6`
- next-intl `^4.11`
- Tailwind CSS `^4`
- ESLint `^9`
- Prettier `^3.8`

## Arquitetura

```text
Browser
  |
  | Next.js App Router
  | - páginas públicas
  | - dashboard protegido
  | - rewrites /api e /sanctum
  v
Laravel API
  | - Sanctum
  | - Spatie roles
  | - services/resources/requests
  v
Banco de dados
  | - users
  | - roles/permissions
  | - publicacoes
  | - categorias
  | - anexos
  | - compromissos
  | - notificacoes
  | - casos
```

Fluxo principal de autenticação:

1. Usuário acessa `/login`.
2. Frontend envia `POST /api/auth/login` com CPF/e-mail e senha.
3. Backend valida as credenciais e devolve a sessão em um cookie `HttpOnly` (`gj_sessao`), que o JavaScript da página não consegue ler.
4. O navegador envia o cookie nas requisições seguintes; as que gravam dados exigem também o cabeçalho `X-Requested-With`.
5. Sem "lembrar de mim", a sessão termina ao fechar o navegador ou após `SESSAO_HORAS_SEM_LEMBRAR` horas; com ela, vale `SANCTUM_EXPIRATION`. Sair encerra a sessão no servidor.

Clientes fora do navegador recebem o token no login e enviam `Authorization: Bearer <token>`.

## Pré-requisitos

Instale na máquina:

- PHP 8.3 ou superior.
- Composer.
- Node.js compatível com Next.js 16.
- npm.
- MySQL/MariaDB, caso use `DB_CONNECTION=mysql`.
- Extensões PHP comuns do Laravel, como `pdo`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `json`, `fileinfo`.

## Configuração e execução

### 1. Clonar o projeto

```bash
git clone git@github.com:KDtech-dev/Gestao-Juridica.git
cd Gestao-Juridica
```
### Backend

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
```
O `.env.example` está configurado para MySQL. Para usar SQLite, selecione `DB_CONNECTION=sqlite` no `.env` e crie o arquivo antes de executar as migrations:

```bash
touch database/database.sqlite
```

Para MySQL, configure as credenciais e não crie o arquivo SQLite.

Depois rode as migrations e os seeders. Os seeders criam só os papéis/permissões e as categorias; o repositório não traz usuários, clientes nem outros dados de pessoas:

```bash
php artisan migrate --seed
php artisan storage:link
```

O banner padrão das publicações sem imagem própria já vem no repositório (`backend/public/images/publicacao-default.jpg` e `frontend/public/images/publicacao-default.jpg`); não há arquivo para copiar. Instalações antigas que copiaram `storage/app/public/publicacoes/default-publication.png` podem manter a cópia: publicações que ainda apontam para esse caminho passam a usar o banner padrão, e trocar ou excluir uma delas não apaga o arquivo compartilhado.

Crie o primeiro administrador (o e-mail já fica verificado e a senha é pedida sem aparecer na tela):

```bash
php artisan usuarios:criar-admin
```

Também é possível passar os dados em opções: `php artisan usuarios:criar-admin --name="Nome Completo" --email=pessoa@dominio.com --cpf=00000000000`. A senha é sempre pedida no terminal.

Os demais usuários são criados pela tela de usuários. O sistema envia um convite por e-mail e a própria pessoa define a senha em `/definir-senha`; o link vale 72 horas e só pode ser usado uma vez. Por isso, antes de cadastrar usuários, configure no `.env`:

- `APP_NAME`: nome exibido nos e-mails (padrão `Central Jurídico`);
- `FRONTEND_URL`: endereço do frontend usado nos links dos e-mails;
- `MAIL_MAILER`, `MAIL_FROM_ADDRESS` e `MAIL_FROM_NAME`: envio de e-mail. O `.env.example` usa o Resend (`MAIL_MAILER=resend`), que exige `RESEND_API_KEY`; com SMTP, use `MAIL_MAILER=smtp` e preencha `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME` e `MAIL_PASSWORD`.

Em desenvolvimento, `MAIL_MAILER=log` grava os e-mails em `storage/logs/laravel.log`, de onde dá para copiar o link do convite.

### Frontend

Em outro terminal, instale e inicie:

```bash
cd frontend
npm install
npm run dev
```

Se `NEXT_PUBLIC_API_URL` não for definido, o Next usa rewrites locais para encaminhar `/api/*` e `/sanctum/*` para `http://127.0.0.1:8000`.

API disponível em `http://127.0.0.1:8000`; frontend em `http://localhost:3000`.

## Documentação da API

A referência dos endpoints, autenticação, permissões, parâmetros e formatos está em [backend/docs/API.md](backend/docs/API.md). A mesma referência é exibida pelo backend em [http://localhost:8000/api/docs/](http://localhost:8000/api/docs/) depois de iniciar a API. A documentação da organização e operação do backend está em [backend/README.md](backend/README.md).

Na página, abra os accordions por grupo e depois a operação desejada para ver método, caminho, permissão, parâmetros e exemplos de entrada/saída. Para testar uma rota protegida, faça login em `POST /api/auth/login` e use o token retornado no cabeçalho `Authorization: Bearer <token>` via Postman, curl ou outro cliente HTTP. A página é uma referência de leitura; as chamadas não são executadas nela.

## Documentação adicional

- [Perfis públicos de advogados](docs/perfis-publicos-advogados.md)
- [Produção: serviços, agendador, variáveis e backups](backend/README.md#produção-checklist-do-servidor)

## Verificações

Os testes de integração do backend usam SQLite em memória; instale/habilite a extensão `pdo_sqlite` do PHP para executá-los. Na raiz do projeto:

```bash
cd backend && php artisan test
cd ../frontend && npm run typecheck && npm run lint && npm run build
```

O CI do GitHub (`.github/workflows/ci.yml`) roda essas mesmas verificações a cada push e pull request na `main`.

Traduções: as chaves novas entram só em `frontend/src/messages/pt.json`; o `en.json` e o `es.json` usam o pt como reserva, então uma chave sem tradução aparece em português, nunca como chave crua. Para listar o que falta traduzir:

```bash
cd frontend && npm run i18n:faltando
```

O backend inclui testes de autorização, filtros e privacidade da trilha de movimentações, além dos testes existentes para perfil, publicações e downloads. O frontend ainda não tem um framework de testes de componentes; `typecheck`, `lint` e `build` verificam tipos, regras estáticas e compilação.

## Autoria

**KD Tech**

## Licença

Este projeto está licenciado sob a licença MIT. Consulte o arquivo [LICENSE](LICENSE). Copyright © 2026 KD Tech.
