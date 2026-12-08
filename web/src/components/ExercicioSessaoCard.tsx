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
  s.carga_kg === null ? `${s.reps}` : `${mostrarCarga(s.carga_kg)}×${s.reps}`

const dataCurta = (iso: string) => iso.split('-').reverse().slice(0, 2).join('/') // 2026-12-07 → 07/12

export function ExercicioSessaoCard({ ex, onMarcar, onSalvarSerie, onApagarSerie }: Props) {
  const [extras, setExtras] = useState(0) // séries além das planejadas
  const registradas = new Map(ex.series_feitas.map((s) => [s.serie, s]))
  const maiorRegistrada = Math.max(0, ...ex.series_feitas.map((s) => s.serie))
  const totalLinhas = Math.min(30, Math.max(ex.series, maiorRegistrada) + extras)

  // Valores pré-preenchidos da série n, em ordem de preferência:
  // 1) a última já salva hoje antes dela (a carga costuma se repetir);
  // 2) a sugestão de carga (IA ou regra), com o início da faixa de reps;
  // 3) a mesma série do último treino; senão, a última dele.
  function sugestao(n: number): SerieFeita | undefined {
    const anterior = ex.series_feitas.filter((s) => s.serie < n).at(-1) // já vem ordenada
    if (anterior) return anterior
    if (ex.sugestao) {
      return { serie: n, carga_kg: ex.sugestao.carga_kg, reps: parseInt(ex.sugestao.reps, 10) }
    }
    const ultimo = ex.ultimo_treino?.series
    return ultimo?.find((s) => s.serie === n) ?? ultimo?.at(-1)
  }

  return (
    <li className={ex.feito ? 'ex-card feito' : 'ex-card'}>
      {/* O label é clicável inteiro: alvo grande pro dedo */}
      <label className="ex-cabecalho">
        <input type="checkbox" checked={ex.feito} onChange={(e) => onMarcar(e.target.checked)} />
        <span className="ex-info">
          <span className="ex-nome">{ex.nome}</span>
          <span className="ex-detalhe">
            {ex.series} × {ex.repeticoes}
            {ex.descanso && ` · descanso ${ex.descanso}`}
          </span>
        </span>
      </label>

      {/* Conquistas ficam no card (o aviso some; isto não) */}
      {ex.recorde && <p className="conquista">{textoRecorde(ex.nome, ex.recorde)}</p>}
      {ex.pronto_pra_subir && (
        <p className="conquista">{textoProntoPraSubir(ex.nome, ex.pronto_pra_subir.carga_kg)}</p>
      )}

      {ex.sugestao && !ex.feito && (
        <p className="sugestao-carga">
          <strong>
            {ex.sugestao.fonte === 'ia' ? '✨ IA sugere' : 'Sugestão'}: {mostrarCarga(ex.sugestao.carga_kg)} kg × {ex.sugestao.reps}
          </strong>
          <span>{ex.sugestao.motivo}</span>
        </p>
      )}

      {ex.ultimo_treino && (
        <p className="ultimo-treino">
          Último treino ({dataCurta(ex.ultimo_treino.data)}): {ex.ultimo_treino.series.map(resumo).join(' · ')}
        </p>
      )}

      <div className="series">
        {Array.from({ length: totalLinhas }, (_, i) => i + 1).map((n) => (
          <SerieLinha
            key={n}
            numero={n}
            registrada={registradas.get(n)}
            sugestao={sugestao(n)}
            repsPlanejadas={ex.repeticoes}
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
