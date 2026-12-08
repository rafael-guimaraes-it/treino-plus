import { Navigate, NavLink, Route, Routes } from 'react-router'
import './App.css'
import { useAuth } from './auth/AuthContext'
import { AlunoPage } from './pages/AlunoPage'
import { AlunosPage } from './pages/AlunosPage'
import { CadastroPage } from './pages/CadastroPage'
import { ContaPage } from './pages/ContaPage'
import { EditarPlanoPage } from './pages/EditarPlanoPage'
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
              {/* Para o personal, os alunos vêm primeiro: é o que ele mais usa */}
              {usuario.papel === 'personal' && <NavLink to="/alunos">Alunos</NavLink>}
              {/* "end": senão o link "/" ficaria ativo em todas as rotas */}
              <NavLink to="/" end>Hoje</NavLink>
              <NavLink to="/treinos" end>Treinos</NavLink>
              <NavLink to="/progresso">Progresso</NavLink>
              <NavLink to="/treinos/novo">Novo</NavLink>
            </nav>
            <p className="conta">
              <NavLink to="/conta">{usuario.nome}</NavLink>
              {' · '}
              <button type="button" className="link-botao" onClick={sair}>Sair</button>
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
            <Route path="/treinos/:id/editar" element={<EditarPlanoPage />} />
            <Route path="/sessoes/:id" element={<SessaoPage />} />
            <Route path="/progresso" element={<ProgressoPage />} />
            <Route path="/conta" element={<ContaPage />} />
            {/* Telas do personal (a API devolve 404 para quem não é personal do aluno) */}
            <Route path="/alunos" element={<AlunosPage />} />
            <Route path="/alunos/:id" element={<AlunoPage />} />
            <Route path="/alunos/:id/novo" element={<NovoTreinoPage />} />
            <Route path="/alunos/:id/progresso" element={<ProgressoPage />} />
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
