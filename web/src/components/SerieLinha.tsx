import { useState } from 'react'
import type { SerieFeita } from '../types'
import { lerCarga, mostrarCarga } from '../types'

type Props = {
  numero: number
  registrada?: SerieFeita // já salva no banco
  sugestao?: SerieFeita // valores pré-preenchidos (série anterior ou último treino)
  repsPlanejadas: string
  onSalvar: (cargaKg: number | null, reps: number) => Promise<void>
  onApagar: () => Promise<void>
}

// Uma série: [kg] × [reps] [✓]. Os campos já vêm preenchidos com a sugestão,
// então na maioria das vezes é só tocar no ✓.
export function SerieLinha({ numero, registrada, sugestao, repsPlanejadas, onSalvar, onApagar }: Props) {
  // null = "não editei, mostra o valor registrado/sugerido". Assim, quando a série
  // anterior é salva, a sugestão desta linha atualiza sozinha — até a pessoa digitar.
  const [cargaEditada, setCargaEditada] = useState<string | null>(null)
  const [repsEditadas, setRepsEditadas] = useState<string | null>(null)
  const [salvando, setSalvando] = useState(false)
  const [erro, setErro] = useState<string | null>(null)

  const base = registrada ?? sugestao
  const carga = cargaEditada ?? (base ? mostrarCarga(base.carga_kg) : '')
  const reps = repsEditadas ?? (base ? String(base.reps) : '')
  const alterada = registrada && (cargaEditada !== null || repsEditadas !== null)

  async function salvar() {
    const cargaKg = lerCarga(carga)
    const repsNum = Number(reps)
    if (cargaKg === undefined) return setErro('Carga inválida')
    if (reps.trim() === '' || !Number.isInteger(repsNum) || repsNum < 0) return setErro('Informe as reps')

    setErro(null)
    setSalvando(true)
    try {
      await onSalvar(cargaKg, repsNum)
      setCargaEditada(null) // volta a mostrar o valor registrado
      setRepsEditadas(null)
    } catch (err) {
      setErro(err instanceof Error ? err.message : 'Erro ao salvar')
    } finally {
      setSalvando(false)
    }
  }

  async function apagar() {
    setSalvando(true)
    try {
      await onApagar()
    } catch (err) {
      setErro(err instanceof Error ? err.message : 'Erro ao apagar')
    } finally {
      setSalvando(false)
    }
  }

  const estado = registrada && !alterada ? 'serie registrada' : 'serie'

  return (
    <div className={estado}>
      <span className="serie-num">{numero}</span>
      <input
        className={!registrada && cargaEditada === null ? 'campo-carga sugerido' : 'campo-carga'}
        inputMode="decimal" // teclado numérico com vírgula no celular
        placeholder="kg"
        aria-label={`Carga da série ${numero} em kg`}
        value={carga}
        onChange={(e) => setCargaEditada(e.target.value)}
      />
      <span className="serie-x">kg ×</span>
      <input
        className={!registrada && repsEditadas === null ? 'campo-reps sugerido' : 'campo-reps'}
        inputMode="numeric"
        placeholder={repsPlanejadas}
        aria-label={`Repetições da série ${numero}`}
        value={reps}
        onChange={(e) => setRepsEditadas(e.target.value)}
      />
      <button
        type="button"
        className="serie-ok"
        onClick={salvar}
        disabled={salvando}
        aria-label={registrada && !alterada ? `Série ${numero} registrada` : `Registrar série ${numero}`}
      >
        {salvando ? '…' : '✓'}
      </button>
      {registrada && (
        <button
          type="button"
          className="serie-apagar"
          onClick={apagar}
          disabled={salvando}
          aria-label={`Apagar série ${numero}`}
        >
          ×
        </button>
      )}
      {erro && <span className="serie-erro">{erro}</span>}
    </div>
  )
}
