import { useState } from 'react'
import { useNavigate } from 'react-router'
import { api } from '../api'
import { hojeLocal } from '../types'

// "Treinar" aparece em duas telas (Hoje e Plano): a lógica fica num hook só.
// Abre (ou retoma) a sessão de hoje daquele dia e vai para o modo treino.
export function useIniciarTreino() {
  const navigate = useNavigate()
  const [iniciandoDia, setIniciandoDia] = useState<number | null>(null)
  const [erroTreino, setErroTreino] = useState<string | null>(null)

  async function iniciar(diaId: number) {
    setErroTreino(null)
    setIniciandoDia(diaId)
    try {
      const sessao = await api.iniciarSessao(diaId, hojeLocal())
      navigate(`/sessoes/${sessao.id}`)
    } catch (err) {
      setErroTreino(err instanceof Error ? err.message : 'Erro inesperado.')
      setIniciandoDia(null)
    }
  }

  return { iniciar, iniciandoDia, erroTreino }
}
