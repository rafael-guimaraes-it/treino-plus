import type { ResumoTreino } from '../types'
import { mostrarCarga } from '../types'
import { textoRecorde, textoSequencia, textoVariacaoVolume } from '../mensagens'

export function ResumoTreinoCard({ resumo }: { resumo: ResumoTreino }) {
  const sequencia = textoSequencia(resumo.semanas_seguidas)

  return (
    <div className="card resumo-treino">
      <h3>Treino concluído! 💪</h3>

      <dl className="resumo-numeros">
        <div>
          <dt>Volume</dt>
          <dd>{mostrarCarga(resumo.volume_kg)} kg</dd>
        </div>
        <div>
          <dt>Séries</dt>
          <dd>{resumo.series}</dd>
        </div>
        <div>
          <dt>Reps</dt>
          <dd>{resumo.reps}</dd>
        </div>
      </dl>

      {resumo.volume_vs_anterior_pct !== null && (
        <p className="resumo-linha">{textoVariacaoVolume(resumo.volume_vs_anterior_pct)}</p>
      )}
      {resumo.recordes.map((r) => (
        <p className="resumo-linha" key={r.exercicio}>{textoRecorde(r.exercicio, r)}</p>
      ))}
      {sequencia && <p className="resumo-linha destaque-linha">{sequencia}</p>}
    </div>
  )
}
