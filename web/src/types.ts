export type Papel = 'aluno' | 'personal'

export type Usuario = {
  id: number
  nome: string
  email: string
  papel: Papel
  // Personal nasce "pendente": só depois de aprovado ganha código e acesso a alunos.
  situacao_personal: 'pendente' | 'aprovado' | 'recusado' | null
  codigo_convite: string | null // só o personal aprovado tem
  personal: { id: number; nome: string } | null // o personal do aluno
}

// Alguém que aparece num plano (dono, quem montou, quem editou, quem está editando).
export type Pessoa = {
  id: number
  nome: string
  papel: Papel
  sou_eu: boolean
}

export type AlunoResumo = {
  id: number
  nome: string
  email: string
  plano_ativo: { id: number; titulo: string } | null
  ultimo_treino: string | null
  treinos_7_dias: number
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
  versao: number // sobe a cada edição salva (controle de concorrência otimista)
  e_meu: boolean // false quando é o personal vendo o plano de um aluno
  dono?: Pessoa
  montado_por?: Pessoa | null
  editado_por?: Pessoa | null
  editado_em?: string
  editando_agora?: Pessoa[]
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

// Plano em edição. "chave" identifica cada item na tela (os novos ainda não têm id).
export type ExercicioRascunho = {
  chave: string
  id?: number // sem id = exercício novo
  nome: string
  series: number
  repeticoes: string
  descanso: string
}

export type DiaRascunho = {
  chave: string
  id?: number // sem id = dia novo
  dia_semana: number
  nome: string
  foco: string
  exercicios: ExercicioRascunho[]
}

export type Rascunho = {
  versao: number
  titulo: string
  dias: DiaRascunho[]
}

// O que vai para a API: o rascunho sem as chaves que só a tela usa.
export type PlanoEditado = {
  versao: number
  titulo: string
  dias: (Omit<DiaRascunho, 'chave' | 'exercicios'> & { exercicios: Omit<ExercicioRascunho, 'chave'>[] })[]
}

export type Observacao = {
  tipo: 'sobrecarga' | 'redundancia' | 'equilibrio' | 'recuperacao' | 'volume' | 'outro'
  nivel: 'atencao' | 'dica' | 'ok'
  mensagem: string
  dia: string | null
}

export type Opiniao = {
  resumo: string
  observacoes: Observacao[]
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
  p.sou_eu ? 'por você' : p.papel === 'personal' ? `pelo personal ${p.nome}` : `por ${p.nome}`

// "agora há pouco", "há 5 min", "há 3 h", "há 2 dias"
export function haQuantoTempo(iso: string): string {
  const min = Math.round((Date.now() - new Date(iso).getTime()) / 60000)
  if (min < 2) return 'agora há pouco'
  if (min < 60) return `há ${min} min`
  if (min < 60 * 24) return `há ${Math.round(min / 60)} h`
  const dias = Math.round(min / (60 * 24))
  return dias === 1 ? 'ontem' : `há ${dias} dias`
}
