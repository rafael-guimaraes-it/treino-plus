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
  goal: string
  level: string
  equipment: string
  criado_em: string
}

// Uma sessão = o treino de um dia do plano numa data.
export type ExercicioSessao = {
  id: number
  nome: string
  series: number
  repeticoes: string
  feito: boolean
}

export type Sessao = {
  id: number
  plan_day_id: number | null
  dia_nome: string
  data_sessao: string // YYYY-MM-DD
  exercicios: ExercicioSessao[]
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
