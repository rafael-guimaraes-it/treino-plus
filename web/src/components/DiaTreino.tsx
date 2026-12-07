import type { Dia, Sessao } from '../types'
import { nomeDoDia } from '../types'

type Props = {
  dia: Dia
  ehHoje: boolean
  sessao?: Sessao
  iniciando: boolean
  onTreinar?: () => void // ausente = plano ainda não salvo, não dá pra treinar
  onMarcar: (exercicioId: number, feito: boolean) => void
}

// Um card de dia do plano. Sem sessão: mostra o plano.
// Com sessão: mesma tabela, com um checkbox por exercício.
export function DiaTreino({ dia, ehHoje, sessao, iniciando, onTreinar, onMarcar }: Props) {
  const feitos = sessao?.exercicios.filter((e) => e.feito).length ?? 0

  return (
    <div className={ehHoje ? 'card dia hoje' : 'card dia'}>
      <div className="dia-topo">
        <span className="dia-semana">
          {nomeDoDia(dia.dia_semana)}
          {ehHoje && <span className="badge-hoje">Hoje</span>}
        </span>
        {sessao ? (
          <span className={feitos === sessao.exercicios.length ? 'progresso completo' : 'progresso'}>
            {feitos}/{sessao.exercicios.length} feitos
          </span>
        ) : (
          onTreinar && (
            <button type="button" className="treinar" onClick={onTreinar} disabled={iniciando}>
              {iniciando ? 'Abrindo…' : 'Treinar hoje'}
            </button>
          )
        )}
      </div>

      <h3>{dia.nome}</h3>
      <span className="foco">{dia.foco}</span>

      <table>
        <thead>
          <tr>
            {sessao && <th className="check" aria-label="Feito" />}
            <th>Exercício</th>
            <th>Séries</th>
            <th>Reps</th>
            <th>Descanso</th>
          </tr>
        </thead>
        <tbody>
          {sessao
            ? sessao.exercicios.map((ex, j) => (
                <tr key={ex.id} className={ex.feito ? 'feito' : undefined}>
                  <td className="check">
                    <input
                      type="checkbox"
                      checked={ex.feito}
                      aria-label={`Marcar ${ex.nome} como feito`}
                      onChange={(e) => onMarcar(ex.id, e.target.checked)}
                    />
                  </td>
                  <td>{ex.nome}</td>
                  <td>{ex.series}</td>
                  <td>{ex.repeticoes}</td>
                  {/* A sessão guarda só o que importa pro histórico; o descanso vem do plano. */}
                  <td>{dia.exercicios[j]?.descanso ?? '—'}</td>
                </tr>
              ))
            : dia.exercicios.map((ex, j) => (
                <tr key={j}>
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
