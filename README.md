# DemocraciaGT — backend + app ciudadana

Módulo de backend (Laravel 13 · PHP 8.5 · PostgreSQL 18) con el esquema de datos, los modelos Eloquent,
los seeders y la **API REST v1** (Sanctum, token Bearer) que consume la app móvil Flutter de la
plataforma cívica de información electoral de Guatemala.

Todo el runtime (PHP y PostgreSQL) vive **dentro del proyecto**, en `.tools/` y `.data/`, sin instalar
nada en el sistema.

## Contenido del repositorio

| Ruta | Contenido |
|---|---|
| `app/`, `database/`, `routes/` | backend Laravel: esquema, modelos, seeders y API v1 (Sanctum) |
| `mobile/` | app Flutter de la ciudadanía (feature-first, Riverpod, Dio, offline-first) |
| `docs/` | [SCHEMA.md](docs/SCHEMA.md) (datos) y [API.md](docs/API.md) (contrato REST) |
| `scripts/` | runtime portable: `php`, `artisan`, `composer`, `psql`, `db-*` |
| `.tools/`, `.data/` | PHP + PostgreSQL + Flutter portables y clúster local (ignorados por git) |

## Puesta en marcha

```bash
./scripts/init-db.sh      # crea el clúster si no existe (scram, puerto 54329)
./scripts/db-start.sh      # arranca PostgreSQL 18 portable en 127.0.0.1:54329
./scripts/db-create.sh     # crea democracia_gt y democracia_gt_test (idempotente)
./scripts/artisan migrate --seed
./scripts/php vendor/bin/phpunit
```

### App Flutter

```bash
cd mobile
flutter pub get
flutter analyze                 # 0 issues
flutter test                    # 26 tests (navegación, contrato real de la API, caché offline)
flutter build web               # verifica la compilación completa
```

El runtime Flutter también es portable (`../.tools/toolchain/flutter`); ver
[mobile/README.md](mobile/README.md). Para que la app tenga datos con los que trabajar:

```bash
./scripts/artisan db:seed --class=DemoContentSeeder   # 7 candidaturas con perfil y reseñas
# servidor de desarrollo para la app:
cd public && ../scripts/php -S 127.0.0.1:8000 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
```

La URL de la API se inyecta en compilación:
`flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8000/api/v1` (emulador Android) o
`http://127.0.0.1:8000/api/v1` (web/escritorio).

`.env` ya apunta a la base local (usuario `democracia` con contraseña generada; el cluster escucha
sólo en loopback y exige `scram-sha-256`). Para un entorno propio, copia `.env.example` y ajusta `DB_*`.

Los tests usan `democracia_gt_test` y se niegan a ejecutarse si la conexión no es PostgreSQL o si el
nombre de la base no termina en `_test`: `RefreshDatabase` nunca puede apuntar a la base de desarrollo.

## Esquema

Siete tablas de dominio más `users`:

| Tabla | Contenido |
|---|---|
| `departments` | Los 22 departamentos (ISO 3166-2, código INE, centroide, soft delete) |
| `municipalities` | Municipios con FK al departamento; slug único **por** departamento |
| `political_parties` | Partidos y comités cívicos: siglas, color, ámbito, vigencia |
| `candidates` | Candidaturas: cargo, período electoral, papeleta, fórmula titular/suplente |
| `candidate_profiles` | Ficha 1:1 del candidato: biografía, plan, redes (jsonb), fuentes de verificación |
| `reviews` | Reseñas ciudadanas 1–5 con moderación (pending/approved/rejected) y contadores |
| `electoral_configs` | Parámetros tipados del proceso electoral (clave → jsonb + `data_type`) |

Detalle de columnas, constraints, índices y decisiones en [docs/SCHEMA.md](docs/SCHEMA.md).

## Modelos

`app/Models` — `Department`, `Municipality`, `PoliticalParty`, `Candidate`, `CandidateProfile`,
`Review`, `ElectoralConfig`.

```php
$candidate = Candidate::with(['party', 'department', 'municipality', 'profile'])
    ->forPeriod('2028-2032')
    ->inscribed()
    ->first();

$candidate->reviews()->approved()->avg('rating');
$candidate->suplente;          // fórmula titular → suplente
$candidate->titular;           // suplente → titular

$review->approve($moderator);              // pending → approved + auditoría
$review->reject($moderator, ['spam']);     // pending → rejected + motivo
ElectoralConfig::valueOf('election.date'); // valor ya convertido a su tipo
```

