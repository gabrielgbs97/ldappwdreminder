# Logo del plugin

Candado en la paleta de GLPI (azul marino, lavanda y amarillo).

| Fichero | Uso |
|---|---|
| `logo.svg` | Fuente vectorial. GLPI **no** lo usa. |
| `logo-512x512.png` | Original en PNG. Es idéntico al `logo.png` de la raíz del repo. |
| `logo-40x40.png` | El que referencia `plugin.xml` (el directorio de plugins lo pide de 40×40). |
| `logo-256x256.png`, `logo-128x128.png`, `logo-64x64.png`, `logo-32x32.png`, `logo-16x16.png` | Tamaños derivados para README, iconos, favicon, etc. |

## Dónde lo lee GLPI

GLPI carga el logo de un plugin desde **`logo.png` en la raíz del plugin** (ruta `/Plugin/<clave>/Logo`), y
solo ese nombre y formato. Por eso el repo mantiene `logo.png` en la raíz (copia de `logo-512x512.png`, para
quien instale clonando el repo) y `tools/package.sh` lo coloca en la raíz del zip. El empaquetado falla si
`logo.png` y `logo-512x512.png` dejan de ser idénticos.

## Regenerar los tamaños

Los PNG derivados salen de reducir el de 512 (en macOS, con `sips`):

```
sips -z 40 40 assets/logo/logo-512x512.png --out assets/logo/logo-40x40.png
```
