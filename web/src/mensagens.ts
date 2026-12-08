// Textos das comemorações. Num lugar só: fácil de revisar o tom e de testar.
// O nome do exercício vem da IA ("Supino", "Puxada", "Elevação"...): o artigo dependeria
// do gênero ("no supino" / "na puxada"). Por isso o formato "Recorde · Nome: ...", sem artigo.
import type { Recorde } from './types'
import { mostrarCarga } from './types'

export function textoRecorde(exercicio: string, r: Recorde): string {
  switch (r.tipo) {
    case 'carga':
      return `🏆 Recorde de carga · ${exercicio}: ${mostrarCarga(r.valor)} kg (antes ${mostrarCarga(r.anterior)} kg)`
    case '1rm':
      // Mesma carga, mais reps: a carga máxima não mudou, mas a força estimada sim.
      return `🏆 Recorde · ${exercicio}: força estimada de ${mostrarCarga(r.valor)} kg (antes ${mostrarCarga(r.anterior)} kg)`
    case 'reps':
      return `🏆 Recorde · ${exercicio}: ${r.valor} reps numa série (antes ${r.anterior})`
  }
}

export const textoProntoPraSubir = (exercicio: string, kg: number) =>
  `💪 ${exercicio}: topo da faixa em todas as séries! Próximo treino: ${mostrarCarga(kg)} kg`

export function textoVariacaoVolume(pct: number): string {
  if (pct > 0) return `▲ ${pct}% de volume em relação ao último treino deste dia`
  if (pct < 0) return `▼ ${Math.abs(pct)}% de volume em relação ao último treino deste dia`
  return 'Mesmo volume do último treino deste dia'
}

// Só a partir de 2: "1 semana seguida" não é uma sequência.
export const textoSequencia = (semanas: number) =>
  semanas >= 2 ? `🔥 ${semanas} semanas seguidas cumprindo o plano` : null
