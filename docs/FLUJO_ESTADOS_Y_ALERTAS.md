# Flujo de estados y alertas

Decisiones de Gerencia: se adoptan los 6 estados del prototipo y **Gerencia** valida (Tesorería y conciliación).

## Estados de un registro
Registrado → En revisión → (Observado ↔ En revisión) → Aprobado → Validado → Cerrado

| Acción | Quién (permiso) | Regla |
|---|---|---|
| Enviar a revisión / Reenviar | `crear` o `editar` | desde Registrado u Observado |
| Observar | `aprobar` | desde En revisión o Aprobado; comentario ≥10 caracteres; abre alerta OBS para quien registró (3 días por defecto); nunca sobre lo propio |
| Aprobar | `aprobar` | desde En revisión; nunca sobre lo propio; cierra la alerta OBS |
| Validar | `validar` | desde Registrado, En revisión o Aprobado (no Observado); nunca sobre lo propio |
| Cerrar | `validar` | desde Validado |
| Reabrir | `validar` | motivo ≥10 caracteres; vuelve a Registrado |

Solo se edita o elimina en Registrado u Observado. Los flujos por lotes (cierre de caja, flujo de caja diario) siguen en Registrado/Validado.

## Alertas y planes de acción (`/alertas`)
Responsable + fecha límite + evidencia (archivo o referencia) + validación de Gerencia.
Abierta → Con evidencia → Cerrada. Gerencia puede rechazar la evidencia (vuelve a Abierta con motivo).
`App\Alertas\Alertas::abrir($tipo, $clave, …)` evita duplicar alertas abiertas; lo usará la conciliación de NTV (17 tipos del prototipo).
Permiso nuevo en Perfiles: «Revisar y aprobar» (`aprobar`). Tesorería recibe ver/crear/editar sobre alertas.