Campos sensibles (`candidates.status`, moderación y contadores de `reviews`) están **fuera de
`$fillable`** y sólo se modifican mediante esos métodos de dominio.

## Seeders

`./scripts/artisan db:seed` ejecuta:

1. `DepartmentSeeder` — los **22 departamentos** con nombre, ISO 3166-2, código INE, slug y centroide.
2. `PoliticalPartySeeder` — 10 partidos de referencia (nombre legal, siglas, color, fundación).
3. `ElectoralConfigSeeder` — 10 parámetros del proceso: fechas, segunda vuelta, moderación y las tres
   claves de **veda electoral** (`veda.active`, `veda.message`, `veda.legal_reference`).

Todos son idempotentes (`updateOrCreate`), así que se pueden reejecutar sin duplicar datos.

## Recopilación de datos oficiales

Tres comandos cargan datos con trazabilidad legal (`candidate_profiles.source_url`,
`last_verified_at`, `verification_notes`; la app muestra el botón "Ver fuente oficial"):

```bash
# 1) Gobernantes.info: CSV/JSON → candidaturas + perfiles (upsert, errores por fila y continúa)
./scripts/artisan import:gobernantes-gt database/samples/gobernantes_sample.csv
#    alias conservado: import:gobernantes

# 2) Perfil oficial de partidos en el TSE vía MCP datosmcp (herramienta party_profile)
./scripts/artisan sync:party-profiles                       # en vivo (requiere DATOSMCP_API_KEY)
./scripts/artisan sync:party-profiles --file=database/samples/party_profiles_sample.json  # sin red

# 3) Diputados en funciones del Congreso desde OpenSanctions (gt_congress, 160 entidades)
./scripts/artisan import:diputados-gt                        # descarga el último export
./scripts/artisan import:diputados-gt --file=/tmp/gt_congress.json --dry-run
```

Todos aceptan `--dry-run` y `--report`; cada fila se procesa de forma aislada y los errores quedan
en `import_logs` sin detener la importación. El scraper de respaldo/comparación del TSE sigue en
`scripts/scraping/tse_parties.py` (17 tests: `python3 -m unittest discover -s scripts/scraping/tests`).

## API v1

Autenticación por token Bearer de Sanctum (la app es móvil: sin cookies ni CSRF). Todas las rutas
cuelgan de `/api/v1`; el contrato completo —endpoints, filtros, payloads, veda electoral— está en
[docs/API.md](docs/API.md).

```bash
./scripts/artisan route:list --path=api
```

| Método | Ruta | Auth |
|---|---|---|
| POST | `/api/v1/auth/register` · `/api/v1/auth/login` | pública (throttle 10/min) |
| POST | `/api/v1/auth/logout` · GET `/api/v1/auth/me` | `auth:sanctum` |
| GET | `/api/v1/candidates` · `/api/v1/candidates/{slug}` | pública |
| GET | `/api/v1/parties` · `/api/v1/config` | pública |
| GET · POST | `/api/v1/reviews` | `auth:sanctum` |

- **Veda electoral:** con `veda.active = true` el rating viaja como `{"average": null, "count": 0}` y
  `"veda": true`; las reseñas siguen visibles y se pueden publicar.
- **Privacidad:** las reseñas públicas se serializan con autor anonimizado (`Ciudadano G.`); el rating
  se calcula sólo sobre reseñas `approved`.
- **Una reseña vigente por usuario y candidato:** la segunda devuelve `422` con mensaje claro.

## Endurecimiento de la API

- **Pipeline de errores cerrado:** un invitado sin `Accept: application/json` recibe `401` JSON (antes
  `500 Route [login] not defined`); 404/405/429 devuelven `{"message": ...}` en español y sin trazas.
- **Catálogo público:** no publica candidaturas `withdrawn` ni `disqualified`; cada candidatura expone
  `status`/`status_label` para que la app pueda etiquetarla.
- **Login:** verificación de contraseña siempre ejecutada contra un hash señuelo (sin oráculo de tiempos:
  0.27 s frente a 0.27 s medidos para cuenta existente/inexistente).
