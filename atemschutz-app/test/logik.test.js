// Prüft Lage und Abgleich direkt aus www/index.html. Aufruf: node test/logik.test.js
const assert = require("assert"), fs = require("fs"), path = require("path");
const html = fs.readFileSync(path.join(__dirname, "../www/index.html"), "utf8");
function hole(name) {
  const m = new RegExp("\\n  function " + name + "\\([\\s\\S]*?\\n  }\\n").exec(html);
  assert(m, name + " nicht gefunden");
  return m[0];
}
const DB = { docs: {}, meta: { clock: 0 } };
const MS = /var MS = .*;/.exec(html)[0];
const { lage, merge } = new Function("DB", "var MIN = 60000; " + MS + hole("lage") + hole("merge") + "return { lage: lage, merge: merge };")(DB);

const M = 60000, t = (o) => Object.assign({ status: "laeuft", start: 0, planMin: 30, ms: [true, true] }, o);
assert.equal(lage(t({ ms: [false, false] }), 10 * M - 1).k, "ok");
assert.equal(lage(t({ ms: [false, false] }), 10 * M).k, "abfrage");
assert.equal(lage(t({}), 30 * M - 1).k, "ok");
assert.equal(lage(t({}), 30 * M).k, "ueber");
assert.equal(lage(t({ noContact: true }), 31 * M).k, "kontakt", "Überzeit darf „Kein Kontakt“ nicht verdecken");
assert.equal(lage(t({ noContact: true, notfall: true }), 31 * M).k, "notfall");

const doc = (d, ts) => ({ c: "trupp", i: "1", d: d, f: Object.fromEntries(Object.keys(d).map((k) => [k, ts])) });
assert(merge(doc({ name: "A", ziel: "Keller" }, 10)));
assert(!merge(doc({ name: "alt" }, 5)), "älterer Wert darf nicht gewinnen");
assert(!merge(doc({ name: "gleich" }, 10)));
assert(merge(doc({ name: "neu" }, 11)));
assert(!merge({ c: "trupp", i: "1", d: { ziel: "Dach" }, f: {} }), "Feld ohne Zeitstempel bleibt");
assert.deepEqual(DB.docs.trupp["1"].d, { name: "neu", ziel: "Keller" });
assert.equal(DB.meta.clock, 11);
// ASLT: Station, Erholung bis zum Ablauf, Überziehen
const aslt = new Function(/var ASLT = \[[\s\S]*?\];/.exec(html)[0] + /var ASLT_MAX.*/.exec(html)[0] + hole("asltLage") + "return { lage: asltLage, liste: ASLT, max: ASLT_MAX };")();
assert.equal(aslt.liste.reduce((a, s) => a + s.ms, 0), aslt.max);
const T = 1000000, k = (o, sek) => { const L = aslt.lage(Object.assign({ start: T }, o), T + sek * 1000); return L.k + (L.st + 1) + ":" + L.rest / 1000; };
assert.equal(k({}, 0), "station1:240");
assert.equal(k({}, 240), "station1:0");
assert.equal(k({}, 241), "ueber1:-1");
assert.equal(k({ z0: T + 200000 }, 239), "pause2:1");
assert.equal(k({ z0: T + 200000 }, 240), "station2:210");
assert.equal(k({ z0: T + 250000 }, 251), "station2:209", "nach Überziehen beginnt die nächste sofort");
assert.equal(k({ z0: T + 1, z1: T + 2, z2: T + 3, z3: T + 4, z4: T + 860000 }, 860), "erholung6:300");
console.log("Logik in Ordnung.");
