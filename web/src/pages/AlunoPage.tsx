import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router'
import { api } from '../api'
import type { PlanoSalvo } from '../types'
import { porQuem } from '../types'

type Dados = Awaited<ReturnType<typeof api.aluno>>

const dataCurta = (iso: string) => iso.split('-').reverse().slice(0, 2).join('/')

// O personal olhando um aluno: planos, últimos treinos e atalhos.
export function AlunoPage() {
  const { id } = useParams()
  const [dados, setDados] = useState<Dados | null>(null)
  const [erro, setErro] = useState<string | null>(null)

  useEffect(() => {
    let ativo = true
    api
      .aluno(Number(id))
      .then((d) => ativo && setDados(d))
      .catch((err) => ativo && setErro(err.message))
    return () => {
      ativo = false
    }
  }, [id])

  if (erro) return <div className="card erro">⚠️ {erro}</div>
  if (!dados) return <p className="vazio">Carregando…</p>

  return (
    <section className="aluno-pagina">
      <Link className="voltar" to="/alunos">← Alunos</Link>
      <h2>{dados.name}</h2>

      <div className="acoes">
        <Link className="botao" to={`/alunos/${id}/novo`}>Montar plano com IA</Link>
        <Link className="botao-contorno" to={`/alunos/${id}/progresso`}>Ver progresso</Link>
      </div>

      <div className="card meus-treinos">
        <h2>Planos</h2>
        {dados.plans.length === 0 ? (
          <p className="contexto">Nenhum plano ainda.</p>
        ) : (
          <ul>
            {dados.plans.map((p: PlanoSalvo) => (
              <li key={p.id}>
                <Link className="abrir" to={`/treinos/${p.id}`}>
                  <strong>
                    {p.title}
                    {p.is_active && <span className="badge-ativo">Em uso</span>}
                  </strong>
                  <span>{p.created_by ? `montado ${porQuem(p.created_by)}` : ''}</span>
                </Link>
              </li>
            ))}
          </ul>
        )}
      </div>

      <div className="card">
        <h3>Últimos treinos</h3>
        {dados.recent_sessions.length === 0 ? (
          <p className="contexto">Ainda não treinou.</p>
        ) : (
          <table className="tabela-progresso">
            <tbody>
              {dados.recent_sessions.map((t) => (
                <tr key={t.id}>
                  <td>{dataCurta(t.date)}</td>
                  <td>{t.day_name}</td>
                  <td>{t.done_count === t.exercise_count ? '✓ completo' : `${t.done_count}/${t.exercise_count} exercícios`}</td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
      </div>
    </section>
  )
}
