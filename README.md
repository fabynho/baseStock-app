# BaseStock

Sistema web para controle de estoque de pisos por metro quadrado (`m²`), desenvolvido em Laravel e Vue.js.

O BaseStock reúne cadastro de produtos e pessoas, compras, vendas, entregas, devoluções, avarias, ajustes de estoque e histórico completo de movimentações. Cada alteração de saldo é registrada em um Kardex imutável.

## Funcionalidades

- Dashboard com estoque físico, comprometido e disponível
- Cadastro e pesquisa de pisos
- Controle de estoque mínimo e alertas de baixa quantidade
- Compras de fornecedores
- Devoluções de clientes, vinculadas ou não a uma venda
- Vendas com entrega futura, retirada posterior ou retirada imediata
- Fila de entregas e confirmações de saída
- Cancelamento de vendas pendentes
- Registro de avarias
- Ajustes manuais restritos a administradores
- Kardex com filtros por piso, tipo, documento e período
- Usuários ativos/inativos e perfis de administrador ou usuário
- Autenticação, senha, verificação em dois fatores e passkeys

## Regras de estoque

O estoque é dividido em duas informações:

```text
Estoque disponível = estoque físico - estoque comprometido
```

- Compras e devoluções aumentam o estoque físico.
- Vendas com entrega ou retirada posterior reservam estoque, aumentando o comprometido.
- Retiradas imediatas baixam diretamente o estoque físico.
- Entregas confirmadas baixam o físico e liberam a reserva.
- Cancelamentos liberam a reserva sem alterar o físico.
- Quebras e avarias são baixas físicas.
- Ajustes manuais são exclusivos de administradores.

As operações executam em transações com bloqueio dos pisos envolvidos. Os cálculos usam aritmética decimal com escala de quatro casas, e todas as movimentações são geradas pelo `StockService`.

Uma venda pode ultrapassar o estoque disponível mediante confirmação explícita, mas não pode ultrapassar o estoque físico nas operações que exigem baixa física. A regra é aplicada também nas edições, entregas e cancelamentos.

## Stack tecnológica

- PHP 8.3+
- Laravel 13
- Laravel Fortify
- Inertia.js 3
- Vue 3
- TypeScript
- Tailwind CSS 4
- Vite / Vite Plus
- SQLite por padrão
- Pest para testes
- PHPStan e Laravel Pint para análise e formatação

## Estrutura resumida

```text
app/
  Enums/       Estados e tipos do domínio
  Http/        Controllers, middleware, requests e resources
  Models/      Entidades Eloquent
  Services/    Regras centralizadas de estoque
database/
  migrations/  Estrutura do banco
  seeders/     Dados iniciais
resources/js/
  components/  Componentes Vue reutilizáveis
  pages/       Páginas renderizadas pelo Inertia
  layouts/     Layouts da aplicação
routes/
  stock.php    Rotas do domínio de estoque
tests/
  Feature/     Testes de fluxos e integrações
  Unit/        Testes unitários
```

## Pré-requisitos

- PHP 8.3 ou superior
- Composer
- Node.js
- npm
- Extensões PHP exigidas pelo Laravel
- SQLite com a extensão PDO SQLite habilitada

No Windows, os comandos abaixo podem ser executados no PowerShell.

## Instalação

Clone o projeto e acesse a pasta:

```powershell
git clone <url-do-repositorio>
cd baseStock-app
```

Instale as dependências PHP e JavaScript:

```powershell
composer install
npm install
```

Crie o arquivo de ambiente e a chave da aplicação:

```powershell
Copy-Item .env.example .env
php artisan key:generate
```

Crie o banco SQLite se ele ainda não existir:

```powershell
New-Item -ItemType File -Path database/database.sqlite -Force
```

Execute as migrations e crie o usuário administrador inicial:

```powershell
php artisan migrate
php artisan db:seed
```

As credenciais do administrador são definidas em `.env` pelas variáveis `ADMIN_EMAIL` e `ADMIN_PASSWORD`.

```dotenv
ADMIN_EMAIL=admin@basestock.local
ADMIN_PASSWORD=12345678
```

> Altere a senha padrão antes de usar o sistema em produção.

## Execução local

Inicie a aplicação completa em modo de desenvolvimento:

```powershell
composer run dev
```

Esse comando inicia:

- servidor Laravel
- worker da fila
- servidor de desenvolvimento do Vite

Por padrão, acesse `http://localhost:8000`.

Também é possível iniciar os processos separadamente:

```powershell
php artisan serve
npm run dev
php artisan queue:listen --tries=1
```

## Comandos úteis

Compilar os assets para produção:

```powershell
npm run build
```

Executar verificação de frontend:

```powershell
npm run check
npm run types:check
```

Aplicar a formatação PHP:

```powershell
composer lint
```

Verificar a formatação PHP sem alterar arquivos:

```powershell
composer lint:check
```

Executar análise PHPStan:

```powershell
composer types:check
```

Executar todos os testes:

```powershell
php artisan test
```

Executar o conjunto completo usado no projeto:

```powershell
composer run ci:check
```

## Testes

Os testes usam um banco SQLite em memória configurado em `phpunit.xml`.

Os principais cenários cobertos são:

- entradas por compra e devolução
- reserva e atualização de vendas
- confirmação de entrega
- cancelamento
- avaria e ajuste manual
- bloqueios por estoque físico insuficiente
- confirmação de vendas acima do disponível
- cálculo de cobertura e falta de estoque
- Kardex imutável

## Banco de dados

Por padrão, o projeto usa SQLite e o arquivo está em `database/database.sqlite`.

Para usar outro banco compatível com Laravel, altere as variáveis `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` e `DB_PASSWORD` em `.env` e execute novamente:

```powershell
php artisan migrate
```
