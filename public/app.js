(function () {
  var API = "/api/analytics";
  var TKEY = "fl_an_token";
  var token = localStorage.getItem(TKEY);
  var charts = {};

  var el = function (id) { return document.getElementById(id); };
  function esc(s) { return String(s == null ? "" : s).replace(/[&<>"']/g, function (c) { return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]; }); }
  function authHeaders() { return { "Authorization": "Bearer " + token }; }
  function show(view) {
    el("login").classList.toggle("hidden", view !== "login");
    el("changepw").classList.toggle("hidden", view !== "changepw");
    el("dash").classList.toggle("hidden", view !== "dash");
  }

  async function api(path) {
    var r = await fetch(API + path + (path.indexOf("?") > -1 ? "&" : "?") + "range=" + el("range").value, { headers: authHeaders() });
    if (r.status === 401) { logout(); throw new Error("401"); }
    return r.json();
  }

  // LOGIN
  el("loginForm").addEventListener("submit", async function (e) {
    e.preventDefault(); el("loginErr").textContent = "";
    try {
      var r = await fetch(API + "/login", { method: "POST", headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ email: el("email").value, password: el("password").value }) });
      var d = await r.json();
      if (!r.ok) { el("loginErr").textContent = d.error || "Falha no login"; return; }
      token = d.token; localStorage.setItem(TKEY, token); boot();
    } catch (e) { el("loginErr").textContent = "Erro de conexão"; }
  });

  // TROCAR SENHA (1º acesso)
  el("cpwForm").addEventListener("submit", async function (e) {
    e.preventDefault(); el("cpwErr").textContent = "";
    var n1 = el("newpw").value, n2 = el("newpw2").value;
    if (n1.length < 8) { el("cpwErr").textContent = "Mínimo 8 caracteres"; return; }
    if (n1 !== n2) { el("cpwErr").textContent = "As senhas não coincidem"; return; }
    try {
      var r = await fetch(API + "/change-password", { method: "POST",
        headers: Object.assign({ "Content-Type": "application/json" }, authHeaders()),
        body: JSON.stringify({ new_password: n1 }) });
      var d = await r.json();
      if (!r.ok) { el("cpwErr").textContent = d.error || "Falha ao trocar a senha"; return; }
      el("newpw").value = ""; el("newpw2").value = ""; boot();
    } catch (e) { el("cpwErr").textContent = "Erro de conexão"; }
  });

  function logout() {
    try { fetch(API + "/logout", { method: "DELETE", headers: authHeaders() }); } catch (e) {}
    localStorage.removeItem(TKEY); token = null; show("login");
  }
  el("logout").addEventListener("click", logout);
  el("range").addEventListener("change", loadAll);

  async function boot() {
    try {
      var me = await (await fetch(API + "/me", { headers: authHeaders() })).json();
      if (me.error) { logout(); return; }
      if (me.must_change_password) { show("changepw"); return; }
      el("siteName").textContent = me.site ? me.site.nome : me.nome;
      show("dash"); loadAll();
    } catch (e) { logout(); }
  }

  function kpiCard(v, l) { return '<div class="kpi"><div class="v">' + v + '</div><div class="l">' + l + '</div></div>'; }

  async function loadAll() {
    var ov = await api("/overview");
    el("kpis").innerHTML =
      kpiCard(ov.visitas, "Visitas") + kpiCard(ov.visitantes, "Visitantes") +
      kpiCard(ov.whatsapp, "Cliques WhatsApp") + kpiCard(ov.checkout, "Cliques checkout") +
      kpiCard(ov.conversao + "%", "Conversão") + kpiCard(ov.video_plays, "Plays de vídeo") +
      kpiCard(fmtTime(ov.tempo_medio), "Tempo médio");

    var ts = await api("/timeseries");
    var tsLabels = ts.series.map(function (r) { return r.d.slice(5); });
    drawLine("chartVisitas", tsLabels, [
      { label: "Visitas", data: ts.series.map(function (r) { return +r.visitas; }), color: "#BC13FE", bg: "rgba(188,19,254,.12)" },
      { label: "Visitantes", data: ts.series.map(function (r) { return +r.visitantes; }), color: "#2E2EFF" }
    ]);

    var fn = await api("/funnel");
    var max = Math.max(1, fn.funnel[0].valor);
    el("funnel").innerHTML = fn.funnel.map(function (s) {
      var pct = Math.round((s.valor / max) * 100);
      return '<div class="step"><div style="flex:1"><div style="display:flex;justify-content:space-between"><span>' + s.etapa + '</span><b>' + s.valor + '</b></div><div class="bar" style="width:' + pct + '%"></div></div></div>';
    }).join("");

    var sc = await api("/sources");
    el("sources").innerHTML = sc.sources.length ? sc.sources.map(function (r) {
      return '<div class="row"><span>' + esc(r.fonte) + (r.campanha !== "—" ? " · " + esc(r.campanha) : "") + '</span><span>' + r.visitas + '</span></div>';
    }).join("") : '<div class="row"><span>Sem dados</span><span>0</span></div>';

    var dv = await api("/breakdown?dim=device");
    drawDonut("chartDevice", dv.breakdown.map(function (r) { return r.chave; }), dv.breakdown.map(function (r) { return +r.total; }));

    var wc = await api("/breakdown?dim=cta");
    drawBar("chartWhats", wc.breakdown.map(function (r) { return CTA_LABELS[r.chave] || r.chave || "—"; }), wc.breakdown.map(function (r) { return +r.total; }));

    var vd = await api("/breakdown?dim=video");
    el("videos").innerHTML = vd.breakdown.length ? vd.breakdown.map(function (r) {
      return '<div class="row"><span>' + (r.chave ? esc(r.chave) : "—") + '</span><span>' + r.total + '</span></div>';
    }).join("") : '<div class="row"><span>Sem plays</span><span>0</span></div>';
  }

  var CTA_LABELS = { nav: "Topo", hero: "Herói", card: "Card de preço", cta_final: "CTA final", float: "Botão flutuante", mobile_bar: "Barra mobile", footer: "Rodapé", outro: "Outro" };
  function fmtTime(s) { s = +s || 0; if (s < 60) return s + "s"; return Math.floor(s / 60) + "m " + (s % 60) + "s"; }
  var AXES = { x: { ticks: { color: "#B8B8C0" }, grid: { color: "rgba(255,255,255,.05)" } }, y: { ticks: { color: "#B8B8C0", precision: 0 }, grid: { color: "rgba(255,255,255,.05)" }, beginAtZero: true } };

  function drawLine(id, labels, series) {
    if (charts[id]) charts[id].destroy();
    charts[id] = new Chart(el(id), { type: "line",
      data: { labels: labels, datasets: series.map(function (s) { return { label: s.label, data: s.data, borderColor: s.color, backgroundColor: s.bg || "transparent", fill: !!s.bg, tension: .3, pointRadius: 2, borderWidth: 2 }; }) },
      options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: series.length > 1, labels: { color: "#B8B8C0", boxWidth: 12 } } }, scales: AXES } });
  }
  function drawBar(id, labels, data) {
    if (charts[id]) charts[id].destroy();
    charts[id] = new Chart(el(id), { type: "bar",
      data: { labels: labels, datasets: [{ data: data, backgroundColor: "#BC13FE", borderRadius: 4 }] },
      options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { x: { ticks: { color: "#B8B8C0" }, grid: { display: false } }, y: AXES.y } } });
  }
  function drawDonut(id, labels, data) {
    if (charts[id]) charts[id].destroy();
    charts[id] = new Chart(el(id), { type: "doughnut",
      data: { labels: labels, datasets: [{ data: data, backgroundColor: ["#BC13FE", "#2E2EFF", "#7E7A92"], borderColor: "#0A0A0A" }] },
      options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { labels: { color: "#B8B8C0" } } } } });
  }

  // start
  if (token) boot(); else show("login");
})();
