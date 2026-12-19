# Genera 3 propuestas de panel (HTML autónomo, sin dependencias). Datos de ejemplo, no reales.
ICON = {
 'home':'<path d="M3 11l9-8 9 8M5 10v10h5v-6h4v6h5V10"/>',
 'bank':'<path d="M3 10l9-6 9 6M5 10v8m4-8v8m6-8v8m4-8v8M3 20h18"/>',
 'coin':'<circle cx="12" cy="12" r="9"/><path d="M12 7v10M9.5 9.5c0-1 1-1.5 2.5-1.5s2.5.6 2.5 1.6-1 1.4-2.5 1.8-2.5.8-2.5 1.8 1 1.6 2.5 1.6 2.5-.5 2.5-1.5"/>',
 'swap':'<path d="M4 8h14l-3-3m3 11H6l3 3"/>',
 'users':'<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.5 3-6 6.5-6s6.5 2.5 6.5 6M16 5a3.5 3.5 0 010 7M18 14c2.5.6 3.5 2.6 3.5 5"/>',
 'file':'<path d="M6 3h8l5 5v13H6zM14 3v5h5M9 13h7M9 17h7"/>',
 'up':'<path d="M12 20V6m0 0l-5 5m5-5l5 5"/>',
 'shield':'<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/>',
 'log':'<path d="M5 4h14v16H5zM9 9h6M9 13h6M9 17h3"/>',
 'bell':'<path d="M6 17V11a6 6 0 0112 0v6l2 2H4zM10 21h4"/>',
 'search':'<circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/>',
 'build':'<path d="M4 21V5l8-2v18M12 9l8 2v10M8 8h.01M8 12h.01M8 16h.01M16 14h.01M16 18h.01"/>',
 'plus':'<path d="M12 5v14M5 12h14"/>',
 'check':'<path d="M5 13l4 4L19 7"/>',
 'xls':'<path d="M6 3h8l5 5v13H6zM14 3v5h5M9 12l4 5M13 12l-4 5"/>',
}
def ic(n, s=18): return f'<svg width="{s}" height="{s}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">{ICON[n]}</svg>'

KPI = [('Liquidez disponible','S/ 285,000','Al corte 16/12/2026','coin'),
       ('Deuda financiera','S/ 280,000','3 préstamos vigentes','bank'),
       ('Por cobrar vencido','S/ 36,000','3 documentos','file'),
       ('Costo laboral del mes','S/ 111,000','27 personas','users')]
FILAS = [('Empresa Demo C','Bancos y caja','BCP · 16/12/2026','Registrado'),
         ('Empresa Demo B','Dotación','Dic-2026 · Operaciones','Registrado'),
         ('Empresa Demo A','Por cobrar','F001-1 · S/ 12,000','Registrado'),
         ('Empresa Demo B','Préstamos','Banco Demo · S/ 100,000','Validado')]
MENU = [('home','Inicio'),('build','Empresas'),('bank','Bancos y caja'),('coin','Préstamos'),('file','Por cobrar y pagar'),('up','Ingresos y egresos'),('swap','Transferencias internas'),('users','Dotación y costo de personal'),('shield','Obligaciones laborales'),('xls','Cargar Excel')]
BARS = [('Demo A',150,31),('Demo B',170,34),('Demo C',190,37)]

def chart(w=520,h=190,c1='#1b4f9c',c2='#c8d4e6'):
    mx=200; bw=34; g=[]
    for i,(n,a,b) in enumerate(BARS):
        x=60+i*150
        ha=a/mx*(h-50); hb=b/mx*(h-50)
        g.append(f'<rect x="{x}" y="{h-30-ha}" width="{bw}" height="{ha}" rx="3" fill="{c1}"/><rect x="{x+bw+6}" y="{h-30-hb}" width="{bw}" height="{hb}" rx="3" fill="{c2}"/><text x="{x+bw}" y="{h-10}" text-anchor="middle" font-size="12" fill="#64748b">{n}</text>')
    for k in range(4):
        y=h-30-k*(h-50)/3
        g.append(f'<line x1="40" x2="{w-10}" y1="{y}" y2="{y}" stroke="#e2e8f0"/><text x="34" y="{y+4}" text-anchor="end" font-size="10" fill="#94a3b8">{int(k*mx/3)}k</text>')
    return f'<svg viewBox="0 0 {w} {h}" width="100%" role="img" aria-label="Ventas cobradas frente a costo laboral">{"".join(g)}</svg>'

