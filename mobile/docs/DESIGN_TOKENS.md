# Design tokens (extraídos de la especificación de Stitch)

| Token | Valor | Uso |
|---|---|---|
| `background` | `#F9F9FE` | fondo de pantalla |
| `surface` | `#FFFFFF` | tarjetas y hojas |
| `surfaceContainer` | `#F1F3F8` | banners y contenedores suaves |
| `textPrimary` | `#1A1A1B` | texto principal (nunca negro puro) |
| `textMuted` | `#5C5C61` | texto secundario |
| `primary` | `#1E5AA8` | acento cívico azul sereno |
| `primaryContainer` | `#E3ECFA` | fondos de badges y banner de veda |
| `amber` | `#D97706` | estrellas de calificación |
| `error` | `#B42318` | acciones destructivas y rechazos |
| `outline` / `outlineVariant` | `#D7DBE3` / `#E6E9EF` | bordes y anillos |
| radio tarjeta | `12 px` | tarjetas, campos, botones |
| radio píldora | `8 px` | badges y chips |
| sombra | ambiental, blur 18 / offset (0,6), 5 % de opacidad | tarjetas |
| tipografía | Wix Madefor Display + Instrument Sans (variables, OFL) | títulos / texto |

Escala: `display-lg 34`, `headline-lg 26`, `headline-md 22`, `title-lg 18`, `title-md 16`,
`body-lg 16`, `body-md 14`, `label-lg 14`, `label-md 12`, `label-sm 11`, `mono-sm 12`.

> `primary` no aparecía con valor hexadecimal en el export (las hojas de estilo de los
> componentes no se capturaron). Se fijó `#1E5AA8`, un azul sereno coherente con la
> descripción "calm blue-and-white" y con contraste AA sobre blanco para texto y botones.

## Componentes implementados

`rating-stars`, `rating-input`, `rating-compact` · `badge-status-*` · `party-logo-circular`,
`party-chip-inline` · `avatar-image` · `banner-info` (veda), `banner-offline` ·
`empty-state` · `filter-chip-*` · `bottom-nav` + `app-bar` · `skeleton-card` ·
`card-elevated` de candidato y de reseña · `searchbar-standard`.

## Pantallas

1. **Splash** — restauración de sesión.
2. **Login / Registro** — misma hoja, dos modos (`Bienvenido`, `Crea tu cuenta`).
3. **Inicio** — barra con marca + buscar, buscador, "Partidos Políticos" en fila,
   "Candidatos" con tarjetas y calificación compacta.
4. **Candidatos** — buscador, chips Departamento/Cargo/Partido, conteo y tarjetas con
   línea `Territorio · Cargo`; estado vacío "Sin resultados / Prueba con otros filtros".
5. **Ficha del candidato** — hero 96 px, popularidad con estrellas + cifra + barra, biografía,
   trayectoria, propuestas, reseñas y botón "Escribir reseña"; variante **veda electoral**.
6. **Escribir reseña** — calificación 1–5, texto moderado, aviso de moderación.
7. **Mis reseñas** — historial con badge de estado.
8. **Mi perfil** — cabecera con badge "Ciudadano verificado", avisos legales y cerrar sesión.
