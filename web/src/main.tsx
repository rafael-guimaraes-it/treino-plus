import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import { BrowserRouter } from 'react-router'
import './index.css'
import App from './App.tsx'

createRoot(document.getElementById('root')!).render(
  <StrictMode>
    {/* BrowserRouter: as telas viram URLs de verdade (/treinos, /sessoes/3...).
        Voltar do navegador e F5 funcionam, e dá pra favoritar o treino. */}
    <BrowserRouter>
      <App />
    </BrowserRouter>
  </StrictMode>,
)
