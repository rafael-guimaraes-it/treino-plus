import { NavLink, Route, Routes } from 'react-router'
import './App.css'
import { HojePage } from './pages/HojePage'
import { NovoTreinoPage } from './pages/NovoTreinoPage'
import { PlanoPage } from './pages/PlanoPage'
import { SessaoPage } from './pages/SessaoPage'
import { TreinosPage } from './pages/TreinosPage'

// App virou só o "esqueleto": cabeçalho, menu e qual tela aparece em cada URL.
// Cada tela busca os próprios dados (pages/).
function App() {
  return (
    <div className="page">
      <header className="header">
        <h1>Treino+</h1>
        <nav className="menu">
          {/* "end": senão o link "/" ficaria ativo em todas as rotas */}
          <NavLink to="/" end>Hoje</NavLink>
          <NavLink to="/treinos" end>Meus treinos</NavLink>
          <NavLink to="/treinos/novo">Novo treino</NavLink>
        </nav>
      </header>

      <main>
        <Routes>
          <Route path="/" element={<HojePage />} />
          <Route path="/treinos" element={<TreinosPage />} />
          {/* /treinos/novo vem antes de /treinos/:id para "novo" não ser lido como id.
              (o React Router já prioriza rotas fixas, mas a ordem deixa explícito) */}
          <Route path="/treinos/novo" element={<NovoTreinoPage />} />
          <Route path="/treinos/:id" element={<PlanoPage />} />
          <Route path="/sessoes/:id" element={<SessaoPage />} />
          <Route path="*" element={<p className="vazio">Página não encontrada.</p>} />
        </Routes>
      </main>
    </div>
  )
}

export default App
