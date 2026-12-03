# DemocraciaGT — app Flutter (móvil)

Integración inicial de la app ciudadana con el backend Laravel (Sanctum) de `DemocraciaGT`.

> **Nota sobre el origen del diseño.** El export de Stitch adjunto contiene la página del
> proyecto (design system, prompts y especificaciones de pantalla en HTML), **no código Dart**.
> A partir de esa especificación se reconstruyó la interfaz respetando tokens, jerarquía y
> componentes descritos (paleta azul-blanco serena, texto `#1A1A1B`, ámbar `#D97706`,
> tarjetas de 12 px, sombras ambientales suaves, tipografías Wix Madefor Display + Instrument
> Sans, bottom nav de 4 pestañas). Ver `docs/DESIGN_TOKENS.md`.

## Arquitectura feature-first

```
lib/
├── main.dart                  # arranque: SharedPreferences + ProviderScope
├── app.dart                   # MaterialApp.router + tema + localización es-GT
├── core/
│   ├── config/                # AppConfig (API_BASE_URL, timeouts, TTL de caché)
│   ├── network/               # ApiClient (Dio + Bearer Sanctum), ApiException
│   ├── storage/               # LocalCache sobre shared_preferences
│   ├── providers/             # providers de infraestructura (api, cache, repos)
│   ├── theme/                 # tokens del design system (color, tipografía, espaciado)
│   ├── router/                # go_router: splash, login, shell de 4 pestañas, detalle
│   └── widgets/               # estrellas, badges, logos de partido, banners, estados
└── features/
    ├── auth/                  # dominio + AuthRepository + AuthController + LoginScreen
    ├── candidates/            # Home, Candidatos (filtros), Ficha del candidato
    ├── reviews/               # Mis reseñas + hoja de escritura de reseña
    ├── profile/               # Mi perfil
    └── shell/                 # BottomNavigationBar (Inicio · Candidatos · Reseñas · Perfil)
```

Cada feature se divide en `domain` (modelos inmutables), `data` (API + caché),
`application` (estado con Riverpod) y `presentation` (widgets de pantalla).

## Estado con Riverpod

| Provider | Tipo | Responsabilidad |
|---|---|---|
| `authControllerProvider` | `AsyncNotifier<AuthUser?>` | restaura sesión guardada, login, registro, logout |
| `candidatesQueryProvider` | `Notifier<CandidatesQuery>` | filtros activos (búsqueda con debounce 350 ms) |
| `candidatesControllerProvider` | `AsyncNotifier<CandidatesPage>` | lista de candidatos con respaldo offline |
| `partiesProvider` | `FutureProvider<List<PartyRef>>` | fila horizontal de partidos |
| `candidateDetailProvider` | `FutureProvider.family<CandidateDetail, String>` | ficha por slug |
| `myReviewsControllerProvider` | `AsyncNotifier<List<MyReview>>` | mis reseñas + envío |
| `electoralStateProvider` | `FutureProvider<ElectoralState>` | fechas del proceso y veda |
| `departmentsProvider` | `FutureProvider<List<GeoRef>>` | chips de departamento |

## Conexión con el backend (Sanctum)

`ApiClient` (Dio) inyecta `Authorization: Bearer <token>` en cada petición; el token se
persiste en `shared_preferences` y se elimina al cerrar sesión o cuando la API responde 401.

### Probado en dispositivo físico (Samsung SM-S928B, Android 17)

`AppConfig` usa por defecto la IP LAN de la máquina de desarrollo (**192.168.1.215**) y admite
override en compilación. En redes donde el firewall del equipo o el aislamiento de clientes del
router bloquean el puerto 8000, el camino fiable es el túnel USB de ADB:

```bash
adb reverse tcp:8000 tcp:8000
flutter run -d <serial> --dart-define=API_BASE_URL=http://127.0.0.1:8000/api/v1 \
  --pid-file ../.data/flutter-run.pid
# hot reload sin consola interactiva:
kill -SIGUSR1 "$(cat ../.data/flutter-run.pid)"
```

La URL base se define en compilación:

```bash
# emulador Android (10.0.2.2 = host)
flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8000/api/v1
# web / escritorio
flutter run -d chrome --dart-define=API_BASE_URL=http://127.0.0.1:8000/api/v1
```

Endpoints consumidos: `POST /auth/login`, `POST /auth/register`, `GET /auth/me`,
`POST /auth/logout`, `GET /candidates`, `GET /candidates/{slug}`, `GET /parties`,
`GET /departments`, `GET /reviews`, `POST /reviews`, `GET /config`.

## Offline-first

1. Cada respuesta se guarda como JSON con marca de tiempo (`LocalCache`, TTL de 7 días).
2. Si la petición falla **por red** o con **5xx**, el repositorio devuelve la última copia y la UI
   muestra `banner-offline` con acción **Reintentar** y la fecha de la caché. Los 4xx de negocio
   (validación, permisos) no se enmascaran: se propagan a la interfaz.
3. La caché se indexa por combinación de filtros y por página (clave codificada en base64url sobre
   el JSON de parámetros, sin colisiones): nunca se sirve una consulta por otra. También se cachean
   los resultados **vacíos** legítimos. Si no hay red **ni** caché, se muestra el estado de error
   con reintento.
4. La sesión también es offline-first: se entra con el token guardado y se revalida contra
   `/auth/me` en segundo plano.
5. Si la API responde **401** (token expirado o revocado), el cliente limpia la sesión local y el
   router devuelve al login con el mensaje "Tu sesión expiró"; la caché sigue disponible.

## Veda electoral

Cuando `GET /config` (o el detalle del candidato) indica `veda.active = true`:

- la ficha sustituye el bloque "Índice de popularidad" por el `banner-info` no descartable con la
  referencia legal (`Art. 223`), sin estrellas, cifra ni barra;
- **la lista (Inicio y Candidatos) deja de mostrar la calificación compacta** en las tarjetas;
- las reseñas siguen visibles y se puede escribir una nueva, como en el diseño;
- el listado expone `status`/`status_label` por candidatura (el backend ya no publica retiradas ni
  descalificadas), lo que permite etiquetar precandidaturas más adelante.

Cubierto por `test/veda_test.dart` (con y sin veda) para que no vuelva a regresar.

## Ejecutar y verificar

```bash
# desde la raíz del proyecto (runtime Flutter portable en ../.tools/toolchain/flutter)
cd mobile
flutter pub get
flutter analyze          # 0 issues
flutter test             # 21 pruebas: navegación, veda, contrato real, caché offline, validaciones
flutter build web        # verificación de compilación real

# prueba de extremo a extremo contra el backend en ejecución (login → lista → ficha → reseñas)
flutter test test/e2e_live_test.dart --dart-define=LIVE=true
```

## Estructura de la navegación

`/splash` → (`/login` | shell) · shell con ramas `/inicio`, `/candidatos`, `/resenas`,
`/perfil` (estado independiente por pestaña) · `/candidato/:slug` empujada sobre el shell,
sin barra inferior, como en el diseño.
