import { useEffect, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import { api } from '../api'
import { Autoria, EditandoAgora } from '../components/Autoria'
import { DiaTreino } from '../components/DiaTreino'
import { useIniciarTreino } from '../hooks/useIniciarTreino'
import type { PlanoSalvo } from '../types'
import { diaDaSemanaHoje } from '../types'

export function PlanoPage() {
  const { id } = useParams() // sempre string: "/treinos/3" → "3"
  const navigate = useNavigate()
  const [plano, setPlano] = useState<PlanoSalvo | null>(null)
  const [erro, setErro] = useState<string | null>(null)
  const { iniciar, iniciandoDia, erroTreino } = useIniciarTreino()

  useEffect(() => {
    let ativo = true
    api
      .buscarPlano(Number(id))
      .then((p) => ativo && setPlano(p))
      .catch((err) => ativo && setErro(err.message))

    // Confere de 30 em 30 s se alguém abriu o editor deste plano (aviso "editando agora").
    const timer = setInterval(() => {
      api.buscarPlano(Number(id)).then((p) => ativo && setPlano(p)).catch(() => {})
    }, 30_000)

    return () => {
      ativo = false
      clearInterval(timer)
    }
  }, [id]) // [id]: se a URL mudar para outro plano, busca de novo

  async function usarEstePlano() {
    if (!plano) return
    setErro(null)
    try {
      setPlano(await api.ativarPlano(plano.id))
    } catch (err) {
      setErro(err instanceof Error ? err.message : 'Erro inesperado.')
    }
  }

  async function excluir() {
    if (!plano || !window.confirm('Excluir este treino? O histórico de sessões é mantido.')) return
    try {
      await api.excluirPlano(plano.id)
      navigate('/treinos')
    } catch (err) {
      setErro(err instanceof Error ? err.message : 'Erro inesperado.')
    }
  }

  if (!plano) {
    return erro ? <div className="card erro">⚠️ {erro}</div> : <p className="vazio">Carregando…</p>
  }

  return (
    <section className="resultado">
      {/* O personal vendo o plano de um aluno */}
      {!plano.is_mine && plano.owner && (
        <Link className="voltar" to={`/alunos/${plano.owner.id}`}>← {plano.owner.name}</Link>
      )}
      <h2>{plano.title}</h2>
      <Autoria plano={plano} />
      <EditandoAgora pessoas={plano.editing_now ?? []} />

      <div className="acoes">
        {plano.is_active ? (
          <span className="salvo">
            ✓ {plano.is_mine ? 'Plano em uso — aparece em "Hoje"' : `Plano em uso por ${plano.owner?.name}`}
          </span>
        ) : (
          <button type="button" onClick={usarEstePlano}>
            {plano.is_mine ? 'Usar este plano' : `Definir como plano em uso de ${plano.owner?.name}`}
          </button>
        )}
        <Link className="botao-contorno" to={`/treinos/${plano.id}/editar`}>Editar plano</Link>
      </div>

      {erroTreino && <div className="card erro">⚠️ {erroTreino}</div>}
      {erro && <div className="card erro">⚠️ {erro}</div>}

      <div className="dias">
        {plano.days.map((dia) => (
          <DiaTreino
            key={dia.id}
            dia={dia}
            ehHoje={dia.weekday === diaDaSemanaHoje()}
            iniciando={iniciandoDia === dia.id}
            // Só o dono treina: o personal monta e edita, mas não registra treino pelo aluno.
            onTreinar={plano.is_mine ? () => iniciar(dia.id!) : undefined}
          />
        ))}
      </div>

      {plano.is_mine && (
        <div className="acoes rodape">
          <button type="button" className="perigo" onClick={excluir}>Excluir treino</button>
        </div>
      )}
    </section>
  )
}
