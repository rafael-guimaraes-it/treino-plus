// Todas as chamadas HTTP num lugar só. Os componentes não sabem URL nem
// formato de erro do Laravel — só chamam funções. Trocar a API = mexer aqui.
import type { ExercicioSessao, Form, Params, Plano, PlanoSalvo, Progresso, Sessao } from './types'

// Porta 8001: a 8000 é do sistema da clínica. Depois dá pra mover pra um .env do Vite.
const API_BASE = 'http://localhost:8001/api'

async function request<T>(path: string, init?: RequestInit): Promise<T> {
  const resp = await fetch(`${API_BASE}${path}`, {
    ...init,
    headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
  })

  if (resp.status === 204) return undefined as T // DELETE não tem corpo

  const data = await resp.json()

  if (!resp.ok) {
    // "error" vem dos nossos 502; "message" vem da validação do Laravel (422).
    throw new Error(data.error ?? data.message ?? 'Erro inesperado.')
  }

  return data as T
}

export const api = {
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

  // Uma chamada à IA por sessão: pedir de novo devolve a sugestão gravada (refazer força).
  sugerirCargas: (sessaoId: number, refazer = false) =>
    request<{ data: Sessao }>(`/sessions/${sessaoId}/suggestions`, {
      method: 'POST',
      body: JSON.stringify({ refazer }),
    }).then((r) => r.data),

  progresso: () => request<Progresso>('/progress'),

  // PUT: o número da série vai na URL, então reenviar a mesma série não duplica.
  salvarSerie: (sessaoId: number, exercicioId: number, serie: number, cargaKg: number | null, reps: number) =>
    request<{ data: ExercicioSessao }>(`/sessions/${sessaoId}/exercises/${exercicioId}/sets/${serie}`, {
      method: 'PUT',
      body: JSON.stringify({ carga_kg: cargaKg, reps }),
    }).then((r) => r.data),

  apagarSerie: (sessaoId: number, exercicioId: number, serie: number) =>
    request<{ data: ExercicioSessao }>(`/sessions/${sessaoId}/exercises/${exercicioId}/sets/${serie}`, {
      method: 'DELETE',
    }).then((r) => r.data),

  marcarExercicio: (sessaoId: number, exercicioId: number, feito: boolean) =>
    request<{ id: number; feito: boolean }>(`/sessions/${sessaoId}/exercises/${exercicioId}`, {
      method: 'PATCH',
      body: JSON.stringify({ feito }),
    }),
}