def chip(e): return f'<span class="chip {"ok" if e=="Validado" else "warn"}">{e}</span>'
def tabla(): 
    r=''.join(f'<tr><td><b>{a}</b></td><td>{b}</td><td>{c}</td><td>{chip(d)}</td><td class="act"><button class="btn sm ghost">Ver</button><button class="btn sm ghost">{"Reabrir" if d=="Validado" else "Validar"}</button></td></tr>' for a,b,c,d in FILAS)
    return f'<table><thead><tr><th>Empresa</th><th>Registro</th><th>Detalle</th><th>Estado</th><th></th></tr></thead><tbody>{r}</tbody></table>'

BASE = '''*{box-sizing:border-box}body{margin:0;font-family:"IBM Plex Sans","Segoe UI",system-ui,sans-serif;color:#0f172a;font-size:14px}
button{font:inherit;cursor:pointer}svg{flex:none}
.btn{display:inline-flex;align-items:center;gap:8px;border-radius:8px;padding:9px 14px;font-weight:500;border:1px solid transparent}
.btn.sm{padding:5px 10px;font-size:13px}
.btn.pri{background:var(--corp);color:#fff}.btn.pri:hover{background:var(--corp2)}
.btn.out{background:#fff;border-color:#cbd5e1;color:#334155}.btn.out:hover{background:#f8fafc}
.btn.ghost{background:transparent;border-color:transparent;color:var(--corp)}.btn.ghost:hover{background:#eef3fb}
.btn.dan{background:#fff;border-color:#fca5a5;color:#b91c1c}
.chip{border-radius:99px;padding:2px 10px;font-size:12px;font-weight:500}.chip.ok{background:#d1fae5;color:#065f46}.chip.warn{background:#fef3c7;color:#92400e}
table{width:100%;border-collapse:collapse}th{text-align:left;color:#64748b;font-weight:500;padding:10px 14px;background:#f8fafc;font-size:13px}
td{padding:11px 14px;border-top:1px solid #eef2f7}.act{text-align:right;white-space:nowrap}
.demo{font-size:12px;color:#92400e;background:#fffbeb;border:1px solid #fde68a;border-radius:6px;padding:3px 8px}
'''

def page(titulo, css, body):
    return f'<!doctype html><html lang="es"><head><meta charset="utf-8"><title>{titulo}</title><meta name="viewport" content="width=device-width,initial-scale=1"><style>:root{{--corp:#1b4f9c;--corp2:#163f7d;--marino:#081529;--marino2:#0f2242}}{BASE}{css}</style></head><body>{body}</body></html>'

