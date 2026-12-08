// Todas as chamadas HTTP num lugar só. Os componentes não sabem URL nem
// formato de erro do Laravel — só chamam funções. Trocar a API = mexer aqui.
import type { AlunoResumo, ExercicioSessao, Form, Opcoes, Opiniao, Papel, Params, Pessoa, Plano, PlanoEditado, PlanoSalvo, Progresso, Sessao, Usuario } from './types'

// Mesma origem do front: o Vite repassa /api para o Laravel (ver vite.config.ts).
const API_BASE = '/api'

// Erro da API com os erros por campo da validação do Laravel (422), para a tela
// mostrar cada mensagem embaixo do campo certo.
// Campos declarados e atribuídos à mão (sem "public status" no construtor): o projeto usa
// erasableSyntaxOnly, que só aceita TypeScript que some ao remover os tipos.
export class ErroApi extends Error {
  status: number
  campos: Record<string, string[]>
  dados: Record<string, unknown> // corpo da resposta (ex.: o plano atual no 409)

  constructor(message: string, status: number, campos: Record<string, string[]> = {}, dados: Record<string, unknown> = {}) {
    super(message)
    this.status = status
    this.campos = campos
    this.dados = dados
  }
}

// Quem quiser saber que a sessão caiu (401) se registra aqui: o AuthProvider
// usa isso para voltar para a tela de login de qualquer lugar do app.
let aoPerderSessao: (() => void) | null = null
export const quandoPerderSessao = (fn: (() => void) | null) => {
  aoPerderSessao = fn
}

// Token CSRF que o Laravel deixa no cookie XSRF-TOKEN. A proteção principal é o
// cabeçalho Sec-Fetch-Site, que o navegador manda sozinho; este é o reforço
// para navegadores antigos que não mandam.
function tokenXsrf(): string | undefined {
  const m = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)
  return m ? decodeURIComponent(m[1]) : undefined
}

async function request<T>(path: string, init?: RequestInit): Promise<T> {
  const xsrf = tokenXsrf()
  const resp = await fetch(`${API_BASE}${path}`, {
    ...init,
    credentials: 'same-origin', // manda o cookie de sessão
    headers: {
      'Content-Type': 'application/json',
      Accept: 'application/json',
      ...(xsrf ? { 'X-XSRF-TOKEN': xsrf } : {}),
    },
  })

  if (resp.status === 204) return undefined as T // DELETE não tem corpo

  if (resp.status === 401 && path !== '/me') aoPerderSessao?.()

  const data = await resp.json().catch(() => ({}))

  if (!resp.ok) {
    // "error" vem das falhas da IA (502/503, já com o motivo); "message" e "errors", da validação do Laravel (422).
    const campos = (data.errors ?? {}) as Record<string, string[]>
    const primeiro = Object.values(campos)[0]?.[0]
    const mensagem =
      resp.status === 429
        ? 'Muitas tentativas. Espere um minuto e tente de novo.'
        : resp.status === 404
          ? 'Não encontrado.' // também para o que é de outro usuário: a API não diz se existe
          : (data.error ?? primeiro ?? data.message ?? 'Erro inesperado.')
    throw new ErroApi(mensagem, resp.status, campos, data)
  }

  return data as T
}

