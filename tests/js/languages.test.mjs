import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { texts } from '../../public/texts.js';

const read = (name) => readFileSync(new URL(`../../public/${name}`, import.meta.url), 'utf8');
const shape = (value) => (typeof value === 'object'
  ? Object.fromEntries(Object.entries(value).map(([key, inner]) => [key, shape(inner)]))
  : `${typeof value} ${value.length && typeof value === 'function' ? value.length : ''}`);

test('both languages have the same texts', () => {
  assert.deepEqual(shape(texts.en), shape(texts.de));
});

test('every text in use exists', () => {
  const used = [...`${read('page.js')}${read('describe.js')}`.matchAll(/\bt\.(\w+)/g)].map(([, name]) => name);
  assert.deepEqual([...new Set(used)].filter((name) => !(name in texts.de)), []);
  assert.deepEqual(Object.keys(texts.de).filter((name) => !used.includes(name)), []);
});

test('both pages have the same structure', () => {
  const tags = (html) => html.match(/<[^>]+>/g).map((tag) => tag.replace(/ (lang|hreflang|href)="(de|en|index\.html|en\.html)"/g, ''));
  assert.deepEqual(tags(read('en.html')), tags(read('index.html')));
});

test('the script finds all its elements', () => {
  const html = read('index.html');
  const script = read('page.js');
  const ids = [...script.matchAll(/(?:byId|show)\('(\w+)'/g)].map(([, id]) => id);
  assert.deepEqual(ids.filter((id) => !html.includes(`id="${id}"`)), []);
});
