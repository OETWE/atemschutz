// Tests für die Abgleich-Regel der App (merge in www/index.html). Aufruf: node test/merge.test.js
// Die Funktion wird direkt aus index.html gelesen, damit Test und App nicht auseinanderlaufen.
// shortcut: Funktion wird per Text herausgeschnitten, bricht bei Umbenennung, dann Test anpassen
const assert = require('assert');
const fs = require('fs');
const path = require('path');

const html = fs.readFileSync(path.join(__dirname, '..', 'www', 'index.html'), 'utf8');
const start = html.indexOf('  function merge(r) {');
assert.ok(start >= 0, 'merge() nicht in index.html gefunden');
const end = html.indexOf('\n  }\n', start) + 5;
const DB = { docs: {}, meta: { clock: 0 } };
const merge = new Function('DB', html.slice(start, end) + '\nreturn merge;')(DB);

// Neuer Wert gewinnt je Feld
let r = merge({ c: 'trupp', i: 'a', d: { name: 'Alt', p: 1 }, f: { name: 10, p: 10 } });
assert.strictEqual(r, true, 'erster Abgleich ändert etwas');
assert.deepStrictEqual(DB.docs.trupp.a.d, { name: 'Alt', p: 1 });

// Älterer Zeitstempel verliert
r = merge({ c: 'trupp', i: 'a', d: { name: 'Sehr alt' }, f: { name: 5 } });
assert.strictEqual(r, false, 'älterer Wert ändert nichts');
assert.strictEqual(DB.docs.trupp.a.d.name, 'Alt');

// Neuerer Zeitstempel gewinnt nur für das eine Feld, das andere bleibt
r = merge({ c: 'trupp', i: 'a', d: { name: 'Neu', p: 0 }, f: { name: 20 } });
assert.strictEqual(r, true);
assert.strictEqual(DB.docs.trupp.a.d.name, 'Neu');
assert.strictEqual(DB.docs.trupp.a.d.p, 1, 'Feld ohne neuen Zeitstempel bleibt');

// Uhr des Geräts merkt sich den neuesten Zeitstempel
assert.strictEqual(DB.meta.clock, 20);

console.log('ok   merge: neuer Wert gewinnt je Feld, älterer verliert, Uhr merkt sich den neuesten Stand');
