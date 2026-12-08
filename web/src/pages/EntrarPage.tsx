import { useState } from 'react'
import { Link } from 'react-router'
import { ErroApi } from '../api'
import { useAuth } from '../auth/AuthContext'

export function EntrarPage() {
  const { entrar } = useAuth()
  const [email, setEmail] = useState('')
  const [senha, setSenha] = useState('')
  const [erro, setErro] = useState<string | null>(null)
  const [enviando, setEnviando] = useState(false)

  async function enviar(e: React.FormEvent) {
    e.preventDefault()
    setErro(null)
    setEnviando(true)
    try {
      await entrar(email, senha) // ao entrar, o App troca para as telas do app sozinho
    } catch (err) {
      setErro(err instanceof ErroApi ? err.message : 'Não foi possível entrar agora.')
      setEnviando(false)
    }
  }

  return (
    <form className="card form-conta" onSubmit={enviar}>
      <h2>Entrar</h2>
      <label>
        E-mail
        <input type="email" autoComplete="email" required value={email} onChange={(e) => setEmail(e.target.value)} />
      </label>
      <label>
        Senha
        <input
          type="password"
          autoComplete="current-password"
          required
          value={senha}
          onChange={(e) => setSenha(e.target.value)}
        />
      </label>
      {erro && <p className="erro-campo" role="alert">{erro}</p>}
      <button type="submit" className="botao" disabled={enviando}>
        {enviando ? 'Entrando…' : 'Entrar'}
      </button>
      <p className="contexto">
        Ainda não tem conta? <Link to="/cadastro">Cadastre-se</Link>
      </p>
    </form>
  )
}
