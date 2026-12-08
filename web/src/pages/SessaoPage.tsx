import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router'
import { api } from '../api'
import { ExercicioSessaoCard } from '../components/ExercicioSessaoCard'
import type { ExercicioSessao, Sessao } from '../types'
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

  // Troca um exercício pela versão que o back devolveu ao salvar/apagar uma série.
  // O "último treino" não vem nessa resposta (não muda), então é mantido do estado atual.
  function atualizarExercicio(novo: ExercicioSessao) {
    setSessao((atual) =>
      atual && {
        ...atual,
        exercicios: atual.exercicios.map((ex) =>
          ex.id === novo.id ? { ...novo, ultimo_treino: ex.ultimo_treino } : ex,
        ),
      },
    )
  }

  // Aqui não é otimista: a série só aparece como registrada depois que o back confirma.
  // Errar uma carga silenciosamente é pior do que esperar meio segundo.
  async function salvarSerie(exercicioId: number, numero: number, cargaKg: number | null, reps: number) {
    if (!sessao) return
    atualizarExercicio(await api.salvarSerie(sessao.id, exercicioId, numero, cargaKg, reps))
  }

  async function apagarSerie(exercicioId: number, numero: number) {
    if (!sessao) return
    atualizarExercicio(await api.apagarSerie(sessao.id, exercicioId, numero))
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
          <ExercicioSessaoCard
            key={ex.id}
            ex={ex}
            onMarcar={(feito) => marcar(ex.id, feito)}
            onSalvarSerie={(n, carga, reps) => salvarSerie(ex.id, n, carga, reps)}
            onApagarSerie={(n) => apagarSerie(ex.id, n)}
          />
        ))}
      </ul>
    </section>
  )
}
