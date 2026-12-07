# Treino+ 🏋️

Aplicação full-stack que monta e adapta treinos de academia com **IA**, com agenda de sessões e acompanhamento de progresso. Você informa seu objetivo, dias por semana, nível e equipamento disponível — e a IA gera um plano de treino semanal estruturado.

> Projeto pessoal de portfólio, em desenvolvimento ativo.

<!-- Salve suas capturas em docs/screenshot-1.png e docs/screenshot-2.png -->
![Treino+ — onboarding](docs/screenshot-1.png)
![Treino+ — treino gerado](docs/screenshot-2.png)

---

## ✨ Funcionalidades

- **Onboarding** — objetivo (hipertrofia, força, emagrecimento, condicionamento), dias por semana, nível e equipamento.
- **Geração de treino com IA** — a partir dos parâmetros, o Google Gemini monta um plano semanal (dias, foco, exercícios, séries, repetições e descanso) em JSON estruturado.

### Roadmap

- [x] Onboarding + geração do treino com IA
- [ ] Salvar o treino (persistência em banco)
- [ ] Agenda de sessões (calendário)
- [ ] Registro de treino realizado (carga/reps)
- [ ] Acompanhamento de progresso
- [ ] IA adaptar a progressão de carga com base no histórico

---

## 🧱 Stack

**Frontend:** React 19 · Vite · TypeScript
**Backend:** Laravel 12 · PHP 8.3
**Banco:** SQLite
**IA:** Google Gemini (API Generative Language)

---

## 🏗️ Arquitetura

```
React (form)  ──POST /api/plan/generate──▶  Laravel  ──▶  GeminiService  ──▶  Google Gemini
     ▲                                                                              │
     └──────────────────────  plano em JSON  ◀──────────────────────────────────────┘
```

Decisões de projeto:

- **A chamada à IA passa pelo backend, nunca pelo frontend.** A chave da API fica no `.env` do Laravel — se o React chamasse o Gemini direto, a chave ficaria exposta no navegador.
- **`GeminiService` isolado do controller** — a lógica de "como falar com a IA" fica separada da requisição (responsabilidade única, fácil de testar e de trocar o provedor).
- **Validação no controller** — a entrada do formulário é validada antes de chegar na IA.
- **Modelo configurável por variável de ambiente** (`GEMINI_MODEL`) — trocar de modelo é uma linha, sem mexer no código.
- **`responseMimeType: application/json`** — força a IA a responder em JSON estruturado, consumido diretamente pelo front.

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
Suba o servidor:
```bash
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

## 📄 Licença

Projeto de estudo/portfólio, livre para fins educacionais.
