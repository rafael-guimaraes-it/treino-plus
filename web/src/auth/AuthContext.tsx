import { createContext, useCallback, useContext, useEffect, useState } from 'react'
import type { ReactNode } from 'react'
import { api, quandoPerderSessao } from '../api'
import type { Usuario } from '../types'

type Auth = {
  usuario: Usuario | null
  carregando: boolean // ainda conferindo se já existe sessão (ao abrir o app)
  entrar: (email: string, senha: string) => Promise<void>
  cadastrar: (nome: string, email: string, senha: string, confirmacao: string, papel: 'aluno' | 'personal') => Promise<void>
  sair: () => Promise<void>
  atualizar: (u: Usuario) => void // depois de vincular personal, trocar código...
}

const AuthContext = createContext<Auth | null>(null)

// Quem está logado fica num Context: qualquer tela lê com useAuth(), sem passar
// o usuário de componente em componente.
export function AuthProvider({ children }: { children: ReactNode }) {
  const [usuario, setUsuario] = useState<Usuario | null>(null)
  const [carregando, setCarregando] = useState(true)

  // Ao abrir o app: o cookie de sessão é httpOnly (o JavaScript não o lê),
  // então a única forma de saber se há alguém logado é perguntar à API.
  useEffect(() => {
    api
      .eu()
      .then(setUsuario)
      .catch(() => setUsuario(null))
      .finally(() => setCarregando(false))
  }, [])

  // Se qualquer chamada voltar 401 (sessão expirou), volta para o login.
  useEffect(() => {
    quandoPerderSessao(() => setUsuario(null))
    return () => quandoPerderSessao(null)
  }, [])

  const entrar = useCallback(async (email: string, senha: string) => {
    setUsuario(await api.entrar(email, senha))
  }, [])

  const cadastrar = useCallback(
    async (nome: string, email: string, senha: string, confirmacao: string, papel: 'aluno' | 'personal') => {
      setUsuario(await api.cadastrar(nome, email, senha, confirmacao, papel))
    },
    [],
  )

  const sair = useCallback(async () => {
    await api.sair()
    try {
      sessionStorage.clear() // rascunho de treino não fica para o próximo que usar o navegador
    } catch {
      // storage indisponível: nada a limpar
    }
    setUsuario(null)
  }, [])

  return (
    <AuthContext.Provider value={{ usuario, carregando, entrar, cadastrar, sair, atualizar: setUsuario }}>
      {children}
    </AuthContext.Provider>
  )
}

// eslint-disable-next-line react-refresh/only-export-components -- o hook mora junto do Provider
export function useAuth(): Auth {
  const ctx = useContext(AuthContext)
  if (!ctx) throw new Error('useAuth precisa estar dentro de <AuthProvider>')
  return ctx
}
