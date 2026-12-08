# Treino+ 🏋️

App full-stack de treino de academia com **IA**: gera o plano semanal a partir do seu objetivo, registra cada série no celular durante o treino, mostra a evolução de cada exercício e **sugere a carga do próximo treino** a partir do seu histórico.

> Projeto pessoal de portfólio · React + TypeScript · Laravel 13 · Google Gemini

<table>
  <tr>
    <td align="center"><img src="docs/1-hoje.png" width="250" alt="Tela Hoje: o treino do dia com o botão Treinar agora"><br><sub><b>Hoje</b>: o treino do dia a um toque</sub></td>
    <td align="center"><img src="docs/2-treino.png" width="250" alt="Modo treino: carga e reps por série, com aviso de recorde"><br><sub><b>Modo treino</b>: carga × reps por série, recorde na hora</sub></td>
    <td align="center"><img src="docs/3-concluido.png" width="250" alt="Treino concluído com resumo: volume, recordes e sequência de semanas"><br><sub><b>Treino concluído</b>: resumo, recordes e sequência</sub></td>
  </tr>
  <tr>
    <td align="center"><img src="docs/4-progresso.png" width="250" alt="Gráfico de evolução da carga no supino"><br><sub><b>Progresso</b>: evolução por exercício</sub></td>
    <td align="center"><img src="docs/6-plano.png" width="250" alt="Plano semanal com os dias e exercícios"><br><sub><b>Plano</b>: o modelo semanal gerado pela IA</sub></td>
    <td align="center"><img src="docs/5-novo.png" width="250" alt="Formulário de novo treino com objetivo, nível, equipamento e dias"><br><sub><b>Novo treino</b>: objetivo, nível, equipamento e dias</sub></td>
  </tr>
</table>

<sub>Prints do app rodando com os dados de demonstração (`DemoSeeder`, ver abaixo).</sub>

---

## ✨ O que ele faz

- **Gera o plano com IA.** Você escolhe objetivo, nível, equipamento e **os dias da semana**; o Gemini monta o plano e distribui os grupos musculares evitando repetir o mesmo grupo em dias seguidos. Você revisa antes de salvar.
- **Hoje.** A tela inicial mostra o treino do dia do plano em uso, a um toque de começar (ou o próximo treino, em dia de descanso).
- **Modo treino**, pensado pro celular. Carga × reps de cada série; os campos já vêm preenchidos (série anterior, sugestão ou último treino), então quase sempre é só tocar no ✓.
- **Sugestão de carga com IA.** Um toque sugere a carga de cada exercício a partir dos últimos treinos, com o motivo em uma frase.
- **Comemora o que é de verdade.** Recorde pessoal na hora em que acontece, "pronto pra subir" quando você bate o topo da faixa, resumo ao concluir o treino e sequência de semanas cumprindo o plano.
- **Progresso.** Gráfico por exercício: carga máxima, 1RM estimado, volume ou reps.
- **Editor de plano** com a **opinião da IA** sobre a edição: grupo muscular sobrecarregado, exercício que repete o trabalho de outro, mesmo músculo em dias seguidos.
- **Vários planos**, com um "plano em uso".
- **Contas de usuário.** Cada pessoa vê só os próprios planos e treinos.
- **Personal trainer, com aprovação.** Quem se cadastra como personal fica pendente até alguém aprovar. O aluno entra com o código de convite do personal, confere o nome dele e confirma; o personal acompanha os alunos (planos, histórico, progresso), monta planos com a IA e edita os planos deles. O plano mostra quem montou e quem editou, e avisa quando alguém está editando agora.

## 🔎 Destaques técnicos

