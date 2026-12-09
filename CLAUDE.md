# Treino+

## Objetivo
App full-stack de treino de academia com IA: gera o plano semanal, registra cada série no modo treino,
mostra a evolução por exercício e sugere a carga do próximo treino. Alunos podem ter um personal trainer.
Projeto de portfólio: o README é a vitrine, `docs/DECISOES.md` guarda o porquê de cada escolha.

## Stack
- `api/`: Laravel 13 · PHP 8.3 · SQLite (PostgreSQL planejado para o deploy) · Google Gemini
- `web/`: React 19 · TypeScript · Vite · React Router
- GitHub Actions: Pint + testes (api), ESLint + build (web)

## Comandos
```bash
# api
cd api && composer install && cp .env.example .env && php artisan key:generate
php artisan migrate                      # ou: migrate:fresh --seeder=DemoSeeder (apaga o banco)
php artisan serve --port=8001
php artisan test
./vendor/bin/pint --test

# web (o Vite repassa /api para o Laravel)
cd web && npm install && npm run dev
npm run lint && npm run build
```

## Convenções já adotadas
- Contrato da API em inglês; sucesso em `{ "data": ... }` via API Resources; erro da IA em `{ "error": ... }`, validação em `{ "message", "errors" }`.
- Opções de formulário vêm dos enums do PHP por `/api/options`. Nada de lista duplicada no front.
- Permissão declarada na rota (`->can(...)`) e conferida por policy. Sem permissão = 404.
- Cada falha da IA é uma exceção própria em `app/Exceptions/Ai`. Sem `catch (\Throwable)` em volta da IA.
- A IA nunca decide um número sozinha: a regra em código manda, a IA ajusta dentro de limites.
- Testes nunca chamam o Gemini: `Http::fake()` + `Http::preventStrayRequests()`.
- Nada de código, dados ou referências da clínica/empregador. Projeto escrito do zero.

## Padrões técnicos (valem para código novo)

**Backend**
- Chamada externa com timeout explícito; falha do terceiro não derruba a ação principal.
- Integração externa atrás de serviço/interface trocável.
- Controller fino: FormRequest → Action/Service → API Resource. Regra de negócio e montagem de prompt fora do controller.
- `env()` só em `config/`, sempre com padrão. Status e tipos como Backed Enum.
- Erro para o cliente é mensagem genérica; detalhe vai para `report($e)`.
- Banco só por migrations; seeders com dados fictícios.
- Teste de feature para todo endpoint novo (sucesso, 422, falha do serviço externo).

**Frontend**
- TypeScript strict, zero `any`.
- Chamadas HTTP só em `src/api.ts`; página não faz `fetch` direto.
- Estados explícitos em toda tela: carregando, vazio, erro.

## Pendências conhecidas (refactor)
- Mover `buildPrompt`/`normalize` do `PlanController` para um serviço `PlanGenerator`.
- Testes no front (Vitest + Testing Library) e rodar no CI.
- Buscar dados com TanStack Query em vez de `useEffect` + `useState`.
- Nomes do código do front em inglês, como a API.
