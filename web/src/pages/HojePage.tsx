import { useEffect, useState } from 'react'
import { Link } from 'react-router'
import { api } from '../api'
import { useIniciarTreino } from '../hooks/useIniciarTreino'
import type { PlanoSalvo } from '../types'
import { diaDaSemanaHoje, nomeDoDia } from '../types'

export function HojePage() {
  const [plano, setPlano] = useState<PlanoSalvo | null>(null)
  const [temPlanos, setTemPlanos] = useState(false)
  const [carregando, setCarregando] = useState(true)
  const [erro, setErro] = useState<string | null>(null)
  const { iniciar, iniciandoDia, erroTreino } = useIniciarTreino()

  useEffect(() => {
    let ativo = true // se o usuário sair da tela antes da resposta, ignora o resultado
    api
      .listarPlanos()
      .then((planos) => {
        if (!ativo) return
        setTemPlanos(planos.length > 0)
        setPlano(planos.find((p) => p.is_active) ?? null)
      })
      .catch((err) => ativo && setErro(err.message))
      .finally(() => ativo && setCarregando(false))
    return () => {
      ativo = false
    }
  }, [])

  if (carregando) return <p className="vazio">Carregando…</p>
  if (erro) return <div className="card erro">⚠️ {erro}</div>

  // Tem planos, mas nenhum ativo (ex.: o ativo foi excluído).
  if (!plano && temPlanos) {
    return (
      <div className="card vazio-card">
        <p>Nenhum plano está em uso. Escolha qual treino você está seguindo.</p>
        <Link className="botao" to="/treinos">Escolher plano</Link>
      </div>
    )
  }

  if (!plano) {
    return (
      <div className="card vazio-card">
        <p>Você ainda não tem um treino salvo.</p>
        <Link className="botao" to="/treinos/novo">Montar meu treino</Link>
      </div>
    )
  }

  const hoje = diaDaSemanaHoje()
  const diaDeHoje = plano.days.find((d) => d.weekday === hoje)
  // Próximo dia de treino: menor distância "pra frente" na semana (dá a volta no domingo).
  const proximo = [...plano.days].sort(
    (a, b) => ((a.weekday - hoje + 7) % 7) - ((b.weekday - hoje + 7) % 7),
  ).find((d) => d.weekday !== hoje)

  return (
    <section>
      <p className="contexto">
        Plano: <Link to={`/treinos/${plano.id}`}>{plano.title}</Link>
      </p>

      {diaDeHoje?.id ? (
        <div className="card hoje-card">
          <span className="dia-semana">Hoje · {nomeDoDia(hoje)}</span>
          <h2>{diaDeHoje.name}</h2>
          <span className="foco">{diaDeHoje.focus}</span>
          <button
            type="button"
            className="botao grande"
            onClick={() => iniciar(diaDeHoje.id!)}
            disabled={iniciandoDia !== null}
          >
            {iniciandoDia ? 'Abrindo…' : 'Treinar agora'}
          </button>
        </div>
      ) : (
        <div className="card hoje-card">
          <span className="dia-semana">Hoje · {nomeDoDia(hoje)}</span>
          <h2>Dia de descanso 😴</h2>
          {proximo && (
            <p className="foco">
              Próximo treino: <strong>{nomeDoDia(proximo.weekday)}</strong> — {proximo.name}
            </p>
          )}
        </div>
      )}

      {erroTreino && <div className="card erro">⚠️ {erroTreino}</div>}
    </section>
  )
}
