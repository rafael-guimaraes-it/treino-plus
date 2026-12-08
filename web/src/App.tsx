import { Navigate, NavLink, Route, Routes } from 'react-router'
import './App.css'
import { useAuth } from './auth/AuthContext'
import { CadastroPage } from './pages/CadastroPage'
import { EntrarPage } from './pages/EntrarPage'
import { HojePage } from './pages/HojePage'
import { NovoTreinoPage } from './pages/NovoTreinoPage'
import { PlanoPage } from './pages/PlanoPage'
import { ProgressoPage } from './pages/ProgressoPage'
import { SessaoPage } from './pages/SessaoPage'
import { TreinosPage } from './pages/TreinosPage'

// App é o "esqueleto": cabeçalho, menu e qual tela aparece em cada URL.
// Sem login, só existem as telas de entrar e cadastrar; qualquer outra URL leva ao login.
function App() {
  const { usuario, carregando, sair } = useAuth()

  if (carregando) return <p className="vazio">Carregando…</p>

  return (
    <div className="page">
      <header className="header">
        <h1>Treino+</h1>
        {usuario ? (
          <>
            <nav className="menu">
              {/* "end": senão o link "/" ficaria ativo em todas as rotas */}
              <NavLink to="/" end>Hoje</NavLink>
              <NavLink to="/treinos" end>Treinos</NavLink>
              <NavLink to="/progresso">Progresso</NavLink>
              <NavLink to="/treinos/novo">Novo</NavLink>
            </nav>
            <p className="conta">
              {usuario.nome} · <button type="button" className="link-botao" onClick={sair}>Sair</button>
            </p>
          </>
        ) : (
          <p>Monte seu treino com IA</p>
        )}
      </header>

      <main>
        {usuario ? (
          <Routes>
            <Route path="/" element={<HojePage />} />
            <Route path="/treinos" element={<TreinosPage />} />
            <Route path="/treinos/novo" element={<NovoTreinoPage />} />
            <Route path="/treinos/:id" element={<PlanoPage />} />
            <Route path="/sessoes/:id" element={<SessaoPage />} />
            <Route path="/progresso" element={<ProgressoPage />} />
            {/* já logado, /entrar e /cadastro voltam para o início */}
            <Route path="/entrar" element={<Navigate to="/" replace />} />
            <Route path="/cadastro" element={<Navigate to="/" replace />} />
            <Route path="*" element={<p className="vazio">Página não encontrada.</p>} />
          </Routes>
        ) : (
          <Routes>
            <Route path="/entrar" element={<EntrarPage />} />
            <Route path="/cadastro" element={<CadastroPage />} />
            <Route path="*" element={<Navigate to="/entrar" replace />} />
          </Routes>
        )}
      </main>
    </div>
  )
}

export default App
