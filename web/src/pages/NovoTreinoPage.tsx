import { useEffect, useState } from 'react'
import { useNavigate, useParams } from 'react-router'
import { api } from '../api'
import { DiaTreino } from '../components/DiaTreino'
import type { Form, Opcao, Opcoes, Plano } from '../types'
import { DIAS_SEMANA } from '../types'

// Rascunho no sessionStorage: um F5 na revisão não perde o treino gerado (nem a cota gasta).
// sessionStorage e não localStorage: some quando a aba fecha, não fica lixo antigo.
// A versão na chave muda quando o formato muda (v3: valores dos enums em inglês); rascunho antigo é ignorado.
const CHAVE_RASCUNHO_BASE = 'treino-plus:rascunho:v3'
type Rascunho = { form: Form; plano: Plano | null }

const FORM_INICIAL: Form = {
  goal: 'hypertrophy',
  level: 'beginner',
  equipment: 'full_gym',
  weekdays: [1, 3, 5],
}

function lerRascunho(chave: string): Rascunho {
  try {
    const salvo = sessionStorage.getItem(chave)
    if (salvo) return JSON.parse(salvo) as Rascunho
  } catch {
    // storage indisponível ou conteúdo corrompido: começa do zero
  }
  return { form: FORM_INICIAL, plano: null }
}

function gravarRascunho(chave: string, r: Rascunho | null) {
  try {
    if (r) sessionStorage.setItem(chave, JSON.stringify(r))
    else sessionStorage.removeItem(chave)
  } catch {
    // sem storage o app funciona igual, só perde o rascunho no F5
  }
}

export function NovoTreinoPage() {
  const navigate = useNavigate()
  // Em /alunos/:id/novo, é o personal montando um plano para o aluno.
  const { id: alunoId } = useParams()
  // Um rascunho por destino: o plano que o personal monta para a Ana não se mistura com o dele.
  const chave = alunoId ? `${CHAVE_RASCUNHO_BASE}:aluno-${alunoId}` : CHAVE_RASCUNHO_BASE
  // Função no useState: lê o storage só na primeira renderização, não a cada uma.
  const [form, setForm] = useState<Form>(() => lerRascunho(chave).form)
  const [plano, setPlano] = useState<Plano | null>(() => lerRascunho(chave).plano)
  const [gerando, setGerando] = useState(false)
  const [salvando, setSalvando] = useState(false)
  const [erro, setErro] = useState<string | null>(null)
  // As opções (e o texto de cada uma) vêm da API: a lista existe só no back, nos enums.
  const [opcoes, setOpcoes] = useState<Opcoes | null>(null)

  useEffect(() => {
    let ativo = true
    api.opcoes()
      .then((o) => ativo && setOpcoes(o))
      .catch((err) => ativo && setErro(err.message))
    return () => {
      ativo = false
    }
  }, [])

  function alternarDia(dia: number) {
    const marcados = form.weekdays.includes(dia)
      ? form.weekdays.filter((d) => d !== dia)
      : [...form.weekdays, dia].sort((a, b) => a - b)
    setForm({ ...form, weekdays: marcados })
  }

  async function gerar(e: React.FormEvent) {
    e.preventDefault()
    setGerando(true)
    setErro(null)
    try {
      const gerado = await api.gerarPlano(form)
      setPlano(gerado)
      gravarRascunho(chave, { form, plano: gerado })
    } catch (err) {
      setErro(err instanceof Error ? err.message : 'Erro inesperado.')
    } finally {
      setGerando(false)
    }
  }

  async function salvar() {
    if (!plano) return
    setSalvando(true)
    setErro(null)
    try {
      const salvo = alunoId
        ? await api.salvarPlanoParaAluno(Number(alunoId), form, plano)
        : await api.salvarPlano(form, plano)
      gravarRascunho(chave, null)
      navigate(`/treinos/${salvo.id}`) // depois de salvar, vai pra página do treino
    } catch (err) {
      setErro(err instanceof Error ? err.message : 'Erro inesperado.')
      setSalvando(false)
    }
  }

  function voltarAoFormulario() {
    setPlano(null)
    gravarRascunho(chave, { form, plano: null })
  }

  // ---------- passo 2: revisão ----------
  if (plano) {
    return (
      <section className="resultado">
        <h2>{plano.title}</h2>
        <p className="contexto">Revise o treino. Ele só é guardado quando você salvar.</p>

        <div className="acoes">
          <button type="button" onClick={salvar} disabled={salvando}>
            {salvando ? 'Salvando…' : 'Salvar treino'}
          </button>
          <button type="button" className="secundario" onClick={voltarAoFormulario} disabled={salvando}>
            Ajustar e gerar de novo
          </button>
        </div>

        {erro && <div className="card erro">⚠️ {erro}</div>}

        <div className="dias">
          {plano.days.map((dia, i) => (
            <DiaTreino key={i} dia={dia} />
          ))}
        </div>
      </section>
    )
  }

  // ---------- passo 1: formulário ----------
  return (
    <>
      <form className="card form" onSubmit={gerar}>
        <label>
          Objetivo
          <select value={form.goal} onChange={(e) => setForm({ ...form, goal: e.target.value })}>
            <ListaOpcoes lista={opcoes?.goals} />
          </select>
        </label>

        <label>
          Nível
          <select value={form.level} onChange={(e) => setForm({ ...form, level: e.target.value })}>
            <ListaOpcoes lista={opcoes?.levels} />
          </select>
        </label>

        <label>
          Equipamento
          <select
            value={form.equipment}
            onChange={(e) => setForm({ ...form, equipment: e.target.value })}
          >
            <ListaOpcoes lista={opcoes?.equipment} />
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

        <button type="submit" className="principal" disabled={gerando || !opcoes || form.weekdays.length === 0}>
          {gerando ? 'Gerando…' : 'Gerar treino'}
        </button>
      </form>

      {erro && <div className="card erro">⚠️ {erro}</div>}
    </>
  )
}

// Enquanto a lista não chega, o select mostra só "Carregando…" (e o botão Gerar fica desligado).
function ListaOpcoes({ lista }: { lista?: Opcao[] }) {
  if (!lista) return <option>Carregando…</option>
  return lista.map((o) => (
    <option key={o.value} value={o.value}>{o.label}</option>
  ))
}
