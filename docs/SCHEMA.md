# Esquema de datos — DemocraciaGT

PostgreSQL 18 · Laravel 13 · 7 tablas de dominio + `users`.

## Modelo relacional

```
departments 1──N municipalities
departments 1──N candidates            (distrito departamental)
municipalities 1──N candidates         (ámbito municipal)
political_parties 1──N candidates      (NULL = comité cívico / independiente)
candidates 1──1 candidate_profiles     (unique candidate_id)
candidates 1──N reviews                (reseñas ciudadanas)
users 1──N reviews                     (autor; moderated_by_id = moderador)
users 1──N electoral_configs           (updated_by_id, auditoría)
candidates 1──N candidates             (self: titular 1──0..1 suplente)
```

## Tablas

| Tabla | Propósito | Borrado |
|---|---|---|
| `departments` | 22 departamentos (ISO 3166-2, código INE, centroide) | soft delete + FK `RESTRICT` |
| `municipalities` | Municipios, slug único **por** departamento | soft delete + FK `RESTRICT` |
| `political_parties` | Partidos y comités (siglas, color, ámbito, vigencia) + perfil oficial TSE (`tse_status`, `tse_register_number`, `secretary_general`, `headquarters`, `source_url`, `profile_payload`, `last_verified_at`) | soft delete + FK `RESTRICT` |
| `candidates` | Candidaturas: cargo, período, papeleta, fórmula titular/suplente | soft delete |
| `candidate_profiles` | Ficha 1:1: biografía, plan, redes (jsonb), trazabilidad legal (`source_url`, `source_name`, `last_verified_at`, `verification_notes`, `is_active`) | `CASCADE` desde candidato |
| `reviews` | Reseñas 1–5 con moderación y contadores de utilidad | soft delete + `CASCADE` |
| `electoral_configs` | Parámetros tipados del proceso electoral (clave-valor jsonb) | sin borrado (se desactiva) |

## Reglas de integridad (verificadas por tests)

- `reviews.rating` entre 1 y 5; `body` con ≥ 10 caracteres útiles.
- Una sola reseña **vigente** por usuario y candidato (índice único parcial `WHERE deleted_at IS NULL`).
- Una reseña `rejected` exige al menos un `flag_*` o `moderation_note`; una reseña moderada exige `moderated_at`.
- `candidates.office` determina la geografía: nacional ⇒ sin departamento ni municipio; distrital ⇒ sólo departamento; municipal ⇒ ambos.
- `(municipality_id, department_id)` referencian `municipalities (id, department_id)`: el municipio no puede pertenecer a otro departamento.
- `electoral_period` con formato `YYYY-YYYY` y exactamente 4 años de lapso.
- `candidate_role = 'suplente'` ⇒ `titular_candidate_id` obligatorio y distinto de `id`; un titular admite como máximo un suplente.
- `electoral_configs.value` (jsonb) debe coincidir con `data_type` declarado.
- `political_parties.color_hex` en formato `#RRGGBB`; `departments.iso_code` en formato `GT-XX`.
- Dos candidaturas no comparten la misma casilla de lista (`list_position`) en el mismo período,
  cargo, partido y territorio (`NULLS NOT DISTINCT` para cubrir las candidaturas sin municipio).
- Nadie modera su propia reseña y toda reseña no pendiente tiene moderador asignado en la base.
- `electoral_configs['process.electoral_period']` cumple el mismo formato `YYYY-YYYY` que
  `candidates.electoral_period`.

## Notas de implementación

- **Marcas de tiempo con zona horaria** (`timestamptz`): la app corre en UTC y la sesión de PostgreSQL en
  `America/Guatemala`; con `timestamp` sin zona se producía un desfase de 6 h respecto a `now()`.
- **Unicidad sólo sobre filas vigentes** (`WHERE deleted_at IS NULL`) en `departments.name/iso_code/slug/ine_code`,
  `municipalities(department_id, slug)`, `political_parties.name/acronym` y `candidates.slug`: un registro dado de
  baja no bloquea su recreación y los seeders pueden re-ejecutarse (`withTrashed()->updateOrCreate()` + `restore()`).
- **`users.role`** (`citizen`/`moderator`/`admin`) habilita la moderación; el rol no es asignable en masa.
- **Fórmula titular/suplente con `ON DELETE RESTRICT`**: el suplente es una candidatura con identidad y reseñas
  propias, así que borrar al titular no lo arrastra en silencio.
- **`reviews.moderated_by_id` con `ON DELETE RESTRICT`**: la traza de quién moderó no puede desaparecer.

## Decisiones de diseño

1. **Enums como `varchar` + `CHECK`** (`$table->enum` en Laravel): añadir un valor es una migración trivial; el tipado real se recupera en PHP con backed enums (`app/Enums`).
2. **`status` y los campos de moderación fuera de `$fillable`**: se escriben sólo con `Candidate::transitionStatus()`, `Review::approve()` y `Review::reject()`, nunca por mass assignment desde HTTP.
3. **Índices únicos parciales** en lugar de `UNIQUE` clásicos para `ine_code` (nullable), el suplente único por titular y la reseña vigente por usuario.
4. **`ballot_number` no lleva unicidad**: los cargos plurinominales (concejales, diputados) comparten
   número de papeleta y se distinguen por `list_position`, que sí es único dentro de cada lista.
5. **Moderadores con historial no se borran físicamente** (`reviews.moderated_by_id` es `RESTRICT`):
   la traza de auditoría de una plataforma electoral prevalece sobre el borrado de la cuenta.
6. **Sin tabla de votos de utilidad**: los contadores `helpful_count`/`not_helpful_count` son desnormalizados. Si se necesita impedir votos repetidos, la siguiente migración es `review_votes (review_id, user_id)` con único compuesto.
7. **`electoral_configs.key` es único global**: soporta un proceso electoral a la vez. Para procesos concurrentes habría que pasar a `unique(electoral_period, key)`.
