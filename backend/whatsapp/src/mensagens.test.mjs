import assert from 'node:assert/strict';
import { test } from 'node:test';
import { criarRegistroDeEnvios, receberMensagem } from './mensagens.mjs';

const VALIDA = { phone: '5533999990000', message: 'Olá', idempotency_key: 'n1' };

function cenario({ conectado = true, enviar, consultar } = {}) {
  const chamadas = [];
  const socket = {
    onWhatsApp: consultar ?? (async (jid) => [{ exists: true, jid }]),
    sendMessage: async (...args) => {
      chamadas.push(args);
      return enviar ? enviar(chamadas.length) : { key: { id: `id-${chamadas.length}` } };
    },
  };
  const opcoes = { conectado: () => conectado, socket: () => socket, envios: criarRegistroDeEnvios() };
  const post = (corpo) => receberMensagem([typeof corpo === 'string' ? corpo : JSON.stringify(corpo)], opcoes);
  return { chamadas, post };
}

test('envia e devolve o id', async () => {
  const { post } = cenario();
  assert.deepEqual(await post(VALIDA), { status: 202, corpo: { success: true, message_id: 'id-1' } });
});

test('entrada inválida é erro definitivo', async () => {
  const { post, chamadas } = cenario();
  assert.equal((await post('{')).status, 400);
  assert.equal((await post('null')).status, 400);
  assert.equal((await post({ phone: '1', message: 'x' })).status, 422);
  assert.equal((await post({ phone: VALIDA.phone, message: 'x'.repeat(17_000) })).status, 413);
  assert.equal(chamadas.length, 0);
});

test('número sem WhatsApp é erro definitivo', async () => {
  assert.equal((await cenario({ consultar: async () => [] }).post(VALIDA)).status, 422);
});

test('falha do WhatsApp é temporária e permite nova tentativa', async () => {
  const { post } = cenario({ enviar: (vez) => { if (vez === 1) throw new Error('Connection Closed'); return { key: { id: 'ok' } }; } });
  assert.equal((await post(VALIDA)).status, 502);
  assert.equal((await post(VALIDA)).status, 202);
  assert.equal((await cenario({ conectado: false }).post(VALIDA)).status, 503);
  assert.equal((await cenario({ consultar: async () => undefined }).post(VALIDA)).status, 502);
});

test('a mesma chave não envia duas vezes, nem ao mesmo tempo', async () => {
  const { post, chamadas } = cenario();
  const [primeira, segunda] = await Promise.all([post(VALIDA), post(VALIDA)]);
  const terceira = await post(VALIDA);
  assert.equal(chamadas.length, 1);
  assert.deepEqual(primeira, segunda);
  assert.deepEqual(primeira, terceira);
  await post({ ...VALIDA, idempotency_key: 'n2' });
  assert.equal(chamadas.length, 2);
});
