import { useState } from 'react'
import './App.css'

// Base da API. A porta 8001 é a que o Laravel do Treino+ usa
// (a 8000 fica pro sistema da clínica). Depois dá pra mover isso pra um .env do Vite.
const API_BASE = 'http://localhost:8001'

// Tipos do que a IA devolve — espelham o JSON pedido no prompt do back.
type Exercicio = {
  nome: string
  series: number
  repeticoes: string
  descanso: string
}
type Dia = {
  nome: string
  foco: string
  exercicios: Exercicio[]
}
type Plano = {
  titulo: string
  dias: Dia[]
}

type Form = {
  goal: string
  days_per_week: number
  level: string
  equipment: string
}

const OBJETIVOS = [
  { v: 'hipertrofia', l: 'Hipertrofia (ganhar massa)' },
  { v: 'forca', l: 'Força' },
  { v: 'emagrecimento', l: 'Emagrecimento' },
  { v: 'condicionamento', l: 'Condicionamento' },
]
const NIVEIS = [
  { v: 'iniciante', l: 'Iniciante' },
  { v: 'intermediario', l: 'Intermediário' },
  { v: 'avancado', l: 'Avançado' },
]
const EQUIPAMENTOS = [
  { v: 'academia_completa', l: 'Academia completa' },
  { v: 'halteres', l: 'Só halteres em casa' },
  { v: 'casa_sem_equipamento', l: 'Casa, sem equipamento' },
]

function App() {
  const [form, setForm] = useState<Form>({
    goal: 'hipertrofia',
    days_per_week: 4,
    level: 'iniciante',
    equipment: 'academia_completa',
  })
  const [plano, setPlano] = useState<Plano | null>(null)
  const [loading, setLoading] = useState(false)
  const [erro, setErro] = useState<string | null>(null)

  async function gerarTreino(e: React.FormEvent) {
    e.preventDefault()
    setLoading(true)
    setErro(null)
    setPlano(null)

    try {
      const resp = await fetch(`${API_BASE}/api/plan/generate`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify(form),
      })

      const data = await resp.json()

      if (!resp.ok) {
        throw new Error(data.error ?? 'Erro ao gerar o treino.')
      }

      setPlano(data as Plano)
    } catch (err) {
      setErro(err instanceof Error ? err.message : 'Erro inesperado.')
    } finally {
      setLoading(false)
    }
  }

  return (
    <div className="page">
      <header className="header">
        <h1>Treino+</h1>
        <p>Monte seu treino com IA</p>
      </header>

      <form className="card form" onSubmit={gerarTreino}>
        <label>
          Objetivo
          <select
            value={form.goal}
            onChange={(e) => setForm({ ...form, goal: e.target.value })}
          >
            {OBJETIVOS.map((o) => (
              <option key={o.v} value={o.v}>{o.l}</option>
            ))}
          </select>
        </label>

        <label>
          Dias por semana
          <select
            value={form.days_per_week}
            onChange={(e) => setForm({ ...form, days_per_week: Number(e.target.value) })}
          >
            {[1, 2, 3, 4, 5, 6, 7].map((n) => (
              <option key={n} value={n}>{n}</option>
            ))}
          </select>
        </label>

        <label>
          Nível
          <select
            value={form.level}
            onChange={(e) => setForm({ ...form, level: e.target.value })}
          >
            {NIVEIS.map((o) => (
              <option key={o.v} value={o.v}>{o.l}</option>
            ))}
          </select>
        </label>

        <label>
          Equipamento
          <select
            value={form.equipment}
            onChange={(e) => setForm({ ...form, equipment: e.target.value })}
          >
            {EQUIPAMENTOS.map((o) => (
              <option key={o.v} value={o.v}>{o.l}</option>
            ))}
          </select>
        </label>

        <button type="submit" disabled={loading}>
          {loading ? 'Gerando…' : 'Gerar treino'}
        </button>
      </form>

      {erro && <div className="card erro">⚠️ {erro}</div>}

      {plano && (
        <section className="resultado">
          <h2>{plano.titulo}</h2>
          <div className="dias">
            {plano.dias.map((dia, i) => (
              <div className="card dia" key={i}>
                <h3>{dia.nome}</h3>
                <span className="foco">{dia.foco}</span>
                <table>
                  <thead>
                    <tr>
                      <th>Exercício</th>
                      <th>Séries</th>
                      <th>Reps</th>
                      <th>Descanso</th>
                    </tr>
                  </thead>
                  <tbody>
                    {dia.exercicios.map((ex, j) => (
                      <tr key={j}>
                        <td>{ex.nome}</td>
                        <td>{ex.series}</td>
                        <td>{ex.repeticoes}</td>
                        <td>{ex.descanso}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            ))}
          </div>
        </section>
      )}
    </div>
  )
}

export default App