# ---------- Diseño 1: lateral oscuro clásico ----------
def d1():
    nav=''.join(f'<a class="{"on" if n=="Inicio" else ""}">{ic(i)}<span>{n}</span></a>' for i,n in MENU)
    kp=''.join(f'<div class="kpi"><div class="kl">{a}</div><div class="kv">{b}</div><div class="ks">{c}</div></div>' for a,b,c,_ in KPI)
    css='''.app{display:flex;min-height:100vh;background:#f1f5f9}
aside{width:250px;background:linear-gradient(180deg,#081529,#0f2242);color:#cbd5e1;padding:16px 12px;display:flex;flex-direction:column}
.logo{display:flex;gap:10px;align-items:center;color:#fff;font-weight:600;font-size:17px;padding:4px 8px 18px}
.mk{width:26px;height:26px;display:grid;grid-template:1fr 1fr/1fr 1fr;gap:3px}.mk i{background:#fff;border-radius:3px}.mk i:nth-child(n+2){opacity:.55}
aside nav a{display:flex;gap:10px;align-items:center;padding:9px 12px;border-radius:8px;margin-bottom:2px;color:#cbd5e1}
aside nav a.on{background:var(--corp);color:#fff}.sec{font-size:11px;letter-spacing:.08em;text-transform:uppercase;color:#64748b;padding:16px 12px 6px}
.me{margin-top:auto;border-top:1px solid #1e3050;padding:12px 8px;font-size:13px}.me b{color:#fff;display:block}
main{flex:1;padding:24px 28px;min-width:0}.top{display:flex;justify-content:space-between;align-items:center;margin-bottom:18px;gap:12px}
h1{margin:0;font-size:22px}.sub{color:#64748b;margin-top:2px}.acc{display:flex;gap:8px}
.kpis{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin-bottom:16px}
.kpi{background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:16px;border-top:3px solid var(--corp)}.kl{color:#64748b;font-size:13px}.kv{font-size:24px;font-weight:600;margin:6px 0 2px}.ks{font-size:12px;color:#94a3b8}
.grid{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.35fr);gap:14px}.card td,.card th{padding:10px 10px;font-size:13px}.card{background:#fff;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden}
.card h3{margin:0;padding:14px 16px;font-size:15px;border-bottom:1px solid #eef2f7;display:flex;justify-content:space-between;align-items:center}.pad{padding:14px 16px}
.leg{display:flex;gap:14px;font-size:12px;color:#64748b;padding:0 16px 12px}.leg i{display:inline-block;width:10px;height:10px;border-radius:2px;margin-right:5px}'''
    body=f'''<div class="app"><aside><div class="logo"><div class="mk"><i></i><i></i><i></i><i></i></div>Matriz</div><nav>{nav}<div class="sec">Administración</div><a>{ic("users")}<span>Usuarios</span></a><a>{ic("log")}<span>Bitácora</span></a></nav><div class="me"><b>Rider</b>Gerencia<br><u>Cambiar contraseña</u> · <u>Salir</u></div></aside>
<main><div class="top"><div><h1>Panel de gerencia</h1><div class="sub">Grupo Zurzam · corte 16/12/2026 <span class="demo">Datos de ejemplo</span></div></div><div class="acc"><button class="btn out">{ic("xls",16)}Cargar Excel</button><button class="btn pri">{ic("plus",16)}Nuevo registro</button></div></div>
<div class="kpis">{kp}</div>
<div class="grid"><div class="card"><h3>Cobros por ventas vs costo laboral</h3><div class="pad">{chart()}</div><div class="leg"><span><i style="background:#1b4f9c"></i>Cobros por ventas (miles S/)</span><span><i style="background:#c8d4e6"></i>Costo laboral</span></div></div>
<div class="card"><h3>Pendientes de validar <button class="btn sm out">Ver todos</button></h3>{tabla()}</div></div></main></div>'''
    return page('Panel · Diseño 1',css,body)

