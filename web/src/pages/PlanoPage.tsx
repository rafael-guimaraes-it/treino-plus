import { useEffect, useState } from 'react'
import { useNavigate, useParams } from 'react-router'
import { api } from '../api'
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
    return () => {
      ativo = false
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
      <h2>{plano.titulo}</h2>

      <div className="acoes">
        {plano.ativo ? (
          <span className="salvo">✓ Plano em uso — aparece em "Hoje"</span>
        ) : (
          <button type="button" onClick={usarEstePlano}>Usar este plano</button>
        )}
      </div>

      {erroTreino && <div className="card erro">⚠️ {erroTreino}</div>}
      {erro && <div className="card erro">⚠️ {erro}</div>}

      <div className="dias">
        {plano.dias.map((dia) => (
          <DiaTreino
            key={dia.id}
            dia={dia}
            ehHoje={dia.dia_semana === diaDaSemanaHoje()}
            iniciando={iniciandoDia === dia.id}
            onTreinar={() => iniciar(dia.id!)}
          />
        ))}
      </div>

      <div className="acoes rodape">
        <button type="button" className="perigo" onClick={excluir}>Excluir treino</button>
      </div>
    </section>
  )
}