1. **A IA nunca tem a palavra final sobre um número.** A carga sugerida sai de uma regra de progressão em código; a IA pode ajustar dentro de limites (+10% / −15%) e explica o porquê. O back valida cada número; fora dos limites, com erro ou com a cota estourada, vale a regra.
2. **Toda saída da IA é validada.** `responseMimeType: application/json` garante JSON, não o formato certo, então o plano gerado passa pela mesma validação que um plano vindo do navegador.
3. **Regras de negócio garantidas pelo banco.** Um único plano ativo (índice único *parcial*), uma série por número (`PUT` idempotente), uma sessão por dia e data.
4. **Histórico que não se perde.** A sessão guarda um *snapshot* do exercício e a ligação com o plano é `nullOnDelete`: excluir o plano não apaga o que foi treinado. Editar o plano atualiza os exercícios **no lugar** (mesmo id), em vez de apagar e recriar, que zeraria o histórico de cada um.
5. **Duas edições ao mesmo tempo não se apagam.** Controle de concorrência otimista: a edição diz de qual versão partiu; se outra foi salva no meio, a resposta é 409 e a tela oferece descartar ou salvar por cima.
6. **Permissões de três lados, testadas inclusive no que é proibido.** O personal vê e edita o plano do aluno, mas não exclui nem registra treino por ele; outro personal não vê nada; o aluno que se desvincula some na hora. Cada "não pode" tem teste, e os testes foram conferidos tirando a proteção de propósito.
7. **Isolamento entre usuários testado rota por rota.** Um usuário que troca o id na URL (falha clássica chamada IDOR) recebe 404 em todas as rotas, e o teste confere que nada mudou no banco.
8. **Sem N+1.** Histórico, recordes e progresso vêm em consultas agregadas. A tela do treino faz o mesmo número de consultas com 2 ou com 8 exercícios (medido).
9. **116 testes** de feature e de unidade, incluindo a IA simulada com `Http::fake()` (respostas fora do formato, salto absurdo de carga, cota estourada), sem gastar cota.

---

## 🧱 Stack

**Frontend:** React 19 · TypeScript · Vite · React Router
**Backend:** Laravel 13 · PHP 8.3
**Banco:** SQLite
**IA:** Google Gemini (API Generative Language)

---

## 🏗️ Arquitetura

```
React  ──/api (mesma origem, cookie de sessão)──▶  Laravel (rotas com policies → controllers → serviços)  ──▶  SQLite
                              │
                              └── GeminiService ──▶ Google Gemini
                                  (só o backend fala com a IA: a chave nunca vai pro navegador)
```

Modelo de dados:

```
workout_plans 1─N plan_days 1─N plan_exercises          (o plano: modelo que se repete)
                      │
                      1─N workout_sessions 1─N session_exercises 1─N session_sets
                          (o que de fato foi feito, por data, até a carga e as reps de cada série)
```

Serviços (`api/app/Services`):

| Serviço | Responsabilidade |
|---|---|
| `GeminiService` | Fala com o Gemini: JSON forçado, retry só em 503 |
| `ProgressionRule` | Regra de progressão de carga (função pura, com testes de unidade) |
| `LoadSuggester` | Sugestão de carga: regra + IA + validação dos limites |
| `TrainingHistory` | Consultas ao histórico (último treino, progresso) |
| `Achievements` | Recordes, "pronto pra subir", resumo do treino e sequência de semanas |
| `PlanEditor` | Aplica a edição do plano no lugar, com controle de versão |
| `PlanReviewer` | Opinião da IA sobre a edição (antes × depois) |

<details>
<summary><b>Endpoints da API</b></summary>

| Método | Rota | O que faz |
|---|---|---|
| POST | `/api/register` · `/api/login` · `/api/logout` | Conta (sessão com cookie) |
| GET | `/api/me` | Quem está logado (papel, código de convite, personal) |
| POST | `/api/me/personal/preview` | Aluno confere de quem é o código (sem vincular) |
| POST · DELETE | `/api/me/personal` | Aluno confirma o vínculo ou se desvincula do personal |
| POST | `/api/me/invite-code` | Personal aprovado gera um código novo |
| GET | `/api/alunos` · `/api/alunos/{id}` | Personal: alunos, planos e últimos treinos de cada um |
| POST | `/api/alunos/{id}/plans` | Personal salva um plano para o aluno |
| GET | `/api/alunos/{id}/progress` | Personal: progresso do aluno |
| POST | `/api/plan/generate` | Gera um plano com a IA (não grava) |
| GET | `/api/plans` | Lista os planos salvos |
| POST | `/api/plans` | Salva um plano |
| GET | `/api/plans/{id}` | Plano completo, com dias e exercícios |
| PUT | `/api/plans/{id}` | Salva a edição do plano (com a versão de partida; 409 se mudou no meio) |
| POST | `/api/plans/{id}/review` | Opinião da IA sobre o plano editado (não grava) |
| POST · DELETE | `/api/plans/{id}/editing` | "Estou editando" (a cada 20 s) / saí do editor |
| DELETE | `/api/plans/{id}` | Exclui o plano (o histórico de treinos fica) |
| POST | `/api/plans/{id}/activate` | Define o plano em uso |
| POST | `/api/plan-days/{id}/sessions` | Começa ou retoma o treino de um dia numa data |
| GET | `/api/sessions/{id}` | Sessão com exercícios, séries, conquistas e resumo |
| PATCH | `/api/sessions/{id}/exercises/{id}` | Marca/desmarca um exercício como feito |
| PUT | `/api/sessions/{id}/exercises/{id}/sets/{n}` | Registra ou corrige a série *n* |
| DELETE | `/api/sessions/{id}/exercises/{id}/sets/{n}` | Apaga a série *n* |
| POST | `/api/sessions/{id}/suggestions` | Sugere a carga de cada exercício (uma vez por sessão) |
| GET | `/api/progress` | Evolução dos exercícios do plano em uso |

