import { useEffect, useState } from 'react'
import './App.css'
import { api } from './api'
import { MeusTreinos } from './components/MeusTreinos'
import type { Form, Plano, PlanoSalvo } from './types'
import { DIAS_SEMANA, nomeDoDia } from './types'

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

const mensagem = (err: unknown) => (err instanceof Error ? err.message : 'Erro inesperado.')

function App() {
  const [form, setForm] = useState<Form>({
    goal: 'hipertrofia',
    level: 'iniciante',
    equipment: 'academia_completa',
    weekdays: [1, 3, 5],
  })
  const [plano, setPlano] = useState<Plano | null>(null)
  const [loading, setLoading] = useState(false)
  const [erro, setErro] = useState<string | null>(null)
  const [salvando, setSalvando] = useState(false)
  // id do plano exibido, se ele já estiver no banco (null = recém-gerado, ainda não salvo)
  const [salvoId, setSalvoId] = useState<number | null>(null)
  const [planos, setPlanos] = useState<PlanoSalvo[]>([])

  // Carrega a lista uma vez, quando a tela abre.
  useEffect(() => {
    api.listarPlanos().then(setPlanos).catch((err) => setErro(mensagem(err)))
  }, [])

  function alternarDia(dia: number) {
    const marcados = form.weekdays.includes(dia)
      ? form.weekdays.filter((d) => d !== dia)
      : [...form.weekdays, dia].sort((a, b) => a - b)
    setForm({ ...form, weekdays: marcados })
  }

  async function gerarTreino(e: React.FormEvent) {
    e.preventDefault()
    setLoading(true)
    setErro(null)
    setPlano(null)
    setSalvoId(null)

    try {
      setPlano(await api.gerarPlano(form))
    } catch (err) {
      setErro(mensagem(err))
    } finally {
      setLoading(false)
    }
  }

  async function salvarTreino() {
    if (!plano) return
    setSalvando(true)
    setErro(null)

    try {
      const salvo = await api.salvarPlano(form, plano)
      setSalvoId(salvo.id)
      setPlanos([salvo, ...planos]) // entra no topo da lista sem precisar buscar tudo de novo
    } catch (err) {
      setErro(mensagem(err))
    } finally {
      setSalvando(false)
    }
  }

  async function abrirTreino(id: number) {
    setErro(null)
    try {
      // A lista não traz os exercícios (resposta leve); o detalhe busca o plano completo.
      const completo = await api.buscarPlano(id)
      setPlano(completo)
      setSalvoId(completo.id)
    } catch (err) {
      setErro(mensagem(err))
    }
  }

  async function excluirTreino(id: number) {
    if (!window.confirm('Excluir este treino? Não dá para desfazer.')) return
    setErro(null)
    try {
      await api.excluirPlano(id)
      setPlanos(planos.filter((p) => p.id !== id))
      if (salvoId === id) {
        setPlano(null)
        setSalvoId(null)
      }
    } catch (err) {
      setErro(mensagem(err))
    }
  }

  return (
    <div className="page">
      <header className="header">
        <h1>Treino+</h1>
        <p>Monte seu treino com IA</p>
      </header>

      <MeusTreinos
        planos={planos}
        abertoId={salvoId}
        onAbrir={abrirTreino}
        onExcluir={excluirTreino}
      />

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

        <fieldset className="weekdays">
          <legend>Dias de treino ({form.weekdays.length}x por semana)</legend>
          <div className="weekdays-lista">
            {DIAS_SEMANA.map((d) => (
              <button
                type="button" // type="button": senão o clique submete o formulário
                key={d.v}
                className={form.weekdays.includes(d.v) ? 'weekday ativo' : 'weekday'}
                aria-pressed={form.weekdays.includes(d.v)}
                onClick={() => alternarDia(d.v)}
              >
                {d.curto}
              </button>
            ))}
          </div>
        </fieldset>

        <button type="submit" className="principal" disabled={loading || form.weekdays.length === 0}>
          {loading ? 'Gerando…' : 'Gerar treino'}
        </button>
      </form>

      {erro && <div className="card erro">⚠️ {erro}</div>}

      {plano && (
        <section className="resultado">
          <h2>{plano.titulo}</h2>

          <div className="acoes">
            {salvoId ? (
              <span className="salvo">✓ Treino salvo</span>
            ) : (
              <button type="button" onClick={salvarTreino} disabled={salvando}>
                {salvando ? 'Salvando…' : 'Salvar treino'}
              </button>
            )}
          </div>

          <div className="dias">
            {plano.dias.map((dia, i) => (
              <div className="card dia" key={i}>
                <span className="dia-semana">{nomeDoDia(dia.dia_semana)}</span>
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
