# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project

LAN Import WMS: a courier/freight-forwarding warehouse system. It is a **CodeIgniter 4 port** of an older plain-PHP "Courier" app: the domain layer (`src/`, namespace `Courier\`) came from it, and the interfaces layer (routing, controllers, filters, views) was rewritten on CI4. Comments like "igual que WebRoutes.php" or "del sistema original" refer to that old app, which is no longer used: **everything lives in this repo** (do not depend on the sibling `../lan` folder). All identifiers, views and messages are in Spanish; keep new code in Spanish too.

## Commands

```bash
composer install
composer dump-autoload -o          # required after adding any new class (optimize-autoloader is on)
composer test                      # = vendor/bin/phpunit (config: phpunit.dist.xml, suite in tests/)
vendor/bin/phpunit tests/unit/HealthTest.php
vendor/bin/phpunit --filter testMethodName
php spark routes                   # list registered routes with their filters
```

The app is served by Laragon with DocumentRoot at `public/`. There is no JS/CSS build step. Views use Tailwind classes directly, and front-end behavior lives in `public/assets/js/app.js`.

**Database schema:** plain SQL/PHP files in `database/migrations/NNN_descripcion.(sql|php)`, not CI migrations (`app/Database/Migrations` is empty). `php bin/migrate.php` (or `composer migrate`) applies the pending ones and records each in the `schema_migraciones` table; `--estado` lists pending, `--baseline` marks all as applied without running them (only for a database whose schema is already current). MySQL DDL is not transactional, so a failing migration stops the run. `php bin/seed.php` creates demo users (development only). Production is MariaDB 10.6.

## Configuration: two `.env` systems in one file

- CI4 reads the dotted keys (`app.baseURL`, `database.default.*`, `CI_ENVIRONMENT`, ...).
- The `Courier\` domain code reads the flat keys (`DB_*`, `JWT_*`, `MAIL_*`, `RATE_LIMIT_*`, `APP_TIMEZONE`, `LOG_*`) through `Courier\Shared\Infrastructure\Config` (phpdotenv). The PDO connection that all repositories use comes from `ConnectionFactory`, which uses `DB_*`, not CI's database config.
- Runtime settings edited from the UI (Configuracion > Correo/Empresa/Notificaciones) live in the `configuracion` table (one JSON row per group), read through `Courier\Configuracion\Domain\ConfiguracionRepositoryInterface`. SMTP falls back to `MAIL_*` from `.env` until it is first saved in the UI. The SMTP password is AES-GCM encrypted with a key derived from `JWT_SECRET`, so changing that secret means re-entering the password.

## Architecture

### Domain: `src/<Contexto>/{Domain,Application,Infrastructure}`

These are hexagonal/DDD bounded contexts (`Auth`, `Carga`, `Cliente`, `Lpn`, `Salida`, `Reempaque`, `Factura`, `Notificacion`, `Reporte`, `Aduanero`, `Proveedor`, `Pais`, `Naviera`, `Configuracion`, `Evidencia`, `Traslado`, `Devolucion`, plus `Shared`).
- **Application** has one folder per use case, named `VerboSustantivo/`. Each holds a `*Command`/`*Query` DTO and a `*Handler` (`handle()` implementing `Shared/Application` interfaces), and sometimes a `*Result`.
- **Infrastructure/Persistence** holds `Pdo*Repository` classes: raw PDO with prepared statements, no ORM. CI's Model/Query Builder is not used.
- Writes that touch several repositories go through `UnitOfWork::run(callable)` (a PDO transaction). `RegistrarCargaHandler` is the canonical example.
- Domain errors are `Shared\Domain\Exception\{ValidationException, NotFoundException, DomainException}` plus context-specific subclasses. Controllers catch these.

### Wiring: `bootstrap/courier.php`

This is the single composition root. It builds a lazy-singleton `Courier\Shared\Infrastructure\Container` with every repository and handler binding. CI exposes it as `Services::courierContainer()` (`app/Config/Services.php`), and controllers reach it through `$this->container()->get(XHandler::class)` from `BaseController`. **A new use case must be registered in `bootstrap/courier.php`**, under its context's comment heading.

### Web layer (session-based)

- Routes are explicit in `app/Config/Routes.php`, with no auto-routing. Access control is declared per route through filters: `auth` (session required) and `role:a,b,...`. Filter classes are in `app/Filters`, and their aliases are in `app/Config/Filters.php`.
- Roles have internal values plus user-facing names (`Rol::label()`): `admin` = Owner, `gerente` = Gerencia, `operaciones` = Trafico, `inventario`, `bodega`, `aduanero`, `cliente`.
  - Owner is the only role with Configuracion (usuarios, paises, correo, empresa, notificaciones, etiqueta LPN).
  - Gerencia = everything else, plus Reportes and deleting LPNs.
  - Trafico = all operations, without Reportes or those two actions. It "ordena el contenedor": generates the DO, fills the embarque, unir/mover between DOs, and **confirms the salida** when the container leaves.
  - Inventario (migration 064) = carga work like Trafico (ingreso, LPN, imprimir, clientes/proveedores/aduaneros/ubicaciones, rastreo) plus **armar la orden de salida** (without DO or container). It does **not** confirm salidas. It also orders reempaques (bodega executes them). No navieras or Reportes. Salida permissions use the helpers `puede_armar_salida()` (inventario+trafico), `puede_ordenar_contenedor()` (trafico) and `puede_confirmar_salida()` (operaciones/gerente/admin) and the route groups `$armaSalida`, `$planificaSalida`, `$confirmaSalida`.
  - Bodega = only recepcion, ingreso, inventario, salidas and reempaque; it has no dashboard or rastreo, and `DashboardController` redirects it to the mobile app at `/bodega`. Bodega does not print: labels, comprobante, manifiesto, orden de carga and reporte are for Trafico/Gerencia/Owner (`$imprimeFilter` in Routes, `?print=1` checked in `LpnController`, buttons hidden with `puede_imprimir()`).
  - Menu visibility in `partials/header.php` must match the route filters.
- Auth state uses **native PHP `$_SESSION`** through `Courier\Auth\Infrastructure\Security\SessionManager` (`usuario_id`, `usuario_rol`), not CI's session service. CSRF uses the custom `App\Libraries\Csrf`: forms post a hidden `_csrf` field, and controllers call `Csrf::verify($this->request->getPost('_csrf'))`. CI's global `csrf` filter is off.
- Views are plain PHP templates. They `require __DIR__ . '/../partials/header.php'` and `footer.php` (or `header_cliente.php` for the client portal), and use helpers from `partials/view_helpers.php` (`nav_item`, `badge`, `icon_button`, ...).
- List and search pattern used by the CRUD screens (paises, clientes, aduaneros, proveedores, ubicaciones, usuarios, cargas):
  - `index()` renders the full page.
  - `buscar()` returns JSON `{html, paginacion}` rendered from the `_tabla_filas.php` and `_paginacion.php` partials (`per_page` ∈ 5/10/25).
  - `app.js` binds the search input to that URL.
  - Follow `PaisController` when adding a new one.
  - Cargas (`/cargas/ingreso`) adds more:
    - filters by estado, **clientes and aduaneros (several allowed)** (`initBusquedaPaginada({filtros: [{id, param}]})`; a filter element with `data-filtro-multi` sends its checked boxes as `param[]`). The multi-select is the shared helper `filtro_multi()` (view_helpers, JS `initFiltrosMulti()` in app.js), also used by Reportes; `CargaController::listaDesdeRequest()` reads `cliente[]`/`aduanero[]` (a single value still works) for buscar and Excel;
    - columns Aduanero, Bultos, Peso and Valor (summed from each carga's lines);
    - "Etiquetas (LPN)": how many of the carga's LPNs are in each state (`LpnRepositoryInterface::conteoPorEstado()`, `badge_conteo_lpn()`), the same badges as Inventario;
    - a totals block (`carga/_resumen.php`, `resumenId`) for **all** filtered cargas, not just the page, from `searchPaginado()['resumen']`;
    - Ingreso de Carga lists only cargas still "en bodega"; `/cargas/historial` (menu "Historial de cargas", view `carga/historial.php`) has the tabs "En salida" / "Todas". Both share `carga/_listado.php` (`$vistasListado`, hidden `cargas-vista` filter = `vista` param of buscar/excel). A carga is "en salida" as soon as any of its LPNs (or the reempaque box holding it) is in a non-cancelled DO, or its estado is en_transito or later (`CargaStatus::despachadas()`); if it is taken out of the DO and returned to bodega it is back in Ingreso. A **partial** carga (some bultos in a DO, others still `receiving`/`available`) shows in both Ingreso and "En salida".
    - "Borrar carga" (trash button in each row, operaciones/gerente/admin, `POST cargas/{id}/eliminar`, `EliminarCargaHandler`): only a carga with no LPNs can be deleted; otherwise the list shows why. Lines, detalle, historial and etiquetas go by FK cascade, and the tracking barcode PNG is deleted (`BarcodeGeneratorInterface::eliminar()`).

### API layer (`/api/v1`, JWT)

- Controllers live in `app/Controllers/Api` and extend `BaseApiController`. They return `success()`/`error()` envelopes and map exceptions to HTTP codes in `fromException()`: 422 validation, 404 not found, 409 invalid state transition, 401, 429.
- Filters: `jwt` (`JwtAuthFilter`) verifies the bearer token and puts the claims in `Services::apiAuthContext()`; `apirole:...` checks the role; `ratelimit:key[,max,window]` applies a rate limit.

### App movil de bodega (`/bodega`)

- Warehouse staff use PDAs/tablets with a PWA served by the same app at `/bodega` (`BodegaAppController`, view `bodega/app.php`, static files in `public/assets/bodega/`, no build step). It uses the normal web session, so there is no separate login, no JWT and no CORS.
- Its JSON endpoints are `bodega/api/*` in `Api\BodegaApiController` (recepcion, LPN lookup, salidas). They reuse the same use cases as the web screens `/recepcion` and `/salidas`. POSTs send the CSRF token in the `X-CSRF-Token` header, checked by the `csrfheader` filter.
- `AuthFilter` answers 401 JSON (instead of redirecting to `/login`) when the request sends `Accept: application/json`. For JSON GETs it also releases the session lock (`SessionManager::liberarParaLectura()`, after ensuring the CSRF token exists), so those endpoints must not write `$_SESSION`.
- The service worker is served from `/bodega/sw.js` with `Service-Worker-Allowed: /bodega`, and it only caches `/assets/bodega/*`. Bump `VERSION` in `public/assets/bodega/sw.js` when those files change.
- Scanned codes go through `ConfirmarRecepcionLpnHandler::normalizarCodigo()`, because keyboard-wedge scanners with a Spanish layout type `-` as `'`.
- **Recibir sin escanear** (cargas that go to reempaque, where scanning the bultos and then the boxes is double work): on the carga's reception screen (`lpn/recepcion.php`), inventario/operaciones/gerente/admin open "Recibir sin escanear", type a required motivo and confirm (`POST cargas/{id}/recepcion/sin-escaneo`, `RecibirCargaSinEscaneoHandler`). Every `receiving` LPN of the active bodega becomes available without ubicacion, the bitacora gets `recepcion_sin_escaneo` with the motivo (shown on that screen and in Rastreo as "Recibida sin escanear"), and the carga is synced like a scan (all received -> en_bodega).
- Recepcion shows which bultos are still missing: the scan response includes `faltan` (that carga's unscanned LPNs, with n/total), and each carga has a "Faltan N bultos" toggle (`GET bodega/api/recepcion/{cargaId}/bultos`). The carga just scanned stays expanded.

### App instalable (PWA) y pantallas en vivo

- The whole site is an installable PWA: `public/manifest.webmanifest` (start_url `/`, which `AuthController::inicio` redirects to the role's home or `/login`), icons in `public/assets/pwa/`, and the head tags in `partials/pwa_head.php` (included by `header.php`, `header_cliente.php` and `auth/login.php`).
- `public/sw.js` (scope `/`, cache `lan-web-*`) never caches pages or data: navigations go to the network and fall back to `public/offline.html`; only `/assets/*` (cache-first when it has `?v=`) and the Tailwind CDN are cached. Bump `VERSION` when changing it or `offline.html`. `/bodega` keeps its own SW; each one deletes only its own cache prefix.
- `public/assets/js/pwa.js` registers the SW (HTTPS only) and shows the `[data-instalar-app]` buttons (user menu, login) when the browser allows installing.
- Live screens (`public/assets/js/vivo.js`, AJAX polling): every N seconds (`$vivoSegundos` before the header, default 30) it asks `GET /vivo/huella?r=global,salida:{id}` (`App\Libraries\HuellaCambios`, a cheap hash of counts and `updated_at`); the `global` hash is cached for 3 s in `writable/cache/huella_global.txt`, and a screen with no changes or use for 5 min polls only once a minute. Only when a hash changes does it refresh:
  - zones: elements with an `id` and `data-vivo-region="<recurso>"`. The page (or `data-vivo-url`) is fetched again and the zone's innerHTML replaced, unless the user is typing in it, has a `<details>` open, or changed a field (`data-vivo-sucio`). Bind events by delegation inside zones; `vivo:antes`/`vivo:actualizado` let the page restore state (the DO keeps its expanded cargas).
  - AJAX lists: `initBusquedaPaginada({vivo: 'global'})` reloads the current page and filters.
- Used on: DO (`salida:{id}`, 8 s), Recepcion (10 s), Ingreso de carga and Clientes lists, Inventario, Salidas/Reempaques historial, Dashboard cards, and the bell (`/vivo/campana`).

### Datos de entrega (formerly "actas de recepcion")

The paper delivery form (empresa de transporte, chofer, placa, entregado por, cedula, tipo de mercancia) is part of the carga itself: the `Carga\Domain\ValueObject\DatosEntrega` value object is stored in the `entrega_*` columns of `cargas` and filled in the "Datos de entrega" section of the Ingreso/Editar forms (`carga/_datos_entrega.php`). "Verificado por" is the user who registered the carga. `GET /cargas/{id}/comprobante` prints the signable comprobante. The former actas module, its table and the `recepcion` role were removed (migration 053).

### Numero de tracking

- Cargas use `LAN-AAAA-XXXXXX` (`Carga\Domain\ValueObject\TrackingNumero::PREFIJO`).
- The former prefix was `CRX`. Migration 060 (`060_tracking_crx_a_lan.php`) renamed every carga, keeping the rest of the number, and regenerated its barcode image.
- A CRX number from an old email or printed label still works: `TrackingNumero` and `TrackingNumero::normalizarBusqueda()` (used by the carga and inventory searches) translate it to LAN, and `'`/`?`/`_` scanner separators become `-`.
- LPN codes only use the 6-character suffix (`LPN-XXXXXX-N`), so they never changed.

### Estado de la carga sigue a los bultos

- A new carga stays `ingresado` (no longer jumps to `en_bodega` on registration).
- `Carga::sincronizarConBultos()` holds the rule:
  - `ingresado` → `en_bodega` when every LPN has been scanned in reception;
  - `en_bodega` → `en_transito` when every LPN left in confirmed salidas;
  - a partial shipment changes nothing.
- `Carga/Application/SincronizarEstadoCarga` counts bultos through `ConteoBultosCargaInterface` (`PdoConteoBultosCarga`), saves the state plus history, and sends the client the despacho email (`NotificarDespachoCargaHandler`, toggle in Configuracion > Notificaciones).
- It is called by `ConfirmarRecepcionLpnHandler` and `ConfirmarSalidaHandler`.
- Client emails share `Notificacion/Application/PlantillaCorreo`. Placeholder addresses (`sincorreo.N@importado.local`) are never sent to; the notification is recorded as failed with an explanation.
- WhatsApp without API: the carga detail ("Avisos al cliente") has "WhatsApp: ingreso" / "WhatsApp: despacho" buttons.
  - `POST /cargas/{id}/whatsapp/{ingreso|despacho}` → `PrepararAvisoWhatsappHandler` builds the text, records a `notificaciones` row with `canal = 'whatsapp'`, and redirects to `https://wa.me/<number>?text=...`; the user presses Send.
  - Phone numbers are normalized by `Notificacion\Domain\TelefonoWhatsapp` (809/829/849 → +1, 7-8 digits → +507).
  - Despacho data comes from `SalidaOrden::datosParaCliente()` of `SalidaOrdenRepositoryInterface::ultimaConfirmadaConCarga()`, the same data the despacho email uses.
- Reportes (gerente/admin) starts with "Consulta de cargas" (`reporte/_consulta.php`; filters `estado=todos|bodega|salida|salieron`, `cliente[]` and `aduanero[]` (several allowed: checkbox dropdown with search, `$multi` in the view; a single `cliente=` still works), `desde/hasta` for what left, and `ver=detalle|cliente|aduanero|contenedor`; Excel `GET reportes/consulta/excel` with the same parameters). Rows come from `ObtenerFlujoCargasHandler` (`['consulta']`): one row per carga and state (bultos in bodega, each pending OS/DO, each DO confirmed in the period), with kg/p3/valor prorated by bultos; `ReporteController::filtrarConsulta()` / `agruparConsulta()` filter and total them. The handler still returns `etapas` and `resumen`, but no screen shows them any more.
- Then "Alertas", folded in a `<details>` (`reporte/_alertas.php`, tabs `alerta=antiguedad|os|incompletos`, Excel `GET reportes/alertas/excel`), from the same pass (`['alertas']`): bultos in bodega without an order per client by age (0-15/16-30/31-60/+60 days, oldest carga); pending OS without DO, oldest first (red after 3 days); pending DOs with bultos still to scan, ordered by fecha de cargue or ETD (red when 2 days or less away).
- Then, folded, "Operacion de bodega" (`PdoReporteOperativoRepository::operacionBodega()`) and facturacion:
  - period movement: ingresos, recepciones completas, salidas, bultos despachados;
  - current stock, bultos por escanear and cargas without LPNs;
  - inventory age, top clients, and receptions pending for more than 24 h.

### Varias bodegas y traslados (migrations 066, 067)

- **Catalog and ownership:**
  - Catalog: `bodegas` (Configuracion > Bodegas, `BodegaController`, Owner only).
  - `Bodega::PRINCIPAL` (`00000000-0000-0000-0000-000000000001`) is the original bodega. It is also the column DEFAULT, so any INSERT that does not send a bodega lands there.
  - Columns:
    - `cargas.bodega_id` = bodega de ingreso;
    - `lpns.bodega_id` = where the bulto **is now** (changes with a traslado);
    - `ubicaciones.bodega_id` (code unique per bodega);
    - `salida_ordenes.bodega_id` = where the OS was armed;
    - `reempaque_ordenes.bodega_id`;
    - `usuarios.bodega_id` (NULL = sees all).
  - Entities expose `bodegaId()` / `asignarBodega()`.
- **Bodega activa** (`Shared\Domain\BodegaActivaInterface`, `BodegaActivaSesion`):
  - `fija()` is the user's bodega, read from the DB on every request; `id()` is the fixed one or the one chosen in the header selector (`POST bodega-activa`, `$_SESSION['bodega_activa']`).
  - Read repositories receive it as an optional last constructor arg and filter only when it is set: cargas search, inventario/recepcion (`PdoLpnRepository`), `PdoCargasParaSalida`, salidas search, reempaques, ubicaciones, traslados.
  - Dashboard and reportes use the trait `Shared\Infrastructure\Persistence\FiltraPorBodega`. It rewrites `FROM/JOIN cargas|lpns` into their bodega's subset. `salida_ordenes` is not rewritten: a DO can mix bodegas.
  - View helpers: `bodegas_activas()`, `bodega_fija()`, `bodega_activa()`, `bodega_nombre()`, `hay_varias_bodegas()`. Bodega selectors and columns only show with more than one active bodega.
  - `BaseController::bodegaParaOperar()` decides where new things are created (carga, ubicacion, carga masiva).
- **Rules:**
  - LPNs are born in their carga's bodega.
  - Recepcion only accepts LPNs of the active bodega, and an ubicacion of the bulto's bodega.
  - Creating an OS requires a chosen bodega (`SalidaController::exigirBodegaElegida()`) and takes only that bodega's bultos.
  - A DO can merge OS of different bodegas:
    - the scan screens show each carga's bodega;
    - staff of a bodega only see/scan their own bultos (`avancePorCarga()` filters by `fija()`, `RegistrarEscaneoSalidaHandler` rejects others);
    - PDA progress counts only their bultos.
  - Staff of a bodega get 404 on cargas/OS of another bodega (`cargaDeMiBodega()`, `salidaDeMiBodega()`).
- **Traslados** (`src/Traslado`, `TrasladoController`, menu "Traslados" only with several bodegas, also a tile in the PDA):
  - Inventario/Trafico arm one from the active bodega (cargas with available bultos, quantity per carga like Crear OS). The bultos become `in_transfer` ("En traslado"): they cannot go in an OS or reempaque.
  - The origin bodega scans when loading and "Despachar": unscanned bultos stay, available, in origin.
  - The destination scans on arrival: each bulto moves to the destination bodega at once (`Lpn::recibirDeTraslado()`, available, no ubicacion). With all arrived, the traslado is `recibido`.
  - Cancel only while `pendiente`.
  - Everything goes to the bitacora (`traslado`, `traslado_llegada`). Rastreo shows each bulto's bodega and splits "Donde esta ahora" by bodega.
  - Recepcion warns about traslados `en_camino` to the active bodega.

### Rastreo (`/tracking`)

- `TrackingController`: POST `tracking/buscar` (also the header search) or `GET /tracking?numero=...`. Accepts the full tracking (`LAN-`/`CRX-`), only its 6-character suffix, or an LPN code (`LPN-XXXXXX-N`); see `ConsultarTrackingPorNumeroHandler::sufijo()` and `CargaRepositoryInterface::findByTrackingSufijo()`, which picks the most recent carga.
- **Search by cliente or aduanero** (internal roles; also from the header search): text that is not a tracking falls to `TrackingController::buscarPorNombre()` → `RastreoCargaInterface::buscarClientesYAduaneros()`. One match shows its cargas (`GET /tracking?cliente=<id>` or `?aduanero=<identificador>`, `&todas=1` includes the ones that already left, 15 per page, `cargasDe()`); several matches are listed to choose. Each carga is a `<details>` with a one-line "where" summary and, opened, the same card as a single carga (`tracking/_carga.php`, shared with lookup.php).
- A reempaque box code (`LPN-R00002-1`, internal roles only) shows the box instead (`RastreoCargaInterface::caja()`): it has no tracking of its own; it shows its client, reempaque, the OS/DO it is in, and the original trackings and bultos it holds (genealogy). Box codes in a carga's rastreo link to it.
- Cliente/aduanero see only estado, productos and historial, and **only their own cargas**. `App\Libraries\AlcanceRastreo` builds the query with `soloClienteId` (`ClienteRepositoryInterface::findByUsuarioId`) or `soloAduanero` (`AduaneroRepositoryInterface::findByUsuarioId`), in the web and in `api/v1/tracking/{numero}`. Another client's carga answers "not found", and they never see archived deleted cargas.
- Inventario/Trafico/Gerencia/Owner also see "Donde esta ahora": the carga's bultos grouped by the current OS/DO they are in (with link, state, container and n/total scanned), or in bodega without an order, or in reempaque.
- They also see the carga data, every OS/DO the carga has been in (including cancelled ones, with container, naviera, dates and scan count) and each bulto (estado, ubicacion, reempaque box, OS/DO, scanned).
- The data comes from `Salida\Domain\RastreoCargaInterface` (`PdoRastreoCarga`), which also follows bultos inside reempaque boxes through `lpn_genealogia`.
- "Historial de movimientos" (internal roles, newest first, `RastreoCargaInterface::movimientos()`) merges:
  - estado changes (`tracking_historial`);
  - the bitacora `carga_movimientos` (migration 065, **no FK**, so it survives deleted cargas and orders);
  - fotos, avisos al cliente, and (for data older than the bitacora) salida scans, confirmed salidas and generated labels derived from their tables.
  - Reception and salida scans are grouped per day / order.
- Handlers write the bitacora through `Carga\Domain\BitacoraCargaInterface` (`PdoBitacoraCarga`, optional last constructor arg, user from the session; failures are only logged):
  - `registrarPorLpns()` writes one row per carga, opening reempaque boxes, with `{n}` = that carga's bultos.
  - Logged: crear/agregar/ajustar/devolver/mover/unir OS-DO, DO generated or renumbered, contenedor, cancelar, confirmar, salida and reception scans, etiquetas generated/deleted, carga edited, reempaque iniciar/terminar/cancelar.
  - **A new operation that moves bultos must log here too.**
- Deleting a carga asks for a motivo (`prompt` in `carga/_tabla_filas.php`). `EliminarCargaHandler` first archives a copy (cliente, lineas, historial, motivo, who/when) into `cargas_eliminadas`. When the tracking is not found, Rastreo shows "Carga eliminada" with that data; clients only see "tracking anulado".

### Tipo de envio (como sale la carga)

- `cargas.tipo_envio` (migration 069, `maritimo|aereo|terrestre`, default `maritimo`) = how the carga ships to the client; enum `Carga\Domain\TipoEnvio` (`label()`, `icono()`, `desdeFormulario()` rejects empty). Not the legacy `tipo_servicio` (unused, always NULL).
- Required in Ingreso/Editar (`carga/_tipo_envio.php`, radio `tipo_envio`, no preselection on Ingreso). Set on the entity with `asignarTipoEnvio()` like the bodega; `RegistrarCargaCommand::$tipoEnvio` null = maritimo (API, carga masiva).
- Shown in the carga detail, Rastreo, the listado (icon before the tracking) and Excel (ENVIO). Listado filter `envio[]` (`filtro_multi` "Envio", `searchPaginado(..., $tiposEnvio)`). Crear OS has a client-side "Todos los envios" filter and asks to confirm when the ticked cargas mix tipos.

### Ordenes de devolucion al proveedor (migrations 070, 071)

- The client no longer wants the mercancia: it goes back to the proveedor in a truck that comes for it. Module `src/Devolucion` (`OrdenDevolucion`, `PdoOrdenDevolucionRepository`), `DevolucionController`, views `devoluciones/*`, menu "Devoluciones" (and a tile in the PDA that opens the web page). It works like a salida, but with a truck instead of a container, and nothing is deleted.
- **Crear** (`GET|POST devoluciones/nueva`, `$armaSalida`): cargas with available bultos of the bodega (same list and quantity per carga as Crear OS; several clients and proveedores allowed), motivo (required), truck data (`DatosTransporte`: empresa, placa, chofer, cedula) and nota, which can also be filled later (`POST devoluciones/{id}/datos`). The bultos become `EstadoLpn::IN_RETURN` ("En devolucion"): no OS, reempaque or traslado.
- **Pendiente**: bodega scans each bulto when loading the truck (`POST devoluciones/{id}/escanear`, also JSON; staff of another bodega are rejected) and takes photos per carga (`fotos_evidencia.tipo = 'devolucion'`, `devolucion_id`, `bodega/api/devoluciones/{id}/fotos?carga=`). Documents (factura, nota de credito...) via `POST devoluciones/{id}/documentos` (`AdjuntarDocumentoDevolucionHandler::EXTENSIONES` whitelist, 10 MB, stored in `public/uploads/cargas`), also after it left. "Quitar de la orden" per carga and "Cancelar" release the bultos to available.
- **Confirmar** (`$confirmaSalida`, `MoverOrdenDevolucionHandler`): requires every bulto scanned. Bultos become `RETURNED` ("Devuelto al proveedor", no ubicacion), each carga is synced (`Carga::sincronizarConBultos(..., $devueltos)`: all returned -> `CargaStatus::DEVUELTO_PROVEEDOR`; if the rest already shipped -> `en_transito`), bitacora `devuelta_proveedor`, and each client gets an email (`NotificarDevolucionProveedorHandler`, toggle in Configuracion > Notificaciones).
- Tables: `devoluciones_proveedor` is the order (`codigo` DEV-000001 from `secuencia`, `estado` pendiente/despachada/cancelada, truck columns, `nota`, `confirmado_por_usuario_id`/`confirmed_at`), `devolucion_proveedor_lpns` (+ `escaneado_at`), `devolucion_proveedor_documentos`. Rows with `carga_id` and no lines are the old direct returns (migration 070), kept as despachadas.
- The carga detail lists the orders it is in ("Devoluciones al proveedor", `porCarga()`). Ingreso de Carga hides `devuelto_proveedor`; Historial de cargas has the tab "Devueltas al proveedor" (`BuscarCargasQuery::VISTA_DEVUELTAS`). Crear OS shows "En devolucion"; Crear OS, Ajustar bultos, dashboard and reportes don't count returned bultos as in bodega.

### Aduanero asignado al cliente

`clientes.aduanero_identificador` (migration 056, FK to `aduaneros.identificador`) is the client's usual aduanero. It is edited in the client form, shown in the client list, and pre-selected in Ingreso de Carga when the client is picked (`alSeleccionar` in `app.js`), unless the user already chose another one.

### Salidas: embarque y manifiesto

- "Crear OS" (`GET /salidas`, view `salida/armar.php`): Inventario or Trafico checks **cargas** (not LPNs). The container data is filled later, when Trafico generates the DO.
  - The list comes from `Salida\Domain\CargasParaSalidaInterface` (`PdoCargasParaSalida`). It shows every carga en bodega, ready ones first; the rest are disabled with the reason (sin etiquetas / por escanear / en otra salida). It can be filtered client-side by text, "solo listas" and aduanero (`armar-aduanero`).
  - `POST /salidas` takes each checked carga's scanned, free LPNs. A partial carga ships what was scanned, and the rest stays as saldo.
  - **Dividing a carga between containers:** Trafico types "Bultos a subir" (`cantidad[cargaId]`, default all ready). `SalidaController::lpnsDeCargasMarcadas()` takes the first N ready LPNs by consecutive (`CargasParaSalidaInterface::lpnsListosPorCarga()`); the rest stays available for the next DO. "Agregar cargas" works the same way.
  - **Choosing exact bultos:** per carga, "Elegir etiquetas" opens a modal with its ready LPNs (`GET /salidas/lpns-listos/{cargaId}`, `CargasParaSalidaInterface::lpnsListosDetalle()`). The chosen LPNs post as `lpns[cargaId][]` and override the quantity. The server checks they are still available.
  - **"Orden de carga (bodega)"** (`GET /salidas/{id}/orden-carga`, `salida/orden_carga_imprimir.php`, `SalidaOrdenRepositoryInterface::detalleCargue()`): Trafico prints the container's exact labels per carga (n/total, ubicacion, checkbox, signatures) and hands it to bodega to scan.
  - **"Ajustar bultos"** on a pending DO, per carga: a modal lists all the carga's bultos (`GET /salidas/{id}/carga-bultos/{cargaId}`, `CargasParaSalidaInterface::bultosParaAjuste()`). Trafico leaves checked only those that go (e.g. 20 of 143). `AjustarBultosCargaSalidaHandler` releases the unchecked ones to `available`, keeps scans, and can add available ones.
    - **Split a carga between DOs:** on a DO, Trafico picks "Los desmarcados: Pasan a DO.x / un DO nuevo" (`destino_desmarcados`). `SalidaController::pasarDesmarcadosAOtroDo()` runs `MoverCargasSalidaHandler` with `MoverCargasSalidaCommand::$lpnIds` (exact bultos, with their scan). Only other pending DOs are targets, never an OS.
    - Photos of a carga split between two DOs are copied to the destination (`copiarFotosDeCargasDivididas()`, same file); `pasarFotosDeCargasMovidas()` drops copies the destination already has, and `EliminarFotoEvidenciaHandler` deletes the file only when no other row uses it (`archivoEnUso()`).
  - A partial carga shows "Parcial: X de Y suben · Z se quedan" in the DO (the + expands to show the ones staying) and in the orden de carga. The reporte and the manifest go to the client, so they show only the bultos that ship (no "de Y").
  - Bodega takes no decisions on salidas. It views, scans and adds photos. Armar, agregar, ajustar, devolver and cancelar use `$armaSalida` (inventario/operaciones/gerente/admin); embarque/DO, unir and mover use `$planificaSalida` (operaciones/gerente/admin); confirming uses `$confirmaSalida` (operaciones/gerente/admin). The buttons are hidden accordingly.
  - **Orden de salida sin DO:** when Inventario arma la salida, `CrearOrdenSalidaCommand::$generarDo` is false and the order is saved with `do_numero`/`do_anio` NULL (codigo `OS-000123` for new orders, `SAL-` for older ones; badge "Sin DO"). Pending OS without DO are listed only in the menu **"Orden de Salida"** (`GET salidas/ordenes`, `SalidaController::ordenes()`, view `salida/ordenes.php`); "Contenedor" (formerly "Salidas", `salidas/historial`) shows only orders with DO (or cancelled), so an OS moves there once Trafico generates its DO. The OS screens (list `salida/ordenes.php`, form `salida/armar.php`, and `salida/escaneo.php` while the order has no DO) show nothing about the DO: no "Sin DO" badge, no Generar DO, unir, confirmar, mover, reporte or manifiesto; only Crear OS, Modificar, agregar/ajustar cargas, devolver a bodega and "Eliminar OS" (`POST salidas/{id}/cancelar`, which returns to `salidas/ordenes` for an OS). The DO is created only from Contenedor > Crear DO. A DO never receives loose cargas: on a DO the button is **"Agregar OS"** (`GET|POST salidas/{id}/agregar-os`, Trafico, view `salida/agregar_os.php`), which merges the ticked pending OS into it with `MoverCargasSalidaHandler`; `agregar`/`agregarForm` redirect with an error for a DO, and "Ajustar bultos" on a DO can only remove bultos (the controller rejects LPNs not already in the DO and the modal disables them). Bodega can already scan it. Trafico opens it and "Generar DO y ordenar contenedor" (`ActualizarEmbarqueSalidaHandler`): empty number = `siguienteNumeroDo()` (MAX+1 FOR UPDATE, in the UnitOfWork), or a typed one checked with `existeNumeroDo()`; `SalidaOrden::asignarDo()`. Every salida created from the form (`POST /salidas`, any role) starts as an OS: the form (`salida/armar.php`, title "Crear OS") only picks cargas, with no container fields. Only "Sacar → DO nuevo" gets a DO on creation. In Contenedor (`salidas/historial`), Trafico's button is **"Crear DO"** (`GET|POST salidas/crear-do`, `SalidaController::crearDo()`, view `salida/crear_do.php`): container form + checkboxes of pending OS; the first ticked OS gets the DO and embarque through `ActualizarEmbarqueSalidaHandler`, and the others are merged into it with `MoverCargasSalidaHandler` (scans and photos kept). "Generar DO" in Orden de Salida opens it with `?os=<id>` preselected. `SalidaOrden::confirmar()` refuses an order without DO.
  - Confirming is a manual click when the container has actually left: "Confirmar salida (el contenedor salio)", with a modal that explains what is missing (bultos sin escanear per carga, DO, comentario) or asks to confirm (web `POST salidas/{id}/finalizar`; the PDA has no Finalizar button, and `bodega/api/salidas/{id}/finalizar` has a role filter). Finishing the scan never confirms. `#salida-abierta` marks an open DO for the live refresh. Closing requires a **comentario del cierre** (textarea next to the button, `comentario_cierre`; `SalidaOrden::confirmar()` rejects it empty; migration 068 adds `salida_ordenes.comentario_cierre` and `confirmado_por_usuario_id`). It is shown on the closed DO ("Cierre del DO", with date and user), in Rastreo's OS/DO table and in the bitacora entry. The PDA endpoint takes it as `comentario` in the body.
  - `CrearOrdenSalidaHandler` validates the container before creating anything, and stores it with the order.
- More cargas can be added to a **pending** DO (same container): `GET|POST /salidas/{id}/agregar` reuses `salida/armar.php` with `$ordenDestino` (no container form). `AgregarCargasSalidaHandler` reserves the new LPNs, and `SalidaOrden::agregarLineas()` holds the rules: pending only, no repeated LPN, and the DO becomes consolidated (`cliente_id` NULL) if a new client comes in. The repository upserts `salida_lineas`, so scans already done are kept.
- **Unir / sacar (one DO = one container):** on a pending DO, Trafico can unir it to another DO of the same container (`POST /salidas/{id}/unir`), or per carga "Sacar" it, either moving it to another pending DO or a new one (`mover-carga`) or returning it to bodega (`devolver-carga`).
  - From Historial de salidas, Trafico can tick several pending DOs and "Unificar" them into the one chosen (`POST /salidas/unificar`, `SalidaController::unificar()`): it runs the same `MoverCargasSalidaHandler` for each ticked DO.
  - `MoverCargasSalidaHandler` moves the lines **with their scan state** (`SalidaOrden::sacarLineas()` / `recibirLineas()`). An origin left empty is cancelled with `salida_ordenes.nota` ("Unida a DO.3 / 2026", migration 062).
  - A **confirmed** DO (finalized before the container was fully loaded) can receive only fully scanned lines. Those LPNs are consumed and their cargas synced, as in `ConfirmarSalidaHandler`.
  - `DevolverCargaSalidaHandler` releases the LPNs back to `available`.
  - The repository's `update()` deletes lines that are no longer in the order.
- A DO can mix clients (consolidated): `salida_ordenes.cliente_id` is NULL then (migration 057), and set only when all LPNs belong to one client.
  - Client names come from `SalidaOrdenRepositoryInterface::clientesPorOrden()`.
  - The scan screens (web and PDA) group by carga via `avancePorCarga()`.

- Each `SalidaOrden` gets a DO consecutive per year (`do_anio` + `do_numero`, shown as "DO.193 / 2026").
  - `PdoSalidaOrdenRepository::insert()` assigns it with `SELECT ... FOR UPDATE` inside the UnitOfWork.
  - The number restarts every year, and a unique key on (`do_anio`, `do_numero`) prevents duplicates.
  - Trafico can correct the number in "Datos del embarque" (`numero_do`, `SalidaOrden::cambiarNumeroDo()`); `ActualizarEmbarqueSalidaHandler` rejects a number another DO of that year already has (`existeNumeroDo()`). New DOs take MAX+1 of the year, so 2026 continues from the manual count (DO.211 was the first) and 2027 starts at 1.
- Shipment data (contenedor, sello, naviera from the `navieras` catalog, barco, fecha de cargue, ETD, destino) is the `Salida\Domain\ValueObject\DatosEmbarque` value object. It is editable until the order is cancelled.
- `GET /salidas/{id}/manifiesto` prints the manifest with one row per carga. `GET /salidas/{id}/manifiesto/excel` (button "Descargar Excel" on that page, `SalidaController::manifiestoExcel()`) downloads the same rows and totals as .xlsx laid out like the printed one: logo (`public/assets/images/logo.png`, a PNG copy of logo.svg), title and embarque lines on top, bordered table and bold totals (`EscritorXlsx` "documento" mode; other Excel exports keep the plain list mode). Cubicaje is shown in p3 exactly as captured (column CUB/P3), not converted to m3.
  - Kilos, m3 and valor come from `carga_lineas` and are prorated when only part of a carga's LPNs ship.
  - Line peso, valor **and `cubicaje_p3`** are line totals. Trafico types the line's total p3 from its sheet, for example 708.62 p3 for 131 bultos. Never multiply p3 by `cantidad`.
  - `LineaCarga::cubicajePies()` falls back to W×H×L×cantidad / 28316.85 when no p3 was typed. The form's auto-calc does the same.
- `GET /salidas/{id}/reporte` is the traffic team's "reporte de salida" sheet (`salida/reporte_imprimir.php`): FECHA (carga ingreso, m/d/Y), COMPAÑÍA, CLIENTE, MARCA, BULTOS, CUBICAJE P3, PESO, VALOR, ADUANERO, DESCRIPCION, with totals. It is built from the same `manifiesto()` rows (prorated), sorted by aduanero and fecha, and can be filtered with `?aduanero=`. `/reporte/excel` downloads the same rows as .xlsx (`EscritorXlsx`).

### Reempaque: trafico ordena, bodega ejecuta

- **Ordering (web):** Inventario or Trafico (inventario/operaciones/gerente/admin, `$ordenaReempaque`) orders it at `GET /reempaques` (`reempaque/ordenar.php`).
  - **One or several clients** (migration 077: `reempaque_ordenes.cliente_id` NULL = several; `clientesDeOrden()`). With several, bodega packs **one client per box** (`EmpacarBultoReempaqueHandler` rejects mixing unless all boxes go to a cliente destino, which is only allowed with one client), and when a box is closed it takes the client and most common marca of its contents (`CerrarCajaReempaqueHandler`, `rotularCaja()`). They check cargas (their scanned, free LPNs), pick a type and write an instruction (migration 058). Types offered (`TipoReempaque::seleccionables()`): **Reempacar** (`repack`, migration 076) and Cambiar caja. With Reempacar **bodega decides how many boxes**: join several bultos in one box (10 -> 5), split one bulto into several boxes (1 -> 2), or both in the same order (`permiteBultoEnVariasCajas()`). Consolidar/Dividir are only kept to read old orders. In the PDA, scanning a bulto that is already in another box is accepted but answered with `repartidoEn` and a yellow warning, so a double scan by mistake can be removed.
  - Origin LPNs go to `in_repack`.
  - **Change of client** (migration 072): "Las cajas nuevas quedan a nombre de" (`reempaque_ordenes.cliente_destino_id`, `IniciarReempaqueCommand::$clienteDestinoId`). The cargas keep their client (their invoices don't change); only the new boxes get the other client (`ReempaqueOrden::clienteCajas()` in `AbrirCajaReempaqueHandler`). Salidas, the manifest and the reporte de salida show the client of what ships (the box: `manifiesto()` joins the root LPN of each salida line).
  - **Nuevo ingreso** (migration 073): on a completed reempaque, "Nuevo ingreso con las medidas de las cajas" (`POST reempaques/{id}/nuevo-ingreso`, inventario/operaciones/gerente/admin, `GenerarIngresoReempaqueHandler`) creates new cargas (new trackings, e.g. aereo without pallet) of the boxes' client, **one per carga de origen** (`Reempaque\Domain\CajasPorCarga`: each box goes with the carga that has most bultos in it, so 412208 in 5 boxes gets its own carga with labels 1/5...5/5 and its proveedor; `cargasGeneradas()` lists them on the order page): one line per box with its W/H/L/peso/P3 (P3 auto unless typed), the originals' proveedores and aduanero, valor split per box, no client email. It generates one LPN per box (print, stick, scan in Recepcion), consumes the boxes and links box -> new LPN in `lpn_genealogia` (`reempaque_orden_id` NULL; `reempaque_ordenes.carga_generada_id`). Originals with no bultos left become `CargaStatus::REEMPACADA` (hidden from Ingreso and reportes). `manifiesto()` does not open an LPN that has a carga, so nothing is counted twice.
- **Execution (PDA):** Bodega runs it in the PDA app (`#/reempaques`, `bodega/api/reempaques/{id}/{abrir-caja|empacar|quitar|cerrar-caja|descartar-caja|terminar}`).
  - The `ReempaqueOrden` aggregate holds the rules: one open box at a time; a bulto in only one box unless Dividir; finish only when everything is in closed boxes.
  - Boxes are new LPNs `LPN-R<orden>-N`, `in_repack` until the order finishes. Each box's contents live in `lpn_genealogia`, and `reempaque_lpns.cerrada_at` marks it closed.
  - Closing a box generates its label (only the marca). Finishing redraws every box label with marca, proveedor (of the cargas inside, joined " / ") and its number "n/total" **among the boxes of its carga de origen** (`CajasPorCarga`) in codigo order, with smaller weights (`generate(..., $pesoSerie, $pesoProveedor)`) (`TerminarReempaqueHandler::dibujarEtiquetas()`, same file), printed from the web order page. Finishing consumes the origins and makes the boxes `available`.
- **Boxes in salidas:** a box has no `carga_id`. Contents are resolved recursively through the genealogy:
  - `LpnRepositoryInterface::bultosContenidos()` / `cargasContenidas()`;
  - `PdoCargasParaSalida::cajasListas()` (rows in Armar salida);
  - the manifest expands boxes to their original bultos per carga: kilos/p3/valor are prorated by the fraction of each original that ships (a bulto split into N boxes counts 1/N per box), and **bultos = physical units shipping** (each box counts once, in the carga with most content in it), so 10 bultos repacked into 4 boxes show 4 (`PdoSalidaOrdenRepository::manifiesto()`, also the reporte de salida and the Excel);
  - `PdoConteoBultosCarga` counts a bulto as despachado when its final box shipped;
  - `ConfirmarSalidaHandler` syncs the cargas inside the boxes.

### Fotos de evidencia (recepcion y salida)

- Photos are **per client carga** (all its bultos/pallets from several angles), never per barcode/LPN.
- Table `fotos_evidencia` (migration 059): `tipo` = `recepcion` (`carga_id`) or `salida` (`salida_orden_id` **and** `carga_id`: that carga when loaded into that DO). Files live in `public/uploads/evidencias/AAAA/MM/<uuid>.<ext>` (`Evidencia\Infrastructure\Storage\FotoEvidenciaStorage`).
- One API for PDA and web (`Api\FotoEvidenciaApiController`, multipart field `foto`, CSRF in `X-CSRF-Token`):
  - `GET|POST bodega/api/cargas/{cargaId}/fotos`: recepcion photos.
  - `GET|POST bodega/api/salidas/{ordenId}/fotos?carga={cargaId}`: that carga's photos in that salida. The carga is required and must be in the DO. Reempaque boxes (`caja-*` groups) get no photos.
- `SubirFotoEvidenciaHandler` accepts only real images (getimagesize: JPG/PNG/WEBP, max 10 MB).
- `public/assets/js/fotos-evidencia.js` shrinks each photo on the device (longest side 1600 px, JPEG 0.8) before uploading; both the PDA and the web gallery use it.
- PDA: a "📷 n" button on each carga in Recepcion (`#/fotos/cargas/{cargaId}/{titulo}`) and on each carga of a salida (`#/fotos/salidas/{ordenId}/{cargaId}/{titulo}`), with Tomar foto / Galeria.
- Web: the partial `evidencia/_fotos.php` shows groups.
  - Carga detail: Recepcion, plus one group per salida the carga is in (`SalidaOrdenRepositoryInterface::ordenesConCarga()`).
  - Salida page: one group per carga.
  - Upload: operaciones/bodega/gerente/admin. Delete (`POST fotos-evidencia/{id}/eliminar`, returns to the page it came from): gerente/admin only.

### Carga masiva (Excel/CSV)

- `/cargas/masiva` is restricted to gerente and admin.
- Flow: upload, then preview, then confirm. The validated plan lives in `$_SESSION['carga_masiva']` between preview and confirm.
- `Carga/Application/ImportarCargas/PrepararImportacionCargas` validates and groups the rows by `referencia`, without writing anything.
- `ImportarCargasHandler` registers each carga through `RegistrarCargaHandler`, one by one, so a failure does not stop the rest. It auto-creates missing proveedores (`PROV-####`), and can skip the client email (`RegistrarCargaCommand::$notificarCliente`).
- `.xlsx` files are read and written with ZipArchive and XML (`Carga/Infrastructure/Importacion`); there is no PhpSpreadsheet dependency.

### Label printing

Barcode and label images are generated server-side into `public/` (`PicqerBarcodeGeneratorService`, `LpnBarcodeGeneratorService`).

- "Generar LPN" (`GenerarLpnsParaCargaHandler`) only inserts the LPN and `etiquetas` rows. The PNGs are drawn by `GenerarImagenesEtiquetasLpnHandler` in batches with a time budget (about 0.1 s per label in prod; PHP stops at 30 s and nginx/Apache at 60 s). The generar request draws for 15 s, and `lpn/recepcion.php` shows a progress bar and calls `POST cargas/{id}/lpns/imagenes` until none are missing. A label counts as missing when its file does not exist. Labels are saved as 2-colour PNG (`LpnBarcodeGeneratorService::aBlancoYNegro()`, ~6 KB); when a carga reaches `en_transito` its label images are deleted (`ImagenesEtiquetasCargaInterface`) and get redrawn if someone opens its reception again. `php bin/mantenimiento.php [--simular]` (daily cron) deletes images of dispatched cargas and orphan labels/photos, converts old colour labels, and prunes old sessions/logs. Evidence photos are uploaded as WebP (JPEG fallback).
- The LPN label's serie (bulto X/Y) depends only on the template (Configuracion > Etiqueta LPN, `lpn_etiqueta_config.mostrar_serie`), not on the client's country. `paises.mostrar_serie_etiqueta` is no longer used. Migration 061 regenerated the labels that had come out without it.
- Images keep their file name when regenerated, so views link them with `url_archivo_publico()` (adds `?v=<mtime>`) to avoid stale caches. Uploaded documents are also stored under `public/uploads`. Physical printing goes through a separate local "Agente de Impresion LAN" at `http://localhost:9898`, which `public/assets/js/local-print.js` calls. Its source (PowerShell, no dependencies) is in `herramientas/agente-impresion/`; users download it from the Impresoras page as `public/descargas/AgenteImpresionLAN.zip` and install it with `Instalar.bat`. After changing the agent, rebuild the ZIP with `powershell -ExecutionPolicy Bypass -File herramientas/empaquetar-agente.ps1`.

### Seguridad, concurrencia y operacion

- **Uploads:** every user file goes through `Shared\Infrastructure\Storage\ArchivoSubido` (extension whitelist + real type with finfo + system-generated name; never the user's name). In production nginx refuses scripts under `/uploads` (`conf/vhost_nginx.conf` of the domain in Plesk, applied with `plesk sbin httpdmng --reconfigure-domain`).
- **Scope:** cliente/aduanero only see their own cargas (`AlcanceRastreo::permiteCarga()`, also in the API); internal screens by cargaId call `exigirCargaAccesible()` (404 for another bodega).
- **Concurrency:** a handler that moves LPNs out of `available` must lock them inside the UnitOfWork with `LpnRepositoryInterface::bloquearDisponibles()` (FOR UPDATE, ids sorted). Reempaque actions read the order with `findByIdParaActualizar()`. A salida scan writes only its line (`guardarEscaneoLinea()`), never `save()` of the whole order.
- **Time zone:** `ConnectionFactory` sets the MySQL session `time_zone` to the APP_TIMEZONE offset, so `NOW()` and PHP dates agree (all date columns are DATETIME). History was corrected on 2026-12-11 with `bin/corregir_zona_horaria.php` (run once; do not run again).
- **Cron (production):** `/etc/cron.d/lanimport-mantenimiento` runs `bin/mantenimiento.php` daily at 08:00 UTC (log in `writable/logs/mantenimiento.log`). `storage/logs/app-YYYY-MM-DD.log` rotates daily (30 days); production uses `LOG_LEVEL=info`.

### Cross-context rules (from the original project)

- Put state-transition invariants on enums/entities (e.g. `CargaStatus::assertTransitionTo`), not in handlers.
- Read config through `Config::get/int/bool`, never `$_ENV` directly.
- `Lpn`, `Salida` and `Reempaque` sit downstream of `Carga`. Use repository interfaces instead of reaching into another context's Infrastructure.