</details>

<details>
<summary><b>Telas (React Router)</b></summary>

| Rota | Tela |
|---|---|
| `/entrar` · `/cadastro` | Login e cadastro (as únicas telas sem login) |
| `/` | Hoje: o treino do dia do plano em uso |
| `/treinos` | Meus treinos |
| `/treinos/novo` | Formulário → revisão → salvar |
| `/treinos/:id` | O plano, com "Treinar" em cada dia |
| `/treinos/:id/editar` | Editor do plano, com a opinião da IA |
| `/sessoes/:id` | Modo treino |
| `/progresso` | Evolução por exercício |
| `/conta` | Aluno: vincular o personal. Personal: o código de convite |
| `/alunos` · `/alunos/:id` | Personal: lista de alunos e a página de cada um |
| `/alunos/:id/novo` · `/alunos/:id/progresso` | Personal: montar plano e ver o progresso do aluno |

</details>

---

## 🧠 Decisões de projeto

### Login e segurança
- **Sessão com cookie `httpOnly`, não token no `localStorage`.** O JavaScript da página não consegue ler o cookie, então um script injetado não rouba a sessão. É a autenticação nativa do Laravel, sem pacote extra (o modo SPA do Sanctum faz o mesmo, e os tokens dele não seriam usados).
- **Front e API na mesma origem.** No desenvolvimento, o Vite repassa `/api` para o Laravel (proxy); no deploy, o mesmo domínio serve os dois. O cookie vai sozinho e não há CORS para configurar.
- **CSRF:** o Laravel 13 confere o cabeçalho `Sec-Fetch-Site`, que o navegador envia e outro site não consegue forjar, e, de reserva, o token `XSRF-TOKEN`. Um POST de outro site sem token é recusado (419).
- **Quem pode o quê fica nas rotas.** Cada rota que recebe um id declara a permissão (`->can('update', 'session')`), conferida pelas *policies*. `routes/api.php` é o mapa completo do acesso.
- **Sem permissão, a resposta é 404, não 403.** Um 403 confirmaria que o plano 6 existe e é de outra pessoa.
- **O dono vem da sessão, nunca do corpo da requisição.** `user_id` não é *fillable*: o plano é criado por `$user->plans()->create()`. Mandar `user_id` no JSON não tem efeito (há teste para isso).
- **Limite de tentativas:** 5 logins por minuto por e-mail+IP; 20 chamadas à IA por hora por usuário, porque a cota do Gemini é uma só para todos.
- **Mesma mensagem para e-mail inexistente e senha errada:** a tela de login não revela quais e-mails têm conta.

