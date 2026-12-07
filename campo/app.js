'use strict';
const $ = id => document.getElementById(id);
const API = '../';
let sessao = null, tipo = 'nova', pos = null, watchId = null, fotoBlob = null, nascentes = [], aSincronizar = false;

// ---------- IndexedDB (fila de registos + dados guardados)
const dbP = new Promise((ok, err) => {
  const r = indexedDB.open('cacimba-campo', 1);
  r.onupgradeneeded = () => { r.result.createObjectStore('fila', {keyPath: 'client_id'}); r.result.createObjectStore('kv'); };
  r.onsuccess = () => ok(r.result); r.onerror = () => err(r.error);
});
async function tx(store, modo, fn) {
  const db = await dbP;
  return new Promise((ok, err) => { const t = db.transaction(store, modo); const q = fn(t.objectStore(store)); t.oncomplete = () => ok(q && q.result); t.onerror = () => err(t.error); });
}
const kvGet = k => tx('kv', 'readonly', s => s.get(k));
const kvSet = (k, v) => tx('kv', 'readwrite', s => s.put(v, k));
const filaTodos = () => tx('fila', 'readonly', s => s.getAll());
const filaPut = o => tx('fila', 'readwrite', s => s.put(o));
const filaDel = id => tx('fila', 'readwrite', s => s.delete(id));

// ---------- utilitários
const decodificar = t => { const d = document.createElement('textarea'); d.innerHTML = t == null ? '' : t; return d.value; }; // a base guarda texto escapado
const novoId = () => (crypto.randomUUID ? crypto.randomUUID() : Date.now().toString(16) + Math.random().toString(16).slice(2)).replace(/[^0-9a-f-]/gi, '');
const hoje = () => { const d = new Date(); return new Date(d - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10); };
function mostrar(el, texto, cls) { el.innerHTML = ''; if (!texto) return; const d = document.createElement('div'); d.className = 'msg ' + (cls || ''); d.textContent = texto; el.appendChild(d); }
async function pedir(url, opc) {
  const r = await fetch(API + url, Object.assign({credentials: 'same-origin'}, opc));
  const txt = await r.text(); let j = null; try { j = JSON.parse(txt); } catch (e) {}
  return {status: r.status, json: j, texto: txt.replace(/^ERROR:?\s*/, '')};
}

// ---------- sessão
async function carregarSessao() {
  try {
    const r = await pedir('auth_sessao.php');
    if (r.json && r.json.logado) { sessao = {nome: r.json.nome, papel: r.json.papel, csrf: r.json.csrf}; await kvSet('sessao', sessao); return true; }
    sessao = null; return false;
  } catch (e) { sessao = await kvGet('sessao') || null; return !!sessao; } // sem rede: continua a poder registar
}
async function entrar() {
  const fd = new FormData(); fd.append('login', $('lg').value.trim()); fd.append('senha', $('pw').value);
  mostrar($('mLogin'), 'A entrar…');
  try {
    const r = await pedir('auth_login.php', {method: 'POST', body: fd});
    if (r.json && r.json.ok) { sessao = {nome: r.json.nome, papel: r.json.papel, csrf: r.json.csrf}; await kvSet('sessao', sessao); $('pw').value = ''; await arrancar(); }
    else mostrar($('mLogin'), r.texto || 'Não foi possível entrar.', 'err');
  } catch (e) { mostrar($('mLogin'), 'Sem ligação. Ligue-se à internet para entrar.', 'err'); }
}
async function sair() {
  const pend = (await filaTodos()).length;
  if (pend && !confirm('Há ' + pend + ' registo(s) por enviar. Se sair, ficam guardados neste telemóvel até voltar a entrar. Sair?')) return;
  try { await pedir('auth_logout.php', {method: 'POST', headers: {'X-CSRF-Token': sessao ? sessao.csrf : ''}}); } catch (e) {}
  sessao = null; await kvSet('sessao', null); vista();
}
function vista() {
  $('vLogin').classList.toggle('hide', !!sessao); $('vApp').classList.toggle('hide', !sessao);
  $('quem').textContent = sessao ? sessao.nome : '';
}

