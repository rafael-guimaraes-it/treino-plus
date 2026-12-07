import type { Dia } from '../types'
import { nomeDoDia } from '../types'

type Props = {
  dia: Dia
  ehHoje?: boolean
  iniciando?: boolean
  onTreinar?: () => void // ausente = plano ainda não salvo (revisão), sem botão
}

// Card de um dia do plano. Só exibe — marcar exercício é no modo treino (/sessoes/:id).
export function DiaTreino({ dia, ehHoje = false, iniciando = false, onTreinar }: Props) {
  return (
    <div className={ehHoje ? 'card dia hoje' : 'card dia'}>
      <div className="dia-topo">
        <span className="dia-semana">
          {nomeDoDia(dia.dia_semana)}
          {ehHoje && <span className="badge-hoje">Hoje</span>}
        </span>
        {onTreinar && (
          <button type="button" className="treinar" onClick={onTreinar} disabled={iniciando}>
            {iniciando ? 'Abrindo…' : 'Treinar'}
          </button>
        )}
      </div>

      <h3>{dia.nome}</h3>
      <span className="foco">{dia.foco}</span>

      <table>
        <thead>
          <tr>
            <th>Exercício</th>
            <th>Séries</th>
            <th>Reps</th>
            <th>Descanso</th>
          </tr>
        </thead>
        <tbody>
          {dia.exercicios.map((ex, j) => (
            <tr key={ex.id ?? j}>
              <td>{ex.nome}</td>
              <td>{ex.series}</td>
              <td>{ex.repeticoes}</td>
              <td>{ex.descanso}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  )
}
