import type { Pessoa, PlanoSalvo } from '../types'
import { haQuantoTempo, porQuem } from '../types'

// "Montado pelo personal Carlos · editado por você há 5 min"
export function Autoria({ plano }: { plano: PlanoSalvo }) {
  const { montado_por: montou, editado_por: editou, editado_em: quando } = plano
  if (!montou && !editou) return null

  const mesmaPessoa = montou && editou && montou.id === editou.id
  const foiEditado = editou && plano.versao > 1 // versão 1 = como foi criado
  return (
    <p className="autoria">
      {montou && <>Montado {porQuem(montou)}</>}
      {foiEditado && (
        <>
          {montou && ' · '}editado{!mesmaPessoa && ` ${porQuem(editou)}`}
          {quando && ` ${haQuantoTempo(quando)}`}
        </>
      )}
    </p>
  )
}

// "O personal Carlos está editando este plano agora."
export function EditandoAgora({ pessoas, noEditor = false }: { pessoas: Pessoa[]; noEditor?: boolean }) {
  if (!pessoas.length) return null
  const nomes = pessoas.map((p) => (p.papel === 'personal' ? `O personal ${p.nome}` : p.nome)).join(' e ')

  return (
    <div className="editando-agora" role="status">
      ✏️ {nomes} {pessoas.length > 1 ? 'estão' : 'está'} editando este plano agora.
      {noEditor && ' Se os dois salvarem, quem salvar por último vai ver um aviso antes de sobrescrever.'}
    </div>
  )
}
