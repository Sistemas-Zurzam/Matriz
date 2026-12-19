/* Menú lateral compartido + logo Zurzam. Uso: <aside id="sidebar" data-active="inicio" data-user="GG|Gerencia General|Ve todas las empresas"> */
(function () {
  const GRUPOS = [
    { titulo: "Análisis", items: [
      ["inicio", "Inicio", "index.html", "nav-inicio"],
      ["rentabilidad", "Rentabilidad", "rentabilidad.html", "nav-rentabilidad"],
      ["historico", "Histórico", "#", "nav-historico"],
    ]},
    { titulo: "Registro", items: [
      ["cobros", "Cobros", "cobros.html", "nav-cobros"],
      ["personal", "Personal", "#", "nav-personal"],
      ["costos", "Costos y gastos", "#", "nav-costos"],
    ]},
    { titulo: "Control", items: [
      ["caja", "Caja y bancos", "#", "nav-caja"],
      ["conciliacion", "Conciliación", "#", "nav-conciliacion"],
      ["diferencias", "Diferencias", "#", "nav-diferencias"],
      ["auditoria", "Auditoría", "#", "nav-auditoria"],
    ]},
    { titulo: "Administración", items: [
      ["importacion", "Importación", "#", "nav-importacion"],
      ["empresas", "Empresas y áreas", "#", "nav-empresas"],
      ["usuarios", "Usuarios y permisos", "#", "nav-usuarios"],
    ]},
  ];
  // Íconos con variante "activo" (blanco) descargados desde el diseño.
  const ACTIVO = new Set(["nav-inicio", "nav-rentabilidad", "nav-cobros"]);

  const el = document.getElementById("sidebar");
  if (!el) return;
  const activo = el.dataset.active;
  const [sigla, nombre, rol] = (el.dataset.user || "GG|Gerencia General|Ve todas las empresas").split("|");

  const nav = GRUPOS.map((g) => `
    <div class="sidebar__grupo">${g.titulo}</div>
    ${g.items.map(([id, texto, href, icono]) => {
      const on = id === activo;
      const src = `assets/icons/${icono}${on && ACTIVO.has(icono) ? "-activo" : ""}.svg`;
      return `<a class="nav${on ? " is-active" : ""}" href="${href}"${on ? ' aria-current="page"' : ""}>
        <img src="${src}" alt=""><span>${texto}</span></a>`;
    }).join("")}`).join("");

  el.className = "sidebar";
  el.innerHTML = `
    <a class="sidebar__logo" href="index.html" aria-label="Zurzam — Inicio">
      <img src="assets/logo-zurzam-negativo.svg" alt="Zurzam" width="108" height="74">
    </a>
    ${nav}
    <div class="sidebar__espacio"></div>
    <a class="usuario" href="#">
      <div class="usuario__avatar">${sigla}</div>
      <div><div class="usuario__nombre">${nombre}</div><div class="usuario__rol">${rol}</div></div>
    </a>`;
})();

/* Utilidades compartidas */
window.Z = {
  badge(texto, tono = "exito", punto = false) {
    const cls = tono === "exito" ? "" : ` badge--${tono}`;
    const dot = punto ? `<img src="assets/icons/punto-${tono}.svg" alt="">` : "";
    return `<span class="badge${cls}">${dot}${texto}</span>`;
  },
  tabs(root) {
    root.addEventListener("click", (e) => {
      const t = e.target.closest(".tab");
      if (!t) return;
      root.querySelectorAll(".tab").forEach((b) => b.classList.toggle("is-active", b === t));
      root.dispatchEvent(new CustomEvent("tabchange", { detail: t.dataset.tab, bubbles: true }));
    });
  },
};
