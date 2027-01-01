// Tests für sync() in www/index.html mit nachgestelltem Server. Aufruf: node test/sync.test.js
// shortcut: Funktionen werden per Text herausgeschnitten, bricht bei Umbenennung, dann Test anpassen
const assert = require('assert');
const fs = require('fs');
const path = require('path');

const html = fs.readFileSync(path.join(__dirname, '..', 'www', 'index.html'), 'utf8');
function fn(name) {
  const m = html.match(new RegExp('^  function ' + name + '\\(.*(?:\\}$|\\n[\\s\\S]*?^  \\}$)', 'm'));
  assert.ok(m, name + '() nicht in index.html gefunden');
  return m[0];
}
function app(anzahl, serverRolle) {
  const DB = { docs: { log: {} }, meta: { token: 't', seq: 0, clock: 0, user: { role: 'user' } } };
  for (let i = 0; i < anzahl; i++) DB.docs.log['l' + i] = { d: { msg: i }, f: { msg: 1 }, dirty: 1 };
  const pakete = [];
  const fetch = (url, o) => {
    pakete.push(JSON.parse(o.body).push.length);
    const j = { ok: true, docs: [], seq: 0, more: false, user: { role: serverRolle } };
    return Promise.resolve({ ok: true, status: 200, text: () => Promise.resolve(JSON.stringify(j)) });
  };
  const nix = () => {};
  const sync = new Function('DB', 'fetch', 'navigator', 'window', 'serverUrl', 'syncLabel', 'syncSoon', 'persist', 'render', 'apiMerken',
    'var syncing = false, syncTimer = null, syncErr = "";\n' + ['darf', 'merge', 'dirtyDocs', 'sync'].map(fn).join('\n') + '\nreturn sync;')(
    DB, fetch, { onLine: true }, {}, () => 'x', nix, nix, nix, nix, nix);
  return { DB, sync, pakete, offen: () => Object.values(DB.docs.log).filter((x) => x.dirty).length };
}

(async () => {
  let a = app(1100, 'user');
  await a.sync();
  assert.deepStrictEqual(a.pakete, [500, 500, 100]);
  assert.strictEqual(a.offen(), 0);
  console.log('ok   sync: viele Einträge gehen in Paketen durch');

  a = app(600, 'read');
  await a.sync();
  assert.strictEqual(a.offen(), 600, 'nichts gilt als übertragen');
  await a.sync();
  assert.deepStrictEqual(a.pakete, [500, 0], 'als „Nur lesen“ nichts mehr schicken');
  console.log('ok   sync: auf „Nur lesen“ gestellt, Einträge bleiben offen');

  // „Alarm NICHT gesendet“ verschwindet erst, wenn der Server den Alarm angenommen hat
  for (const [rolle, rest] of [['user', 0], ['read', 5]]) {
    a = app(0, rolle);
    a.DB.docs.einsatz = { e: { d: { alarmT: 5 }, f: { alarmT: 5 }, dirty: 5 } };
    a.DB.meta.alarmNeu = 5;
    await a.sync();
    assert.strictEqual(a.DB.meta.alarmNeu, rest, rolle);
  }
  console.log('ok   sync: Alarm gilt erst als gesendet, wenn der Server ihn annimmt');
})().catch((e) => { console.error(e); process.exit(1); });
