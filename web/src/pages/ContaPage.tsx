import { useState } from 'react'
import { api } from '../api'
import { useAuth } from '../auth/AuthContext'

// Aluno: vincular/desvincular o personal. Personal: ver e trocar o código de convite.
export function ContaPage() {
  const { usuario, atualizar } = useAuth()
  const [codigo, setCodigo] = useState('')
  // Nome do personal conferido no passo 1; com ele na tela, o aluno confirma ou cancela.
  const [conferido, setConferido] = useState<string | null>(null)
  const [erro, setErro] = useState<string | null>(null)
  const [enviando, setEnviando] = useState(false)

  if (!usuario) return null

  async function executar(acao: () => Promise<void>) {
    setErro(null)
    setEnviando(true)
    try {
      await acao()
    } catch (err) {
      setErro(err instanceof Error ? err.message : 'Erro inesperado.')
    } finally {
      setEnviando(false)
    }
  }

  return (
    <section className="conta-pagina">
      <div className="card">
        <h2>{usuario.nome}</h2>
        <p className="contexto">{usuario.email} · {usuario.papel === 'personal' ? 'Personal trainer' : 'Aluno'}</p>
      </div>

      {usuario.papel === 'personal' && usuario.situacao_personal !== 'aprovado' ? (
        <div className="card">
          <h3>{usuario.situacao_personal === 'recusado' ? 'Cadastro de personal não aprovado' : 'Cadastro em análise'}</h3>
          <p className="contexto">
            {usuario.situacao_personal === 'recusado'
              ? 'Seu cadastro como personal não foi aprovado. Você continua usando o app normalmente para os seus treinos.'
              : 'Seu cadastro como personal está aguardando aprovação. Assim que for aprovado, seu código de convite aparece aqui. Enquanto isso, você já pode usar o app para os seus treinos.'}
          </p>
        </div>
      ) : usuario.papel === 'personal' ? (
        <div className="card">
          <h3>Seu código de convite</h3>
          <p className="codigo-convite">{usuario.codigo_convite}</p>
          <p className="contexto">
            Passe este código aos seus alunos. Cada um digita na tela Conta, confere seu nome e confirma; a partir
            daí aparece para você, com os planos e o progresso. O aluno pode se desvincular quando quiser.
          </p>
          <button
            type="button"
            className="link-botao"
            disabled={enviando}
            onClick={() =>
              window.confirm('Gerar um código novo? O atual para de funcionar; quem já entrou continua.') &&
              executar(async () => atualizar(await api.novoCodigoConvite()))
            }
          >
            Gerar código novo
          </button>
        </div>
      ) : usuario.personal ? (
        <div className="card">
          <h3>Seu personal</h3>
          <p>
            <strong>{usuario.personal.nome}</strong> vê seus planos, seu histórico e seu progresso, e pode editar seus planos.
          </p>
          <button
            type="button"
            className="link-botao perigo-texto"
            disabled={enviando}
            onClick={() =>
              window.confirm(`Desvincular ${usuario.personal!.nome}? Seus dados deixam de ser compartilhados na hora.`) &&
              executar(async () => atualizar(await api.desvincularPersonal()))
            }
          >
            Desvincular personal
          </button>
        </div>
      ) : conferido ? (
        // Passo 2: o aluno vê COM QUEM vai compartilhar os dados antes de confirmar.
        <div className="card confirmar-vinculo">
          <h3>Confirmar personal</h3>
          <p>
            Você vai compartilhar seus dados com <strong>{conferido}</strong>, que vai poder:
          </p>
          <ul>
            <li>ver seus planos, seu histórico de treinos e seu progresso;</li>
            <li>editar seus planos e montar planos novos para você.</li>
          </ul>
          <p className="contexto">Você pode se desvincular quando quiser.</p>
          <div className="acoes">
            <button type="button" className="secundario" onClick={() => setConferido(null)} disabled={enviando}>
              Não é essa pessoa
            </button>
            <button
              type="button"
              disabled={enviando}
              onClick={() =>
                executar(async () => {
                  atualizar(await api.vincularPersonal(codigo))
                  setCodigo('')
                  setConferido(null)
                })
              }
            >
              {enviando ? 'Vinculando…' : 'Confirmar'}
            </button>
          </div>
        </div>
      ) : (
        // Passo 1: digitar o código e conferir de quem é.
        <form
          className="card form-conta"
          onSubmit={(e) => {
            e.preventDefault()
            executar(async () => setConferido((await api.conferirPersonal(codigo)).nome))
          }}
        >
          <h3>Tem personal?</h3>
          <label>
            Código de convite do seu personal
            <input
              value={codigo}
              onChange={(e) => setCodigo(e.target.value)}
              placeholder="Ex.: K7PM3Q"
              autoCapitalize="characters"
              autoComplete="off"
            />
          </label>
          <button type="submit" className="botao" disabled={enviando || !codigo.trim()}>
            {enviando ? 'Conferindo…' : 'Continuar'}
          </button>
        </form>
      )}

      {erro && <div className="card erro" role="alert">⚠️ {erro}</div>}
    </section>
  )
}
