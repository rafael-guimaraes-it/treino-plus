import { useEffect } from 'react'

type Props = {
  texto: string
  onFechar: () => void
}

// Aviso que aparece embaixo da tela e some sozinho (toast).
// aria-live: o leitor de tela anuncia o recorde sem a pessoa precisar procurar.
export function Aviso({ texto, onFechar }: Props) {
  useEffect(() => {
    const t = setTimeout(onFechar, 5000)
    return () => clearTimeout(t)
  }, [texto, onFechar])

  return (
    <div className="aviso" role="status" aria-live="polite">
      <span>{texto}</span>
      <button type="button" onClick={onFechar} aria-label="Fechar aviso">×</button>
    </div>
  )
}