export const api = {
  // ---------- conta ----------
  eu: () => request<Usuario>('/me'),
  entrar: (email: string, senha: string) =>
    request<Usuario>('/login', { method: 'POST', body: JSON.stringify({ email, password: senha }) }),
  cadastrar: (nome: string, email: string, senha: string, confirmacao: string, papel: Papel) =>
    request<Usuario>('/register', {
      method: 'POST',
      body: JSON.stringify({ name: nome, email, password: senha, password_confirmation: confirmacao, role: papel }),
    }),
  // Passo 1: mostra com quem o aluno vai compartilhar os dados, sem vincular ainda.
  conferirPersonal: (codigo: string) =>
    request<{ name: string }>('/me/trainer/preview', { method: 'POST', body: JSON.stringify({ code: codigo }) }),
  // Passo 2: o aluno confirmou.
  vincularPersonal: (codigo: string) =>
    request<Usuario>('/me/trainer', { method: 'POST', body: JSON.stringify({ code: codigo }) }),
  desvincularPersonal: () => request<Usuario>('/me/trainer', { method: 'DELETE' }),
  novoCodigoConvite: () => request<Usuario>('/me/invite-code', { method: 'POST' }),

  // ---------- personal ----------
  alunos: () => request<{ data: AlunoResumo[] }>('/students').then((r) => r.data),
  aluno: (id: number) =>
    request<{
      student: { id: number; name: string; email: string }
      plans: PlanoSalvo[]
      sessions: { id: number; date: string; day_name: string; done_count: number; exercise_count: number }[]
    }>(`/students/${id}`),
  salvarPlanoParaAluno: (alunoId: number, params: Params, plano: Plano) =>
    request<{ data: PlanoSalvo }>(`/students/${alunoId}/plans`, {
      method: 'POST',
      body: JSON.stringify({ ...params, ...plano }),
    }).then((r) => r.data),
  progressoDoAluno: (alunoId: number) => request<Progresso>(`/students/${alunoId}/progress`),

  // ---------- "fulano está editando" ----------
  estouEditando: (planoId: number) =>
    request<{ editing_now: Pessoa[]; version: number }>(`/plans/${planoId}/editing`, { method: 'POST' }),
  saiDaEdicao: (planoId: number) => request<void>(`/plans/${planoId}/editing`, { method: 'DELETE' }),
  sair: () => request<void>('/logout', { method: 'POST' }),

  // ---------- treinos ----------
  opcoes: () => request<Opcoes>('/options'),

  gerarPlano: (form: Form) =>
    request<Plano>('/plan/generate', { method: 'POST', body: JSON.stringify(form) }),

  // API Resources do Laravel embrulham a resposta em { data: ... }
  salvarPlano: (params: Params, plano: Plano) =>
    request<{ data: PlanoSalvo }>('/plans', {
      method: 'POST',
      body: JSON.stringify({ ...params, ...plano }),
    }).then((r) => r.data),

  listarPlanos: () => request<{ data: PlanoSalvo[] }>('/plans').then((r) => r.data),

  buscarPlano: (id: number) => request<{ data: PlanoSalvo }>(`/plans/${id}`).then((r) => r.data),

  // Salva a edição. 409 = alguém salvou no meio (ErroApi.dados.current_plan traz o plano de agora).
  atualizarPlano: (id: number, rascunho: PlanoEditado) =>
    request<{ data: PlanoSalvo }>(`/plans/${id}`, { method: 'PUT', body: JSON.stringify(rascunho) }).then(
      (r) => r.data,
    ),

  // Opinião da IA sobre o rascunho. Não grava nada.
  opinarPlano: (id: number, rascunho: Omit<PlanoEditado, 'version'>) =>
    request<Opiniao>(`/plans/${id}/review`, { method: 'POST', body: JSON.stringify(rascunho) }),

  ativarPlano: (id: number) =>
    request<{ data: PlanoSalvo }>(`/plans/${id}/activate`, { method: 'POST' }).then((r) => r.data),

  excluirPlano: (id: number) => request<void>(`/plans/${id}`, { method: 'DELETE' }),

  // Idempotente: mesmo dia + mesma data devolve a mesma sessão (com os checks já feitos).
  iniciarSessao: (diaId: number, data: string) =>
    request<{ data: Sessao }>(`/plan-days/${diaId}/sessions`, {
      method: 'POST',
      body: JSON.stringify({ date: data }),
    }).then((r) => r.data),

  buscarSessao: (id: number) => request<{ data: Sessao }>(`/sessions/${id}`).then((r) => r.data),

  // Uma chamada à IA por sessão: pedir de novo devolve a sugestão gravada (regenerate força).
  sugerirCargas: (sessaoId: number, refazer = false) =>
    request<{ data: Sessao }>(`/sessions/${sessaoId}/suggestions`, {
      method: 'POST',
      body: JSON.stringify({ regenerate: refazer }),
    }).then((r) => r.data),

  progresso: () => request<Progresso>('/progress'),

  // PUT: o número da série vai na URL, então reenviar a mesma série não duplica.
  salvarSerie: (sessaoId: number, exercicioId: number, serie: number, cargaKg: number | null, reps: number) =>
    request<{ data: ExercicioSessao }>(`/sessions/${sessaoId}/exercises/${exercicioId}/sets/${serie}`, {
      method: 'PUT',
      body: JSON.stringify({ load_kg: cargaKg, reps }),
    }).then((r) => r.data),

  apagarSerie: (sessaoId: number, exercicioId: number, serie: number) =>
    request<{ data: ExercicioSessao }>(`/sessions/${sessaoId}/exercises/${exercicioId}/sets/${serie}`, {
      method: 'DELETE',
    }).then((r) => r.data),

  marcarExercicio: (sessaoId: number, exercicioId: number, feito: boolean) =>
    request<{ id: number; done: boolean }>(`/sessions/${sessaoId}/exercises/${exercicioId}`, {
      method: 'PATCH',
      body: JSON.stringify({ done: feito }),
    }),
}
