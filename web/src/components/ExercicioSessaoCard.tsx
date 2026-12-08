import { useState } from 'react'
import type { ExercicioSessao, SerieFeita } from '../types'
import { mostrarCarga } from '../types'
import { textoProntoPraSubir, textoRecorde } from '../mensagens'
import { SerieLinha } from './SerieLinha'

type Props = {
  ex: ExercicioSessao
  onMarcar: (feito: boolean) => void
  onSalvarSerie: (numero: number, cargaKg: number | null, reps: number) => Promise<void>
  onApagarSerie: (numero: number) => Promise<void>
}

const resumo = (s: SerieFeita) =>
  s.load_kg === null ? `${s.reps}` : `${mostrarCarga(s.load_kg)}×${s.reps}`

const dataCurta = (iso: string) => iso.split('-').reverse().slice(0, 2).join('/') // 2026-12-07 → 07/12

export function ExercicioSessaoCard({ ex, onMarcar, onSalvarSerie, onApagarSerie }: Props) {
  const [extras, setExtras] = useState(0) // séries além das planejadas
  const registradas = new Map(ex.performed_sets.map((s) => [s.set_number, s]))
  const maiorRegistrada = Math.max(0, ...ex.performed_sets.map((s) => s.set_number))
  const totalLinhas = Math.min(30, Math.max(ex.sets, maiorRegistrada) + extras)

  // Valores pré-preenchidos da série n, em ordem de preferência:
  // 1) a última já salva hoje antes dela (a carga costuma se repetir);
  // 2) a sugestão de carga (IA ou regra), com o início da faixa de reps;
  // 3) a mesma série do último treino; senão, a última dele.
  function sugestao(n: number): SerieFeita | undefined {
    const anterior = ex.performed_sets.filter((s) => s.set_number < n).at(-1) // já vem ordenada
    if (anterior) return anterior
    if (ex.suggestion) {
      return { set_number: n, load_kg: ex.suggestion.load_kg, reps: parseInt(ex.suggestion.reps, 10) }
    }
    const ultimo = ex.last_session?.sets
    return ultimo?.find((s) => s.set_number === n) ?? ultimo?.at(-1)
  }

  return (
    <li className={ex.done ? 'ex-card feito' : 'ex-card'}>
      {/* O label é clicável inteiro: alvo grande pro dedo */}
      <label className="ex-cabecalho">
        <input type="checkbox" checked={ex.done} onChange={(e) => onMarcar(e.target.checked)} />
        <span className="ex-info">
          <span className="ex-nome">{ex.name}</span>
          <span className="ex-detalhe">
            {ex.sets} × {ex.reps}
            {ex.rest && ` · descanso ${ex.rest}`}
          </span>
        </span>
      </label>

      {/* Conquistas ficam no card (o aviso some; isto não) */}
      {ex.record && <p className="conquista">{textoRecorde(ex.name, ex.record)}</p>}
      {ex.ready_to_progress && (
        <p className="conquista">{textoProntoPraSubir(ex.name, ex.ready_to_progress.load_kg)}</p>
      )}

      {ex.suggestion && !ex.done && (
        <p className="sugestao-carga">
          <strong>
            {ex.suggestion.source === 'ai' ? '✨ IA sugere' : 'Sugestão'}: {mostrarCarga(ex.suggestion.load_kg)} kg × {ex.suggestion.reps}
          </strong>
          <span>{ex.suggestion.reason}</span>
        </p>
      )}

      {ex.last_session && (
        <p className="ultimo-treino">
          Último treino ({dataCurta(ex.last_session.date)}): {ex.last_session.sets.map(resumo).join(' · ')}
        </p>
      )}

      <div className="series">
        {Array.from({ length: totalLinhas }, (_, i) => i + 1).map((n) => (
          <SerieLinha
            key={n}
            numero={n}
            registrada={registradas.get(n)}
            sugestao={sugestao(n)}
            repsPlanejadas={ex.reps}
            onSalvar={(carga, reps) => onSalvarSerie(n, carga, reps)}
            onApagar={() => onApagarSerie(n)}
          />
        ))}
        {totalLinhas < 30 && (
          <button type="button" className="serie-extra" onClick={() => setExtras(extras + 1)}>
            + série extra
          </button>
        )}
      </div>
    </li>
  )
}
