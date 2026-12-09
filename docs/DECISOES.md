# Decisões de projeto — Treino+

O *porquê* de cada escolha técnica, agrupado por tema. O [README](../README.md) tem a visão geral; este arquivo é o detalhe.

- [Login e segurança](#login-e-segurança)
- [Personal e aluno](#personal-e-aluno)
- [IA](#ia)
- [Dados](#dados)
- [Comemorações](#comemorações)
- [Frontend](#frontend)

## Login e segurança
- **Sessão com cookie `httpOnly`, não token no `localStorage`.** O JavaScript da página não consegue ler o cookie, então um script injetado não rouba a sessão. É a autenticação nativa do Laravel, sem pacote extra (o modo SPA do Sanctum faz o mesmo, e os tokens dele não seriam usados).
- **Front e API na mesma origem.** No desenvolvimento, o Vite repassa `/api` para o Laravel (proxy); no deploy, o mesmo domínio serve os dois. O cookie vai sozinho e não há CORS para configurar.
- **CSRF:** o Laravel 13 confere o cabeçalho `Sec-Fetch-Site`, que o navegador envia e outro site não consegue forjar, e, de reserva, o token `XSRF-TOKEN`. Um POST de outro site sem token é recusado (419).
- **Quem pode o quê fica nas rotas.** Cada rota que recebe um id declara a permissão (`->can('update', 'session')`), conferida pelas *policies*. `routes/api.php` é o mapa completo do acesso.
- **Sem permissão, a resposta é 404, não 403.** Um 403 confirmaria que o plano 6 existe e é de outra pessoa.
- **O dono vem da sessão, nunca do corpo da requisição.** `user_id` não é *fillable*: o plano é criado por `$user->plans()->create()`. Mandar `user_id` no JSON não tem efeito (há teste para isso).
- **Limite de tentativas:** 5 logins por minuto por e-mail+IP; 20 chamadas à IA por hora por usuário, porque a cota do Gemini é uma só para todos.
- **Mesma mensagem para e-mail inexistente e senha errada:** a tela de login não revela quais e-mails têm conta.

## Personal e aluno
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

## IA
- **A chamada à IA passa pelo backend, nunca pelo frontend.** A chave fica no `.env` do Laravel; se o React chamasse o Gemini, ela ficaria exposta no navegador.
- **`GeminiService` isolado** dos controllers: trocar de provedor de IA muda um arquivo. O modelo vem de variável de ambiente (`GEMINI_MODEL`).
- **Retry só em 503, nunca em 429.** 503 é sobrecarga momentânea; 429 é cota estourada, e repetir só desperdiça.
- **A geração do plano é um serviço (`PlanGenerator`)**, como a opinião (`PlanReviewer`) e a sugestão de carga (`LoadSuggester`). O controller só valida a entrada e devolve o JSON; prompt, chamada à IA e conferência da resposta ficam no serviço, que dá para testar sem passar por rota.
- **Uma exceção para cada falha da IA** (`app/Exceptions/Ai`): cota estourada, IA fora do ar ou lenta, resposta fora do formato, configuração errada. Cada uma tem a sua mensagem para a tela, o seu status (503 quando é esperar, 502 quando a resposta veio errada) e o seu nível de log (configuração errada é `error`, porque alguém precisa mexer no `.env`). O detalhe técnico, com o corpo da resposta do Gemini, fica só no log.
- **Nada de `catch (\Throwable)` em volta da IA.** Ele também pegaria bug do nosso código e o mostraria como "a IA falhou". Capturando só `AiException`, bug continua sendo 500 e aparece no log como bug. Há um teste para isso.
- **O dia da semana de cada treino é atribuído pelo código, não pela IA.** Regra determinística não precisa de modelo de linguagem.
- **Sugestão de carga híbrida.** A regra (dupla progressão): completou o topo da faixa de reps em todas as séries, sobe a carga; ficou abaixo da faixa dois treinos seguidos, reduz ~10%; senão, mantém. A IA recebe o histórico dos últimos 3 treinos, essa base e os limites, e pode ajustar quando o histórico mostra algo que a regra não vê (reps despencando entre as séries, estagnação).
- **Quanto subir vem da fórmula de Epley, não de um % fixo:** o suficiente para recomeçar no início da faixa. Dá ~10% numa faixa 8-12 (12 reps com X ≈ 8 reps com 1,1·X) e ~5,5% numa 6-8, com teto de 10%.
- **A IA opina sobre a edição, não decide.** Ela recebe o plano antes e depois (para comentar a mudança, não o plano inteiro de novo) e números já calculados em código, como séries por dia e dias seguidos: contar é onde modelo de linguagem erra. A opinião é pedida por botão (cota) e não bloqueia o salvar.
- **Uma chamada à IA por treino, sob demanda e gravada.** É o limite do free tier; reabrir a tela não chama de novo, e fica registrado o que foi sugerido × o que foi feito.

## Dados
- **Tabelas normalizadas, não uma coluna JSON.** O registro de séries precisa apontar para um exercício específico por chave estrangeira.
- **Plano ≠ sessão.** O plano é o modelo semanal; a sessão é o treino de uma data. "Feito" é da sessão (no plano, ficaria marcado para sempre).
- **Registro por série, não por exercício.** A queda de reps entre as séries é o melhor sinal de que a carga está no limite.
- **Editar atualiza no lugar.** Cada série registrada aponta para o exercício do plano pelo id; apagar e recriar daria ids novos e o progresso começaria do zero. Mudar o nome mantém o histórico (correção); remover e adicionar começa um novo (troca de exercício).
- **Concorrência otimista com compara-e-troca atômico:** `UPDATE ... WHERE id = ? AND version = ?`. Se nenhuma linha mudou, outra edição chegou antes (409). Sem janela entre "conferir" e "gravar".
- **Trocar dois dias de lugar** (segunda ↔ quarta) bateria no índice único (plano, dia) no meio da operação; os dias passam por valores provisórios antes dos definitivos.
- **Os ids enviados na edição precisam ser do próprio plano** (e o exercício, do mesmo dia). Sem isso, mandar o id de um exercício alheio o "puxaria" para o seu plano.
- **Carga em `decimal`, não `float`:** 32,5 kg volta 32,5.
- **API Resources separam o banco do contrato JSON.** Renomear uma coluna não quebra o front: só o Resource muda. Nenhum controller monta JSON à mão: antes, o mesmo "usuário" era montado em três lugares, e um campo novo exigia lembrar de todos.
- **Toda resposta de sucesso vem em `{ data }`**, inclusive as que não são de um model (o plano gerado pela IA, as opções do formulário). O front tem um jeito só de ler resposta.
- **Todo erro vem em `{ message }`**: falha da IA, conflito de edição, validação (que traz também `errors`, campo a campo). É o formato nativo do Laravel, então os erros que o próprio framework gera (404, 401, 422) já saem iguais. Sem `success: true/false` no corpo: o status HTTP já diz isso, e dois sinais para a mesma coisa um dia discordam.
- **Um controller por recurso da URL.** As séries (`/sessions/{s}/exercises/{e}/sets/{n}`) saíram do `SessionController` para o `SetController`.
- **Código e contrato em inglês, produto em português.** Colunas, chaves do JSON, rotas da API e o formato que a IA devolve estão em inglês (o padrão de quem vai ler e integrar o código). O que o usuário lê continua em português: mensagens de validação, o motivo da sugestão de carga, a interface. No começo a API misturava os dois (`goal` na entrada, `titulo` na saída), e isso foi padronizado antes do deploy, enquanto ainda não havia ninguém consumindo a API.
- **Valores fixos são enums do PHP** (`app/Enums`): objetivo, nível, equipamento, papel, situação do personal, origem da sugestão, tipo de recorde. O model faz o cast, a validação usa `Rule::enum` e o código compara `Role::Trainer` em vez de uma string solta. As opções do formulário (valor + texto em português) saem do próprio enum por `GET /api/options`: antes, front e back tinham cada um a sua lista, e nada impedia as duas de divergirem. Para a IA vai o texto ("Hipertrofia (ganhar massa)"), não o código.
- **Trocar um valor guardado é migration de dados, com volta.** A tradução dos valores antigos (`hipertrofia` → `hypertrophy`) tem `down()` e um teste que roda os dois sentidos.
- **Gravações em transação** (tudo ou nada), e o back valida de novo tudo que vem do navegador.

## Comemorações
- **Só comemora fatos dos dados.** Comemoração em todo treino vira ruído. O primeiro treino de um exercício não é "recorde"; recorde é maior carga, ou mais força estimada (mais reps com a mesma carga), ou mais reps sem carga.
- **Sequência conta semanas, não dias.** Os dias de descanso fazem parte do plano e não podem quebrar a sequência, e a semana em andamento não quebra nada.

## Frontend
- **Telas com URL própria**, não abas guardadas em estado: voltar e F5 funcionam, e o modo treino sobrevive ao celular recarregar a página.
- **Check otimista; série não.** O checkbox muda na hora e desfaz se o back falhar. A série só fica verde depois que o back confirma: errar uma carga sem avisar é pior do que esperar meio segundo.
- **A data vem do navegador.** O servidor roda em UTC; às 22h em São Paulo já é "amanhã" lá.
- **Rascunho no `sessionStorage`:** um F5 na revisão não perde o treino gerado (nem a cota gasta).
- **Gráfico em SVG feito à mão.** É uma linha só, e uma biblioteca de ~100 kB não se paga. O eixo X segue o tempo real, o tooltip pega o ponto mais próximo e há uma tabela como alternativa acessível.