// ---------- GPS
function iniciarGps() {
  if (!navigator.geolocation) { $('gps').textContent = 'Este aparelho não tem GPS no navegador.'; return; }
  if (watchId !== null) navigator.geolocation.clearWatch(watchId);
  pos = null; $('gps').className = 'gps'; $('gps').textContent = 'A obter posição… (ao ar livre é mais rápido)';
  watchId = navigator.geolocation.watchPosition(p => {
    if (!pos || p.coords.accuracy <= pos.precisao) pos = {lat: p.coords.latitude, lon: p.coords.longitude, precisao: p.coords.accuracy};
    const a = Math.round(pos.precisao), g = $('gps');
    g.className = 'gps ' + (a <= 20 ? 'bom' : 'mau');
    g.textContent = pos.lat.toFixed(5) + ', ' + pos.lon.toFixed(5) + ' — precisão ±' + a + ' m' + (a > 20 ? ' (espere um pouco por melhor sinal)' : ' ✔');
  }, e => { $('gps').className = 'gps mau'; $('gps').textContent = e.code === 1 ? 'Permissão de localização negada. Ative-a nas definições do navegador.' : 'Não foi possível obter a posição.'; },
  {enableHighAccuracy: true, maximumAge: 0, timeout: 60000});
}

// ---------- foto
async function comprimir(file, max = 1600) {
  const bmp = await createImageBitmap(file, {imageOrientation: 'from-image'});
  const k = Math.min(1, max / Math.max(bmp.width, bmp.height));
  const c = document.createElement('canvas'); c.width = Math.round(bmp.width * k); c.height = Math.round(bmp.height * k);
  c.getContext('2d').drawImage(bmp, 0, 0, c.width, c.height);
  return new Promise((ok, err) => c.toBlob(b => b ? ok(b) : err(new Error('falhou')), 'image/jpeg', 0.8));
}
$('foto').addEventListener('change', async e => {
  const f = e.target.files[0]; fotoBlob = null; $('prev').classList.add('hide'); if (!f) return;
  try { fotoBlob = await comprimir(f); $('prev').src = URL.createObjectURL(fotoBlob); $('prev').classList.remove('hide'); }
  catch (er) { mostrar($('msg'), 'Não foi possível ler esta foto. Tente outra.', 'err'); }
});

// ---------- formulário
function escolherTipo(t) {
  tipo = t; $('tNova').classList.toggle('on', t === 'nova'); $('tVisita').classList.toggle('on', t === 'visita');
  $('bVis').classList.toggle('hide', t !== 'visita'); $('bNome').classList.toggle('hide', t !== 'nova'); $('bExtra').classList.toggle('hide', t !== 'nova');
}
function preencherNascentes() {
  const s = $('nasc'); s.innerHTML = '<option value="">Escolha…</option>';
  const ord = nascentes.slice().sort((a, b) => decodificar(a.nome).localeCompare(decodificar(b.nome)));
  for (const n of ord) {
    const o = document.createElement('option'); o.value = n.id;
    o.textContent = decodificar(n.nome) + (n.data_ultima_visita ? ' (última visita ' + n.data_ultima_visita + ')' : ' (sem visitas)'); s.appendChild(o);
  }
}
async function carregarNascentes() {
  try { const r = await pedir('campo_lista.php'); if (r.json && r.json.nascentes) { nascentes = r.json.nascentes; await kvSet('nascentes', nascentes); } }
  catch (e) { nascentes = await kvGet('nascentes') || []; }
  preencherNascentes();
}
$('f').addEventListener('submit', async e => {
  e.preventDefault(); const m = $('msg'); mostrar(m, '');
  if (tipo === 'nova' && $('nome').value.trim().length < 2) return mostrar(m, 'Escreva o nome da nascente.', 'err');
  if (tipo === 'visita' && !$('nasc').value) return mostrar(m, 'Escolha a nascente visitada.', 'err');
  if (!fotoBlob) return mostrar(m, 'Tire a foto do estado da nascente.', 'err');
  if (!$('estado').value) return mostrar(m, 'Indique o estado de conservação.', 'err');
  if (tipo === 'nova' && !pos) return mostrar(m, 'Ainda sem posição GPS. Espere ou toque em "Capturar posição".', 'err');
  const reg = {client_id: novoId(), tipo, nome: $('nome').value.trim(), nascente_id: $('nasc').value, estado: $('estado').value,
    data_visita: $('data').value || hoje(), tipo_nascente: $('tipo').value, qual_agua: $('qual').value, uso: $('uso').value,
    vazao: $('vazao').value.trim().replace(',', '.'), municipio: $('mun').value.trim(), obs: $('obs').value.trim(), foto: fotoBlob,
    lat: pos ? pos.lat : '', lon: pos ? pos.lon : '', precisao: pos ? pos.precisao : '', estado_envio: 'fila', criado: Date.now()};
  await filaPut(reg);
  $('f').reset(); fotoBlob = null; $('prev').classList.add('hide'); $('data').value = hoje(); escolherTipo(tipo);
  mostrar(m, 'Registo guardado neste telemóvel. ' + (navigator.onLine ? 'A enviar…' : 'Será enviado quando houver internet.'), 'ok');
  iniciarGps(); sincronizar();
});

