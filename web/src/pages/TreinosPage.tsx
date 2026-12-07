import { useEffect, useState } from 'react'
import { Link, useNavigate } from 'react-router'
import { api } from '../api'
import { MeusTreinos } from '../components/MeusTreinos'
import type { PlanoSalvo } from '../types'

export function TreinosPage() {
  const navigate = useNavigate()
  const [planos, setPlanos] = useState<PlanoSalvo[] | null>(null)
  const [erro, setErro] = useState<string | null>(null)

  useEffect(() => {
    let ativo = true
    api
      .listarPlanos()
      .then((p) => ativo && setPlanos(p))
      .catch((err) => ativo && setErro(err.message))
    return () => {
      ativo = false
    }
  }, [])

  async function excluir(id: number) {
    if (!window.confirm('Excluir este treino? O histórico de sessões é mantido.')) return
    setErro(null)
    try {
      await api.excluirPlano(id)
      setPlanos((atual) => atual?.filter((p) => p.id !== id) ?? null)
    } catch (err) {
      setErro(err instanceof Error ? err.message : 'Erro inesperado.')
    }
  }

  if (erro) return <div className="card erro">⚠️ {erro}</div>
  if (!planos) return <p className="vazio">Carregando…</p>

  if (planos.length === 0) {
    return (
      <div className="card vazio-card">
        <p>Nenhum treino salvo ainda.</p>
        <Link className="botao" to="/treinos/novo">Montar meu treino</Link>
      </div>
    )
  }

  return (
    <MeusTreinos
      planos={planos}
      abertoId={null}
      onAbrir={(id) => navigate(`/treinos/${id}`)}
      onExcluir={excluir}
    />
  )
}
