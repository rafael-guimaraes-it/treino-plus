// Valores dos enums do back (app/Enums). O texto em português fica na tela.
export type Papel = 'student' | 'trainer'

export type Usuario = {
  id: number
  name: string
  email: string
  role: Papel
  // Personal nasce "pendente": só depois de aprovado ganha código e acesso a alunos.
  trainer_status: 'pending' | 'approved' | 'rejected' | null
  invite_code: string | null // só o personal aprovado tem
  trainer: { id: number; name: string } | null // o personal do aluno
}

// Alguém que aparece num plano (dono, quem montou, quem editou, quem está editando).
export type Pessoa = {
  id: number
  name: string
  role: Papel
  is_me: boolean
}

export type AlunoResumo = {
  id: number
  name: string
  email: string
  active_plan: { id: number; title: string } | null
  last_workout_date: string | null
  workouts_last_7_days: number
}

// A página de um aluno, vista pelo personal.
export type AlunoDetalhe = {
  id: number
  name: string
  email: string
  plans: PlanoSalvo[]
  recent_sessions: { id: number; date: string; day_name: string; done_count: number; exercise_count: number }[]
}

// Tipos compartilhados — espelham o contrato JSON da API (WorkoutPlanResource no Laravel).

export type Exercicio = {
  id?: number // só existe depois de salvo
  name: string
  sets: number
  reps: string
  rest: string
}

export type Dia = {
  id?: number // só existe depois de salvo
  weekday: number // ISO: 1 = segunda ... 7 = domingo
  name: string
  focus: string
  exercises: Exercicio[]
}

export type Plano = {
  title: string
  days: Dia[]
}

// Plano que já está no banco: ganha id e data.
export type PlanoSalvo = Plano & {
  id: number
  is_active: boolean // o plano que a tela "Hoje" usa (só um por vez)
  version: number // sobe a cada edição salva (controle de concorrência otimista)
  is_mine: boolean // false quando é o personal vendo o plano de um aluno
  owner?: Pessoa
  created_by?: Pessoa | null
  updated_by?: Pessoa | null
  updated_at?: string
  editing_now?: Pessoa[]
  goal: string
  level: string
  equipment: string
  created_at: string
}

// Uma sessão = o treino de um dia do plano numa data.
export type SerieFeita = {
  set_number: number // 1, 2, 3...
  load_kg: number | null // null = peso do corpo
  reps: number
}

export type ExercicioSessao = {
  id: number
  name: string
  sets: number // séries planejadas
  reps: string // planejadas: "8-12"
  rest: string | null // vem do plano; null se o plano foi excluído
  done: boolean
  performed_sets: SerieFeita[]
  // Conquistas, calculadas no back a partir do histórico (null = nada a comemorar)
  record: Recorde | null
  ready_to_progress: { load_kg: number } | null
  // Sugestão de carga para hoje. source 'rule' = a IA estava indisponível ou saiu dos limites.
  suggestion: { load_kg: number; reps: string; reason: string; source: 'ai' | 'rule' } | null
  // Só vem ao abrir a sessão (não ao salvar uma série): o front mantém o que já tinha.
  last_session?: { date: string; sets: SerieFeita[] } | null
}

export type Recorde = {
  type: 'load' | 'e1rm' | 'reps' // maior carga · mais força estimada · mais reps sem carga
  value: number
  previous: number
}

// Só vem com o treino concluído.
export type ResumoTreino = {
  volume_kg: number
  sets: number
  reps: number
  records: (Recorde & { exercise: string })[]
  volume_vs_previous_pct: number | null // vs o mesmo dia do plano no treino anterior
  week_streak: number
}

export type Sessao = {
  id: number
  plan_day_id: number | null
  plan_id: number | null
  day_name: string
  date: string // YYYY-MM-DD
  exercises: ExercicioSessao[]
  summary: ResumoTreino | null
}

// Evolução de um exercício: um ponto por treino realizado.
export type PontoProgresso = {
  date: string // YYYY-MM-DD
  sets: number
  max_load_kg: number | null
  reps_at_max_load: number | null
  e1rm: number | null // 1RM estimado (Epley), só séries de 1 a 12 reps
  volume_kg: number | null // soma de carga × reps
  total_reps: number
}

export type ProgressoExercicio = {
  id: number
  name: string
  day_name: string
  weekday: number
  points: PontoProgresso[]
}

export type Progresso = {
  plan: { id: number; title: string } | null
  exercises: ProgressoExercicio[]
}

