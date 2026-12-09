# Revisão de código

## Bloqueia
- Quebra o app (não sobe, rota quebrada, teste falhando).
- Perde ou corrompe dado (migration destrutiva sem caminho de volta, escrita sem validação, histórico de séries apagado).
- Quebra o contrato da API (envelope `{ "data" }`, chaves em inglês, nomes de campos).
- Vaza segredo (`.env`, `GEMINI_API_KEY`, token) ou devolve `$e->getMessage()` ao cliente.
- Abre acesso indevido: rota sem policy, personal vendo dado de quem não é aluno dele, IDOR.
- Qualquer código, dado ou referência da clínica/empregador.

## Observação
- Estilo, nomes, organização de pastas, pequenas duplicações.
- Sugestões de melhoria que não mudam comportamento.

Estilo nunca trava o projeto.
