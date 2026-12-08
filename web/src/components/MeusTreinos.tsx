import type { PlanoSalvo } from '../types'
import { nomeCurtoDoDia } from '../types'

type Props = {
  planos: PlanoSalvo[]
  abertoId: number | null
  onAbrir: (id: number) => void
  onExcluir: (id: number) => void
}

// Componente "burro" (só exibe): não busca nada nem guarda estado.
// Quem tem a lista é o App — assim, ao salvar um treino novo, a lista
// atualiza sem os dois componentes precisarem conversar entre si.
export function MeusTreinos({ planos, abertoId, onAbrir, onExcluir }: Props) {
  if (planos.length === 0) return null

  return (
    <section className="card meus-treinos">
      <h2>Meus treinos</h2>
      <ul>
        {planos.map((p) => (
          <li key={p.id} className={p.id === abertoId ? 'aberto' : undefined}>
            <button type="button" className="abrir" onClick={() => onAbrir(p.id)}>
              <strong>
                {p.title}
                {p.is_active && <span className="badge-ativo">Em uso</span>}
              </strong>
              <span>
                {p.days.map((d) => nomeCurtoDoDia(d.weekday)).join(' · ')}
                {' — '}
                {new Date(p.created_at).toLocaleDateString('pt-BR')}
              </span>
            </button>
            <button
              type="button"
              className="excluir"
              aria-label={`Excluir ${p.title}`}
              onClick={() => onExcluir(p.id)}
            >
              Excluir
            </button>
          </li>
        ))}
      </ul>
    </section>
  )
}
