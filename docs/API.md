# API REST v1 — DemocraciaGT

API consumida por la app móvil (Flutter). Autenticación por **token Bearer de Sanctum**
(`Authorization: Bearer <token>`): no hay cookies de sesión ni CSRF porque el cliente no es un SPA.

- Prefijo: `/api/v1`
- Todas las respuestas son JSON (incluidos los errores: `{"message": "...", "errors": {...}}`).
- Listados paginados: `{"data": [...], "meta": {"current_page", "last_page", "per_page", "total"}}`.

## Endpoints

| Método | Ruta | Auth | Respuesta |
|---|---|---|---|
| POST | `/api/v1/auth/register` | pública (throttle) | `201` `{"data":{"token","user"}}` |
| POST | `/api/v1/auth/login` | pública (throttle) | `200` `{"data":{"token","user"}}` · `422` credenciales inválidas |
| POST | `/api/v1/auth/logout` | `auth:sanctum` | `204` (revoca el token actual) |
| GET | `/api/v1/auth/me` | `auth:sanctum` | `200` `{"data":{"user"}}` |
| GET | `/api/v1/candidates` | pública | `200` `{"data":[...],"meta":{...}}` |
| GET | `/api/v1/candidates/{slug}` | pública | `200` `{"data":{...}}` · `404` |
| GET | `/api/v1/parties` | pública | `200` `{"data":[{id,name,acronym,color_hex}]}` |
| GET | `/api/v1/departments` | pública | `200` `{"data":[{id,name,slug,iso_code,ine_code}]}` (22, ordenados) |
| GET | `/api/v1/reviews` | `auth:sanctum` | `200` reseñas propias, paginadas |
| POST | `/api/v1/reviews` | `auth:sanctum` | `201` reseña `pending` · `422` duplicada/ inválida |
| GET | `/api/v1/config` | pública | `200` `{"data":{...}}` |

### Autenticación

```http
POST /api/v1/auth/register
{"name":"Ana Ciudadana","email":"Ana@Example.GT","password":"Secreta123!","password_confirmation":"Secreta123!","device_name":"pixel-9"}

201 Created
{"data":{"token":"1|9f3...","user":{"id":1,"name":"Ana Ciudadana","email":"ana@example.gt","role":"citizen","created_at":"2026-11-30T04:35:00+00:00"}}}
```

- El correo se normaliza a minúsculas y se recorta: no se duplican cuentas por mayúsculas.
- `device_name` es opcional (por defecto `mobile-app`) y nombra el token: cada dispositivo tiene el suyo.
- `logout` revoca **sólo** el token de la petición; el resto de dispositivos sigue autenticado.
- Login/registro tienen `throttle:auth` (10 intentos por minuto y por IP → `429`).

### Candidaturas

`GET /api/v1/candidates` — filtros combinables:

| Parámetro | Tipo | Notas |
|---|---|---|
| `search` | string (≤100) | ILIKE sobre nombre, nombre de papeleta, nombre/siglas del partido. Comodines `%`/`_` escapados. |
| `department_id` | int | debe existir y estar vigente |
| `office` | enum | `presidente`, `vicepresidente`, `diputado_distrital`, `diputado_lista_nacional`, `alcalde`, `sindico`, `concejal` |
| `party_id` | int | debe existir y estar vigente |
| `period` | `AAAA-AAAA` | p. ej. `2028-2032` |
| `per_page` | int 1–50 | por defecto 15 |
| `page` | int ≥1 | — |

Orden: `full_name` ascendente. Cada item:

```json
{
  "id": 7,
  "slug": "ana-gomez-1234",
  "full_name": "Ana Gómez",
  "ballot_name": "Ana G.",
  "office": "alcalde",
  "office_label": "Alcalde",
  "electoral_period": "2028-2032",
  "party": {"id": 3, "name": "Movimiento Semilla", "acronym": "SEMILLA", "color_hex": "#16A34A"},
  "department": {"id": 1, "name": "Guatemala", "slug": "guatemala"},
  "municipality": {"id": 9, "name": "Mixco", "slug": "mixco"},
  "rating": {"average": 4.33, "count": 3},
  "reviews_count": 3,
  "veda": false
}
```

`party`, `department` y `municipality` son `null` cuando la candidatura no aplica (p. ej. una
candidatura presidencial no tiene municipio). El rating **sólo** se calcula sobre reseñas `approved`.