// ---------- envio
function formDe(r) {
  const fd = new FormData();
  for (const k of ['client_id', 'tipo', 'nascente_id', 'nome', 'lat', 'lon', 'precisao', 'data_visita', 'estado', 'vazao', 'municipio', 'obs'])
    fd.append(k, r[k] == null ? '' : r[k]);
  fd.append('tipo_nascente', r.tipo_nascente || ''); fd.append('qual_agua', r.qual_agua || ''); fd.append('uso', r.uso || '');
  fd.append('foto', r.foto, 'foto.jpg'); return fd;
}
async function sincronizar() {
  if (aSincronizar || !sessao) return; aSincronizar = true;
  try {
    for (const r of await filaTodos()) {
      let resp;
      try { resp = await pedir('campo_submeter.php', {method: 'POST', body: formDe(r), headers: {'X-CSRF-Token': sessao.csrf}}); }
      catch (e) { break; } // sem rede: tenta mais tarde
      if (resp.json && resp.json.ok) { await filaDel(r.client_id); continue; }
      if (resp.status === 401 || resp.status === 403) { if (!(await carregarSessao())) { vista(); break; } continue; }
      if (resp.status >= 500 || resp.status === 429) break;
      r.estado_envio = 'erro'; r.erro = resp.texto; await filaPut(r); // erro do registo: fica para o utilizador corrigir ou apagar
    }
  } finally { aSincronizar = false; }
  desenharLista(); carregarNascentes();
}
async function desenharLista() {
  const L = $('lista'); L.innerHTML = '';
  const fila = await filaTodos();
  const add = (titulo, sub, tag, cls, apagar) => {
    const d = document.createElement('div'); d.className = 'item';
    const b = document.createElement('b'); b.textContent = titulo; d.appendChild(b);
    const t = document.createElement('span'); t.className = 'tag ' + cls; t.textContent = tag; t.style.marginLeft = '8px'; d.appendChild(t);
    if (sub) { const s = document.createElement('div'); s.innerHTML = ''; const sm = document.createElement('small'); sm.textContent = sub; s.appendChild(sm); d.appendChild(s); }
    if (apagar) { const x = document.createElement('button'); x.className = 'sec'; x.textContent = 'Apagar este registo'; x.onclick = async () => { if (confirm('Apagar este registo do telemóvel?')) { await filaDel(apagar); desenharLista(); } }; d.appendChild(x); }
    L.appendChild(d);
  };
  for (const r of fila) add(r.tipo === 'nova' ? r.nome : 'Visita: ' + decodificar((nascentes.find(n => String(n.id) === String(r.nascente_id)) || {}).nome || ''),
    r.estado_envio === 'erro' ? 'Não aceite: ' + r.erro : 'Por enviar (guardado no telemóvel)', r.estado_envio === 'erro' ? 'erro' : 'por enviar', r.estado_envio === 'erro' ? 'rejeitado' : 'fila', r.estado_envio === 'erro' ? r.client_id : null);
  try {
    const r = await pedir('campo_minhas.php');
    if (r.json && r.json.registos) {
      await kvSet('minhas', r.json.registos);
      for (const x of r.json.registos) add(decodificar(x.nome || '') || ('Visita #' + x.nascente_id), (x.data_visita || '') + (x.motivo ? ' — ' + decodificar(x.motivo) : ''), {pendente: 'à espera de aprovação', aprovado: 'aprovado', rejeitado: 'rejeitado'}[x.estado] || x.estado, x.estado, null);
    }
  } catch (e) { for (const x of (await kvGet('minhas')) || []) add(decodificar(x.nome || '') || 'Visita', x.data_visita || '', x.estado, x.estado, null); }
  if (!L.children.length) L.textContent = 'Ainda não enviou registos.';
}
function rede() { $('estadoRede').textContent = navigator.onLine ? '🟢 Com internet' : '🟠 Sem internet — os registos ficam guardados no telemóvel'; }

async function arrancar() {
  vista(); if (!sessao) return;
  rede(); $('data').value = hoje(); escolherTipo(tipo); iniciarGps();
  await carregarNascentes(); await sincronizar(); desenharLista();
}
$('bEntrar').onclick = entrar; $('pw').addEventListener('keydown', e => { if (e.key === 'Enter') entrar(); });
$('tNova').onclick = () => escolherTipo('nova'); $('tVisita').onclick = () => escolherTipo('visita');
$('bGps').onclick = iniciarGps; $('bSync').onclick = sincronizar; $('bSair').onclick = sair;
window.addEventListener('online', () => { rede(); sincronizar(); }); window.addEventListener('offline', rede);
if ('serviceWorker' in navigator) navigator.serviceWorker.register('sw.js').catch(() => {});
(async () => { await carregarSessao(); await arrancar(); })();