// Plano em edição. "chave" identifica cada item na tela (os novos ainda não têm id).
export type ExercicioRascunho = {
  chave: string
  id?: number // sem id = exercício novo
  name: string
  sets: number
  reps: string
  rest: string
}

export type DiaRascunho = {
  chave: string
  id?: number // sem id = dia novo
  weekday: number
  name: string
  focus: string
  exercises: ExercicioRascunho[]
}

export type Rascunho = {
  version: number
  title: string
  days: DiaRascunho[]
}

// O que vai para a API: o rascunho sem as chaves que só a tela usa.
export type PlanoEditado = {
  version: number
  title: string
  days: (Omit<DiaRascunho, 'chave' | 'exercises'> & { exercises: Omit<ExercicioRascunho, 'chave'>[] })[]
}

export type Observacao = {
  type: 'overload' | 'redundancy' | 'balance' | 'recovery' | 'volume' | 'other'
  level: 'warning' | 'tip' | 'ok'
  message: string
  day: string | null
}

export type Opiniao = {
  summary: string
  notes: Observacao[]
}

// Opções do formulário de novo treino, servidas por GET /api/options (fonte: enums do back).
export type Opcao = { value: string; label: string }

export type Opcoes = {
  goals: Opcao[]
  levels: Opcao[]
  equipment: Opcao[]
}

export type Params = {
  goal: string
  level: string
  equipment: string
}

export type Form = Params & {
  weekdays: number[]
}

export const DIAS_SEMANA = [
  { v: 1, curto: 'Seg', longo: 'Segunda' },
  { v: 2, curto: 'Ter', longo: 'Terça' },
  { v: 3, curto: 'Qua', longo: 'Quarta' },
  { v: 4, curto: 'Qui', longo: 'Quinta' },
  { v: 5, curto: 'Sex', longo: 'Sexta' },
  { v: 6, curto: 'Sáb', longo: 'Sábado' },
  { v: 7, curto: 'Dom', longo: 'Domingo' },
]

export const nomeDoDia = (n: number) => DIAS_SEMANA.find((d) => d.v === n)?.longo ?? ''
export const nomeCurtoDoDia = (n: number) => DIAS_SEMANA.find((d) => d.v === n)?.curto ?? ''

// Data LOCAL no formato YYYY-MM-DD. Não usar toISOString(): ela converte pra UTC,
// e às 22h em São Paulo já seria "amanhã".
export function hojeLocal(): string {
  const d = new Date()
  const p = (n: number) => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}`
}

// getDay() do JS: 0 = domingo. Convertido para ISO (1 = segunda ... 7 = domingo), igual ao back.
export const diaDaSemanaHoje = () => ((new Date().getDay() + 6) % 7) + 1

// "2026-12-07" → "segunda-feira, 7 de dezembro". new Date("2026-12-07") seria lido
// como meia-noite UTC e, em São Paulo, viraria o dia 6 — por isso monta a data local.
export function formatarData(iso: string): string {
  const [a, m, d] = iso.split('-').map(Number)
  return new Date(a, m - 1, d).toLocaleDateString('pt-BR', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
  })
}

// Carga como o brasileiro digita: "32,5" e "32.5" valem 32,5. Vazio = peso do corpo (null).
// undefined = texto inválido.
export function lerCarga(texto: string): number | null | undefined {
  const limpo = texto.trim().replace(',', '.')
  if (limpo === '') return null
  const n = Number(limpo)
  return Number.isFinite(n) && n >= 0 && n < 1000 ? n : undefined
}

// 32.5 → "32,5" (formato do Brasil nos campos e nos textos)
export const mostrarCarga = (kg: number | null) =>
  kg === null ? '' : kg.toLocaleString('pt-BR', { maximumFractionDigits: 2 })

// Autoria com a preposição certa: "por você", "pelo personal Carlos", "por Ana".
export const porQuem = (p: Pessoa) =>
  p.is_me ? 'por você' : p.role === 'trainer' ? `pelo personal ${p.name}` : `por ${p.name}`

// "agora há pouco", "há 5 min", "há 3 h", "há 2 dias"
export function haQuantoTempo(iso: string): string {
  const min = Math.round((Date.now() - new Date(iso).getTime()) / 60000)
  if (min < 2) return 'agora há pouco'
  if (min < 60) return `há ${min} min`
  if (min < 60 * 24) return `há ${Math.round(min / 60)} h`
  const dias = Math.round(min / (60 * 24))
  return dias === 1 ? 'ontem' : `há ${dias} dias`
}
