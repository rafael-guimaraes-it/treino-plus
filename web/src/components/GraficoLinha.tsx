import { useEffect, useRef, useState } from 'react'

export type PontoGrafico = {
  data: string // YYYY-MM-DD
  valor: number
  detalhe: string // linha extra do tooltip, ex.: "32,5 kg × 8"
}

type Props = {
  pontos: PontoGrafico[]
  formatar: (v: number) => string // valor → texto ("32,5 kg")
  descricao: string // para leitores de tela
}

const ALTURA = 282
// topo largo: faixa reservada para o tooltip, que assim nunca cobre a linha
const MARGEM = { topo: 78, direita: 56, base: 28, esquerda: 44 }

// "2026-12-07" → dias desde 1970 (no fuso local), para espaçar os pontos pelo tempo real:
// duas semanas sem treinar aparecem como um vão, não como um treino seguido do outro.
const diaNumero = (iso: string) => {
  const [a, m, d] = iso.split('-').map(Number)
  return Date.UTC(a, m - 1, d) / 86_400_000
}
const dataCurta = (iso: string) => iso.split('-').reverse().slice(0, 2).join('/')

// Marcas "redondas" do eixo Y (ex.: 25, 30, 35, 40) em vez de 27,3 / 31,8...
function marcasY(min: number, max: number): number[] {
  if (min === max) {
    min -= 1
    max += 1
  }
  const bruto = (max - min) / 4
  const potencia = 10 ** Math.floor(Math.log10(bruto))
  const passo = [1, 2, 2.5, 5, 10].map((f) => f * potencia).find((p) => p >= bruto)!
  const inicio = Math.floor(min / passo) * passo
  const marcas: number[] = []
  for (let v = inicio; v <= max + passo * 0.001; v += passo) marcas.push(Number(v.toFixed(6)))
  if (marcas[marcas.length - 1] < max) marcas.push(marcas[marcas.length - 1] + passo)
  return marcas
}

// Gráfico de linha em SVG feito à mão: uma série só, sem biblioteca.
// Para um gráfico, uma dependência de ~100 kB não se paga.
export function GraficoLinha({ pontos, formatar, descricao }: Props) {
  const caixaRef = useRef<HTMLDivElement>(null)
  const [largura, setLargura] = useState(600)
  const [ativo, setAtivo] = useState<number | null>(null)

  // O SVG é desenhado na largura real da tela (texto nítido, sem esticar):
  // ResizeObserver avisa quando a largura muda (girar o celular, redimensionar).
  useEffect(() => {
    const el = caixaRef.current
    if (!el) return
    const obs = new ResizeObserver(([e]) => setLargura(e.contentRect.width))
    obs.observe(el)
    return () => obs.disconnect()
  }, [])

  const xs = pontos.map((p) => diaNumero(p.data))
  const ys = pontos.map((p) => p.valor)
  const marcas = marcasY(Math.min(...ys), Math.max(...ys))
  const yMin = marcas[0]
  const yMax = marcas[marcas.length - 1]
  const xMin = Math.min(...xs)
  const xMax = Math.max(...xs)

  const areaL = largura - MARGEM.esquerda - MARGEM.direita
  const areaA = ALTURA - MARGEM.topo - MARGEM.base
  const px = (x: number) => MARGEM.esquerda + (xMax === xMin ? areaL / 2 : ((x - xMin) / (xMax - xMin)) * areaL)
  const py = (y: number) => MARGEM.topo + areaA - ((y - yMin) / (yMax - yMin)) * areaA

  const caminho = pontos.map((_, i) => `${i ? 'L' : 'M'}${px(xs[i])},${py(ys[i])}`).join(' ')
  const ultimo = pontos.length - 1

  // O ponteiro acha o ponto mais próximo no eixo X (não precisa acertar a bolinha).
  function aoMover(e: React.PointerEvent<SVGSVGElement>) {
    const x = e.clientX - e.currentTarget.getBoundingClientRect().left
    let melhor = 0
    xs.forEach((v, i) => {
      if (Math.abs(px(v) - x) < Math.abs(px(xs[melhor]) - x)) melhor = i
    })
    setAtivo(melhor)
  }

  const p = ativo !== null ? pontos[ativo] : null
  const tooltipX = ativo !== null ? px(xs[ativo]) : 0

  return (
    <div className="grafico" ref={caixaRef}>
      <svg
        width={largura}
        height={ALTURA}
        role="img"
        aria-label={descricao}
        onPointerMove={aoMover}
        onPointerDown={aoMover} // toque no celular
        onPointerLeave={() => setAtivo(null)}
      >
        {/* Grade e eixo Y: linhas finas e discretas */}
        {marcas.map((m) => (
          <g key={m}>
            <line x1={MARGEM.esquerda} x2={largura - MARGEM.direita} y1={py(m)} y2={py(m)} className="grade" />
            <text x={MARGEM.esquerda - 8} y={py(m)} className="eixo" textAnchor="end" dominantBaseline="middle">
              {m.toLocaleString('pt-BR')}
            </text>
          </g>
        ))}

        {/* Eixo X: só a primeira e a última data (o resto fica no tooltip e na tabela) */}
        <text x={px(xMin)} y={ALTURA - 8} className="eixo" textAnchor={pontos.length > 1 ? 'start' : 'middle'}>
          {dataCurta(pontos[0].data)}
        </text>
        {pontos.length > 1 && (
          <text x={px(xMax)} y={ALTURA - 8} className="eixo" textAnchor="end">
            {dataCurta(pontos[ultimo].data)}
          </text>
        )}

        {ativo !== null && (
          <line x1={tooltipX} x2={tooltipX} y1={MARGEM.topo} y2={MARGEM.topo + areaA} className="mira" />
        )}

        <path d={caminho} className="linha" />

        {pontos.map((pt, i) => (
          <circle
            key={pt.data}
            cx={px(xs[i])}
            cy={py(ys[i])}
            r={i === ativo ? 6 : 4}
            className="ponto"
          />
        ))}

        {/* Rótulo só no último valor — um número em cada ponto vira poluição */}
        <text x={px(xs[ultimo]) + 10} y={py(ys[ultimo])} className="rotulo-final" dominantBaseline="middle">
          {formatar(ys[ultimo])}
        </text>
      </svg>

      {p && (
        <div
          className="tooltip"
          style={{ left: Math.min(Math.max(tooltipX, 70), largura - 70) }}
          role="status"
        >
          <strong>{formatar(p.valor)}</strong>
          <span>{p.detalhe}</span>
          <span className="tooltip-data">{dataCurta(p.data)}</span>
        </div>
      )}
    </div>
  )
}
