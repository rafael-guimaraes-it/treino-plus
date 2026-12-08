import { useState } from 'react'
import { Link } from 'react-router'
import { ErroApi } from '../api'
import { useAuth } from '../auth/AuthContext'
import type { Papel } from '../types'

type Campo = 'name' | 'email' | 'password'

export function CadastroPage() {
  const { cadastrar } = useAuth()
  const [nome, setNome] = useState('')
  const [email, setEmail] = useState('')
  const [senha, setSenha] = useState('')
  const [confirmacao, setConfirmacao] = useState('')
  const [papel, setPapel] = useState<Papel>('student')
  const [erros, setErros] = useState<Partial<Record<Campo, string>>>({})
  const [erroGeral, setErroGeral] = useState<string | null>(null)
  const [enviando, setEnviando] = useState(false)

  async function enviar(e: React.FormEvent) {
    e.preventDefault()
    setErros({})
    setErroGeral(null)
    setEnviando(true)
    try {
      await cadastrar(nome, email, senha, confirmacao, papel)
    } catch (err) {
      // 422: cada mensagem vai para embaixo do seu campo (vêm do Laravel, em português)
      if (err instanceof ErroApi && Object.keys(err.campos).length) {
        setErros(Object.fromEntries(Object.entries(err.campos).map(([k, v]) => [k, v[0]])))
      } else {
        setErroGeral(err instanceof Error ? err.message : 'Não foi possível cadastrar agora.')
      }
      setEnviando(false)
    }
  }

  return (
    <form className="card form-conta" onSubmit={enviar} noValidate>
      <h2>Criar conta</h2>
      <fieldset className="papel">
        <legend>Você é</legend>
        <label>
          <input type="radio" name="papel" checked={papel === 'student'} onChange={() => setPapel('student')} />
          Aluno
        </label>
        <label>
          <input type="radio" name="papel" checked={papel === 'trainer'} onChange={() => setPapel('trainer')} />
          Personal trainer
        </label>
      </fieldset>
      {papel === 'trainer' && (
        <p className="contexto">
          Seu cadastro de personal passa por aprovação. Depois de aprovado, você recebe um código para passar aos
          seus alunos, e só quem digitar o código aparece para você.
        </p>
      )}
      <label>
        Nome
        <input autoComplete="name" value={nome} onChange={(e) => setNome(e.target.value)} aria-invalid={!!erros.name} />
        {erros.name && <span className="erro-campo">{erros.name}</span>}
      </label>
      <label>
        E-mail
        <input
          type="email"
          autoComplete="email"
          value={email}
          onChange={(e) => setEmail(e.target.value)}
          aria-invalid={!!erros.email}
        />
        {erros.email && <span className="erro-campo">{erros.email}</span>}
      </label>
      <label>
        Senha (mínimo 8 caracteres)
        <input
          type="password"
          autoComplete="new-password"
          value={senha}
          onChange={(e) => setSenha(e.target.value)}
          aria-invalid={!!erros.password}
        />
        {erros.password && <span className="erro-campo">{erros.password}</span>}
      </label>
      <label>
        Repita a senha
        <input
          type="password"
          autoComplete="new-password"
          value={confirmacao}
          onChange={(e) => setConfirmacao(e.target.value)}
        />
      </label>
      {erroGeral && <p className="erro-campo" role="alert">{erroGeral}</p>}
      <button type="submit" className="botao" disabled={enviando}>
        {enviando ? 'Criando conta…' : 'Criar conta'}
      </button>
      <p className="contexto">
        Já tem conta? <Link to="/entrar">Entrar</Link>
      </p>
    </form>
  )
}
