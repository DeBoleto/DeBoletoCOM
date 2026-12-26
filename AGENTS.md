# AGENTS.md

Guidance for AI coding agents working in this repository.

## Project

**DeBoletoMX** — a Mexican ticket-selling platform ("deboleto"), a v2 rewrite of the legacy `deboletox` system that keeps the same MySQL schema. Domain naming is Spanish; code conventions follow standard Laravel.

Stack:

- **Backend:** Laravel 13.8 (`^13.8`), PHP ^8.3, Jetstream 5 + Fortify, Sanctum, Horizon (Redis queues), Spatie Permission + ActivityLog, OpenPay + Stripe, Twilio, DomPDF, Maatwebsite Excel.
- **Frontend:** Inertia v2 + Vue 3 + Tailwind CSS 4 + Pinia + Ziggy. Vite 8. TypeScript is installed for tooling only — components are plain JS.
- **Data:** Redis (Predis) is the public-site read layer; MySQL holds the legacy domain schema.

## Key commands

- **Dev:** `composer dev` (artisan serve + queue:listen + pail + vite concurrently), or `make start` / `make stop`.
- **Build:** `npm run dev` (vite watch) / `npm run build`.
- **Tests:** `composer test` or `php artisan test` (PHPUnit, SQLite `:memory:`, see `phpunit.xml`).
- **Sync Redis:** `php artisan events:sync-search` — syncs active events from legacy MySQL → Redis key `eventos_activos_app`.
- **Format:** `vendor/bin/pint` (defaults; no `pint.json` exists).
- **Setup:** `composer setup` (install + env + migrate + build).

## Architecture & conventions

### Modules (modular monolith)

