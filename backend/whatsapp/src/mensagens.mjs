const LIMITE_DO_CORPO = 16_384;
const VALIDADE_DO_ENVIO_MS = 24 * 60 * 60 * 1000;

const falha = (status, message) => ({ status, corpo: { success: false, message } });

export function criarRegistroDeEnvios(agora = Date.now) {
  const envios = new Map();

  return {
    async umaVez(chave, enviar) {
      if (!chave) return enviar();

      for (const [antiga, { criadoEm }] of envios) {
        if (agora() - criadoEm < VALIDADE_DO_ENVIO_MS) break;
        envios.delete(antiga);
      }

      const existente = envios.get(chave);
      if (existente) return existente.promessa;

      const promessa = enviar();
      envios.set(chave, { criadoEm: agora(), promessa });

      try {
        const resultado = await promessa;
        if (resultado.status !== 202) envios.delete(chave);
        return resultado;
      } catch (error) {
        envios.delete(chave);
        throw error;
      }
    },
  };
}

async function lerCorpo(request) {
  let corpo = '';
  for await (const parte of request) {
    corpo += parte;
    if (corpo.length > LIMITE_DO_CORPO) return { erro: falha(413, 'Corpo da requisição excede o limite.') };
  }

  try {
    const dados = JSON.parse(corpo || '{}');
    return dados && typeof dados === 'object' ? { dados } : { erro: falha(400, 'JSON inválido.') };
  } catch {
    return { erro: falha(400, 'JSON inválido.') };
  }
}

async function enviar(socket, phone, message) {
  const contas = await socket.onWhatsApp(`${phone}@s.whatsapp.net`);
  if (!Array.isArray(contas)) return falha(502, 'O WhatsApp não respondeu à consulta do número.');
  if (!contas[0]?.exists) return falha(422, 'O telefone não possui uma conta WhatsApp.');

  const resultado = await socket.sendMessage(contas[0].jid, { text: message });
  return { status: 202, corpo: { success: true, message_id: resultado?.key?.id || null } };
}

export async function receberMensagem(request, { conectado, socket, envios }) {
  const { dados, erro } = await lerCorpo(request);
  if (erro) return erro;

  const phone = String(dados.phone || '').replace(/\D/g, '');
  const message = String(dados.message || '').trim();
  const chave = String(dados.idempotency_key || '').slice(0, 100);

  if (phone.length < 10 || phone.length > 15 || !message || message.length > 4096) {
    return falha(422, 'Telefone ou mensagem inválidos.');
  }

  try {
    return await envios.umaVez(chave, async () => (
      conectado() ? enviar(socket(), phone, message) : falha(503, 'WhatsApp desconectado.')
    ));
  } catch (error) {
    console.warn('Falha do WhatsApp ao enviar:', error?.message || 'erro desconhecido');
    return falha(502, 'O WhatsApp não confirmou o envio.');
  }
}
