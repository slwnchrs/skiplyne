# SkipLyne — Complete Feature Report

> Complete, line-by-line feature inventory of the SkipLyne School Canteen
> Pre-Ordering System (`skipline/canteen`) found in this repository.

**Scope of this report:** every feature implemented in the application, including
tiny implementation details (constants, session keys, status labels, validation
rules, route handlers, business logic).

**Stack:** PHP ≥ 8.1 · ext-json / ext-mbstring / ext-pdo · Custom lightweight
framework (Router, Request, Response, View, Auth, Flash, Sanitizer, Env, Database,
Logger, HttpException) · MySQL / SQLite · PHP sessions · Plain-PHP views · Vanilla
JS + custom CSS.

---

## Table of Contents

1. [Project Overview](#1-project-overview)
2. [System-Level Features](#2-system-level-features)
3. [Authentication & Account Features](#3-authentication--account-features)
4. [Menu Browsing Features](#4-menu-browsing-features)
5. [Cart & Ordering Features](#5-cart--ordering-features)
6. [Kitchen / Service Board Features](#6-kitchen--service-board-features)
7. [Admin Features](#7-admin-features)
8. [Framework / Cross-Cutting Features](#8-framework--cross-cutting-features)
9. [Complete Route Table](#9-complete-route-table)
10. [Data Model](#10-data-model)
11. [Business Rules & Logic](#11-business-rules--logic)
12. [Frontend Feature Summary](#12-frontend-feature-summary)
13. [Notable Gaps / Observations](#13-notable-gaps--observations)
14. [Complete Feature List (Condensed)](#14-complete-feature-list-condensed)
15. [Flows & Logic Summaries](#15-flows--logic-summaries)
16. [Change Report — 24 November 2026](#16-change-report--24-november-2026)
17. [Change Report — 24 November 2026 (second pass)](#17-change-report--24-november-2026-second-pass)

---

## 1. Project Overview

- Composer name: `skipline/canteen`
- Description: *SkipLyne - School Canteen Pre-Ordering System*
- Type: `project`
- License: MIT
- Autoload: PSR-4 `App\` → `src/`, files: `src/Helpers/helpers.php`
- PHP requirement: `>= 8.1`
- Extensions required: json, mbstring, pdo
- Serve script: `php -S localhost:8000 -t public public/router.php`

### 1.1 Landing Page — `GET /`

**Feature implemented:** Public landing page with live system self-checks and marketing content.

**Tiny details / logic:**

- The route handler (`public/index.php`) opens a DB transaction-free check:
  - `Database::connection()->query('SELECT 1')`
  - on success: `databaseConnected = true`; on failure: capture exception message, `Logger::debug(...)`, `databaseConnected = false`.
- View data passed to `View::page('welcome', [...])`:
  - `phpVersion` → `PHP_VERSION`
  - `environment` → `config('app.env', 'production')`
  - `debug` → `config('app.debug', false)`
  - `autoloader` → `Composer (vendor/autoload.php)` | `PSR-4 fallback (src/)`
  - `timezone` → `date_default_timezone_get()`
  - `databaseConnected`, `databaseError`
  - `routes` → `$router->routes()` (flattened method+uri list)
- Options: `title => 'Home'`, `body_class => 'page-welcome'`.
- Marketing sections in `views/welcome.php`:
  - Hero: eyebrow, H1 (two lines), lede, CTAs, benefits checklist (✓ Live daily stock, ✓ Pickup time you choose, ✓ Kitchen status updates).
  - Signed-in welcome line with role badge.
  - Example pickup ticket: order `#SL-261116`, pickup today · 12:30 PM, items `2× Jollof rice & chicken`, `1× Fresh orange juice`, total `money(67)`.
  - Floating cards: "Live menu – Stock updates as orders come in"; "Queue skipped – Collect at your pickup time".
  - "How pre-ordering works" — 3 steps.
  - Audiences: Students & teachers / Parents / Canteen team.
  - CTA buttons.

### 1.2 Health Check — `GET /health`

**Feature implemented:** JSON health probe.

**Tiny details / logic:**

- Handler returns JSON:
  - `status` → `Database::isConnected() ? 'ok' : 'degraded'`
  - `application` → `config('app.name', 'SkipLyne')`
  - `environment` → `config('app.env', 'production')`
  - `php` → `PHP_VERSION`
  - `database` → `up` | `down`
  - `timestamp` → `gmdate('c')`
- HTTP status: **200** when DB up, **503** when down.

---

## 2. System-Level Features

### 2.1 Landing Page — `GET /`

Covered in detail in §1.1.

### 2.2 Health Check — `GET /health`

Covered in detail in §1.2.

### 2.3 Security Headers (all dynamic responses)

- `X-Content-Type-Options: nosniff`
- `X-Frame-Options: DENY`
- `Referrer-Policy: strict-origin-when-cross-origin`
- Remove `X-Powered-By`.

### 2.4 Error Handling Flow

- `set_error_handler` converts warnings → `ErrorException` (deprecations ignored/log-only; `@` suppression respected).
- `display_errors` only when `APP_DEBUG=true`.
- Front controller catch block:
  - `HttpException` → status from exception; log when status ≥ 500.
  - message: HTTP exception message, or debug message / generic message.
  - debug detail: class, message, file:line, trace (only when debug and not HTTP).
  - JSON response when `$request->wantsJson()`; otherwise `View::error(...)`.
  - HTTP exception headers applied.

---

## 3. Authentication & Account Features

### 3.1 Login — `GET /login`, `POST /login`

**Feature implemented:** Sign-in for all roles.

**Controller:** `App\Controllers\AuthController`

**Logic / details:**

- `showLogin`: if `Auth::check()` → redirect via `Auth::homePath(Auth::role())`; else render login with `Flash::old('email')`.
- `login`:
  - If already authenticated → redirect home.
  - `Sanitizer::email($request->input('email', ''))`; old email retained.
  - CSRF check via `Sanitizer::verifyRequest($request)` → fail renders login with status **419** ("session expired before the form was submitted").
  - Lockout check via `lockoutRemaining()` → locked → render login with status **429** + lockout message.
  - Field validation → errors → render login with status **422**.
  - Attempt via `Auth::attempt($email, $password)`.
  - Failure → `recordFailure()` → render login **401** with generic credentials message.
  - Success → `clearFailures()`, flash welcome (first name from full name), redirect via `Auth::pullIntended(Auth::homePath($user['role']))`.

**Constants (AuthController):**
- `MAX_LOGIN_ATTEMPTS = 5`
- `LOCKOUT_SECONDS = 300`
- `THROTTLE_KEY = '_login_throttle'`

**Lockout logic:**
- State: `{count, last, locked_until}` in session.
- `lockoutRemaining()`: if locked_until > now → seconds remaining; if expired → clear failures.
- `recordFailure()`: reset window if `last + LOCKOUT_SECONDS < now`; increment count; set `locked_until = now + LOCKOUT_SECONDS` when count ≥ max.
- `clearFailures()`: unset throttle key.
- `lockoutMessage(seconds)`: minutes = max(1, ceil(seconds/60)); message text.

### 3.2 Registration — `GET /register`, `POST /register`

**Feature implemented:** Public registration limited to **student** and **teacher**.

**Controller:** `App\Controllers\AuthController`

**Logic / details:**

- `showRegister`: if authenticated → redirect home; else render with old values (`full_name`, `email`, `role` defaulting to student).
- `register`:
  - Old input sanitized: `full_name` (max 120), `email` (max 190), `role` (`Sanitizer::role`, max 20).
  - CSRF → 419 on failure.
  - Full name validation: min 2 chars; regex `^[\p{L}][\p{L}\p{M}\s.'-]*$`u.
  - Email validation: non-empty + `FILTER_VALIDATE_EMAIL`.
  - Role must be in `User::REGISTERABLE_ROLES` (student, teacher) → else error.
  - Password: min 8; max 72 bytes; must include ≥1 letter and ≥1 number.
  - Confirmation must match.
  - Email uniqueness via `User::emailExists($email)` (with `$exceptId` support).
  - Create via `User::create(...)`; catch `PDOException` code `23000` (duplicate email) → friendly error; else log + generic failure.
  - On success: `Auth::login($user)`, flash success, redirect home.

### 3.3 Logout — `POST /logout`

**Feature implemented:** Destroy session.

**Logic / details:**

- CSRF required (`Sanitizer::verifyRequest`) → 419.
- `Auth::logout()` clears `_auth_user_id`, `_auth_last_activity`, `_intended_url`; regenerates session id; rotates CSRF; caches user as `false`.
- Flash success; redirect `/login`.

### 3.4 Account — `GET /account`

**Feature implemented:** Signed-in account overview.

**Logic / details:**

- Auth + `RoleMiddleware::allow(...User::ROLES)` (any known role).
- Controller loads user via `Auth::user()`, passes `user` + `roleLabel` to `views/auth/account.php`.
- View shows: first name, role label, email, last sign-in, member since, next steps per role, security list, logout form.

### 3.5 Auth Helper Logic — `App\Helpers\Auth`

- Session keys: `_auth_user_id`, `_auth_last_activity`, `_intended_url`.
- Cached user per request (`array|false|null`).
- `user()`: reads session id, idle-timeout check, loads user from DB, checks `is_active == 1`; clears session if inactive.
- `check()`, `guest()`, `id()`, `role()`, `name()`.
- `hasRole(...$roles)`, `isAdmin()`, `isStaff()` (staff+admin), `canOrder()` (student+teacher).
- `attempt(email, password)` → `User::attempt` → on success `login`.
- `login(user)`: regenerate session id, set keys, rotate CSRF, cache.
- `logout()`: unset keys, regenerate, rotate CSRF, cache false.
- `refresh()`: re-read from DB.
- `setIntended(path)` / `pullIntended(default)`: only same-site absolute paths accepted (no `//`, no `\`), prevents open redirect.
- `homePath(role)`: admin → `/admin`, staff → `/staff/queue`, student/teacher → `/menu`, default → `/account`.

### 3.6 User Model Logic — `App\Models\User`

- Roles: `student`, `teacher`, `staff`, `admin`; `ROLES` list; `REGISTERABLE_ROLES` = student + teacher.
- Dummy hash for timing-safe enumeration resistance.
- Public columns: `id, full_name, email, role, is_active, last_login_at, created_at, updated_at` (password excluded).
- `find`, `findByEmail`, `emailExists`, `attempt`, `create`, `updatePassword`, `updateProfile`, `touchLastLogin`, `isKnownRole`, `roleLabel`.

---

## 4. Menu Browsing Features

### 4.1 `GET /menu` — `MenuController@index`

**Feature implemented:** Live daily menu browsing for students/teachers.

**Logic / details:**

- Inputs: `category` (sanitized max 100, slugified) and `q` (search max 80).
- `$today = date('Y-m-d')`.
- Categories: `$this->categories->withItemCounts(true)` (only active).
- Items: `$this->items->catalog($categorySlug, $search !== '' ? $search : null, $today)`.
- Grouped by category name (fallback: "More from the canteen").
- Stats computed per stock state: available / low / sold_out / unavailable.
- Selected category resolved by slug.
- View: `views/student/menu.php` with title "Today’s menu", body class `page-menu`.

**View features (tiny details):**
- Toolbar: GET form `menu-search` (input `q`, hidden `category` when filtering), Search button, Clear button when filters active.
- Chips row: category chips with item counts; `aria-current="page"` on active.
- Results head: selected category name, or `Results for “q”`, or "Everything on the counter"; item count.
- Empty state: "Nothing matches that yet" + CTA to show whole menu.
- Item cards: media (image or initials), category label, name, price (`money`), description (`nl2br` or fallback text), badge by stock state, Add to cart / Sold Out button with data attributes.

---

## 5. Cart & Ordering Features

### 5.1 `GET /cart` — `OrderController@cart`

**Feature implemented:** Cart page rendering + checkout data.

**Logic / details:**

- `$today = date('Y-m-d')`.
- Catalogue built from `MenuItem::catalog(null, null, $today)` (all items for the day) into map keyed by item id with: id, name, price, stock, available, category.
- Pickup slots via `Order::pickupSlots()`.
- Max items via `config('app.canteen.max_items_per_order', 20)`.
- Storage key via `Order::CART_STORAGE_KEY`.
- View: `views/student/cart.php`, title "Your cart", body class `page-cart`.

**View details:**
- Two-step layout: Step 1 of 2 "Your items" (`data-cart-page`, `data-cart-lines`, `data-cart-empty`, `data-cart-notices`, `data-cart-form`, `data-cart-hidden-lines`, `data-cart-submit`, `data-cart-count`).
- Step 2 of 2 "Pickup & total" (`data-cart-summary-count`, `data-cart-subtotal`, `data-cart-total`, `data-cart-error`).
- Form: `POST /orders` with CSRF, `pickup_time` select (required), `notes` textarea (max 500), hidden `items[id]` inputs, submit button `data-cart-submit` (disabled when empty, text "Place Pre-Order").
- Noscript warning: cart requires JavaScript.

### 5.2 `POST /orders` — `OrderController@store`

**Feature implemented:** Checkout — validate cart, place order, handle failures.

**Logic / details:**

- CSRF via `verifyCsrf` → 419 on fail.
- Lines: `$request->input('items', [])` → normalised via `normaliseLines` (id ≥1, qty 1–99, duplicates summed).
- Pickup time: `Sanitizer::text($request->input('pickup_time', ''), 25)`.
- Notes: `Sanitizer::text($request->input('notes', ''), 500)`.
- Calls `Order::create(userId, lines, pickupTime, notes)`.
- Catch `InvalidArgumentException` → flash error + redirect `/cart`.
- Catch `Throwable` → log + flash generic error + redirect `/cart`.
- Success → flash `Order {order_number} is confirmed...` → redirect `GET /orders/{id}?new=1`.

### 5.3 Order Placement Logic — `App\Models\Order`

**Feature implemented:** Atomic order creation with stock reservation.

**Constants:**
- `CART_STORAGE_KEY = 'skipline.cart.v1'`
- `PICKUP_SLOT_COUNT = 8`
- Statuses: `pending`, `preparing`, `ready_for_pickup`, `completed`, `cancelled`.
- `STATUSES`, `STATUS_LABELS`, `STATUS_TONES`.
- `TRANSITIONS`:
  - pending → [preparing, cancelled]
  - preparing → [ready_for_pickup, cancelled]
  - ready_for_pickup → [completed]
  - completed → []
  - cancelled → []

**Logic / details:**

- `pickupSlots(?DateTimeImmutable $now = null)`: interval = `max(5, config('app.canteen.pickup_slot_minutes', 15)) * 60`; first slot = next boundary after now; 8 slots; value `Y-m-d H:i:s`; label today ? `g:i A` : `D j M, g:i A`; date `Y-m-d`; time `H:i`.
- `create(int $userId, array $lines, string $pickupTime, ?string $notes = null)`:
  - normalises lines; empty → error; userId ≤ 0 → error.
  - max items: `max(1, config('app.canteen.max_items_per_order', 20))`; total quantity cap.
  - normalises pickup time (must be one of generated slots) → else `InvalidArgumentException`.
  - notes sanitized (max 500).
  - transaction: lock items (`lockItems` with `FOR UPDATE` on MySQL), validate each: exists / active / category active / stock > 0 / qty ≤ stock / deduct.
  - price = round(price,2); line_total = round(price*qty,2); subtotal accumulates.
  - order number allocation: prefix `SL-` + `ymd` + `-` + uppercase hex of 3 random bytes; up to 10 attempts.
  - insert into orders + order_items (snapshots).
  - returns order via `findForUser`.
- `lockItems(PDO $pdo, array $itemIds, string $date)`: SELECT with LEFT JOIN categories, INNER JOIN daily_inventory on `(menu_item_id, inventory_date)`; `FOR UPDATE` when MySQL.
- `deduct(menuItemId, date, quantity)`: conditional `UPDATE ... stock_remaining = stock_remaining - :quantity WHERE ... AND stock_remaining >= :quantity_check`; returns true only if row changed.
- `releaseStock(...)`: returns portions to stock, capped at `stock_total`.
- `queue(int $limit = 100)`: orders with status in pending/preparing/ready; order by pickup_time ASC, id ASC; limit clamped 1–200; joins users for customer name/role; computes `pickup_epoch`, `minutes_to_pickup`.
- `queueSummary()`: pending/preparing/ready counts + `active` sum.
- `dashboardStats(?string $date = null)`: today orders count; revenue = SUM(CASE WHEN status <> cancelled THEN total_amount ELSE 0 END) within day; active = queue summary.
- `todayOrders(?string $date = null, int $limit = 50)`: orders placed today, desc.
- `statusForUser(int $orderId, int $userId)`: scoped by user; adds `is_final`, `is_cancelled`.
- `transition(int $orderId, string $targetStatus)`: within transaction; `FOR UPDATE` on MySQL; same-status short-circuit (changed=false); invalid transition → `InvalidArgumentException`; optimistic lock `WHERE id = :id AND status = :current_status`; rowCount must be 1; on cancel release stock; returns updated order.

### 5.4 Order Status / History / Polling

- `GET /orders/{id}` — `OrderController@show`: route id int ≥1 (else 404); `findForUser`; 404 if missing; passes `isNew` from `query('new')`; view `student.order_status` with scripts `['order_polling.js']`.
- `GET /orders/{id}/status` — `OrderController@status`: route id; `statusForUser`; returns JSON `{order, polled_at}` with `Cache-Control: no-store, no-cache, must-revalidate`; 404 if missing.
- `GET /orders` — `OrderController@index`: `forUser` + `summaryForUser`.

### 5.5 Customer Polling — `public/assets/js/order_polling.js`

**Feature implemented:** Live order status updates for the customer.

**Logic / details:**

- Starts on `[data-order-status]` root; reads `data-status-url`, `data-poll-ms` (default 5000).
- Final statuses: `completed`, `cancelled`; stops polling on final.
- Poll interval backoff: `delay = min(pollMs * 2^failures, 30000)`.
- On 401/419 → stop, live mode "Sign in to resume live updates".
- Updates badge, timeline, cancelled box, announcer, live indicator.
- Visibility change → poll(true).

### 5.6 Cart JS — `public/assets/js/cart.js`

**Feature implemented:** localStorage cart engine.

**Logic / details:**

- Storage key default `skipline.cart.v1`; event `skipline:cart-changed`; max line quantity 99.
- Config sources: `#cart-global-config` (footer) and `#cart-config` (cart page); catalogue map from cart page.
- `readCart()` supports both wrapped `{version, items, updatedAt}` and legacy array formats.
- `addParsedItem`: id > 0, qty > 0, cap 99, store `{id, quantity, name, price}`.
- `writeCart` sets version/updatedAt, dispatches event.
- `cartQuantity` sums quantities.
- `formatMoney(value)`: symbol + `toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2})`.
- `initials(name)`.
- `updateBadges()`: `[data-cart-count]` nodes; label `99+` cap.
- `showToast(message, tone)`: `[data-cart-toast]`, hidden, classes `cart-toast`/`cart-toast--{tone}`, auto-hide 2800 ms.
- `handleAdd(button)`: disabled guard; id parse; stock check (`nextQuantity > stock` → toast); max items per order check; sets "Added ✓" + `btn--added` for 1300 ms; toast.
- Cart page init: reconcile against catalogue (missing → remove + notice; sold out → remove + notice; qty > stock → reduce + notice); render lines sorted by item name; hidden inputs `items[{key}]=qty`; qty min/max; decrease disabled at 1; increase disabled at stock; remove; submit guard; pageshow reset; event wiring.

---

## 6. Kitchen / Service Board Features

### 6.1 `GET /staff/queue` — `StaffController@index`

**Feature implemented:** Live kitchen queue board.

**Logic / details:**

- Passes: `orders` (queue), `summary` (queueSummary), `lastUpdated` (H:i:s), `refreshMs` (10000).
- View options: title "Kitchen queue", body class `page-kitchen`, styles `['kitchen.css']`, scripts `['kitchen.js']`.

### 6.2 `GET /staff/queue/data` — `StaffController@data`

**Feature implemented:** JSON feed for polling.

**Logic / details:**

- Returns JSON: `{orders, summary, count, html, server_time, server_label}`; `html` rendered via `View::render('staff._queue_cards', ['orders' => $orders])`; cache headers `no-store, no-cache, must-revalidate`.

### 6.3 `POST /staff/orders/{id}/status` — `StaffController@updateStatus`

**Feature implemented:** Status transition endpoint (JSON + flash fallback).

**Logic / details:**

- Route id int ≥1 else 404 JSON/HTML error.
- CSRF → 419 error response.
- Status input sanitized (max 32) → empty → 422.
- `Order::transition($orderId, $targetStatus)`; catch invalid → 422; catch Throwable → log + 500.
- If order null → 404.
- Success: message via `successMessage($order)`; if wants JSON → `{ok: true, message, order}` with no-store; else flash + redirect `/staff/queue`.

### 6.4 Kitchen Board View — `views/staff/kitchen_queue.php` and `views/staff/_queue_cards.php`

**Features implemented:**

- Board root: `[data-kitchen-queue]`, `data-queue-url`, `data-refresh-ms`.
- Topbar: brand, live indicator (`data-queue-live`, `data-queue-live-text`, `data-queue-updated`), active count (`data-queue-count="active"`), manual refresh button (`data-queue-refresh`), logout form.
- Heading: queue title, hint (auto-refresh interval).
- Alert area: `data-queue-alert` (hidden).
- Board: `data-queue-board`, `aria-live="polite"`, `aria-busy`.
- Filter empty: `data-queue-filter-empty` (hidden).
- Announcer: `data-queue-announcer` (sr-only, aria-live).
- Columns: Pending ("Just placed"), Preparing ("On the pass"), Ready for Pickup ("Waiting at the counter").
- Card: `data-order-card`, `data-order-id`, `data-status`, `data-status-url`, `data-pickup-at`; identity (order number, customer, role badge, placed time); status badge; pickup label (Overdue / Due now / Due in / Due in Xh Ym); items list; notes; actions from `Order::transitions($status)`.

### 6.5 Kitchen JS — `public/assets/js/kitchen.js`

**Features implemented:**

- Auto-refresh scheduling; skip refresh when card focused or document hidden; in-flight guard; abort controller (8 s timeout).
- Fetch with `Accept: application/json`, `credentials: same-origin`, `cache: no-store`.
- Status action: POST with `status`, `_token`, `X-CSRF-Token`, content type `application/x-www-form-urlencoded;charset=UTF-8`, `X-Requested-With`.
- Busy state per card; alerts; announcer; success → refresh(true).
- Filters (`data-queue-filter` buttons) and refresh button handling; visibilitychange → refresh(true).

---

## 7. Admin Features

### 7.1 Dashboard — `GET /admin` — `Admin\DashboardController@index`

**Feature implemented:** Daily operational dashboard.

**Logic / details:**

- `$today = date('Y-m-d')`.
- `stats = Order::dashboardStats($today)` → `{today_orders, today_revenue, active_orders}`.
- `recentOrders = Order::todayOrders($today)` → list.
- View: `views/admin/dashboard.php`; title "Dashboard", body class `page-admin`.

**View features:**
- KPI cards: Today's Orders; Today's Revenue (`money`); Active/Pending Orders.
- Admin tabs: Dashboard / Menu Items / Daily Inventory.
- Recent orders table: order id, customer, pickup, items, total, status.

### 7.2 Menu Management — `GET|POST /admin/menu`, `GET|POST /admin/menu/{id}`, toggles

**Feature implemented:** Full menu item administration.

**Controller:** `App\Controllers\Admin\ItemController`

**Actions:**

- `index` / `create` → render index with blank form (mode create).
- `edit` → find item, render index with mode edit.
- `store` → CSRF → validate → store image → create → flash → redirect.
- `update` → CSRF → find → validate → store image → resolve image action (new upload / remove / keep previous) → update → cleanup old image → redirect.
- `destroy` → find → delete → delete image → flash → redirect.
- `toggle` → find → toggle active → flash → redirect.

**Tiny details:**

- Form stats: total / active / archived / low / sold_out / not_stocked.
- Drawer form (details/summary): open state when editing or errors.
- Fields: name (max 150, min 2), category select (Uncategorised + categories), price (number, min 0, max 9999999.99, step 0.01), display_order (0–9999), description (max 2000), image file input (accept jpg/png/webp/gif, hint max size from config), is_active switch, remove_image checkbox, image preview when editing.
- Validation: name length; category must exist (or null); price regex `^\d{1,7}(\.\d{1,2})?$` and ≤ 9,999,999.99; description max 2000.
- Upload handler (`storeImage`):
  - no file → no path.
  - `UPLOAD_ERR_NO_FILE` → no path.
  - other error → friendly message.
  - size check: `config('app.uploads.max_size', 2MB)`; must be `is_uploaded_file`; max dims 8000×8000.
  - MIME via `finfo`; allowed from `config('app.uploads.allowed_mimes')` (image/jpeg→jpg, image/png→png, image/webp→webp, image/gif→gif).
  - destination: `public_path(config('app.uploads.menu_items_path', 'assets/uploads/menu_items'))` → `menu-YYYYMMDD-<bin2hex(8)>.ext`.
  - chmod 0644; returns path relative to public root.
- Delete image: refuses remote URLs and paths outside managed dir; realpath prefix check.

### 7.3 Categories — `POST /admin/categories...`

**Feature implemented:** Category management.

**Actions:** store / update / toggle / destroy.

**Logic / details:**

- Validation: name min 2 max 80; description max 255; display_order 0–9999; is_active bool.
- Store: duplicate-name check (`nameExists`, case-insensitive via LOWER) → create; slug via `uniqueSlug`.
- Update: find by route id; duplicate check excluding self; update; slug stable via `uniqueSlug($slugSource, $id)`.
- Toggle: hide/show.
- Destroy: delete; items survive via `ON DELETE SET NULL`.

### 7.4 Daily Inventory — `GET|POST /admin/inventory`

**Feature implemented:** Per-day stock management.

**Logic / details:**

- `index`: date from query via `Inventory::normaliseDate` (strict `!Y-m-d` parse, fallback today); render page.
- `update`:
  - CSRF → 419.
  - date; `stocks` and `thresholds` must be arrays.
  - Only active items accepted (`allForAdmin($date, true)`).
  - Blank stock input → skip; explicit 0 → sold out; validation 0–100000 stock, 0–1000 threshold.
  - `bulkSetStock($date, $totals, $thresholds)`; success flash; redirect with `?date=`.
- `renderPage`: items + summary + untracked count + errors + old.

**Inventory logic (`App\Models\Inventory`):**

- `normaliseDate`: strict `Y-m-d`; fallback today; rejects rolled dates.
- `setStock(itemId, date, total, threshold)`: caps at MAX_STOCK (100000); transaction; apply stock logic.
- `bulkSetStock(date, stockTotals, thresholds)`: skips invalid entries; writes per item.
- `deduct`: conditional decrement.
- `release`: return portions, capped at `stock_total`.
- `summary(date)`: tracked_items, total_stock, remaining_stock, sold_out, low_stock.

---

## 8. Framework / Cross-Cutting Features

### 8.1 Router — `App\Helpers\Router`

**Feature implemented:** Lightweight regex router.

**Logic / details:**

- Methods: get, post, put, patch, delete, match (array).
- Dispatch: method normalization (HEAD → GET); find route; 404 or 405 (with Allow incl. HEAD/OPTIONS); extract `{placeholder}` params via regex named groups; `setRouteParams`.
- Middleware pipeline built inside-out; handlers may return Response/string/array/object/Closure.
- `routes()` flattened & sorted.

### 8.2 Request — `App\Helpers\Request`

**Feature implemented:** Immutable request snapshot.

**Logic / details:**

- Method override: `POST _method` or `X-HTTP-Method-Override` → PUT/PATCH/DELETE.
- JSON body parsing via `php://input`.
- Path from `REQUEST_URI` parsed.
- Accessors: method, path, isMethod, input (body over query), query, all, has, file, header, isJson, isAjax, wantsJson, ip, userAgent, isSecure, setRouteParams, route, routeParams.

### 8.3 Response — `App\Helpers\Response`

**Feature implemented:** Response value object.

**Logic / details:**

- `html`, `json`, `redirect`, `noContent`; status, body, headers, withHeader; `send()` (HEAD / 204 / 304 suppress body).

### 8.4 View — `App\Helpers\View`

**Feature implemented:** Fragment + page + error rendering.

**Logic / details:**

- `render(view, data)` → HTML string; `page(view, data, options)` → layout header + view + footer; `error(status, message, detail)`.

### 8.5 Flash — `App\Helpers\Flash`

**Feature implemented:** Flash messages.

**Logic / details:**

- Types: success, error, warning, info (others → info).
- `drain()`, `success/error/warning/info`, `has()`.
- Old input: `setOld`, `old`, `clearOld`; excludes passwords and `_token`.

### 8.6 Sanitizer — `App\Helpers\Sanitizer`

**Feature implemented:** Input normalisation + CSRF.

**Logic / details:**

- `text(value, maxLength)` trim/strip control chars/mb_substr.
- `email`, `password` (no trim, cap 72), `int(min,max)`, `bool`, `role`, `filename`, `escape`.
- CSRF: `csrfToken`, `csrfField`, `rotateCsrf`, `verifyCsrf`, `verifyRequest` (form `_token` or `X-CSRF-Token`).

### 8.7 Env — `App\Helpers\Env`

**Feature implemented:** Minimal dotenv parser.

### 8.8 Database — `App\Helpers\Database`

**Feature implemented:** PDO singleton.

**Logic / details:**

- DSN: mysql (`mysql:host=;port=;dbname=;charset=`), sqlite (`sqlite:`).
- Options: ERRMODE_EXCEPTION, DEFAULT_FETCH_MODE assoc, REAL prepared (no emulation), STRINGIFY_FETCHES false.
- Transactions with rollback; `isConnected`; `disconnect`.

### 8.9 Logger — `App\Helpers\Logger`

**Feature implemented:** File logging.

**Logic / details:**

- Levels: debug(100), info(200), notice(250), warning(300), error(400), critical(500).
- Minimum level from config; writes to `storage/logs/app.log`; `{placeholder}` interpolation; structured context JSON.

### 8.10 HttpException — `App\Helpers\HttpException`

**Feature implemented:** HTTP error exceptions.

**Reasons:** 400 Bad Request, 401 Unauthorized, 403 Forbidden, 404 Not Found, 405 Method Not Allowed, 409 Conflict, 419 Page Expired, 422 Unprocessable Content, 429 Too Many Requests, 500 Server Error, 503 Service Unavailable.

---

## 9. Complete Route Table

### 9.1 Public

| Method | URI | Handler | Auth |
|---|---|---|---|
| GET | `/` | welcome closure | none |
| GET | `/health` | health closure | none |

### 9.2 Auth

| Method | URI | Handler | Middleware |
|---|---|---|---|
| GET | `/login` | `AuthController@showLogin` | — |
| POST | `/login` | `AuthController@login` | — (CSRF) |
| GET | `/register` | `AuthController@showRegister` | — |
| POST | `/register` | `AuthController@register` | — (CSRF) |
| GET | `/account` | `AuthController@account` | Auth + all roles |
| POST | `/logout` | `AuthController@logout` | Auth + CSRF |

### 9.3 Menu / Orders (customer: student + teacher)

| Method | URI | Handler | Middleware |
|---|---|---|---|
| GET | `/menu` | `MenuController@index` | Auth + student/teacher |
| GET | `/cart` | `OrderController@cart` | Auth + student/teacher |
| POST | `/orders` | `OrderController@store` | Auth + student/teacher (CSRF) |
| GET | `/orders` | `OrderController@index` | Auth + student/teacher |
| GET | `/orders/{id}` | `OrderController@show` | Auth + student/teacher |
| GET | `/orders/{id}/status` | `OrderController@status` | Auth + student/teacher |

### 9.4 Admin (admin)

| Method | URI | Handler | Middleware |
|---|---|---|---|
| GET | `/admin` | `DashboardController@index` | Auth + admin |
| GET | `/admin/menu` | `AdminItemController@index` | Auth + admin |
| GET | `/admin/menu/create` | `AdminItemController@create` | Auth + admin |
| POST | `/admin/menu` | `AdminItemController@store` | Auth + admin (CSRF) |
| GET | `/admin/menu/{id}/edit` | `AdminItemController@edit` | Auth + admin |
| POST | `/admin/menu/{id}` | `AdminItemController@update` | Auth + admin (CSRF) |
| POST | `/admin/menu/{id}/toggle` | `AdminItemController@toggle` | Auth + admin (CSRF) |
| POST | `/admin/menu/{id}/delete` | `AdminItemController@destroy` | Auth + admin (CSRF) |
| POST | `/admin/categories` | `CategoryController@store` | Auth + admin (CSRF) |
| POST | `/admin/categories/{id}` | `CategoryController@update` | Auth + admin (CSRF) |
| POST | `/admin/categories/{id}/toggle` | `CategoryController@toggle` | Auth + admin (CSRF) |
| POST | `/admin/categories/{id}/delete` | `CategoryController@destroy` | Auth + admin (CSRF) |
| GET | `/admin/inventory` | `InventoryController@index` | Auth + admin |
| POST | `/admin/inventory` | `InventoryController@update` | Auth + admin (CSRF) |

### 9.5 Staff / Kitchen (staff + admin)

| Method | URI | Handler | Middleware |
|---|---|---|---|
| GET | `/staff` | → redirect `/staff/queue` | Auth + staff/admin |
| GET | `/staff/queue` | `StaffController@index` | Auth + staff/admin |
| GET | `/staff/queue/data` | `StaffController@data` | Auth + staff/admin |
| POST | `/staff/orders/{id}/status` | `StaffController@updateStatus` | Auth + staff/admin (CSRF) |

### 9.6 Totals

- Registered routes: **31**.

---

## 10. Data Model

### 10.1 `users`

Columns: `id`, `full_name`, `email`, `password_hash`, `role` (ENUM student/teacher/staff/admin), `is_active`, `last_login_at`, `created_at`, `updated_at`.

Constraints: PK; UNIQUE email; KEY role; KEY is_active.

### 10.2 `categories`

Columns: `id`, `name`, `slug`, `description`, `display_order`, `is_active`, timestamps.

Constraints: PK; UNIQUE slug.

### 10.3 `menu_items`

Columns: `id`, `category_id` (FK → SET NULL), `name`, `slug`, `description`, `price` DECIMAL(10,2), `image_path`, `is_active`, `display_order`, timestamps.

Constraints: PK; UNIQUE slug; KEY category; KEY (is_active, display_order).

### 10.4 `daily_inventory`

Columns: `id`, `menu_item_id` (FK → CASCADE), `inventory_date`, `stock_total`, `stock_remaining`, `low_stock_threshold`, timestamps.

Constraints: PK; UNIQUE (menu_item_id, inventory_date).

### 10.5 `orders`

Columns: `id`, `order_number`, `user_id` (FK → RESTRICT), `pickup_time`, `status` (ENUM pending/preparing/ready_for_pickup/completed/cancelled), `item_count`, `subtotal`, `total_amount`, `notes`, `placed_at`, `updated_at`.

Constraints: PK; UNIQUE order_number; KEY user; KEY (status, placed_at); KEY pickup_time.

### 10.6 `order_items`

Columns: `id`, `order_id` (FK → CASCADE), `menu_item_id` (FK → SET NULL), `item_name` (snapshot), `quantity`, `price_at_purchase` (snapshot), `line_total`.

---

## 11. Business Rules & Logic

### 11.1 Auth Rules

- Roles: student, teacher, staff, admin.
- Public registration roles: student, teacher only.
- Login lockout: 5 attempts / 300 s.
- Session lifetime: 120 min (configurable).
- Session fixation protection: regenerate ID on login/logout.
- Password policy: min 8, max 72 bytes, ≥1 letter + ≥1 number; bcrypt via `password_hash`/`password_verify`; rehash via `password_needs_rehash`.
- Anti-enumeration: dummy hash for unknown email; generic failure message.

### 11.2 Ordering Rules

- Max items per order: 20 (configurable).
- Pickup slots: 8, interval min 5 min (default 15).
- Stock: per menu item per calendar day; deduction inside transaction; cancellation releases stock (capped).
- Order status transitions (forward only; cancel allowed while pending/preparing):
  - pending → preparing | cancelled
  - preparing → ready_for_pickup | cancelled
  - ready_for_pickup → completed
  - completed → (final)
  - cancelled → (final)

### 11.3 Money Rules

- Currency symbol from `app.canteen.currency_symbol` (default ₱).
- Prices DECIMAL(10,2), rounded to 2 decimals; formatted via `money()`.

---

## 12. Frontend Feature Summary

### 12.1 Landing / Layout

- Header with brand, nav, auth-aware links, logout form, flash stack, skip-link.
- Footer with copyright + PHP version.
- Per-page styles/scripts via `View::page` options.

### 12.2 Auth Pages

- Login: field errors, old input, demo accounts box (non-production), lockout display, CSRF, validation statuses.
- Register: full name/email/role/password/confirmation, old input, role map.
- Account: facts, next steps, security list, logout.

### 12.3 Menu

- Search, category chips, grouping, stats, add-to-cart.

### 12.4 Cart

- localStorage engine, add/increase/decrease/remove, stock caps, max items, totals, notices, submit guard, double-submit prevention, cross-tab sync, header badge.

### 12.5 Order Status

- Timeline, badge, live polling, cancel alert, confirmation/clear cart.

### 12.6 Kitchen

- Board columns/cards, actions, polling, live/offline, alerts, announcer, busy, refresh, filters.

### 12.7 Admin

- Tabs, KPI grid, tables, drawer form, upload, categories, inventory.

### 12.8 Assets

- CSS: `public/assets/css/main.css`, `public/assets/css/kitchen.css`.
- JS: `public/assets/js/cart.js`, `public/assets/js/kitchen.js`, `public/assets/js/order_polling.js`.
- Favicon: `public/assets/favicon.svg`.
- Uploads: `public/assets/uploads/.htaccess` (no execution).

---

## 13. Notable Gaps / Observations

1. `App\Models\Wallet` exists but is empty (0 bytes) — wallet/payment feature not implemented.
2. No payment flow; `total_amount` set equal to `subtotal`.
3. Kitchen filter buttons referenced in JS (`[data-queue-filter]`, `[data-filter-count]`) but not rendered in current view markup.
4. DB name mismatch: `.env` uses `skipline_db`; schema creates `canteen_db`.
5. Low-stock stat observation in `MenuController`.

---

## 14. Complete Feature List (Condensed)

1. Landing page + diagnostics
2. Health check
3. Login (lockout)
4. Registration (student/teacher)
5. Logout
6. Account
7. Menu browse (search/filter/stats)
8. Cart + localStorage
9. Checkout + stock reservation
10. Order status/receipt
11. Order history
12. Status polling
13. Kitchen board + actions
14. State machine
15. Admin dashboard
16. Admin menu CRUD + upload
17. Categories
18. Inventory
19. Security framework
20. Asset/error handling

---

## 15. Flows & Logic Summaries

### 15.1 Authentication Flow

```
GET /login
  → Auth::check()? → redirect home
  → lockout check (429) / validation (422) / attempt
    → failure: recordFailure() → 401
    → success: clearFailures() → session_regenerate_id → set keys → rotate CSRF → update last_login_at
      → flash → redirect intended/home
POST /logout → CSRF → Auth::logout() → flash → redirect /login
```

### 15.2 Ordering Flow

```
Student/teacher:
GET /menu → add to cart (client localStorage, stock/max guards)
GET /cart → reconcile vs catalogue → adjust
POST /orders → CSRF → validate → Order::create (transaction, lock, deduct, insert)
  → success: redirect GET /orders/{id}?new=1 (clears cart via JS)
  → failure: flash + redirect /cart

Kitchen:
GET /staff/queue → board; GET /staff/queue/data → poll; POST /staff/orders/{id}/status
  → Order::transition (optimistic lock, FOR UPDATE) → cancel releases stock
```

### 15.3 Admin Flow

```
GET /admin → KPIs + recent orders
GET|POST /admin/menu → CRUD + image upload + archive/restore/delete
POST /admin/categories → CRUD + hide/show
GET|POST /admin/inventory → date + bulk stock save
```

---

## 16. Change Report — 24 November 2026

This section records the 29 requested changes and how they were implemented.
The original sections above remain the historical inventory of the codebase;
where a feature below replaces an older one, this section wins.

### 16.1 Summary of changes

| # | Request | Implementation |
|---|---------|----------------|
| 1 | Remove "I am a student/teacher" in registration | Removed the role selector from `views/auth/register.php`; `AuthController::register()` now always creates a `student` (customer) account. Teacher accounts can still be provisioned by the school. |
| 2 | Password visibility control | Added an eye / ✕ toggle to the password and confirm-password fields in registration and login (`data-password-toggle`), driven by `public/assets/js/ui.js` and `.password-field` styles. |
| 3 | Category slider → arrows / drag | The category chips are now inside `[data-category-scroll]` with left/right arrow buttons and pointer-drag scrolling in `ui.js`. |
| 4 | Retain header on admin → kitchen queue | The shared `site-header` is no longer hidden on `.page-kitchen`; the admin nav includes a "Kitchen queue" link, so the header stays visible across the switch. |
| 5 | Remove duplicated section/page navigation | Removed the customer sidebar and the per-page `admin-tabs`; one shared header nav now serves customers, staff and admins. |
| 6 | "Sold out today" → recorded shift times | New `service_shifts` table and `ServiceShift` model. The admin dashboard has Start/End datetime inputs; saved times feed the dashboard record and graph. |
| 7 | Graph in admin | Added a 7-day orders/revenue bar chart (`Order::salesTrend()`, `.sales-chart`) to the admin dashboard. |
| 8 | Edit opens a dropdown | Admin item Edit now opens an inline dropdown panel below the catalogue row instead of the drawer above the table (`data-edit-toggle` / `data-edit-panel`). |
| 9 | Merge inventory into menu items; remove daily inventory | Stock fields moved onto `menu_items`; `MenuItem` owns deduct/release/bulk-stock logic; `Inventory` model, `InventoryController`, `views/admin/inventory_manage.php`, and their routes were removed. Data was copied across by the migration, then `daily_inventory` was dropped. |
| 10 | Move "Sold out today" into menu items | The count is on the Menu items stats row, stock is editable in that table, and the customer menu shows a "Sold out today" badge beside the item count. |
| 11 | Remove kitchen phases | Removed the New/Preparing/Ready columns and filter buttons; the board renders only order cards. |
| 12 | Brief pop-up notification banner | Flash messages are now fixed-position auto-dismissing toasts with a close button, including add/delete/archive item actions. |
| 13 | Separate data per account | Each user gets their own localStorage cart key (`Order::cartStorageKey($userId)`); orders were already scoped by `user_id`, so invoices cannot mix between accounts. |
| 14 | Pickup time at actual handover | Removed the pickup-slot selector from the cart. `pickup_time` is NULL at checkout and stamped when staff complete an order; it appears on the printable staff invoice. |
| 15 | View receipt UI tidy-up | Removed the duplicate status badge and live indicator, reorganised the facts panel, and made the back action primary. |
| 16 | Remove "add more items" in cart | Removed the button from the cart header. |
| 17 | Remove tracker icon; stay in History | Removed "Active order" / "Tracking" links; receipts use `page-orders`, keeping the History tab highlighted. |
| 18 | Back button in receipt | Added a "← Back to order history" button at the top of the receipt. |
| 19 | Remove "Open cart" in history | Removed from the order-history header actions. |
| 20 | Remove pickup time in receipt details | Replaced with payment method and an "Collected" value shown only after handover. |
| 21 | Search bar as icon | The menu search collapses to a magnifier button that expands the form on click. |
| 22 | SkipLyne icon in banner | The menu promo SVG was replaced with a dashed placeholder slot (`data-promo-logo`) commented for the real icon. |
| 23 | Mode of payment in cart | Cash / Cashless radio group at checkout, stored in `orders.payment_method`; cashless reveals the uploaded QR. |
| 24 | Remove staff live/active indicators | Removed `.kitchen-live`, the active-order counter and their JS updates. Polling continues silently. |
| 25 | Remove refresh button | Removed the manual Refresh control from the kitchen queue. |
| 26 | Remove "student" in recent orders | The admin recent-orders table no longer renders role labels. |
| 27 | Remove "admin · today" | Removed that eyebrow from the admin dashboard. |
| 28 | Remove active/pending tracker | Removed the Active/Pending Orders KPI card from the dashboard. |
| 29 | Admin QR upload | New `app_settings` table + `Setting` model; admin dashboard can upload/remove a QR image, shown at cashless checkout and on invoices. This report is the requested `.md` submission. |

### 16.2 Database migration

Run once (already applied to the local development database during this work):

```bash
mysql -u root -p skipline_db < database/migration_20261124.sql
```

The migration:

- adds `stock_total`, `stock_remaining`, `low_stock_threshold` to `menu_items`,
  copying the newest `daily_inventory` row for each item, then drops
  `daily_inventory`;
- creates `service_shifts` (shift start/end per date) and `app_settings` (QR path);
- makes `orders.pickup_time` nullable and adds
  `payment_method ENUM('cash','cashless') DEFAULT 'cash'`.

`database/schema.sql` was updated to describe the final state, so fresh installs
do not need the migration.

### 16.3 New / removed files

- Added: `database/migration_20261124.sql`, `src/Models/ServiceShift.php`,
  `src/Models/Setting.php`, `views/staff/invoice.php`,
  `public/assets/css/updates.css`, `public/assets/css/invoice.css`,
  `public/assets/js/ui.js`.
- Removed: `src/Models/Inventory.php`,
  `src/Controllers/Admin/InventoryController.php`,
  `views/admin/inventory_manage.php`.
- Updated: front controller routes, auth/menu/order/staff/admin controllers,
  `Order`/`MenuItem` models, all role layouts/views, schema and this report.

### 16.4 Assumptions made

- "Students/teachers are customers": self-registration no longer asks for a
  role and defaults to `student`; existing teacher accounts remain unchanged.
- "Edit dropdown": implemented as an inline panel under the selected catalogue
  row (not a modal or AJAX loader).
- "Sold out today → shift": interpreted as replacing the flag with recorded
  service start/end times; the sold-out count remains as a stock indicator.
- "Staff prints the invoice": added a printable invoice route reachable from
  completed order cards; completing an order is the handover event that stamps
  the actual pickup time.
- QR images are stored under `public/assets/uploads/qr/` and served as static
  files; the existing uploads `.htaccess` blocks script execution.

### 16.5 Verification performed

- `php -l` passed on every PHP file in `src/`, `views/`, `public/` and `config/`.
- Browser smoke tests (headless Chromium) for all roles:
  - admin: dashboard graph, shift save, QR upload/remove, stock save, edit
    dropdown, no "admin · today", no role label, one header nav;
  - customer: registration without role field, password toggle, icon search,
    category arrows, per-user cart, cashless QR reveal, order placement with no
    pickup slot, history/receipt navigation with History tab active;
  - staff/admin: kitchen queue with cards only (no phase columns, live badge,
    active count or refresh button), header retained, status transitions,
    completion timestamp and printable invoice.
- No console errors or 5xx responses were observed in those runs.
- One test order (`SL-261124-8F835C`) was placed and completed while verifying
  checkout, handover and invoice behaviour.

## 17. Change Report — 24 November 2026 (second pass)

This section records the six additional requested changes. As with §16, the
earlier sections remain the historical inventory; where they conflict with this
section, **this section wins**.

### 17.1 Summary of changes

| # | Request | Implementation |
|---|---------|----------------|
| 1 | Kitchen queue for admin & staff: remove an item once it is finally served; staff can view the full order or not | Completed tickets no longer appear in `Order::queue()` — only pending, preparing and ready orders are returned. Each ticket now has a collapsed `View full order` disclosure for its item lines and notes, plus a board-wide **Show / Hide full orders** toggle. Open details survive polling refreshes. Completed orders remain in customer history; admins get an **Invoice** link beside them on the dashboard. |
| 2 | Staff must start a shift before processing orders | `service_shifts` is now clock-in/out storage. The kitchen board opens behind a **Start your shift** dialog until a shift is open for today; there is also a compact shift banner with Start/End controls. `POST /staff/shift/start` and `/staff/shift/end` back the buttons, and every status transition is rejected with HTTP 409 until a shift is active. Applies to staff and admins working the queue. |
| 3 | Admin "create category" becomes a plus button | The category form starts hidden. A `+` button in the Categories panel head reveals it; validation failures reopen it via `?create_category=1#categories`. |
| 4 | Admin "add item" also becomes a plus button | The old always-open create drawer is replaced by a `+` button in the Catalogue panel head that reveals the item form. It stays open when a create form submission fails validation. |
| 5 | Separate stock and stock low-at | The catalogue table now has two columns — **Stock** and **Low stock at** — instead of one combined "Stock / Low at" column. The add/edit form also puts price on its own row and stock/low-at in a separate row. The existing `stocks[id]` / `thresholds[id]` payload and `bulkSetStock()` logic are unchanged. |
| 6 | Notification section: see all updates, wipe them once viewed | New `notifications` table, `Notification` model, `GET /notifications` page and a header bell with an unread count. New pre-orders notify staff and admins; order status changes notify the customer. Opening the inbox lists every waiting update and then deletes them, so a subsequent visit shows an empty state and a zero badge. |

### 17.2 Kitchen queue details

- `Order::queue()` — `WHERE o.status IN ('pending','preparing','ready')`; the
  previous `OR (status = 'completed' AND placed_at = today)` clause is gone, so
  a served ticket disappears on the next refresh (and immediately after the
  action succeeds).
- `views/staff/_queue_cards.php` — item lines and the optional note live inside
  `<details data-order-details>` with a summary showing the item count.
- `views/staff/kitchen_queue.php` — `Show full orders` / `Hide full orders`
  toggle, shift banner, and the modal clock-in gate.
- `public/assets/js/kitchen.js` — keeps expanded ticket ids in a `Set` so a
  polling refresh cannot collapse them; re-disables ticket actions whenever a
  queue payload reports `shift_active: false`.

**Assumption:** "view the full order" was interpreted as revealing the item
breakdown (quantity × name) and customer note, not restoring the old phase
columns. Both an individual card toggle and a board-wide toggle are provided.

### 17.3 Staff shift gating

- `ServiceShift` gained `isActive()`, `start()` and `end()`. Starting when a
  shift is already open is a no-op; ending requires a recorded start.
- `StaffController` loads today's shift for the board and the JSON feed, and
  `updateStatus()` checks `ServiceShift::isActive()` **after** CSRF validation
  but before calling `Order::transition()`. Forged POSTs get a 409 JSON/HTML
  error with the message "Start your shift before processing kitchen orders."
- Clock-in reuses `service_shifts.started_at` (`ended_at = NULL`); clock-out
  stamps `ended_at`. The admin dashboard's manual shift-time form still writes
  the same row, so the two views stay consistent.
- **Assumption:** admins are gated too, because they can process tickets from
  the same board. The gate and banner use the same record for every role.

### 17.4 Notifications

- `notifications` columns: `id`, `user_id` (FK → users, `ON DELETE CASCADE`),
  `type` (`order` / `staff` / `update`), `title`, `message`, `created_at`;
  index `(user_id, created_at)`.
- `Notification::push()` and `pushToRoles()` are best-effort: database failures
  are logged and never undo the checkout or status change that caused them.
- The header bell is rendered for every signed-in role and hides itself when
  the count is zero. The inbox page is the "viewed" event: load → display →
  `clearForUser()`.
- Updates currently generated:
  - new pre-order → every active staff/admin account;
  - status change → the customer who placed that order.
- Flash toasts (`Flash::success` etc.) are unchanged: they are short-lived
  confirmations, while the inbox is the persistent (until viewed) feed.

### 17.5 Database migration

Run once on an existing installation:

```bash
mysql -u root -p skipline_db < database/migration_20261124_notifications.sql
```

`database/schema.sql` now includes the `notifications` table, so fresh
installs need no migration. The earlier `migration_20261124.sql` is still
required when upgrading from the pre-stock schema.

### 17.6 New / changed files

- Added: `database/migration_20261124_notifications.sql`,
  `src/Models/Notification.php`, `src/Controllers/NotificationController.php`,
  `views/auth/notifications.php`.
- Updated: `public/index.php` (routes), `src/Controllers/StaffController.php`,
  `src/Controllers/OrderController.php`, `src/Controllers/Admin/ItemController.php`,
  `src/Controllers/Admin/CategoryController.php`, `src/Models/Order.php`,
  `src/Models/ServiceShift.php`, `database/schema.sql`,
  `views/staff/kitchen_queue.php`, `views/staff/_queue_cards.php`,
  `views/admin/menu_manage.php`, `views/admin/dashboard.php`,
  `views/layouts/header.php`, `public/assets/js/kitchen.js`,
  `public/assets/js/ui.js`, `public/assets/css/updates.css`, and this report.

### 17.7 Added routes

| Method | URI | Handler | Middleware |
|---|---|---|---|
| GET | `/notifications` | `NotificationController@index` | Auth (any role) |
| POST | `/staff/shift/start` | `StaffController@startShift` | Auth + staff/admin (CSRF) |
| POST | `/staff/shift/end` | `StaffController@endShift` | Auth + staff/admin (CSRF) |

Registered route total: **34** (was 31).

### 17.8 Verification performed

- `php -l` passed for every PHP file in `src/`, `views/`, `public/` and `config/`.
- Migration applied to the local `skipline_db`; the `notifications` table is present.
- Headless browser runs:
  - staff: gate shown before clock-in, ticket actions disabled, gate removed
    and shift banner shown after starting; expand/collapse of one ticket and
    all tickets; Start Preparing → Mark Ready → Complete Pickup removed the
    ticket from the board; a forged status POST without an active shift
    returned 409;
  - admin: both create forms hidden initially, `+` buttons reveal them,
    duplicate-name errors reopen the category form, headers read **STOCK** and
    **LOW STOCK AT**, invoice link appears on completed dashboard rows;
  - student: bell badge showed the queued update, the inbox listed it, and on
    reload the badge was gone with the empty-state message displayed.
- No page-level console errors or 5xx responses in those runs (the only 409
  was the intentional shift-gate check).

---

## 18. Change Report — 24 November 2026 (third pass)

This section records the requested change: important actions that mutate real
state now prompt through a simple pop-up window before they run.

### 18.1 Summary of changes

| # | Request | Implementation |
|---|---------|----------------|
| 1 | Simple pop-up confirmation for important actions | Every important mutating action now prompts via a simple pop-up before it executes. |

### 18.2 Actions now prompting for confirmation

- Kitchen ticket actions all carry a `data-confirm` message and are gated by
  the existing `window.confirm` flow in `public/assets/js/kitchen.js`:
  - Start Preparing (`pending → preparing`): "Start preparing this order? The kitchen will begin cooking it now."
  - Mark Ready (`preparing → ready_for_pickup`): "Mark this order ready for pickup? Customers will be told to collect it."
  - Complete Pickup (`ready_for_pickup → completed`): "Complete this pickup? This records the handover and closes the order."
  - Cancel (`pending`/`preparing → cancelled`): already prompted ("Cancel this order and return its stock? This cannot be undone.").
- Staff end-of-shift: the shift-end form in `views/staff/kitchen_queue.php` now
  uses `onsubmit="return confirm('End your shift? Kitchen order processing will stop until you start again.');"`,
  so clocking out asks before it stops the queue.
- Admin remove QR: the `POST /admin/qr/remove` form in `views/admin/dashboard.php`
  now uses an inline `onsubmit="return confirm('Remove the cashless payment QR? Customers will no longer see it at checkout.');"` prompt.
- Customer checkout: the cart form in `views/student/cart.php` now uses an inline
  `onsubmit="return confirm('Place this pre-order? Your items will be reserved and the kitchen will be notified.');"` prompt before
  `POST /orders` places the order.

### 18.3 Intentionally unguarded

- Admin content-entry forms (create/edit menu item, save stock, save shift
  times, upload QR): validated server-side; not destructive actions.
- Admin archive/restore and category hide/show: reversible visibility toggles.
- Staff shift start: positive unlock action; the shift gate already prompts.

### 18.4 Verification performed

- `php -l` passed on every changed PHP file in `views/` (`_queue_cards.php`,
  `kitchen_queue.php`, `dashboard.php`, `cart.php`).

*End of Complete Feature Report.*