### Personal e aluno
- **Ser personal não é autodeclarado.** Quem se cadastra como personal fica **pendente**: sem código de convite e sem acesso a alunos até alguém aprovar (por enquanto, pelo comando `php artisan treino:personal`; depois, pela tela de admin, que chama os mesmos métodos). A permissão confere a aprovação **a cada pedido**: recusar um personal já aprovado corta o acesso aos alunos na hora.
- **O aluno confere antes de compartilhar.** Digitou o código, vê o nome do personal e o que ele vai poder fazer, e só então confirma. Isso protege contra alguém que se passa por personal ("digita esse código aqui"). O acesso nasce do consentimento do aluno, que pode se desvincular quando quiser.

  | | Aluno (dono) | Personal do aluno | Outro personal |
  |---|---|---|---|
  | Ver plano, histórico, progresso | ✓ | ✓ | 404 |
  | Editar plano, definir plano em uso | ✓ | ✓ | 404 |
  | Excluir plano | ✓ | 404 | 404 |
  | Treinar / registrar séries | ✓ | 404 | 404 |

- **Código de convite sem caracteres ambíguos** (nada de O/0, I/1/L): ele é ditado e digitado. Aceita minúsculas, espaço e hífen. Trocar o código invalida o antigo, mas não desvincula quem já entrou.
- **Autoria no plano** ("montado pelo personal Carlos · editado por você há 5 min"): quem montou fica gravado, e cada edição grava quem editou.
- **"Fulano está editando agora" é aviso, não trava.** Uma trava ficaria presa quando alguém fechasse o navegador no meio. O editor avisa o servidor a cada 20 s; cada aviso vale 60 s e expira sozinho. É consulta periódica, sem WebSocket: um servidor a menos, e alguns segundos de atraso não importam aqui. Quem garante que nada se perde continua sendo o 409.
- **Pegadinha do SQLite (achada pelos testes):** adicionar uma chave estrangeira faz o Laravel recriar a tabela, e o índice parcial voltava **sem o `WHERE`**. "Um plano ativo por usuário" virava "um plano por usuário". A migration recria o índice depois de alterar a tabela.

### IA
- **A chamada à IA passa pelo backend, nunca pelo frontend.** A chave fica no `.env` do Laravel; se o React chamasse o Gemini, ela ficaria exposta no navegador.
- **`GeminiService` isolado** dos controllers: trocar de provedor de IA muda um arquivo. O modelo vem de variável de ambiente (`GEMINI_MODEL`).
- **Retry só em 503, nunca em 429.** 503 é sobrecarga momentânea; 429 é cota estourada, e repetir só desperdiça.
- **O dia da semana de cada treino é atribuído pelo código, não pela IA.** Regra determinística não precisa de modelo de linguagem.
- **Sugestão de carga híbrida.** A regra (dupla progressão): completou o topo da faixa de reps em todas as séries, sobe a carga; ficou abaixo da faixa dois treinos seguidos, reduz ~10%; senão, mantém. A IA recebe o histórico dos últimos 3 treinos, essa base e os limites, e pode ajustar quando o histórico mostra algo que a regra não vê (reps despencando entre as séries, estagnação).
- **Quanto subir vem da fórmula de Epley, não de um % fixo:** o suficiente para recomeçar no início da faixa. Dá ~10% numa faixa 8-12 (12 reps com X ≈ 8 reps com 1,1·X) e ~5,5% numa 6-8, com teto de 10%.
- **A IA opina sobre a edição, não decide.** Ela recebe o plano antes e depois (para comentar a mudança, não o plano inteiro de novo) e números já calculados em código, como séries por dia e dias seguidos: contar é onde modelo de linguagem erra. A opinião é pedida por botão (cota) e não bloqueia o salvar.
- **Uma chamada à IA por treino, sob demanda e gravada.** É o limite do free tier; reabrir a tela não chama de novo, e fica registrado o que foi sugerido × o que foi feito.

