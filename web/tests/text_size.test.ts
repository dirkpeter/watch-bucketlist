import assert from 'node:assert/strict';
import { test } from 'node:test';
import { parseTextSize, readTextSize, saveTextSize, TEXT_SIZE_KEY } from '../src/lib/text_size.ts';

function memoryStorage() {
  const data = new Map<string, string>();
  return {
    data,
    getItem: (k: string) => data.get(k) ?? null,
    setItem: (k: string, v: string) => void data.set(k, v),
    removeItem: (k: string) => void data.delete(k),
  };
}

test('unknown values fall back to normal', () => {
  assert.equal(parseTextSize('large'), 'large');
  assert.equal(parseTextSize('xlarge'), 'xlarge');
  assert.equal(parseTextSize('huge'), 'normal');
  assert.equal(parseTextSize(null), 'normal');
});

test('saving sets data-text-size and storage; normal clears both', () => {
  const storage = memoryStorage();
  const root = { dataset: {} as DOMStringMap };
  saveTextSize('xlarge', root, storage);
  assert.equal(root.dataset.textSize, 'xlarge');
  assert.equal(readTextSize(storage), 'xlarge');
  saveTextSize('normal', root, storage);
  assert.equal(root.dataset.textSize, undefined);
  assert.equal(storage.data.has(TEXT_SIZE_KEY), false);
});