- **Validación:** un `body` no textual en `POST /reviews` responde `422` (antes `500 Array to string`).
- **Privacidad:** `Review::$hidden` oculta `user_id`, moderación, banderas y `deleted_at`.
- Throttle de auth propio (`throttle:auth`) con `429` en español y `retry_after`.

## Pruebas

```bash
./scripts/php vendor/bin/phpunit
```

137 tests / 837 aserciones contra PostgreSQL real (no SQLite): existencia de tablas y columnas,
check constraints (rating, período electoral, geo por cargo, tipo de config, color hex, ISO de
departamentos, casilla de lista, moderación sin autoaprobación), índice único parcial de reseñas,
relaciones Eloquent, fórmula titular/suplente, máquina de estados de la candidatura, moderación con
rol, soft deletes y cascadas, recuperación tras soft delete, contenido del seeder y la suite de la
API (`tests/Feature/Api`): auth, filtros/paginación, detalle, partidos, departamentos, reseñas y veda.
La app Flutter añade 26 pruebas propias (`mobile/test`), incluidas las que parsean fixtures
capturados de esta API real.

## Estructura

```
app/Enums/            enums backed (PartyScope, CandidateOffice, CandidateRole,
                      CandidateStatus, ReviewStatus, ConfigDataType)
app/Models/           modelos Eloquent
app/Http/Controllers/Api/V1/  controladores de la API (finos, sin lógica)
app/Http/Requests/    FormRequests (validación de entrada)
app/Http/Resources/   API Resources (contrato de salida)
app/Services/         AuthService, CandidateSearchService, ReviewService, ElectoralProcessService…
app/Support/          AnonymousAuthor, Pagination
database/migrations/  18 migraciones (geo → partidos → candidaturas → perfiles → reseñas → config → tokens → importación y trazabilidad)
database/seeders/     seeders de catálogo
database/factories/   factories para tests
tests/Feature/        SchemaTest, SeederTest, RelationshipsTest, DomainBehaviorTest
tests/Feature/Api/    Auth, CandidateList, CandidateDetail, Party, Department, Review, Config, Veda
docs/SCHEMA.md        diseño del esquema y decisiones
docs/API.md           contrato de la API v1
scripts/              wrappers del runtime portable (php, artisan, composer, psql, db-*)
.tools/ .data/        runtime portable y cluster local (ignorados por git)
```

## Seguridad

- **Moderación con rol explícito.** `users.role` (`citizen`/`moderator`/`admin`) no es asignable en masa.
  `Review::approve()`/`reject()` lanzan `AuthorizationException` si el usuario no tiene rol de moderación,
  además de la comprobación que corresponda en el controlador.
- **Campos sensibles fuera de `$fillable`:** `candidates.status` (sólo `transitionStatus()` con máquina de
  estados), moderación y contadores de `reviews` (sólo `approve()`/`reject()`/`markHelpful()`), y los
  metadatos de verificación del perfil (internos, ocultos en la serialización).
- **Privacidad:** `Review` no serializa `moderated_by_id` ni `moderation_note`; `CandidateProfile` oculta
  `verification_sources` y `last_verified_at`. Al añadir endpoints, exponer reseñas mediante un Resource con
  autor anonimizado y nunca devolver `user_id` del reseñista.
- **Base de datos:** el cluster local usa contraseña aleatoria en `.env` (ignorado por git), escucha sólo en
  `127.0.0.1` y `pg_hba` está en `scram-sha-256`. En producción: rol sin `SUPERUSER`, TLS (`DB_SSLMODE=require`),
  `APP_DEBUG=false` y copias de seguridad verificadas.
- **Escrituras del dominio:** toda regla crítica (rating 1–5, reseña única vigente por usuario y candidato,
  coherencia geografía↔cargo, tipo de configuración) está además garantizada por constraints de PostgreSQL, de
  modo que un bug de aplicación no puede corromper los datos.

## Siguientes pasos sugeridos

- Políticas de autorización (`ReviewPolicy`, `CandidatePolicy`) para moderación y edición de fichas.
- Verificación de correo (`MustVerifyEmail`) y rate limiting de reseñas/votos además del de login/registro.
- Auditoría (`audit_logs`) de cambios de estado de candidaturas y de moderación.
- Tabla `review_votes` con `unique(review_id, user_id)` para votos de utilidad sin doble voto.
- Seeder de los 340 municipios y endpoint de autocompletado geográfico.
- Media (fotos/logos) y verificación de fuentes versionadas.
