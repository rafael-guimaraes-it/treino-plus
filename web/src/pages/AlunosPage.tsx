import { useEffect, useState } from 'react'
import { Link } from 'react-router'
import { api } from '../api'
import { useAuth } from '../auth/AuthContext'
import type { AlunoResumo } from '../types'

const dataCurta = (iso: string) => iso.split('-').reverse().slice(0, 2).join('/')

export function AlunosPage() {
  const { usuario } = useAuth()
  const [alunos, setAlunos] = useState<AlunoResumo[] | null>(null)
  const [erro, setErro] = useState<string | null>(null)
  const aprovado = usuario?.situacao_personal === 'aprovado'

  useEffect(() => {
    if (!aprovado) return // pendente ou recusado: a API não lista alunos
    let ativo = true
    api
      .alunos()
      .then((a) => ativo && setAlunos(a))
      .catch((err) => ativo && setErro(err.message))
    return () => {
      ativo = false
    }
  }, [aprovado])

  if (!aprovado) {
    return (
      <div className="card vazio-card">
        <p>
          {usuario?.situacao_personal === 'recusado'
            ? 'Seu cadastro como personal não foi aprovado.'
            : 'Seu cadastro como personal está em análise. Depois de aprovado, seu código de convite aparece na tela Conta e seus alunos aparecem aqui.'}
        </p>
      </div>
    )
  }

  if (erro) return <div className="card erro">⚠️ {erro}</div>
  if (!alunos) return <p className="vazio">Carregando…</p>

  if (alunos.length === 0) {
    return (
      <div className="card vazio-card">
        <p>Nenhum aluno ainda. Passe seu código de convite:</p>
        <p className="codigo-convite">{usuario?.codigo_convite}</p>
        <p className="contexto">O aluno digita o código na tela Conta dele.</p>
      </div>
    )
  }

  return (
    <section className="card meus-treinos">
      <h2>Meus alunos</h2>
      <ul>
        {alunos.map((a) => (
          <li key={a.id}>
            <Link className="abrir" to={`/alunos/${a.id}`}>
              <strong>{a.nome}</strong>
              <span>
                {a.plano_ativo ? a.plano_ativo.titulo : 'sem plano em uso'}
                {' · '}
                {a.ultimo_treino ? `último treino ${dataCurta(a.ultimo_treino)}` : 'ainda não treinou'}
                {a.treinos_7_dias > 0 && ` · ${a.treinos_7_dias} na semana`}
              </span>
            </Link>
          </li>
        ))}
      </ul>
    </section>
  )
}
