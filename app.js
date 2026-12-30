// Stock Monitoring System
// Dashboard, graph, alerts and settings.
// Class names match index.php and style.css.
let items = [], sel = 0, stamp = '', hours = 24;
const titles = {dash: 'Stock Dashboard', graph: 'Graph Analysis', alerts: 'Alerts', settings: 'Settings'};
const dismissed = () => JSON.parse(localStorage.getItem('dismissed') || '{}');

// Show or hide the navigation menu.
function toggleMenu() { const m = document.getElementById('menu'); m.style.display = m.style.display === 'block' ? 'none' : 'block'; }

// Switch between dashboard, graph, alerts and settings pages.
function show(v) {
  document.getElementById('menu').style.display = 'none';
 document.querySelectorAll('.view').forEach(e => e.classList.remove('on'));
  document.getElementById('v-' + v).classList.add('on');
  document.getElementById('title').textContent = titles[v];
  if (v === 'graph') drawChart();
}

function openGraph(i) { sel = i; renderGauge(); show('graph'); const b = document.getElementById('gb' + i); if (b) b.scrollIntoView({behavior: 'smooth'}); }

function dismiss(name) { const d = dismissed(); d[name] = 1; localStorage.setItem('dismissed', JSON.stringify(d)); render(); }

// Refresh the dashboard cards, active alerts and settings display.
function render() {
  const d = dismissed();
  items.forEach(i => { if (!i.low) delete d[i.name]; });   // alert comes back if stock drops again
  localStorage.setItem('dismissed', JSON.stringify(d));
  const active = items.filter(i => i.low && !d[i.name]);
  const ls = JSON.parse(localStorage.getItem('lowSince') || '{}');   // when each container went low
  items.forEach(i => {
    if (i.low && !ls[i.name]) ls[i.name] = new Date().toLocaleString([], {day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit'});
    if (!i.low) delete ls[i.name];
  });
  localStorage.setItem('lowSince', JSON.stringify(ls));

  document.getElementById('cards').innerHTML = items.map((i, n) => `
    <div class="stock-container"><div class="stock-card ${i.low ? 'low' : ''}">
      <div class="item-image">${i.image ? `<img src="${i.image}" alt="" onerror="this.parentNode.textContent='${i.icon || ''}'">` : (i.icon || '')}</div>
      <div class="card-header"><b>${i.name} Container</b><span class="stock-status ${i.low ? 'low' : ''}">${i.low ? 'LOW STOCK' : 'NORMAL'}</span></div>
      <small>Current Weight</small>
      <div class="stock-weight">${i.weight.toFixed(2)} Kg${i.low ? '<span class="low-label">LOW</span>' : ''}</div>
      <small>Threshold ${i.min.toFixed(2)} kg</small>
      <div class="weight-bar"><i style="width:${Math.min(100, i.weight / i.max * 100)}%"></i></div>
      <small class="stock-info">Last reading: ${stamp}</small>
      ${predictionText(i) ? `<small class="stock-info">${predictionText(i)}</small>` : ''}
    </div>
    <button class="outline-button" onclick="openGraph(${n})">Graph analysis</button></div>`).join('');

  document.getElementById('alerts').innerHTML = active.length ? active.map(i => `
    <div class="alert-container"><div class="stock-card low">
      <div class="card-header"><b>${i.name} Container</b><button class="icon-button" onclick="dismiss('${i.name}')">✕</button></div>
      <p class="alert-description">Current weight: <b>${i.weight.toFixed(2)} kg</b><br>Threshold: <b>${i.min.toFixed(2)} kg</b></p>
      <small>Status:</small> <span class="stock-status low">LOW STOCK</span>
    </div>
    <div class="warning-message"><div>${i.name} stock is below minimum threshold. Please restock soon!!<br><small>Low since ${ls[i.name]}</small></div></div>
    <button class="outline-button" onclick="dismiss('${i.name}')">Dismiss</button></div>`).join('') : '<div class="empty-message">No active alerts. All stock levels are OK.</div>';

  const c = document.getElementById('count');
  c.style.display = active.length ? 'inline-block' : 'none';
  c.textContent = active.length;
  renderGauge();
  renderSettings();
}

function renderGauge() {
  const box = document.getElementById('graphs');
  if (!items.length) return;
  if (box.children.length !== items.length) {
    box.innerHTML = items.map((i, n) => `
      <div class="graph-container" id="gb${n}">
        <div class="card weight-gauge" id="gauge${n}"></div>
        <div class="card">
          <div class="card-header"><b>${i.name}</b></div>
          <canvas id="chart${n}"></canvas>
        </div>
      </div>`).join('');
  }
  items.forEach((i, n) => {
    const pct = Math.min(1, i.weight / i.max), len = 188.5, col = i.low ? '#c43d1f' : '#2f8f58';
    document.getElementById('gauge' + n).innerHTML = `
      <b>${i.name} Container</b>
      <svg viewBox="0 0 160 100" width="220"><path d="M20 80 A60 60 0 0 1 140 80" fill="none" stroke="#dde2dc" stroke-width="14" stroke-linecap="round"/>
      <path d="M20 80 A60 60 0 0 1 140 80" fill="none" stroke="${col}" stroke-width="14" stroke-linecap="round" stroke-dasharray="${pct * len} ${len}"/>
      <text x="80" y="76" text-anchor="middle" font-size="18" fill="${col}" font-weight="600">${i.weight.toFixed(2)} kg</text></svg>
      <span class="stock-status ${i.low ? 'low' : ''}">${i.low ? 'Low stock' : 'Normal'}</span>`;
  });
}

// Request the latest stock readings from the PHP API and refresh the page.
async function update() {
  try {
    const r = await fetch('api.php');
    if (r.status === 401) { location.reload(); return; }
    const d = await r.json();
    if (!d.online) throw d.error || 0;
    items = d.items; stamp = d.date + ', ' + d.time + (d.stale ? ' (ESP32 not sending, check device)' : ''); render();
  } catch (e) {
    document.getElementById('cards').innerHTML = '<div class="empty-message">No data yet.<br>' + (typeof e === 'string' ? e : 'Check the ESP32 (WiFi, server address, API key)') + '</div>';
  }
}

// ---------- Graphs: 1h/24h regular weight line; 7d estimated daily consumption ----------
// History is never modified. A zero can mean a lifted container OR a truly empty one;
// this presentation omits zero from the weight trend and explains the limitation.
const GRAPH_ROSE = '#1b2c52';   // main line (green for normal)
const GRAPH_MUTED = '#6a6f80';  // teks paksi dan label (kelabu kebiruan)
const GRAPH_GRID = '#e3dcc8';   // garis grid (ivory)
const GRAPH_LOW = '#c43d1f'

// Prepare the canvas size and drawing context for a stock graph.
function graphCanvas(n) {
  const c = document.getElementById('chart' + n);
  if (!c) return null;
  const dpr = window.devicePixelRatio || 1;
  const W = c.clientWidth, H = c.clientHeight;
  if (W < 100 || H < 80) return null;
  c.width = Math.round(W * dpr);
  c.height = Math.round(H * dpr);
  const g = c.getContext('2d');
  g.scale(dpr, dpr);
  g.font = '11px Barlow, system-ui, sans-serif';
  g.lineJoin = 'round';
  g.lineCap = 'round';
  return {g, W, H, L:48, R:18, T:20, B:42};
}

function graphMessage(g, W, H, msg) {
  g.fillStyle = GRAPH_MUTED;
  g.textAlign = 'center';
  g.fillText(msg, W / 2, H / 2);
}

function graphAxes(ctx, top, formatter) {
  const {g, W, H, L, R, T, B} = ctx;
  const Y = v => H - B - (H - T - B) * v / top;
  g.strokeStyle = GRAPH_GRID;
  g.fillStyle = GRAPH_MUTED;
  g.lineWidth = 1;
  g.setLineDash([]);
  for (let k = 0; k <= 4; k++) {
    const val = top * k / 4, y = Y(val);
    g.beginPath(); g.moveTo(L, y); g.lineTo(W - R, y); g.stroke();
    g.textAlign = 'right';
    g.fillText(formatter(val), L - 9, y + 4);
  }
  return Y;
}

function graphScale(max) {
  const target = Math.max(max, 0.1) / 4;
  const unit = Math.pow(10, Math.floor(Math.log10(target)));
  const nice = [1, 2, 2.5, 5, 10].find(n => n * unit >= target) || 10;
  return Math.max(0.1, nice * unit * 4);
}

// Draw the stock weight trend and show the minimum threshold line.
function drawWeightGraph(ctx, history, item, periodHours) {
  const {g,W,H,L,R,T,B} = ctx;
  const now = Date.now(), periodStart = now - periodHours * 3600000;
  const rows = history.filter(p => Array.isArray(p) && Number.isFinite(p[0]) && Number.isFinite(p[1]) && p[0] >= periodStart && p[0] <= now)
    .sort((a,b) => a[0] - b[0]);
  // A zero may mean an empty container OR a lifted container. Do not make up a
  // continuous weight while the container is missing; keep raw history intact.
  const valid = rows.filter(p => p[1] > 0);
  if (!valid.length) {
    const Y0 = graphAxes(ctx, Math.max(1, item?.min || 0.5), v => v.toFixed(1));
    if (item && Number.isFinite(Number(item.min)) && typeof Y0 === 'function') {   // keep the red minimum line even with no data
      const ym = Y0(Math.max(0, Number(item.min)));
      g.save(); g.strokeStyle = GRAPH_LOW; g.lineWidth = 1.5; g.setLineDash([6, 4]);
      g.beginPath(); g.moveTo(L, ym); g.lineTo(W - R, ym); g.stroke(); g.restore();
      g.fillStyle = GRAPH_LOW; g.textAlign = 'right';
      g.fillText('Minimum ' + Number(item.min).toFixed(2) + ' kg', W - R, ym + 15);
    }
    graphMessage(g,W,H,'No positive weight readings in this period');
    return;
  }

  // Show the entire selected period (not auto-zoomed to just the readings).
  // For 1 hour this makes the minute scale easy to follow and truthful.
  const xMin = periodStart, xMax = now;
  const X = t => L + (W-L-R) * (t-xMin) / (xMax-xMin);

  // Tight but truthful vertical range; no fabricated points. This makes a
  // 1.40 -> 1.25 kg stock change visible instead of a flat line near 2 kg.
  const weights = valid.map(p => p[1]);
  const lo = Math.min(...weights), hi = Math.max(...weights);
  const padding = Math.max(0.055, (hi-lo)*0.24);
  let yMin = Math.max(0, Math.floor((lo-padding)*20)/20);
  let yMax = Math.max(yMin+0.1, Math.ceil((hi+padding)*20)/20);
  // Always include the minimum threshold in the Y-axis for 1-hour and 24-hour graphs.
  // Including the threshold in the actual Y scale avoids a misleading overlay.
  if ((periodHours === 1 || periodHours === 24) && item && Number.isFinite(Number(item.min))) {
    const minimum = Math.max(0, Number(item.min));
    const margin = Math.max(0.05, (hi - lo) * 0.12);
    yMin = Math.min(yMin, Math.max(0, Math.floor((minimum - margin) * 20) / 20));
    yMax = Math.max(yMax, Math.ceil((minimum + margin) * 20) / 20);
  }
  const Y = v => H-B-(H-T-B)*(v-yMin)/(yMax-yMin);
  g.lineWidth = 1;
  g.setLineDash([]);
  for(let k=0;k<=4;k++) {
    const value=yMin+(yMax-yMin)*k/4, y=Y(value);
    g.strokeStyle=GRAPH_GRID;
    g.beginPath();g.moveTo(L,y);g.lineTo(W-R,y);g.stroke();
    g.fillStyle=GRAPH_MUTED;g.textAlign='right';
    g.fillText(value.toFixed(2),L-9,y+4);
  }
  if (periodHours === 1) {
    // Six 10-minute intervals (7 tick labels): mm shown explicitly.
    g.fillStyle = GRAPH_MUTED;
    g.font = '10px Barlow, system-ui, sans-serif';
    for (let k=0; k<=6; k++) {
      const ts = xMin + (xMax-xMin) * k / 6;
      g.textAlign = k===0 ? 'left' : k===6 ? 'right' : 'center';
      const label = new Date(ts).toLocaleTimeString('en-MY', {hour:'2-digit',minute:'2-digit',hour12:true});
      g.fillText(label, X(ts), H-12);
    }
    g.font = '11px Barlow, system-ui, sans-serif';
  } else {
    const fmt = {day:'2-digit',month:'short',hour:'2-digit',minute:'2-digit'};
    for(let k=0;k<=4;k++){
      const ts=xMin+(xMax-xMin)*k/4;
      g.fillStyle=GRAPH_MUTED;
      g.textAlign=k===0?'left':k===4?'right':'center';
      g.fillText(new Date(ts).toLocaleString([],fmt),X(ts),H-12);
    }
  }
  if (item && item.min >= yMin && item.min <= yMax) {
    g.strokeStyle=GRAPH_LOW;g.setLineDash([5,5]);
    g.beginPath();g.moveTo(L,Y(item.min));g.lineTo(W-R,Y(item.min));g.stroke();g.setLineDash([]);
    g.fillStyle=GRAPH_LOW;g.textAlign='right';
    g.fillText('min '+item.min.toFixed(2)+' kg',W-R,Math.max(T+10,Y(item.min)-6));
  }

  // Connect only consecutive positive readings within a live sensor interval.
  // Zeros (including lifted containers) and offline gaps break the line; no
  // fake values, smoothing or edits to stored MySQL history.
  const segments = [];
  let segment = [];
  let previous = null;
  for (const p of rows) {
    if (p[1] <= 0) {
      if (segment.length) segments.push(segment);
      segment = [];
      previous = null;
      continue;
    }
    if (previous && p[0] - previous[0] > 15 * 60000) {
      if (segment.length) segments.push(segment);
      segment = [];
    }
    segment.push(p);
    previous = p;
  }
  if (segment.length) segments.push(segment);

  for (const seg of segments) {
    if (seg.length > 1) {
      g.beginPath();
      g.moveTo(X(seg[0][0]), Y(seg[0][1]));
      for (let i = 1; i < seg.length; i++) {
        g.lineTo(X(seg[i][0]), Y(seg[i][1]));
      }
      g.strokeStyle = GRAPH_ROSE;
      g.lineWidth = 2.4;
      g.setLineDash([]);
      g.stroke();
    }
    // Small markers: always show endpoints; sample long segments neatly.
    const every = Math.max(1, Math.ceil(seg.length / 12));
    seg.forEach((p, i) => {
      if (i !== 0 && i !== seg.length - 1 && i % every !== 0) return;
      g.beginPath();
      g.arc(X(p[0]), Y(p[1]), 2.8, 0, 2 * Math.PI);
      g.fillStyle = GRAPH_ROSE;
      g.fill();
    });
  }

  const lastReading = valid[valid.length - 1];
  g.fillStyle = GRAPH_ROSE;
  g.font = '600 11px Barlow, system-ui, sans-serif';
  g.textAlign = X(lastReading[0]) > W - 100 ? 'right' : 'left';
  g.fillText(lastReading[1].toFixed(2) + ' kg',
    X(lastReading[0]) + (X(lastReading[0]) > W - 100 ? -9 : 9),
    Math.max(T + 10, Y(lastReading[1]) - 12));
}

function localDayKey(ms) {
  const d = new Date(ms);
  return d.getFullYear() + '-' + String(d.getMonth()+1).padStart(2,'0') + '-' + String(d.getDate()).padStart(2,'0');
}

// Calculate estimated daily consumption from valid historical readings.
function dailyConsumption(history, now) {
  const days = [];
  for (let back = 6; back >= 0; back--) {
    const d = new Date(now);
    d.setHours(12,0,0,0); d.setDate(d.getDate()-back);
    days.push({key:localDayKey(d.getTime()),date:new Date(d),used:0,hasData:false});
  }
  const byDay = new Map(days.map(d => [d.key,d]));
  const rows = history.filter(p => Array.isArray(p) && Number.isFinite(p[0]) && Number.isFinite(p[1]) && p[0] <= now)
    .sort((a,b)=>a[0]-b[0]);
  let previous = null;
  rows.forEach(p => {
    const day = byDay.get(localDayKey(p[0]));
    if (day) day.hasData = true;
    // Skip zero/lifted-container episodes: never count a drop to zero as consumption.
    if (p[1] <= 0) {previous = null;return;}
    if (previous && day) {
      const seconds = (p[0]-previous[0])/1000;
      const drop = previous[1]-p[1];
      // Same conservative constraints as the existing restock prediction:
      // ignore sensor noise (<20 g), jumps (>500 g) and impossible drop rates.
      // Only compare readings <=30 min apart; offline days remain unknown.
     if (seconds > 0 && seconds <= 1800 && drop > 0.005 && drop <= 0.5 && drop / seconds <= 0.002) day.used += drop;
    }
    previous = p;
  });
  return days;
}

// Display the seven-day estimated consumption as a bar chart.
function drawDailyConsumption(ctx, history) {
  const {g,W,H,L,R,T,B} = ctx;
  const days = dailyConsumption(history, Date.now());
  const max = Math.max(0.1, ...days.filter(d=>d.hasData).map(d=>d.used));
  const top = graphScale(max);
  const Y = graphAxes(ctx,top,v => v.toFixed(top<=2?2:1));
  const width = (W-L-R)/7;
  g.textAlign = 'center';
  days.forEach((d,i) => {
    const center = L+(i+0.5)*width;
    g.fillStyle = GRAPH_MUTED;
    g.fillText(d.date.toLocaleDateString([], {weekday:'short'}),center,H-24);
    g.fillText(d.date.toLocaleDateString([], {day:'2-digit',month:'short'}),center,H-10);
    if (!d.hasData) {g.fillText('—',center,H-B-7);return;}
    const barW = Math.min(46, width*0.55);
    const y = Y(d.used);
    const height = Math.max(0,H-B-y);
    g.fillStyle = GRAPH_ROSE;
    if (height > 0) g.fillRect(center-barW/2,y,barW,height);
    else {g.beginPath();g.arc(center,H-B,2.5,0,Math.PI*2);g.fill();}
    if (d.used > 0) {
      g.font='10px Barlow,system-ui,sans-serif';
      g.fillText(d.used.toFixed(2),center,Math.max(T+8,y-7));
      g.font='11px Barlow,system-ui,sans-serif';
    }
  });
  if (!days.some(d=>d.hasData)) graphMessage(g,W,H,'No sensor readings in the past 7 days');
}

// Load graph history from the API and select the correct chart type.
async function drawChart() {
  const r = await fetch('api.php?action=history&hours=' + hours);
  if (!r.ok) return;
  const all = await r.json();
  if (!Array.isArray(all)) return;
  all.forEach((history,n) => {
    const ctx = graphCanvas(n);
    if (!ctx || !Array.isArray(history)) return;
    const title = document.querySelector('#gb'+n+' .card-header b');
    if (hours === 168) {
      if (title) title.textContent = items[n].name+' Estimated Daily Consumption';
      drawDailyConsumption(ctx,history);
    } else {
      if (title) title.textContent = items[n].name+'  Stock Weight Over Time';
      drawWeightGraph(ctx,history,items[n],hours);
    }
  });
}

// ---------- Smart Restock Prediction (minimum threshold) ----------
// Convert the prediction result into a message for the dashboard.
function predictionText(i) {
  const p = i.prediction;
  if (!p || p.status === 'unavailable') return 'Smart Restock: Prediction unavailable (sensor offline or insufficient history)';
  if (p.status === 'low') return 'Smart Restock: LOW STOCK — restock now';
  if (p.status === 'stable') return 'Smart Restock: No reliable consumption trend yet';
  if (!Number.isFinite(Number(p.days))) return 'Smart Restock: Prediction unavailable';
  const d = Number(p.days);
  const when = d < 1 ? '~' + Math.max(1, Math.round(d * 24)) + ' hours' : '~' + d.toFixed(1) + ' days';
  return 'Smart Restock: Estimated time to minimum ' + when + (p.status === 'soon' ? ' — RESTOCK SOON' : '');
}

// ---------- Settings page ----------
// Display editable item names and minimum stock thresholds.
function renderSettings() {
  const box = document.getElementById('settings');
  if (!items.length) return;
  if (!box.dataset.built) {      // build once so typing is not wiped by the 3 second refresh
    box.dataset.built = 1;
    box.innerHTML = items.map(i => `
      <div class="card settings-card" id="sc-${i.field}">
        <div class="item-image">${i.image ? `<img src="${i.image}" alt="" onerror="this.parentNode.textContent='${i.icon || ''}'">` : (i.icon || '')}</div>
        <b>${i.name} Container</b>
        <small>Capacity ${i.max} kg</small>
        <div class="settings-status"><span class="settings-weight" id="s-w-${i.field}"></span><span class="stock-status" id="s-badge-${i.field}"></span></div>
        <div class="weight-bar"><i id="s-bar-${i.field}"></i></div>
        <div class="settings-fields">
          <label class="form-label">Name <input id="s-name-${i.field}" value="${i.name}"></label>
          <label class="form-label">Minimum level (kg) <input id="s-min-${i.field}" type="number" step="0.05" min="0" value="${i.min}"></label>
          <p class="help-text">Alert is sent when the weight falls below this level.</p>
        </div>
      </div>`).join('') + `
      <button class="primary-button" onclick="saveSettings()">Save settings</button>
      <div class="empty-message" id="s-msg"></div>`;
  }
  items.forEach(i => {       // live status refresh, inputs are never touched
    const $ = id => document.getElementById(id + i.field);
    if (!$('s-w-')) return;
    $('sc-').classList.toggle('low', !!i.low);
    $('s-w-').textContent = i.weight.toFixed(2) + ' kg';
    $('s-badge-').className = 'badge' + (i.low ? ' low' : '');
    $('s-badge-').textContent = i.low ? 'LOW STOCK' : 'NORMAL';
    $('s-bar-').style.width = Math.min(100, i.weight / i.max * 100) + '%';
  });
}

// Send updated item names and minimum thresholds to the PHP API.
async function saveSettings() {
  const body = items.map(i => ({
    field: i.field,
    label: document.getElementById('s-name-' + i.field).value.trim(),
    min: parseFloat(document.getElementById('s-min-' + i.field).value) || 0
  }));
  const r = await fetch('api.php?action=save', {method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify(body)});
  document.getElementById('settings').dataset.built = '';
  await update();
  document.getElementById('s-msg').textContent = r.ok ? 'Saved.' : 'Could not save.';
}


// Change the graph period and redraw the selected chart.
function setRange(h) {
    hours = h;

    document.querySelectorAll('.range button').forEach(button => {
        button.classList.toggle('on', Number(button.dataset.h) === h);
    });

    drawChart();
}

update();
setInterval(update, 3000);
setInterval(() => { if (document.getElementById('v-graph').classList.contains('on')) drawChart(); }, 15000);
