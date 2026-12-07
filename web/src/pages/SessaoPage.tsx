import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router'
import { api } from '../api'
import type { Sessao } from '../types'
import { formatarData } from '../types'

// Modo treino: um dia só, pensado pra usar no celular entre uma série e outra.
export function SessaoPage() {
  const { id } = useParams()
  const [sessao, setSessao] = useState<Sessao | null>(null)
  const [erro, setErro] = useState<string | null>(null)

  useEffect(() => {
    let ativo = true
    api
      .buscarSessao(Number(id))
      .then((s) => ativo && setSessao(s))
      .catch((err) => ativo && setErro(err.message))
    return () => {
      ativo = false
    }
  }, [id])

  // Atualização otimista: marca na hora e desfaz se o back falhar.
  async function marcar(exercicioId: number, feito: boolean) {
    if (!sessao) return
    const aplicar = (valor: boolean) =>
      setSessao((atual) =>
        atual && {
          ...atual,
          exercicios: atual.exercicios.map((ex) =>
            ex.id === exercicioId ? { ...ex, feito: valor } : ex,
          ),
        },
      )

    aplicar(feito)
    setErro(null)
    try {
      await api.marcarExercicio(sessao.id, exercicioId, feito)
    } catch (err) {
      aplicar(!feito)
      setErro(err instanceof Error ? err.message : 'Erro inesperado.')
    }
  }

  if (!sessao) {
    return erro ? <div className="card erro">⚠️ {erro}</div> : <p className="vazio">Carregando…</p>
  }

  const feitos = sessao.exercicios.filter((e) => e.feito).length
  const total = sessao.exercicios.length
  const completo = feitos === total

  return (
    <section className="sessao">
      {sessao.plano_id && (
        <Link className="voltar" to={`/treinos/${sessao.plano_id}`}>← Ver o plano</Link>
      )}

      <span className="dia-semana">{formatarData(sessao.data_sessao)}</span>
      <h2>{sessao.dia_nome}</h2>

      <div className="barra" aria-label={`${feitos} de ${total} exercícios feitos`}>
        <div className="barra-preenchida" style={{ width: `${(feitos / total) * 100}%` }} />
      </div>
      <p className={completo ? 'progresso completo' : 'progresso'}>
        {completo ? 'Treino concluído! 💪' : `${feitos} de ${total} feitos`}
      </p>

      {erro && <div className="card erro">⚠️ {erro}</div>}

      <ul className="lista-sessao">
        {sessao.exercicios.map((ex) => (
          <li key={ex.id} className={ex.feito ? 'feito' : undefined}>
            {/* O label inteiro é clicável: alvo grande pro dedo, no meio do treino */}
            <label>
              <input
                type="checkbox"
                checked={ex.feito}
                onChange={(e) => marcar(ex.id, e.target.checked)}
              />
              <span className="ex-info">
                <span className="ex-nome">{ex.nome}</span>
                <span className="ex-detalhe">
                  {ex.series} × {ex.repeticoes}
                  {ex.descanso && ` · descanso ${ex.descanso}`}
                </span>
              </span>
            </label>
          </li>
        ))}
      </ul>
    </section>
  )
}
