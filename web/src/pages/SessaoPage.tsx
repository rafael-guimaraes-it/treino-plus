import { useCallback, useEffect, useState } from 'react'
import { Link, useParams } from 'react-router'
import { api } from '../api'
import { Aviso } from '../components/Aviso'
import { ExercicioSessaoCard } from '../components/ExercicioSessaoCard'
import { ResumoTreinoCard } from '../components/ResumoTreinoCard'
import { textoProntoPraSubir, textoRecorde } from '../mensagens'
import type { ExercicioSessao, Sessao } from '../types'
import { formatarData } from '../types'

// Modo treino: um dia só, pensado pra usar no celular entre uma série e outra.
export function SessaoPage() {
  const { id } = useParams()
  const [sessao, setSessao] = useState<Sessao | null>(null)
  const [erro, setErro] = useState<string | null>(null)
  const [sugerindo, setSugerindo] = useState(false)
  const [avisos, setAvisos] = useState<string[]>([]) // fila: um aviso por vez

  useEffect(() => {
    let ativo = true
    api
      .buscarSessao(Number(id))
      .then((s) => ativo && setSessao(s))
      .catch((err) => ativo && setErro(err.message))
    return () => {
      ativo = false
    }
  }, [id])

  // useCallback: o Aviso usa esta função no useEffect dele; sem isso, ela seria
  // uma função nova a cada renderização e reiniciaria o tempo do aviso.
  const fecharAviso = useCallback(() => setAvisos((fila) => fila.slice(1)), [])

  // O resumo (volume, recordes, sequência) é calculado no back e só vem com o
  // treino concluído. Quando o último exercício é feito, busca a sessão de novo.
  async function conferirConclusao(exercicios: ExercicioSessao[]) {
    if (!sessao) return
    const concluido = exercicios.every((e) => e.feito)
    if (concluido && !sessao.resumo) {
      setSessao(await api.buscarSessao(sessao.id))
    } else if (!concluido && sessao.resumo) {
      setSessao((atual) => atual && { ...atual, resumo: null }) // desmarcou algo
    }
  }

  // Atualização otimista: marca na hora e desfaz se o back falhar.
  async function marcar(exercicioId: number, feito: boolean) {
    if (!sessao) return
    const comValor = (valor: boolean) =>
      sessao.exercicios.map((ex) => (ex.id === exercicioId ? { ...ex, feito: valor } : ex))
    const aplicar = (valor: boolean) =>
      setSessao((atual) => atual && { ...atual, exercicios: atual.exercicios.map((ex) =>
        ex.id === exercicioId ? { ...ex, feito: valor } : ex) })

    aplicar(feito)
    setErro(null)
    try {
      await api.marcarExercicio(sessao.id, exercicioId, feito)
      await conferirConclusao(comValor(feito))
    } catch (err) {
      aplicar(!feito)
      setErro(err instanceof Error ? err.message : 'Erro inesperado.')
    }
  }

  // Troca um exercício pela versão que o back devolveu ao salvar/apagar uma série,
  // e comemora o que for NOVO: um recorde ou o "pronto pra subir" que acabou de acontecer.
  async function atualizarExercicio(novo: ExercicioSessao) {
    if (!sessao) return
    const antigo = sessao.exercicios.find((e) => e.id === novo.id)
    const novos: string[] = []

    if (novo.recorde && JSON.stringify(novo.recorde) !== JSON.stringify(antigo?.recorde)) {
      novos.push(textoRecorde(novo.nome, novo.recorde))
    }
    if (novo.pronto_pra_subir && !antigo?.pronto_pra_subir) {
      novos.push(textoProntoPraSubir(novo.nome, novo.pronto_pra_subir.carga_kg))
    }
    if (novos.length) setAvisos((fila) => [...fila, ...novos])

    // O "último treino" e a sugestão não vêm nessa resposta (não mudam): mantém os atuais.
    const juntar = (ex: ExercicioSessao) =>
      ex.id === novo.id ? { ...novo, ultimo_treino: ex.ultimo_treino } : ex
    setSessao((atual) => atual && { ...atual, exercicios: atual.exercicios.map(juntar) })
    await conferirConclusao(sessao.exercicios.map(juntar))
  }

  // Aqui não é otimista: a série só aparece como registrada depois que o back confirma.
  // Errar uma carga silenciosamente é pior do que esperar meio segundo.
  async function salvarSerie(exercicioId: number, numero: number, cargaKg: number | null, reps: number) {
    if (!sessao) return
    await atualizarExercicio(await api.salvarSerie(sessao.id, exercicioId, numero, cargaKg, reps))
  }

  async function apagarSerie(exercicioId: number, numero: number) {
    if (!sessao) return
    await atualizarExercicio(await api.apagarSerie(sessao.id, exercicioId, numero))
  }

  async function sugerirCargas() {
    if (!sessao) return
    setSugerindo(true)
    setErro(null)
    try {
      setSessao(await api.sugerirCargas(sessao.id))
    } catch (err) {
      setErro(err instanceof Error ? err.message : 'Erro inesperado.')
    } finally {
      setSugerindo(false)
    }
  }

  if (!sessao) {
    return erro ? <div className="card erro">⚠️ {erro}</div> : <p className="vazio">Carregando…</p>
  }

  const feitos = sessao.exercicios.filter((e) => e.feito).length
  const total = sessao.exercicios.length
  const temHistorico = sessao.exercicios.some((e) => e.ultimo_treino)
  const jaSugerido = sessao.exercicios.some((e) => e.sugestao)
  const algumaDaIa = sessao.exercicios.some((e) => e.sugestao?.fonte === 'ia')

  return (
    <section className="sessao">
      {sessao.plano_id && (
        <Link className="voltar" to={`/treinos/${sessao.plano_id}`}>← Ver o plano</Link>
      )}

      <span className="dia-semana">{formatarData(sessao.data_sessao)}</span>
      <h2>{sessao.dia_nome}</h2>

      <div className="barra" aria-label={`${feitos} de ${total} exercícios feitos`}>
        <div className="barra-preenchida" style={{ width: `${(feitos / total) * 100}%` }} />
      </div>
      <p className={feitos === total ? 'progresso completo' : 'progresso'}>
        {feitos} de {total} feitos
      </p>

      {sessao.resumo && <ResumoTreinoCard resumo={sessao.resumo} />}

      {/* Só oferece se há histórico (sem treino anterior não há o que sugerir) e ainda não sugeriu */}
      {temHistorico && !jaSugerido && feitos < total && (
        <button type="button" className="botao sugerir" onClick={sugerirCargas} disabled={sugerindo}>
          {sugerindo ? 'Analisando seu histórico…' : '✨ Sugerir cargas de hoje'}
        </button>
      )}
      {jaSugerido && !algumaDaIa && (
        <p className="contexto">A IA não respondeu agora; as sugestões vêm da regra de progressão.</p>
      )}

      {erro && <div className="card erro">⚠️ {erro}</div>}

      <ul className="lista-sessao">
        {sessao.exercicios.map((ex) => (
          <ExercicioSessaoCard
            key={ex.id}
            ex={ex}
            onMarcar={(feito) => marcar(ex.id, feito)}
            onSalvarSerie={(n, carga, reps) => salvarSerie(ex.id, n, carga, reps)}
            onApagarSerie={(n) => apagarSerie(ex.id, n)}
          />
        ))}
      </ul>

      {avisos[0] && <Aviso key={avisos[0]} texto={avisos[0]} onFechar={fecharAviso} />}
    </section>
  )
}
