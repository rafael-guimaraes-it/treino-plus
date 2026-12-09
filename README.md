# Treino+ 🏋️

[![CI](https://github.com/rafael-guimaraes-it/treino-plus/actions/workflows/ci.yml/badge.svg)](https://github.com/rafael-guimaraes-it/treino-plus/actions/workflows/ci.yml)

App full-stack de treino de academia com **IA**: gera o plano semanal a partir do seu objetivo, registra cada série no celular durante o treino, mostra a evolução de cada exercício e **sugere a carga do próximo treino** a partir do seu histórico. Alunos podem ter um **personal trainer**, que acompanha e ajusta os planos deles.

> Projeto pessoal de portfólio · React + TypeScript · Laravel 13 · Google Gemini · 126 testes

![Demonstração do Treino+: modo treino com sugestão de carga da IA, recorde na hora e resumo do treino concluído](docs/treino-plus-demo.gif)

**Demonstração completa (2 min):**

https://github.com/user-attachments/assets/e458c554-6126-42f7-a739-e83e2765dc05

<table>
  <tr>
    <td align="center" valign="top"><img src="docs/1-hoje.png" width="250" alt="Tela Hoje: o treino do dia com o botão Treinar agora"><br><sub><b>Hoje</b>: o treino do dia a um toque</sub></td>
    <td align="center" valign="top"><img src="docs/2-treino.png" width="250" alt="Modo treino: carga e reps por série, com aviso de recorde"><br><sub><b>Modo treino</b>: carga × reps por série, recorde na hora</sub></td>
    <td align="center" valign="top"><img src="docs/3-concluido.png" width="250" alt="Treino concluído com resumo: volume, recordes e sequência de semanas"><br><sub><b>Treino concluído</b>: resumo, recordes e sequência</sub></td>
  </tr>
  <tr>
    <td align="center" valign="top"><img src="docs/4-progresso.png" width="250" alt="Gráfico de evolução da carga no supino"><br><sub><b>Progresso</b>: evolução por exercício</sub></td>
    <td align="center" valign="top"><img src="docs/6-plano.png" width="250" alt="Plano com autoria e aviso de que o personal está editando"><br><sub><b>Plano</b>: quem montou e quem está editando agora</sub></td>
    <td align="center" valign="top"><img src="docs/7-editor.png" width="250" alt="Personal editando o plano de um aluno"><br><sub><b>Editor</b>: o personal ajustando o plano do aluno</sub></td>
  </tr>
  <tr>
    <td align="center" valign="top"><img src="docs/8-alunos.png" width="250" alt="Lista de alunos do personal com plano em uso e último treino"><br><sub><b>Alunos</b>: a visão do personal</sub></td>
    <td align="center" valign="top"><img src="docs/9-confirmar.png" width="250" alt="Aluno confirmando com quem vai compartilhar os dados"><br><sub><b>Vínculo</b>: o aluno confere antes de compartilhar</sub></td>
    <td align="center" valign="top"><img src="docs/5-novo.png" width="250" alt="Formulário de novo treino com objetivo, nível, equipamento e dias"><br><sub><b>Novo treino</b>: a IA monta o plano</sub></td>
  </tr>
</table>

<sub>Prints do app rodando com os dados de demonstração (`DemoSeeder`, ver abaixo).</sub>

---

## ✨ O que ele faz

- **Gera o plano com IA.** Você escolhe objetivo, nível, equipamento e os dias da semana; o Gemini monta o plano evitando o mesmo grupo muscular em dias seguidos. Você revisa antes de salvar.
- **Modo treino, pensado pro celular.** Carga × reps de cada série, com os campos já preenchidos (série anterior, sugestão ou último treino): quase sempre é só tocar no ✓.
- **Sugere a carga do próximo treino** a partir dos últimos treinos, com o motivo em uma frase.
- **Comemora o que é de verdade:** recorde pessoal na hora, "pronto pra subir" ao bater o topo da faixa, resumo ao concluir o treino e sequência de semanas cumprindo o plano.
- **Progresso** por exercício: carga máxima, 1RM estimado, volume ou reps.
- **Editor de plano**, com a **opinião da IA** sobre a edição (músculo sobrecarregado, exercício que repete o trabalho de outro, mesmo músculo em dias seguidos).
- **Personal trainer, com aprovação.** O cadastro de personal fica pendente até ser aprovado. O aluno entra com o código de convite, confere o nome do personal e confirma. O personal acompanha os alunos, monta planos com a IA e edita os planos deles; o plano mostra quem montou, quem editou e quem está editando agora.

## 🔎 Destaques técnicos

1. **A IA nunca tem a palavra final sobre um número.** A carga sugerida sai de uma regra de progressão em código; a IA pode ajustar dentro de limites (+10% / −15%) e explica o porquê. Fora dos limites, com erro ou com a cota estourada, vale a regra.
2. **Toda saída da IA é validada.** `responseMimeType: application/json` garante JSON, não o formato certo: o plano gerado passa pela mesma validação de um plano vindo do navegador.
3. **Regras de negócio garantidas pelo banco:** um plano ativo por usuário (índice único *parcial*), uma série por número (`PUT` idempotente), uma sessão por dia e data.
4. **Histórico que não se perde.** A sessão guarda um *snapshot* do exercício, e editar o plano atualiza os exercícios **no lugar** (mesmo id), em vez de apagar e recriar, o que zeraria o histórico de cada um.
5. **Duas edições ao mesmo tempo não se apagam.** Concorrência otimista com compara-e-troca atômico: se outra edição chegou antes, 409, e a tela oferece descartar ou salvar por cima.
6. **Permissões de três lados, testadas inclusive no que é proibido.** O personal vê e edita o plano do aluno, mas não exclui nem registra treino por ele; outro personal não vê nada. Os testes foram conferidos tirando a proteção de propósito.
7. **Isolamento entre usuários rota por rota.** Trocar o id na URL (IDOR) dá 404 em todas as rotas, e o teste confere que nada mudou no banco.
8. **Sem N+1.** A tela do treino faz o mesmo número de consultas com 2 ou com 8 exercícios (medido), e a lista de alunos calcula o último treino de todos numa consulta só.
9. **Cada falha da IA tem nome.** Cota estourada, IA fora do ar, resposta fora do formato e chave errada são exceções diferentes, cada uma com a sua mensagem e o seu status. Não há `catch (\Throwable)` em volta da IA: um bug do código continua sendo bug (500), em vez de aparecer como "a IA falhou".
10. **Contrato da API consistente.** Chaves e valores em inglês, toda resposta de sucesso no envelope `{ "data": ... }` (API Resources), e as opções do formulário vêm dos enums do PHP por `/api/options`: front e back não mantêm duas cópias da mesma lista.
11. **126 testes** de feature e de unidade, com a IA simulada (`Http::fake()`): respostas fora do formato, salto absurdo de carga, cota estourada, timeout, chave inválida.

**O porquê de cada decisão está em [docs/DECISOES.md](docs/DECISOES.md)**: login e segurança, personal e aluno, IA, dados, comemorações e frontend.

---

## 🧱 Stack

**Frontend:** React 19 · TypeScript · Vite · React Router
**Backend:** Laravel 13 · PHP 8.3
**Banco:** SQLite (PostgreSQL planejado para o deploy)
**IA:** Google Gemini (API Generative Language)

---

## 🏗️ Arquitetura

```
React ──/api (mesma origem, cookie de sessão)──▶ Laravel ──▶ SQLite
                                                  │  rotas com policies → controllers → serviços → API Resources (JSON)
                                                  └── GeminiService ──▶ Google Gemini
                                                      (só o backend fala com a IA: a chave nunca vai ao navegador)
```

Modelo de dados:

```
users ──trainer_id───▶ users                                    (o aluno aponta para o personal dele)
  │
  ├─1─N workout_plans 1─N plan_days 1─N plan_exercises          o plano: modelo semanal que se repete
  │                          │
  └─1─N workout_sessions ─N─1┘ 1─N session_exercises 1─N session_sets
                                                                o que foi feito, por data, série a série
```

Serviços (`api/app/Services`):

| Serviço | Responsabilidade |
|---|---|
| `GeminiService` | Fala com o Gemini: JSON forçado, retry só em 503 |
| `ProgressionRule` | Regra de progressão de carga (função pura, com testes de unidade) |
| `LoadSuggester` | Sugestão de carga: regra + IA + validação dos limites |
| `TrainingHistory` | Consultas ao histórico (último treino, progresso) |
| `Achievements` | Recordes, "pronto pra subir", resumo do treino e sequência de semanas |
| `PlanEditor` | Cria planos e aplica a edição no lugar, com controle de versão |
| `PlanReviewer` | Opinião da IA sobre a edição (antes × depois) |

Outras camadas (`api/app`):

| Pasta | O que tem |
|---|---|
| `Http/Resources` | O contrato JSON: cada resposta é montada por um Resource, nunca à mão no controller |
| `Enums` | Valores fixos (objetivo, nível, equipamento, papel, situação do personal...), com o texto em português das opções |
| `Exceptions/Ai` | Uma exceção por motivo de falha da IA, cada uma com mensagem, status HTTP e nível de log |
| `Policies` | Quem pode o quê, declarado nas rotas (`->can(...)`) |

<details>
<summary><b>Endpoints da API</b></summary>

Toda resposta de sucesso vem em `{ "data": ... }`. Todo erro vem em `{ "message": ... }`; a validação (422) traz também `"errors"`, com a mensagem de cada campo.

| Método | Rota | O que faz |
|---|---|---|
| POST | `/api/register` · `/api/login` · `/api/logout` | Conta (sessão com cookie) |
| GET | `/api/me` | Quem está logado (papel, situação de personal, código de convite) |
| POST | `/api/me/trainer/preview` | Aluno confere de quem é o código (sem vincular) |
| POST · DELETE | `/api/me/trainer` | Aluno confirma o vínculo ou se desvincula do personal |
| POST | `/api/me/invite-code` | Personal aprovado gera um código novo |
| GET | `/api/students` · `/api/students/{id}` | Personal: alunos, planos e últimos treinos de cada um |
| POST | `/api/students/{id}/plans` | Personal salva um plano para o aluno |
| GET | `/api/students/{id}/progress` | Personal: progresso do aluno |
| GET | `/api/options` | Opções do formulário de novo treino (dos enums) |
| POST | `/api/plan/generate` | Gera um plano com a IA (não grava) |
| GET · POST | `/api/plans` | Lista / salva planos |
| GET · PUT · DELETE | `/api/plans/{id}` | Plano completo / salva a edição (409 se mudou no meio) / exclui (o histórico fica) |
| POST | `/api/plans/{id}/activate` | Define o plano em uso |
| POST | `/api/plans/{id}/review` | Opinião da IA sobre o plano editado (não grava) |
| POST · DELETE | `/api/plans/{id}/editing` | "Estou editando" (a cada 20 s) / saí do editor |
| POST | `/api/plan-days/{id}/sessions` | Começa ou retoma o treino de um dia numa data |
| GET | `/api/sessions/{id}` | Sessão com exercícios, séries, conquistas e resumo |
| PATCH | `/api/sessions/{id}/exercises/{id}` | Marca/desmarca um exercício como feito |
| PUT · DELETE | `/api/sessions/{id}/exercises/{id}/sets/{n}` | Registra/corrige ou apaga a série *n* |
| POST | `/api/sessions/{id}/suggestions` | Sugere a carga de cada exercício (uma vez por sessão) |
| GET | `/api/progress` | Evolução dos exercícios do plano em uso |

</details>

<details>
<summary><b>Telas (React Router)</b></summary>

| Rota | Tela |
|---|---|
| `/entrar` · `/cadastro` | Login e cadastro (as únicas telas sem login) |
| `/` | Hoje: o treino do dia do plano em uso |
| `/treinos` · `/treinos/novo` | Meus treinos · formulário → revisão → salvar |
| `/treinos/:id` · `/treinos/:id/editar` | O plano, com "Treinar" em cada dia · editor com a opinião da IA |
| `/sessoes/:id` | Modo treino |
| `/progresso` | Evolução por exercício |
| `/conta` | Aluno: vincular o personal · Personal: situação do cadastro e código de convite |
| `/alunos` · `/alunos/:id` | Personal: lista de alunos e a página de cada um |
| `/alunos/:id/novo` · `/alunos/:id/progresso` | Personal: montar plano e ver o progresso do aluno |

</details>

---

## 🚀 Como rodar localmente

### Pré-requisitos
- PHP 8.3+ e [Composer](https://getcomposer.org)
- [Node.js](https://nodejs.org) 18+
- Uma chave de API do Google Gemini ([Google AI Studio](https://aistudio.google.com/apikey), gratuita). Sem ela o app funciona, mas não gera planos novos, e a sugestão de carga usa só a regra.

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

Acesse o endereço que o Vite mostrar (ex.: `http://localhost:5173`) e crie uma conta. Use sempre o endereço do Vite: é ele que repassa `/api` para o Laravel (os dois servidores precisam estar rodando).

### Comandos úteis
```bash
php artisan treino:personal                        # lista cadastros de personal pendentes
php artisan treino:personal email@x.com --aprovar  # aprova (gera o código de convite) · --recusar
php artisan treino:assumir-dados seu@email.com     # passa para você os dados criados antes do login
```

### Dados de demonstração (opcional)
Um aluno com um plano ABC e ~8 semanas de treinos (a progressão de carga é gerada pela própria regra do app) e o personal dele, já aprovado. Senha **demo12345** nas duas contas:
- aluno: **demo@treinoplus.dev**
- personal: **personal@treinoplus.dev**

```bash
cd api
php artisan migrate:fresh --seeder=DemoSeeder
```
> ⚠️ `migrate:fresh` **apaga o banco** antes de popular. Use num banco novo, não no que tem os seus treinos.

---

## 🧪 Testes

```bash
cd api
php artisan test
```

Os testes não chamam o Gemini de verdade: `Http::fake()` simula as respostas da IA e `Http::preventStrayRequests()` garante que nenhuma requisição real escape. O banco de teste é SQLite em memória, recriado a cada teste.

A cada push, o **GitHub Actions** ([`.github/workflows/ci.yml`](.github/workflows/ci.yml)) roda os testes e o Pint (estilo do PHP) no back, e o ESLint e o build de produção no front.

---

## ⚠️ Limitações conhecidas

- **Aprovação de personal pelo terminal:** a tela de admin ainda não existe.
- **O histórico acompanha o exercício do plano.** Trocar de plano recomeça o histórico, mesmo com exercício de nome igual.
- **O índice único parcial é do SQLite/PostgreSQL;** o MySQL não tem índice parcial.

## 🗺️ Próximos passos

- **Tela de admin** para aprovar personais.
- **Deploy** com PostgreSQL.
- **Agenda em calendário** dos treinos feitos e previstos.

---

## 👤 Autor

Rafael Guimarães · [LinkedIn](https://www.linkedin.com/in/rafael-guimar%C3%A3es-944068308) · [GitHub](https://github.com/rafael-guimaraes-it)

## 📄 Licença

[MIT](LICENSE)
