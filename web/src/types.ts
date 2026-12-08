export type Usuario = {
  id: number
  nome: string
  email: string
}

// Tipos compartilhados — espelham o contrato JSON da API (WorkoutPlanResource no Laravel).

export type Exercicio = {
  id?: number // só existe depois de salvo
  nome: string
  series: number
  repeticoes: string
  descanso: string
}

export type Dia = {
  id?: number // só existe depois de salvo
  dia_semana: number // ISO: 1 = segunda ... 7 = domingo
  nome: string
  foco: string
  exercicios: Exercicio[]
}

export type Plano = {
  titulo: string
  dias: Dia[]
}

// Plano que já está no banco: ganha id e data.
export type PlanoSalvo = Plano & {
  id: number
  ativo: boolean // o plano que a tela "Hoje" usa (só um por vez)
  goal: string
  level: string
  equipment: string
  criado_em: string
}

// Uma sessão = o treino de um dia do plano numa data.
export type SerieFeita = {
  serie: number // 1, 2, 3...
  carga_kg: number | null // null = peso do corpo
  reps: number
}

export type ExercicioSessao = {
  id: number
  nome: string
  series: number // séries planejadas
  repeticoes: string // planejadas: "8-12"
  descanso: string | null // vem do plano; null se o plano foi excluído
  feito: boolean
  series_feitas: SerieFeita[]
  // Conquistas, calculadas no back a partir do histórico (null = nada a comemorar)
  recorde: Recorde | null
  pronto_pra_subir: { carga_kg: number } | null
  // Sugestão de carga para hoje. fonte 'regra' = a IA estava indisponível ou saiu dos limites.
  sugestao: { carga_kg: number; reps: string; motivo: string; fonte: 'ia' | 'regra' } | null
  // Só vem ao abrir a sessão (não ao salvar uma série): o front mantém o que já tinha.
  ultimo_treino?: { data: string; series: SerieFeita[] } | null
}

export type Recorde = {
  tipo: 'carga' | '1rm' | 'reps' // maior carga · mais força estimada · mais reps sem carga
  valor: number
  anterior: number
}

// Só vem com o treino concluído.
export type ResumoTreino = {
  volume_kg: number
  series: number
  reps: number
  recordes: (Recorde & { exercicio: string })[]
  volume_vs_anterior_pct: number | null // vs o mesmo dia do plano no treino anterior
  semanas_seguidas: number
}

export type Sessao = {
  id: number
  plan_day_id: number | null
  plano_id: number | null
  dia_nome: string
  data_sessao: string // YYYY-MM-DD
  exercicios: ExercicioSessao[]
  resumo: ResumoTreino | null
}

// Evolução de um exercício: um ponto por treino realizado.
export type PontoProgresso = {
  data: string // YYYY-MM-DD
  series: number
  carga_max: number | null
  reps_na_carga_max: number | null
  e1rm: number | null // 1RM estimado (Epley), só séries de 1 a 12 reps
  volume_kg: number | null // soma de carga × reps
  reps_total: number
}

export type ProgressoExercicio = {
  id: number
  nome: string
  dia_nome: string
  dia_semana: number
  pontos: PontoProgresso[]
}

export type Progresso = {
  plano: { id: number; titulo: string } | null
  exercicios: ProgressoExercicio[]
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
