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
    versao: p.versao,
    titulo: p.titulo,
    dias: p.dias.map((d) => ({
      chave: `dia-${d.id}`,
      id: d.id,
      dia_semana: d.dia_semana,
      nome: d.nome,
      foco: d.foco,
      exercicios: d.exercicios.map((e) => ({
        chave: `ex-${e.id}`,
        id: e.id,
        nome: e.nome,
        series: e.series,
        repeticoes: e.repeticoes,
        descanso: e.descanso,
      })),
    })),
  }
}

// O que vai para a API: só os campos que ela espera (sem as chaves da tela), dias na ordem da semana.
function paraEnvio(r: Rascunho): PlanoEditado {
  return {
    versao: r.versao,
    titulo: r.titulo,
    dias: [...r.dias]
      .sort((a, b) => a.dia_semana - b.dia_semana)
      .map((d) => ({
        id: d.id,
        dia_semana: d.dia_semana,
        nome: d.nome,
        foco: d.foco,
        exercicios: d.exercicios.map((e) => ({
          id: e.id,
          nome: e.nome,
          series: e.series,
          repeticoes: e.repeticoes,
          descanso: e.descanso,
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
          setOutrosEditando(r.editando_agora)
          setVersaoNoServidor(r.versao)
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
    setRascunho((r) => r && { ...r, dias: r.dias.map((d) => (d.chave === chave ? { ...d, ...mudanca } : d)) })

  const mudarExercicios = (diaChave: string, fn: (lista: ExercicioRascunho[]) => ExercicioRascunho[]) =>
    setRascunho((r) => r && { ...r, dias: r.dias.map((d) => (d.chave === diaChave ? { ...d, exercicios: fn(d.exercicios) } : d)) })

  const mudarExercicio = (diaChave: string, exChave: string, mudanca: Partial<ExercicioRascunho>) =>
    mudarExercicios(diaChave, (lista) => lista.map((e) => (e.chave === exChave ? { ...e, ...mudanca } : e)))

  const mover = (diaChave: string, indice: number, direcao: -1 | 1) =>
    mudarExercicios(diaChave, (lista) => {
      const nova = [...lista]
      ;[nova[indice], nova[indice + direcao]] = [nova[indice + direcao], nova[indice]]
      return nova
    })

  const diasUsados = rascunho.dias.map((d) => d.dia_semana)

  function adicionarDia() {
    const livre = DIAS_SEMANA.find((d) => !diasUsados.includes(d.v))
    if (!livre) return
    setRascunho((r) => r && { ...r, dias: [...r.dias, {
      chave: novaChave(), dia_semana: livre.v, nome: `Dia ${String.fromCharCode(65 + r.dias.length)}`, foco: '',
      exercicios: [{ chave: novaChave(), nome: '', series: 3, repeticoes: '10-12', descanso: '60s' }],
    }] })
  }

  // ---------- ações ----------
  async function pedirOpiniao() {
    if (!rascunho) return
    setOpinando(true)
    setErros([])
    try {
      const { titulo, dias } = paraEnvio(rascunho) // a opinião não usa a versão
      setOpiniao(await api.opinarPlano(Number(id), { titulo, dias }))
      setOpiniaoDe(envioAtual)
    } catch (err) {
      setErros(err instanceof ErroApi && Object.keys(err.campos).length
        ? Object.values(err.campos).map((m) => m[0])
        : [err instanceof Error ? err.message : 'Erro inesperado.'])
    } finally {
      setOpinando(false)
    }
  }

  async function salvar(versao = rascunho!.versao) {
    setSalvando(true)
    setErros([])
    setConflito(null)
    try {
      const salvo = await api.atualizarPlano(Number(id), paraEnvio({ ...rascunho!, versao }))
      navigate(`/treinos/${salvo.id}`)
    } catch (err) {
      if (err instanceof ErroApi && err.status === 409) {
        setConflito((err.dados as { plano_atual: PlanoSalvo }).plano_atual)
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
  const salvarPorCima = () => conflito && salvar(conflito.versao)

  return (
    <section className="editor">
      <Link className="voltar" to={`/treinos/${id}`}>← Voltar sem salvar</Link>

      <label className="editor-titulo">
        Título do plano
        <input value={rascunho.titulo} onChange={(e) => setRascunho({ ...rascunho, titulo: e.target.value })} />
      </label>

      <EditandoAgora pessoas={outrosEditando} noEditor />
      {/* Alguém já salvou uma versão nova enquanto você edita: avisa antes do 409 */}
      {versaoNoServidor !== null && versaoNoServidor > rascunho.versao && !conflito && (
        <div className="editando-agora" role="status">
          ⚠️ Uma nova versão deste plano foi salva enquanto você editava. Ao salvar, você vai escolher entre manter a sua ou a outra.
        </div>
      )}

      {original && !original.e_meu && original.dono && (
        <p className="contexto">Editando o plano de <strong>{original.dono.nome}</strong>.</p>
      )}

      <p className="contexto">
        Mudar o nome de um exercício mantém o histórico dele. Para trocar de exercício, remova e adicione outro.
      </p>

      {[...rascunho.dias]
        .sort((a, b) => a.dia_semana - b.dia_semana)
        .map((dia) => (
          <div className="card editor-dia" key={dia.chave}>
            <div className="editor-dia-topo">
              <select
                value={dia.dia_semana}
                onChange={(e) => mudarDia(dia.chave, { dia_semana: Number(e.target.value) })}
                aria-label="Dia da semana"
              >
                {DIAS_SEMANA.map((d) => (
                  <option key={d.v} value={d.v} disabled={d.v !== dia.dia_semana && diasUsados.includes(d.v)}>
                    {d.longo}
                  </option>
                ))}
              </select>
              {rascunho.dias.length > 1 && (
                <button
                  type="button"
                  className="link-botao perigo-texto"
                  onClick={() => setRascunho({ ...rascunho, dias: rascunho.dias.filter((d) => d.chave !== dia.chave) })}
                >
                  Remover dia
                </button>
              )}
            </div>
            <div className="editor-linha">
              <input value={dia.nome} onChange={(e) => mudarDia(dia.chave, { nome: e.target.value })} aria-label="Nome do dia" placeholder="Nome do dia" />
              <input value={dia.foco} onChange={(e) => mudarDia(dia.chave, { foco: e.target.value })} aria-label="Foco do dia" placeholder="Foco (ex.: peito, tríceps)" />
            </div>

            <ul className="editor-exercicios">
              {dia.exercicios.map((ex, i) => (
                <li key={ex.chave}>
                  <input
                    className="editor-ex-nome"
                    value={ex.nome}
                    placeholder="Nome do exercício"
                    aria-label="Nome do exercício"
                    onChange={(e) => mudarExercicio(dia.chave, ex.chave, { nome: e.target.value })}
                  />
                  <div className="editor-ex-numeros">
                    <label>
                      Séries
                      <input
                        inputMode="numeric"
                        value={ex.series}
                        onChange={(e) => mudarExercicio(dia.chave, ex.chave, { series: Number(e.target.value.replace(/\D/g, '')) || 0 })}
                      />
                    </label>
                    <label>
                      Reps
                      <input value={ex.repeticoes} onChange={(e) => mudarExercicio(dia.chave, ex.chave, { repeticoes: e.target.value })} />
                    </label>
                    <label>
                      Descanso
                      <input value={ex.descanso} onChange={(e) => mudarExercicio(dia.chave, ex.chave, { descanso: e.target.value })} />
                    </label>
                    <div className="editor-ex-acoes">
                      <button type="button" disabled={i === 0} onClick={() => mover(dia.chave, i, -1)} aria-label={`Subir ${ex.nome}`}>↑</button>
                      <button type="button" disabled={i === dia.exercicios.length - 1} onClick={() => mover(dia.chave, i, 1)} aria-label={`Descer ${ex.nome}`}>↓</button>
                      <button
                        type="button"
                        disabled={dia.exercicios.length === 1}
                        onClick={() => mudarExercicios(dia.chave, (l) => l.filter((e) => e.chave !== ex.chave))}
                        aria-label={`Remover ${ex.nome}`}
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
              onClick={() => mudarExercicios(dia.chave, (l) => [...l, { chave: novaChave(), nome: '', series: 3, repeticoes: '10-12', descanso: '60s' }])}
            >
              + Adicionar exercício
            </button>
          </div>
        ))}

      {rascunho.dias.length < 7 && (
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
          {opiniao.resumo && <p className="opiniao-resumo">{opiniao.resumo}</p>}
          <ul>
            {opiniao.observacoes.map((o, i) => (
              <li key={i} className={`nivel-${o.nivel}`}>
                <span aria-hidden="true">{ICONE_NIVEL[o.nivel]}</span>
                <span>
                  {o.dia && <strong>{o.dia}: </strong>}
                  {o.mensagem}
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
