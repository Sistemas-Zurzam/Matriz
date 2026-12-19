# Pruebas de punta a punta (navegador)

Recorren el módulo Empresas como lo haría una persona: fichas y filtros, lector de ficha RUC en PDF, socios y estructura,
validación entre dos usuarios de Gerencia, historial, ficha en PDF y permisos por empresa.

```bash
bash e2e/run.sh
```

Usan una base SQLite temporal y puertos 8000 y 8080 (deben estar libres). No tocan tu base de datos.
Requieren Playwright para Node (`npm i -g playwright && npx playwright install chromium`).
Las pruebas del servidor (`php artisan test`) son aparte y no necesitan navegador.
