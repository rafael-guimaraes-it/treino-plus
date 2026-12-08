import { useEffect, useMemo, useRef, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router'
import { api, ErroApi } from '../api'
import { EditandoAgora } from '../components/Autoria'
import type { DiaRascunho, ExercicioRascunho, Opiniao, Pessoa, PlanoEditado, PlanoSalvo, Rascunho } from '../types'
import { DIAS_SEMANA } from '../types'

// Chave estável para o React identificar cada linha (os itens novos ainda não têm id).
let contador = 0
const novaChave = () => `novo-${++contador}`

function paraRascunho(p: PlanoSalvo): Rascunho {
  return {
    version: p.version,
    title: p.title,
    days: p.days.map((d) => ({
      chave: `dia-${d.id}`,
      id: d.id,
      weekday: d.weekday,
      name: d.name,
      focus: d.focus,
      exercises: d.exercises.map((e) => ({
        chave: `ex-${e.id}`,
        id: e.id,
        name: e.name,
        sets: e.sets,
        reps: e.reps,
        rest: e.rest,
      })),
    })),
  }
}

// O que vai para a API: só os campos que ela espera (sem as chaves da tela), dias na ordem da semana.
function paraEnvio(r: Rascunho): PlanoEditado {
  return {
    version: r.version,
    title: r.title,
    days: [...r.days]
      .sort((a, b) => a.weekday - b.weekday)
      .map((d) => ({
        id: d.id,
        weekday: d.weekday,
        name: d.name,
        focus: d.focus,
        exercises: d.exercises.map((e) => ({
          id: e.id,
          name: e.name,
          sets: e.sets,
          reps: e.reps,
          rest: e.rest,
        })),
      })),
  }
}

const ICONE_NIVEL = { atencao: '⚠️', dica: '💡', ok: '✅' } as const

export function EditarPlanoPage() {
  const { id } = useParams()
  const navigate = useNavigate()
  const [original, setOriginal] = useState<PlanoSalvo | null>(null)
  const [rascunho, setRascunho] = useState<Rascunho | null>(null)
  const [erros, setErros] = useState<string[]>([])
  const [salvando, setSalvando] = useState(false)
  const [conflito, setConflito] = useState<PlanoSalvo | null>(null)
  const [opiniao, setOpiniao] = useState<Opiniao | null>(null)
  const [opinando, setOpinando] = useState(false)
  const [opiniaoDe, setOpiniaoDe] = useState<string | null>(null) // o rascunho que a IA viu
  const [outrosEditando, setOutrosEditando] = useState<Pessoa[]>([])
  const [versaoNoServidor, setVersaoNoServidor] = useState<number | null>(null)

  // Enquanto o editor está aberto, avisa o servidor a cada 20 s ("estou editando") e fica
  // sabendo quem mais está. Ao sair da tela, avisa que saiu. Se a aba fechar sem avisar,
  // o aviso expira sozinho no servidor em 1 minuto.
  useEffect(() => {
    const planoId = Number(id)
    let ativo = true
    const avisar = () =>
      api
        .estouEditando(planoId)
        .then((r) => {
          if (!ativo) return
          setOutrosEditando(r.editing_now)
          setVersaoNoServidor(r.version)
        })
        .catch(() => {}) // aviso é só informativo: se falhar, o editor segue normal
    avisar()
    const timer = setInterval(avisar, 20_000)
    return () => {
      ativo = false
      clearInterval(timer)
      api.saiDaEdicao(planoId).catch(() => {})
    }
  }, [id])

  // Opinião, conflito e erros aparecem no fim da página, mas o dedo está no rodapé
  // fixo ("Salvar"): quando um deles surge, a página rola até ele.
  const avisoRef = useRef<HTMLDivElement>(null)
  useEffect(() => {
    if (opiniao || conflito || erros.length) {
      avisoRef.current?.scrollIntoView({ behavior: 'smooth', block: 'start' })
    }
  }, [opiniao, conflito, erros])

  useEffect(() => {
    let ativo = true
    api
      .buscarPlano(Number(id))
      .then((p) => {
        if (!ativo) return
        setOriginal(p)
        setRascunho(paraRascunho(p))
      })
      .catch((err) => ativo && setErros([err.message]))
    return () => {
      ativo = false
    }
  }, [id])

  const envioAtual = useMemo(() => (rascunho ? JSON.stringify(paraEnvio(rascunho)) : ''), [rascunho])
  const alterado = !!original && envioAtual !== JSON.stringify(paraEnvio(paraRascunho(original)))
  const opiniaoDesatualizada = opiniao !== null && opiniaoDe !== envioAtual

  // Fechar a aba com edição não salva pede confirmação ao navegador.
  useEffect(() => {
    if (!alterado) return
    const avisar = (e: BeforeUnloadEvent) => e.preventDefault()
    window.addEventListener('beforeunload', avisar)
    return () => window.removeEventListener('beforeunload', avisar)
  }, [alterado])

  if (!rascunho) {
    return erros.length ? <div className="card erro">⚠️ {erros[0]}</div> : <p className="vazio">Carregando…</p>
  }

  // ---------- alterações no rascunho (sempre imutáveis: cria cópias) ----------
  const mudarDia = (chave: string, mudanca: Partial<DiaRascunho>) =>
    setRascunho((r) => r && { ...r, days: r.days.map((d) => (d.chave === chave ? { ...d, ...mudanca } : d)) })

  const mudarExercicios = (diaChave: string, fn: (lista: ExercicioRascunho[]) => ExercicioRascunho[]) =>
    setRascunho((r) => r && { ...r, days: r.days.map((d) => (d.chave === diaChave ? { ...d, exercises: fn(d.exercises) } : d)) })

  const mudarExercicio = (diaChave: string, exChave: string, mudanca: Partial<ExercicioRascunho>) =>
    mudarExercicios(diaChave, (lista) => lista.map((e) => (e.chave === exChave ? { ...e, ...mudanca } : e)))

  const mover = (diaChave: string, indice: number, direcao: -1 | 1) =>
    mudarExercicios(diaChave, (lista) => {
      const nova = [...lista]
      ;[nova[indice], nova[indice + direcao]] = [nova[indice + direcao], nova[indice]]
      return nova
    })

  const diasUsados = rascunho.days.map((d) => d.weekday)

  function adicionarDia() {
    const livre = DIAS_SEMANA.find((d) => !diasUsados.includes(d.v))
    if (!livre) return
    setRascunho((r) => r && { ...r, days: [...r.days, {
      chave: novaChave(), weekday: livre.v, name: `Dia ${String.fromCharCode(65 + r.days.length)}`, focus: '',
      exercises: [{ chave: novaChave(), name: '', sets: 3, reps: '10-12', rest: '60s' }],
    }] })
  }

  // ---------- ações ----------
  async function pedirOpiniao() {
    if (!rascunho) return
    setOpinando(true)
    setErros([])
    try {
      const { title, days } = paraEnvio(rascunho) // a opinião não usa a versão
      setOpiniao(await api.opinarPlano(Number(id), { title, days }))
      setOpiniaoDe(envioAtual)
    } catch (err) {
      setErros(err instanceof ErroApi && Object.keys(err.campos).length
        ? Object.values(err.campos).map((m) => m[0])
        : [err instanceof Error ? err.message : 'Erro inesperado.'])
    } finally {
      setOpinando(false)
    }
  }

  async function salvar(versao = rascunho!.version) {
    setSalvando(true)
    setErros([])
    setConflito(null)
    try {
      const salvo = await api.atualizarPlano(Number(id), paraEnvio({ ...rascunho!, version: versao }))
      navigate(`/treinos/${salvo.id}`)
    } catch (err) {
      if (err instanceof ErroApi && err.status === 409) {
        setConflito((err.dados as { current_plan: PlanoSalvo }).current_plan)
      } else if (err instanceof ErroApi && Object.keys(err.campos).length) {
        setErros([...new Set(Object.values(err.campos).map((m) => m[0]))])
      } else {
        setErros([err instanceof Error ? err.message : 'Erro inesperado.'])
      }
      setSalvando(false)
    }
  }

  // Conflito: descartar as minhas mudanças (fica com o que a outra pessoa salvou)...
  function usarVersaoAtual() {
    if (!conflito) return
    setOriginal(conflito)
    setRascunho(paraRascunho(conflito))
    setConflito(null)
    setOpiniao(null)
  }

  // ...ou salvar as minhas por cima, agora conscientemente, a partir da versão atual.
  const salvarPorCima = () => conflito && salvar(conflito.version)

  return (
    <section className="editor">
      <Link className="voltar" to={`/treinos/${id}`}>← Voltar sem salvar</Link>

      <label className="editor-titulo">
        Título do plano
        <input value={rascunho.title} onChange={(e) => setRascunho({ ...rascunho, title: e.target.value })} />
      </label>

      <EditandoAgora pessoas={outrosEditando} noEditor />
      {/* Alguém já salvou uma versão nova enquanto você edita: avisa antes do 409 */}
      {versaoNoServidor !== null && versaoNoServidor > rascunho.version && !conflito && (
        <div className="editando-agora" role="status">
          ⚠️ Uma nova versão deste plano foi salva enquanto você editava. Ao salvar, você vai escolher entre manter a sua ou a outra.
        </div>
      )}

      {original && !original.is_mine && original.owner && (
        <p className="contexto">Editando o plano de <strong>{original.owner.name}</strong>.</p>
      )}

      <p className="contexto">
        Mudar o nome de um exercício mantém o histórico dele. Para trocar de exercício, remova e adicione outro.
      </p>

      {[...rascunho.days]
        .sort((a, b) => a.weekday - b.weekday)
        .map((dia) => (
          <div className="card editor-dia" key={dia.chave}>
            <div className="editor-dia-topo">
              <select
                value={dia.weekday}
                onChange={(e) => mudarDia(dia.chave, { weekday: Number(e.target.value) })}
                aria-label="Dia da semana"
              >
                {DIAS_SEMANA.map((d) => (
                  <option key={d.v} value={d.v} disabled={d.v !== dia.weekday && diasUsados.includes(d.v)}>
                    {d.longo}
                  </option>
                ))}
              </select>
              {rascunho.days.length > 1 && (
                <button
                  type="button"
                  className="link-botao perigo-texto"
                  onClick={() => setRascunho({ ...rascunho, days: rascunho.days.filter((d) => d.chave !== dia.chave) })}
                >
                  Remover dia
                </button>
              )}
            </div>
            <div className="editor-linha">
              <input value={dia.name} onChange={(e) => mudarDia(dia.chave, { name: e.target.value })} aria-label="Nome do dia" placeholder="Nome do dia" />
              <input value={dia.focus} onChange={(e) => mudarDia(dia.chave, { focus: e.target.value })} aria-label="Foco do dia" placeholder="Foco (ex.: peito, tríceps)" />
            </div>

            <ul className="editor-exercicios">
              {dia.exercises.map((ex, i) => (
                <li key={ex.chave}>
                  <input
                    className="editor-ex-nome"
                    value={ex.name}
                    placeholder="Nome do exercício"
                    aria-label="Nome do exercício"
                    onChange={(e) => mudarExercicio(dia.chave, ex.chave, { name: e.target.value })}
                  />
                  <div className="editor-ex-numeros">
                    <label>
                      Séries
                      <input
                        inputMode="numeric"
                        value={ex.sets}
                        onChange={(e) => mudarExercicio(dia.chave, ex.chave, { sets: Number(e.target.value.replace(/\D/g, '')) || 0 })}
                      />
                    </label>
                    <label>
                      Reps
                      <input value={ex.reps} onChange={(e) => mudarExercicio(dia.chave, ex.chave, { reps: e.target.value })} />
                    </label>
                    <label>
                      Descanso
                      <input value={ex.rest} onChange={(e) => mudarExercicio(dia.chave, ex.chave, { rest: e.target.value })} />
                    </label>
                    <div className="editor-ex-acoes">
                      <button type="button" disabled={i === 0} onClick={() => mover(dia.chave, i, -1)} aria-label={`Subir ${ex.name}`}>↑</button>
                      <button type="button" disabled={i === dia.exercises.length - 1} onClick={() => mover(dia.chave, i, 1)} aria-label={`Descer ${ex.name}`}>↓</button>
                      <button
                        type="button"
                        disabled={dia.exercises.length === 1}
                        onClick={() => mudarExercicios(dia.chave, (l) => l.filter((e) => e.chave !== ex.chave))}
                        aria-label={`Remover ${ex.name}`}
                      >
                        ×
                      </button>
                    </div>
                  </div>
                </li>
              ))}
            </ul>
            <button
              type="button"
              className="link-botao"
              onClick={() => mudarExercicios(dia.chave, (l) => [...l, { chave: novaChave(), name: '', sets: 3, reps: '10-12', rest: '60s' }])}
            >
              + Adicionar exercício
            </button>
          </div>
        ))}

      {rascunho.days.length < 7 && (
        <button type="button" className="link-botao" onClick={adicionarDia}>+ Adicionar dia de treino</button>
      )}

      <div ref={avisoRef} className="ancora-aviso" />

      {conflito && (
        <div className="card erro conflito" role="alert">
          <p><strong>Este plano foi alterado em outro lugar enquanto você editava</strong> (outra aba ou outro aparelho).</p>
          <div className="acoes">
            <button type="button" className="secundario" onClick={usarVersaoAtual}>Descartar minhas mudanças</button>
            <button type="button" onClick={salvarPorCima}>Salvar as minhas por cima</button>
          </div>
        </div>
      )}

      {erros.length > 0 && (
        <div className="card erro" role="alert">
          {erros.map((e) => <p key={e}>⚠️ {e}</p>)}
        </div>
      )}

      {/* Opinião da IA: consultiva. Não impede de salvar. */}
      {opiniao && (
        <div className="card opiniao" aria-live="polite">
          <h3>Opinião da IA</h3>
          {opiniaoDesatualizada && (
            <p className="contexto">Você mudou o plano depois desta opinião. Peça de novo se quiser.</p>
          )}
          {opiniao.summary && <p className="opiniao-resumo">{opiniao.summary}</p>}
          <ul>
            {opiniao.notes.map((o, i) => (
              <li key={i} className={`nivel-${o.level}`}>
                <span aria-hidden="true">{ICONE_NIVEL[o.level]}</span>
                <span>
                  {o.day && <strong>{o.day}: </strong>}
                  {o.message}
                </span>
              </li>
            ))}
          </ul>
        </div>
      )}

      <div className="editor-rodape">
        <button type="button" className="secundario" onClick={pedirOpiniao} disabled={opinando || salvando}>
          {opinando ? 'Analisando…' : '✨ Opinião da IA'}
        </button>
        <button type="button" className="botao" onClick={() => salvar()} disabled={salvando || !alterado}>
          {salvando ? 'Salvando…' : 'Salvar'}
        </button>
      </div>
    </section>
  )
}
