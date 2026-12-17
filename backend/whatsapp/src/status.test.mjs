import assert from 'node:assert/strict';
import { test } from 'node:test';
import { statusParaLaravel } from './status.mjs';

test('servidor recebeu a mensagem vira enviada', () => {
  assert.equal(statusParaLaravel(2), 1);
});

test('entregue no aparelho vira entregue', () => {
  assert.equal(statusParaLaravel(3), 2);
});

test('lida e áudio ou vídeo reproduzido viram lida', () => {
  assert.equal(statusParaLaravel(4), 3);
  assert.equal(statusParaLaravel(5), 3);
});

test('erro, pendente e status desconhecido são ignorados', () => {
  for (const status of [0, 1, 6, -1, undefined, null, 'lido', Number.NaN]) {
    assert.equal(statusParaLaravel(status), null);
  }
});
