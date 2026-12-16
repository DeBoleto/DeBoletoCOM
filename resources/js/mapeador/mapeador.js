/*!
 * Mapeador de eventos: editor visual de mapas de escenario (XML v2).
 *
 * El mismo archivo vive en DeBoletoCOM (resources/js/mapeador/mapeador.js) y en
 * deboletoadmin (static/assets/js/mapeador/mapeador.js). Se monta dentro de un
 * Shadow DOM para que los estilos de la página (Bootstrap / Tailwind) no lo
 * afecten:
 *
 *   var editor = Mapeador.mount(elemento, {xml, title, zones, onSave, ...});
 *
 * allowDownload: true muestra "Descargar XML" (solo lo usa deboletoadmin).
 *
 * Los asientos se guardan con su posición exacta (seat@px/py); DeBoletoCOM los
 * dibuja tal cual y deboletox usa las celdas (seat@x, row@y, num/numx).
 */
(function (root) {
"use strict";

var CSS = `
:host{--bg:#eef0f3;--panel:#fff;--line:#e2e5ea;--line2:#eef0f3;--ink:#1b2130;--muted:#6b7381;--soft:#f6f7f9;--accent:#2563eb;--accent-soft:#e8efff;--brand:#16a34a;--danger:#dc2626;--warn:#b45309;--warn-soft:#fff6e5;--err-soft:#fdecec}
*{box-sizing:border-box}
:host{display:block;position:relative;height:100%;min-height:560px}
[hidden]{display:none!important}
.app{background:var(--bg);color:var(--ink);font:13px/1.45 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;text-align:left;letter-spacing:normal}
button,input,select{font:inherit;color:inherit}
.app{display:grid;grid-template-columns:256px 56px minmax(0,1fr) 296px;grid-template-rows:54px minmax(0,1fr) 38px;height:100%;border:1px solid var(--line);border-radius:10px;overflow:hidden}
header{grid-column:1/-1;overflow-x:auto;display:flex;align-items:center;gap:6px;padding:0 14px;background:var(--panel);border-bottom:1px solid var(--line)}
.brand{display:flex;align-items:center;gap:8px;font-weight:700;font-size:14px;white-space:nowrap}
.brand i{width:26px;height:26px;border-radius:8px;background:linear-gradient(135deg,#4ecba0,#16a34a);display:grid;place-items:center;color:#fff;font-style:normal;font-size:13px}
.mapname{border:1px solid transparent;border-radius:7px;padding:5px 8px;width:230px;font-weight:600;background:transparent}
.mapname:hover,.mapname:focus{border-color:var(--line);background:#fff;outline:none}
.sp{flex:1}
.btn{border:1px solid var(--line);background:#fff;border-radius:8px;padding:6px 11px;cursor:pointer;display:inline-flex;align-items:center;gap:6px;white-space:nowrap}
.btn:hover{background:var(--soft)}
.btn:disabled{opacity:.4;cursor:default}
.btn.primary{background:var(--brand);border-color:var(--brand);color:#fff;font-weight:600}
.btn.primary:hover{background:#15803d}
.btn.on{background:var(--accent-soft);border-color:#bcd0ff;color:var(--accent)}
.btn.sm{padding:3px 8px;font-size:12px;border-radius:7px}
.btn.danger{color:var(--danger)}
.btn.ghost{border-color:transparent;background:transparent}
.btn.ghost:hover{background:var(--soft)}
.zoomv{min-width:46px;text-align:center;color:var(--muted);font-variant-numeric:tabular-nums}
.sep{width:1px;height:24px;background:var(--line)}
aside{background:var(--panel);overflow:auto;border-right:1px solid var(--line)}
aside.right{border-right:0;border-left:1px solid var(--line)}
.blk{padding:14px 14px 12px;border-bottom:1px solid var(--line2)}
.blk h4{margin:0 0 10px;font-size:11px;letter-spacing:.06em;text-transform:uppercase;color:var(--muted);display:flex;align-items:center;justify-content:space-between}
.zone{display:grid;grid-template-columns:22px minmax(0,1fr) auto auto;gap:6px;align-items:center;padding:5px 6px;border-radius:8px;margin:0 -6px}
.zone:hover{background:var(--soft)}
.swatch{width:20px;height:20px;border-radius:6px;border:0;padding:0;cursor:pointer;position:relative;overflow:hidden}
.swatch input{position:absolute;inset:-6px;width:40px;height:40px;opacity:0;cursor:pointer}
.zone input.t{border:1px solid transparent;border-radius:6px;padding:3px 5px;width:100%;background:transparent;min-width:0}
.zone input.t:hover,.zone input.t:focus{border-color:var(--line);background:#fff;outline:none}
.zone input.p{text-align:right;width:64px}
.zone .zn{padding:3px 5px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-weight:600}
.zone .meta{grid-column:2/-1;display:flex;justify-content:space-between;align-items:center;color:var(--muted);font-size:11.5px;margin-top:-3px;padding:0 5px}
.x{border:0;background:none;color:#a0a6b0;cursor:pointer;font-size:15px;line-height:1;padding:0}
.x:hover{color:var(--danger)}
.assign{font-size:11px;padding:1px 7px;border-radius:6px;border:1px solid #bcd0ff;color:var(--accent);background:var(--accent-soft);cursor:pointer}
.list-item{display:flex;align-items:center;gap:8px;padding:6px 8px;margin:0 -8px;border-radius:8px;cursor:pointer}
.list-item:hover{background:var(--soft)}
.list-item.on{background:var(--accent-soft)}
.dot{width:10px;height:10px;border-radius:50%;flex:none;background:#d1d5db}
.list-item .n{flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.list-item small{color:var(--muted)}
.issue{display:flex;gap:8px;padding:7px 9px;border-radius:8px;margin-bottom:6px;font-size:12.5px;cursor:pointer}
.issue.warn{background:var(--warn-soft);color:#7c4a03}
.issue.err{background:var(--err-soft);color:#8f1d1d}
.issue.ok{background:#ecfbf2;color:#14532d;cursor:default}
.stats{display:grid;grid-template-columns:1fr 1fr;gap:8px}
.stat{background:var(--soft);border-radius:10px;padding:9px 10px}
.stat b{display:block;font-size:18px;font-variant-numeric:tabular-nums}
.stat span{color:var(--muted);font-size:11.5px}
.rail{background:var(--panel);border-right:1px solid var(--line);display:flex;flex-direction:column;align-items:center;padding:10px 0;gap:4px}
.tool{width:40px;height:40px;border-radius:10px;border:0;background:transparent;cursor:pointer;display:grid;place-items:center;color:#3b4352;position:relative}
.tool:hover{background:var(--soft)}
.tool.on{background:var(--accent);color:#fff}
.tool svg{width:21px;height:21px}
.tool .tip{position:absolute;left:48px;top:50%;transform:translateY(-50%);background:#111827;color:#fff;font-size:12px;padding:5px 9px;border-radius:7px;white-space:nowrap;pointer-events:none;opacity:0;transition:opacity .12s;z-index:20}
.tool .tip kbd{background:#374151;border-radius:4px;padding:0 5px;margin-left:6px;font:11px ui-monospace,monospace}
.tool:hover .tip{opacity:1}
.rail hr{width:26px;border:0;border-top:1px solid var(--line);margin:6px 0}
#left{grid-column:1;grid-row:2}.rail{grid-column:2;grid-row:2}.stage{grid-column:3;grid-row:2}#right{grid-column:4;grid-row:2}
.stage{position:relative;overflow:hidden;background:#e9ecf0}
#cv{width:100%;height:100%;display:block;touch-action:none;user-select:none}
#cv.t-select{cursor:default}#cv.t-hand,#cv.pan{cursor:grab}#cv.t-row,#cv.t-block,#cv.t-table,#cv.t-tablerow,#cv.t-rect,#cv.t-poly,#cv.t-ring,#cv.t-object,#cv.t-calib{cursor:crosshair}#cv.t-erase{cursor:cell}
footer{grid-column:2/5;display:flex;align-items:center;gap:12px;padding:0 14px;background:var(--panel);border-top:1px solid var(--line);font-size:12.5px;color:#374151}
footer .hint b{color:var(--ink)}
footer kbd,.ins kbd,.kbd{background:var(--soft);border:1px solid var(--line);border-bottom-width:2px;border-radius:5px;padding:0 5px;font:11px ui-monospace,monospace;color:#374151}
.opts{display:flex;gap:10px;align-items:center;color:var(--muted)}
.opts input{width:54px;border:1px solid var(--line);border-radius:6px;padding:2px 6px}
.ins{padding:16px}
.kicker{font-size:11px;letter-spacing:.06em;text-transform:uppercase;color:var(--muted);font-weight:600}
.ins h3{margin:2px 0 14px;font-size:16px}
.f{margin-bottom:12px}
.f>label,.flabel{display:block;font-size:12px;font-weight:600;margin-bottom:5px;color:#374151}
.f input[type=text],.f input[type=number],.f select{width:100%;border:1px solid var(--line);border-radius:8px;padding:6px 8px;background:#fff}
.f input:focus,.f select:focus{outline:2px solid #bcd0ff;border-color:#93b4ff}
.row2{display:grid;grid-template-columns:1fr 1fr;gap:8px}
.seg{display:flex;border:1px solid var(--line);border-radius:8px;overflow:hidden}
.seg button{flex:1;border:0;background:#fff;padding:6px 4px;cursor:pointer;font-size:12px}
.seg button+button{border-left:1px solid var(--line)}
.seg button.on{background:var(--accent-soft);color:var(--accent);font-weight:600}
.f input[type=range]{width:100%}
.rangev{float:right;color:var(--muted);font-weight:400;font-variant-numeric:tabular-nums}
.check{display:flex;gap:8px;align-items:flex-start;cursor:pointer;font-size:12.5px}
.check input{margin-top:2px}
.help{color:var(--muted);font-size:12px;margin:4px 0 0}
.card{background:var(--soft);border-radius:10px;padding:10px 12px;font-size:12.5px;color:#374151;margin-bottom:12px}
.card ul{margin:6px 0 0;padding-left:18px}
.card li{margin:3px 0}
.actions{display:flex;flex-wrap:wrap;gap:6px;margin-top:6px}
.divider{border-top:1px solid var(--line2);margin:14px -16px}
.ids{font:11.5px ui-monospace,monospace;color:var(--muted);word-break:break-word}
#tipbox{position:fixed;pointer-events:none;background:#fff;border-radius:12px;box-shadow:0 10px 30px rgba(15,23,42,.18);min-width:190px;overflow:hidden;display:none;z-index:40}
#tipbox .a{padding:9px 14px;font-weight:700;text-align:center}
#tipbox .b{padding:8px 14px;color:#fff;display:flex;justify-content:space-between;gap:16px;font-weight:600}
#tipbox .c{padding:0 14px 8px;color:var(--muted);font-size:12px;text-align:center}
#toast{position:fixed;left:50%;bottom:56px;transform:translateX(-50%) translateY(20px);background:#111827;color:#fff;padding:10px 14px;border-radius:10px;display:flex;gap:12px;align-items:center;opacity:0;pointer-events:none;transition:.18s;z-index:50;max-width:560px}
#toast.show{opacity:1;transform:translateX(-50%);pointer-events:auto}
#toast button{background:none;border:0;color:#93c5fd;font-weight:700;cursor:pointer}
#empty{position:absolute;inset:0;display:grid;place-items:center;pointer-events:none}
#empty .box{pointer-events:auto;background:#fff;border-radius:16px;box-shadow:0 20px 50px rgba(15,23,42,.14);padding:26px 28px;width:min(560px,92%)}
#empty h2{margin:0 0 4px;font-size:20px}
#empty p.lead{margin:0 0 18px;color:var(--muted)}
.step{display:grid;grid-template-columns:30px 1fr;gap:12px;padding:12px 0;border-top:1px solid var(--line2)}
.step .n{width:30px;height:30px;border-radius:50%;background:var(--accent-soft);color:var(--accent);display:grid;place-items:center;font-weight:700}
.step b{display:block;margin-bottom:2px}
.step span{color:var(--muted)}
.step .actions{margin-top:8px}
.modal{position:fixed;inset:0;background:rgba(15,23,42,.45);display:none;place-items:center;z-index:60}
.modal.show{display:grid}
.modal .box{background:#fff;border-radius:14px;width:min(860px,94vw);max-height:88vh;display:flex;flex-direction:column;overflow:hidden}
.modal .hd{padding:14px 18px;border-bottom:1px solid var(--line);display:flex;align-items:center;gap:10px}
.modal .hd h3{margin:0;font-size:15px;flex:1}
.modal .bd{padding:14px 18px;display:flex;flex-direction:column;gap:10px;overflow:auto}
.modal .bd p{margin:0;color:var(--muted)}
.modal .bd textarea{min-height:240px;border:1px solid var(--line);border-radius:8px}
.drop{border:2px dashed #c7cdd6;border-radius:12px;padding:18px;text-align:center;color:var(--muted)}
.drop.on{border-color:var(--accent);background:var(--accent-soft);color:var(--accent)}
.err{color:var(--danger);font-weight:600}
.stage.dragging:after{content:"Suelta el XML del mapa para abrirlo";position:absolute;inset:12px;border:3px dashed var(--accent);border-radius:16px;background:rgba(37,99,235,.06);display:grid;place-items:center;font-size:18px;font-weight:700;color:var(--accent);pointer-events:none}
.modal textarea{flex:1;min-height:420px;border:0;padding:14px 18px;font:12px/1.5 ui-monospace,monospace;resize:none;outline:none;background:#fbfbfc}
:host(:fullscreen),:host(.mp-full){background:var(--bg);padding:0}
:host(.mp-full){position:fixed!important;inset:0!important;z-index:2147483000;width:auto!important;height:auto!important;min-height:0}
:host(:fullscreen) .app,:host(.mp-full) .app{border-radius:0;border:0}
.app{position:relative}
.app.nl:not(.preview){grid-template-columns:0 56px minmax(0,1fr) 296px}
.app.nr:not(.preview){grid-template-columns:256px 56px minmax(0,1fr) 0}
.app.nl.nr:not(.preview){grid-template-columns:0 56px minmax(0,1fr) 0}
/* Siguen en su celda de la cuadrícula (fila del medio): top/bottom 0 es esa fila. */
.app.nl:not(.preview) #left,.app.nr:not(.preview) #right{position:absolute;top:0;bottom:0;z-index:30;visibility:hidden;transition:transform .18s ease,visibility 0s linear .18s;box-shadow:0 12px 32px rgba(15,23,42,.18)}
.app.nl:not(.preview) #left{left:0;width:256px;transform:translateX(-100%)}
.app.nr:not(.preview) #right{right:0;width:296px;transform:translateX(100%)}
.app.nl.peekl:not(.preview) #left,.app.nr.peekr:not(.preview) #right{transform:none;visibility:visible;transition:transform .18s ease}
.edge{position:absolute;top:54px;bottom:38px;width:10px;z-index:29;display:none}
.edge.l{left:0}.edge.r{right:0}
.app.nl:not(.preview) .edge.l,.app.nr:not(.preview) .edge.r{display:block}
.app.preview aside,.app.preview .rail{display:none}
.app.preview{grid-template-columns:0 0 1fr 0}
.app.preview footer{grid-column:1/-1}
.pvbar{position:absolute;top:12px;left:50%;transform:translateX(-50%);background:#111827;color:#fff;border-radius:999px;padding:7px 8px 7px 16px;display:none;gap:10px;align-items:center;font-size:12.5px;z-index:5}
.app.preview .pvbar{display:flex}
.pvbar button{background:#fff;color:#111;border:0;border-radius:999px;padding:4px 12px;font-weight:600;cursor:pointer}
/* lienzo */
.paper{fill:#fff}
.sec{fill:#f6f7f9;fill-opacity:.55;stroke:#cdd1d8;stroke-width:1.2;cursor:move}
.pv .sec{fill-opacity:1}
.sec.on{stroke:var(--accent);stroke-width:2;fill:#f3f6ff}
.sec.ghost{fill:rgba(255,255,255,.01);stroke-dasharray:6 4}
.sec.seats{cursor:default}
.sec.general{fill-opacity:.35}
.pv .sec{cursor:default}
.secname{fill:#6b7280;font-weight:700;pointer-events:none}
.secname.on{fill:var(--accent)}
.gen{fill:#374151;font-weight:700;text-anchor:middle;dominant-baseline:central;pointer-events:none}
.seat{stroke:rgba(0,0,0,.14);stroke-width:1;cursor:pointer}
.seat.nozone{fill:#d6dae0;stroke:#9aa1ab;stroke-dasharray:2 2}
.seat.sel{stroke:#0f172a;stroke-width:2}
.seat.courtesy{opacity:.45;stroke:#7c3aed;stroke-width:1.5;stroke-dasharray:3 2}
.seat.hot{stroke:#0f172a;stroke-width:2.5}
.off{fill:rgba(255,255,255,.6);stroke:#aab0b9;stroke-dasharray:2 2;cursor:pointer}
.sicon-bg{fill:#fff;stroke:rgba(15,23,42,.35);stroke-width:.6;pointer-events:none}.sicon{fill:#0f172a;pointer-events:none}
.num{font-size:7.5px;fill:#fff;text-anchor:middle;font-weight:700;pointer-events:none;dominant-baseline:central}
.num.dark{fill:#4b5563}
.rlabel{font-size:11px;fill:#8b919b;font-weight:700;text-anchor:middle;dominant-baseline:central;pointer-events:none}
.rowline{stroke:var(--accent);stroke-width:1.2;fill:none;opacity:.55;pointer-events:none}
.vtx{fill:#fff;stroke:var(--accent);stroke-width:2;cursor:move}
.vtx:hover{fill:var(--accent)}
.mid{fill:#fff;stroke:var(--accent);stroke-width:1.2;opacity:.85;cursor:copy}
.mid:hover{fill:var(--accent);opacity:1}
.curveh{fill:#f59e0b;stroke:#fff;stroke-width:1.5;cursor:grab}
.thickh{fill:#fff;stroke:#16a34a;stroke-width:2;cursor:move}
.tbl{fill:#eef0f3;stroke:#9aa1ab;stroke-width:1.3;cursor:move}
.tbl.sel{stroke:#0f172a;stroke-width:2}
.tblt{fill:#4b5563;font-weight:800;text-anchor:middle;dominant-baseline:central;pointer-events:none}
.dtbl{fill:rgba(37,99,235,.08);stroke:#3b82f6;stroke-width:1.2;stroke-dasharray:4 3}
.thickh:hover{fill:#16a34a}
.curveh:hover{fill:#d97706}
.dseat{fill:#fff;stroke:#3b82f6;stroke-width:2}
.dseat.first{fill:#1d4ed8;stroke:#1d4ed8}
.dline{stroke:#3b82f6;stroke-width:1;stroke-dasharray:3 3;fill:none}
.badge rect{fill:#0b0f19}
.badge text{fill:#fff;font-weight:700;text-anchor:middle;dominant-baseline:central}
.gl-h{stroke:#a3e635;stroke-width:1.5}
.gl-d{stroke:#f472b6;stroke-width:1.5}
.gl-a{stroke:#93c5fd;stroke-width:1.2}
.marq{fill:rgba(37,99,235,.07);stroke:#2563eb;stroke-dasharray:4 3}
.drect{fill:rgba(37,99,235,.06);stroke:#2563eb;stroke-width:1.5;stroke-dasharray:5 4}
.obj{cursor:move}
.objtxt{fill:transparent;stroke:#94a3b8;stroke-width:1;stroke-dasharray:4 3}
.objtxt.pv{stroke:none}
.obj.on{stroke:var(--accent);stroke-width:2}
.objt{fill:#fff;font-weight:800;letter-spacing:.06em;text-anchor:middle;dominant-baseline:central;pointer-events:none}
.gsel{fill:none;stroke:var(--accent);stroke-width:2;stroke-dasharray:6 4;pointer-events:none}
.gsize{fill:var(--accent);stroke:#fff;stroke-width:2;cursor:nwse-resize}
.endh{fill:#fff;stroke:#16a34a;stroke-width:2}
[data-h="end"]:hover .endh{fill:#16a34a}
.endt{fill:#16a34a;font-weight:800;text-anchor:middle;dominant-baseline:central;pointer-events:none}
[data-h="end"]:hover .endt{fill:#fff}
.calib{stroke:#e11d48;stroke-width:2}
.calibp{fill:#e11d48}
#world *{vector-effect:non-scaling-stroke}

.title{display:flex;flex-direction:column;min-width:150px;flex:0 1 auto;line-height:1.25}
.title b{font-size:14px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:260px}
.title span{color:var(--muted);font-size:12px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:260px}
a.btn{text-decoration:none;color:inherit}
.msg{padding:14px 18px;overflow:auto}
.msg ul{margin:0;padding-left:18px}
.msg li{margin:4px 0}
.mfoot{display:flex;justify-content:flex-end;gap:8px;padding:12px 18px;border-top:1px solid var(--line)}
.blocked{pointer-events:auto;background:#fff;border-radius:16px;box-shadow:0 20px 50px rgba(15,23,42,.14);padding:24px 26px;width:min(520px,92%)}
.blocked h2{margin:0 0 6px;font-size:18px}
.blocked p{margin:0 0 14px;color:var(--muted)}
`;

var HTML = `<div class="app">
  <header>
    <div class="brand" title="Mapeador"><i>◉</i></div>
    <div class="title"><b id="ttl"></b><span id="subttl"></span></div>
    <div class="sep"></div>
    <button class="btn ghost" id="undo" title="Deshacer (Ctrl+Z)">↶</button>
    <button class="btn ghost" id="redo" title="Rehacer (Ctrl+Shift+Z)">↷</button>
    <div class="sp"></div>
    <button class="btn ghost" id="zout" title="Alejar (-)">−</button>
    <span class="zoomv" id="zoomv">100%</span>
    <button class="btn ghost" id="zin" title="Acercar (+)">+</button>
    <button class="btn ghost" id="zfit" title="Ver todo (0)">⤢</button>
    <div class="sep"></div>
    <button class="btn on" id="pinl" title="Panel izquierdo fijo. Clic para ocultarlo: se muestra al acercar el mouse al borde izquierdo" aria-label="Fijar u ocultar el panel izquierdo">◧</button>
    <button class="btn on" id="pinr" title="Panel derecho fijo. Clic para ocultarlo: se muestra al acercar el mouse al borde derecho" aria-label="Fijar u ocultar el panel derecho">◨</button>
    <button class="btn" id="full" title="Pantalla completa" aria-label="Pantalla completa">⛶</button>
    <div class="sep"></div>
    <button class="btn" id="nums">Números</button>
    <button class="btn" id="open" title="Abrir el XML de un mapa">Abrir XML</button>
        <button class="btn" id="xml">Ver XML</button>
    <button class="btn" id="xmldl" hidden title="Descargar el XML del mapa" aria-label="Descargar el XML del mapa">⬇ XML</button>
    <button class="btn" id="pv" title="Así lo verá quien compra">👁 Vista previa</button>
    <button class="btn" id="web" hidden>Ver en DeBoleto</button>
    <div class="sep"></div>
    <button class="btn" id="savecopy" hidden>Guardar copia</button>
    <button class="btn primary" id="save">Guardar</button>
    <a class="btn ghost" id="exit" hidden>Salir</a>
  </header>

  <aside id="left"></aside>

  <nav class="rail" id="rail"></nav>

  <main class="stage" id="stage">
    <svg id="cv">
      <defs>
        <pattern id="dots" width="22" height="22" patternUnits="userSpaceOnUse"><circle cx="1" cy="1" r="1" fill="#e3e6ea"/></pattern>
      </defs>
      <g id="world"></g>
    </svg>
    <div class="pvbar">Así lo verá quien compra boletos <button id="pvexit">Salir de la vista previa</button></div>
    <div id="empty"></div>
  </main>

  <aside class="right" id="right"></aside>
  <div class="edge l" id="edgel"></div>
  <div class="edge r" id="edger"></div>

  <footer><div class="hint" id="hint"></div><div class="sp"></div><div class="opts" id="opts"></div></footer>
</div>

<div id="tipbox"></div>
<div id="toast"><span id="toastmsg"></span><button id="toastbtn"></button></div>
<div class="modal" id="modal"><div class="box"><div class="hd"><h3>XML del mapa (formato v2 del admin)</h3><button class="btn sm" id="xmlcopy">Copiar</button><button class="btn sm" id="xmldl2" hidden>Descargar</button><button class="btn sm" id="xmlclose">Cerrar</button></div><textarea id="xmlta" readonly></textarea></div></div>
<div class="modal" id="openmodal"><div class="box"><div class="hd"><h3>Abrir un mapa existente</h3><button class="btn sm" id="openclose">Cerrar</button></div><div class="bd">
<p>Sube el XML de un formato de escenario (el que guarda el editor anterior o el campo <code>escenario_xml</code>). Los asientos se colocan con la misma cuenta que usa DeBoletoCOM en el mapa completo.</p>
<div class="drop" id="drop">Arrastra aquí el archivo .xml o <button class="btn sm" id="openpick">Elegir archivo</button></div>
<label class="flabel" for="openta">O pega el XML</label>
<textarea id="openta" spellcheck="false" placeholder="&lt;stage&gt; … &lt;/stage&gt;"></textarea>
<div id="openerr" class="err"></div>
<div class="actions"><button class="btn primary" id="opengo">Abrir</button></div>
</div></div></div>
<div class="modal" id="msgmodal"><div class="box" style="width:min(560px,94vw)"><div class="hd"><h3 id="msgtitle"></h3></div><div class="msg" id="msgbody"></div><div class="mfoot" id="msgfoot"></div></div></div>
<input type="file" id="file" accept="image/*" hidden>
<input type="file" id="xmlfile" accept=".xml,text/xml,application/xml" hidden>

`;

// Íconos de los asientos por fila o sección (icon="…" en <section> y <row>). Mismos trazos que
// DeBoletoCOM (resources/js/components/seat-map/seatIcons.js y StageMapParser::SEAT_ICONS).
var SEAT_ICONS = [
    ["accesible", "Accesible (silla de ruedas)", "M12 2a2 2 0 1 1 0 4 2 2 0 0 1 0-4zM19 13v-2c-1.54.02-3.09-.75-4.07-1.83l-1.29-1.43c-.17-.19-.38-.34-.61-.45-.01 0-.01-.01-.02-.01H13c-.35-.2-.75-.3-1.19-.26C10.76 7.11 10 8.04 10 9.09V15c0 1.1.9 2 2 2h5v5h2v-5.5c0-1.1-.9-2-2-2h-3v-3.45c1.29 1.07 3.25 1.94 5 1.95zm-6.17 5c-.41 1.16-1.52 2-2.83 2-1.66 0-3-1.34-3-3 0-1.31.84-2.41 2-2.83V12.1c-2.28.46-4 2.48-4 4.9 0 2.76 2.24 5 5 5 2.42 0 4.44-1.72 4.9-4h-2.07z"],
    ["acompanante", "Acompañante", "M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"],
    ["estrella", "VIP (estrella)", "M12 17.27 18.18 21l-1.64-7.03L22 9.24l-7.19-.61L12 2 9.19 8.63 2 9.24l5.46 4.73L5.82 21z"],
    ["corona", "Premium (corona)", "M2 19h20v2H2zM2 6l5.5 5L12 3l4.5 8L22 6l-2 11H4z"],
    ["corazon", "Especial (corazón)", "M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54z"],
    ["vista_limitada", "Visibilidad limitada", "M12 7c2.76 0 5 2.24 5 5 0 .65-.13 1.26-.36 1.83l2.92 2.92c1.51-1.26 2.7-2.89 3.43-4.75-1.73-4.39-6-7.5-11-7.5-1.4 0-2.74.25-3.98.7l2.16 2.16C10.74 7.13 11.35 7 12 7zM2 4.27l2.28 2.28.46.46C3.08 8.3 1.78 10.02 1 12c1.73 4.39 6 7.5 11 7.5 1.55 0 3.03-.3 4.38-.84l.42.42L19.73 22 21 20.73 3.27 3zM7.53 9.8l1.55 1.55c-.05.21-.08.43-.08.65 0 1.66 1.34 3 3 3 .22 0 .44-.03.65-.08l1.55 1.55c-.67.33-1.41.53-2.2.53-2.76 0-5-2.24-5-5 0-.79.2-1.53.53-2.2zm4.31-.78 3.15 3.15.02-.16c0-1.66-1.34-3-3-3z"],
    ["aviso", "Aviso (i)", "M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-6h2zm0-8h-2V7h2z"]
];

var DEFAULT_KINDS = [
    ["barra", "Barra", "#8d5a2b"], ["banos", "Baños", "#1c7ed6"], ["entrada", "Entrada", "#2f9e44"], ["salida", "Salida", "#e8590c"],
    ["pantalla", "Pantalla", "#343a40"], ["cabina", "Audio", "#495057"], ["texto", "Texto", "#1f2433"], ["otro", "Otro", "#7048e8"]
];

function mount(host, options) {
    var opts = Object.assign({
        xml: "", title: "", subtitle: "", zones: null, showPrices: false, soldTickets: 0, objectKinds: null,
        onSave: null, onPreview: null, previewLabel: "", allowCopy: false, copyLabel: "", copyConfirm: "",
        exitUrl: "", legacyUrl: "", venueImage: "", uploadGuide: null, allowDownload: false
    }, options || {});
    var R = host.shadowRoot || host.attachShadow({mode: "open"});
    R.innerHTML = "<style>" + CSS + "</style>" + HTML;
    var $ = function (s) { return R.querySelector(s); };
    var listeners = [];
    var on = function (target, ev, fn, o) { target.addEventListener(ev, fn, o); listeners.push([target, ev, fn, o]); };
    var evTarget = function (e) { var p = e.composedPath ? e.composedPath() : null; return p && p.length ? p[0] : e.target; };
    var zonesFixed = Array.isArray(opts.zones);
    var KINDS = [["escenario", "Escenario", "#111827"]].concat((opts.objectKinds || DEFAULT_KINDS).filter(function (k) { return k[0] !== "escenario"; }));
    var loadError = "", saving = false, savedJson = null;

    var SEAT_R = 8;
    function seatR(r) { return Math.min(SEAT_R, (r.pitch || 22) * 0.4); }
    function iconOf(k) { return SEAT_ICONS.filter(function (x) { return x[0] === k; })[0] || null; }
    // Ícono que llevan los asientos de la fila: el suyo, "none" para ninguno o, si no tiene, el de su sección.
    function rowIcon(r) { if (r.icon === "none") return null; var k = r.icon || (section(r.sectionId) || {}).icon; return iconOf(k) ? k : null; }
    function iconSelect(v, inherit) {
        var h = '<select data-f="icon">' + (inherit != null ? '<option value=""' + (!v ? " selected" : "") + '>' + esc(inherit) + '</option><option value="none"' + (v === "none" ? " selected" : "") + '>Sin ícono</option>' : '<option value=""' + (!v ? " selected" : "") + '>Sin ícono</option>');
        SEAT_ICONS.forEach(function (x) { h += '<option value="' + x[0] + '"' + (v === x[0] ? " selected" : "") + '>' + esc(x[1]) + '</option>'; });
        return h + '</select>';
    }
    var PAL = ["#5b4fe0", "#ec3fb5", "#2f6fb5", "#5b9bd5", "#e11d48", "#65a30d", "#d97706", "#0d9488", "#7c3aed", "#0891b2"];
    var uid = function (p) { return p + Math.random().toString(36).slice(2, 8); };
    var clone = function (o) { return JSON.parse(JSON.stringify(o)); };
    var esc = function (s) { return String(s == null ? "" : s).replace(/&/g, "&amp;").replace(/"/g, "&quot;").replace(/</g, "&lt;"); };
    var dist = function (a, b) { return Math.hypot(a.x - b.x, a.y - b.y); };

    var doc, baseline, past = [], future = [];
    var guideSrc = null;
    var sel = {kind: null, ids: []};
    var tool = "select", draft = null, gest = null, guidesUI = [];
    var showNums = true, preview = false, spaceDown = false;
    var opt = {pitch: 22, gap: 30, chairs: 4, tshape: "round", tsale: "seat", fillCount: 10};
    var view = {k: 0.6, tx: 30, ty: 20};
    var lastDown = {t: 0, x: 0, y: 0};
    var hot = null;

    function emptyDoc() {
        var zones = zonesFixed ? opts.zones.map(function (z, i) { return {id: String(z.id), name: String(z.name), color: z.color || PAL[i % PAL.length], price: z.price || 0, capacity: z.capacity != null ? z.capacity : null}; })
            : [{id: "1", name: "General", color: PAL[0], price: 0}];
        return {name: opts.title || "Nuevo mapa", width: 1500, height: 1450, zones: zones, sections: [], rows: [], objects: [], guide: null};
    }

    /* ---------- historial ---------- */
    function commit() {
        var s = JSON.stringify(doc);
        if (s !== baseline) { past.push(baseline); if (past.length > 200) past.shift(); baseline = s; future = []; }
        render();
    }
    function undo() { if (!past.length) return; future.push(baseline); baseline = past.pop(); doc = JSON.parse(baseline); fixSel(); render(); }
    function redo() { if (!future.length) return; past.push(baseline); baseline = future.pop(); doc = JSON.parse(baseline); fixSel(); render(); }
    function fixSel() {
        var pool = sel.kind === "rows" ? doc.rows : sel.kind === "section" ? doc.sections : sel.kind === "object" ? doc.objects : null;
        if (pool) sel.ids = sel.ids.filter(function (id) { return pool.some(function (o) { return o.id === id; }); });
        if (sel.kind === "guide" && !doc.guide) sel = {kind: null, ids: []};
        if (pool && !sel.ids.length) sel = {kind: null, ids: []};
    }

    /* ---------- consultas ---------- */
    function zone(id) { return doc.zones.find(function (z) { return z.id === id; }) || null; }
    function section(id) { return doc.sections.find(function (s) { return s.id === id; }) || null; }
    function row(id) { return doc.rows.find(function (r) { return r.id === id; }) || null; }
    function obj(id) { return doc.objects.find(function (o) { return o.id === id; }) || null; }
    function effZone(r) { if (r.zoneId) return r.zoneId; var s = section(r.sectionId); return s ? s.zoneId : null; }
    // Con boletos vendidos no se cambia la numeración de lo que ya estaba en el mapa guardado; lo que se dibuja
    // ahora (filas o mesas nuevas) todavía no tiene boletos y sí se puede nombrar.
    function numberingLocked(rows) { return opts.soldTickets > 0 && rows.some(function (r) { return r.fromXml; }); }
    function selRows() { return sel.kind === "rows" ? sel.ids.map(row).filter(Boolean) : []; }

    /* ---------- geometría ---------- */
    function norm(a) { while (a > Math.PI) a -= 2 * Math.PI; while (a <= -Math.PI) a += 2 * Math.PI; return a; }
    function pathLen(p) { var L = 0; for (var i = 1; i < p.length; i++) L += dist(p[i - 1], p[i]); return L; }
    function pointsAlong(p, n) {
        var L = pathLen(p);
        if (n <= 1 || L === 0) return [{x: p[0].x, y: p[0].y}];
        var out = [], seg = 0, acc = 0;
        for (var i = 0; i < n; i++) {
            var s = L * i / (n - 1);
            while (seg < p.length - 2 && acc + dist(p[seg], p[seg + 1]) < s - 1e-6) { acc += dist(p[seg], p[seg + 1]); seg++; }
            var a = p[seg], b = p[seg + 1], d = dist(a, b) || 1, t = Math.min(1, Math.max(0, (s - acc) / d));
            out.push({x: a.x + (b.x - a.x) * t, y: a.y + (b.y - a.y) * t});
        }
        return out;
    }
    function arcGeom(a, b, h) {
        var c = dist(a, b);
        if (Math.abs(h) < 0.5 || c < 1) return null;
        var mx = (a.x + b.x) / 2, my = (a.y + b.y) / 2, ux = (b.x - a.x) / c, uy = (b.y - a.y) / c, nx = -uy, ny = ux;
        var R = (c * c / 4 + h * h) / (2 * Math.abs(h)), s = Math.sign(h);
        var cx = mx + nx * (h - s * R), cy = my + ny * (h - s * R);
        var a0 = Math.atan2(a.y - cy, a.x - cx), a1 = Math.atan2(b.y - cy, b.x - cx), ap = Math.atan2(my + ny * h - cy, mx + nx * h - cx);
        var sw = norm(a1 - a0), t = norm(ap - a0);
        if (!(sw > 0 ? (t > 0 && t < sw) : (t < 0 && t > sw))) sw = sw > 0 ? sw - 2 * Math.PI : sw + 2 * Math.PI;
        return {cx: cx, cy: cy, R: R, a0: a0, sw: sw, len: R * Math.abs(sw)};
    }
    function rowPoints(r) {
        if (r.exact) return r.path.map(function (q) { return {x: q.x, y: q.y}; });
        var p = r.path;
        if (p.length === 2 && r.curve) {
            var g = arcGeom(p[0], p[1], r.curve);
            if (g) {
                var n = Math.max(1, Math.round(g.len / r.pitch)) + 1, out = [];
                for (var i = 0; i < n; i++) { var t = g.a0 + g.sw * i / (n - 1); out.push({x: g.cx + g.R * Math.cos(t), y: g.cy + g.R * Math.sin(t)}); }
                return out;
            }
        }
        var L = pathLen(p);
        return pointsAlong(p, L < r.pitch / 2 ? 1 : Math.round(L / r.pitch) + 1);
    }
    var seatCache = new Map();
    function rowSeats(r) {
        var key = JSON.stringify([r.path, r.curve, r.pitch, r.removed, r.start, r.step, r.dir, r.gapsCount, r.exact, r.label, r.imported]);
        var c = seatCache.get(r.id);
        if (c && c.key === key) return c.seats;
        var pts = rowPoints(r), removed = new Set(r.removed || []), order = pts.map(function (_, i) { return i; });
        var f = pts[0], l = pts[pts.length - 1];
        var natural = !r.table && ((l.x - f.x) < -1 || (Math.abs(l.x - f.x) <= 1 && l.y < f.y));
        if (natural) order.reverse();
        if (r.dir === "rtl") order.reverse();
        var k = 0, nums = {};
        order.forEach(function (i) {
            if (removed.has(i)) { if (r.gapsCount) k++; return; }
            nums[i] = r.start + k * r.step; k++;
        });
        var seats = pts.map(function (p, i) {
            if (!r.imported) return {x: p.x, y: p.y, i: i, off: removed.has(i), num: nums[i], id: r.label + (r.table ? "-" : "") + nums[i]};
            var id = r.imported[i] || r.label + "?" + (i + 1), pre = r.label + (r.table ? "-" : "");
            return {x: p.x, y: p.y, i: i, off: removed.has(i), num: id.indexOf(pre) === 0 && id.length > pre.length ? id.slice(pre.length) : id, id: id};
        });
        seatCache.set(r.id, {key: key, seats: seats});
        return seats;
    }
    function liveSeats(r) { return rowSeats(r).filter(function (s) { return !s.off; }); }
    function center(pts) { var x = 0, y = 0; pts.forEach(function (p) { x += p.x; y += p.y; }); return {x: x / pts.length, y: y / pts.length}; }
    function inPoly(p, poly) {
        var inside = false;
        for (var i = 0, j = poly.length - 1; i < poly.length; j = i++) {
            var a = poly[i], b = poly[j];
            if ((a.y > p.y) !== (b.y > p.y) && p.x < (b.x - a.x) * (p.y - a.y) / (b.y - a.y) + a.x) inside = !inside;
        }
        return inside;
    }
    function sectionAt(p) { for (var i = doc.sections.length - 1; i >= 0; i--) { var s = doc.sections[i]; if (!s.general && inPoly(p, s.points)) return s; } return null; }
    function polyPath(pts, rad) {
        if (!rad) return "M" + pts.map(function (p) { return p.x.toFixed(1) + " " + p.y.toFixed(1); }).join("L") + "Z";
        var d = "", n = pts.length;
        for (var i = 0; i < n; i++) {
            var pr = pts[(i - 1 + n) % n], c = pts[i], nx = pts[(i + 1) % n];
            var r = Math.min(rad, dist(pr, c) / 2, dist(c, nx) / 2);
            var t1 = r / (dist(pr, c) || 1), t2 = r / (dist(c, nx) || 1);
            var p1 = {x: c.x + (pr.x - c.x) * t1, y: c.y + (pr.y - c.y) * t1}, p2 = {x: c.x + (nx.x - c.x) * t2, y: c.y + (nx.y - c.y) * t2};
            d += (i ? "L" : "M") + p1.x.toFixed(1) + " " + p1.y.toFixed(1) + "Q" + c.x.toFixed(1) + " " + c.y.toFixed(1) + " " + p2.x.toFixed(1) + " " + p2.y.toFixed(1);
        }
        return d + "Z";
    }
    function bbox(pts) {
        var b = {x1: Infinity, y1: Infinity, x2: -Infinity, y2: -Infinity};
        pts.forEach(function (p) { b.x1 = Math.min(b.x1, p.x); b.y1 = Math.min(b.y1, p.y); b.x2 = Math.max(b.x2, p.x); b.y2 = Math.max(b.y2, p.y); });
        return b;
    }
    function rot(p, c, a) { var s = Math.sin(a), k = Math.cos(a), dx = p.x - c.x, dy = p.y - c.y; return {x: c.x + dx * k - dy * s, y: c.y + dx * s + dy * k}; }
    function rowDir(r) { var a = r.path[0], b = r.path[1]; var L = dist(a, b) || 1; return {ux: (b.x - a.x) / L, uy: (b.y - a.y) / L}; }

    /* ---------- área que sigue a los asientos ---------- */
    /* Contorno de una sección con "El área sigue a los asientos": la primera y la última fila se siguen asiento por
       asiento y los lados unen los extremos de cada fila, todo a un espacio de asiento de distancia. Si las filas no
       forman una franja (una se cruza con otra), se usa la envolvente de todos los asientos con el mismo margen. */
    function unit(dx, dy) { var L = Math.sqrt(dx * dx + dy * dy); return L > 1e-6 ? {x: dx / L, y: dy / L} : null; }
    function seatOutline(rows) {
        var lines = rows.map(function (r) {
            var pts = liveSeats(r).slice().sort(function (a, b) { return a.i - b.i; }).map(function (q) { return {x: q.x, y: q.y}; });
            return {pts: pts, pad: r.pitch || SEAT_R * 2.5};
        }).filter(function (l) { return l.pts.length; });
        if (!lines.length) return null;
        var ref = null;
        lines.some(function (l) { var a = l.pts[0], b = l.pts[l.pts.length - 1]; ref = unit(b.x - a.x, b.y - a.y); return ref; });
        ref = ref || {x: 1, y: 0};
        var nrm = {x: -ref.y, y: ref.x};
        lines.forEach(function (l) {
            var a = l.pts[0], b = l.pts[l.pts.length - 1];
            if ((b.x - a.x) * ref.x + (b.y - a.y) * ref.y < 0) l.pts.reverse();
            l.depth = l.pts.reduce(function (t, q) { return t + q.x * nrm.x + q.y * nrm.y; }, 0) / l.pts.length;
        });
        lines.sort(function (a, b) { return a.depth - b.depth; });
        var ring = stripOutline(lines, ref, nrm);
        if (!ring || selfCrosses(ring)) ring = paddedHull(lines);
        return simplify(ring);
    }
    // Tangente y normal (hacia el fondo de la sección) en cada asiento de una fila.
    function frames(l, ref, nrm) {
        var p = l.pts;
        return p.map(function (q, i) {
            var a = p[Math.max(0, i - 1)], b = p[Math.min(p.length - 1, i + 1)];
            var t = unit(b.x - a.x, b.y - a.y) || ref, n = {x: -t.y, y: t.x};
            if (n.x * nrm.x + n.y * nrm.y < 0) n = {x: -n.x, y: -n.y};
            return {t: t, n: n};
        });
    }
    function shift(q, v, d) { return {x: q.x + v.x * d, y: q.y + v.y * d}; }
    function stripOutline(lines, ref, nrm) {
        var front = lines[0], back = lines[lines.length - 1];
        var ff = frames(front, ref, nrm), bf = frames(back, ref, nrm), out = [];
        var end = function (l, fr, last) { var i = last ? l.pts.length - 1 : 0; return shift(l.pts[i], fr[i].t, last ? l.pad : -l.pad); };
        // Frente (izquierda a derecha), desplazado hacia afuera.
        out.push(shift(end(front, ff, false), ff[0].n, -front.pad));
        front.pts.forEach(function (q, i) { out.push(shift(q, ff[i].n, -front.pad)); });
        out.push(shift(end(front, ff, true), ff[ff.length - 1].n, -front.pad));
        // Lado derecho: extremo final de cada fila, del frente al fondo.
        lines.forEach(function (l) { out.push(end(l, frames(l, ref, nrm), true)); });
        // Fondo (derecha a izquierda), desplazado hacia afuera.
        out.push(shift(end(back, bf, true), bf[bf.length - 1].n, back.pad));
        for (var i = back.pts.length - 1; i >= 0; i--) out.push(shift(back.pts[i], bf[i].n, back.pad));
        out.push(shift(end(back, bf, false), bf[0].n, back.pad));
        // Lado izquierdo: extremo inicial de cada fila, del fondo al frente.
        for (var j = lines.length - 1; j >= 0; j--) out.push(end(lines[j], frames(lines[j], ref, nrm), false));
        return out;
    }
    function crosses(a, b, c, d) {
        var o = function (p, q, r) { return (q.x - p.x) * (r.y - p.y) - (q.y - p.y) * (r.x - p.x); };
        var d1 = o(c, d, a), d2 = o(c, d, b), d3 = o(a, b, c), d4 = o(a, b, d);
        return ((d1 > 0 && d2 < 0) || (d1 < 0 && d2 > 0)) && ((d3 > 0 && d4 < 0) || (d3 < 0 && d4 > 0));
    }
    function selfCrosses(ring) {
        var n = ring.length;
        for (var i = 0; i < n; i++) {
            for (var j = i + 2; j < n; j++) {
                if (i === 0 && j === n - 1) continue;
                if (crosses(ring[i], ring[(i + 1) % n], ring[j], ring[(j + 1) % n])) return true;
            }
        }
        return false;
    }
    function paddedHull(lines) {
        var pts = [];
        lines.forEach(function (l) { l.pts.forEach(function (q) { for (var k = 0; k < 12; k++) { var a = k * Math.PI / 6; pts.push({x: q.x + Math.cos(a) * l.pad, y: q.y + Math.sin(a) * l.pad}); } }); });
        pts.sort(function (a, b) { return a.x - b.x || a.y - b.y; });
        var cross = function (o, a, b) { return (a.x - o.x) * (b.y - o.y) - (a.y - o.y) * (b.x - o.x); };
        var lower = [], upper = [];
        pts.forEach(function (p) { while (lower.length >= 2 && cross(lower[lower.length - 2], lower[lower.length - 1], p) <= 0) lower.pop(); lower.push(p); });
        for (var i = pts.length - 1; i >= 0; i--) { var p = pts[i]; while (upper.length >= 2 && cross(upper[upper.length - 2], upper[upper.length - 1], p) <= 0) upper.pop(); upper.push(p); }
        return lower.slice(0, -1).concat(upper.slice(0, -1));
    }
    // Quita puntos repetidos o en línea recta para no llenar el XML de vértices.
    function simplify(ring) {
        var out = ring.map(function (q) { return {x: Math.round(q.x), y: Math.round(q.y)}; });
        var changed = true;
        while (changed && out.length > 3) {
            changed = false;
            for (var i = 0; i < out.length && out.length > 3; i++) {
                var a = out[(i - 1 + out.length) % out.length], b = out[i], c = out[(i + 1) % out.length];
                var area2 = Math.abs((b.x - a.x) * (c.y - a.y) - (b.y - a.y) * (c.x - a.x));
                if ((b.x === a.x && b.y === a.y) || area2 <= (dist(a, c) || 1) * 0.75) { out.splice(i, 1); changed = true; i--; }
            }
        }
        return out;
    }
    // Contorno de la sección en el mapa de venta (null si no lo usa o no tiene asientos).
    function sectionOutline(sc) {
        if (!sc.outline || sc.general) return null;
        var ring = seatOutline(doc.rows.filter(function (r) { return r.sectionId === sc.id; }));
        return ring && ring.length >= 3 ? ring : null;
    }

    /* ---------- aros y U ---------- */
    /* Sección con forma de aro (como ORO y PLATA alrededor del escenario) o de U. No se edita punto por punto: se
       guardan sus medidas y los puntos se calculan con ringPoints().
       ring = {cx, cy: centro; rx, ry: radios exteriores; thick: grosor; gap: abertura en grados (0 = aro completo);
               rot: hacia dónde abre, en grados (90 = abajo, -90 = arriba); legs: largo de los brazos rectos de la U}.
       El aro completo es un solo polígono: el contorno exterior y el interior en sentido contrario unidos por una
       costura en la dirección "rot"; así lo pintan igual DeBoletoCOM, deboletox y el editor anterior. */
    var RAD = Math.PI / 180, RING_GAP = 16;
    function ringInner(g) { return {rx: Math.max(4, g.rx - g.thick), ry: Math.max(4, g.ry - g.thick)}; }
    function ringAt(g, a, rx, ry) { return {x: g.cx + Math.cos(a) * rx, y: g.cy + Math.sin(a) * ry}; }
    function ringPoints(g) {
        var inr = ringInner(g), rot = (g.rot || 0) * RAD, gap = Math.max(0, Math.min(330, g.gap || 0)) * RAD;
        var sweep = 2 * Math.PI - gap, a0 = rot + gap / 2, n = Math.max(4, Math.ceil(sweep / (5 * RAD)));
        var out = [], inner = [];
        for (var i = 0; i <= n; i++) { var a = a0 + sweep * i / n; out.push(ringAt(g, a, g.rx, g.ry)); inner.push(ringAt(g, a, inr.rx, inr.ry)); }
        if (gap > 0 && g.legs > 0) {
            var mv = function (p) { return {x: p.x + Math.cos(rot) * g.legs, y: p.y + Math.sin(rot) * g.legs}; };
            out.unshift(mv(out[0])); out.push(mv(out[out.length - 1]));
            inner.unshift(mv(inner[0])); inner.push(mv(inner[inner.length - 1]));
        }
        var pts = out.concat(inner.reverse()).map(function (p) { return {x: Math.round(p.x), y: Math.round(p.y)}; });
        return pts.filter(function (p, i) { var q = pts[(i - 1 + pts.length) % pts.length]; return !(p.x === q.x && p.y === q.y); });
    }
    // Trazo del aro en el lienzo: el aro cerrado se dibuja como dos contornos para que no se vea la costura.
    function secPath(sc) {
        var g = sc.ring;
        if (!g || g.gap) return polyPath(sc.points, sc.radius);
        var loop = function (rx, ry) { var pts = []; for (var i = 0; i < 72; i++) pts.push(ringAt(g, i * 5 * RAD, rx, ry)); return polyPath(pts, 0); };
        var inr = ringInner(g);
        return loop(g.rx, g.ry) + loop(inr.rx, inr.ry);
    }
    function ringFix(g) {
        g.rx = Math.max(12, Math.round(g.rx)); g.ry = Math.max(12, Math.round(g.ry));
        g.thick = Math.max(4, Math.min(Math.round(g.thick), Math.min(g.rx, g.ry) - 4));
        g.gap = Math.max(0, Math.min(330, Math.round(g.gap || 0)));
        g.rot = Math.round(norm((g.rot || 0) * RAD) / RAD);
        g.legs = Math.max(0, Math.round(g.legs || 0));
        g.cx = Math.round(g.cx); g.cy = Math.round(g.cy);
        return g;
    }
    function ringApply(sc) { ringFix(sc.ring); sc.points = ringPoints(sc.ring); sc.radius = 0; }
    function ringSize(g) { return Math.round(2 * g.rx) + " × " + Math.round(2 * g.ry) + " · grosor " + g.thick + (g.gap ? " · abre " + g.gap + "°" : ""); }
    // ¿Ese ángulo (grados) queda sobre el aro y no dentro de la abertura?
    function ringFree(g, deg) { return Math.abs(norm((deg - (g.rot || 0)) * RAD)) / RAD > (g.gap || 0) / 2 + 6; }
    function ringPick(g, list) { for (var i = 0; i < list.length; i++) if (ringFree(g, list[i])) return list[i]; return list[0]; }
    // Dónde van las manijas: ancho, alto, tamaño (todo el aro), grosor, abertura y brazos.
    function ringHandlePoints(g) {
        var inr = ringInner(g), P = function (deg, rx, ry) { return ringAt(g, deg * RAD, rx, ry); };
        var hw = ringPick(g, [0, 180]), hh = ringPick(g, [-90, 90]), hs = ringPick(g, [-45, -135, 45, 135]), ht = ringPick(g, [180, 0, 90, -90]);
        var rot = (g.rot || 0) * RAD, a0 = rot + (g.gap || 0) * RAD / 2, a1 = rot - (g.gap || 0) * RAD / 2;
        var legs = g.gap > 0 ? g.legs || 0 : 0, mid = function (a) { var o = ringAt(g, a, g.rx, g.ry), i = ringAt(g, a, inr.rx, inr.ry); return {x: (o.x + i.x) / 2 + Math.cos(rot) * legs, y: (o.y + i.y) / 2 + Math.sin(rot) * legs}; };
        return {w: P(hw, g.rx, g.ry), h: P(hh, g.rx, g.ry), s: P(hs, g.rx, g.ry), t: P(ht, inr.rx, inr.ry), tDeg: ht, gap: mid(a0), leg: g.gap > 0 ? mid(a1) : null, a1: a1};
    }
    function ringHandles(sc, k) {
        var g = sc.ring, hp = ringHandlePoints(g), r = 6.5 / k, s = "";
        var dot = function (h, p, cls, title) { return '<circle class="' + cls + '" data-h="' + h + '" data-id="' + sc.id + '" cx="' + p.x + '" cy="' + p.y + '" r="' + r + '"><title>' + title + '</title></circle>'; };
        s += '<rect class="gsize" data-h="rings" data-id="' + sc.id + '" x="' + (hp.s.x - r) + '" y="' + (hp.s.y - r) + '" width="' + 2 * r + '" height="' + 2 * r + '"><title>Arrastra para agrandar o achicar todo el aro (el grosor no cambia)</title></rect>';
        s += dot("ringw", hp.w, "vtx", "Arrastra para hacerlo más ancho o más angosto");
        s += dot("ringh", hp.h, "vtx", "Arrastra para hacerlo más alto o más bajo");
        s += dot("ringt", hp.t, "thickh", "Arrastra para cambiar el grosor");
        s += '<rect class="curveh" data-h="ringgap" data-id="' + sc.id + '" x="' + (hp.gap.x - r) + '" y="' + (hp.gap.y - r) + '" width="' + 2 * r + '" height="' + 2 * r + '" transform="rotate(45 ' + hp.gap.x + ' ' + hp.gap.y + ')"><title>Arrastra para abrir o cerrar el aro (forma de U)</title></rect>';
        if (hp.leg) s += dot("ringleg", hp.leg, "endh", "Arrastra para alargar o acortar los brazos rectos de la U");
        return s;
    }
    // Medidas de un aro al arrastrar desde su centro (círculo; con Shift, óvalo). null si es muy chico.
    function draftRing(d) {
        var dx = Math.abs(d.cur.x - d.c.x), dy = Math.abs(d.cur.y - d.c.y), rx = d.oval ? dx : dist(d.c, d.cur), ry = d.oval ? dy : rx;
        if (Math.min(rx, ry) < 20) return null;
        return ringFix({cx: d.c.x, cy: d.c.y, rx: rx, ry: ry, thick: Math.max(12, Math.min(rx, ry) * 0.22), gap: 0, rot: 90, legs: 0});
    }
    function parseRing(v) {
        var n = String(v || "").split(",").map(Number);
        if (n.length < 7 || !n.every(isFinite)) return null;
        return ringFix({cx: n[0], cy: n[1], rx: n[2], ry: n[3], thick: n[4], gap: n[5], rot: n[6], legs: n[7] || 0});
    }
    /* Dónde va el texto de un área: en aros o formas de C el centro cae en el hueco, así que se elige, entre el centro y
       los puntos medios de las líneas vertical y horizontal que pasan por él, el más alejado del borde (igual que
       polygonLabel.js de DeBoletoCOM). */
    function labelPoint(poly) {
        var c = center(poly), cand = inPoly(c, poly) ? [c] : [];
        [["x", "y"], ["y", "x"]].forEach(function (ax) {
            var fx = ax[0], fr = ax[1], v = c[fx], hits = [];
            poly.forEach(function (a, i) { var b = poly[(i + 1) % poly.length]; if ((a[fx] > v) !== (b[fx] > v)) hits.push(a[fr] + (v - a[fx]) * (b[fr] - a[fr]) / (b[fx] - a[fx])); });
            hits.sort(function (p, q) { return p - q; });
            for (var i = 0; i + 1 < hits.length; i += 2) { var p = {}; p[fx] = v; p[fr] = (hits[i] + hits[i + 1]) / 2; cand.push(p); }
        });
        var edge = function (p) {
            var best = Infinity;
            poly.forEach(function (a, i) { var b = poly[(i + 1) % poly.length], dx = b.x - a.x, dy = b.y - a.y, t = Math.max(0, Math.min(1, ((p.x - a.x) * dx + (p.y - a.y) * dy) / (dx * dx + dy * dy || 1))); best = Math.min(best, Math.hypot(p.x - (a.x + t * dx), p.y - (a.y + t * dy))); });
            return best;
        };
        var best = null, bd = -1;
        cand.forEach(function (p) { var d = edge(p); if (d > bd * 1.15 + 0.5) { best = p; bd = d; } });
        // size: espacio libre alrededor del punto (para que el texto quepa).
        return best ? {x: best.x, y: best.y, size: bd * 2} : {x: c.x, y: c.y, size: 40};
    }

    /* ---------- mesas ---------- */
    /* Una mesa es una fila de asientos exacta (sus sillas, M1-1, M1-2…) con r.table = {shape: "round" | "rect",
       sale: "seat" (por silla) | "table" (mesa completa)}. El centro y el giro de la mesa salen de sus sillas, así que
       moverla, girarla, duplicarla o asignarle zona funciona igual que con las filas. En el XML se guarda como el
       editor anterior: sus sillas en <row table="M1"> y la mesa en <tables>. */
    var TABLE_DEPTH = 15, TABLE_SPACE = 18;
    // Sillas de una mesa con centro c, n sillas a "pitch" de distancia; la rectangular, girada "ang" radianes.
    // Las mesas crecen o se achican con el paso entre sus sillas (22 px = tamaño normal).
    function tableScale(pitch) { return (pitch || 22) / 22; }
    function tableChairs(c, shape, n, pitch, ang) {
        n = Math.max(2, Math.min(40, Math.round(n) || 2));
        var out = [];
        if (shape === "rect") {
            var top = Math.ceil(n / 2), bot = n - top, off = (TABLE_DEPTH + SEAT_R + 3) * tableScale(pitch);
            for (var i = 0; i < top; i++) out.push({x: (i - (top - 1) / 2) * pitch, y: -off});
            for (var j = 0; j < bot; j++) out.push({x: ((bot - 1) / 2 - j) * pitch, y: off});
            return out.map(function (p) { var q = rot(p, {x: 0, y: 0}, ang || 0); return {x: Math.round((c.x + q.x) * 10) / 10, y: Math.round((c.y + q.y) * 10) / 10}; });
        }
        var R = Math.max(pitch * n / (2 * Math.PI), (SEAT_R * 2 + 12) * tableScale(pitch));
        for (var k = 0; k < n; k++) { var a = -Math.PI / 2 + 2 * Math.PI * k / n; out.push({x: Math.round((c.x + R * Math.cos(a)) * 10) / 10, y: Math.round((c.y + R * Math.sin(a)) * 10) / 10}); }
        return out;
    }
    // Centro, giro y medidas de la mesa a partir de sus sillas.
    function tableGeom(r) {
        var pts = r.path, n = pts.length;
        if (r.table.shape === "rect" && n >= 2) {
            var top = Math.ceil(n / 2), ct = center(pts.slice(0, top)), cb = center(pts.slice(top));
            var c = {x: (ct.x + cb.x) / 2, y: (ct.y + cb.y) / 2}, ang = Math.atan2(cb.y - ct.y, cb.x - ct.x) - Math.PI / 2;
            return {c: c, ang: ang, shape: "rect", w: Math.max(top - 1, 1) * r.pitch + r.pitch * 0.9, h: Math.max(6, dist(ct, cb) - 2 * (SEAT_R + 3) * tableScale(r.pitch))};
        }
        var cc = center(pts), R = pts.reduce(function (t, p) { return t + dist(p, cc); }, 0) / (n || 1);
        return {c: cc, ang: 0, shape: "round", r: Math.max(5, R - (SEAT_R + 5) * tableScale(r.pitch))};
    }
    // Espacio que ocupa una mesa con las opciones actuales (para colocarlas en línea sin que se encimen).
    function tableSpan(shape, n, pitch) {
        var b = bbox(tableChairs({x: 0, y: 0}, shape, n, pitch, 0));
        var k = tableScale(pitch);
        return {w: b.x2 - b.x1 + (2 * SEAT_R + TABLE_SPACE) * k, h: b.y2 - b.y1 + (2 * SEAT_R + TABLE_SPACE) * k};
    }
    function nextTableNum() {
        var mx = 0;
        doc.rows.forEach(function (r) { var m = r.table && /^M(\d+)$/i.exec(r.label); if (m) mx = Math.max(mx, +m[1]); });
        return mx + 1;
    }
    function newTable(c, num, ang, extra) {
        return newRow(tableChairs(c, opt.tshape, opt.chairs, opt.pitch, ang), Object.assign({exact: true, label: "M" + num, labels: "none", table: {shape: opt.tshape, sale: opt.tsale}}, extra || {}));
    }
    // Cambia las sillas o la forma de una mesa conservando su centro y giro.
    function reshapeTable(r, n, shape) {
        var g = tableGeom(r);
        r.path = tableChairs(g.c, shape, n, r.pitch, g.ang);
        r.table.shape = shape; r.removed = []; delete r.imported; delete r.fromXml;
    }
    // Centros de las mesas que se dibujan arrastrando: a lo largo de la línea a→b y, en la fase 2, hacia los lados.
    function tableGrid(d) {
        var sp = tableSpan(opt.tshape, opt.chairs, opt.pitch), L = dist(d.a, d.b), ux = 1, uy = 0;
        if (L > 0.5) { ux = (d.b.x - d.a.x) / L; uy = (d.b.y - d.a.y) / L; }
        var along = Math.max(1, Math.floor(L / sp.w + 0.5) + 1), across = d.phase === 2 ? d.count : 1, nx = -uy * (d.sign || 1), ny = ux * (d.sign || 1), out = [];
        if (L < sp.w / 2) along = 1;
        for (var j = 0; j < across; j++) for (var i = 0; i < along; i++) out.push({x: d.a.x + ux * sp.w * i + nx * sp.h * j, y: d.a.y + uy * sp.w * i + ny * sp.h * j});
        return {centers: out, ang: L > 0.5 && opt.tshape === "rect" ? Math.atan2(uy, ux) : 0, along: along, across: across, sp: sp};
    }
    // Centros y giro de las mesas a lo largo de un camino con quiebres (fila de mesas en V o con ángulos): cada tramo
    // se reparte a la distancia que ocupa una mesa, hay una mesa en cada quiebre y ahí toma el ángulo intermedio.
    function tablePathCenters(path) {
        var pts = path.filter(function (p, i) { return i === 0 || dist(p, path[i - 1]) > 1; });
        if (pts.length < 2) return [{c: {x: pts[0].x, y: pts[0].y}, ang: 0}];
        var sp = tableSpan(opt.tshape, opt.chairs, opt.pitch), out = [], angs = [];
        for (var i = 0; i < pts.length - 1; i++) angs.push(Math.atan2(pts[i + 1].y - pts[i].y, pts[i + 1].x - pts[i].x));
        for (var s = 0; s < pts.length - 1; s++) {
            var a = pts[s], b = pts[s + 1], n = Math.max(1, Math.floor(dist(a, b) / sp.w + 0.25));
            for (var k = s ? 1 : 0; k <= n; k++) {
                var ang = angs[s];
                if (k === n && s < angs.length - 1) ang = Math.atan2(Math.sin(angs[s]) + Math.sin(angs[s + 1]), Math.cos(angs[s]) + Math.cos(angs[s + 1]));
                out.push({c: {x: a.x + (b.x - a.x) * k / n, y: a.y + (b.y - a.y) * k / n}, ang: opt.tshape === "rect" ? ang : 0});
            }
        }
        return out;
    }
    /* Acomoda "count" mesas dentro de la sección, del tamaño más grande con el que caben todas: prueba tamaños
       (paso entre sillas) y por cada uno pone una cuadrícula centrada; una mesa cabe si toda su huella queda dentro
       del área (sirve igual en aros y formas libres). Regresa {centers, pitch} o null si no caben ni chicas. */
    function fitTables(sc, count) {
        var poly = sc.points, b = bbox(poly), shape = opt.tshape, n = opt.chairs;
        var layout = function (pitch) {
            var sp = tableSpan(shape, n, pitch), out = [];
            var cols = Math.floor((b.x2 - b.x1) / sp.w), rowsN = Math.floor((b.y2 - b.y1) / sp.h);
            if (cols < 1 || rowsN < 1) return out;
            var x0 = b.x1 + ((b.x2 - b.x1) - cols * sp.w) / 2 + sp.w / 2, y0 = b.y1 + ((b.y2 - b.y1) - rowsN * sp.h) / 2 + sp.h / 2;
            var hw = sp.w / 2 - TABLE_SPACE * tableScale(pitch) / 2, hh = sp.h / 2 - TABLE_SPACE * tableScale(pitch) / 2;
            for (var j = 0; j < rowsN; j++) for (var i = 0; i < cols; i++) {
                var c = {x: x0 + i * sp.w, y: y0 + j * sp.h};
                var probes = [c, {x: c.x - hw, y: c.y - hh}, {x: c.x + hw, y: c.y - hh}, {x: c.x + hw, y: c.y + hh}, {x: c.x - hw, y: c.y + hh},
                    {x: c.x, y: c.y - hh}, {x: c.x, y: c.y + hh}, {x: c.x - hw, y: c.y}, {x: c.x + hw, y: c.y}];
                if (probes.every(function (p) { return inPoly(p, poly); })) out.push(c);
            }
            return out;
        };
        var lo = FIT_MIN_PITCH, hi = 60;
        if (layout(lo).length < count) return null;
        for (var it = 0; it < 22; it++) { var mid = (lo + hi) / 2; if (layout(mid).length >= count) lo = mid; else hi = mid; }
        var pitch = Math.floor(lo * 10) / 10, centers = layout(pitch);
        // Si sobran lugares se reparten parejo: en un aro alrededor del centro y en otras formas a lo largo de los renglones.
        if (centers.length > count) {
            var order = centers.slice();
            if (sc.ring) order.sort(function (p, q) { return Math.atan2(p.y - sc.ring.cy, p.x - sc.ring.cx) - Math.atan2(q.y - sc.ring.cy, q.x - sc.ring.cx); });
            var step = order.length / count, picked = [];
            for (var pi = 0; pi < count; pi++) picked.push(order[Math.floor(pi * step + step / 2)]);
            centers = picked.sort(function (p, q) { return p.y - q.y || p.x - q.x; });
        }
        return {centers: centers, pitch: pitch};
    }
    var FIT_MIN_PITCH = 14;
    function fillSectionWithTables(sc) {
        var count = Math.max(1, Math.min(300, Math.round(opt.fillCount) || 1));
        var fit = fitTables(sc, count);
        if (!fit) { toast("No caben " + count + " mesas de " + opt.chairs + " sillas en " + sc.name + ", ni del tamaño más chico. Pide menos mesas o agranda la sección."); return; }
        var old = doc.rows.filter(function (r) { return r.table && r.sectionId === sc.id; }).length;
        doc.rows = doc.rows.filter(function (r) { return !(r.table && r.sectionId === sc.id); });
        var num = nextTableNum(), blk = uid("b"), made = [], keepPitch = opt.pitch;
        opt.pitch = fit.pitch;
        fit.centers.forEach(function (c) { var r = newTable(c, num++, 0, {blockId: blk, sectionId: sc.id, pitch: fit.pitch}); doc.rows.push(r); made.push(r.id); });
        opt.pitch = keepPitch;
        sel = {kind: "rows", ids: made};
        commit();
        toast("Se acomodaron " + made.length + " mesas de " + opt.chairs + " sillas en " + sc.name + " (tamaño " + Math.round(tableScale(fit.pitch) * 100) + "% del normal)" + (old ? "; se reemplazaron las " + old + " que tenía." : "."));
    }
    function tableBodySvg(g, cls, attrs) {
        if (g.shape === "rect") {
            var deg = g.ang * 180 / Math.PI;
            return '<rect class="' + cls + '" x="' + (g.c.x - g.w / 2) + '" y="' + (g.c.y - g.h / 2) + '" width="' + g.w + '" height="' + g.h + '" rx="4"' + (deg ? ' transform="rotate(' + deg.toFixed(1) + ' ' + g.c.x + ' ' + g.c.y + ')"' : "") + (attrs || "") + '/>';
        }
        return '<circle class="' + cls + '" cx="' + g.c.x + '" cy="' + g.c.y + '" r="' + g.r + '"' + (attrs || "") + '/>';
    }

    /* ---------- letras ---------- */
    function nextLabel(l) {
        if (/^\d+$/.test(l)) return String(+l + 1);
        var s = String(l || "@").toUpperCase().split(""), i = s.length - 1;
        if (!/^[A-Z@]+$/.test(s.join(""))) return l + "'";
        while (i >= 0) { if (s[i] !== "Z") { s[i] = s[i] === "@" ? "A" : String.fromCharCode(s[i].charCodeAt(0) + 1); return s.join(""); } s[i] = "A"; i--; }
        return "A" + s.join("");
    }
    function labelSeq(start, n) { var out = [], l = start || "A"; for (var i = 0; i < n; i++) { out.push(l); l = nextLabel(l); } return out; }
    function nextFreeLabel(sectionId) {
        var ls = doc.rows.filter(function (r) { return r.sectionId === sectionId && /^[A-Z]+$/.test(r.label); }).map(function (r) { return r.label; });
        if (!ls.length) return "A";
        ls.sort(function (a, b) { return a.length - b.length || (a < b ? -1 : 1); });
        return nextLabel(ls[ls.length - 1]);
    }

    /* ---------- creación ---------- */
    function newRow(path, extra) {
        return Object.assign({id: uid("r"), sectionId: null, zoneId: null, path: path, curve: 0, pitch: opt.pitch, label: "A", start: 1, step: 1, dir: "ltr", gapsCount: false, labels: "both", removed: [], blockId: null, icon: "", courtesy: false}, extra || {});
    }
    function newSection(points, extra) {
        return Object.assign({id: uid("s"), name: "Sección " + (doc.sections.length + 1), zoneId: null, points: points, radius: 0, hideColor: false, outline: false, general: false, capacity: 100, web: true, sectionId: null, icon: ""}, extra || {});
    }
    function placeRow(r) {
        var s = sectionAt(center(rowPoints(r)));
        r.sectionId = s ? s.id : null;
    }

    /* ---------- guías inteligentes ---------- */
    function cands(ex) {
        ex = ex || {};
        var xs = [], ys = [];
        doc.rows.forEach(function (r) {
            if (ex.rows && ex.rows.indexOf(r.id) >= 0) return;
            if (ex.section && r.sectionId === ex.section) return;
            rowSeats(r).forEach(function (s) { xs.push(s.x); ys.push(s.y); });
        });
        doc.sections.forEach(function (s) {
            if (ex.section === s.id) return;
            s.points.forEach(function (p) { xs.push(p.x); ys.push(p.y); });
        });
        doc.objects.forEach(function (o) { if (ex.object === o.id) return; xs.push(o.x, o.x + o.w); ys.push(o.y, o.y + o.h); });
        return {xs: xs, ys: ys};
    }
    function snapXY(p, c) {
        var thr = 7 / view.k, out = {x: p.x, y: p.y, gx: null, gy: null}, bx = thr, by = thr;
        c.xs.forEach(function (x) { var d = Math.abs(x - p.x); if (d < bx) { bx = d; out.x = x; out.gx = x; } });
        c.ys.forEach(function (y) { var d = Math.abs(y - p.y); if (d < by) { by = d; out.y = y; out.gy = y; } });
        return out;
    }
    function alignLines(p) {
        var l = [];
        if (p.gx != null) l.push({c: "gl-a", x1: p.gx, y1: -5000, x2: p.gx, y2: 5000});
        if (p.gy != null) l.push({c: "gl-a", x1: -5000, y1: p.gy, x2: 5000, y2: p.gy});
        return l;
    }
    function snapDir(a, p, free, pitch, c) {
        var dx = p.x - a.x, dy = p.y - a.y, L = Math.hypot(dx, dy), ang = Math.atan2(dy, dx), snapped = false;
        if (!free) {
            var step = Math.PI / 12, r = Math.round(ang / step) * step;
            if (Math.abs(r - ang) < 0.075) { ang = r; snapped = true; }
        }
        var n = Math.max(0, Math.round(L / pitch));
        var q = {x: a.x + Math.cos(ang) * n * pitch, y: a.y + Math.sin(ang) * n * pitch, ang: ang, snapped: snapped, n: n};
        var lines = [];
        if (snapped) {
            var horiz = Math.abs(Math.sin(ang)) < 1e-6 || Math.abs(Math.cos(ang)) < 1e-6;
            lines.push({c: horiz ? "gl-h" : "gl-d", x1: a.x - Math.cos(ang) * 5000, y1: a.y - Math.sin(ang) * 5000, x2: a.x + Math.cos(ang) * 5000, y2: a.y + Math.sin(ang) * 5000});
        }
        if (c) lines = lines.concat(alignLines(snapXY(q, c)).map(function (l) { return l; }).filter(function (l) {
            return (l.x1 === l.x2 && Math.abs(l.x1 - q.x) < 0.5) || (l.y1 === l.y2 && Math.abs(l.y1 - q.y) < 0.5);
        }));
        q.lines = lines;
        return q;
    }

    /* ---------- render ---------- */
    var svg = $("#cv"), world = $("#world");
    function render() { renderCanvas(); renderLeft(); renderRight(); renderRail(); renderTop(); renderHint(); renderEmpty(); }

    function renderCanvas() {
        var k = view.k, s = "", i;
        world.setAttribute("transform", "translate(" + view.tx + " " + view.ty + ") scale(" + k + ")");
        world.classList.toggle("pv", preview);
        s += '<rect class="paper" x="0" y="0" width="' + doc.width + '" height="' + doc.height + '"/>';
        if (!preview) s += '<rect x="0" y="0" width="' + doc.width + '" height="' + doc.height + '" fill="url(#dots)" pointer-events="none"/>';
        var g = doc.guide;
        if (g && guideSrc && g.visible && !preview) {
            var grab = tool === "select" && !g.locked;
            s += '<image href="' + guideSrc + '" x="' + g.x + '" y="' + g.y + '" width="' + g.w + '" height="' + g.h + '" opacity="' + g.opacity + '" preserveAspectRatio="none" ' + (grab ? 'data-h="guide" style="cursor:move"' : 'pointer-events="none"') + '/>';
            if (sel.kind === "guide") {
                s += '<rect class="gsel" x="' + g.x + '" y="' + g.y + '" width="' + g.w + '" height="' + g.h + '"/>';
                if (!g.locked) s += '<circle class="gsize" data-h="guidesize" cx="' + (g.x + g.w) + '" cy="' + (g.y + g.h) + '" r="' + 7 / k + '"/>';
            }
        }
        doc.sections.forEach(function (sc) {
            var on = !preview && sel.kind === "section" && sel.ids.indexOf(sc.id) >= 0, z = zone(sc.zoneId);
            if (preview && sc.hideColor) return;
            var style = sc.general && z ? ' style="fill:' + z.color + '"' : "";
            // Con el área siguiendo a los asientos se ve el contorno que sale en la venta; la forma dibujada queda
            // punteada para mover la sección y como respaldo.
            var shape = sectionOutline(sc);
            if (shape) s += '<path class="sec seats' + (on ? " on" : "") + (sc.hideColor ? " ghost" : "") + '" d="' + polyPath(shape, sc.radius) + '" pointer-events="none"/>';
            if (!(preview && shape)) s += '<path class="sec' + (on ? " on" : "") + (sc.hideColor || shape ? " ghost" : "") + (sc.general ? " general" : "") + '"' + style + ' d="' + secPath(sc) + '" fill-rule="evenodd" data-h="sec" data-id="' + sc.id + '"/>';
            var b = bbox(sc.points);
            if (sc.general) {
                var lp = sc.ring ? labelPoint(sc.points) : {x: (b.x1 + b.x2) / 2, y: (b.y1 + b.y2) / 2};
                s += '<text class="gen" x="' + lp.x + '" y="' + lp.y + '" font-size="15">' + esc(sc.name) + ' · ' + sc.capacity + '</text>';
            }
            if (!preview && (on || (b.x2 - b.x1) * k > sc.name.length * 7 + 22)) {
                var fs = 12 / k;
                s += '<circle cx="' + (b.x1 + 5 / k) + '" cy="' + (b.y1 - 9 / k) + '" r="' + 4 / k + '" fill="' + (z ? z.color : "#c4c9d1") + '"/>';
                s += '<text class="secname' + (on ? " on" : "") + '" x="' + (b.x1 + 13 / k) + '" y="' + (b.y1 - 5 / k) + '" font-size="' + fs + '">' + esc(sc.name) + '</text>';
            }
        });
        // Los textos (etiquetas) van al final: quedan encima del escenario y de los demás objetos, como en DeBoletoCOM.
        doc.objects.filter(function (o) { return o.kind !== "texto"; }).concat(doc.objects.filter(function (o) { return o.kind === "texto"; })).forEach(function (o) {
            var on = sel.kind === "object" && sel.ids.indexOf(o.id) >= 0;
            if (o.kind === "texto") {
                // Etiqueta: solo el texto con su color; en el editor, un marco punteado para tomarla.
                var tt = o.rotation ? ' transform="rotate(' + o.rotation + ' ' + (o.x + o.w / 2) + ' ' + (o.y + o.h / 2) + ')"' : "";
                s += '<rect class="obj objtxt' + (preview ? " pv" : "") + (on ? " on" : "") + '" x="' + o.x + '" y="' + o.y + '" width="' + o.w + '" height="' + o.h + '" rx="4"' + tt + ' ' + (preview ? "" : 'data-h="obj" data-id="' + o.id + '"') + '/>';
                s += '<text class="objt" style="fill:' + o.color + '" x="' + (o.x + o.w / 2) + '" y="' + (o.y + o.h / 2) + '"' + tt + ' font-size="' + Math.max(8, Math.min(48, o.h * 0.5, o.w / Math.max(3, String(o.label).length) * 1.25)) + '">' + esc(o.label) + '</text>';
                if (on) s += '<circle class="gsize" data-h="objsize" data-id="' + o.id + '" cx="' + (o.x + o.w) + '" cy="' + (o.y + o.h) + '" r="' + 6 / k + '"/>';
                return;
            }
            if (o.points) {
                // Forma libre (escenario en T, con pasarela…): se dibuja con sus puntos, como una zona.
                var lp = labelPoint(o.points), ob = bbox(o.points), room = Math.min(ob.x2 - ob.x1, lp.size * 1.8);
                s += '<path class="obj' + (on ? " on" : "") + '" d="' + polyPath(o.points, 0) + '" fill="' + o.color + '" ' + (preview ? "" : 'data-h="obj" data-id="' + o.id + '"') + '/>';
                s += '<text class="objt" x="' + lp.x + '" y="' + lp.y + '" font-size="' + Math.max(7, Math.min(26, lp.size * 0.45, room / Math.max(1, String(o.label).length) * 1.3)) + '">' + esc(o.label) + '</text>';
                return;
            }
            var ot = o.rotation ? ' transform="rotate(' + o.rotation + ' ' + (o.x + o.w / 2) + ' ' + (o.y + o.h / 2) + ')"' : "";
            var orad = o.shape === "ellipse" ? ' rx="' + o.w / 2 + '" ry="' + o.h / 2 + '"' : ' rx="4"';
            s += '<rect class="obj' + (on ? " on" : "") + '" x="' + o.x + '" y="' + o.y + '" width="' + o.w + '" height="' + o.h + '"' + orad + ot + ' fill="' + o.color + '" ' + (preview ? "" : 'data-h="obj" data-id="' + o.id + '"') + '/>';
            s += '<text class="objt" x="' + (o.x + o.w / 2) + '" y="' + (o.y + o.h / 2) + '"' + ot + ' font-size="' + Math.min(26, o.h * 0.42, Math.max(8, o.w / Math.max(1, String(o.label).length) * 1.4)) + '">' + esc(o.label) + '</text>';
            if (on) s += '<circle class="gsize" data-h="objsize" data-id="' + o.id + '" cx="' + (o.x + o.w) + '" cy="' + (o.y + o.h) + '" r="' + 6 / k + '"/>';
        });
        var labelBoxes = [];
        doc.rows.forEach(function (r) {
            var seats = rowSeats(r), z = zone(effZone(r)), on = sel.kind === "rows" && sel.ids.indexOf(r.id) >= 0, R = seatR(r), ico = r.table && r.table.sale === "table" ? null : iconOf(rowIcon(r));
            if (r.table) {
                var tg = tableGeom(r);
                s += tableBodySvg(tg, "tbl" + (on && !preview ? " sel" : ""), preview ? ' style="cursor:default"' : ' data-h="tbl" data-row="' + r.id + '"');
                s += '<text class="tblt" x="' + tg.c.x + '" y="' + tg.c.y + '" font-size="' + Math.max(7, Math.min(13, (tg.r || tg.h / 2) * 0.7)) + '">' + esc(r.label) + '</text>';
            }
            if (on && !preview && seats.length > 1 && !r.table) s += '<path class="rowline" d="M' + seats.map(function (p) { return p.x.toFixed(1) + " " + p.y.toFixed(1); }).join("L") + '"/>';
            seats.forEach(function (st) {
                var data = preview ? ' data-h="seat" data-row="' + r.id + '" data-i="' + st.i + '"' : ' data-h="seat" data-row="' + r.id + '" data-i="' + st.i + '"';
                if (st.off) {
                    if (!preview && (on || tool === "erase")) s += '<circle class="off" cx="' + st.x.toFixed(1) + '" cy="' + st.y.toFixed(1) + '" r="' + R * 0.75 + '"' + data + '/>';
                    return;
                }
                // En una mesa que se vende completa se resalta toda la mesa: es lo que se elige al comprar.
                var isHot = hot && hot.row === r.id && (hot.i === st.i || (r.table && r.table.sale === "table"));
                s += '<circle class="seat' + (z ? "" : " nozone") + (r.courtesy && !preview ? " courtesy" : "") + (on && !preview ? " sel" : "") + (isHot ? " hot" : "") + '" cx="' + st.x.toFixed(1) + '" cy="' + st.y.toFixed(1) + '" r="' + R + '"' + (z ? ' style="fill:' + z.color + '"' : "") + data + '/>';
                if (showNums && !preview && k * R >= 6.4) s += '<text class="num' + (z ? "" : " dark") + '" x="' + st.x.toFixed(1) + '" y="' + st.y.toFixed(1) + '"' + (R < SEAT_R || String(st.num).length > 2 ? ' style="font-size:' + (7.5 * R / SEAT_R * Math.min(1, 2.5 / String(st.num).length)).toFixed(2) + 'px"' : "") + '>' + esc(st.num) + '</text>';
                // Ícono de la fila o sección: insignia en la esquina del asiento (el número sigue visible).
                if (ico && k * R >= 3) {
                    var bx = st.x + R * 0.72, by = st.y - R * 0.72, br = R * 0.62;
                    s += '<circle class="sicon-bg" cx="' + bx.toFixed(1) + '" cy="' + by.toFixed(1) + '" r="' + br.toFixed(2) + '"/><path class="sicon" d="' + ico[2] + '" transform="translate(' + (bx - br * 0.8).toFixed(2) + " " + (by - br * 0.8).toFixed(2) + ") scale(" + (br * 1.6 / 24).toFixed(4) + ')"/>';
                }
            });
            if (r.labels !== "none" && seats.length) {
                var ends = [];
                var a = seats[0], b = seats[1] || null, l = seats[seats.length - 1], m = seats[seats.length - 2] || null;
                var t0 = b ? {x: (a.x - b.x) / dist(a, b), y: (a.y - b.y) / dist(a, b)} : {x: -1, y: 0};
                var t1 = m ? {x: (l.x - m.x) / dist(l, m), y: (l.y - m.y) / dist(l, m)} : {x: 1, y: 0};
                if (r.labels !== "end") ends.push({x: a.x + t0.x * r.pitch * 0.95, y: a.y + t0.y * r.pitch * 0.95});
                if (r.labels !== "start" && seats.length > 1) ends.push({x: l.x + t1.x * r.pitch * 0.95, y: l.y + t1.y * r.pitch * 0.95});
                ends.forEach(function (p) {
                    var w = String(r.label).length * 11 * 0.65 + 2, h = 13;
                    var hit = labelBoxes.some(function (o) { return Math.abs(p.x - o.x) * 2 < w + o.w && Math.abs(p.y - o.y) * 2 < h + o.h; });
                    if (hit) return;
                    labelBoxes.push({x: p.x, y: p.y, w: w, h: h});
                    s += '<text class="rlabel" x="' + p.x.toFixed(1) + '" y="' + p.y.toFixed(1) + '">' + esc(r.label) + '</text>';
                });
            }
        });
        if (!preview) s += handlesSvg(k);
        if (gest && gest.badge) s += badge(gest.badge.p, gest.badge.text, k, -24);
        s += draftSvg(k);
        guidesUI.forEach(function (l) { s += '<line class="' + l.c + '" x1="' + l.x1 + '" y1="' + l.y1 + '" x2="' + l.x2 + '" y2="' + l.y2 + '" pointer-events="none"/>'; });
        world.innerHTML = s;
        $("#zoomv").textContent = Math.round(k * 100) + "%";
        svg.setAttribute("class", "t-" + (spaceDown || (gest && gest.t === "pan") ? "hand" : tool));
    }

    function handlesSvg(k) {
        var s = "";
        if (sel.kind === "section" && sel.ids.length === 1) {
            var sc = section(sel.ids[0]);
            if (sc && sc.ring) s += ringHandles(sc, k);
            else if (sc) {
                var n = sc.points.length;
                sc.points.forEach(function (p, i) {
                    var q = sc.points[(i + 1) % n];
                    s += '<circle class="mid" data-h="mid" data-id="' + sc.id + '" data-i="' + i + '" cx="' + (p.x + q.x) / 2 + '" cy="' + (p.y + q.y) / 2 + '" r="' + 4.5 / k + '"><title>Arrastra para agregar un punto</title></circle>';
                });
                sc.points.forEach(function (p, i) {
                    s += '<circle class="vtx" data-h="vtx" data-id="' + sc.id + '" data-i="' + i + '" cx="' + p.x + '" cy="' + p.y + '" r="' + 6 / k + '"><title>Arrastra para mover · doble clic para quitar</title></circle>';
                });
            }
        }
        if (sel.kind === "object" && sel.ids.length === 1) {
            var ob = obj(sel.ids[0]);
            if (ob && ob.points) {
                var on2 = ob.points.length;
                ob.points.forEach(function (p, i) {
                    var q = ob.points[(i + 1) % on2];
                    s += '<circle class="mid" data-h="omid" data-id="' + ob.id + '" data-i="' + i + '" cx="' + (p.x + q.x) / 2 + '" cy="' + (p.y + q.y) / 2 + '" r="' + 4.5 / k + '"><title>Arrastra para agregar un punto</title></circle>';
                });
                ob.points.forEach(function (p, i) {
                    s += '<circle class="vtx" data-h="ovtx" data-id="' + ob.id + '" data-i="' + i + '" cx="' + p.x + '" cy="' + p.y + '" r="' + 6 / k + '"><title>Arrastra para mover · doble clic para quitar</title></circle>';
                });
                var bb2 = bbox(ob.points);
                s += '<rect class="gsize" data-h="objsize" data-id="' + ob.id + '" x="' + (bb2.x2 + 8 / k) + '" y="' + (bb2.y2 + 8 / k) + '" width="' + 12 / k + '" height="' + 12 / k + '"><title>Arrastra para agrandar o achicar toda la forma</title></rect>';
            }
        }
        var rows = selRows();
        if (rows.length && rows.length <= 60) {
            rows.forEach(function (r) {
                if (r.path.length !== 2 || r.exact) return;
                var a = r.path[0], b = r.path[1], d = rowDir(r);
                var p = {x: (a.x + b.x) / 2 - d.uy * r.curve, y: (a.y + b.y) / 2 + d.ux * r.curve};
                var h = 6.5 / k;
                s += '<rect class="curveh" data-h="curve" data-row="' + r.id + '" x="' + (p.x - h) + '" y="' + (p.y - h) + '" width="' + 2 * h + '" height="' + 2 * h + '" transform="rotate(45 ' + p.x + ' ' + p.y + ')"><title>Arrastra para curvar</title></rect>';
            });
        }
        if (rows.length && rows.length <= 60) {
            rows.forEach(function (r) {
                if (r.table) return;
                rowEnds(r).forEach(function (e) {
                    s += '<g data-h="end" data-row="' + r.id + '" data-start="' + (e.start ? 1 : 0) + '" style="cursor:grab"><title>Arrastra hacia afuera para agregar asientos o hacia adentro para quitarlos</title>' +
                        '<circle class="endh" cx="' + e.h.x.toFixed(1) + '" cy="' + e.h.y.toFixed(1) + '" r="' + 8 / k + '"/>' +
                        '<text class="endt" x="' + e.h.x.toFixed(1) + '" y="' + e.h.y.toFixed(1) + '" font-size="' + 11 / k + '">↔</text></g>';
                });
            });
        }
        return s;
    }
    function rowEnds(r) {
        var seats = rowSeats(r), a = seats[0], b = seats[1] || null, l = seats[seats.length - 1], m = seats[seats.length - 2] || null;
        var t0 = b && dist(a, b) > 0.01 ? {x: (a.x - b.x) / dist(a, b), y: (a.y - b.y) / dist(a, b)} : {x: -1, y: 0};
        var t1 = m && dist(l, m) > 0.01 ? {x: (l.x - m.x) / dist(l, m), y: (l.y - m.y) / dist(l, m)} : {x: 1, y: 0};
        var off = r.pitch * 1.9 + 4;
        return [{start: true, p: a, t: t0, h: {x: a.x + t0.x * off, y: a.y + t0.y * off}}, {start: false, p: l, t: t1, h: {x: l.x + t1.x * off, y: l.y + t1.y * off}}];
    }

    function draftSvg(k) {
        if (!draft) {
            if (gest && gest.t === "marquee") {
                var a = gest.a, b = gest.b;
                return '<rect class="marq" x="' + Math.min(a.x, b.x) + '" y="' + Math.min(a.y, b.y) + '" width="' + Math.abs(a.x - b.x) + '" height="' + Math.abs(a.y - b.y) + '"/>';
            }
            return "";
        }
        var s = "";
        if (draft.t === "row") {
            var pts = draft.pts.concat([draft.cur]);
            var seats = rowPoints({path: pts.length > 1 ? pts : [pts[0], pts[0]], pitch: opt.pitch, curve: 0});
            if (pathLen(pts) < 1) seats = [pts[0]];
            s += '<path class="dline" d="M' + pts.map(function (p) { return p.x + " " + p.y; }).join("L") + '"/>';
            seats.forEach(function (p, i) { s += '<circle class="dseat' + (i === 0 ? " first" : "") + '" cx="' + p.x + '" cy="' + p.y + '" r="' + SEAT_R + '"/>'; });
            s += badge(seats[Math.floor((seats.length - 1) / 2)], String(seats.length), k, seats.length > 1 ? 0 : -18);
        } else if (draft.t === "block") {
            var d = draft, rowsN = d.phase === 2 ? d.count : 1, ux = 0, uy = 0, L = dist(d.a, d.b);
            if (L > 0) { ux = (d.b.x - d.a.x) / L; uy = (d.b.y - d.a.y) / L; }
            var nx = -uy * (d.sign || 1), ny = ux * (d.sign || 1), per = 0;
            for (var j = 0; j < rowsN; j++) {
                var o = {x: nx * opt.gap * j, y: ny * opt.gap * j};
                var ps = L < 1 ? [d.a] : rowPoints({path: [{x: d.a.x + o.x, y: d.a.y + o.y}, {x: d.b.x + o.x, y: d.b.y + o.y}], pitch: opt.pitch, curve: 0});
                per = ps.length;
                ps.forEach(function (p, i) { s += '<circle class="dseat' + (i === 0 && j === 0 ? " first" : "") + '" cx="' + p.x + '" cy="' + p.y + '" r="' + SEAT_R + '"/>'; });
            }
            var mid = {x: (d.a.x + d.b.x) / 2 + nx * opt.gap * (rowsN - 1) / 2, y: (d.a.y + d.b.y) / 2 + ny * opt.gap * (rowsN - 1) / 2};
            s += badge(mid, d.phase === 2 ? rowsN + " filas × " + per + " = " + rowsN * per : String(per), k, 0);
        } else if (draft.t === "rect" || draft.t === "object") {
            var r = normRect(draft.a, draft.b);
            s += '<rect class="drect" x="' + r.x + '" y="' + r.y + '" width="' + r.w + '" height="' + r.h + '"/>';
            s += badge({x: r.x + r.w / 2, y: r.y + r.h / 2}, Math.round(r.w) + " × " + Math.round(r.h), k, 0);
        } else if (draft.t === "poly") {
            var pp = draft.pts.concat([draft.cur]);
            s += '<path class="drect" d="M' + pp.map(function (p) { return p.x + " " + p.y; }).join("L") + '"/>';
            draft.pts.forEach(function (p, i) { s += '<circle class="vtx" cx="' + p.x + '" cy="' + p.y + '" r="' + (i === 0 && draft.pts.length > 2 ? 8 : 5) / k + '"/>'; });
        } else if (draft.t === "tablerow") {
            var tpts = draft.pts.concat([draft.cur]), tcs = tablePathCenters(tpts);
            s += '<path class="dline" d="M' + tpts.map(function (p) { return p.x + " " + p.y; }).join("L") + '"/>';
            tcs.forEach(function (tc, ci) {
                var ch = tableChairs(tc.c, opt.tshape, opt.chairs, opt.pitch, tc.ang);
                s += tableBodySvg(tableGeom({path: ch, pitch: opt.pitch, table: {shape: opt.tshape}}), "dtbl");
                ch.forEach(function (p, pi) { s += '<circle class="dseat' + (ci === 0 && pi === 0 ? " first" : "") + '" cx="' + p.x + '" cy="' + p.y + '" r="' + SEAT_R + '"/>'; });
            });
            s += badge(tcs[Math.floor((tcs.length - 1) / 2)].c, tcs.length + (tcs.length === 1 ? " mesa" : " mesas") + " × " + Math.max(2, opt.chairs) + " = " + tcs.length * Math.max(2, opt.chairs) + " sillas", k, -30);
        } else if (draft.t === "table") {
            var tgd = tableGrid(draft);
            tgd.centers.forEach(function (c, ci) {
                var chairs = tableChairs(c, opt.tshape, opt.chairs, opt.pitch, tgd.ang);
                var bg = tableGeom({path: chairs, pitch: opt.pitch, table: {shape: opt.tshape}});
                s += tableBodySvg(bg, "dtbl");
                chairs.forEach(function (p, pi) { s += '<circle class="dseat' + (ci === 0 && pi === 0 ? " first" : "") + '" cx="' + p.x + '" cy="' + p.y + '" r="' + SEAT_R + '"/>'; });
            });
            var last = tgd.centers[tgd.centers.length - 1], mid0 = {x: (tgd.centers[0].x + last.x) / 2, y: (tgd.centers[0].y + last.y) / 2};
            s += badge(mid0, tgd.centers.length + (tgd.centers.length === 1 ? " mesa" : " mesas") + " × " + Math.max(2, opt.chairs) + " = " + tgd.centers.length * Math.max(2, opt.chairs) + " sillas", k, 0);
        } else if (draft.t === "ring") {
            var rg = draftRing(draft);
            s += '<circle class="calibp" cx="' + draft.c.x + '" cy="' + draft.c.y + '" r="' + 4 / k + '"/>';
            if (rg) { s += '<path class="drect" d="' + polyPath(ringPoints(rg), 0) + '"/>'; s += badge({x: rg.cx, y: rg.cy - rg.ry}, ringSize(rg), k, -16); }
        } else if (draft.t === "calib") {
            var c2 = draft.pts.concat(draft.cur ? [draft.cur] : []);
            if (c2.length > 1) s += '<line class="calib" x1="' + c2[0].x + '" y1="' + c2[0].y + '" x2="' + c2[1].x + '" y2="' + c2[1].y + '"/>';
            c2.forEach(function (p) { s += '<circle class="calibp" cx="' + p.x + '" cy="' + p.y + '" r="' + 4 / k + '"/>'; });
        }
        return s;
    }
    function badge(p, text, k, dy) {
        var fs = 12 / k, w = (String(text).length * 7.4 + 14) / k, h = 22 / k;
        return '<g class="badge" pointer-events="none" transform="translate(' + p.x + ' ' + (p.y + dy / k) + ')"><rect x="' + -w / 2 + '" y="' + -h / 2 + '" width="' + w + '" height="' + h + '" rx="' + 5 / k + '"/><text font-size="' + fs + '">' + esc(text) + '</text></g>';
    }
    function normRect(a, b) { return {x: Math.min(a.x, b.x), y: Math.min(a.y, b.y), w: Math.abs(a.x - b.x), h: Math.abs(a.y - b.y)}; }

    /* ---------- paneles ---------- */
    function zoneCounts() {
        var c = {};
        doc.rows.forEach(function (r) { var z = effZone(r) || "_"; c[z] = (c[z] || 0) + liveSeats(r).length; });
        doc.sections.forEach(function (s) { if (s.general) { var z = s.zoneId || "_"; c[z] = (c[z] || 0) + (+s.capacity || 0); } });
        return c;
    }
    function renderLeft() {
        var counts = zoneCounts(), canAssign = sel.kind === "rows" || sel.kind === "section";
        var h = "";
        if (opts.soldTickets > 0) h += '<div class="blk"><div class="issue warn" style="cursor:default">⚠️<span>Este evento ya vendió ' + opts.soldTickets + ' boletos. La numeración de lo que ya estaba en el mapa está bloqueada; agregar asientos, mesas o filas nuevas y moverlas sí es seguro.</span></div></div>';
        if (loadError) h += '<div class="blk"><div class="issue err" style="cursor:default">⛔<span>' + esc(loadError) + '</span></div></div>';
        h += '<div class="blk"><h4>Zonas' + (opts.showPrices ? " y precios" : "") + (zonesFixed ? "" : ' <button class="btn sm" data-act="zone-add">+ Zona</button>') + '</h4>';
        if (!doc.zones.length) h += '<p class="help">' + (zonesFixed ? "El evento no tiene localidades." : "Agrega una zona para asignarla a las secciones.") + '</p>';
        doc.zones.forEach(function (z) {
            var fixedName = zonesFixed;
            h += '<div class="zone" data-zone="' + esc(z.id) + '">' +
                '<label class="swatch" style="background:' + z.color + '" title="Color"><input type="color" value="' + z.color + '" data-zf="color"></label>' +
                (fixedName ? '<span class="zn" title="' + esc(z.name) + '">' + esc(z.name) + '</span>' : '<input class="t" value="' + esc(z.name) + '" data-zf="name" aria-label="Nombre de la zona">') +
                (opts.showPrices ? '<input class="t p" value="' + esc(z.price) + '" data-zf="price" aria-label="Precio" inputmode="numeric">' : '<span></span>') +
                (zonesFixed && !z.foreign ? '<span></span>' : '<button class="x" data-act="zone-del" title="Quitar zona">×</button>') +
                '<div class="meta"><span>' + (counts[z.id] || 0) + ' lugares' + (z.capacity != null ? ' · capacidad ' + z.capacity : "") + (z.foreign ? ' · <b style="color:var(--warn)">no es de este evento</b>' : "") + '</span>' +
                (canAssign ? '<button class="assign" data-act="zone-assign" title="Asignar esta zona a lo seleccionado">Asignar</button>' : "") + '</div></div>';
        });
        h += '</div><div class="blk"><h4>Secciones <span>' + doc.sections.length + '</span></h4>';
        if (!doc.sections.length) h += '<p class="help">Aún no hay secciones. Usa <span class="kbd">R</span> para dibujar una.</p>';
        doc.sections.forEach(function (sc) {
            var z = zone(sc.zoneId), n = sc.general ? sc.capacity : doc.rows.filter(function (r) { return r.sectionId === sc.id; }).reduce(function (t, r) { return t + liveSeats(r).length; }, 0);
            h += '<div class="list-item' + (sel.kind === "section" && sel.ids.indexOf(sc.id) >= 0 ? " on" : "") + '" data-act="pick-section" data-id="' + sc.id + '"><span class="dot" style="background:' + (z ? z.color : "#d1d5db") + '"></span><span class="n">' + esc(sc.name) + (sc.web === false ? ' <small>(taquilla)</small>' : "") + '</span><small>' + n + '</small></div>';
        });
        var loose = doc.rows.filter(function (r) { return !r.sectionId; });
        if (loose.length) h += '<div class="list-item" data-act="pick-loose"><span class="dot"></span><span class="n" style="color:var(--muted)">Filas sin sección</span><small>' + loose.length + '</small></div>';
        h += '</div><div class="blk"><h4>Revisión</h4>' + issuesHtml() + '</div>';
        $("#left").innerHTML = h;
    }
    function issues() {
        var out = [];
        var noZone = doc.rows.filter(function (r) { return !effZone(r); });
        if (noZone.length) out.push({lvl: "warn", text: countRows(noZone) + " sin zona (se ven grises y no se venden)", rows: noZone.map(function (r) { return r.id; })});
        var genNoZone = doc.sections.filter(function (s) { return s.general && !s.zoneId; });
        if (genNoZone.length) out.push({lvl: "warn", text: genNoZone.length + (genNoZone.length === 1 ? " sección general sin zona" : " secciones generales sin zona"), sections: genNoZone.map(function (s) { return s.id; })});
        var foreign = doc.sections.filter(function (s) { var z = zone(s.zoneId); return z && z.foreign; });
        if (foreign.length) out.push({lvl: "warn", text: foreign.length + (foreign.length === 1 ? " sección tiene" : " secciones tienen") + " una zona que no es de este evento", sections: foreign.map(function (s) { return s.id; })});
        var loose = doc.rows.filter(function (r) { return !r.sectionId; });
        if (loose.length) out.push({lvl: "warn", text: countRows(loose) + " fuera de una sección", rows: loose.map(function (r) { return r.id; })});
        var empty = doc.sections.filter(function (s) { return !s.general && !doc.rows.some(function (r) { return r.sectionId === s.id && liveSeats(r).length; }); });
        if (empty.length) out.push({lvl: "err", text: (empty.length === 1 ? "La sección " + empty[0].name + " no tiene asientos" : empty.length + " secciones no tienen asientos") + " (dibuja sus filas o márcala como admisión general)", sections: empty.map(function (s) { return s.id; })});
        var dup = {}, dupRows = new Set();
        doc.rows.forEach(function (r) {
            liveSeats(r).forEach(function (s) {
                if (s.id === "disability") return;
                var key = (r.sectionId || "-") + "|" + s.id;
                if (dup[key] && dup[key] !== r.id) { dupRows.add(r.id); dupRows.add(dup[key]); }
                dup[key] = dup[key] || r.id;
            });
        });
        if (dupRows.size) out.push({lvl: "err", text: "Hay asientos repetidos (misma fila y número en la sección)", rows: Array.from(dupRows)});
        var grid = {}, cell = 14, clash = new Set();
        doc.rows.forEach(function (r) {
            var R = seatR(r);
            liveSeats(r).forEach(function (s) {
                var gx = Math.floor(s.x / cell), gy = Math.floor(s.y / cell);
                for (var i = -1; i <= 1; i++) for (var j = -1; j <= 1; j++) {
                    (grid[(gx + i) + ":" + (gy + j)] || []).forEach(function (o) { if (o.r !== r.id && Math.hypot(o.x - s.x, o.y - s.y) < (o.R + R) * 0.8) { clash.add(o.r); clash.add(r.id); } });
                }
                (grid[gx + ":" + gy] = grid[gx + ":" + gy] || []).push({x: s.x, y: s.y, r: r.id, R: R});
            });
        });
        if (clash.size) out.push({lvl: "err", text: "Hay asientos encimados entre filas", rows: Array.from(clash)});
        // Zonas con mesas completas: todo se vende por mesa y cada mesa da el mismo número de boletos (deboletox).
        var byZone = {};
        doc.rows.forEach(function (r) { if (liveSeats(r).length) (byZone[effZone(r) || "_"] = byZone[effZone(r) || "_"] || []).push(r); });
        Object.keys(byZone).forEach(function (zid) {
            var list = byZone[zid], whole = list.filter(function (r) { return r.table && r.table.sale === "table"; });
            if (!whole.length) return;
            // Puede mezclar mesas completas y mesas por silla; los asientos que no son de una mesa no, porque al venderlos se partirían como mesa.
            var zn = (zone(zid) || {name: "sin zona"}).name, other = list.filter(function (r) { return !r.table; });
            var sizes = Array.from(new Set(whole.map(function (r) { return liveSeats(r).length; }))).sort(function (a, b) { return a - b; });
            if (other.length) out.push({lvl: "err", text: "La zona " + zn + " tiene mesas que se venden completas y asientos que no son de una mesa: pon esos asientos en otra zona", rows: other.map(function (r) { return r.id; })});
            if (sizes.length > 1) out.push({lvl: "err", text: "Las mesas completas de la zona " + zn + " deben tener las mismas sillas (hay de " + sizes.join(" y ") + ")", rows: whole.map(function (r) { return r.id; })});
        });
        return out;
    }
    // "3 filas", "2 mesas" o "3 filas y 2 mesas".
    function countRows(list) {
        var t = list.filter(function (r) { return r.table; }).length, f = list.length - t, out = [];
        if (f) out.push(f + (f === 1 ? " fila" : " filas"));
        if (t) out.push(t + (t === 1 ? " mesa" : " mesas"));
        return out.join(" y ");
    }
    function issuesHtml() {
        var list = issues();
        if (!doc.rows.length && !doc.sections.length) return '<p class="help">Aquí verás lo que falta antes de guardar.</p>';
        if (!list.length) return '<div class="issue ok">✓ Todo listo para guardar</div>';
        return list.map(function (it, i) { return '<div class="issue ' + it.lvl + '" data-act="issue" data-i="' + i + '">' + (it.lvl === "err" ? "⛔" : "⚠️") + '<span>' + esc(it.text) + ' <u>Ver</u></span></div>'; }).join("");
    }

    function field(label, inner, help) { return '<div class="f"><label>' + label + '</label>' + inner + (help ? '<p class="help">' + help + '</p>' : "") + '</div>'; }
    function zoneSelect(cur, inheritLabel) {
        var h = '<select data-f="zoneId">' + (inheritLabel ? '<option value="">' + esc(inheritLabel) + '</option>' : '<option value="">Sin zona</option>');
        doc.zones.forEach(function (z) { h += '<option value="' + z.id + '"' + (cur === z.id ? " selected" : "") + '>' + esc(z.name) + (opts.showPrices ? ' · $' + esc(z.price) : '') + '</option>'; });
        return h + '</select>';
    }
    function renderRight() {
        var active = R.activeElement && R.activeElement.dataset ? R.activeElement.dataset.f : null;
        var h = '<div class="ins">';
        if (sel.kind === "rows" && sel.ids.length && selRows().every(function (x) { return x.table; })) h += tablesPanel();
        else if (sel.kind === "rows" && sel.ids.length) h += rowsPanel();
        else if (sel.kind === "section" && sel.ids.length) h += sectionPanel(section(sel.ids[0]));
        else if (sel.kind === "object" && sel.ids.length) h += objectPanel(obj(sel.ids[0]));
        else if (sel.kind === "guide") h += guidePanel();
        else h += mapPanel();
        $("#right").innerHTML = h + '</div>';
        if (numberingLocked(selRows())) $("#right").querySelectorAll('[data-f="label"],[data-f="tprefix"],[data-f="tstart"],[data-f="labelStart"],[data-f="labelOrder"],[data-f="start"],[data-f="step"],[data-f="gapsCount"],[data-set="dir"]').forEach(function (el) { el.disabled = true; });
        if (active) { var el = $("#right [data-f='" + active + "']"); if (el) el.focus(); }
    }
    function rowsPanel() {
        var rows = selRows(), one = rows.length === 1, r = rows[0];
        var seats = rows.reduce(function (t, x) { return t + liveSeats(x).length; }, 0);
        var same = function (k) { var v = r[k]; return rows.every(function (x) { return x[k] === v; }) ? v : null; };
        var h = '<div class="kicker">' + (one ? "Fila" : "Filas seleccionadas") + '</div><h3>' + (one ? "Fila " + esc(r.label) + " · " : rows.length + " filas · ") + seats + ' asientos</h3>';
        h += '<div class="divider" style="margin-top:0"></div><div class="flabel" style="margin-bottom:10px">Nombre y numeración</div>';
        if (one) h += field("Letra de la fila", '<input type="text" data-f="label" value="' + esc(r.label) + '">');
        else h += '<div class="row2">' + field("Primera letra", '<input type="text" data-f="labelStart" value="' + esc(orderRows(rows)[0].label) + '">') +
            field("Orden", '<select data-f="labelOrder"><option value="fwd">A → Z</option><option value="rev">Z → A</option></select>') + '</div>';
        h += '<div class="row2">' + field("Empieza en", '<input type="number" min="0" data-f="start" value="' + (same("start") != null ? same("start") : "") + '" placeholder="varios">') +
            field("Contar", '<select data-f="step"><option value="1"' + (same("step") === 1 ? " selected" : "") + '>1, 2, 3…</option><option value="2"' + (same("step") === 2 ? " selected" : "") + '>De 2 en 2</option></select>') + '</div>';
        var dir = same("dir");
        h += field("Sentido de los números", '<div class="seg"><button data-set="dir" data-v="ltr" class="' + (dir === "ltr" ? "on" : "") + '">1 → Izquierda a derecha</button><button data-set="dir" data-v="rtl" class="' + (dir === "rtl" ? "on" : "") + '">Derecha a izquierda ←</button></div>');
        var imp = rows.filter(function (x) { return x.imported; }).length;
        if (imp) h += '<div class="card" style="background:var(--warn-soft);color:#7c4a03"><b>Números del XML original.</b> ' + (one ? "Esta fila conserva" : imp + " de estas filas conservan") + ' los asientos tal como estaban. Si cambias letra o numeración se reemplazan; si el mapa ya vendió, no lo hagas.</div>';
        if (rows.some(function (x) { return x.exact; })) h += '<p class="help" style="margin:-4px 0 10px">Los asientos de esta fila están en su posición exacta del XML (no son una línea pareja): se pueden mover y girar, pero no curvar.</p>';
        h += '<label class="check f"><input type="checkbox" data-f="gapsCount"' + (same("gapsCount") ? " checked" : "") + '> Los asientos quitados también usan número</label>';
        if (one) {
            var ls = liveSeats(r).map(function (s) { return s.id; });
            h += '<div class="card"><b>Así quedan:</b> <span class="ids">' + (ls.length > 8 ? ls.slice(0, 4).join(", ") + " … " + ls.slice(-2).join(", ") : ls.join(", ")) + '</span></div>';
        }
        var lv = same("labels");
        var ic = rows.every(function (x) { return (x.icon || "") === (r.icon || ""); }) ? r.icon || "" : null, scIc = section(same("sectionId"));
        scIc = scIc && iconOf(scIc.icon) ? "El de la sección (" + iconOf(scIc.icon)[1] + ")" : "Sin ícono";
        h += field("Ícono de los asientos", iconSelect(ic == null ? "" : ic, scIc), ic == null ? "Las filas elegidas tienen íconos distintos." : "Se ve en los asientos del mapa de DeBoletoCOM.");
        var cv = rows.every(function (x) { return !!x.courtesy === !!r.courtesy; }) ? !!r.courtesy : null;
        h += '<label class="check f"><input type="checkbox" data-f="courtesy"' + (cv ? " checked" : "") + '> Ocultar</label>';
        if (cv == null) h += '<p class="help" style="margin:-4px 0 10px">Algunas de las filas elegidas están ocultas.</p>';
        h += field("Letra junto a la fila", '<select data-f="labels"><option value="both"' + (lv === "both" ? " selected" : "") + '>En ambos extremos</option><option value="start"' + (lv === "start" ? " selected" : "") + '>Solo al inicio</option><option value="end"' + (lv === "end" ? " selected" : "") + '>Solo al final</option><option value="none"' + (lv === "none" ? " selected" : "") + '>No mostrar</option></select>');
        h += '<div class="divider"></div><div class="flabel" style="margin-bottom:10px">Zona y sección</div>';
        var zs = same("zoneId"), sc = section(same("sectionId"));
        h += field(opts.showPrices ? "Zona (precio)" : "Zona", zoneSelect(zs, sc && sc.zoneId ? "La de la sección (" + (zone(sc.zoneId) || {}).name + ")" : (zs === null ? "Varias / sin zona" : "Sin zona")));
        var so = '<select data-f="sectionId"><option value="">Sin sección</option>';
        doc.sections.filter(function (x) { return !x.general; }).forEach(function (x) { so += '<option value="' + x.id + '"' + (same("sectionId") === x.id ? " selected" : "") + '>' + esc(x.name) + '</option>'; });
        h += field("Sección", so + '</select>');
        h += '<div class="divider"></div><div class="flabel" style="margin-bottom:10px">Asientos</div>';
        var counts = rows.map(function (x) { return rowPoints(x).length; }), cnt = counts.every(function (c) { return c === counts[0]; }) ? counts[0] : null;
        var horiz = (function () { var a = r.path[0], b = r.path[r.path.length - 1]; return Math.abs(b.x - a.x) >= Math.abs(b.y - a.y); })();
        var gaps = rows.reduce(function (t, x) { return t + x.removed.length; }, 0);
        h += '<div class="f"><label>' + (one ? "Asientos en la fila" : "Asientos por fila") + '</label><div style="display:flex;gap:6px;align-items:center">' +
            '<button class="btn" data-act="seats" data-v="-1" title="Quitar un asiento">−</button>' +
            '<input type="number" min="1" max="400" data-f="seatCount" value="' + (cnt != null ? cnt : "") + '" placeholder="varios" style="text-align:center">' +
            '<button class="btn" data-act="seats" data-v="1" title="Agregar un asiento">+</button></div>' +
            '<p class="help">También puedes arrastrar los puntos verdes <b>↔</b> de los extremos de la fila.</p>' + (gaps ? '<p class="help">Incluye ' + gaps + (gaps === 1 ? ' hueco quitado' : ' huecos quitados') + '.</p>' : "") + '</div>';
        h += field("Agregar o quitar del lado", '<div class="seg"><button data-act="side" data-v="first" class="' + (resizeSide === "first" ? "on" : "") + '">' + (horiz ? "◀ Izquierda" : "▲ Arriba") + '</button><button data-act="side" data-v="last" class="' + (resizeSide === "last" ? "on" : "") + '">' + (horiz ? "Derecha ▶" : "Abajo ▼") + '</button></div>', rows.some(function (x) { return x.imported; }) ? "Los asientos nuevos siguen la numeración del XML; los que ya existen no cambian." : "La numeración se recalcula sola.");
        h += '<div class="divider"></div><div class="flabel" style="margin-bottom:10px">Forma</div>';
        var pitch = same("pitch") || r.pitch;
        h += '<div class="f"><label>Espacio entre asientos <span class="rangev">' + Math.round(pitch) + ' px</span></label><input type="range" min="14" max="44" step="1" data-f="pitch" value="' + pitch + '"></div>';
        if (!one) h += '<div class="f"><label>Espacio entre filas <span class="rangev">' + Math.round(rowGap(rows)) + ' px</span></label><input type="range" min="16" max="80" step="1" data-f="gap" value="' + Math.round(rowGap(rows)) + '"></div>';
        var straight = rows.every(function (x) { return x.path.length === 2 && !x.exact; });
        if (straight) h += '<div class="f"><label>Curva <span class="rangev">' + Math.round(r.curve) + '</span></label><input type="range" min="-240" max="240" step="1" data-f="curve" value="' + r.curve + '"><p class="help">También puedes arrastrar el rombo naranja sobre la fila.</p></div>';
        h += field("Girar", '<div class="seg"><button data-act="rot" data-v="-15">↺ 15°</button><button data-act="rot" data-v="-1">↺ 1°</button><button data-act="rot" data-v="1">↻ 1°</button><button data-act="rot" data-v="15">↻ 15°</button></div>');
        h += '<div class="divider"></div><div class="actions">';
        h += '<button class="btn sm" data-act="wrap">▭ Crear sección alrededor</button><button class="btn sm" data-act="dup">Duplicar <span class="kbd">Ctrl D</span></button><button class="btn sm danger" data-act="del">Eliminar</button></div>';
        h += '<p class="help" style="margin-top:12px">Para hacer pasillos o huecos usa la herramienta <b>Quitar asientos</b> <span class="kbd">E</span> y pasa el mouse sobre los asientos.</p>';
        return h;
    }
    function tablesPanel() {
        var rows = selRows(), one = rows.length === 1, r = rows[0];
        var seats = rows.reduce(function (t, x) { return t + liveSeats(x).length; }, 0);
        var same = function (f) { var v = f(r); return rows.every(function (x) { return f(x) === v; }) ? v : null; };
        var chairs = same(function (x) { return x.path.length; }), shape = same(function (x) { return x.table.shape; }), sale = same(function (x) { return x.table.sale; });
        var h = '<div class="kicker">' + (one ? "Mesa" : "Mesas seleccionadas") + '</div><h3>' + (one ? "Mesa " + esc(r.label) : rows.length + " mesas") + " · " + seats + ' sillas</h3>';
        if (one) h += field("Nombre de la mesa", '<input type="text" data-f="label" value="' + esc(r.label) + '">', "Sus sillas se llaman " + esc(r.label) + "-1, " + esc(r.label) + "-2…");
        else {
            var first = orderTables(rows)[0], m = /^(.*?)(\d+)$/.exec(first.label) || ["", "M", "1"];
            h += '<div class="row2">' + field("Prefijo", '<input type="text" data-f="tprefix" value="' + esc(m[1]) + '">') + field("Primer número", '<input type="number" min="0" data-f="tstart" value="' + esc(m[2]) + '">') + '</div>';
            h += '<p class="help" style="margin:-6px 0 12px">Se numeran de izquierda a derecha y de arriba abajo.</p>';
        }
        h += '<div class="f"><label>Sillas por mesa</label><div style="display:flex;gap:6px;align-items:center">' +
            '<button class="btn" data-act="tchairs" data-v="-1" title="Quitar una silla">−</button>' +
            '<input type="number" min="2" max="40" data-f="tchairs" value="' + (chairs != null ? chairs : "") + '" placeholder="varias" style="text-align:center">' +
            '<button class="btn" data-act="tchairs" data-v="1" title="Agregar una silla">+</button></div></div>';
        var size = same(function (x) { return Math.round(tableScale(x.pitch) * 100); });
        h += '<div class="f"><label>Tamaño <span class="rangev">' + (size != null ? size + "%" : "varios") + '</span></label><input type="range" min="' + Math.round(FIT_MIN_PITCH / 22 * 100) + '" max="180" step="5" data-f="tsize" value="' + (size != null ? size : 100) + '"></div>';
        h += field("Forma", '<div class="seg"><button data-act="tshape" data-v="round" class="' + (shape === "round" ? "on" : "") + '">◯ Redonda</button><button data-act="tshape" data-v="rect" class="' + (shape === "rect" ? "on" : "") + '">▭ Rectangular</button></div>');
        h += field("Venta", '<div class="seg"><button data-act="tsale" data-v="seat" class="' + (sale === "seat" ? "on" : "") + '">Por silla</button><button data-act="tsale" data-v="table" class="' + (sale === "table" ? "on" : "") + '">Mesa completa</button></div>',
            sale === "table" ? "En la venta se elige la mesa y salen sus sillas como boletos (M1-1, M1-2…), con el precio de la zona repartido entre ellas. Al guardar, su zona queda configurada para vender por mesa: debe tener solo mesas completas con las mismas sillas." : "Cada silla se elige y se vende por separado.");
        if (one) { var ls = liveSeats(r).map(function (x) { return x.id; }); h += '<div class="card"><b>Sillas:</b> <span class="ids">' + (ls.length > 8 ? ls.slice(0, 4).join(", ") + " … " + ls.slice(-2).join(", ") : ls.join(", ")) + '</span></div>'; }
        h += '<div class="divider"></div><div class="flabel" style="margin-bottom:10px">Zona y sección</div>';
        var zs = same(function (x) { return x.zoneId; }), sc = section(same(function (x) { return x.sectionId; }));
        h += field(opts.showPrices ? "Zona (precio)" : "Zona", zoneSelect(zs, sc && sc.zoneId ? "La de la sección (" + (zone(sc.zoneId) || {}).name + ")" : (zs === null ? "Varias / sin zona" : "Sin zona")));
        var so = '<select data-f="sectionId"><option value="">Sin sección</option>';
        doc.sections.filter(function (x) { return !x.general; }).forEach(function (x) { so += '<option value="' + x.id + '"' + (sc && sc.id === x.id ? " selected" : "") + '>' + esc(x.name) + '</option>'; });
        h += field("Sección", so + '</select>');
        h += field("Girar", '<div class="seg"><button data-act="rot" data-v="-15">↺ 15°</button><button data-act="rot" data-v="-1">↺ 1°</button><button data-act="rot" data-v="1">↻ 1°</button><button data-act="rot" data-v="15">↻ 15°</button></div>');
        h += '<div class="divider"></div><div class="actions"><button class="btn sm" data-act="wrap">▭ Crear sección alrededor</button><button class="btn sm" data-act="dup">Duplicar <span class="kbd">Ctrl D</span></button><button class="btn sm danger" data-act="del">Eliminar</button></div>';
        h += '<p class="help" style="margin-top:12px">Arrastra una mesa para moverla. Doble clic en una mesa selecciona todas las que dibujaste juntas.</p>';
        return h;
    }
    // Mesas en orden de lectura: por renglones (de arriba abajo) y de izquierda a derecha.
    function orderTables(rows) {
        var cs = rows.map(function (r) { return {r: r, c: tableGeom(r).c}; }), tol = Math.max(20, opt.pitch * 1.5);
        cs.sort(function (a, b) { return Math.abs(a.c.y - b.c.y) > tol ? a.c.y - b.c.y : a.c.x - b.c.x; });
        return cs.map(function (x) { return x.r; });
    }
    function sectionPanel(sc) {
        var rows = doc.rows.filter(function (r) { return r.sectionId === sc.id; });
        var seats = rows.reduce(function (t, r) { return t + liveSeats(r).length; }, 0);
        var h = '<div class="kicker">Sección</div><h3>' + esc(sc.name) + '</h3>';
        h += field("Nombre", '<input type="text" data-f="name" value="' + esc(sc.name) + '">');
        h += field(opts.showPrices ? "Zona (precio)" : "Zona", zoneSelect(sc.zoneId), "Las filas de la sección toman esta zona, salvo las que tengan otra.");
        h += '<label class="check f"><input type="checkbox" data-f="general"' + (sc.general ? " checked" : "") + '> Admisión general (sin asientos numerados)</label>';
        h += '<label class="check f"><input type="checkbox" data-f="web"' + (sc.web !== false ? " checked" : "") + '> Se vende en la web (si no, solo en taquilla)</label>';
        if (sc.general) h += field("Capacidad", '<input type="number" min="1" data-f="capacity" value="' + sc.capacity + '">');
        h += '<label class="check f"><input type="checkbox" data-f="hideColor"' + (sc.hideColor ? " checked" : "") + '> Ocultar el área en el mapa de venta (solo se ven los asientos)</label>';
        if (!sc.general) h += field("Ícono de los asientos", iconSelect(sc.icon || "", null), "Lo llevan todas sus filas, salvo las que tengan otro o «Sin ícono».");
        if (sc.ring) return h + ringPanel(sc, rows, seats);
        if (!sc.general) h += '<label class="check f"><input type="checkbox" data-f="outline"' + (sc.outline ? " checked" : "") + '> El área sigue a los asientos (contorno de las filas con un asiento de margen)</label>';
        if (sc.outline && !sc.general) h += '<p class="help f">En la venta se dibuja el contorno de los asientos. La forma punteada no se borra: sirve para mover la sección y vuelve si quitas esta opción.</p>';
        h += '<div class="f"><label>Esquinas redondeadas <span class="rangev">' + sc.radius + '</span></label><input type="range" min="0" max="80" data-f="radius" value="' + sc.radius + '"></div>';
        if (!sc.general) h += '<div class="stats f"><div class="stat"><b>' + rows.length + '</b><span>filas</span></div><div class="stat"><b>' + seats + '</b><span>asientos</span></div></div>';
        if (!sc.general) h += fillTablesBlock();
        h += '<div class="card"><b>Cambiar la forma</b><ul><li>Arrastra un punto <b>azul</b> para moverlo.</li><li>Arrastra un punto <b>pequeño</b> de un lado para agregar una esquina.</li><li>Doble clic en un punto para quitarlo.</li><li>Arrastra el área para moverla con sus asientos.</li></ul></div>';
        h += '<div class="actions">' + (rows.length ? '<button class="btn sm" data-act="fit-section">Ajustar a sus asientos</button><button class="btn sm" data-act="section-rows">Seleccionar sus filas</button>' : "") +
            '<button class="btn sm" data-act="dup">Duplicar</button><button class="btn sm danger" data-act="del">Eliminar</button></div>';
        return h;
    }
    function ringPanel(sc, rows, seats) {
        var g = sc.ring, num = function (f, label, v, min) { return field(label, '<input type="number" data-f="' + f + '" min="' + min + '" step="1" value="' + Math.round(v) + '">'); };
        var h = '<div class="divider"></div><div class="flabel" style="margin-bottom:10px">Forma de aro</div>';
        h += '<div class="row2">' + num("rg_w", "Ancho (px)", 2 * g.rx, 24) + num("rg_h", "Alto (px)", 2 * g.ry, 24) + '</div>';
        h += '<div class="row2">' + num("rg_t", "Grosor (px)", g.thick, 4) + num("rg_legs", "Brazos rectos (px)", g.legs || 0, 0) + '</div>';
        h += '<div class="f"><label>Abertura <span class="rangev">' + (g.gap ? g.gap + "°" : "cerrado") + '</span></label><input type="range" min="0" max="330" step="5" data-f="rg_gap" value="' + g.gap + '">' +
            '<p class="help">0 = aro completo. Ábrelo para hacer una U o un arco; los brazos rectos alargan sus puntas.</p></div>';
        var dirs = [[-90, "↑ Arriba"], [90, "↓ Abajo"], [180, "← Izq."], [0, "→ Der."]];
        h += '<div class="f"><label>Hacia dónde abre <span class="rangev">' + g.rot + '°</span></label><div class="seg">' + dirs.map(function (d) { return '<button data-act="ring-dir" data-v="' + d[0] + '" class="' + (g.rot === d[0] ? "on" : "") + '">' + d[1] + '</button>'; }).join("") + '</div>' +
            '<input type="range" min="-180" max="180" step="5" data-f="rg_rot" value="' + g.rot + '" style="margin-top:8px"></div>';
        if (!sc.general) h += '<div class="stats f"><div class="stat"><b>' + rows.length + '</b><span>filas</span></div><div class="stat"><b>' + seats + '</b><span>asientos</span></div></div>';
        if (!sc.general) h += fillTablesBlock();
        h += '<div class="card"><b>Ajustar el aro</b><ul><li>El <b>cuadro azul</b> agranda o achica todo el aro sin cambiar el grosor.</li><li>Los puntos <b>blancos</b> cambian el ancho y el alto.</li><li>El punto <b>verde</b> cambia el grosor.</li><li>El <b>rombo naranja</b> abre el aro para hacer una U; el punto verde de la punta alarga los brazos.</li></ul></div>';
        h += '<div class="actions"><button class="btn sm" data-act="ring-around" title="Otro aro alrededor de este, con el mismo grosor">＋ Aro alrededor</button><button class="btn sm" data-act="ring-inside" title="Otro aro dentro de este, con el mismo grosor">＋ Aro adentro</button></div>';
        h += '<div class="actions"><button class="btn sm" data-act="ring-free" title="Deja de ser aro: sus puntos se mueven uno por uno">Convertir en forma libre</button><button class="btn sm" data-act="dup">Duplicar</button><button class="btn sm danger" data-act="del">Eliminar</button></div>';
        return h;
    }
    function fillTablesBlock() {
        var sel2 = function (name, cur, list) { return '<select data-topt="' + name + '">' + list.map(function (o) { return '<option value="' + o[0] + '"' + (cur === o[0] ? " selected" : "") + '>' + o[1] + '</option>'; }).join("") + '</select>'; };
        return '<div class="divider"></div><div class="flabel" style="margin-bottom:10px">Llenar con mesas</div>' +
            '<div class="row2">' + field("Mesas", '<input type="number" min="1" max="300" data-opt="fillCount" value="' + opt.fillCount + '">') +
            field("Sillas por mesa", '<input type="number" min="2" max="40" data-opt="chairs" value="' + opt.chairs + '">') + '</div>' +
            '<div class="row2">' + field("Forma", sel2("tshape", opt.tshape, [["round", "Redonda"], ["rect", "Rectangular"]])) +
            field("Venta", sel2("tsale", opt.tsale, [["seat", "Por silla"], ["table", "Mesa completa"]])) + '</div>' +
            '<div class="actions" style="margin-top:0"><button class="btn sm primary" data-act="fill-tables">Acomodar mesas</button></div>' +
            '<p class="help">Se acomodan dentro del área con el tamaño más grande con el que caben todas. Reemplaza las mesas que ya tenga la sección.</p>';
    }
    // Caja del objeto (x, y, w, h) a partir de sus puntos: la usan el XML y los lectores que no conocen las formas.
    function syncObjBox(o) {
        var b = bbox(o.points);
        o.x = Math.round(b.x1); o.y = Math.round(b.y1); o.w = Math.max(1, Math.round(b.x2 - b.x1)); o.h = Math.max(1, Math.round(b.y2 - b.y1));
    }
    // Puntos de un objeto rectangular u ovalado (con su giro), para pasarlo a forma libre.
    function objCorners(o) {
        var c = {x: o.x + o.w / 2, y: o.y + o.h / 2}, a = (o.rotation || 0) * RAD, pts = [];
        if (o.shape === "ellipse") for (var i = 0; i < 16; i++) { var t = i * Math.PI / 8; pts.push({x: c.x + Math.cos(t) * o.w / 2, y: c.y + Math.sin(t) * o.h / 2}); }
        else pts = [{x: o.x, y: o.y}, {x: o.x + o.w, y: o.y}, {x: o.x + o.w, y: o.y + o.h}, {x: o.x, y: o.y + o.h}];
        return pts.map(function (p) { var q = rot(p, c, a); return {x: Math.round(q.x), y: Math.round(q.y)}; });
    }
    function objectPanel(o) {
        var h = '<div class="kicker">Objeto</div><h3>' + esc(o.label || kindOf(o.kind)[1]) + '</h3>';
        h += field("Tipo", '<select data-f="kind">' + KINDS.map(function (k) { return '<option value="' + k[0] + '"' + ((o.kind || "otro") === k[0] ? " selected" : "") + '>' + esc(k[1]) + '</option>'; }).join("") + '</select>',
            o.kind === "escenario" ? "El primer escenario se guarda como el escenario principal del mapa." : "");
        h += field("Texto", '<input type="text" data-f="label" value="' + esc(o.label) + '">');
        h += field("Color", '<input type="color" data-f="color" value="' + esc(o.color) + '" style="height:34px;padding:2px">');
        h += '<label class="check f"><input type="checkbox" data-f="free"' + (o.points ? " checked" : "") + '> Forma libre: mueve sus puntos como en las zonas (escenario en T, con pasarela, en L…)</label>';
        if (o.points) h += '<div class="card"><b>Cambiar la forma</b><ul><li>Arrastra un punto <b>azul</b> para moverlo.</li><li>Arrastra un punto <b>pequeño</b> de un lado para agregar una esquina.</li><li>Doble clic en un punto para quitarlo.</li><li>El <b>cuadro azul</b> agranda o achica toda la forma.</li></ul></div>';
        else {
            h += '<div class="f"><label>Giro <span class="rangev">' + Math.round(o.rotation || 0) + '°</span></label><input type="range" min="-180" max="180" step="1" data-f="rotation" value="' + Math.round(o.rotation || 0) + '"></div>';
            h += '<label class="check f"><input type="checkbox" data-f="round"' + (o.shape === "ellipse" ? " checked" : "") + '> Forma ovalada</label>';
        }
        h += '<p class="help">Se dibuja en el mapa pero no se vende: escenario, barra, baños, entrada…</p><div class="actions"><button class="btn sm" data-act="dup">Duplicar</button><button class="btn sm danger" data-act="del">Eliminar</button></div>';
        return h;
    }
    function guideControls() {
        var g = doc.guide;
        if (!g) return '<p class="help" style="margin-top:0">Sube una foto o plano del recinto para calcarlo. Solo se ve en el mapeador.</p><div class="actions"><button class="btn sm" data-act="guide-upload">⬆ Subir imagen</button>' + (opts.venueImage ? '<button class="btn sm" data-act="guide-venue">Usar la imagen del recinto</button>' : "") + '</div>';
        var h = '<div class="f"><label>Transparencia <span class="rangev">' + Math.round(g.opacity * 100) + '%</span></label><input type="range" min="0.05" max="1" step="0.05" data-gf="opacity" value="' + g.opacity + '"></div>';
        h += '<label class="check f"><input type="checkbox" data-gf="visible"' + (g.visible ? " checked" : "") + '> Mostrar el plano</label>';
        h += '<label class="check f"><input type="checkbox" data-gf="locked"' + (g.locked ? " checked" : "") + '> Bloquear (no se mueve al dibujar)</label>';
        h += '<div class="card"><b>Ajustar la escala</b><br>Haz clic en el centro de dos asientos vecinos del plano. El plano se agranda o achica para que tus filas coincidan con él.</div>';
        h += '<div class="actions"><button class="btn sm" data-act="calib">📏 Calibrar con dos asientos</button><button class="btn sm" data-act="guide-edit">' + (g.locked ? "Mover / escalar" : "Listo") + '</button><button class="btn sm" data-act="guide-upload">Cambiar imagen</button><button class="btn sm danger" data-act="guide-remove">Quitar</button></div>';
        return h;
    }
    function guidePanel() { return '<div class="kicker">Plano de fondo</div><h3>Imagen guía</h3>' + guideControls(); }
    function mapPanel() {
        var seats = doc.rows.reduce(function (t, r) { return t + liveSeats(r).length; }, 0) + doc.sections.reduce(function (t, s) { return t + (s.general ? +s.capacity || 0 : 0); }, 0);
        var h = '<div class="kicker">Mapa</div><h3>' + esc(doc.name) + '</h3>';
        h += '<div class="stats f"><div class="stat"><b>' + doc.sections.length + '</b><span>secciones</span></div><div class="stat"><b>' + seats + '</b><span>lugares</span></div></div>';
        h += '<div class="divider"></div><div class="flabel" style="margin-bottom:10px">Plano de fondo</div>' + guideControls();
        h += '<div class="divider"></div><div class="card"><b>Atajos</b><ul>' +
            '<li><span class="kbd">B</span> bloque de filas · <span class="kbd">F</span> una fila · <span class="kbd">M</span> mesas · <span class="kbd">N</span> fila de mesas</li>' +
            '<li><span class="kbd">R</span> sección rectangular · <span class="kbd">P</span> libre · <span class="kbd">A</span> aro o U</li>' +
            '<li>Fila seleccionada: arrastra <b>↔</b> en un extremo para alargarla o acortarla</li>' +
            '<li><span class="kbd">E</span> quitar asientos · <span class="kbd">O</span> escenario/objeto</li>' +
            '<li><span class="kbd">Espacio</span> + arrastrar para moverte · rueda para zoom</li>' +
            '<li><span class="kbd">Shift</span> al dibujar: sin ajuste de ángulo</li>' +
            '<li>Doble clic en un asiento: selecciona todo su bloque</li></ul></div>';
        if (opts.legacyUrl) h += '<div class="actions"><button class="btn sm" data-act="legacy">Abrir con el editor anterior</button></div>';
        return h;
    }

    var TOOLS = [
        ["select", "V", "Seleccionar y mover", '<path d="M5 3l14 8-6 1.5L10 19z" fill="currentColor"/>'],
        ["hand", "H", "Mover el lienzo", '<path d="M7 11V6a1.5 1.5 0 013 0v4m0-5a1.5 1.5 0 013 0v5m0-4a1.5 1.5 0 013 0v5m0-2a1.5 1.5 0 013 0v5a7 7 0 01-7 7h-1a6 6 0 01-5-3l-3-5a1.5 1.5 0 012.5-1.6L7 15" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>'],
        "-",
        ["rect", "R", "Sección rectangular", '<rect x="3.5" y="5.5" width="17" height="13" rx="1.5" fill="none" stroke="currentColor" stroke-width="1.8"/>'],
        ["poly", "P", "Sección libre (clic en cada esquina)", '<path d="M4 7l7-3 9 5-3 10H6z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><circle cx="4" cy="7" r="1.8" fill="currentColor"/><circle cx="11" cy="4" r="1.8" fill="currentColor"/><circle cx="20" cy="9" r="1.8" fill="currentColor"/>'],
        ["ring", "A", "Aro o U (arrastra desde el centro)", '<circle cx="12" cy="12" r="8.5" fill="none" stroke="currentColor" stroke-width="1.8"/><circle cx="12" cy="12" r="4.5" fill="none" stroke="currentColor" stroke-width="1.8"/>'],
        "-",
        ["block", "B", "Bloque de filas (arrastra y luego abre)", '<g fill="currentColor"><circle cx="5" cy="6" r="2"/><circle cx="10" cy="6" r="2"/><circle cx="15" cy="6" r="2"/><circle cx="20" cy="6" r="2"/><circle cx="5" cy="12" r="2"/><circle cx="10" cy="12" r="2"/><circle cx="15" cy="12" r="2"/><circle cx="20" cy="12" r="2"/><circle cx="5" cy="18" r="2"/><circle cx="10" cy="18" r="2"/><circle cx="15" cy="18" r="2"/><circle cx="20" cy="18" r="2"/></g>'],
        ["table", "M", "Mesas (clic para una, arrastra para varias)", '<circle cx="12" cy="12" r="4.2" fill="currentColor"/><g fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="12" cy="4" r="1.9"/><circle cx="12" cy="20" r="1.9"/><circle cx="4" cy="12" r="1.9"/><circle cx="20" cy="12" r="1.9"/><circle cx="6.3" cy="6.3" r="1.9"/><circle cx="17.7" cy="17.7" r="1.9"/><circle cx="17.7" cy="6.3" r="1.9"/><circle cx="6.3" cy="17.7" r="1.9"/></g>'],
        ["tablerow", "N", "Fila de mesas (arrastra, o clic en cada quiebre para hacerla en V o con ángulos)", '<g fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="4" cy="6" r="2.6"/><circle cx="9" cy="12" r="2.6"/><circle cx="14" cy="18" r="2.6"/><circle cx="20" cy="12" r="2.6"/></g><path d="M4 6l5 6 5 6 6-6" fill="none" stroke="currentColor" stroke-width="1" stroke-dasharray="1.5 1.5"/>'],
        ["row", "F", "Una fila (arrastra o haz clic en cada quiebre)", '<g fill="none" stroke="currentColor" stroke-width="1.7"><circle cx="4" cy="5" r="2"/><circle cx="7.5" cy="9" r="2"/><circle cx="11" cy="13" r="2"/><circle cx="15.5" cy="13" r="2"/><circle cx="20" cy="13" r="2"/></g>'],
        ["erase", "E", "Quitar / devolver asientos (pasillos)", '<g fill="none" stroke="currentColor" stroke-width="1.7"><circle cx="5" cy="12" r="2.2"/><circle cx="19" cy="12" r="2.2"/><circle cx="12" cy="12" r="2.2" stroke-dasharray="2 1.5"/></g><path d="M9 19l6-14" stroke="currentColor" stroke-width="1.7"/>'],
        "-",
        ["object", "O", "Escenario u objeto", '<rect x="3" y="13" width="18" height="7" rx="1" fill="currentColor"/><path d="M6 10h12M8 7h8" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>'],
        ["guide", "I", "Plano de fondo", '<rect x="3" y="4.5" width="18" height="15" rx="2" fill="none" stroke="currentColor" stroke-width="1.7"/><path d="M3 16l5-5 4 4 3-3 6 6" fill="none" stroke="currentColor" stroke-width="1.7"/><circle cx="16" cy="9" r="1.6" fill="currentColor"/>']
    ];
    function renderRail() {
        $("#rail").innerHTML = TOOLS.map(function (t) {
            if (t === "-") return "<hr>";
            var on = tool === t[0] || (t[0] === "guide" && (sel.kind === "guide" || tool === "calib"));
            return '<button class="tool' + (on ? " on" : "") + '" data-tool="' + t[0] + '" aria-label="' + t[2] + '"><svg viewBox="0 0 24 24">' + t[3] + '</svg><span class="tip">' + t[2] + '<kbd>' + t[1] + '</kbd></span></button>';
        }).join("");
    }
    function renderTop() {
        $("#undo").disabled = !past.length; $("#redo").disabled = !future.length;
        $("#nums").classList.toggle("on", showNums);
        $("#pv").classList.toggle("on", preview);
        $("#ttl").textContent = opts.title || doc.name;
        $("#subttl").textContent = opts.subtitle || "";
        $("#save").textContent = isDirty() ? "Guardar •" : "Guardar";
        $("#save").disabled = saving || !!loadError;
        $("#savecopy").disabled = saving || !!loadError;
    }
    function renderHint() {
        var t = "", o = "";
        var pitchOpts = 'Asientos cada <input type="number" min="10" max="60" data-opt="pitch" value="' + opt.pitch + '"> px';
        if (preview) t = "Pasa el mouse por los asientos para ver zona y precio.";
        else if (tool === "row") {
            t = !draft ? "<b>Arrastra</b> para dibujar una fila. O haz <b>clic</b> en el inicio y en cada quiebre; <b>doble clic</b> o <kbd>Enter</kbd> para terminar."
                : "Clic para agregar un quiebre · <b>doble clic</b> o <kbd>Enter</kbd> para terminar · <kbd>Esc</kbd> cancela · <kbd>Shift</kbd> ángulo libre";
            o = pitchOpts;
        } else if (tool === "block") {
            t = !draft ? "<b>Arrastra</b> para dibujar la primera fila del bloque."
                : draft.phase === 2 ? "Mueve el mouse para <b>agregar filas</b> y haz <b>clic</b> para terminar. <kbd>Esc</kbd> cancela." : "Suelta para fijar la primera fila.";
            o = pitchOpts + ' · Filas cada <input type="number" min="14" max="90" data-opt="gap" value="' + opt.gap + '"> px';
        } else if (tool === "table" || tool === "tablerow") {
            if (tool === "table") t = !draft ? "<b>Clic</b> para poner una mesa o <b>arrastra</b> para poner varias en línea."
                : draft.phase === 2 ? "Mueve el mouse para <b>agregar más renglones de mesas</b> y haz <b>clic</b> para terminar. <kbd>Esc</kbd> cancela." : "Suelta para fijar la línea de mesas.";
            else t = !draft ? "<b>Arrastra</b> para una fila recta, o <b>clic</b> en cada quiebre (en V o con ángulos); <b>doble clic</b> o <kbd>Enter</kbd> termina."
                : "Clic para agregar un quiebre · <b>doble clic</b> o <kbd>Enter</kbd> para terminar · <kbd>Retroceso</kbd> quita el último · <kbd>Shift</kbd> ángulo libre · <kbd>Esc</kbd> cancela";
            o = 'Sillas por mesa <input type="number" min="2" max="40" data-opt="chairs" value="' + opt.chairs + '"> · ' +
                '<select data-topt="tshape" style="border:1px solid var(--line);border-radius:6px;padding:2px 4px"><option value="round"' + (opt.tshape === "round" ? " selected" : "") + '>Redonda</option><option value="rect"' + (opt.tshape === "rect" ? " selected" : "") + '>Rectangular</option></select> · ' +
                '<select data-topt="tsale" style="border:1px solid var(--line);border-radius:6px;padding:2px 4px"><option value="seat"' + (opt.tsale === "seat" ? " selected" : "") + '>Venta por silla</option><option value="table"' + (opt.tsale === "table" ? " selected" : "") + '>Mesa completa</option></select>';
        } else if (tool === "rect") t = "<b>Arrastra</b> para dibujar una sección rectangular. Luego puedes mover sus puntos o agregar más.";
        else if (tool === "poly") t = !draft ? "Haz <b>clic</b> en cada esquina de la sección." : "Clic en el primer punto, <b>doble clic</b> o <kbd>Enter</kbd> para cerrar · <kbd>Retroceso</kbd> quita el último punto · <kbd>Esc</kbd> cancela";
        else if (tool === "ring") t = !draft ? "<b>Arrastra desde el centro</b> para dibujar un aro (como ORO o PLATA alrededor del escenario). <kbd>Shift</kbd> para hacerlo ovalado." : "Suelta para crear el aro · <kbd>Shift</kbd> ovalado · <kbd>Esc</kbd> cancela";
        else if (tool === "erase") t = "<b>Clic o arrastra</b> sobre los asientos para quitarlos (pasillos, columnas). Pasa otra vez para devolverlos.";
        else if (tool === "object") t = "<b>Arrastra</b> para dibujar el escenario u otro objeto que no se vende.";
        else if (tool === "calib") t = !draft || !draft.pts.length ? "Haz clic en el <b>centro de un asiento</b> del plano." : "Ahora haz clic en el centro del <b>asiento vecino</b>.";
        else if (tool === "hand") t = "Arrastra para moverte por el mapa. Rueda del mouse para acercar o alejar.";
        else if (sel.kind === "rows" && selRows().every(function (x) { return x.table; })) t = "Arrastra la mesa para moverla · cambia sus sillas, forma y venta a la derecha · <kbd>Supr</kbd> elimina";
        else if (sel.kind === "rows") t = "Arrastra los asientos para mover las filas · <b>↔ en los extremos</b> para agregar o quitar asientos · rombo naranja para curvar · <kbd>Supr</kbd> elimina";
        else if (sel.kind === "section" && sel.ids.length === 1 && section(sel.ids[0]) && section(sel.ids[0]).ring) t = "Cuadro azul: agrandar todo · puntos blancos: ancho y alto · punto verde: grosor · rombo naranja: abrir en U · arrastra el área para moverla";
        else if (sel.kind === "section") t = "Arrastra los puntos para cambiar la forma · los puntos pequeños agregan esquinas · arrastra el área para moverla con sus asientos";
        else t = "Clic para seleccionar · arrastra en un espacio vacío para seleccionar varias filas · <kbd>Espacio</kbd> + arrastrar para moverte";
        $("#hint").innerHTML = t;
        $("#opts").innerHTML = o;
    }
    function renderEmpty() {
        if (loadError && !preview) {
            $("#empty").innerHTML = '<div class="blocked"><h2>No se pudo abrir este mapa</h2><p>' + esc(loadError) + '</p><div class="actions">' +
                (opts.legacyUrl ? '<button class="btn primary" data-act="legacy">Abrir con el editor anterior</button>' : "") +
                '<button class="btn" data-act="open-xml">Abrir otro XML</button></div><p style="margin:12px 0 0;font-size:12px">Para no perder el mapa guardado, aquí no se puede guardar.</p></div>';
            return;
        }
        var show = !doc.rows.length && !doc.sections.length && !doc.objects.length && !doc.guide && !preview && !draft && tool === "select";
        $("#empty").innerHTML = !show ? "" : '<div class="box"><h2>Arma tu mapa en 3 pasos</h2><p class="lead">No necesitas escribir coordenadas: todo se dibuja con el mouse.</p>' +
            '<div class="step"><div class="n">↥</div><div><b>¿Ya tienes un mapa?</b><span>Abre el XML de un formato existente para revisarlo o editarlo.</span><div class="actions"><button class="btn sm" data-act="open-xml">📂 Abrir XML</button></div></div></div>' +
            '<div class="step"><div class="n">1</div><div><b>Pon el plano del recinto de fondo</b><span>Opcional. Te sirve para calcar secciones y filas.</span><div class="actions"><button class="btn sm" data-act="guide-upload">⬆ Subir imagen</button>' +
            (opts.venueImage ? '<button class="btn sm" data-act="guide-venue">Usar la imagen del recinto</button>' : "") + '</div></div></div>' +
            '<div class="step"><div class="n">2</div><div><b>Dibuja las secciones</b><span>Arrastra un rectángulo con <span class="kbd">R</span> y ajusta sus puntos, o marca cada esquina con <span class="kbd">P</span>.</span></div></div>' +
            '<div class="step"><div class="n">3</div><div><b>Dibuja las filas y configúralas</b><span>Con <span class="kbd">B</span> arrastra una fila y abre el bloque. Letras y números se ponen solos; después eliges zona, numeración y etiquetas.</span><div class="actions"><button class="btn sm primary" data-act="tool-block">Empezar a dibujar</button></div></div></div></div>';
    }

    /* ---------- acciones ---------- */
    function setTool(t) {
        if (t === "guide") { if (!doc.guide) { $("#file").click(); return; } sel = {kind: "guide", ids: []}; tool = "select"; draft = null; render(); return; }
        tool = t; draft = null; guidesUI = []; render();
    }
    function select(kind, ids) { sel = {kind: kind, ids: ids || []}; render(); }
    function toast(msg, action, fn) {
        var el = $("#toast"); $("#toastmsg").textContent = msg;
        var b = $("#toastbtn"); b.style.display = action ? "" : "none"; b.textContent = action || ""; b.onclick = function () { el.classList.remove("show"); fn && fn(); };
        el.classList.add("show"); clearTimeout(toast.t); toast.t = setTimeout(function () { el.classList.remove("show"); }, 4200);
    }
    function orderRows(rows) {
        if (rows.length < 2) return rows.slice();
        var d = rowDir(rows[0]), nx = -d.uy, ny = d.ux;
        return rows.slice().sort(function (a, b) { var ca = center(a.path), cb = center(b.path); return (ca.x * nx + ca.y * ny) - (cb.x * nx + cb.y * ny); });
    }
    function rowGap(rows) {
        var o = orderRows(rows); if (o.length < 2) return opt.gap;
        var d = rowDir(o[0]), nx = -d.uy, ny = d.ux, pr = function (r) { var c = center(r.path); return c.x * nx + c.y * ny; };
        return Math.abs(pr(o[o.length - 1]) - pr(o[0])) / (o.length - 1);
    }
    function setGap(rows, gap) {
        var o = orderRows(rows), d = rowDir(o[0]), nx = -d.uy, ny = d.ux, pr = function (r) { var c = center(r.path); return c.x * nx + c.y * ny; }, base = pr(o[0]);
        o.forEach(function (r, j) { var delta = base + j * gap - pr(r); r.path = r.path.map(function (p) { return {x: p.x + nx * delta, y: p.y + ny * delta}; }); });
    }
    function setPitch(rows, p) {
        rows.forEach(function (r) { if (r.table) return; var f = p / r.pitch, c = center(r.path); r.path = r.path.map(function (q) { return {x: c.x + (q.x - c.x) * f, y: c.y + (q.y - c.y) * f}; }); r.curve *= f; r.pitch = p; });
    }
    var resizeSide = "last";
    function rowLen(r) {
        if (!r.exact && r.path.length === 2 && r.curve) { var g = arcGeom(r.path[0], r.path[1], r.curve); if (g) return g.len; }
        return pathLen(r.path);
    }
    function firstIsStart(r) {
        var a = r.path[0], b = r.path[r.path.length - 1];
        return Math.abs(b.x - a.x) >= Math.abs(b.y - a.y) ? a.x <= b.x : a.y <= b.y;
    }
    function flipRow(r, n) {
        r.path.reverse(); if (!r.exact) r.curve = -r.curve;
        r.removed = r.removed.map(function (i) { return n - 1 - i; });
        if (r.imported) { var o = {}; Object.keys(r.imported).forEach(function (k) { o[n - 1 - k] = r.imported[k]; }); r.imported = o; }
    }
    function trimEnd(path, amount) {
        var p = path.slice();
        while (p.length > 2 && amount > 0) {
            var d = dist(p[p.length - 2], p[p.length - 1]);
            if (d > amount) break;
            amount -= d; p.pop();
        }
        var a = p[p.length - 2], b = p[p.length - 1], L = dist(a, b) || 1, t = Math.max(0, (L - amount) / L);
        p[p.length - 1] = {x: a.x + (b.x - a.x) * t, y: a.y + (b.y - a.y) * t};
        return p;
    }
    function resizeRow(r, delta, atStart) {
        var n = rowPoints(r).length, m = Math.max(1, n + delta);
        if (m === n) return false;
        if (atStart) flipRow(r, n);
        var a = r.path[0], last = r.path[r.path.length - 1], prev = r.path[r.path.length - 2] || a;
        if (r.exact) {
            if (m < n) r.path = r.path.slice(0, Math.max(2, m));
            else {
                var v = dist(prev, last) > 0.5 ? {x: last.x - prev.x, y: last.y - prev.y} : {x: r.pitch, y: 0};
                for (var k = 1; k <= m - n; k++) r.path.push({x: last.x + v.x * k, y: last.y + v.y * k});
            }
            if (m === 1) { r.exact = false; r.path = [r.path[0], {x: r.path[0].x, y: r.path[0].y}]; }
        } else if (r.path.length === 2) {
            if (n === 1 || dist(a, last) < 0.5) r.path = [a, {x: a.x + (atStart ? -1 : 1) * r.pitch * (m - 1), y: a.y}];
            else { var f = (m - 1) / (n - 1); r.path = [a, {x: a.x + (last.x - a.x) * f, y: a.y + (last.y - a.y) * f}]; r.curve *= f; }
        } else {
            var step = rowLen(r) / Math.max(1, n - 1);
            if (m > n) { var sl = dist(prev, last) || 1, e = step * (m - n); r.path[r.path.length - 1] = {x: last.x + (last.x - prev.x) / sl * e, y: last.y + (last.y - prev.y) / sl * e}; }
            else r.path = trimEnd(r.path, step * (n - m));
        }
        if (!r.exact && m > 1 && rowPoints(r).length !== m) r.pitch = rowLen(r) / (m - 1);
        r.removed = r.removed.filter(function (i) { return i < m; });
        if (r.imported) {
            Object.keys(r.imported).forEach(function (k) { if (+k >= m) delete r.imported[k]; });
            var suf = function (i) { var id = r.imported[i]; return id && id.indexOf(r.label) === 0 && /^\d+$/.test(id.slice(r.label.length)) ? +id.slice(r.label.length) : null; };
            var s1 = suf(n - 1), s0 = suf(n - 2), st = s1 != null && s0 != null && s1 !== s0 ? s1 - s0 : 1, used = {}, top = 0;
            Object.keys(r.imported).forEach(function (k) { var v = suf(k); if (v != null) { used[v] = 1; top = Math.max(top, v); } });
            for (var j = n; j < m; j++) {
                var c = s1 != null ? s1 + st * (j - n + 1) : 0;
                if (!(c > 0) || used[c]) c = ++top;
                used[c] = 1; top = Math.max(top, c);
                r.imported[j] = r.label + c;
            }
        }
        if (atStart) flipRow(r, m);
        return true;
    }
    function resizeRows(rows, target, side, absolute) {
        var changed = 0;
        rows.forEach(function (r) {
            if (r.table) return;
            var delta = absolute ? target - rowPoints(r).length : target;
            if (r.fromXml && !r.imported) { var ids = {}; rowSeats(r).forEach(function (s) { if (!s.off) ids[s.i] = s.id; }); r.imported = ids; }
            if (resizeRow(r, delta, (side === "first") === firstIsStart(r))) { placeRow(r); changed++; }
            if (r.fromXml && r.imported) adoptNumbering(r);
        });
        return changed;
    }
    function rotateRows(rows, deg) {
        var all = []; rows.forEach(function (r) { all = all.concat(r.path); });
        var c = center(all), a = deg * Math.PI / 180;
        rows.forEach(function (r) { r.path = r.path.map(function (p) { return rot(p, c, a); }); });
    }
    function frameAround(rows) {
        var d = rowDir(rows[0]), ang = Math.atan2(d.uy, d.ux), o = {x: 0, y: 0}, pts = [];
        rows.forEach(function (r) { rowSeats(r).forEach(function (s) { pts.push(rot(s, o, -ang)); }); });
        var b = bbox(pts), padX = Math.max.apply(null, rows.map(function (r) { return r.labels === "none" ? SEAT_R + 8 : r.pitch * 1.6; })), padY = SEAT_R + 10;
        return [{x: b.x1 - padX, y: b.y1 - padY}, {x: b.x2 + padX, y: b.y1 - padY}, {x: b.x2 + padX, y: b.y2 + padY}, {x: b.x1 - padX, y: b.y2 + padY}]
            .map(function (p) { var q = rot(p, o, ang); return {x: Math.round(q.x), y: Math.round(q.y)}; });
    }
    function wrapRows() {
        var rows = selRows(); if (!rows.length) return;
        var zs = rows.map(effZone), common = zs.every(function (z) { return z === zs[0]; }) ? zs[0] : null;
        var sc = newSection(frameAround(rows), {zoneId: common});
        doc.sections.push(sc);
        rows.forEach(function (r) { r.sectionId = sc.id; if (r.zoneId === common) r.zoneId = null; });
        sel = {kind: "section", ids: [sc.id]};
        commit();
        toast("Sección creada. Ponle nombre y zona en el panel de la derecha.");
    }
    function del() {
        if (sel.kind === "rows") { doc.rows = doc.rows.filter(function (r) { return sel.ids.indexOf(r.id) < 0; }); }
        else if (sel.kind === "section") {
            var id = sel.ids[0]; doc.sections = doc.sections.filter(function (s) { return s.id !== id; });
            doc.rows = doc.rows.filter(function (r) { return r.sectionId !== id; });
        } else if (sel.kind === "object") doc.objects = doc.objects.filter(function (o) { return sel.ids.indexOf(o.id) < 0; });
        else return;
        sel = {kind: null, ids: []};
        commit();
        toast("Eliminado.", "Deshacer", undo);
    }
    function dup() {
        var off = 40;
        if (sel.kind === "rows") {
            var rows = selRows().map(clone), blk = uid("b");
            var tn = nextTableNum();
            rows.forEach(function (r) { r.id = uid("r"); r.blockId = blk; if (r.table) { r.label = "M" + tn++; delete r.imported; delete r.fromXml; } r.path = r.path.map(function (p) { return {x: p.x + off, y: p.y + off}; }); placeRow(r); doc.rows.push(r); });
            sel = {kind: "rows", ids: rows.map(function (r) { return r.id; })};
        } else if (sel.kind === "section") {
            var s0 = section(sel.ids[0]), s = clone(s0); s.id = uid("s"); s.name = s0.name + " (copia)";
            s.points = s.points.map(function (p) { return {x: p.x + off, y: p.y + off}; }); if (s.ring) { s.ring.cx += off; s.ring.cy += off; } doc.sections.push(s);
            var stn = nextTableNum();
            doc.rows.filter(function (r) { return r.sectionId === s0.id; }).forEach(function (r0) { var r = clone(r0); r.id = uid("r"); if (r.table) { r.label = "M" + stn++; delete r.imported; delete r.fromXml; } r.sectionId = s.id; r.path = r.path.map(function (p) { return {x: p.x + off, y: p.y + off}; }); doc.rows.push(r); });
            sel = {kind: "section", ids: [s.id]};
        } else if (sel.kind === "object") {
            var o = clone(obj(sel.ids[0])); o.id = uid("o"); o.x += off; o.y += off; if (o.points) o.points = o.points.map(function (p) { return {x: p.x + off, y: p.y + off}; }); doc.objects.push(o); sel = {kind: "object", ids: [o.id]};
        } else return;
        commit();
    }
    function nudge(dx, dy) {
        if (sel.kind === "rows") selRows().forEach(function (r) { r.path = r.path.map(function (p) { return {x: p.x + dx, y: p.y + dy}; }); });
        else if (sel.kind === "section") { var s = section(sel.ids[0]); s.points = s.points.map(function (p) { return {x: p.x + dx, y: p.y + dy}; }); if (s.ring) { s.ring.cx += dx; s.ring.cy += dy; } doc.rows.forEach(function (r) { if (r.sectionId === s.id) r.path = r.path.map(function (p) { return {x: p.x + dx, y: p.y + dy}; }); }); }
        else if (sel.kind === "object") { var o = obj(sel.ids[0]); o.x += dx; o.y += dy; if (o.points) o.points = o.points.map(function (p) { return {x: p.x + dx, y: p.y + dy}; }); }
        else return;
        commit();
    }
    function loadGuide(src, scale, remote) {
        var img = new Image();
        img.onload = function () {
            guideSrc = src;
            var w = img.naturalWidth * (scale || 1), h = img.naturalHeight * (scale || 1);
            doc.guide = {x: 0, y: 0, w: w, h: h, opacity: 0.4, locked: false, visible: true, src: remote ? src : null};
            doc.width = Math.max(doc.width, Math.ceil(w)); doc.height = Math.max(doc.height, Math.ceil(h));
            sel = {kind: "guide", ids: []};
            commit(); fit();
            toast(remote ? "Plano listo. Calibra la escala con dos asientos o bloquéalo y empieza a dibujar." : "Plano listo. Solo se ve en esta sesión: no se guarda con el mapa.");
        };
        img.onerror = function () { toast("No se pudo cargar la imagen."); };
        img.src = src;
    }
    function guideFromFile(file) {
        if (opts.uploadGuide) {
            toast("Subiendo la imagen…");
            Promise.resolve(opts.uploadGuide(file)).then(function (url) {
                if (!url) throw new Error("No se pudo subir la imagen.");
                loadGuide(url, 1, true);
            }).catch(function (e) { toast((e && e.message) || "No se pudo subir la imagen."); });
            return;
        }
        var rd = new FileReader();
        rd.onload = function () { loadGuide(rd.result, 1, false); };
        rd.readAsDataURL(file);
    }

    /* ---------- puntero ---------- */
    function toWorld(e) { var r = svg.getBoundingClientRect(); return {x: (e.clientX - r.left - view.tx) / view.k, y: (e.clientY - r.top - view.ty) / view.k}; }
    svg.addEventListener("contextmenu", function (e) { e.preventDefault(); });
    svg.addEventListener("pointerdown", function (e) {
        var w = toWorld(e), now = Date.now();
        var dbl = now - lastDown.t < 380 && Math.hypot(e.clientX - lastDown.x, e.clientY - lastDown.y) < 6;
        lastDown = {t: now, x: e.clientX, y: e.clientY};
        hideTip();
        if (e.button === 1 || e.button === 2 || spaceDown || tool === "hand") { gest = {t: "pan", sx: e.clientX, sy: e.clientY, tx: view.tx, ty: view.ty}; renderCanvas(); return; }
        if (e.button !== 0 || preview) return;
        var hEl = e.target.closest ? e.target.closest("[data-h]") : null, H = hEl ? hEl.dataset : {};
        if (tool === "select") return downSelect(e, w, H, dbl);
        if (tool === "row") return downRow(e, w, dbl);
        if (tool === "block") return downBlock(e, w);
        if (tool === "table") return downTable(e, w);
        if (tool === "tablerow") return downTableRow(e, w, dbl);
        if (tool === "rect" || tool === "object") { var a = snapXY(w, cands()); draft = {t: tool, a: {x: a.x, y: a.y}, b: {x: a.x, y: a.y}}; gest = {t: "box", c: cands()}; renderCanvas(); return; }
        if (tool === "poly") return downPoly(w, dbl, e);
        if (tool === "ring") { var rc = snapXY(w, cands()); draft = {t: "ring", c: {x: Math.round(rc.x), y: Math.round(rc.y)}, cur: {x: rc.x, y: rc.y}, oval: e.shiftKey}; gest = {t: "ringdraw"}; renderCanvas(); renderHint(); return; }
        if (tool === "erase") return downErase(H);
        if (tool === "calib") return downCalib(w);
    });
    function downSelect(e, w, H, dbl) {
        if (H.h === "vtx" && dbl) {
            var s0 = section(H.id); if (s0.points.length > 3) { s0.points.splice(+H.i, 1); commit(); } return;
        }
        if (H.h === "vtx") { gest = {t: "vtx", id: H.id, i: +H.i, c: cands({section: H.id})}; return; }
        if (H.h === "mid") { var sm = section(H.id); sm.points.splice(+H.i + 1, 0, {x: w.x, y: w.y}); gest = {t: "vtx", id: H.id, i: +H.i + 1, c: cands({section: H.id})}; renderCanvas(); return; }
        if (H.h === "curve") { gest = {t: "curve", row: H.row}; return; }
        if (/^ring/.test(H.h || "")) { var rs = section(H.id); gest = {t: H.h, id: H.id, orig: clone(rs.ring), hp: ringHandlePoints(rs.ring)}; return; }
        if (H.h === "end") {
            var er = row(H.row), atS = H.start === "1", end = rowEnds(er)[atS ? 0 : 1], n0 = rowPoints(er).length;
            var orig = {}; selRows().forEach(function (x) { orig[x.id] = clone(x); });
            gest = {t: "rowend", row: er.id, side: atS === firstIsStart(er) ? "first" : "last", p: w, dir: end.t, step: n0 > 1 ? rowLen(er) / (n0 - 1) : er.pitch, n0: n0, orig: orig, delta: 0};
            return;
        }
        if (H.h === "guidesize") { gest = {t: "guidesize", g: clone(doc.guide)}; return; }
        if (H.h === "objsize") { gest = {t: "objsize", id: H.id, orig: clone(obj(H.id))}; return; }
        if (H.h === "ovtx" && dbl) { var od = obj(H.id); if (od.points.length > 3) { od.points.splice(+H.i, 1); syncObjBox(od); commit(); } return; }
        if (H.h === "ovtx") { gest = {t: "ovtx", id: H.id, i: +H.i, c: cands({object: H.id})}; return; }
        if (H.h === "omid") { var om = obj(H.id); om.points.splice(+H.i + 1, 0, {x: Math.round(w.x), y: Math.round(w.y)}); gest = {t: "ovtx", id: H.id, i: +H.i + 1, c: cands({object: H.id})}; renderCanvas(); return; }
        if (H.h === "guide") { if (sel.kind !== "guide") select("guide"); gest = {t: "move", kind: "guide", start: w, orig: clone(doc.guide), moved: false}; return; }
        if (H.h === "tbl") H = {h: "seat", row: H.row, i: "0"};
        if (H.h === "seat") {
            var r = row(H.row);
            if (dbl && r.blockId) { select("rows", doc.rows.filter(function (x) { return x.blockId === r.blockId; }).map(function (x) { return x.id; })); return; }
            var inSel = sel.kind === "rows" && sel.ids.indexOf(r.id) >= 0;
            if (e.shiftKey) {
                if (sel.kind !== "rows") sel = {kind: "rows", ids: []};
                if (inSel) { sel.ids = sel.ids.filter(function (x) { return x !== r.id; }); render(); return; }
                sel.ids.push(r.id); render();
            } else if (!inSel) select("rows", [r.id]);
            var st = rowSeats(r)[+H.i];
            gest = {t: "move", kind: "rows", start: w, grab: {x: st.x, y: st.y}, orig: selRows().map(function (x) { return {id: x.id, path: clone(x.path)}; }), c: cands({rows: sel.ids}), moved: false};
            return;
        }
        if (H.h === "sec") {
            var sc = section(H.id);
            if (!(sel.kind === "section" && sel.ids[0] === sc.id)) select("section", [sc.id]);
            gest = {t: "move", kind: "section", start: w, grab: sc.points[0], orig: {pts: clone(sc.points), ring: sc.ring ? clone(sc.ring) : null, rows: doc.rows.filter(function (x) { return x.sectionId === sc.id; }).map(function (x) { return {id: x.id, path: clone(x.path)}; })}, c: cands({section: sc.id}), moved: false};
            return;
        }
        if (H.h === "obj") {
            var o = obj(H.id); if (!(sel.kind === "object" && sel.ids[0] === o.id)) select("object", [o.id]);
            gest = {t: "move", kind: "object", start: w, grab: {x: o.x, y: o.y}, orig: {x: o.x, y: o.y, pts: o.points ? clone(o.points) : null}, c: cands({object: o.id}), moved: false};
            return;
        }
        gest = {t: "marquee", a: w, b: w, add: e.shiftKey};
    }
    function downRow(e, w, dbl) {
        if (!draft) {
            var a = snapXY(w, cands());
            draft = {t: "row", pts: [{x: a.x, y: a.y}], cur: {x: a.x, y: a.y}, c: cands()};
            guidesUI = alignLines(a);
            gest = {t: "rowfirst", sx: e.clientX, sy: e.clientY, moved: false};
            renderCanvas(); renderHint(); return;
        }
        if (dbl) { finishRow(); return; }
        var last = draft.pts[draft.pts.length - 1];
        if (dist(last, draft.cur) > 1) draft.pts.push(draft.cur);
        renderCanvas();
    }
    function finishRow() {
        var pts = draft.pts.filter(function (p, i, arr) { return i === 0 || dist(p, arr[i - 1]) > 1; });
        draft = null; guidesUI = [];
        if (pts.length < 2) { render(); return; }
        var r = newRow(pts);
        placeRow(r); r.label = nextFreeLabel(r.sectionId);
        doc.rows.push(r);
        sel = {kind: "rows", ids: [r.id]};
        commit();
    }
    function downTable(e, w) {
        if (!draft) {
            var a = snapXY(w, cands());
            draft = {t: "table", phase: 1, a: {x: a.x, y: a.y}, b: {x: a.x, y: a.y}, count: 1, sign: 1, c: cands()};
            guidesUI = alignLines(a);
            gest = {t: "table1"}; renderCanvas(); renderHint(); return;
        }
        if (draft.phase === 2) finishTables();
    }
    function finishTables() {
        var d = draft; draft = null; guidesUI = [];
        var grid = tableGrid(d), num = nextTableNum(), blk = uid("b"), made = [];
        grid.centers.forEach(function (c) {
            var r = newTable(c, num++, grid.ang, {blockId: blk});
            placeRow(r); doc.rows.push(r); made.push(r.id);
        });
        sel = {kind: "rows", ids: made};
        commit();
        var first = row(made[0]), last = row(made[made.length - 1]);
        toast(made.length === 1 ? "Mesa " + first.label + " creada con " + first.path.length + " sillas. Cambia sillas, forma o zona a la derecha." :
            made.length + " mesas creadas (" + first.label + "–" + last.label + "). Elige la zona a la derecha.");
    }
    function downTableRow(e, w, dbl) {
        if (!draft) {
            var a = snapXY(w, cands());
            draft = {t: "tablerow", pts: [{x: a.x, y: a.y}], cur: {x: a.x, y: a.y}, c: cands()};
            guidesUI = alignLines(a);
            gest = {t: "tablerowfirst", sx: e.clientX, sy: e.clientY, moved: false};
            renderCanvas(); renderHint(); return;
        }
        if (dbl) { finishTableRow(); return; }
        var last = draft.pts[draft.pts.length - 1];
        if (dist(last, draft.cur) > 1) draft.pts.push(draft.cur);
        renderCanvas();
    }
    function finishTableRow() {
        var pts = draft.pts.concat(dist(draft.cur, draft.pts[draft.pts.length - 1]) > 1 && draft.dragged ? [draft.cur] : []);
        draft = null; guidesUI = [];
        var centers = tablePathCenters(pts), num = nextTableNum(), blk = uid("b"), made = [];
        centers.forEach(function (tc) { var r = newTable(tc.c, num++, tc.ang, {blockId: blk}); placeRow(r); doc.rows.push(r); made.push(r.id); });
        sel = {kind: "rows", ids: made};
        commit();
        var first = row(made[0]), lastT = row(made[made.length - 1]);
        toast(made.length === 1 ? "Mesa " + first.label + " creada." : made.length + " mesas creadas en fila (" + first.label + "–" + lastT.label + "). Elige la zona a la derecha.");
    }
    function downBlock(e, w) {
        if (!draft) {
            var a = snapXY(w, cands());
            draft = {t: "block", phase: 1, a: {x: a.x, y: a.y}, b: {x: a.x, y: a.y}, count: 1, sign: 1, c: cands()};
            guidesUI = alignLines(a);
            gest = {t: "block1"}; renderCanvas(); renderHint(); return;
        }
        if (draft.phase === 2) finishBlock();
    }
    function finishBlock() {
        var d = draft; draft = null; guidesUI = [];
        var L = dist(d.a, d.b); if (L < 1) { render(); return; }
        var ux = (d.b.x - d.a.x) / L, uy = (d.b.y - d.a.y) / L, nx = -uy * d.sign, ny = ux * d.sign, blk = uid("b"), made = [];
        var first = newRow([d.a, d.b]); placeRow(first);
        var labels = labelSeq(nextFreeLabel(first.sectionId), d.count);
        for (var j = 0; j < d.count; j++) {
            var o = {x: nx * opt.gap * j, y: ny * opt.gap * j};
            var r = newRow([{x: d.a.x + o.x, y: d.a.y + o.y}, {x: d.b.x + o.x, y: d.b.y + o.y}], {blockId: blk, label: labels[j]});
            placeRow(r); doc.rows.push(r); made.push(r.id);
        }
        sel = {kind: "rows", ids: made};
        commit();
        toast(d.count + " filas creadas (" + labels[0] + (d.count > 1 ? "–" + labels[labels.length - 1] : "") + "). Ahora elige la zona y la numeración a la derecha.");
    }
    function downPoly(w, dbl, e) {
        var p = snapXY(w, cands());
        if (!draft) { draft = {t: "poly", pts: [{x: p.x, y: p.y}], cur: {x: p.x, y: p.y}}; renderCanvas(); renderHint(); return; }
        if (draft.pts.length >= 3 && (dbl || dist(draft.cur, draft.pts[0]) < 10 / view.k)) { finishPoly(); return; }
        draft.pts.push({x: draft.cur.x, y: draft.cur.y}); renderCanvas();
    }
    function finishPoly() {
        var pts = draft.pts.filter(function (p, i, arr) { return i === 0 || dist(p, arr[i - 1]) > 1; });
        draft = null; guidesUI = [];
        if (pts.length < 3) { render(); return; }
        addSection(pts.map(function (p) { return {x: Math.round(p.x), y: Math.round(p.y)}; }));
    }
    function addSection(points, extra, msg) {
        var sc = newSection(points, extra);
        doc.sections.push(sc);
        doc.rows.forEach(function (r) { if (!r.sectionId && inPoly(center(rowPoints(r)), points)) r.sectionId = sc.id; });
        sel = {kind: "section", ids: [sc.id]}; tool = "select";
        commit();
        toast(msg || "Sección creada. Mueve sus puntos para darle forma o dibuja sus filas con B.");
    }
    function downErase(H) {
        if (H.h !== "seat") { gest = {t: "erase", mode: null, done: {}}; return; }
        var r = row(H.row), i = +H.i;
        gest = {t: "erase", mode: r.removed.indexOf(i) >= 0 ? "on" : "off", done: {}};
        applyErase(r, i);
    }
    function applyErase(r, i) {
        if (r.table) { if (!gest.warned) { gest.warned = true; toast("Para quitar sillas de una mesa cambia sus sillas en el panel de la derecha."); } return; }
        var key = r.id + ":" + i; if (gest.done[key]) return; gest.done[key] = 1;
        var has = r.removed.indexOf(i) >= 0;
        if (gest.mode === "off" && !has) r.removed.push(i);
        if (gest.mode === "on" && has) r.removed = r.removed.filter(function (x) { return x !== i; });
        renderCanvas();
    }
    function downCalib(w) {
        if (!draft) { draft = {t: "calib", pts: [w], cur: w}; renderCanvas(); renderHint(); return; }
        var a = draft.pts[0], d = dist(a, w);
        draft = null;
        if (d < 2) { tool = "select"; render(); return; }
        var f = opt.pitch / d, g = doc.guide;
        g.x = a.x + (g.x - a.x) * f; g.y = a.y + (g.y - a.y) * f; g.w *= f; g.h *= f;
        doc.width = Math.max(doc.width, Math.ceil(g.x + g.w)); doc.height = Math.max(doc.height, Math.ceil(g.y + g.h));
        tool = "select"; sel = {kind: "guide", ids: []};
        commit();
        toast("Plano ajustado: ahora sus asientos miden lo mismo que los que dibujes.");
    }

    on(window, "pointermove", function (e) {
        var w = toWorld(e);
        if (!gest) {
            if (draft && (draft.t === "row" || draft.t === "tablerow" || draft.t === "poly" || draft.t === "calib" || ((draft.t === "block" || draft.t === "table") && draft.phase === 2))) { updateDraft(w, e); return; }
            var mt = evTarget(e);
            if ((tool === "select" || preview) && mt && mt.closest && mt.closest("#cv")) hoverSeat(e);
            return;
        }
        var g = gest;
        if (g.t === "pan") { view.tx = g.tx + e.clientX - g.sx; view.ty = g.ty + e.clientY - g.sy; renderCanvas(); return; }
        if (g.t === "vtx") { var p = snapXY(w, g.c); section(g.id).points[g.i] = {x: Math.round(p.x), y: Math.round(p.y)}; guidesUI = alignLines(p); renderCanvas(); return; }
        if (g.t === "ringdraw") { draft.cur = w; draft.oval = e.shiftKey; renderCanvas(); return; }
        if (/^ring/.test(g.t)) { ringDrag(g, w, e); return; }
        if (g.t === "curve") {
            var r = row(g.row), a = r.path[0], b = r.path[1], d = rowDir(r);
            var h = (w.x - (a.x + b.x) / 2) * -d.uy + (w.y - (a.y + b.y) / 2) * d.ux;
            if (Math.abs(h) < 5 / view.k) h = 0;
            var dh = h - r.curve;
            selRows().forEach(function (x) { if (x.path.length === 2 && !x.exact) x.curve = x.id === r.id ? h : x.curve + dh; });
            renderCanvas(); return;
        }
        if (g.t === "rowend") {
            var dl = Math.max(1 - g.n0, Math.round(((w.x - g.p.x) * g.dir.x + (w.y - g.p.y) * g.dir.y) / g.step));
            if (dl !== g.delta) {
                g.delta = dl;
                doc.rows = doc.rows.map(function (x) { return g.orig[x.id] ? clone(g.orig[x.id]) : x; });
                if (dl) resizeRows(selRows(), dl, g.side, false);
            }
            g.badge = {p: w, text: (dl > 0 ? "+" + dl : dl < 0 ? "−" + -dl : "±0") + " · " + liveSeats(row(g.row)).length + " asientos"};
            renderCanvas(); return;
        }
        if (g.t === "guidesize") { var gd = doc.guide, nw = Math.max(60, w.x - g.g.x); gd.w = nw; gd.h = nw * g.g.h / g.g.w; renderCanvas(); return; }
        if (g.t === "objsize") {
            var o = obj(g.id);
            if (o.points && g.orig.points) {
                // Escala toda la forma desde su esquina superior izquierda.
                var ob0 = bbox(g.orig.points), fx = Math.max(20, w.x - ob0.x1) / Math.max(1, ob0.x2 - ob0.x1), fy = Math.max(14, w.y - ob0.y1) / Math.max(1, ob0.y2 - ob0.y1);
                o.points = g.orig.points.map(function (p) { return {x: Math.round(ob0.x1 + (p.x - ob0.x1) * fx), y: Math.round(ob0.y1 + (p.y - ob0.y1) * fy)}; });
                syncObjBox(o);
            } else { o.w = Math.max(20, Math.round(w.x - o.x)); o.h = Math.max(14, Math.round(w.y - o.y)); }
            renderCanvas(); return;
        }
        if (g.t === "ovtx") { var ov = obj(g.id), op = snapXY(w, g.c); ov.points[g.i] = {x: Math.round(op.x), y: Math.round(op.y)}; syncObjBox(ov); guidesUI = alignLines(op); renderCanvas(); return; }
        if (g.t === "move") {
            var dx = w.x - g.start.x, dy = w.y - g.start.y;
            if (!g.moved && Math.hypot(dx, dy) * view.k < 3) return;
            g.moved = true;
            if (g.grab && g.c) { var q = snapXY({x: g.grab.x + dx, y: g.grab.y + dy}, g.c); dx = q.x - g.grab.x; dy = q.y - g.grab.y; guidesUI = alignLines(q); }
            var mv = function (p) { return {x: p.x + dx, y: p.y + dy}; };
            if (g.kind === "rows") g.orig.forEach(function (o2) { row(o2.id).path = o2.path.map(mv); });
            if (g.kind === "section") { var sc = section(sel.ids[0]); sc.points = g.orig.pts.map(mv); if (sc.ring && g.orig.ring) { sc.ring.cx = g.orig.ring.cx + dx; sc.ring.cy = g.orig.ring.cy + dy; } g.orig.rows.forEach(function (o2) { row(o2.id).path = o2.path.map(mv); }); }
            if (g.kind === "object") { var ob = obj(sel.ids[0]); ob.x = Math.round(g.orig.x + dx); ob.y = Math.round(g.orig.y + dy); if (g.orig.pts) { ob.points = g.orig.pts.map(function (p) { return {x: Math.round(p.x + dx), y: Math.round(p.y + dy)}; }); syncObjBox(ob); } }
            if (g.kind === "guide") { doc.guide.x = g.orig.x + dx; doc.guide.y = g.orig.y + dy; }
            renderCanvas(); return;
        }
        if (g.t === "marquee") { g.b = w; renderCanvas(); return; }
        if (g.t === "box") { var bp = snapXY(w, g.c); draft.b = {x: bp.x, y: bp.y}; guidesUI = alignLines(bp); renderCanvas(); return; }
        if (g.t === "table1") { var tq = snapDir(draft.a, w, e.shiftKey, opt.pitch, draft.c); draft.b = {x: tq.x, y: tq.y}; guidesUI = tq.lines; renderCanvas(); return; }
        if (g.t === "rowfirst" || g.t === "block1" || g.t === "tablerowfirst") {
            if (Math.hypot(e.clientX - (g.sx || e.clientX), e.clientY - (g.sy || e.clientY)) > 6) g.moved = true;
            updateDraft(w, e); return;
        }
        if (g.t === "erase") {
            var el = R.elementFromPoint(e.clientX, e.clientY), sd = el && el.closest ? el.closest("[data-h='seat']") : null;
            if (sd) {
                var rr = row(sd.dataset.row), ii = +sd.dataset.i;
                if (!g.mode) g.mode = rr.removed.indexOf(ii) >= 0 ? "on" : "off";
                applyErase(rr, ii);
            }
        }
    });
    // Arrastre de las manijas de un aro: cambia sus medidas y se recalcula la forma.
    function ringDrag(g, w, e) {
        var sc = section(g.id), o = g.orig, r = clone(o), c = {x: o.cx, y: o.cy};
        if (g.t === "ringw") r.rx = Math.max(o.thick + 6, Math.abs(w.x - c.x));
        else if (g.t === "ringh") r.ry = Math.max(o.thick + 6, Math.abs(w.y - c.y));
        else if (g.t === "rings") {
            var f = dist(w, c) / (dist(g.hp.s, c) || 1);
            r.rx = Math.max(o.thick + 6, o.rx * f); r.ry = Math.max(o.thick + 6, o.ry * f);
        } else if (g.t === "ringt") {
            var u = {x: Math.cos(g.hp.tDeg * RAD), y: Math.sin(g.hp.tDeg * RAD)}, along = Math.abs((w.x - c.x) * u.x + (w.y - c.y) * u.y);
            r.thick = (Math.abs(u.x) > 0.5 ? o.rx : o.ry) - along;
        } else if (g.t === "ringgap") {
            var a = Math.atan2((w.y - c.y) / o.ry, (w.x - c.x) / o.rx), half = Math.abs(norm(a - o.rot * RAD)) / RAD;
            r.gap = half * 2 < 10 ? 0 : Math.round(half * 2 / 5) * 5;
        } else if (g.t === "ringleg") {
            var rot = o.rot * RAD, base = {x: g.hp.leg.x - Math.cos(rot) * (o.legs || 0), y: g.hp.leg.y - Math.sin(rot) * (o.legs || 0)};
            r.legs = Math.max(0, (w.x - base.x) * Math.cos(rot) + (w.y - base.y) * Math.sin(rot));
        }
        sc.ring = r; ringApply(sc);
        g.badge = {p: w, text: ringSize(sc.ring) + (sc.ring.legs && sc.ring.gap ? " · brazos " + sc.ring.legs : "")};
        renderCanvas();
    }
    function updateDraft(w, e) {
        if (draft.t === "row" || draft.t === "tablerow") {
            var last = draft.pts[draft.pts.length - 1], q = snapDir(last, w, e.shiftKey, opt.pitch, draft.c);
            draft.cur = {x: q.x, y: q.y}; guidesUI = q.lines;
        } else if (draft.t === "block") {
            if (draft.phase === 1) { var q2 = snapDir(draft.a, w, e.shiftKey, opt.pitch, draft.c); draft.b = {x: q2.x, y: q2.y}; guidesUI = q2.lines; }
            else {
                var L = dist(draft.a, draft.b), ux = (draft.b.x - draft.a.x) / L, uy = (draft.b.y - draft.a.y) / L;
                var dn = (w.x - draft.a.x) * -uy + (w.y - draft.a.y) * ux;
                draft.sign = dn < 0 ? -1 : 1; draft.count = Math.max(1, Math.round(Math.abs(dn) / opt.gap) + 1);
                guidesUI = [];
            }
        } else if (draft.t === "table") {
            var sp = tableSpan(opt.tshape, opt.chairs, opt.pitch), TL = dist(draft.a, draft.b), tux = 1, tuy = 0;
            if (TL > 0.5) { tux = (draft.b.x - draft.a.x) / TL; tuy = (draft.b.y - draft.a.y) / TL; }
            var tdn = (w.x - draft.a.x) * -tuy + (w.y - draft.a.y) * tux;
            draft.sign = tdn < 0 ? -1 : 1; draft.count = Math.max(1, Math.round(Math.abs(tdn) / sp.h) + 1);
        } else if (draft.t === "poly") {
            var last2 = draft.pts[draft.pts.length - 1], p;
            if (e.shiftKey) { var q3 = snapDir(last2, w, false, 1); p = {x: q3.x, y: q3.y}; guidesUI = q3.lines; }
            else { p = snapXY(w, cands()); guidesUI = alignLines(p); }
            if (draft.pts.length >= 3 && dist(p, draft.pts[0]) < 10 / view.k) p = {x: draft.pts[0].x, y: draft.pts[0].y};
            draft.cur = {x: p.x, y: p.y};
        } else if (draft.t === "calib") draft.cur = w;
        renderCanvas();
    }
    on(window, "pointerup", function () {
        var g = gest; if (!g) return; gest = null;
        if (g.t === "pan") { renderCanvas(); return; }
        if (g.t === "rowfirst") {
            guidesUI = [];
            if (g.moved && dist(draft.pts[0], draft.cur) > 1) { draft.pts.push(draft.cur); finishRow(); }
            else renderCanvas();
            return;
        }
        if (g.t === "tablerowfirst") {
            guidesUI = [];
            // Arrastre: fila recta. Clic sin arrastrar: se siguen marcando quiebres.
            if (g.moved && dist(draft.pts[0], draft.cur) > 1) { draft.dragged = true; finishTableRow(); }
            else renderCanvas();
            return;
        }
        if (g.t === "table1") {
            guidesUI = [];
            // Clic sin arrastrar: una sola mesa.
            if (dist(draft.a, draft.b) < tableSpan(opt.tshape, opt.chairs, opt.pitch).w / 2) { finishTables(); return; }
            draft.phase = 2; renderCanvas(); renderHint(); return;
        }
        if (g.t === "block1") {
            guidesUI = [];
            if (dist(draft.a, draft.b) < 1) { draft = null; render(); return; }
            draft.phase = 2; renderCanvas(); renderHint(); return;
        }
        guidesUI = [];
        if (g.t === "ringdraw") {
            var rg = draft && draftRing(draft); draft = null;
            if (!rg) { render(); return; }
            var n = doc.sections.filter(function (x) { return x.ring; }).length + 1;
            addSection(ringPoints(rg), {name: "Aro " + n, ring: rg}, "Aro creado. Agrándalo con el cuadro azul, cambia el grosor con el punto verde o ábrelo en U con el rombo naranja.");
            return;
        }
        if (g.t === "box") {
            var r = normRect(draft.a, draft.b), t = draft.t; draft = null;
            if (r.w < 12 || r.h < 12) { render(); return; }
            if (t === "rect") addSection([{x: r.x, y: r.y}, {x: r.x + r.w, y: r.y}, {x: r.x + r.w, y: r.y + r.h}, {x: r.x, y: r.y + r.h}].map(function (p) { return {x: Math.round(p.x), y: Math.round(p.y)}; }));
            else { var o = {id: uid("o"), x: Math.round(r.x), y: Math.round(r.y), w: Math.round(r.w), h: Math.round(r.h), kind: "escenario", label: "ESCENARIO", color: "#111827"}; doc.objects.push(o); sel = {kind: "object", ids: [o.id]}; tool = "select"; commit(); }
            return;
        }
        if (g.t === "marquee") {
            var m = normRect(g.a, g.b);
            if (m.w * view.k < 4 && m.h * view.k < 4) { sel = {kind: null, ids: []}; render(); return; }
            var hit = doc.rows.filter(function (x) { return liveSeats(x).some(function (s) { return s.x >= m.x && s.x <= m.x + m.w && s.y >= m.y && s.y <= m.y + m.h; }); }).map(function (x) { return x.id; });
            if (g.add && sel.kind === "rows") hit = Array.from(new Set(sel.ids.concat(hit)));
            sel = hit.length ? {kind: "rows", ids: hit} : {kind: null, ids: []};
            render(); return;
        }
        if (g.t === "move") {
            if (!g.moved) { renderCanvas(); return; }
            if (g.kind === "rows") selRows().forEach(placeRow);
            commit(); return;
        }
        commit();
    });
    svg.addEventListener("wheel", function (e) {
        e.preventDefault();
        zoomAt(e.clientX, e.clientY, Math.exp(-e.deltaY * (e.ctrlKey ? 0.01 : 0.0022)));
    }, {passive: false});
    function zoomAt(cx, cy, f) {
        var r = svg.getBoundingClientRect(), px = cx - r.left, py = cy - r.top, k2 = Math.min(6, Math.max(0.12, view.k * f));
        view.tx = px - (px - view.tx) * k2 / view.k; view.ty = py - (py - view.ty) * k2 / view.k; view.k = k2;
        renderCanvas();
    }
    function fit() {
        var pts = [];
        doc.sections.forEach(function (s) { pts = pts.concat(s.points); });
        doc.rows.forEach(function (r) { pts = pts.concat(rowSeats(r)); });
        doc.objects.forEach(function (o) { pts.push({x: o.x, y: o.y}, {x: o.x + o.w, y: o.y + o.h}); });
        if (doc.guide) pts.push({x: doc.guide.x, y: doc.guide.y}, {x: doc.guide.x + doc.guide.w, y: doc.guide.y + doc.guide.h});
        if (!pts.length) pts = [{x: 0, y: 0}, {x: doc.width, y: doc.height}];
        var b = bbox(pts), r = svg.getBoundingClientRect(), pad = 40;
        var k = Math.min((r.width - pad * 2) / Math.max(1, b.x2 - b.x1), (r.height - pad * 2) / Math.max(1, b.y2 - b.y1));
        view.k = Math.min(3, Math.max(0.12, k));
        view.tx = (r.width - (b.x2 - b.x1) * view.k) / 2 - b.x1 * view.k;
        view.ty = (r.height - (b.y2 - b.y1) * view.k) / 2 - b.y1 * view.k;
        renderCanvas();
    }

    /* ---------- tooltip ---------- */
    var tip = $("#tipbox");
    function hoverSeat(e) {
        var tg = evTarget(e), el = tg && tg.closest ? tg.closest("[data-h='seat']") : null;
        if (!el) { if (hot) { hot = null; renderCanvas(); } hideTip(); return; }
        var r = row(el.dataset.row), i = +el.dataset.i, st = rowSeats(r)[i];
        if (st.off) { hideTip(); return; }
        var z = zone(effZone(r)), sc = section(r.sectionId);
        if (!hot || hot.row !== r.id || hot.i !== i) { hot = {row: r.id, i: i}; renderCanvas(); }
        tip.innerHTML = '<div class="a">' + esc(sc ? sc.name : "Sin sección") + '</div><div class="b" style="background:' + (z ? z.color : "#9ca3af") + '"><span>' + esc(z ? z.name : "Sin zona") + '</span><span>' + (z && opts.showPrices && z.price ? "$" + esc(z.price) + " MXN" : "") + '</span></div><div class="c" style="padding-top:8px">' + (r.table && r.table.sale === "table" ? "Mesa " + esc(r.label) + " · se vende completa (" + liveSeats(r).length + " sillas)" : (r.table ? "Mesa " + esc(r.label) + " · Silla " : "Fila " + esc(r.label) + " · Asiento ") + esc(st.num)) + '</div>';
        tip.style.display = "block";
        tip.style.left = Math.min(window.innerWidth - 220, e.clientX + 16) + "px"; tip.style.top = (e.clientY + 16) + "px";
    }
    function hideTip() { tip.style.display = "none"; }
    svg.addEventListener("pointerleave", function () { hideTip(); if (hot) { hot = null; renderCanvas(); } });

    /* ---------- teclado ---------- */
    on(window, "keydown", function (e) {
        var kt = evTarget(e);
        if (kt && kt.closest && kt.closest("input,select,textarea,[contenteditable]")) { if (R.contains(kt) && (e.key === "Escape" || e.key === "Enter")) kt.blur(); return; }
        if (!host.isConnected) return;
        if (R.querySelector(".modal.show")) { if (e.key === "Escape") R.querySelectorAll(".modal.show").forEach(function (m) { m.classList.remove("show"); }); return; }
        var mod = e.metaKey || e.ctrlKey, key = e.key.toLowerCase();
        if (e.code === "Space") { if (!spaceDown) { spaceDown = true; renderCanvas(); } e.preventDefault(); return; }
        if (mod && key === "s") { e.preventDefault(); save(false); return; }
        if (mod && key === "z") { e.preventDefault(); e.shiftKey ? redo() : undo(); return; }
        if (mod && key === "y") { e.preventDefault(); redo(); return; }
        if (mod && key === "d") { e.preventDefault(); dup(); return; }
        if (mod && key === "a") { e.preventDefault(); select("rows", doc.rows.map(function (r) { return r.id; })); return; }
        if (mod) return;
        if (e.key === "Escape") {
            if (preview) { togglePreview(); return; }
            if (draft) { draft = null; guidesUI = []; gest = null; render(); return; }
            if (tool !== "select") { setTool("select"); return; }
            select(null); return;
        }
        if (e.key === "Enter" && draft) {
            if (draft.t === "row") { if (dist(draft.cur, draft.pts[draft.pts.length - 1]) > 1) draft.pts.push(draft.cur); finishRow(); }
            if (draft.t === "poly") finishPoly();
            if (draft.t === "tablerow") { if (dist(draft.cur, draft.pts[draft.pts.length - 1]) > 1) draft.pts.push(draft.cur); finishTableRow(); }
            if (draft.t === "block" && draft.phase === 2) finishBlock();
            if (draft.t === "table" && draft.phase === 2) finishTables();
            return;
        }
        if (e.key === "Backspace" || e.key === "Delete") {
            e.preventDefault();
            if (draft && (draft.t === "poly" || draft.t === "row" || draft.t === "tablerow") && draft.pts.length > 1) { draft.pts.pop(); renderCanvas(); return; }
            del(); return;
        }
        var step = e.shiftKey ? 10 : 1;
        if (e.key === "ArrowLeft") { e.preventDefault(); nudge(-step, 0); return; }
        if (e.key === "ArrowRight") { e.preventDefault(); nudge(step, 0); return; }
        if (e.key === "ArrowUp") { e.preventDefault(); nudge(0, -step); return; }
        if (e.key === "ArrowDown") { e.preventDefault(); nudge(0, step); return; }
        if (e.key === "+" || e.key === "=") { var r = svg.getBoundingClientRect(); zoomAt(r.left + r.width / 2, r.top + r.height / 2, 1.25); return; }
        if (e.key === "-") { var r2 = svg.getBoundingClientRect(); zoomAt(r2.left + r2.width / 2, r2.top + r2.height / 2, 0.8); return; }
        if (e.key === "0") { fit(); return; }
        var map = {v: "select", h: "hand", r: "rect", p: "poly", a: "ring", m: "table", n: "tablerow", f: "row", b: "block", e: "erase", o: "object", i: "guide"};
        if (map[key] && !preview) setTool(map[key]);
    });
    on(window, "keyup", function (e) { if (e.code === "Space") { spaceDown = false; renderCanvas(); } });

    /* ---------- eventos de la interfaz ---------- */
    R.addEventListener("click", function (e) {
        var t = e.target.closest("[data-tool]"); if (t) { setTool(t.dataset.tool); return; }
        var s = e.target.closest("[data-set]");
        if (s && s.dataset.set === "dir" && numberingLocked(selRows())) { toast("Este evento ya vendió boletos: la numeración está bloqueada."); return; }
        if (s) { selRows().forEach(function (r) { r[s.dataset.set] = s.dataset.v; }); if (s.dataset.set === "dir") dropImported(selRows()); commit(); return; }
        var a = e.target.closest("[data-act]"); if (!a) return;
        var act = a.dataset.act, zEl = a.closest("[data-zone]");
        if (act === "zone-add") {
            if (zonesFixed) return;
            var n = doc.zones.length, mx = 0;
            doc.zones.forEach(function (z) { if (/^\d+$/.test(z.id)) mx = Math.max(mx, +z.id); });
            doc.zones.push({id: String(mx + 1), name: "Zona " + (n + 1), color: PAL[n % PAL.length], price: 0}); commit();
        }
        else if (act === "zone-del") {
            var zid = zEl.dataset.zone;
            if (zonesFixed && !(zone(zid) || {}).foreign) return;
            doc.zones = doc.zones.filter(function (z) { return z.id !== zid; });
            doc.rows.forEach(function (r) { if (r.zoneId === zid) r.zoneId = null; }); doc.sections.forEach(function (x) { if (x.zoneId === zid) x.zoneId = null; });
            commit(); toast("Zona quitada.", "Deshacer", undo);
        } else if (act === "zone-assign") {
            var id = zEl.dataset.zone;
            if (sel.kind === "rows") selRows().forEach(function (r) { var sc = section(r.sectionId); r.zoneId = sc && sc.zoneId === id ? null : id; });
            if (sel.kind === "section") section(sel.ids[0]).zoneId = id;
            commit(); toast("Zona asignada: " + zone(id).name + ".");
        } else if (act === "pick-section") { select("section", [a.dataset.id]); }
        else if (act === "pick-loose") { select("rows", doc.rows.filter(function (r) { return !r.sectionId; }).map(function (r) { return r.id; })); }
        else if (act === "issue") { var it = issues()[+a.dataset.i]; if (it && it.rows) select("rows", it.rows); else if (it && it.sections) select("section", [it.sections[0]]); }
        else if (act === "tchairs") { selRows().forEach(function (r) { reshapeTable(r, r.path.length + (+a.dataset.v), r.table.shape); }); commit(); }
        else if (act === "tshape") { selRows().forEach(function (r) { reshapeTable(r, r.path.length, a.dataset.v); }); opt.tshape = a.dataset.v; commit(); }
        else if (act === "tsale") { selRows().forEach(function (r) { r.table.sale = a.dataset.v; }); opt.tsale = a.dataset.v; commit(); }
        else if (act === "seats") { if (resizeRows(selRows(), +a.dataset.v, resizeSide, false)) commit(); }
        else if (act === "side") { resizeSide = a.dataset.v; renderRight(); }
        else if (act === "rot") { rotateRows(selRows(), +a.dataset.v); selRows().forEach(placeRow); commit(); }
        else if (act === "wrap") wrapRows();
        else if (act === "dup") dup();
        else if (act === "del") del();
        else if (act === "fill-tables") fillSectionWithTables(section(sel.ids[0]));
        else if (act === "fit-section") {
            var sc2 = section(sel.ids[0]), rows = doc.rows.filter(function (r) { return r.sectionId === sc2.id; });
            if (rows.length) { sc2.points = frameAround(rows); delete sc2.ring; commit(); }
        } else if (act === "ring-dir") { var sr = section(sel.ids[0]); sr.ring.rot = +a.dataset.v; ringApply(sr); commit(); }
        else if (act === "ring-around" || act === "ring-inside") {
            var s0 = section(sel.ids[0]), g0 = s0.ring, g1 = clone(g0), grow = act === "ring-around" ? g0.thick + RING_GAP : -(g0.thick + RING_GAP);
            g1.rx = g0.rx + grow; g1.ry = g0.ry + grow;
            if (Math.min(g1.rx, g1.ry) - g1.thick < 10) { toast("No cabe otro aro adentro: achica el grosor o agranda este aro."); return; }
            var nr = doc.sections.filter(function (x) { return x.ring; }).length + 1;
            var s1 = newSection(ringPoints(ringFix(g1)), {name: "Aro " + nr, ring: g1, general: s0.general, capacity: s0.capacity, web: s0.web});
            doc.sections.push(s1); sel = {kind: "section", ids: [s1.id]}; commit();
            toast("Aro agregado " + (act === "ring-around" ? "alrededor" : "adentro") + ". Ponle nombre y zona a la derecha.");
        } else if (act === "ring-free") {
            delete section(sel.ids[0]).ring; commit();
            toast("Ahora es una forma libre: mueve sus puntos uno por uno.", "Deshacer", undo);
        } else if (act === "section-rows") select("rows", doc.rows.filter(function (r) { return r.sectionId === sel.ids[0]; }).map(function (r) { return r.id; }));
        else if (act === "guide-upload") $("#file").click();
        else if (act === "guide-venue") loadGuide(opts.venueImage, 1, true);
        else if (act === "guide-remove") { doc.guide = null; guideSrc = null; sel = {kind: null, ids: []}; commit(); }
        else if (act === "guide-edit") { doc.guide.locked = !doc.guide.locked; sel = {kind: "guide", ids: []}; commit(); }
        else if (act === "calib") { tool = "calib"; draft = null; render(); }
        else if (act === "tool-block") setTool("block");
        else if (act === "legacy") goTo(opts.legacyUrl);
        else if (act === "open-xml") openModal();
    });
    R.addEventListener("input", function (e) {
        var t = e.target;
        if (t.dataset.opt) { var v = +t.value; if (v > 0) opt[t.dataset.opt] = v; renderCanvas(); return; }
        if (t.dataset.topt) { opt[t.dataset.topt] = t.value; renderCanvas(); return; }
        if (t.dataset.gf) { doc.guide[t.dataset.gf] = t.type === "checkbox" ? t.checked : +t.value; renderCanvas(); if (t.type === "range") t.previousElementSibling.querySelector(".rangev").textContent = Math.round(+t.value * 100) + "%"; return; }
        if (t.dataset.zf) {
            var z = zone(t.closest("[data-zone]").dataset.zone), f = t.dataset.zf;
            z[f] = f === "price" ? t.value.replace(/[^\d.]/g, "") : t.value;
            if (f === "color") t.parentNode.style.background = t.value;
            renderCanvas(); return;
        }
        if (!t.dataset.f) return;
        applyField(t, false);
    });
    R.addEventListener("change", function (e) {
        var t = e.target;
        if (t.id === "file") {
            var file = t.files[0]; if (!file) return;
            guideFromFile(file); t.value = ""; return;
        }
        if (t.id === "mapname") { doc.name = t.value || "Nuevo mapa"; commit(); return; }
        if (t.dataset.zf || t.dataset.gf) { commit(); return; }
        if (t.dataset.f) { applyField(t, true); commit(); }
    });
    function dropImported(rows) {
        var n = rows.filter(function (r) { return r.imported; }).length;
        rows.forEach(function (r) { delete r.imported; });
        if (n) toast("Se reemplazaron los números originales del XML en " + n + (n === 1 ? " fila." : " filas."), "Deshacer", undo);
    }
    function applyField(t, final) {
        var f = t.dataset.f, v = t.type === "checkbox" ? t.checked : t.value;
        if (sel.kind === "rows") {
            var rows = selRows(), renum = {label: 1, labelStart: 1, labelOrder: 1, start: 1, step: 1, gapsCount: 1, tprefix: 1, tstart: 1}[f];
            if (renum && numberingLocked(rows)) { toast("Este evento ya vendió boletos: la numeración está bloqueada."); renderRight(); return; }
            if (f === "tsize") {
                var np = 22 * (+v) / 100;
                rows.forEach(function (r) { if (!r.table) return; var g = tableGeom(r); r.pitch = np; r.path = tableChairs(g.c, r.table.shape, r.path.length, np, g.ang); });
                t.previousElementSibling.querySelector(".rangev").textContent = Math.round(+v) + "%";
            }
            else if (f === "tchairs") { if (!final || !(+v >= 2)) return; rows.forEach(function (r) { if (r.table) reshapeTable(r, Math.min(40, Math.round(+v)), r.table.shape); }); }
            else if (f === "tprefix" || f === "tstart") {
                if (!final) return;
                var pre = $("#right [data-f='tprefix']").value.trim().toUpperCase(), n0 = parseInt($("#right [data-f='tstart']").value, 10);
                if (!isFinite(n0)) return;
                orderTables(rows).forEach(function (r, i) { r.label = pre + (n0 + i); delete r.imported; });
            }
            else if (f === "seatCount") { if (!final || !(+v >= 1)) return; resizeRows(rows, Math.min(400, Math.round(+v)), resizeSide, true); }
            else if (f === "pitch") { setPitch(rows, +v); }
            else if (f === "gap") { setGap(rows, +v); }
            else if (f === "curve") { rows.forEach(function (r) { if (r.path.length === 2 && !r.exact) r.curve = +v; }); }
            else if (f === "labelStart" || f === "labelOrder") {
                if (!final) return;
                var start = $("#right [data-f='labelStart']").value.trim().toUpperCase() || "A", ord = orderRows(rows);
                if ($("#right [data-f='labelOrder']").value === "rev") ord.reverse();
                labelSeq(start, ord.length).forEach(function (l, i) { ord[i].label = l; });
            } else if (f === "label") { if (final) rows[0].label = v.trim().toUpperCase() || rows[0].label; else return; }
            else if (f === "start") { if (v === "") return; rows.forEach(function (r) { r.start = +v; }); }
            else if (f === "step") rows.forEach(function (r) { r.step = +v; });
            else if (f === "gapsCount") rows.forEach(function (r) { r.gapsCount = v; });
            else if (f === "labels") rows.forEach(function (r) { r.labels = v; });
            else if (f === "icon") rows.forEach(function (r) { r.icon = v; });
            else if (f === "courtesy") rows.forEach(function (r) { r.courtesy = !!v; });
            else if (f === "zoneId") rows.forEach(function (r) { r.zoneId = v || null; });
            else if (f === "sectionId") rows.forEach(function (r) { r.sectionId = v || null; });
            if (renum) dropImported(rows);
            if (t.type === "range") t.previousElementSibling.querySelector(".rangev").textContent = Math.round(+v) + (f === "curve" ? "" : " px");
        } else if (sel.kind === "section") {
            var sc = section(sel.ids[0]);
            if (f === "name") { if (!final) return; sc.name = v || sc.name; }
            else if (f === "zoneId") sc.zoneId = v || null;
            else if (/^rg_/.test(f)) {
                if (!sc.ring || t.type === "number" && !(+v >= 0) || v === "") return;
                var g = sc.ring, n = +v;
                if (f === "rg_w") { if (n < 24) return; g.rx = n / 2; }
                else if (f === "rg_h") { if (n < 24) return; g.ry = n / 2; }
                else if (f === "rg_t") { if (n < 4) return; g.thick = n; }
                else if (f === "rg_legs") g.legs = n;
                else if (f === "rg_gap") { g.gap = n; t.previousElementSibling.querySelector(".rangev").textContent = n ? n + "°" : "cerrado"; }
                else if (f === "rg_rot") { g.rot = n; t.parentNode.querySelector(".rangev").textContent = n + "°"; }
                ringApply(sc);
            }
            else if (f === "radius") { sc.radius = +v; t.previousElementSibling.querySelector(".rangev").textContent = v; }
            else if (f === "capacity") sc.capacity = Math.max(1, +v || 1);
            else sc[f] = v;
        } else if (sel.kind === "object") {
            var o = obj(sel.ids[0]);
            if (f === "label" && !final) { o.label = v; renderCanvas(); return; }
            if (f === "kind") {
                var kd = kindOf(v), pk = kindOf(o.kind);
                if (!o.label || o.label === pk[1].toUpperCase()) o.label = kd[1].toUpperCase();
                o.color = kd[2]; o.kind = v;
                if (final) renderRight();
            } else if (f === "rotation") { o.rotation = +v; t.previousElementSibling.querySelector(".rangev").textContent = v + "°"; }
            else if (f === "round") o.shape = v ? "ellipse" : "rect";
            else if (f === "free") {
                if (v) { o.points = objCorners(o); o.rotation = 0; o.shape = "rect"; syncObjBox(o); }
                else { delete o.points; }
            }
            else o[f] = v;
        }
        renderCanvas();
    }

    /* ---------- barra superior ---------- */
    $("#undo").onclick = undo; $("#redo").onclick = redo;
    $("#zin").onclick = function () { var r = svg.getBoundingClientRect(); zoomAt(r.left + r.width / 2, r.top + r.height / 2, 1.25); };
    $("#zout").onclick = function () { var r = svg.getBoundingClientRect(); zoomAt(r.left + r.width / 2, r.top + r.height / 2, 0.8); };
    $("#zfit").onclick = fit;
    $("#nums").onclick = function () { showNums = !showNums; render(); };

    /* ---------- paneles fijos u ocultos y pantalla completa ---------- */
    // Un panel oculto aparece encima del mapa al acercar el mouse a su borde y se va al salir
    // (no mientras se escribe en uno de sus campos). La preferencia se recuerda en el navegador.
    var PANELS_KEY = "mapeador.paneles", panels = {l: true, r: true};
    try { var savedPanels = JSON.parse(localStorage.getItem(PANELS_KEY) || "null"); if (savedPanels) panels = {l: savedPanels.l !== false, r: savedPanels.r !== false}; } catch (e) { /* sin localStorage */ }
    var peekTimer = {l: null, r: null};
    function panelEl(side) { return $(side === "l" ? "#left" : "#right"); }
    function typingIn(el) { var a = R.activeElement; return !!(a && el.contains(a) && /^(INPUT|TEXTAREA|SELECT)$/.test(a.tagName) && !/^(checkbox|radio|button|range|color|file)$/.test(a.type)); }
    function peek(side, show) {
        clearTimeout(peekTimer[side]);
        if (show) { $(".app").classList.add("peek" + side); return; }
        peekTimer[side] = setTimeout(function () {
            var el = panelEl(side);
            if (el.matches(":hover") || typingIn(el)) return;
            $(".app").classList.remove("peek" + side);
        }, 350);
    }
    function applyPanels() {
        var app = $(".app");
        app.classList.toggle("nl", !panels.l); app.classList.toggle("nr", !panels.r);
        if (panels.l) app.classList.remove("peekl");
        if (panels.r) app.classList.remove("peekr");
        $("#pinl").classList.toggle("on", panels.l); $("#pinr").classList.toggle("on", panels.r);
        $("#pinl").title = panels.l ? "Panel izquierdo fijo. Clic para ocultarlo: se muestra al acercar el mouse al borde izquierdo" : "Panel izquierdo oculto (acerca el mouse al borde izquierdo). Clic para fijarlo";
        $("#pinr").title = panels.r ? "Panel derecho fijo. Clic para ocultarlo: se muestra al acercar el mouse al borde derecho" : "Panel derecho oculto (acerca el mouse al borde derecho). Clic para fijarlo";
        try { localStorage.setItem(PANELS_KEY, JSON.stringify(panels)); } catch (e) { /* sin localStorage */ }
        setTimeout(renderCanvas, 0);
    }
    $("#pinl").onclick = function () { panels.l = !panels.l; applyPanels(); };
    $("#pinr").onclick = function () { panels.r = !panels.r; applyPanels(); };
    ["l", "r"].forEach(function (side) {
        var el = panelEl(side);
        on($(side === "l" ? "#edgel" : "#edger"), "mouseenter", function () { peek(side, true); });
        on(el, "mouseenter", function () { if (!panels[side]) peek(side, true); });
        on(el, "mouseleave", function () { if (!panels[side]) peek(side, false); });
        on(el, "focusout", function () { if (!panels[side]) peek(side, false); });
    });
    applyPanels();

    function isFull() { return document.fullscreenElement === host || host.classList.contains("mp-full"); }
    function renderFull() {
        var f = isFull();
        $("#full").classList.toggle("on", f);
        $("#full").title = f ? "Salir de pantalla completa (Esc)" : "Pantalla completa";
        setTimeout(function () { renderCanvas(); }, 50);
    }
    $("#full").onclick = function () {
        if (document.fullscreenElement === host) { document.exitFullscreen(); return; }
        if (host.classList.contains("mp-full")) { host.classList.remove("mp-full"); renderFull(); return; }
        // Sin la API de pantalla completa (o si el navegador la niega) se ocupa toda la ventana.
        var cssFull = function () { host.classList.add("mp-full"); renderFull(); };
        if (host.requestFullscreen) host.requestFullscreen().catch(cssFull); else cssFull();
    };
    on(document, "fullscreenchange", renderFull);
    on(document, "keydown", function (e) {
        var kt = evTarget(e);
        if (e.key !== "Escape" || !host.classList.contains("mp-full") || R.querySelector(".modal.show") || (kt && kt.closest && kt.closest("input,select,textarea"))) return;
        host.classList.remove("mp-full"); renderFull();
    });
    $("#pv").onclick = togglePreview; $("#pvexit").onclick = togglePreview;
    function togglePreview() { preview = !preview; draft = null; $(".app").classList.toggle("preview", preview); render(); setTimeout(fit, 0); }
    $("#save").onclick = function () { save(false); };
    $("#savecopy").onclick = function () { save(true); };
    $("#web").onclick = function () { if (opts.onPreview) opts.onPreview({xml: toXml(), dirty: isDirty(), save: function () { return save(false); }}); };
    $("#exit").onclick = function (e) { e.preventDefault(); goTo(opts.exitUrl); };
    $("#xml").onclick = function () { $("#xmlta").value = toXml(); $("#modal").classList.add("show"); };
    $("#xmlclose").onclick = function () { $("#modal").classList.remove("show"); };
    // Descarga el XML tal como se guardaría (el mismo de "Ver XML"), con el nombre del mapa.
    function downloadXml() {
        var name = String(opts.title || doc.name || "mapa").normalize("NFD").replace(/[\u0300-\u036f]/g, "")
            .replace(/[^A-Za-z0-9]+/g, "-").replace(/^-+|-+$/g, "").toLowerCase() || "mapa";
        var url = URL.createObjectURL(new Blob([toXml()], {type: "application/xml;charset=utf-8"}));
        var a = document.createElement("a");
        a.href = url; a.download = name + ".xml"; a.style.display = "none";
        document.body.appendChild(a); a.click(); a.remove();
        setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
        toast("XML descargado: " + name + ".xml");
    }
    $("#xmldl").onclick = downloadXml;
    $("#xmldl2").onclick = downloadXml;
    $("#xmlcopy").onclick = function () {
        var ta = $("#xmlta");
        var done = function () { toast("XML copiado."); };
        if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(ta.value).then(done, function () { ta.select(); document.execCommand("copy"); done(); });
        else { ta.select(); document.execCommand("copy"); done(); }
    };

    /* ---------- XML v2 (lo leen DeBoletoCOM, deboletox y el editor anterior) ---------- */
    function kindOf(k) { return KINDS.filter(function (x) { return x[0] === k; })[0] || KINDS[KINDS.length - 1]; }
    function roundedPoints(pts, rad) {
        if (!rad) return pts.map(function (p) { return {x: Math.round(p.x), y: Math.round(p.y)}; });
        var out = [], n = pts.length;
        for (var i = 0; i < n; i++) {
            var pr = pts[(i - 1 + n) % n], c = pts[i], nx = pts[(i + 1) % n];
            var r = Math.min(rad, dist(pr, c) / 2, dist(c, nx) / 2);
            var t1 = r / (dist(pr, c) || 1), t2 = r / (dist(c, nx) || 1);
            var p1 = {x: c.x + (pr.x - c.x) * t1, y: c.y + (pr.y - c.y) * t1}, p2 = {x: c.x + (nx.x - c.x) * t2, y: c.y + (nx.y - c.y) * t2};
            for (var k = 0; k <= 4; k++) {
                var t = k / 4, a = (1 - t) * (1 - t), b = 2 * (1 - t) * t, d = t * t;
                out.push({x: Math.round(a * p1.x + b * c.x + d * p2.x), y: Math.round(a * p1.y + b * c.y + d * p2.y)});
            }
        }
        return out.filter(function (p, i) { var q = out[(i - 1 + out.length) % out.length]; return !(p.x === q.x && p.y === q.y); });
    }
    function leftToRight(r, seats) {
        var all = rowSeats(r), f = all[0], l = all[all.length - 1];
        var rev = (l.x - f.x) < -1 || (Math.abs(l.x - f.x) <= 1 && l.y < f.y);
        return seats.slice().sort(function (a, b) { return rev ? b.i - a.i : a.i - b.i; });
    }
    function rowLabelPoints(r) {
        var seats = rowSeats(r);
        if (r.labels === "none" || !seats.length) return [];
        var a = seats[0], b = seats[1] || null, l = seats[seats.length - 1], m = seats[seats.length - 2] || null, ends = [];
        var t0 = b && dist(a, b) > 0.01 ? {x: (a.x - b.x) / dist(a, b), y: (a.y - b.y) / dist(a, b)} : {x: -1, y: 0};
        var t1 = m && dist(l, m) > 0.01 ? {x: (l.x - m.x) / dist(l, m), y: (l.y - m.y) / dist(l, m)} : {x: 1, y: 0};
        if (r.labels !== "end") ends.push({x: a.x + t0.x * r.pitch * 0.95, y: a.y + t0.y * r.pitch * 0.95});
        if (r.labels !== "start" && seats.length > 1) ends.push({x: l.x + t1.x * r.pitch * 0.95, y: l.y + t1.y * r.pitch * 0.95});
        return ends;
    }
    /* Celdas (seat@x, row@y) y desplazamiento (numx/num) para deboletox y la vista de zona; DeBoletoCOM usa px/py. */
    function exportCells(rows) {
        rows = rows.filter(function (r) { return liveSeats(r).length; });
        var all = [];
        rows.forEach(function (r) { liveSeats(r).forEach(function (s) { all.push(s); }); });
        if (!all.length) return null;
        var numx = Math.floor(Math.min.apply(null, all.map(function (s) { return s.x; })) / GRID) - 2;
        var num = Math.floor(Math.min.apply(null, all.map(function (s) { return s.y; })) / GRID) - 2;
        if (!numx && !num) numx = -1;
        var used = {}, out = [], tables = [];
        rows.filter(function (r) { return !r.table; }).sort(function (a, b) { var ca = center(liveSeats(a)), cb = center(liveSeats(b)); return ca.y - cb.y || ca.x - cb.x; }).forEach(function (r) {
            var seats = leftToRight(r, liveSeats(r));
            var xs = seats.map(function (s) { return Math.round(s.x / GRID) - numx; });
            if (!xs.every(function (x, i) { return i === 0 || x > xs[i - 1]; })) xs = seats.map(function (s) { return xs[0] + Math.abs(s.i - seats[0].i); });
            var y = Math.round(center(seats).y / GRID) - num, guard = 0;
            while (guard++ < 2000 && xs.some(function (x) { return used[y + ":" + x]; })) y++;
            xs.forEach(function (x) { used[y + ":" + x] = 1; });
            out.push({r: r, y: y, seats: seats, xs: xs});
        });
        // Sillas de las mesas: cada una en la celda más cercana que esté libre, y una <row> por renglón (como el editor anterior).
        orderTables(rows.filter(function (r) { return r.table; })).forEach(function (r) {
            var byY = {};
            liveSeats(r).forEach(function (s) {
                var cx = Math.round(s.x / GRID) - numx, cy = Math.round(s.y / GRID) - num, best = null;
                for (var d = 0; d < 30 && !best; d++) for (var dy = -d; dy <= d && !best; dy++) for (var dx = -d; dx <= d && !best; dx++) {
                    if (Math.max(Math.abs(dx), Math.abs(dy)) !== d || used[(cy + dy) + ":" + (cx + dx)]) continue;
                    best = {x: cx + dx, y: cy + dy};
                }
                best = best || {x: cx, y: cy};
                used[best.y + ":" + best.x] = 1;
                (byY[best.y] = byY[best.y] || []).push({s: s, x: best.x});
            });
            Object.keys(byY).map(Number).sort(function (a, b) { return a - b; }).forEach(function (y) {
                var cells = byY[y].sort(function (a, b) { return a.x - b.x; });
                out.push({r: r, y: y, seats: cells.map(function (c) { return c.s; }), xs: cells.map(function (c) { return c.x; }), table: true});
            });
            var c = tableGeom(r).c;
            tables.push({r: r, x: Math.round(c.x / GRID) - numx, y: Math.round(c.y / GRID) - num});
        });
        return {numx: numx, num: num, rows: out, tables: tables};
    }
    function toXml() {
        var f1 = function (n) { return String(Math.round(n * 10) / 10); };
        var t = "\t", t2 = t + t, t3 = t2 + t, t4 = t3 + t, t5 = t4 + t;
        var L = ['<stage version="2">', t + '<image size="' + Math.round(doc.width) + '" height="' + Math.round(doc.height) + '" />'];
        var main = doc.objects.filter(function (o) { return o.kind === "escenario"; })[0];
        // Escenario u objeto de forma libre: sus puntos van en points; x, y, width y height son la caja que los envuelve
        // (la dibujan los lectores que no conocen las formas).
        var ptsAttr = function (o) { return o.points && o.points.length >= 3 ? ' points="' + o.points.map(function (q) { return Math.round(q.x) + "," + Math.round(q.y); }).join(" ") + '"' : ""; };
        if (main) L.push(t + '<main_stage x="' + Math.round(main.x) + '" y="' + Math.round(main.y) + '" width="' + Math.round(main.w) + '" height="' + Math.round(main.h) + '"' +
            (main.points ? "" : ' shape="' + (main.shape === "ellipse" ? "ellipse" : "rect") + '"' + (main.rotation ? ' rotation="' + Math.round(main.rotation * 10) / 10 + '"' : "")) + ' label="' + esc(main.label == null ? "ESCENARIO" : main.label) + '"' + ptsAttr(main) + ' />');
        var g = doc.guide;
        if (g && g.src) L.push(t + '<guide src="' + esc(g.src) + '" x="' + Math.round(g.x) + '" y="' + Math.round(g.y) + '" width="' + Math.round(g.w) + '" height="' + Math.round(g.h) + '" opacity="' + Math.round(g.opacity * 100) / 100 + '" />');
        var others = doc.objects.filter(function (o) { return o !== main; });
        // El cuerpo de cada mesa va como objeto "mesa" para que DeBoletoCOM lo dibuje bajo sus sillas.
        doc.rows.forEach(function (r) {
            if (!r.table || !liveSeats(r).length) return;
            var tg = tableGeom(r);
            others.push(tg.shape === "rect" ? {kind: "mesa", shape: "rect", x: tg.c.x - tg.w / 2, y: tg.c.y - tg.h / 2, w: tg.w, h: tg.h, rotation: Math.round(tg.ang * 1800 / Math.PI) / 10, label: r.label, color: "#9aa1ab"}
                : {kind: "mesa", shape: "ellipse", x: tg.c.x - tg.r, y: tg.c.y - tg.r, w: 2 * tg.r, h: 2 * tg.r, label: r.label, color: "#9aa1ab"});
        });
        if (others.length) {
            L.push(t + '<objects hasManyChildren="1">');
            others.forEach(function (o) {
                L.push(t2 + '<object kind="' + esc(o.kind || "otro") + '" shape="' + (o.shape === "ellipse" ? "ellipse" : "rect") + '" x="' + Math.round(o.x) + '" y="' + Math.round(o.y) + '" width="' + Math.round(o.w) + '" height="' + Math.round(o.h) + '"' +
                    (o.rotation && !o.points ? ' rotation="' + Math.round(o.rotation * 10) / 10 + '"' : "") + ' label="' + esc(o.label) + '" color="' + esc(o.color) + '"' + ptsAttr(o) + ' />');
            });
            L.push(t + "</objects>");
        }
        L.push(t + '<localities hasManyChildren="1">');
        doc.zones.forEach(function (z) { L.push(t2 + '<locality locality_id="' + esc(z.id) + '" name="' + esc(z.name) + '" color="' + esc(z.color) + '" />'); });
        L.push(t + "</localities>");

        var used = {}, idOf = {};
        var uniq = function (base) { base = String(base || "SECCION").trim() || "SECCION"; var id = base, n = 2; while (used[id.toUpperCase()]) id = base + " " + n++; used[id.toUpperCase()] = 1; return id; };
        var parts = [];
        var split = function (s, rows, ownZone) {
            var byZone = {}, order = [];
            rows.filter(function (r) { return liveSeats(r).length; }).forEach(function (r) {
                var z = r.zoneId && r.zoneId !== ownZone ? r.zoneId : (ownZone || "");
                if (!byZone[z]) { byZone[z] = []; order.push(z); }
                byZone[z].push(r);
            });
            if (!order.length) { parts.push({s: s, zoneId: ownZone, rows: [], main: true}); return; }
            var mainIdx = Math.max(0, order.indexOf(ownZone || ""));
            order.forEach(function (z, i) { parts.push({s: s, zoneId: z || null, rows: byZone[z], main: i === mainIdx}); });
        };
        doc.sections.forEach(function (s) {
            idOf[s.id] = uniq(s.sectionId || String(s.name).toUpperCase());
            if (s.general) parts.push({s: s, zoneId: s.zoneId, rows: [], main: true});
            else split(s, doc.rows.filter(function (r) { return r.sectionId === s.id; }), s.zoneId);
        });
        var loose = doc.rows.filter(function (r) { return !r.sectionId; });
        if (loose.length) {
            var ls = {id: "_loose", name: "Sin sección", zoneId: null, points: null, web: true};
            idOf._loose = uniq("SIN SECCION");
            split(ls, loose, null);
        }

        L.push(t + '<sections hasManyChildren="1">');
        parts.forEach(function (p) {
            var s = p.s, z = zone(p.zoneId), mainId = idOf[s.id], cells = s.general ? null : exportCells(p.rows);
            var sid = p.main ? mainId : uniq(mainId + " · " + (z ? z.name : "SIN ZONA").toUpperCase());
            var color = z ? z.color : "#cccccc";
            L.push("");
            L.push(t2 + '<section name="' + esc(s.name) + '" section_id="' + esc(sid) + '" locality_id="' + esc(p.zoneId || "") + '" color="' + esc(color) + '" num="' + (cells ? cells.num : 0) + '" numx="' + (cells ? cells.numx : 0) +
                '" web="' + (s.web === false ? "false" : "true") + '"' + (s.general ? ' capacity="' + Math.max(1, Math.round(+s.capacity || 1)) + '"' : "") + (p.main ? "" : ' mapper_part="' + esc(mainId) + '"') +
                (!s.general && iconOf(s.icon) ? ' icon="' + s.icon + '"' : "") + '>');
            if (p.main && s.points && s.points.length >= 3) {
                // Con "El área sigue a los asientos" los vértices son el contorno; la forma dibujada se guarda en <mapper>.
                var shape = s.id === "_loose" ? null : sectionOutline(s);
                L.push(t3 + '<area name="' + esc(s.name) + '" color="' + esc(color) + '"' + (s.hideColor ? ' hide_color="true"' : "") + (shape ? ' outline="seats"' : "") + '>');
                roundedPoints(shape || s.points, s.radius).forEach(function (q) { L.push(t4 + '<vertex x="' + q.x + '" y="' + q.y + '" />'); });
                L.push(t3 + "</area>");
            }
            if (cells) {
                L.push(t3 + "<labels>");
                cells.rows.forEach(function (cr) {
                    rowLabelPoints(cr.r).forEach(function (q) { L.push(t4 + '<label name="' + esc(cr.r.label) + '" x="' + (Math.round(q.x / GRID) - cells.numx) + '" y="' + cr.y + '" px="' + f1(q.x) + '" py="' + f1(q.y) + '"' + (cr.r.courtesy ? ' courtesy="true"' : "") + ' />'); });
                });
                L.push(t3 + "</labels>");
                L.push(t3 + "<rows>");
                cells.rows.forEach(function (cr) {
                    var r = cr.r, shaped = !cr.table && (r.exact || r.curve || r.path.length > 2);
                    L.push(t4 + '<row y="' + cr.y + '" fila="' + esc(r.label) + '" orientation="horizontal"' + (shaped ? ' shape="arc"' : "") + (cr.table ? ' table="' + esc(r.label) + '"' : "") + (r.labels === "none" ? ' labels="false"' : "") + (!cr.table && (r.icon === "none" || iconOf(r.icon)) ? ' icon="' + r.icon + '"' : "") + (r.courtesy ? ' courtesy="true"' : "") + '>');
                    cr.seats.forEach(function (st, i) { L.push(t5 + '<seat seat_id="' + esc(st.id) + '" x="' + cr.xs[i] + '" px="' + f1(st.x) + '" py="' + f1(st.y) + '" />'); });
                    L.push(t4 + "</row>");
                });
                L.push(t3 + "</rows>");
                if (cells.tables.length) {
                    L.push(t3 + "<tables>");
                    cells.tables.forEach(function (ct) {
                        L.push(t4 + '<table table_id="' + esc(ct.r.label) + '" shape="' + (ct.r.table.shape === "rect" ? "rect" : "round") + '" x="' + ct.x + '" y="' + ct.y + '" chairs="' + liveSeats(ct.r).length + '" sale="' + (ct.r.table.sale === "table" ? "table" : "seat") + '" />');
                    });
                    L.push(t3 + "</tables>");
                }
            }
            L.push(t2 + "</section>");
        });
        L.push(t + "</sections>");

        L.push(t + '<mapper version="1">');
        doc.sections.forEach(function (s) {
            L.push(t2 + '<msection section_id="' + esc(idOf[s.id]) + '" points="' + s.points.map(function (q) { return f1(q.x) + "," + f1(q.y); }).join(" ") + '" radius="' + (s.radius || 0) + '"' +
                (s.ring ? ' ring="' + [s.ring.cx, s.ring.cy, s.ring.rx, s.ring.ry, s.ring.thick, s.ring.gap, s.ring.rot, s.ring.legs || 0].join(",") + '"' : "") + ' />');
        });
        doc.rows.forEach(function (r) {
            L.push(t2 + '<mrow section_id="' + esc(idOf[r.sectionId || "_loose"]) + '" fila="' + esc(r.label) + '" points="' + r.path.map(function (q) { return f1(q.x) + "," + f1(q.y); }).join(" ") +
                '" curve="' + f1(r.curve || 0) + '" pitch="' + f1(r.pitch) + '" start="' + r.start + '" step="' + r.step + '" dir="' + r.dir + '" gaps="' + (r.gapsCount ? 1 : 0) + '" removed="' + r.removed.join(",") +
                '" labels="' + r.labels + '" exact="' + (r.exact ? 1 : 0) + '" block="' + esc(r.blockId || "") + '"' + (r.table ? ' table="' + r.table.shape + "," + r.table.sale + '"' : "") + (r.imported ? ' ids="' + esc(JSON.stringify(r.imported)) + '"' : "") + (r.icon === "none" || iconOf(r.icon) ? ' icon="' + r.icon + '"' : "") + (r.courtesy ? ' courtesy="1"' : "") + ' />');
        });
        L.push(t + "</mapper>");
        L.push("</stage>");
        return L.join("\n");
    }

    /* ---------- abrir un XML existente ---------- */
    /* Lectura igual a StageMapParser (PHP) y colocación igual a venueLayout.js de DeBoletoCOM. */
    var GRID = 20, AREA_MARGIN = 0.1, MIN_FIT = 0.5, MAX_FIT = 4;
    function kids(el, tag) { return el ? Array.prototype.filter.call(el.children, function (c) { return c.tagName === tag; }) : []; }
    function kid(el, tag) { return kids(el, tag)[0] || null; }
    function attr(el, n) { var v = el && el.getAttribute(n); return v == null ? "" : String(v); }
    function toInt(v) { var n = parseInt(v, 10); return isFinite(n) ? n : 0; }
    function numeric(v) { return v.trim() !== "" && isFinite(+v); }
    function exactOf(el) {
        var px = attr(el, "px"), py = attr(el, "py");
        if (!numeric(px) || !numeric(py)) return null;
        return {px: Math.round(+px * 10) / 10, py: Math.round(+py * 10) / 10};
    }
    function parsePoints(v) {
        return String(v || "").trim().split(/\s+/).filter(Boolean).map(function (pair) { var xy = pair.split(","); return {x: +xy[0], y: +xy[1]}; }).filter(function (p) { return isFinite(p.x) && isFinite(p.y); });
    }
    function shapePoints(v) { var p = parsePoints(v).map(function (q) { return {x: Math.round(q.x), y: Math.round(q.y)}; }); return p.length >= 3 ? p : null; }
    function parseStage(text) {
        var xml = new DOMParser().parseFromString(text, "application/xml");
        if (xml.getElementsByTagName("parsererror").length) throw new Error("El archivo no es un XML válido.");
        var root = xml.documentElement;
        if (!root || root.tagName !== "stage") throw new Error("No parece un mapa: falta la etiqueta <stage>.");
        var secsEl = kid(root, "sections");
        if (!secsEl || !kids(secsEl, "section").length) throw new Error("El mapa no tiene secciones (<sections>).");
        var withTables = kids(secsEl, "section").filter(function (s) { return kid(s, "tables") || kids(kid(s, "rows"), "row").some(function (r) { return r.hasAttribute("table"); }); });
        // Las mesas que hizo este mapeador traen su forma en <mapper>; las del editor anterior todavía no se editan aquí.
        var ownTables = kids(kid(root, "mapper"), "mrow").some(function (m) { return m.hasAttribute("table"); });
        if (withTables.length && !ownTables) throw new Error("Este mapa tiene mesas (sección " + attr(withTables[0], "name") + "), que el nuevo mapeador todavía no edita. Ábrelo con el editor anterior para no perderlas.");
        var sections = kids(secsEl, "section").map(function (s, idx) {
            var rows = kids(kid(s, "rows"), "row").map(function (r) {
                return {
                    y: toInt(attr(r, "y")), fila: attr(r, "fila"), table: attr(r, "table"), orientation: attr(r, "orientation") === "vertical" ? "vertical" : "horizontal", hideLabels: attr(r, "labels") === "false", icon: attr(r, "icon").trim(), courtesy: attr(r, "courtesy") === "true",
                    seats: kids(r, "seat").map(function (st) {
                        var o = {id: attr(st, "seat_id"), x: toInt(attr(st, "x"))}, e = exactOf(st);
                        if (e) { o.px = e.px; o.py = e.py; }
                        return o;
                    })
                };
            });
            var area = kid(s, "area"), color = s.hasAttribute("color") ? attr(s, "color") : "#cccccc";
            var sc = attr(s, "seat_scale"), fx = attr(s, "fit_x"), fy = attr(s, "fit_y");
            var sl = kid(s, "stage_location");
            return {
                key: String(idx), name: attr(s, "name"), sectionId: attr(s, "section_id"), localityId: attr(s, "locality_id").trim(), part: attr(s, "mapper_part"),
                color: color, areaColor: area ? (attr(area, "color") || color) : color,
                areaHidden: area ? attr(area, "hide_color").trim().toLowerCase() === "true" : false,
                areaOutline: area ? attr(area, "outline").trim().toLowerCase() === "seats" : false,
                polygon: kids(area, "vertex").map(function (v) { return {x: toInt(attr(v, "x")), y: toInt(attr(v, "y"))}; }),
                stage: sl ? {x1: toInt(attr(sl, "x1")), y1: toInt(attr(sl, "y1")), x2: toInt(attr(sl, "x2")), y2: toInt(attr(sl, "y2"))} : null,
                rows: rows, capacity: s.hasAttribute("capacity") ? toInt(attr(s, "capacity")) : null,
                tables: kids(kid(s, "tables"), "table").reduce(function (m, t) { m[attr(t, "table_id")] = {shape: attr(t, "shape") === "rect" ? "rect" : "round", sale: attr(t, "sale") === "table" ? "table" : "seat"}; return m; }, {}),
                web: attr(s, "web").trim().toLowerCase() !== "false",
                icon: attr(s, "icon").trim(),
                offset: {x: toInt(attr(s, "numx")), y: toInt(attr(s, "num"))},
                rotation: parseFloat(attr(s, "rotation")) || 0,
                fit: numeric(sc) && numeric(fx) && numeric(fy) && +sc > 0 ? {scale: +sc, x: +fx, y: +fy} : null
            };
        });
        var ms = kid(root, "main_stage"), mainStage = null;
        if (ms && toInt(attr(ms, "width")) > 0 && toInt(attr(ms, "height")) > 0) {
            mainStage = {x: toInt(attr(ms, "x")), y: toInt(attr(ms, "y")), width: toInt(attr(ms, "width")), height: toInt(attr(ms, "height")), label: ms.hasAttribute("label") ? attr(ms, "label").trim() : "ESCENARIO", points: shapePoints(attr(ms, "points")),
                shape: attr(ms, "shape") === "ellipse" ? "ellipse" : "rect", rotation: parseFloat(attr(ms, "rotation")) || 0};
        }
        var objects = kids(kid(root, "objects"), "object").map(function (o) {
            return {kind: attr(o, "kind") || "otro", shape: attr(o, "shape") === "ellipse" ? "ellipse" : "rect", x: toInt(attr(o, "x")), y: toInt(attr(o, "y")),
                width: toInt(attr(o, "width")), height: toInt(attr(o, "height")), rotation: parseFloat(attr(o, "rotation")) || 0,
                label: attr(o, "label").trim(), color: attr(o, "color") || "#7048e8", points: shapePoints(attr(o, "points"))};
        }).filter(function (o) { return o.width > 0 && o.height > 0; });
        var localities = {}, localityList = [];
        kids(kid(root, "localities"), "locality").forEach(function (l) {
            var id = attr(l, "locality_id").trim();
            if (!id || localities[id]) return;
            localities[id] = {id: id, name: attr(l, "name"), color: attr(l, "color")};
            localityList.push(localities[id]);
        });
        var gEl = kid(root, "guide"), guide = null;
        if (gEl && attr(gEl, "src") && toInt(attr(gEl, "width")) > 0 && toInt(attr(gEl, "height")) > 0) {
            guide = {src: attr(gEl, "src"), x: toInt(attr(gEl, "x")), y: toInt(attr(gEl, "y")), w: toInt(attr(gEl, "width")), h: toInt(attr(gEl, "height")), opacity: numeric(attr(gEl, "opacity")) ? +attr(gEl, "opacity") : 0.4};
        }
        var mp = kid(root, "mapper"), mapper = null;
        if (mp) {
            mapper = {
                sections: kids(mp, "msection").map(function (m) { return {sectionId: attr(m, "section_id"), points: parsePoints(attr(m, "points")), radius: +attr(m, "radius") || 0, ring: parseRing(attr(m, "ring"))}; }),
                rows: kids(mp, "mrow").map(function (m) {
                    var ids = null;
                    try { ids = attr(m, "ids") ? JSON.parse(attr(m, "ids")) : null; } catch (e) { ids = null; }
                    return {
                        sectionId: attr(m, "section_id"), label: attr(m, "fila"), points: parsePoints(attr(m, "points")), curve: +attr(m, "curve") || 0, pitch: +attr(m, "pitch") || 22,
                        start: numeric(attr(m, "start")) ? +attr(m, "start") : 1, step: +attr(m, "step") || 1, dir: attr(m, "dir") === "rtl" ? "rtl" : "ltr", gaps: attr(m, "gaps") === "1",
                        removed: attr(m, "removed").split(",").filter(function (x) { return x !== ""; }).map(Number), labels: attr(m, "labels") || "both", exact: attr(m, "exact") === "1", block: attr(m, "block"), ids: ids, icon: attr(m, "icon").trim(), courtesy: attr(m, "courtesy") === "1",
                        table: m.hasAttribute("table") ? {shape: attr(m, "table").split(",")[0] === "rect" ? "rect" : "round", sale: attr(m, "table").split(",")[1] === "table" ? "table" : "seat"} : null
                    };
                })
            };
        }
        var img = kid(root, "image");
        return {canvas: toInt(attr(img, "size")) || 2000, height: toInt(attr(img, "height")) || 0, mainStage: mainStage, objects: objects, sections: sections, localities: localities, localityList: localityList, guide: guide, mapper: mapper};
    }

    function vlSeated(sections) { return sections.filter(function (s) { return s.capacity === null && s.rows.length; }); }
    function vlPlaced(sections) { return vlSeated(sections).some(function (s) { return s.offset.x !== 0 || s.offset.y !== 0; }); }
    function vlOffsets(sections) {
        var seated = vlSeated(sections), out = {};
        if (vlPlaced(sections) || seated.length < 2) { seated.forEach(function (s) { out[s.key] = s.offset; }); return out; }
        var boxes = seated.map(function (s) {
            var xs = [], ys = s.rows.map(function (r) { return r.y; });
            s.rows.forEach(function (r) { r.seats.forEach(function (st) { xs.push(st.x); }); });
            var minX = Math.min.apply(null, xs), minY = Math.min.apply(null, ys);
            return {key: s.key, minX: minX, minY: minY, width: Math.max.apply(null, xs) - minX + 1, height: Math.max.apply(null, ys) - minY + 1};
        });
        var gap = 3, area = boxes.reduce(function (t, b) { return t + (b.width + gap) * (b.height + gap); }, 0);
        var rowWidth = Math.max.apply(null, [Math.sqrt(area) * 1.4].concat(boxes.map(function (b) { return b.width; })));
        var x = 0, y = 0, rh = 0;
        boxes.forEach(function (b) {
            if (x > 0 && x + b.width > rowWidth) { x = 0; y += rh + gap; rh = 0; }
            out[b.key] = {x: x - b.minX, y: y - b.minY};
            x += b.width + gap; rh = Math.max(rh, b.height);
        });
        return out;
    }
    function vlRotate(p, c, rad) {
        if (!rad) return p;
        var k = Math.cos(rad), s = Math.sin(rad), dx = p.x - c.x, dy = p.y - c.y;
        return {x: c.x + dx * k - dy * s, y: c.y + dx * s + dy * k};
    }
    function vlRad(s) { return (Number(s.rotation) || 0) * Math.PI / 180; }
    function vlExact(it) { return it && isFinite(it.px) && isFinite(it.py) && it.px !== undefined && it.py !== undefined; }
    function vlPoly(s) { return s.polygon.length >= 3 ? s.polygon : null; }
    function vlAreaFit(s, off) {
        var poly = vlPoly(s); if (!poly) return null;
        var cells = [];
        s.rows.forEach(function (r) { r.seats.forEach(function (st) { if (!vlExact(st)) cells.push({x: st.x + off.x, y: r.y + off.y}); }); });
        if (!cells.length) return null;
        var rad = vlRad(s), xs = cells.map(function (c) { return c.x; }), ys = cells.map(function (c) { return c.y; });
        var sb = {minX: Math.min.apply(null, xs) - 0.5, minY: Math.min.apply(null, ys) - 0.5, maxX: Math.max.apply(null, xs) + 0.5, maxY: Math.max.apply(null, ys) + 0.5};
        var pc = poly.map(function (p) { return {x: p.x / GRID, y: p.y / GRID}; });
        var pxs = pc.map(function (p) { return p.x; }), pys = pc.map(function (p) { return p.y; });
        var pivot = {x: (Math.min.apply(null, pxs) + Math.max.apply(null, pxs)) / 2, y: (Math.min.apply(null, pys) + Math.max.apply(null, pys)) / 2};
        var up = pc.map(function (p) { return vlRotate(p, pivot, -rad); });
        var uxs = up.map(function (p) { return p.x; }), uys = up.map(function (p) { return p.y; });
        var ab = {minX: Math.min.apply(null, uxs), minY: Math.min.apply(null, uys), maxX: Math.max.apply(null, uxs), maxY: Math.max.apply(null, uys)};
        var aw = (ab.maxX - ab.minX) * (1 - AREA_MARGIN * 2), ah = (ab.maxY - ab.minY) * (1 - AREA_MARGIN * 2);
        var size = Math.max(MIN_FIT, Math.min(MAX_FIT, aw / (sb.maxX - sb.minX), ah / (sb.maxY - sb.minY)));
        return {size: size, radians: rad, pivot: pivot, fromX: (sb.minX + sb.maxX) / 2, fromY: (sb.minY + sb.maxY) / 2, toX: (ab.minX + ab.maxX) / 2, toY: (ab.minY + ab.maxY) / 2};
    }
    function vlPlacer(s, off, placed) {
        var saved = placed ? s.fit : null;
        var mixed = s.rows.some(function (r) { return r.seats.some(vlExact); });
        var fit = placed && !saved && !mixed ? vlAreaFit(s, off) : null;
        var rad = placed ? vlRad(s) : 0;
        var xs = [], ys = [];
        s.rows.forEach(function (r) { r.seats.forEach(function (st) { xs.push(st.x + off.x); ys.push(r.y + off.y); }); });
        var c = {x: (Math.min.apply(null, xs) + Math.max.apply(null, xs)) / 2, y: (Math.min.apply(null, ys) + Math.max.apply(null, ys)) / 2};
        return function (cx, cy, exact) {
            if (saved) {
                var nat = exact ? {x: exact.px / GRID, y: exact.py / GRID} : vlRotate({x: cx + off.x, y: cy + off.y}, c, rad);
                return {x: nat.x * saved.scale + saved.x / GRID, y: nat.y * saved.scale + saved.y / GRID, size: saved.scale, how: exact ? "exact" : "saved"};
            }
            if (placed && exact) return {x: exact.px / GRID, y: exact.py / GRID, size: 1, how: "exact"};
            var x = cx + off.x, y = cy + off.y;
            var p = fit ? vlRotate({x: fit.toX + (x - fit.fromX) * fit.size, y: fit.toY + (y - fit.fromY) * fit.size}, fit.pivot, fit.radians) : vlRotate({x: x, y: y}, c, rad);
            return {x: p.x, y: p.y, size: fit ? fit.size : 1, how: fit ? "fit" : rad ? "rotated" : "cell"};
        };
    }
    /* Asientos en px del mapa completo, tal como los dibuja DeBoletoCOM (VenueCanvas: celda × 20). */
    function venuePoints(st) {
        var placed = vlPlaced(st.sections), offs = vlOffsets(st.sections), out = [];
        vlSeated(st.sections).forEach(function (s) {
            var place = vlPlacer(s, offs[s.key] || {x: 0, y: 0}, placed);
            s.rows.forEach(function (r, ri) {
                r.seats.forEach(function (seat) {
                    var p = place(seat.x, r.y, vlExact(seat) ? seat : null);
                    out.push({section: s.key, row: ri, id: seat.id, x: p.x * GRID, y: p.y * GRID, size: p.size, how: p.how});
                });
            });
        });
        return {placed: placed, offsets: offs, seats: out};
    }

    function median(a) { var b = a.slice().sort(function (x, y) { return x - y; }); return b.length ? b[Math.floor(b.length / 2)] : 0; }
    /* Fila del XML -> fila del mapeador: si los asientos van en línea y a paso parejo queda como fila editable
       (con huecos quitados); si no, conserva cada asiento en su posición exacta. */
    function rowFromSeats(pts, fila, unit) {
        var a = pts[0], far = pts.reduce(function (m, p) { return dist(a, p) > dist(a, m) ? p : m; }, a);
        var L0 = dist(a, far), ux = L0 > 0.5 ? (far.x - a.x) / L0 : 1, uy = L0 > 0.5 ? (far.y - a.y) / L0 : 0;
        var proj = function (p) { return (p.x - a.x) * ux + (p.y - a.y) * uy; };
        var sorted = pts.slice().sort(function (p, q) { return proj(p) - proj(q) || p.x - q.x || p.y - q.y; });
        var label = fila || (String(pts[0].id).match(/^[A-Za-z]+/) || [""])[0] || "?";
        var base = {label: label, labels: "both", pitch: unit};
        if (sorted.length === 1) {
            var p0 = sorted[0];
            return newRow([{x: p0.x, y: p0.y}, {x: p0.x, y: p0.y}], Object.assign(base, {imported: {0: p0.id}}));
        }
        var gaps = [];
        for (var i = 1; i < sorted.length; i++) gaps.push(dist(sorted[i - 1], sorted[i]));
        var pos = gaps.filter(function (g) { return g > 0.5; }), d = pos.length ? Math.min.apply(null, pos) : 0;
        var first = sorted[0], last = sorted[sorted.length - 1], L = dist(first, last);
        var lx = L ? (last.x - first.x) / L : 1, ly = L ? (last.y - first.y) / L : 0;
        var straight = d > 0 && pos.length === gaps.length && sorted.every(function (p) { return Math.abs((p.x - first.x) * -ly + (p.y - first.y) * lx) <= d * 0.2; }) &&
            gaps.every(function (g) { var k = g / d; return Math.abs(k - Math.round(k)) <= 0.12; });
        if (straight) {
            var slots = [0];
            gaps.forEach(function (g) { slots.push(slots[slots.length - 1] + Math.round(g / d)); });
            var total = slots[slots.length - 1], have = {}, ids = {};
            slots.forEach(function (sl, j) { have[sl] = 1; ids[sl] = sorted[j].id; });
            var removed = [];
            for (var k = 0; k <= total; k++) if (!have[k]) removed.push(k);
            return newRow([{x: first.x, y: first.y}, {x: last.x, y: last.y}], Object.assign(base, {pitch: L / total, removed: removed, imported: ids}));
        }
        var ex = {};
        sorted.forEach(function (p, j) { ex[j] = p.id; });
        return newRow(sorted.map(function (p) { return {x: p.x, y: p.y}; }), Object.assign(base, {exact: true, pitch: Math.min(unit, median(pos) || unit), imported: ex}));
    }
    /* Si la numeración normal (inicio, paso, sentido, huecos) reproduce los ids del XML, la fila queda con numeración editable. */
    function adoptNumbering(r) {
        var ids = r.imported, keys = Object.keys(ids), nums = [];
        keys.forEach(function (k) { var id = ids[k]; if (id.indexOf(r.label) === 0 && /^\d+$/.test(id.slice(r.label.length))) nums.push(+id.slice(r.label.length)); });
        if (nums.length !== keys.length || !nums.length) return;
        nums.sort(function (x, y) { return x - y; });
        var step = nums.length > 1 && nums.every(function (n, i) { return i === 0 || n - nums[i - 1] === 2; }) ? 2 : 1;
        delete r.imported;
        var best = null;
        ["ltr", "rtl"].forEach(function (dir) {
            [false, true].forEach(function (gc) {
                r.dir = dir; r.gapsCount = gc; r.start = nums[0]; r.step = step;
                var ok = rowSeats(r).every(function (s) { return s.off || s.id === ids[s.i]; });
                if (ok && !best) best = {dir: dir, gc: gc};
            });
        });
        if (best) { r.dir = best.dir; r.gapsCount = best.gc; r.start = nums[0]; r.step = step; }
        else { r.imported = ids; r.dir = "ltr"; r.gapsCount = false; r.start = nums[0]; r.step = step; }
    }
    function importXml(text, fileName) {
        var st = parseStage(text), vp = venuePoints(st), rep = {seats: 0, exact: 0, keptIds: 0, rows: 0, placeholders: 0, ignored: [], restored: 0};
        var nd = {name: (fileName || "Mapa importado").replace(/\.xml$/i, ""), width: 0, height: 0, zones: [], sections: [], rows: [], objects: [], guide: null};
        var zoneById = {};
        var addZone = function (z) { zoneById[z.id] = z; nd.zones.push(z); return z; };
        var usable = function (c) { return c && /^#[0-9a-f]{3,8}$/i.test(c) && !/^#c{6}$/i.test(c) ? c : null; };
        if (zonesFixed) opts.zones.forEach(function (z) { addZone({id: String(z.id), name: String(z.name), color: usable(z.color), price: z.price || 0, capacity: z.capacity != null ? z.capacity : null}); });
        else st.localityList.forEach(function (l) { addZone({id: l.id, name: l.name || "Zona " + l.id, color: usable(l.color), price: 0}); });
        st.sections.forEach(function (s) {
            if (!s.localityId) return;
            var z = zoneById[s.localityId];
            if (!z) { var loc = st.localities[s.localityId]; z = addZone({id: s.localityId, name: (loc && loc.name) || s.name || "Zona " + s.localityId, color: null, price: 0, foreign: zonesFixed}); }
            if (!z.color) z.color = usable(s.color) || usable(s.areaColor) || usable((st.localities[s.localityId] || {}).color);
        });
        nd.zones.forEach(function (z, i) { if (!z.color) z.color = PAL[i % PAL.length]; });
        var bySection = {};
        vp.seats.forEach(function (p) { ((bySection[p.section] = bySection[p.section] || {})[p.row] = bySection[p.section][p.row] || []).push(p); });
        var pending = [], areaOf = {}, bySid = {};
        // Las áreas se toman tal cual si los asientos ya están colocados o si el mapa solo tiene áreas (aros, generales):
        // en los dos casos sus vértices ya son coordenadas del mapa.
        var absolute = vp.placed || !vlSeated(st.sections).length;
        var prev = doc; doc = nd;
        st.sections.forEach(function (s, i) {
            var zid = s.localityId && zoneById[s.localityId] ? s.localityId : null;
            var parent = s.part && bySid[s.part] ? bySid[s.part] : null;
            var sc = parent || newSection([], {name: s.name || s.sectionId || "Sección " + (i + 1), sectionId: s.sectionId, zoneId: zid, hideColor: s.areaHidden, outline: s.areaOutline, general: s.capacity !== null, capacity: s.capacity || 0, web: s.web, icon: iconOf(s.icon) ? s.icon : ""});
            var rows = [];
            if (s.capacity === null) {
                var tableGroups = {}, tableOrder = [], tableCourtesy = {};
                s.rows.forEach(function (xr, ri) {
                    var pts = (bySection[s.key] || {})[ri];
                    if (!pts || !pts.length) return;
                    // Las sillas de una mesa vienen en varias <row table="M1">: se juntan en una sola mesa.
                    if (xr.table) { if (!tableGroups[xr.table]) { tableGroups[xr.table] = []; tableOrder.push(xr.table); } tableGroups[xr.table] = tableGroups[xr.table].concat(pts); if (xr.courtesy) tableCourtesy[xr.table] = true; return; }
                    var r = rowFromSeats(pts, xr.fila, GRID * (pts[0].size || 1));
                    r.sectionId = sc.id; r.blockId = "x" + s.key; r.fromXml = true;
                    if (parent && zid !== parent.zoneId) r.zoneId = zid;
                    if (xr.hideLabels) r.labels = "none";
                    if (xr.courtesy) r.courtesy = true;
                    if (xr.icon === "none" || (iconOf(xr.icon) && xr.icon !== sc.icon)) r.icon = xr.icon;
                    if (r.imported) adoptNumbering(r);
                    if (r.exact) rep.exact++;
                    if (r.imported) rep.keptIds++;
                    rep.seats += pts.length; rep.rows++;
                    rows.push(r);
                });
                tableOrder.forEach(function (name) {
                    var pts = tableGroups[name], r = rowFromSeats(pts, name, GRID * (pts[0].size || 1));
                    if (!r.exact) { r.path = rowPoints(r); r.exact = true; }
                    r.table = s.tables[name] || {shape: "round", sale: "seat"}; r.labels = "none";
                    if (tableCourtesy[name]) r.courtesy = true;
                    r.sectionId = sc.id; r.blockId = "x" + s.key; r.fromXml = true;
                    if (parent && zid !== parent.zoneId) r.zoneId = zid;
                    rep.seats += pts.length; rep.rows++;
                    rows.push(r);
                });
            } else if (s.rows.length) rep.ignored.push("asientos de la sección general «" + s.name + "» (DeBoletoCOM tampoco los dibuja)");
            nd.rows = nd.rows.concat(rows);
            if (parent) return;
            bySid[s.sectionId] = sc;
            var poly = absolute ? vlPoly(s) : null;
            if (poly) { sc.points = poly.map(function (p) { return {x: p.x, y: p.y}; }); areaOf[sc.id] = sc.points; }
            else if (rows.length) sc.points = frameAround(rows);
            else pending.push(sc);
            nd.sections.push(sc);
        });
        if (st.mapper && absolute) {
            var taken = new Set();
            st.mapper.sections.forEach(function (ms) {
                var sc = bySid[ms.sectionId], area = sc && areaOf[sc.id];
                if (!area || ms.points.length < 3) return;
                var exp = roundedPoints(ms.points, ms.radius);
                // Con el área siguiendo a los asientos los vértices son el contorno, no la forma dibujada: se recupera tal cual.
                var same = exp.length === area.length && exp.every(function (p, i) { return Math.abs(p.x - area[i].x) <= 1 && Math.abs(p.y - area[i].y) <= 1; });
                if (same || sc.outline) { sc.points = ms.points; sc.radius = ms.radius; if (ms.ring && !sc.outline) sc.ring = ms.ring; }
            });
            st.mapper.rows.forEach(function (mr) {
                var sc = bySid[mr.sectionId];
                if (!sc || mr.points.length < 2) return;
                var cand = newRow(mr.points, {sectionId: sc.id, label: mr.label, curve: mr.curve, pitch: mr.pitch, start: mr.start, step: mr.step, dir: mr.dir, gapsCount: mr.gaps, removed: mr.removed, labels: mr.labels, blockId: mr.block || null, fromXml: true, icon: mr.icon === "none" || iconOf(mr.icon) ? mr.icon : "", courtesy: mr.courtesy});
                if (mr.exact) cand.exact = true;
                if (mr.table) { cand.table = mr.table; cand.labels = "none"; }
                if (mr.ids) cand.imported = mr.ids;
                var cs = liveSeats(cand);
                if (!cs.length) return;
                var pos = {};
                cs.forEach(function (s) { pos[s.id] = s; });
                var match = nd.rows.filter(function (r) {
                    if (r.sectionId !== sc.id || taken.has(r.id)) return false;
                    var ls = liveSeats(r);
                    return ls.length === cs.length && ls.every(function (s) { var q = pos[s.id]; return q && Math.abs(q.x - s.x) <= 1.5 && Math.abs(q.y - s.y) <= 1.5; });
                })[0];
                if (!match) return;
                cand.zoneId = match.zoneId;
                taken.add(cand.id);
                nd.rows[nd.rows.indexOf(match)] = cand;
                rep.restored++;
            });
        }
        if (vp.placed) {
            var withPoints = function (o, pts) { if (pts) o.points = pts; return o; };
            if (st.mainStage) nd.objects.push(withPoints({id: uid("o"), kind: "escenario", shape: st.mainStage.shape, rotation: st.mainStage.points ? 0 : st.mainStage.rotation, x: st.mainStage.x, y: st.mainStage.y, w: st.mainStage.width, h: st.mainStage.height, label: st.mainStage.label, color: "#111827"}, st.mainStage.points));
            st.objects.forEach(function (o) { if (o.kind === "mesa") return; nd.objects.push(withPoints({id: uid("o"), kind: o.kind, shape: o.shape, rotation: o.points ? 0 : o.rotation, x: o.x, y: o.y, w: o.width, h: o.height, label: o.label, color: o.color}, o.points)); });
        } else {
            if (st.mainStage || st.objects.length) rep.ignored.push("escenario y objetos (sin desplazamientos DeBoletoCOM no los dibuja)");
            var seated = vlSeated(st.sections);
            if (seated.length === 1 && seated[0].stage) {
                var s1 = seated[0], pl = vlPlacer(s1, vp.offsets[s1.key] || {x: 0, y: 0}, false), a = pl(s1.stage.x1, s1.stage.y1), b = pl(s1.stage.x2, s1.stage.y2);
                var x1 = Math.min(a.x, b.x) - 0.5, y1 = Math.min(a.y, b.y) - 0.5, x2 = Math.max(a.x, b.x) + 0.5, y2 = Math.max(a.y, b.y) + 0.5;
                nd.objects.push({id: uid("o"), kind: "escenario", x: Math.round(x1 * GRID), y: Math.round(y1 * GRID), w: Math.round((x2 - x1) * GRID), h: Math.max(30, Math.round((y2 - y1) * GRID)), label: "ESCENARIO", color: "#111827"});
            }
        }
        var all = [];
        nd.sections.forEach(function (s) { all = all.concat(s.points); });
        nd.rows.forEach(function (r) { all = all.concat(rowSeats(r)); });
        nd.objects.forEach(function (o) { all.push({x: o.x, y: o.y}, {x: o.x + o.w, y: o.y + o.h}); });
        var bb = all.length ? bbox(all) : {x1: 0, y1: 0, x2: 0, y2: 0};
        pending.forEach(function (sc, j) {
            var x = bb.x2 + 60, y = bb.y1 + j * 140;
            sc.points = [{x: x, y: y}, {x: x + 240, y: y}, {x: x + 240, y: y + 110}, {x: x, y: y + 110}];
            rep.placeholders++;
        });
        nd.sections = nd.sections.filter(function (s) { return s.points.length >= 3; });
        if (st.guide) nd.guide = {x: st.guide.x, y: st.guide.y, w: st.guide.w, h: st.guide.h, opacity: st.guide.opacity, locked: true, visible: true, src: st.guide.src};
        else if (prev.guide && !prev.guide.src) nd.guide = prev.guide;
        all = [];
        nd.sections.forEach(function (s) { all = all.concat(s.points); });
        nd.rows.forEach(function (r) { all = all.concat(rowSeats(r)); });
        nd.objects.forEach(function (o) { all.push({x: o.x + o.w, y: o.y + o.h}); });
        if (nd.guide) all.push({x: nd.guide.x + nd.guide.w, y: nd.guide.y + nd.guide.h});
        bb = all.length ? bbox(all) : {x1: 0, y1: 0, x2: 1500, y2: 1450};
        nd.width = Math.max(st.canvas, Math.ceil(bb.x2 + 40)); nd.height = Math.max(st.height, Math.ceil(bb.y2 + 40), 600);
        doc = prev;
        rep.placed = vp.placed; rep.sections = nd.sections.length; rep.zones = nd.zones.length; rep.xmlSeats = vp.seats.length;
        return {doc: nd, report: rep, guideSrc: nd.guide ? (nd.guide.src || (prev.guide === nd.guide ? guideSrc : null)) : null};
    }
    function openXmlText(text, fileName, quiet) {
        var res = importXml(text, fileName);
        doc = res.doc; guideSrc = res.guideSrc; sel = {kind: null, ids: []}; tool = "select"; draft = null; seatCache.clear(); loadError = "";
        commit(); fit();
        var r = res.report, live = doc.rows.reduce(function (t, x) { return t + liveSeats(x).length; }, 0);
        var notes = [];
        if (live !== r.xmlSeats) notes.push("El XML trae " + r.xmlSeats + " asientos y se cargaron " + live + ".");
        if (!r.placed) notes.push("El XML no traía posiciones del mapa general: las secciones quedan acomodadas como las mostraba DeBoletoCOM y al guardar se fijan así.");
        if (r.placeholders) notes.push(r.placeholders + " sección(es) sin área quedaron como rectángulo a la derecha.");
        if (r.ignored.length) notes.push("No se importó: " + r.ignored.join("; ") + ".");
        if (quiet && !notes.length) return res;
        var msg = r.sections + " secciones · " + r.rows + " filas · " + live + " asientos. " + notes.join(" ");
        if (!quiet) {
            if (r.exact) msg += " " + r.exact + " fila(s) curvas o irregulares conservan cada asiento en su lugar.";
            if (r.keptIds) msg += " " + r.keptIds + " fila(s) conservan sus números originales.";
        }
        toast(msg);
        clearTimeout(toast.t); toast.t = setTimeout(function () { $("#toast").classList.remove("show"); }, 12000);
        return res;
    }
    function openModal() { $("#openerr").textContent = ""; $("#openmodal").classList.add("show"); }
    function closeModal() { $("#openmodal").classList.remove("show"); }
    function tryOpen(text, name) {
        try { openXmlText(text, name); closeModal(); $("#openta").value = ""; }
        catch (err) { openModal(); $("#openerr").textContent = err.message || String(err); }
    }
    function readXmlFile(file) {
        if (!file) return;
        var rd = new FileReader();
        rd.onload = function () { tryOpen(String(rd.result), file.name); };
        rd.onerror = function () { openModal(); $("#openerr").textContent = "No se pudo leer el archivo."; };
        rd.readAsText(file);
    }
    $("#open").onclick = openModal;
    $("#openclose").onclick = closeModal;
    $("#openpick").onclick = function () { $("#xmlfile").click(); };
    $("#opengo").onclick = function () { var t = $("#openta").value.trim(); if (!t) { $("#openerr").textContent = "Pega el XML o elige un archivo."; return; } tryOpen(t, "Mapa pegado"); };
    $("#xmlfile").addEventListener("change", function (e) { readXmlFile(e.target.files[0]); e.target.value = ""; });
    $("#openmodal").addEventListener("click", function (e) { if (e.target.id === "openmodal") closeModal(); });
    (function () {
        var drop = $("#drop"), stage = $("#stage");
        var isFile = function (e) { return e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types || [], "Files") >= 0; };
        [drop, stage].forEach(function (el) {
            el.addEventListener("dragover", function (e) { if (!isFile(e)) return; e.preventDefault(); el.classList.add(el === drop ? "on" : "dragging"); });
            el.addEventListener("dragleave", function () { el.classList.remove("on", "dragging"); });
            el.addEventListener("drop", function (e) {
                if (!isFile(e)) return;
                e.preventDefault(); el.classList.remove("on", "dragging");
                var f = e.dataTransfer.files[0];
                if (!f) return;
                if (/^image\//.test(f.type)) { guideFromFile(f); return; }
                readXmlFile(f);
            });
        });
    })();



    /* ---------- guardar ---------- */
    function isDirty() { return savedJson !== null && JSON.stringify(doc) !== savedJson; }
    function goTo(url) {
        if (!url) return;
        if (isDirty() && !window.confirm("Tienes cambios sin guardar. ¿Salir de todos modos?")) return;
        savedJson = JSON.stringify(doc);
        window.location.href = url;
    }
    function showMessage(title, items, buttons) {
        $("#msgtitle").textContent = title;
        $("#msgbody").innerHTML = Array.isArray(items) ? "<ul>" + items.map(function (i) { return "<li>" + esc(i) + "</li>"; }).join("") + "</ul>" : items;
        var foot = $("#msgfoot");
        foot.innerHTML = "";
        (buttons || [["Entendido", "primary", null]]).forEach(function (b) {
            var el = document.createElement("button");
            el.className = "btn " + (b[1] || "");
            el.textContent = b[0];
            el.onclick = function () { $("#msgmodal").classList.remove("show"); if (b[2]) b[2](); };
            foot.appendChild(el);
        });
        $("#msgmodal").classList.add("show");
    }
    function save(asNew) {
        if (saving) return Promise.resolve(false);
        if (loadError) { showMessage("No se puede guardar", [loadError]); return Promise.resolve(false); }
        if (!opts.onSave) { toast("Este mapeador no tiene dónde guardar."); return Promise.resolve(false); }
        var errs = issues().filter(function (i) { return i.lvl === "err"; });
        if (errs.length) { showMessage("Revisa el mapa antes de guardar", errs.map(function (i) { return i.text; })); return Promise.resolve(false); }
        if (asNew && !window.confirm(opts.copyConfirm || "Se creará una copia de este mapa. ¿Continuar?")) return Promise.resolve(false);
        var xml = toXml(), snapshot = JSON.stringify(doc);
        saving = true; renderTop();
        return Promise.resolve().then(function () { return opts.onSave(xml, {asNew: !!asNew}); }).then(function (res) {
            res = res || {ok: true};
            if (!res.ok) { showMessage("No se pudo guardar", res.errors && res.errors.length ? res.errors : ["Error desconocido."]); return false; }
            savedJson = snapshot;
            var w = res.warnings || [];
            toast((res.message || "Mapa guardado.") + (w.length ? " Atención: " + w.join(" ") : ""));
            if (w.length) { clearTimeout(toast.t); toast.t = setTimeout(function () { $("#toast").classList.remove("show"); }, 9000); }
            if (res.redirect) setTimeout(function () { window.location.href = res.redirect; }, w.length ? 2500 : 700);
            return true;
        }).catch(function (err) {
            showMessage("No se pudo guardar", [(err && err.message) || "No se pudo conectar con el servidor."]);
            return false;
        }).then(function (ok) { saving = false; renderTop(); return ok; });
    }

    $("#web").hidden = !opts.onPreview;
    if (opts.previewLabel) $("#web").textContent = opts.previewLabel;
    $("#savecopy").hidden = !opts.allowCopy;
    if (opts.copyLabel) $("#savecopy").textContent = opts.copyLabel;
    $("#exit").hidden = !opts.exitUrl;
    if (opts.exitUrl) $("#exit").setAttribute("href", opts.exitUrl);
    if (!opts.onSave) $("#save").hidden = true;
    // Descargar el XML: solo en el mapeador de deboletoadmin (allowDownload), no en DeBoletoCOM.
    $("#xmldl").hidden = $("#xmldl2").hidden = !opts.allowDownload;
    on(window, "beforeunload", function (e) { if (isDirty()) { e.preventDefault(); e.returnValue = ""; } });
    on(window, "resize", function () { renderCanvas(); });

    /* ---------- inicio ---------- */
    doc = emptyDoc(); baseline = JSON.stringify(doc);
    if (opts.xml && String(opts.xml).trim()) {
        try { openXmlText(String(opts.xml), opts.title, true); }
        catch (err) { loadError = err && err.message ? err.message : String(err); doc = emptyDoc(); }
    }
    past = []; future = []; baseline = JSON.stringify(doc); savedJson = baseline;
    render();
    requestAnimationFrame(fit);
    var ro = typeof ResizeObserver !== "undefined" ? new ResizeObserver(function () { renderCanvas(); }) : null;
    if (ro) ro.observe(host);

    return {
        getXml: toXml,
        isDirty: isDirty,
        save: save,
        open: function (xml, name) { return openXmlText(xml, name); },
        markSaved: function () { savedJson = JSON.stringify(doc); renderTop(); },
        destroy: function () {
            listeners.forEach(function (l) { l[0].removeEventListener(l[1], l[2], l[3]); });
            if (ro) ro.disconnect();
            R.innerHTML = "";
        },
        debug: {get doc() { return doc; }, get view() { return view; }, issues: issues, rowSeats: rowSeats, liveSeats: liveSeats, select: select, resizeRows: resizeRows, parseStage: parseStage, venuePoints: venuePoints, openXmlText: openXmlText}
    };

}

var api = {mount: mount, version: "1.0.0"};
root.Mapeador = api;
if (typeof module !== "undefined" && module.exports) module.exports = api;
})(typeof globalThis !== "undefined" ? globalThis : window);
