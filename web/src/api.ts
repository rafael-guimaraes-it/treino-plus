// Todas as chamadas HTTP num lugar só. Os componentes não sabem URL nem
// formato de erro do Laravel — só chamam funções. Trocar a API = mexer aqui.
import type { AlunoDetalhe, AlunoResumo, ExercicioSessao, Form, Opcoes, Opiniao, Papel, Params, Pessoa, Plano, PlanoEditado, PlanoSalvo, Progresso, Sessao, Usuario } from './types'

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
    // Todo erro da API vem com "message" (falha da IA, conflito, validação); a validação (422)
    // traz também "errors", com a mensagem de cada campo, e a do primeiro campo é a mais útil.
    const campos = (data.errors ?? {}) as Record<string, string[]>
    const primeiro = Object.values(campos)[0]?.[0]
    const mensagem =
      resp.status === 429
        ? 'Muitas tentativas. Espere um minuto e tente de novo.'
        : resp.status === 404
          ? 'Não encontrado.' // também para o que é de outro usuário: a API não diz se existe
          : (primeiro ?? data.message ?? 'Erro inesperado.')
    throw new ErroApi(mensagem, resp.status, campos, data)
  }

  return data as T
}

// Toda resposta de sucesso da API vem no envelope { data: ... } (API Resources do Laravel).
// Este atalho tira o envelope, para as telas receberem direto o que pediram.
const dados = <T>(path: string, init?: RequestInit) => request<{ data: T }>(path, init).then((r) => r.data)

const post = (body?: unknown): RequestInit => ({ method: 'POST', body: body === undefined ? undefined : JSON.stringify(body) })

export const api = {
  // ---------- conta ----------
  eu: () => dados<Usuario>('/me'),
  entrar: (email: string, senha: string) => dados<Usuario>('/login', post({ email, password: senha })),
  cadastrar: (nome: string, email: string, senha: string, confirmacao: string, papel: Papel) =>
    dados<Usuario>('/register', post({ name: nome, email, password: senha, password_confirmation: confirmacao, role: papel })),
  // Passo 1: mostra com quem o aluno vai compartilhar os dados, sem vincular ainda.
  conferirPersonal: (codigo: string) => dados<{ name: string }>('/me/trainer/preview', post({ code: codigo })),
  // Passo 2: o aluno confirmou.
  vincularPersonal: (codigo: string) => dados<Usuario>('/me/trainer', post({ code: codigo })),
  desvincularPersonal: () => dados<Usuario>('/me/trainer', { method: 'DELETE' }),
  novoCodigoConvite: () => dados<Usuario>('/me/invite-code', post()),
  sair: () => request<void>('/logout', post()),

  // ---------- personal ----------
  alunos: () => dados<AlunoResumo[]>('/students'),
  aluno: (id: number) => dados<AlunoDetalhe>(`/students/${id}`),
  salvarPlanoParaAluno: (alunoId: number, params: Params, plano: Plano) =>
    dados<PlanoSalvo>(`/students/${alunoId}/plans`, post({ ...params, ...plano })),
  progressoDoAluno: (alunoId: number) => dados<Progresso>(`/students/${alunoId}/progress`),

  // ---------- "fulano está editando" ----------
  estouEditando: (planoId: number) =>
    dados<{ editing_now: Pessoa[]; version: number }>(`/plans/${planoId}/editing`, post()),
  saiDaEdicao: (planoId: number) => request<void>(`/plans/${planoId}/editing`, { method: 'DELETE' }),

  // ---------- planos ----------
  opcoes: () => dados<Opcoes>('/options'),
  gerarPlano: (form: Form) => dados<Plano>('/plan/generate', post(form)),
  salvarPlano: (params: Params, plano: Plano) => dados<PlanoSalvo>('/plans', post({ ...params, ...plano })),
  listarPlanos: () => dados<PlanoSalvo[]>('/plans'),
  buscarPlano: (id: number) => dados<PlanoSalvo>(`/plans/${id}`),
  // Salva a edição. 409 = alguém salvou no meio (ErroApi.dados.current_plan traz o plano de agora).
  atualizarPlano: (id: number, rascunho: PlanoEditado) =>
    dados<PlanoSalvo>(`/plans/${id}`, { method: 'PUT', body: JSON.stringify(rascunho) }),
  // Opinião da IA sobre o rascunho. Não grava nada.
  opinarPlano: (id: number, rascunho: Omit<PlanoEditado, 'version'>) => dados<Opiniao>(`/plans/${id}/review`, post(rascunho)),
  ativarPlano: (id: number) => dados<PlanoSalvo>(`/plans/${id}/activate`, post()),
  excluirPlano: (id: number) => request<void>(`/plans/${id}`, { method: 'DELETE' }),

  // ---------- treino do dia ----------
  // Idempotente: mesmo dia + mesma data devolve a mesma sessão (com os checks já feitos).
  iniciarSessao: (diaId: number, data: string) => dados<Sessao>(`/plan-days/${diaId}/sessions`, post({ date: data })),
  buscarSessao: (id: number) => dados<Sessao>(`/sessions/${id}`),
  // Uma chamada à IA por sessão: pedir de novo devolve a sugestão gravada (regenerate força).
  sugerirCargas: (sessaoId: number, refazer = false) =>
    dados<Sessao>(`/sessions/${sessaoId}/suggestions`, post({ regenerate: refazer })),
  marcarExercicio: (sessaoId: number, exercicioId: number, feito: boolean) =>
    dados<ExercicioSessao>(`/sessions/${sessaoId}/exercises/${exercicioId}`, {
      method: 'PATCH',
      body: JSON.stringify({ done: feito }),
    }),
  // PUT: o número da série vai na URL, então reenviar a mesma série não duplica.
  salvarSerie: (sessaoId: number, exercicioId: number, serie: number, cargaKg: number | null, reps: number) =>
    dados<ExercicioSessao>(`/sessions/${sessaoId}/exercises/${exercicioId}/sets/${serie}`, {
      method: 'PUT',
      body: JSON.stringify({ load_kg: cargaKg, reps }),
    }),
  apagarSerie: (sessaoId: number, exercicioId: number, serie: number) =>
    dados<ExercicioSessao>(`/sessions/${sessaoId}/exercises/${exercicioId}/sets/${serie}`, { method: 'DELETE' }),

  progresso: () => dados<Progresso>('/progress'),
}