# ---------- Diseño 2: barra superior ejecutiva ----------
def d2():
    mods=[('Resumen',1),('Tesorería',0),('RR. HH.',0),('Empresas',0),('Cargas',0),('Administración',0)]
    tabs=''.join(f'<a class="{"on" if o else ""}">{n}</a>' for n,o in mods)
    kp=''.join(f'<div class="kpi">{ic(i,22)}<div><div class="kv">{b}</div><div class="kl">{a}</div></div></div>' for a,b,c,i in KPI)
    css='''body{background:#eef1f6}.bar{background:var(--marino);color:#fff;display:flex;align-items:center;gap:28px;padding:0 28px;height:56px}
.logo{display:flex;gap:10px;align-items:center;font-weight:600;font-size:17px}.mk{width:24px;height:24px;display:grid;grid-template:1fr 1fr/1fr 1fr;gap:3px}.mk i{background:#fff;border-radius:3px}.mk i:nth-child(n+2){opacity:.55}
.tabs{display:flex;gap:4px;height:100%}.tabs a{display:flex;align-items:center;padding:0 16px;color:#b8c5da;border-bottom:3px solid transparent}.tabs a.on{color:#fff;border-color:#3d78cf;background:rgba(255,255,255,.06)}
.right{margin-left:auto;display:flex;align-items:center;gap:16px;color:#b8c5da}.av{width:32px;height:32px;border-radius:50%;background:#1f4574;color:#fff;display:grid;place-items:center;font-weight:600}
.hero{background:linear-gradient(135deg,#0f2242,#1f4574);color:#fff;padding:26px 28px 70px}.hero h1{margin:0;font-size:24px}.hero p{margin:4px 0 0;color:#b8c5da}
.wrap{max-width:1280px;margin:-50px auto 28px;padding:0 28px}
.kpis{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin-bottom:16px}.kpi{background:#fff;border-radius:12px;padding:18px;display:flex;gap:14px;align-items:center;box-shadow:0 6px 20px rgba(8,21,41,.10);color:var(--corp)}
.kv{font-size:23px;font-weight:600;color:#0f172a}.kl{font-size:13px;color:#64748b}
.sub{display:flex;gap:8px;margin-bottom:14px;align-items:center}.pill{padding:6px 14px;border-radius:99px;background:#fff;border:1px solid #d5dce8;color:#475569}.pill.on{background:var(--corp);color:#fff;border-color:var(--corp)}
.grid{display:grid;grid-template-columns:1fr 1.2fr;gap:14px}.card{background:#fff;border-radius:12px;box-shadow:0 2px 8px rgba(8,21,41,.06);overflow:hidden}
.card h3{margin:0;padding:15px 18px;font-size:15px;display:flex;justify-content:space-between;align-items:center}.pad{padding:0 18px 14px}
.dem{margin-left:auto}'''
    body=f'''<div class="bar"><div class="logo"><div class="mk"><i></i><i></i><i></i><i></i></div>Grupo Zurzam</div><div class="tabs">{tabs}</div><div class="right">{ic("search")}{ic("bell")}<div class="av">R</div></div></div>
<div class="hero"><h1>Panel de gerencia</h1><p>Gestión y control corporativo · corte 16/12/2026 · <span class="demo">Datos de ejemplo</span></p></div>
<div class="wrap"><div class="kpis">{kp}</div>
<div class="sub"><span class="pill on">Todas las empresas</span><span class="pill">Demo A</span><span class="pill">Demo B</span><span class="pill">Demo C</span><span class="dem"><button class="btn out">{ic("xls",16)}Cargar Excel</button> <button class="btn pri">{ic("plus",16)}Nuevo registro</button></span></div>
<div class="grid"><div class="card"><h3>Cobros por ventas vs costo laboral</h3><div class="pad">{chart(c2="#9db6dc")}</div></div><div class="card"><h3>Pendientes de validar<button class="btn sm out">Ver todos</button></h3>{tabla()}</div></div></div>'''
    return page('Panel · Diseño 2',css,body)

