import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const html = readFileSync(new URL('../prototype/virtual-piano/index.html', import.meta.url), 'utf8');
const fail = (message) => assert.fail(`Virtual piano check failed: ${message}`);

assert.match(html, /<!doctype html>/i, 'HTML5 doctype is present');
assert.match(html, /<html lang="ru">/, 'Russian document language is declared');
assert.match(html, /name="viewport"/, 'Responsive viewport is configured');

const whiteKeys = [...html.matchAll(/class="key white"[^>]*data-midi="(\d+)"/g)];
const blackKeys = [...html.matchAll(/class="key black"[^>]*data-midi="(\d+)"/g)];
const allMidi = [...whiteKeys, ...blackKeys].map((match) => Number(match[1]));

assert.equal(whiteKeys.length, 8, 'There are eight white keys');
assert.equal(blackKeys.length, 5, 'There are five black keys');
assert.equal(new Set(allMidi).size, 13, 'All thirteen MIDI note values are unique');
assert.deepEqual([...allMidi].sort((a, b) => a - b), Array.from({ length: 13 }, (_, i) => 60 + i), 'The keyboard covers MIDI notes 60 through 72');

const scripts = [...html.matchAll(/<script>([\s\S]*?)<\/script>/g)];
assert.equal(scripts.length, 1, 'There is exactly one inline application script');
const applicationScript = scripts[0][1];
new Function(applicationScript);

assert.match(applicationScript, /createOscillator\(\)/, 'Web Audio oscillator is used');
assert.match(applicationScript, /createGain\(\)/, 'Gain envelope is used');
assert.match(applicationScript, /addEventListener\('pointerdown'/, 'Pointer press is handled');
assert.match(applicationScript, /addEventListener\('pointerup'/, 'Pointer release is handled');
assert.match(applicationScript, /addEventListener\('keydown'/, 'Keyboard press is handled');
assert.match(applicationScript, /addEventListener\('keyup'/, 'Keyboard release is handled');
assert.equal((applicationScript.match(/\['[a-z]', \d+\]/g) || []).length, 13, 'All thirteen computer keyboard shortcuts are mapped');
assert.match(applicationScript, /heldKeyboardKeys\.clear\(\)/, 'Held keyboard keys are cleared on blur');

if (html.includes('<script src=') || html.includes('<link rel="stylesheet" href=')) {
  fail('The standalone prototype must not require external assets');
}

console.log('Virtual piano checks passed (13 notes, pointer + keyboard input, Web Audio, responsive HTML).');
