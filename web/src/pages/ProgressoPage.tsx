import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router'
import { api } from '../api'
import type { PontoGrafico } from '../components/GraficoLinha'
import { GraficoLinha } from '../components/GraficoLinha'
import type { PontoProgresso, Progresso } from '../types'
import { mostrarCarga } from '../types'

// Cada métrica responde a uma pergunta diferente. Uma por vez no gráfico:
// duas escalas no mesmo gráfico (kg e "kg×reps") confundem mais do que ajudam.
type Metrica = 'carga_max' | 'e1rm' | 'volume_kg' | 'reps_total'

const METRICAS: Record<Metrica, { nome: string; explica: string; unidade: string }> = {
  carga_max: { nome: 'Carga máx.', explica: 'A maior carga usada em cada treino.', unidade: 'kg' },
  e1rm: {
    nome: '1RM estimado',
    explica: 'Quanto você levantaria numa repetição só, estimado pela fórmula de Epley a partir da melhor série (até 12 reps). Sobe tanto com mais carga quanto com mais reps.',
    unidade: 'kg',
  },
  volume_kg: { nome: 'Volume', explica: 'Soma de carga × reps de todas as séries do treino.', unidade: 'kg' },
  reps_total: { nome: 'Reps', explica: 'Total de repetições no treino.', unidade: 'reps' },
}

const dataCurta = (iso: string) => iso.split('-').reverse().slice(0, 2).join('/')
const formatar = (v: number, unidade: string) => `${mostrarCarga(v)} ${unidade}`

const detalhe = (p: PontoProgresso) =>
  p.carga_max === null
    ? `${p.reps_total} reps em ${p.series} séries`
    : `melhor série: ${mostrarCarga(p.carga_max)} kg × ${p.reps_na_carga_max}`

export function ProgressoPage() {
  // Em /alunos/:id/progresso, é o personal vendo o progresso do aluno.
  const { id: alunoId } = useParams()
  const [dados, setDados] = useState<Progresso | null>(null)
  const [erro, setErro] = useState<string | null>(null)
  const [exercicioId, setExercicioId] = useState<number | null>(null)
  const [metrica, setMetrica] = useState<Metrica>('carga_max')
  const [verTabela, setVerTabela] = useState(false)

  useEffect(() => {
    let ativo = true
    const pedido = alunoId ? api.progressoDoAluno(Number(alunoId)) : api.progresso()
    pedido
      .then((d) => {
        if (!ativo) return
        setDados(d)
        // Abre no primeiro exercício que já tem treino registrado.
        setExercicioId((d.exercicios.find((e) => e.pontos.length > 0) ?? d.exercicios[0])?.id ?? null)
      })
      .catch((err) => ativo && setErro(err.message))
    return () => {
      ativo = false
    }
  }, [alunoId])

  if (erro) return <div className="card erro">⚠️ {erro}</div>
  if (!dados) return <p className="vazio">Carregando…</p>

  if (!dados.plano && alunoId) {
    return <div className="card vazio-card"><p>Este aluno ainda não tem um plano em uso.</p></div>
  }

  if (!dados.plano) {
    return (
      <div className="card vazio-card">
        <p>Escolha o plano que você está seguindo para ver a evolução.</p>
        <Link className="botao" to="/treinos">Escolher plano</Link>
      </div>
    )
  }

  const exercicio = dados.exercicios.find((e) => e.id === exercicioId)
  const pontos = exercicio?.pontos ?? []
  // Só oferece as métricas que existem para esse exercício (flexão não tem carga).
  const disponiveis = (Object.keys(METRICAS) as Metrica[]).filter((m) => pontos.some((p) => p[m] !== null))
  const m = disponiveis.includes(metrica) ? metrica : disponiveis[0]
  const info = m ? METRICAS[m] : null

  const serie: PontoGrafico[] = m
    ? pontos
        .filter((p) => p[m] !== null)
        .map((p) => ({ data: p.data, valor: p[m] as number, detalhe: detalhe(p) }))
    : []
  const primeiro = serie[0]
  const atual = serie[serie.length - 1]
  const variacao = primeiro && atual ? atual.valor - primeiro.valor : 0

  // Agrupa os exercícios pelo dia do plano no seletor.
  const dias = [...new Set(dados.exercicios.map((e) => e.dia_nome))]

  return (
    <section className="progresso-pagina">
      <p className="contexto">
        Plano: <Link to={`/treinos/${dados.plano.id}`}>{dados.plano.titulo}</Link>
      </p>

      <label className="seletor">
        Exercício
        <select value={exercicioId ?? ''} onChange={(e) => setExercicioId(Number(e.target.value))}>
          {dias.map((dia) => (
            <optgroup key={dia} label={dia}>
              {dados.exercicios
                .filter((e) => e.dia_nome === dia)
                .map((e) => (
                  <option key={e.id} value={e.id}>
                    {e.nome}
                    {e.pontos.length === 0 ? ' (sem registros)' : ''}
                  </option>
                ))}
            </optgroup>
          ))}
        </select>
      </label>

      {serie.length === 0 || !info ? (
        <div className="card vazio-card">
          <p>Nenhuma série registrada neste exercício ainda.</p>
        </div>
      ) : (
        <div className="card">
          <div className="metricas" role="group" aria-label="Métrica">
            {disponiveis.map((d) => (
              <button
                type="button"
                key={d}
                className={d === m ? 'metrica ativa' : 'metrica'}
                aria-pressed={d === m}
                onClick={() => setMetrica(d)}
              >
                {METRICAS[d].nome}
              </button>
            ))}
          </div>
          <p className="metrica-explica">{info.explica}</p>

          <div className="destaque">
            <span className="destaque-valor">{formatar(atual.valor, info.unidade)}</span>
            {serie.length > 1 && (
              <span className="destaque-variacao">
                {variacao > 0 ? '▲ +' : variacao < 0 ? '▼ ' : '= '}
                {variacao !== 0 && formatar(variacao, info.unidade)} desde {dataCurta(primeiro.data)}
              </span>
            )}
          </div>

          {serie.length < 2 ? (
            <p className="contexto">Registre mais um treino deste exercício para ver a evolução no gráfico.</p>
          ) : (
            <GraficoLinha
              pontos={serie}
              formatar={(v) => formatar(v, info.unidade)}
              descricao={`${info.nome} de ${exercicio!.nome}: de ${formatar(primeiro.valor, info.unidade)} em ${dataCurta(primeiro.data)} para ${formatar(atual.valor, info.unidade)} em ${dataCurta(atual.data)}.`}
            />
          )}

          {/* A tabela é a versão acessível do gráfico: todo valor do tooltip está nela */}
          <button type="button" className="link-botao" onClick={() => setVerTabela(!verTabela)}>
            {verTabela ? 'Esconder tabela' : 'Ver tabela'}
          </button>
          {verTabela && (
            <table className="tabela-progresso">
              <thead>
                <tr>
                  <th>Data</th>
                  <th>{info.nome}</th>
                  <th>Detalhe</th>
                </tr>
              </thead>
              <tbody>
                {serie.map((p) => (
                  <tr key={p.data}>
                    <td>{dataCurta(p.data)}</td>
                    <td>{formatar(p.valor, info.unidade)}</td>
                    <td>{p.detalhe}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
        </div>
      )}
    </section>
  )
}