# ---------- Diseño 3: riel de iconos + panel contextual ----------
def d3():
    rail=''.join(f'<a class="{"on" if i=="coin" else ""}" title="{t}">{ic(i,22)}</a>' for i,t in [('home','Resumen'),('coin','Tesorería'),('users','RR. HH.'),('build','Empresas'),('xls','Cargas'),('shield','Administración')])
    sub=[('Resumen',0),('Bancos y caja',1),('Préstamos',0),('Por cobrar y pagar',0),('Ingresos y egresos',0),('Transferencias internas',0)]
    sm=''.join(f'<a class="{"on" if o else ""}">{n}</a>' for n,o in sub)
    kp=''.join(f'<div class="kpi"><div class="kl">{a}</div><div class="kv">{b}</div><div class="ks">{c}</div></div>' for a,b,c,_ in KPI[:3])
    r=''.join(f'<tr><td><b>{n}</b></td><td>BCP ····1234</td><td>16/12/2026</td><td class="num">{a}</td><td class="num">{b}</td><td class="num">{c}</td><td>{chip("Registrado")}</td><td class="act"><button class="btn sm ghost">Editar</button><button class="btn sm ghost">Validar</button></td></tr>' for n,a,b,c in [('Empresa Demo C','110,000.00','109,000.00','105,000.00'),('Empresa Demo B','95,000.00','94,000.00','90,000.00'),('Empresa Demo A','80,000.00','79,000.00','75,000.00')])
    css='''body{background:#f6f8fb}.app{display:flex;min-height:100vh}
.rail{width:68px;background:var(--marino);display:flex;flex-direction:column;align-items:center;padding:14px 0;gap:6px}.rail .lg{width:34px;height:34px;display:grid;grid-template:1fr 1fr/1fr 1fr;gap:3px;margin-bottom:14px}.lg i{background:#fff;border-radius:3px}.lg i:nth-child(n+2){opacity:.55}
.rail a{width:44px;height:44px;border-radius:12px;display:grid;place-items:center;color:#8da2c4}.rail a.on{background:var(--corp);color:#fff}
.ctx{width:230px;background:#fff;border-right:1px solid #e2e8f0;padding:18px 12px}.ctx h2{font-size:12px;letter-spacing:.08em;text-transform:uppercase;color:#64748b;margin:0 10px 10px}
.ctx a{display:block;padding:9px 12px;border-radius:8px;color:#334155;margin-bottom:2px}.ctx a.on{background:#eaf1fb;color:var(--corp);font-weight:600}
main{flex:1;min-width:0}.head{background:#fff;border-bottom:1px solid #e2e8f0;padding:14px 28px;display:flex;align-items:center;gap:14px}.head .bc{color:#64748b}.head .r{margin-left:auto;display:flex;gap:10px;align-items:center}
.srch{display:flex;align-items:center;gap:8px;border:1px solid #d5dce8;border-radius:8px;padding:7px 12px;color:#94a3b8;min-width:240px}
.in{padding:24px 28px}h1{margin:0 0 4px;font-size:22px}.lead{color:#64748b;margin-bottom:18px}
.kpis{display:grid;grid-template-columns:repeat(3,1fr);gap:14px;margin-bottom:16px}.kpi{background:#fff;border:1px solid #e2e8f0;border-radius:10px;padding:16px}.kl{color:#64748b;font-size:13px}.kv{font-size:24px;font-weight:600;margin:6px 0 2px}.ks{font-size:12px;color:#94a3b8}
.card{background:#fff;border:1px solid #e2e8f0;border-radius:10px;overflow:hidden}.tool{display:flex;gap:10px;padding:12px 14px;border-bottom:1px solid #eef2f7;align-items:center}.tool select{border:1px solid #cbd5e1;border-radius:8px;padding:7px 10px;font:inherit;background:#fff}
.num{text-align:right;font-variant-numeric:tabular-nums}th.num{text-align:right}.ft{padding:10px 14px;color:#64748b;display:flex;justify-content:space-between;border-top:1px solid #eef2f7}'''
    body=f'''<div class="app"><div class="rail"><div class="lg"><i></i><i></i><i></i><i></i></div>{rail}</div><div class="ctx"><h2>Tesorería</h2>{sm}</div>
<main><div class="head"><span class="bc">Tesorería / <b style="color:#0f172a">Bancos y caja</b></span><div class="r"><span class="demo">Datos de ejemplo</span><div class="srch">{ic("search",16)} Buscar…</div>{ic("bell")}<b>Rider</b></div></div>
<div class="in"><h1>Bancos y caja</h1><div class="lead">Saldos por cuenta al corte común · 3 registros</div><div class="kpis">{kp}</div>
<div class="card"><div class="tool"><select><option>Todas las empresas</option></select><select><option>Estado: todos</option></select><span style="margin-left:auto;display:flex;gap:8px"><button class="btn out">{ic("xls",16)}Cargar Excel</button><button class="btn pri">{ic("plus",16)}Nuevo registro</button></span></div>
<table><thead><tr><th>Empresa</th><th>Cuenta</th><th>Corte</th><th class="num">Extracto (S/)</th><th class="num">Libros (S/)</th><th class="num">Disponible (S/)</th><th>Estado</th><th></th></tr></thead><tbody>{r}</tbody></table><div class="ft"><span>3 registros</span><span><button class="btn sm out">Anterior</button> <button class="btn sm out">Siguiente</button></span></div></div></div></main></div>'''
    return page('Panel · Diseño 3',css,body)

for n,f in [(1,d1),(2,d2),(3,d3)]: open(f'panel_diseno{n}.html','w').write(f())