### Dados
- **Tabelas normalizadas, não uma coluna JSON.** O registro de séries precisa apontar para um exercício específico por chave estrangeira.
- **Plano ≠ sessão.** O plano é o modelo semanal; a sessão é o treino de uma data. "Feito" é da sessão (no plano, ficaria marcado para sempre).
- **Registro por série, não por exercício.** A queda de reps entre as séries é o melhor sinal de que a carga está no limite.
- **Editar atualiza no lugar.** Cada série registrada aponta para o exercício do plano pelo id; apagar e recriar daria ids novos e o progresso começaria do zero. Mudar o nome mantém o histórico (correção); remover e adicionar começa um novo (troca de exercício).
- **Concorrência otimista com compara-e-troca atômico:** `UPDATE ... WHERE id = ? AND version = ?`. Se nenhuma linha mudou, outra edição chegou antes (409). Sem janela entre "conferir" e "gravar".
- **Trocar dois dias de lugar** (segunda ↔ quarta) bateria no índice único (plano, dia) no meio da operação; os dias passam por valores provisórios antes dos definitivos.
- **Os ids enviados na edição precisam ser do próprio plano** (e o exercício, do mesmo dia). Sem isso, mandar o id de um exercício alheio o "puxaria" para o seu plano.
- **Carga em `decimal`, não `float`:** 32,5 kg volta 32,5.
- **API Resources separam o banco do contrato JSON.** Colunas em inglês, API em português; renomear uma coluna não quebra o front.
- **Gravações em transação** (tudo ou nada), e o back valida de novo tudo que vem do navegador.

### Comemorações
- **Só comemora fatos dos dados.** Comemoração em todo treino vira ruído. O primeiro treino de um exercício não é "recorde"; recorde é maior carga, ou mais força estimada (mais reps com a mesma carga), ou mais reps sem carga.
- **Sequência conta semanas, não dias.** Os dias de descanso fazem parte do plano e não podem quebrar a sequência, e a semana em andamento não quebra nada.

### Frontend
- **Telas com URL própria**, não abas guardadas em estado: voltar e F5 funcionam, e o modo treino sobrevive ao celular recarregar a página.
- **Check otimista; série não.** O checkbox muda na hora e desfaz se o back falhar. A série só fica verde depois que o back confirma: errar uma carga sem avisar é pior do que esperar meio segundo.
- **A data vem do navegador.** O servidor roda em UTC; às 22h em São Paulo já é "amanhã" lá.
- **Rascunho no `sessionStorage`:** um F5 na revisão não perde o treino gerado (nem a cota gasta).
- **Gráfico em SVG feito à mão.** É uma linha só, e uma biblioteca de ~100 kB não se paga. O eixo X segue o tempo real, o tooltip pega o ponto mais próximo e há uma tabela como alternativa acessível.

### Limitações conhecidas
- **O índice único parcial é do SQLite/PostgreSQL;** o MySQL não tem índice parcial.
- **O histórico acompanha o exercício do plano.** Trocar de plano recomeça o histórico, mesmo com exercício de nome igual.

---

## 🚀 Como rodar localmente

### Pré-requisitos
- PHP 8.3+ e [Composer](https://getcomposer.org)
- [Node.js](https://nodejs.org) 18+
- Uma chave de API do Google Gemini ([Google AI Studio](https://aistudio.google.com/apikey), gratuita). Sem ela o app funciona, mas não gera planos novos; a sugestão de carga usa só a regra.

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

> Cadastrou-se como personal? A conta fica pendente até ser aprovada:
> `php artisan treino:personal` lista os pendentes · `php artisan treino:personal email@x.com --aprovar`

> Tinha dados de antes do login? Depois de criar sua conta, passe-os para ela:
> `php artisan treino:assumir-dados seu@email.com`

### Dados de demonstração (opcional)
Um aluno com um plano ABC e ~8 semanas de treinos (a progressão de carga é gerada pela própria regra do app) e o personal dele. Senha **demo12345** nas duas contas:
- aluno: **demo@treinoplus.dev**
- personal: **personal@treinoplus.dev**

```bash
cd api
php artisan migrate:fresh --seeder=DemoSeeder
```
> ⚠️ `migrate:fresh` **apaga o banco** antes de popular. Use num banco novo, não no que tem os seus treinos.

---

## 🗺️ Próximos passos

- **Tela de admin**: aprovar personais (hoje é pelo terminal).
- **Agenda em calendário** dos treinos feitos e previstos.
- **Deploy** (PostgreSQL, por causa do índice parcial).

---

## 🧪 Testes

```bash
cd api
php artisan test
```

Os testes não chamam o Gemini de verdade: `Http::fake()` simula as respostas da IA (formato inválido, salto de carga fora dos limites, cota estourada) e `Http::preventStrayRequests()` garante que nenhuma requisição real escape. O banco de teste é SQLite em memória, recriado a cada teste.

---

## 📄 Licença

Projeto de estudo/portfólio, livre para fins educacionais.
