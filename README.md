# Treino+ 🏋️

Aplicação full-stack que monta e adapta treinos de academia com **IA**, com agenda de sessões e acompanhamento de progresso. Você informa seu objetivo, os dias da semana em que vai treinar, seu nível e o equipamento disponível — e a IA gera um plano de treino semanal estruturado.

> Projeto pessoal de portfólio, em desenvolvimento ativo.

<!-- Salve suas capturas em docs/screenshot-1.png e docs/screenshot-2.png -->
![Treino+ — onboarding](docs/screenshot-1.png)
![Treino+ — treino gerado](docs/screenshot-2.png)

---

## ✨ Funcionalidades

- **Onboarding** — objetivo (hipertrofia, força, emagrecimento, condicionamento), dias por semana, nível e equipamento.
- **Dias da semana** — você escolhe em quais dias treina; a IA distribui os grupos musculares evitando repetir o mesmo grupo em dias consecutivos.
- **Geração de treino com IA** — a partir dos parâmetros, o Google Gemini monta um plano semanal (dias, foco, exercícios, séries, repetições e descanso) em JSON estruturado.
- **Meus treinos** — salve os planos gerados, abra e exclua depois (SQLite).
- **Hoje** — a tela inicial mostra o treino do dia do plano em uso, a um toque de começar (ou o próximo treino, em dia de descanso).
- **Progresso** — gráfico da evolução de cada exercício: carga máxima, 1RM estimado, volume ou reps (peso do corpo), com tabela dos valores.
- **Plano em uso** — entre vários planos salvos, você escolhe qual está seguindo.
- **Modo treino** — tela focada num dia só, pensada pro celular. Registre carga e reps de cada série; os campos já vêm preenchidos com a série anterior ou com o último treino, então na maioria das vezes é só tocar no ✓. Completou as séries, o exercício é marcado como feito.

### Roadmap

- [x] Onboarding + geração do treino com IA
- [x] Salvar o treino (persistência em banco) + dias da semana
- [ ] Agenda de sessões (calendário)
- [x] Registro de treino realizado (carga/reps por série)
- [x] Acompanhamento de progresso
- [ ] IA adaptar a progressão de carga com base no histórico

---

## 🧱 Stack

**Frontend:** React 19 · Vite · TypeScript · React Router
**Backend:** Laravel 12 · PHP 8.3
**Banco:** SQLite
**IA:** Google Gemini (API Generative Language)

---

## 🏗️ Arquitetura

```
React (form)  ──POST /api/plan/generate──▶  Laravel  ──▶  GeminiService  ──▶  Google Gemini
     ▲                                                                              │
     └──────────────────────  plano em JSON  ◀──────────────────────────────────────┘

React ("Salvar")  ──POST /api/plans──▶  Laravel (valida + transação)  ──▶  SQLite
```

Endpoints:

| Método | Rota | O que faz |
|---|---|---|
| POST | `/api/plan/generate` | Gera um plano com a IA (não grava) |
| GET | `/api/plans` | Lista os planos salvos |
| POST | `/api/plans` | Salva um plano |
| GET | `/api/plans/{id}` | Plano completo, com dias e exercícios |
| DELETE | `/api/plans/{id}` | Exclui o plano (dias e exercícios em cascata) |
| POST | `/api/plans/{id}/activate` | Define o plano em uso (o que a tela Hoje mostra) |
| POST | `/api/plan-days/{id}/sessions` | Começa ou retoma o treino de um dia numa data |
| GET | `/api/sessions/{id}` | Sessão com os exercícios e o que já foi feito |
| PATCH | `/api/sessions/{id}/exercises/{id}` | Marca/desmarca um exercício como feito |
| PUT | `/api/sessions/{id}/exercises/{id}/sets/{n}` | Registra ou corrige a série *n* (carga e reps) |
| DELETE | `/api/sessions/{id}/exercises/{id}/sets/{n}` | Apaga a série *n* |
| GET | `/api/progress` | Evolução dos exercícios do plano em uso (um ponto por treino) |

Telas (React Router):

| Rota | Tela |
|---|---|
| `/` | Hoje — o treino do dia do plano em uso |
| `/treinos` | Meus treinos |
| `/treinos/novo` | Formulário → revisão → salvar |
| `/treinos/:id` | O plano, com "Treinar" em cada dia |
| `/sessoes/:id` | Modo treino |
| `/progresso` | Evolução por exercício |

Modelo de dados:

```
workout_plans 1─N plan_days 1─N plan_exercises        (o plano: modelo que se repete)
                      │
                      1─N workout_sessions 1─N session_exercises 1─N session_sets
                          (o que de fato foi feito, por data — até a carga e as reps de cada série)
```

Decisões de projeto:

- **A chamada à IA passa pelo backend, nunca pelo frontend.** A chave da API fica no `.env` do Laravel — se o React chamasse o Gemini direto, a chave ficaria exposta no navegador.
- **`GeminiService` isolado do controller** — a lógica de "como falar com a IA" fica separada da requisição (responsabilidade única, fácil de testar e de trocar o provedor).
- **Validação no controller** — a entrada do formulário é validada antes de chegar na IA.
- **Modelo configurável por variável de ambiente** (`GEMINI_MODEL`) — trocar de modelo é uma linha, sem mexer no código.
- **`responseMimeType: application/json`** — força a IA a responder em JSON estruturado, consumido diretamente pelo front.
- **A saída da IA é validada antes de chegar ao front** — JSON válido não significa JSON no formato certo. Se a IA devolver um dia a menos ou um campo faltando, o back recusa em vez de propagar lixo.
- **Tabelas normalizadas, não uma coluna JSON** — o registro de treino realizado (próximo passo) precisa apontar para um exercício específico via chave estrangeira.
- **Dia da semana atribuído pelo código, não pela IA** — regra determinística não precisa de modelo de linguagem.
- **"Salvar" valida tudo de novo** — o plano volta do navegador, e o back não confia no que vem do cliente. A gravação é feita numa transação (tudo ou nada).
- **API Resource separa o banco do contrato JSON** — colunas em inglês, API em português; renomear uma coluna não quebra o front.
- **Plano ≠ sessão** — o plano é o modelo semanal; a sessão é o treino de uma data. "Feito" é da sessão, não do exercício do plano (senão ficaria marcado para sempre).
- **Snapshot no histórico** — a sessão copia nome, séries e reps do exercício e a chave para o plano é `nullOnDelete`: excluir ou mudar o plano não apaga nem altera o que já foi treinado.
- **Iniciar sessão é idempotente** — mesmo dia + mesma data devolve a mesma sessão (índice único no banco). "Treinar hoje" também serve para continuar.
- **A data vem do cliente** — o servidor roda em UTC; às 22h em São Paulo já é "amanhã" lá.
- **Check otimista** — o checkbox muda na hora e desfaz se o back falhar.
- **Um único plano ativo, garantido pelo banco** — índice único *parcial* (`WHERE is_active = 1`): vários planos inativos, nunca dois ativos, mesmo se algo passar por fora do código.
- **Telas com URL própria (React Router), não abas em estado** — voltar e F5 funcionam, e o modo treino sobrevive ao celular recarregar a página.
- **Rascunho da revisão no `sessionStorage`** — um F5 antes de salvar não perde o treino gerado (nem a cota gasta).
- **Registro por série, não por exercício** — a queda de reps entre as séries é o melhor sinal de que a carga está no limite; é esse dado que a IA vai usar para sugerir progressão.
- **Salvar série é um `PUT` idempotente** — o número da série está na URL; reenviar (wifi ruim, clique duplo) atualiza a mesma série em vez de duplicar. Índice único no banco garante.
- **"Último treino" numa consulta só** — o histórico de todos os exercícios da sessão vem numa query (não uma por exercício): a tela faz o mesmo número de consultas com 2 ou com 8 exercícios.
- **1RM estimado (fórmula de Epley) além da carga máxima** — carga máxima não mostra o progresso de fazer mais reps com o mesmo peso; o 1RM estimado mostra. Calculado só com séries de 1 a 12 reps, onde a fórmula é confiável.
- **Uma métrica por vez no gráfico** — kg e "kg × reps" em escalas diferentes no mesmo gráfico confundem; a pessoa troca a métrica num botão.
- **Gráfico em SVG feito à mão, sem biblioteca** — é uma linha só; uma dependência de ~100 kB não se paga. Eixo X em tempo real (semanas sem treino aparecem como vão), tooltip por proximidade (não precisa acertar o ponto) e tabela como alternativa acessível.
- **Carga em `decimal`, não `float`** — 32,5 kg volta 32,5. No front, aceita vírgula ou ponto.
- **Retry só em 503, nunca em 429** — 503 é sobrecarga momentânea; 429 é cota estourada, repetir só desperdiça.

### Limitações conhecidas

- **Sem autenticação ainda** — todos os planos salvos são visíveis para qualquer usuário da instância. Login está planejado antes do deploy.

---

## 🚀 Como rodar localmente

### Pré-requisitos
- PHP 8.3+ e [Composer](https://getcomposer.org)
- [Node.js](https://nodejs.org) 18+
- Uma chave de API do Google Gemini ([Google AI Studio](https://aistudio.google.com/apikey) — gratuito)

### Backend (`api/`)
```bash
cd api
composer install
cp .env.example .env
php artisan key:generate
```
Adicione ao final do `.env`:
```
GEMINI_API_KEY=sua_chave_aqui
GEMINI_MODEL=gemini-3.5-flash-lite
```
Crie as tabelas e suba o servidor:
```bash
php artisan migrate
php artisan serve --port=8001
```

### Frontend (`web/`)
```bash
cd web
npm install
npm run dev
```

Acesse o endereço que o Vite mostrar (ex.: `http://localhost:5173`), preencha o formulário e gere seu treino.

---

## 🧪 Testes

```bash
cd api
php artisan test
```

Os testes não chamam o Gemini de verdade: `Http::fake()` simula as respostas da IA (incluindo formato inválido e cota estourada) e `Http::preventStrayRequests()` garante que nenhuma requisição real escape. O banco de teste é SQLite em memória, recriado a cada teste.

---

## 📄 Licença

Projeto de estudo/portfólio, livre para fins educacionais.