- Each domain lives in `app/Modules/<Domain>/` with a `<Name>ServiceProvider.php` and `Models/`.
- Providers register routes via `loadRoutesFrom(base_path('routes/modules/<name>.php'))` in `boot()` and are listed in `bootstrap/providers.php`.
- Modules: `Events`, `Tickets`, `Orders`, `Venues`, `Users`, `BoxOffice`, `Dashboard`, `Payments`, `Checkout`, `Notifications`, `Reports` (+ `Shared`, no provider). Routes live in `events.php`, `venues.php`, `users.php`, `checkout.php`, `boxoffice.php`, `dashboard.php`; `tickets`, `orders`, `payments`, `notifications`, `reports` are empty stubs.
- Public-site/API controllers live in `app/Http/Controllers/Api/`; the ported modules (`BoxOffice`, `Dashboard`, `Checkout`, `Users`) keep their own `Http/{Controllers,Middleware,Requests}` plus `Services/`, `Queries/`, `Support/`.
- Areas and guards (`config/auth.php`, provider `usuarios` for all three):
  - **Taquilla** `/boxoffice/*` (`boxoffice.*`, guard `boxoffice`): seat-map sales, ~30 ticket print formats (Blade/DomPDF, mm layouts calibrated to physical printers — do not change), cash cut, cortesías, canje, reports. Menu access via `EnsureMenuPrivilege`, Gate abilities in `BoxOfficeAbilities`.
  - **Admin** `/dashboard/*` (`admin.*`, guard `admin`, module `Dashboard`): users/privileges, events, localities, venues, formats, tickets, refunds, monitors. Jetstream's customer account page is at `/admin` (route `dashboard`).
  - **Mapeador** (visual map editor): `resources/js/mapeador/mapeador.js` is a framework-free core mounted in a Shadow DOM (`Mapeador.mount(el, opts)`); `Admin/Venues/Mapper.vue` + `FormatMapperController` (`admin.venues.formats.mapper*`). The same file is copied to deboletoadmin `static/assets/js/mapeador/` — keep both copies identical. It saves every seat/label with `px/py` plus section `num/numx` cells (for deboletox) and an editor-only `<mapper>` block that `StageMapParser` ignores. The XML textarea editor in Formats stays as fallback.
  - **Checkout web** (guard `customer`, phone OTP via Stytch or email/password in `Users`): `/eventos/mapa/{evento}` (full venue map), `/checkoutprocess/{slug}` (multi-zone flow; `/evento/{slug}/asientos` 301s here), `/compra/{evento}/pago` (card 3DS, MSI 3/6, SPEI, coupons, Ticket Defender), OpenPay webhook + scheduled `checkout:reconcile` (every 5 min). Stripe fallback: after `CHECKOUT_STRIPE_AFTER_FAILURES` (default 2) OpenPay card failures per customer and event (cache, 2 h; `CardFailures`), card payments switch automatically to Stripe (no option, checkbox or mention of Stripe on the page: the "Tarjeta" method hides the card fields and MSI, the quote already includes Stripe's fee and "Pagar" goes to the hosted page; an OpenPay card payment is refused; only if the Stripe payment type 8 exists) — hosted Stripe Checkout Session (`Payments/Stripe/StripeCheckout`), single payment without installments, session id in `eventos_compras.pk_stripe`; the purchase is saved as `pk_evento_compra_tipo` 8 (`PaymentType::Stripe`) and its bank fee is recomputed per ticket with that row's `comision_porcentaje` instead of OpenPay's (3) — `Checkout/Services/StripeFees` reprices the cart for the quote, tickets and `total_comision_pago_linea`. Web filters use `PaymentType::Web->codes()` / `isOnlineCode()` (3 and 8), so webhooks, reconcile, refunds and PDF reports count Stripe as web; the Excel/CSV exports show it as "Venta web (Stripe)" (`PaymentType::displayName`); confirmed via `/compra/stripe/regreso`, signed webhook `POST /webhooks/stripe` (`STRIPE_WEBHOOK_SECRET`) and `checkout:reconcile`.
- Ticket transfers (traspasos): the owner of a paid purchase sends tickets from `/boleto/digital/{codigo}` («Transferir boletos» button under the QR, with the ticket folio above it (also on race passes), email or phone, mandatory confirmation; the link is sent immediately, not queued; email only unless `CHECKOUT_TRANSFER_WHATSAPP=true`; the owner can resend a pending link, which issues a new token and invalidates the old one) via `Checkout/Services/TicketTransfers`; the recipient opens `/traspaso/{token}` and must be logged in (guard `customer`, via `/traspaso/{token}/entrar` + `EnsureCustomer`); any account except the sender's can accept and the tickets go to the logged account (sha256 in `boletos_traspasos`, expires after `CHECKOUT_TRANSFER_HOURS` (72) or at the function start) to accept (no account is created). Accepting creates a paid $0 purchase with the same payment type and new tickets (new folio, status 2, same price/fees/sale date/seller); originals go to status 8 (Transferido, refused by the scanner) and the purchase to 6 when all are transferred. Tables cannot be transferred; for races the runner registration (`evento_boleto_carrera`) moves to the new ticket. Reports and exports exclude status 8, count money of purchases 0 and 6 (`PurchaseStatus::moneyStatuses()`), and attribute the new purchase to its origin (`Queries/Concerns/JoinsTransferOrigin`). SQL `database/sql/2026_12_17_boletos_traspasos.sql`.
- Participant edits: in «Mis compras» a paid race purchase of an active event with a registration questionnaire and runner registrations shows «Editar participantes» (`profile.participants`, `Users/Services/ParticipantEditor`) through the day `PROFILE_PARTICIPANTS_EDIT_DAYS` (2) days before the kit delivery (`eventos_kits.entrega_fecha`), inclusive; without a delivery date there is no button. The customer changes only the answers to the current questionnaire (prefilled from the answers or, for deboletox registrations, the fixed columns); `RaceRegistration::update` rewrites those answers and the fixed columns. The category does not change.
- Runner numbers: when runners are registered (web or boxoffice, `RaceRegistration::register`) each gets the lowest free `evento_boleto_carrera.num_participante` of the event (`Checkout/Services/RaceNumbers`, event row locked), filling the ranges of `eventos_carrera_numeracion` (edited in deboletoadmin, SQL `deboletoadmin/docs/sql/eventos_carrera_numeracion.sql`) in order; without ranges numbering starts at 1. Runners beyond a full last range get no number.
- Virtual queue (fila virtual): per-event, Redis only (`Checkout/Queue/RedisVirtualQueue`, keys `virtual_queue:*`, connection `VIRTUAL_QUEUE_REDIS_CONNECTION`). `EnterVirtualQueue` middleware gates only seat picking (`checkout.process`, `checkout.map`, `section`, `venue`, `hold`) — never payment; without a pass pages redirect to `/compra/fila/{evento}` and JSON returns 429 `VIRTUAL_QUEUE` (handled in `components/checkout/api.js`). `virtual-queue:release` (every 10 s) admits rate/6 people (rate = people per minute) and drops visitors who stopped polling for `abandon_seconds`; passes last `access_minutes` from release. Turned on/off with `virtual-queue:set {evento} activar|desactivar|ritmo|estado`, the admin event page, or deboletoadmin's event detail (`services/fila_virtual.py` writes the same `virtual_queue:events`/`virtual_queue:slugs` hashes and JSON `{rate, slug, name}` — keep both in sync; needs `REDIS_PREFIX` empty and the shared Redis). Shows the real position (no offset, unlike deboletox). Tests bind `Tests\Support\InMemoryVirtualQueue`.
- Event location: each event has its own location (`eventos.ubicacion_lugar|direccion|localidad|municipio|estado|latitud|longitud`, SQL `database/sql/2026_12_20_eventos_ubicacion.sql`); every empty field falls back to the escenario's (place → `eventos.direccion` → escenario name, address, city, state, coordinates). The escenario only gives the seat map. `App\Modules\Events\Support\EventLocation` (`EventoVista::ubicacion()`, `direccionVisible()`, `EventLocation::many()` for lists) applies the same rule as `services/evento_lugar.py` in deboletoadmin and `apps/deboleto/evento_lugar.py` in organizador (identical copies). Saving a location also writes the place to `eventos.direccion` (deboletox and boxoffice still read it). It is picked on a MapLibre + OpenFreeMap map with `resources/js/ubicacion/ubicacion-editor.js` (identical copy in deboletoadmin `static/assets/js/ubicacion/` and organizador `static/js/ubicacion/`; no Google Maps), whose search goes through the server: Photon for search and Nominatim for reverse geocoding (`EventGeocoder`, cached, `GEOCODER_*` env). Edited in organizador (event info), deboletoadmin (event detail «Ubicación en DeBoleto») and the admin event page (`admin.events.location`, which also patches the Redis detail/listings via `EventLocationRedis`). Redis `detalle_evento` carries `lugar, escenario, direccion, ciudad, municipio, estado, latitud, longitud`; the event's coordinates only paint the detail map. Listings (`eventos_activos_app`, `eventos_sidebar_app`, groupings) carry the event's place but keep the escenario's `ciudad`, `estado`, `latitud`, `longitud` (`ubicacion_listado`), so the carousel and «Cerca de ti» order exactly as before until map locations are complete and state names normalized. Boxoffice print formats are unchanged.
- Map prices: `eventos.precio_con_comision` (toggled in deboletoadmin, default 0) makes the web map show each price plus the DeBoleto service fee (`WebCatalog::displayPrice` → `TicketPricing::serviceFee`, no bank fee) for zones, seats, specials and packages; display only — the charge is unchanged.
- Organizer reports: the organizador project downloads the general sales report (PDF) and, for races, the participants Excel through signed links to `/reportes-organizador/{general|participantes}/{evento}` (`OrganizerReportsController`, HMAC-SHA256 of `tipo.evento.expires` with `ORGANIZER_REPORTS_SECRET`, max 15 minutes, no session). Same reports as the boxoffice.
- Fresh documents: every PDF/ZIP response passes through the global `FreshDocumentResponse` middleware (`Cache-Control: no-store`, `Pragma`, `Expires: 0`, and the generation time `-Ymd-His` added to the `Content-Disposition` filename); `resources/js/support/freshDocuments.js` adds `?t=` to clicks on document links (path list `DOCUMENT_PATHS`, keep it in sync with new PDF routes) and `freshUrl()` for `window.open`.
- Box-office deliveries: box-office sales leave their tickets Pending (4) until delivered — print, digital PDF/ZIP, WhatsApp or email (`TicketMailSender` marks only the Pending ones as Issued). The seller sales reports (`SalesReportBuilder`: daily cut, sales by date) pass `undelivered: true` to `SalesBreakdownQuery`, so they also count Pending tickets of paid purchases (`estatus` 0), matching the cash register panel; the event reports still count only Issued tickets.
- Event-ID-specific legacy business rules are isolated in `config/boxoffice.php` and `config/checkout.php`; keep them there.
- Checkout writes order + tickets as Pending (status 4) before charging and issues them only on confirmed payment. v2 purchases are tagged `"source":"web-v2"` in `eventos_compras_logs.json_compra`; webhook/reconcile ignore legacy purchases.
- Seat holds live only in Redis (`RedisSeatLocks`, atomic Lua; hash `seat_holds:{función}`) for web, taquilla and admin — nothing is written to `eventos_reserva_boleto` anymore (deboletox no longer sells). The connection is `SEAT_HOLDS_REDIS_CONNECTION` (`holds` = its own server/DB; needs AOF + `noeviction`). If Redis is down, seats cannot be held. `checkout:sweep-holds` clears expired holds every 15 s; the final purchase re-checks sold seats in MySQL with `lockForUpdate`. Tests bind `Tests\Support\InMemorySeatLocks`. Availability is broadcast in realtime over Laravel Reverb; hold TTL is 7 min (web and taquilla).

### Redis read-model (CQRS-lite)

- The public site reads pre-baked JSON from Redis keys, not Eloquent: `eventos_activos_app`, `eventos_sidebar_app`, `detalle_evento:{slug}`.
- Top sellers: deboletoadmin's daily cron `actualizar_ranking_recaudacion` writes `orden_recaudacion` (1 = most revenue yesterday, from `SUM(eventos_compras.total_compra)` of paid purchases; null otherwise) into each `eventos_activos_app` item. The home's "Eventos Populares" section (`App\Support\TopSelling`, top 10) and `/buscar?filtro=populares` use it; without a ranking the home falls back to the old popular events.
- Event priority: `eventos.prioridad` (1 high, 2 normal default, 3 low = events published by the organizador; SQL `database/sql/2026_12_16_eventos_prioridad.sql`, edited in deboletoadmin's event detail) travels as `prioridad` in `eventos_activos_app` and `eventos_sidebar_app`. The home carousel and "Cerca de ti" sort by it first (`EventPriority`, `useNearbyOrder.byCloseness`), then by closeness and date.
- `app/Console/Commands/SyncSearchData.php` populates the main key from the `view_eventos` DB view (fallback: `eventos` table).
- `routes/web.php` renders Inertia pages (`Home`, `EventDetail`, `Dashboard`) from these keys; `abort_unless($data, 404)` guards detail pages.
- API controllers (`SearchController`, `CategoriesController`, `VenuesController`) are thin readers of the same blob, with hand-built arrays (no API Resources / Form Requests / Services layer).
- Recintos pages (`/recinto/{slug}`, `/api/venues`) read the upstream keys `escenarios_unicos` (venue catalog) + `eventos_por_escenario` (events grouped by venue name) directly — no sync step. `VenuesController` joins them on exact normalized name (`app/Support/VenueNameNormalizer`) and lists only recintos with at least one active event; `/recinto/{slug}` 404s for event-less venues.

### Domain models (legacy style)

- Active-record style: heavy raw SQL helpers, overridden `save()`/`create()`/`delete()` with audit stamps (`modificacion_pk_usuario`, `creacion_fecha`, soft-delete via `eliminado = 1`).
- DB-view convention: `static view()` / `viewFind()` query `view_*` views (e.g. `view_eventos`, `view_usuarios`).
- Tables/columns are Spanish. Two user systems exist: public `App\Models\User` (Jetstream/Sanctum, `users`) vs back-office `App\Modules\Users\Models\Usuarios` (`usuarios`, phone OTP login).

### Routing

- Public URLs are Spanish: `/evento/{slug}`, `/recinto/{slug}`, `/buscar`. Data endpoints use `/api/*` and return JSON.
- Route names: lowercase, dot-separated (`home`, `event.detail`, `venue.detail`, `api.search`, `api.categories`, `api.venues`, `buscar`).
- No route model binding; `{slug}` params are matched against Redis JSON.

### Frontend

- Pages in `resources/js/Pages/`; app pages compose their own shell (`SiteHeader`, `SiteFooter`, `MobileBottomNav`) + auth modals — they do not use `AppLayout.vue`.
- All `.vue` files use plain `<script setup>` (no `lang="ts"`). Alias `@` → `resources/js` (tsconfig/jsconfig).
- Backend access: Ziggy `route()` (heaviest usage), Inertia `useForm`/`router`, and native `fetch()` for `/api/search`, `/api/venues`, `/api/categories`.
- Design tokens and Tailwind 4 CSS-first config live in `resources/css/app.css` (brand `#4ecba0` / `#22c55e`); `tailwind.config.js` is largely vestigial.
- SEO is server-rendered: routes/controllers pass an `seo` prop built with `App\Support\Seo\SeoMeta` (+ `SchemaOrg` for JSON-LD); `resources/views/partials/seo.blade.php` prints title/description/canonical/OG/Twitter/JSON-LD into the HTML, and `components/SeoHead.vue` keeps them in sync on client navigation. `HandleInertiaRequests` shares a default `seo` with `noindex` for every route outside `home`, `event.detail`, `venue.detail`, `buscar`.
- Meta pixel: `App\Modules\Checkout\Tracking\MetaTracker::track()` queues each event twice with one `event_id` — in the session (shared prop `metaPixel`, fired by `resources/js/support/metaPixel.js` on Inertia `navigate` with `fbq('trackSingle')`) and to the Conversions API (`SendConversionEvent`). Pixel IDs come from `eventos.pixel` (browser only) + `eventos_pixel` (browser + API with token). `_fbp`/`_fbc` cookies are excluded from encryption in `bootstrap/app.php`.
- `/sitemap.xml` and `/robots.txt` are dynamic routes (`SitemapController`, cached 1h) built from Redis: home, active events, categories, venues with events. There is no `public/robots.txt`.
- Test charges: `pk_usuario`s listed in `CHECKOUT_TEST_CHARGE_USERS` (comma-separated) are charged `CHECKOUT_TEST_CHARGE_AMOUNT` (default 1 MXN) on OpenPay card payments and `CHECKOUT_TEST_CHARGE_STRIPE_AMOUNT` (default and minimum 10 MXN, Stripe's minimum) on Stripe, without installments; the purchase keeps real totals and `json_compra.test_charge = true`. Test purchases skip Meta conversions.

## Testing

- PHPUnit (Pest is NOT installed). Layout: `tests/Unit` + `tests/Feature` per `phpunit.xml`.
- Tests use `RefreshDatabase`, SQLite `:memory:`, snake_case methods (`test_*`), classes end in `Test`.
- Besides Jetstream scaffolding, domain tests live in `tests/{Feature,Unit}/{BoxOffice,Checkout}`, `tests/Feature/Admin`, `SeoMetaTagsTest`, `SitemapTest`, `StageMapParserTest`. None run against the real legacy MySQL schema.
- `ExampleTest` fails without a reachable Redis.

## Known gotchas / dangling references

- `routes/web.php` imports non-existent `App\Http\Controllers\HomeController` (unused import).
- Missing referenced classes: `App\Library\*` (`FormatValidation`, `Errors`, `DateTimeBuilder`, `Encryption`, `XMLConverter`, `DataTable`), `App\Exceptions\ApplicationException`, `App\Notifications\UserResetPasswordNotification`.
- `AppServiceProvider` gates Horizon with `hasRole('admin')`, but `App\Models\User` does not use the Spatie `HasRoles` trait.
- `belongTo()` typo (instead of `belongsTo()`) appears in many models — would throw if invoked.
- Duplicate `ActivityLog` model: `app/Shared/Models/ActivityLog.php` and `app/Modules/Shared/Models/ActivityLog.php` (same table `activity_logs`).
- `app/Shared/Cache/CacheStrategy.php` uses `Cache::tags()` (Redis/Memcached only), but `.env` sets `CACHE_STORE=database` — tagged caching will fail under the database store.
- Module routes are loaded via `loadRoutesFrom()` on a plain `ServiceProvider`, so they get no middleware group by default. The ported modules (`boxoffice`, `dashboard`, `checkout`, `users`) wrap their routes in `Route::middleware('web')`; `events.php` and `venues.php` still have none (no session/CSRF/Inertia middleware).
- Domain tables have no Laravel migrations (legacy MySQL schema pre-exists). Only framework tables (users, cache, jobs, Sanctum, Spatie, activity_log) are migrated.
- `config/modules.php` is declared but never referenced — `bootstrap/providers.php` is the source of truth.
- `USE_LOCAL_JSON=true` swaps event image URLs to local placeholders for offline dev; `localdev/*.json` files are offline data fixtures.

## Style

- `.editorconfig`: 4-space indent, LF endings, final newline, trim trailing whitespace.
- Pint available with defaults (no config file). No enforced CI lint step.
- Do not add code comments unless asked. Keep changes consistent with surrounding code style.