`GET /api/v1/candidates/{slug}` añade:

```json
{
  "profile": {
    "biography": "…", "government_plan": "…", "trajectory": "…", "profession": "…",
    "education": "…", "social_networks": {"x": "https://x.com/ana"}, "age": 40,
    "source_url": "https://www.congreso.gob.gt/assets/uploads/diputados/cv_pdf/…-cv-….pdf",
    "source_name": "OpenSanctions · Congreso de la República",
    "is_published": true, "consent_given": true,
    "last_verified_at": "2026-12-01T04:40:21-06:00"
  },
  "latest_reviews": [
    {"id": 12, "author_name": "Ciudadano G.", "rating": 5, "title": "Buena gestión", "body": "…", "created_at": "2026-11-28T15:04:05+00:00"}
  ]
}
```

- `latest_reviews`: máximo 3, sólo `approved`, de la más reciente a la más antigua.
- **Trazabilidad legal:** `source_url` es la URL exacta de la fuente oficial del dato (botón
  "Ver fuente oficial" en la app), `source_name` quien la publicó y `last_verified_at` cuándo se
  verificó por última vez. `source_url` puede ser `null` en fichas antiguas sin fuente.
- **Privacidad:** el autor se publica como `Ciudadano G.` (inicial del nombre). Nunca viajan
  `reviews.user_id`, `moderated_by_id`, `moderation_note`, `verification_sources` ni
  `verification_notes`.

### Reseñas

```http
POST /api/v1/reviews
Authorization: Bearer <token>
{"candidate_id":7,"rating":4,"title":"Buena gestión","body":"Su gestión municipal fue transparente."}

201 Created
{"data":{"id":31,"rating":4,"title":"Buena gestión","body":"…","status":"pending","created_at":"…","candidate":{"id":7,"slug":"ana-gomez-1234","full_name":"Ana Gómez"}}}
```

- `rating` 1–5, `body` ≥ 10 caracteres útiles (recortados), `title` opcional.
- Toda reseña nace `pending`: no aparece en la ficha hasta que un moderador la aprueba.
- Una sola reseña **vigente** por usuario y candidato: la segunda devuelve `422` con
  `errors.candidate_id = ["Ya has publicado una reseña para este candidato."]` (si la anterior se
  elimina, se puede volver a escribir).
- `GET /api/v1/reviews` devuelve las reseñas propias con su `status` (la app puede explicar por qué
  una reseña aún no se publica).

### Configuración y veda electoral

```http
GET /api/v1/config

200 OK
{
  "data": {
    "electoral_period": "2028-2032",
    "election_date": "2027-06-27",
    "runoff_enabled": true,
    "runoff_date": "2027-08-22",
    "veda": {
      "active": false,
      "message": "Por veda electoral, el índice de popularidad no está disponible hasta después de las elecciones.",
      "legal_reference": "Art. 223 Ley Electoral y de Partidos Políticos"
    }
  }
}
```

Los valores salen de `electoral_configs` (claves públicas y activas). Si un parámetro no está
sembrado, el campo viaja como `null` (`runoff_enabled` como `false`) en lugar de fallar.

**Veda:** con `veda.active = true`, `GET /candidates` y `GET /candidates/{slug}` devuelven
`"rating": {"average": null, "count": 0}` y `"veda": true`. Las reseñas siguen visibles
(`reviews_count` y `latest_reviews` no cambian) y se pueden seguir publicando.

## Autorización y seguridad

- `FormRequest` para toda entrada, `API Resource` para toda salida: no se serializan modelos crudos.
- Escrituras sensibles (`status`, moderación, contadores) fuera de `$fillable`: no se pueden forzar
  desde el cuerpo de la petición.
- `auth:sanctum` en los endpoints privados; `throttle:auth` en registro y login.
- 404 de negocio (`slug` inexistente) con cuerpo JSON `{"message": "El recurso solicitado no existe."}`.

## Tests

`tests/Feature/Api` cubre registro/login/me/logout (incluida la revocación real del token y el
throttle), filtros y paginación de candidaturas, detalle con reseñas anonimizadas, 404, partidos,
alta de reseñas (duplicado, validación, mass assignment), reseñas propias y veda activa.
