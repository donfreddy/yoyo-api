# RideX Backend

Laravel 12 REST API for the **RideX Rider** and **RideX Driver** Flutter apps, plus the Blade admin panel.

```
RideX/
├── ridex_backend/   ← this project (API + admin panel)
├── ridex_rider/     ← Flutter rider app (shared app code in packages/ridex_core)
└── ridex_driver/    ← Flutter driver app (an identical copy of packages/ridex_core)
```

**Documentation:** [`docs/index.html`](docs/index.html) is the complete guide (backend, deployment, both apps and the API reference) as one page with its screenshots in `docs/assets/`, so it can be opened offline or uploaded to any static host. It's built from this README, `DEPLOYMENT.md`, the app READMEs and the pages in `docs/src/` (the version number comes from `CHANGELOG.md`), so rebuild it after editing any of them:

```bash
php artisan ridex:docs
```

The CodeCanyon package carries the same page in its top-level `Documentation/` folder, with the screenshots (`assets/`) and the Postman collection (`api/`). The command refreshes that folder whenever it sits next to this project. Keep screenshots in `docs/assets/screenshots/` and show them with `![What it shows](docs/assets/screenshots/<file>.png)`, which works both in this README and in the page.

## Requirements

- PHP 8.4.1+ (extensions: ctype, curl, dom, fileinfo, json, mbstring, openssl, pdo_mysql, tokenizer, xml, xmlreader, zip)
- Composer 2
- Node.js 20.19+ or 22.12+ with npm, to build the admin panel's CSS and JS
- MySQL 8+ or MariaDB 10.4+ (XAMPP works for the database; its bundled PHP 8.2 is too old to run RideX)

## Installation

For a live server (Apache/Nginx, shared hosting, Supervisor, Google Maps, Firebase, Twilio and payment gateway keys, troubleshooting), follow [DEPLOYMENT.md](DEPLOYMENT.md).

**Web installer:** the package comes without the two folders Composer and npm create, `vendor/` and `public/build/`. First run `composer install --no-dev --optimize-autoloader` and `npm ci && npm run build` in this folder (on your computer if the host has no terminal), then upload the files, including those two folders. Don't create `.env`; open `{APP_URL}/install`. Until both folders are in place, every page shows the two commands instead. It checks the server, asks for the database and the super admin, then migrates, seeds and writes `.env`. It switches itself off afterwards: the app counts as installed once `.env` has an `APP_KEY`.

Locally, with a terminal:

```bash
composer install
npm ci && npm run build
cp .env.example .env
php artisan key:generate
# create an empty database named "ridex" (utf8mb4), then set DB_* in .env
php artisan migrate --seed
php artisan storage:link
php artisan serve
```

Background processes (both are required for dispatch):

```bash
php artisan queue:work --queue=dispatch,notifications,default   # offer timeouts, search retries, push notifications, card charges
php artisan schedule:work                                       # local; in production add the cron below
```

Production cron: `* * * * * cd /path/to/ridex_backend && php artisan schedule:run >> /dev/null 2>&1`.
- Every minute it runs `ridex:dispatch-tick`, which releases scheduled rides that are due and expires overdue offers if a timeout job was lost.
- Once a day (`documents.reminder_time`) it runs `ridex:remind-expiring-documents`: drivers are told once before a document expires and once after.
- Every minute it runs `ridex:send-push-campaigns`, which queues the push campaigns whose scheduled time has come.

### Local testing and demo mode

`.env.example` ships production-safe defaults: `APP_ENV=production`, `APP_DEBUG=false`, `RIDEX_DEMO_MODE=false` and `OTP_PROVIDER=twilio`. To try every flow on your machine without SMS or payment keys, change these in `.env` **before** `php artisan migrate --seed`:

```dotenv
APP_ENV=local
APP_DEBUG=true
RIDEX_DEMO_MODE=true   # demo accounts, demo OTP and the Demo payment gateway
OTP_PROVIDER=log       # codes go to storage/logs/laravel.log and come back as debug_code
```

### Going live checklist

- `APP_ENV=production`, `APP_DEBUG=false`, and `APP_URL` set to your `https://` domain.
- `SESSION_SECURE_COOKIE=true` once the site runs on https, and `TRUSTED_PROXIES` if it sits behind a load balancer or CDN such as Cloudflare (see DEPLOYMENT.md).
- `RIDEX_DEMO_MODE=false`. Otherwise the demo numbers log in with the demo OTP and the Demo payment gateway adds wallet money for free.
- `OTP_PROVIDER=twilio` with `TWILIO_SID`, `TWILIO_AUTH_TOKEN` and `TWILIO_FROM` set. Without them, sending a code fails with `sms_not_configured`. Alternatively, send codes with Firebase Phone Auth (see DEPLOYMENT.md).
- `MAIL_*` set to your mail service, or users' emails are only written to the log.
- Firebase rules deployed: press **Deploy rules** in Admin → Firebase Configuration, and check that **Realtime Database → Rules** doesn't show `".read": true` or `".write": true` ([Firebase](DEPLOYMENT.md#firebase-push-notifications-and-live-tracking)).
- Firebase App Check registered for both apps, and enforced for Realtime Database and Authentication once the store builds show up as verified ([Firebase App Check](DEPLOYMENT.md#firebase-app-check-optional)).
- Set `ADMIN_EMAIL` / `ADMIN_PASSWORD` before seeding, or change the password in Admin → Profile right after the first login.
- Run `php artisan optimize` after every `.env` change, and keep the queue worker and cron running.

## Admin panel

URL: `{APP_URL}/admin`. It is built with Blade, Tailwind CSS v4 and Alpine.js.

![The admin panel's sign-in page, with the demo accounts shown in demo mode](docs/assets/screenshots/installation/05-admin-login.png)

![The dashboard after the first sign-in, with the menu on the left](docs/assets/screenshots/configuration/01-dashboard.png)

- **Assets:** `npm ci && npm run build` compiles the admin panel's CSS and JS into `public/build` (Vite). Run `npm run build` again after changing the styles or scripts.
- **White-label:** the brand color comes from the `branding.primary_color` setting. It is applied as a CSS variable, and every `brand-*` shade is derived from it with `color-mix()`, so rebranding needs no rebuild.
- **Dark mode:** follows the system setting and can be toggled from the top bar. The choice is saved in the browser.
- **Roles and permissions:** every route is guarded by a permission slug (`->can('drivers.approve')`). The sidebar (`app/Support/AdminMenu.php`) only shows modules whose route exists and that the admin is allowed to open.
- **Admins & Roles:** add admin accounts, and build roles from a permission grid (each module's view, create, edit and other actions).
  - Admins only hand out access they hold themselves: roles within their own permissions, and accounts that use such roles. No one can change their own role, status or account, so the signed-in Super Admin always remains. The Super Admin role holds every permission and can't be edited.
  - The built-in Operations, Finance and Support roles can be edited but not deleted. Re-running `AdminRolePermissionSeeder` keeps those edits and only grants permissions it adds. A role without the dashboard opens its first allowed page after sign-in.
- **Super Admin → Firebase Configuration:** upload the Firebase service-account key (Firebase console → Project settings → Service accounts → Generate new private key). Only Super Admins can open it; it cannot be granted to other roles.
  - The file must be a `service_account` key with a valid project ID, service-account email and RSA private key. Anything else is rejected with the reason.
  - It is stored encrypted with `APP_KEY` in `storage/app/private/firebase/`, never in the database or cache, and the private key is never shown again. After changing `APP_KEY`, upload it again.
  - An uploaded key takes precedence over the `FIREBASE_CREDENTIALS` file. Uploading never changes other settings. The page warns when the key's project differs from `FIREBASE_PROJECT_ID` or no Realtime Database URL is set.
  - **Connected apps** shows, for each app, how many signed-in phones registered for push. **Deploy rules** uploads `firebase/database.rules.json` to the Realtime Database with the same key, so no Firebase CLI is needed.
- **KYC review:**
  - **Drivers → Review** shows the approval checklist, every document with a preview, and approve/reject actions. A rejection reason is required and is shown to the driver.
  - **KYC Documents** is a first-come-first-served queue, with tabs for expiring, expired and rejected documents.
  - A driver can only be approved once every required document and the default vehicle are approved. The panel lists exactly what is still missing.
  - Every decision is written to the activity log and sent to the driver's in-app inbox.
- **Driver performance:** each driver's page has a Performance card for today, this week or this month, in the driver's local time: trips, earnings (fares and commission), tips and bonuses, cash collected, online time and the acceptance rate. These are the figures the driver app shows. The acceptance rate counts the offers a driver accepted, declined or let expire. Withdrawn offers don't count against the driver: another driver accepted first (broadcast mode), or the rider cancelled or the search ended. The page lists all four. The drivers list and the driver app show the lifetime rate on the same terms.
- **Account status:** suspending or banning a user needs a reason. It revokes their app tokens immediately and takes drivers offline.
- **Super Admin → Payment Configuration:** everything the apps offer at checkout is decided here, so no payment method is hard-coded in the apps.
  - Switch the rider payment methods on or off: cash, wallet, card (needs Stripe) and pay online (needs any gateway).
  - Connect Stripe, Razorpay, PayPal, Flutterwave and bKash (Bangladesh, BDT only). Each card is built from the gateway's own field list, so adding a gateway class adds its settings form.
  - Keys are encrypted with `APP_KEY` and never shown again (only the last 4 characters). Leave a key blank to keep it; tick "Remove" to delete it.
  - Wallet limits (minimum top-up, maximum balance, minimum withdrawal, driver dues limit), tips and the maximum tip.
  - Each gateway shows its webhook URL. Webhooks are optional: the app also confirms a payment when the rider returns from the hosted page.
  - With `RIDEX_DEMO_MODE=true` a **Demo payment** gateway appears, so every flow can be tried without keys. Turn demo mode off before going live.
- **Finance:**
  - **Wallet transactions:** the full ledger with filters, and manual credit/debit adjustments (with a reason, audit-logged).
  - **Withdrawals:** approve, mark as paid with the transfer reference, or reject with a reason. A rejection returns the held amount to the driver's wallet.
  - **Payments:** every gateway payment, with full or partial refunds. A refunded top-up is first taken back out of the wallet.
- **Incentives:** daily, weekly or monthly targets (trips, earnings or online hours), optionally limited to a vehicle type or zone.
- **Zones:** draw each service zone on a map (click to add a point, drag to move it, click a point to remove it), with a priority and an airport fee. Cities (map centre, time zone) and countries (dialling code, currency) are managed next to them. Anything still in use, such as a zone with fare plans or a city with drivers, can't be deleted.
- **Promo Codes:** a percentage (with an optional cap) or fixed discount, minimum fare, total and per-rider limits, first ride only, vehicle type and zone targeting, and start/end dates. Each code lists its redemptions. A deleted code stays reserved, so it can't be reused.
- **Content (CMS):** pages such as About, Terms and Privacy (rich-text editor), FAQs, home-screen banners (image, tap action, zone, schedule), chat quick messages and cancellation reasons, each for the rider app, the driver app or both. The apps list the pages under Settings → About & legal and the FAQs in Help & support. Each page is also public at `https://your-domain/pages/{slug}` (**View** in the pages list; `?lang=ar` for a translation): use `/pages/privacy-policy` as the privacy policy link in the App Store and Google Play listings.
  - Pages, FAQs, quick messages and cancellation reasons can be translated into each active language; the apps receive the version for their `X-Locale` header. A banner's text is part of its image.
  - **Banners** show on both apps' home screens as swipeable 3:1 images (1200 × 400 pixels works well). A tap opens a link, applies a promo code to the rider's next booking (rider banners only), or opens an app screen picked from a list (`Banner::SCREENS`; each app maps the keys to its own screens). A banner with a zone shows only where the rider's pickup or the driver's GPS position is in that zone.
  - Page HTML is cleaned when saved (`app/Support/SafeHtml.php`): only basic formatting and http, https, mailto and tel links are kept.
- **Settings:** General (platform and app names, logo, favicon, colours, support contact), Localization & currency, Rides & pricing (ride types, passengers & luggage, ride PIN, stops, bags per ride, scheduling window and rides booked for later per rider, waiting-time rounding and no-shows, service-zone requirement, surge limits), Safety & support, and App versions. Changes apply at once and reach the apps through `GET /config`. Each save is audit-logged with the old and new values (never keys or files).
  - The fields come from `app/Support/SettingsCatalog.php` (label, type, validation), so adding a setting there, plus its row in `SettingSeeder`, adds it to the page. Long lists, such as the currency and the default phone country, use `'input' => 'searchable-select'`: a dropdown with a search box (`<x-admin.searchable-select>`, also used for time zones and a city's country). The currency symbol's options follow the chosen currency (`'options_from'` and `'option_sets'`), and `'creatable' => true` also accepts a typed value.
  - **App versions (force update):** each app's minimum version and its Google Play and App Store links. An older app stops at launch with an **Update now** button, so keep `1.0.0` until a release really needs everyone on it.
- **Languages** (Super Admin): the languages the apps offer, with the native name, text direction (right-to-left for Arabic, Hebrew, Persian, Urdu) and an on/off switch. The apps start in the phone's language when it is offered, and in the default language otherwise; the default can't be switched off. English, Arabic, Spanish, French and Bengali ship fully translated. To add another, see **Adding a language** below.
- **Dispatch Settings** (Operations): sequential or broadcast mode, time to accept, drivers per broadcast, the driver order (nearest first, or scored), starting and maximum radius and growth per round, rounds, the give-up time, when scheduled rides start searching and when an overdue one is cancelled, how often drivers report their location (during a ride and while waiting for one), and destination mode (on/off, destinations per driver per day).
  - **Scored matching** (off by default): each driver gets a 0–100 score from distance, idle time, rating and acceptance rate, with weights you set. The ride's dispatch log shows every offer's score and the factors behind it.
  - **Log dispatch decisions** (off by default) writes every search round (candidates, distances, scores, who was offered) to `storage/logs/dispatch-*.log`, with driver IDs only. Turn it on to look into a problem, then off again.
- **Book a ride** (Rides → Book a ride, `rides.create`): book for a rider who calls in. Find the rider by phone (a new number with a name creates the rider), set the pickup and destination on the map (an empty address is looked up from the point), pick the vehicle type, now or later, people and bags, and a note. The ride is priced like an app booking. With **Send to nearby drivers automatically** off, the ride waits on its page for you to choose the driver. A cancelled or unmatched ride has **Book again**, which opens the form filled in.
- **Send to a driver** (a searching or scheduled ride's page, `rides.dispatch`): offer the ride to one chosen driver, up to twice the maximum search radius away, including drivers who missed it before. The driver accepts or declines as usual.
- **No-shows** (`no_shows.view` / `no_shows.review`, Operations and Support): rider no-shows reported by drivers and driver no-shows reported by riders, with the evidence (time waited, distance from the pickup, GPS age). **Uphold** keeps the outcome; **Reverse** returns the fee or penalty once and is audit-logged. Disputed fees are listed first.
- **Fixed Zone Fares** (Pricing): a fixed price between two zones (one way or both ways, for every or one vehicle type, with or without surge) replaces the distance and time charge of city rides; fees, tax, waiting and tolls still apply. A booked ride keeps the price it was quoted.
- **Referrals** (Finance): who invited whom, rewards paid, and the reward amounts and on/off switch. New amounts apply to new sign-ups.
- **Push Notifications:** send an announcement or offer to all users, riders or drivers, optionally in one zone (drivers based there and riders who have ridden there), now or at a scheduled time.
  - Every message lands in the in-app inbox; the push respects each user's "promotions" preference. An optional image is shown on Android.
  - Delivery runs on the queue in batches of 500, so large audiences never block the panel. A scheduled campaign can be cancelled until it starts.
- **Super Admin → Maps, SMS & Sign-in:** the Google Maps server key, a note on where the apps' Maps keys go (Google reads them only from the app builds), the map tiles and attribution for the admin and trip-share maps, the **Sign in with Google / Apple** switches, how sign-in codes are sent (Twilio SMS, Firebase Phone Auth or, outside production, the server log) and the Twilio credentials. Server keys are encrypted and write-only; a blank key falls back to `.env`. Switch a sign-in method on only after its set-up (**Sign in with Google and Apple** in [DEPLOYMENT.md](DEPLOYMENT.md)) is done: the apps show the button as soon as it is on.
- **Safety & support:**
  - **SOS Alerts:** open alerts first, active ones in red, with a dashboard banner and a menu badge. Each shows the user, the ride, a map link and the emergency contacts. Acknowledge while helping, then close it as resolved or a false alarm, with notes.
  - **Support Tickets:** the queue is sorted by priority (safety reports are urgent), with category/priority filters, search and "assigned to me". Reply in the thread (the user gets a push), set the priority and agent, and resolve or close the ticket.
  - **Lost & Found:** follow up open reports and record the outcome; the rider is notified.
  - The dashboard shows the support queue and open lost items. A ride's page shows both ratings, the chat transcript and any related SOS alerts, tickets and lost items.
- **Reports:** rides per day and how they ended, revenue (rider payments, driver earnings, platform share, commission, tax, promo discounts, cancellation fees) and per-driver totals, for any range up to a year, with charts.
  - Download as CSV, Excel or PDF, or print, with the `reports.export` permission (Finance; Operations can only view). Every download and print is audit-logged.
  - Text that a spreadsheet would run as a formula (such as a driver named `=…`) is exported as plain text. PDFs list the first 1,000 rows; CSV and Excel include every row.
  - PDFs can't join Arabic letters or show Bengali script (a dompdf limitation). For those, use **Print**: it opens the report as a print-ready page, and the browser's "Save as PDF" keeps every script intact. The reports page points this out when a report needs it.
- **Activity Log:** every admin action and important app event, with who, when, the IP address and the details, filtered by person, action, record type and date. A deleted admin's entries keep their name.

### First-time setup

A new install comes with sample cities and zones (New York, London and Dhaka), five vehicle types (Moto, Economy, Comfort, XL and Premium) and their fare plans. Before going live:

1. **Settings → General:** your platform and app names, logo, colours and support contact.

   ![Settings → General on a new install](docs/assets/screenshots/configuration/02-general-settings.png)

2. **Zones:** add the cities you serve and draw their zones (Cities and Countries are tabs on the same page). Switch off or delete the sample zones you don't need. Then, in Settings → Localization & currency, choose your **currency** (its usual symbol is filled in; pick another or type your own) and your **Default phone country**: the apps' phone number fields start on it, and riders can still pick any other country.

   ![The zone editor: click the map to add a point, drag a point to move it](docs/assets/screenshots/configuration/06-zone-editor.png)

3. **Vehicle Types** and **Fare Plans:** the categories riders choose from and what each costs. A default plan applies everywhere; a zone plan overrides it inside that zone.

   ![The five sample vehicle types](docs/assets/screenshots/configuration/07-vehicle-types.png)

   ![The sample fare plans: base fare, per km, per minute, minimum fare and commission](docs/assets/screenshots/configuration/08-fare-plans.png)

4. **Dispatch Settings:** how ride requests reach drivers, how long a driver has to accept, and how far the search reaches.

   ![Dispatch Settings with the default values](docs/assets/screenshots/configuration/09-dispatch-settings.png)

5. **Settings → App versions:** add your Google Play and App Store links once the apps are live. Keep the minimum version at 1.0.0 until a release needs everyone on it.

   ![Settings → App versions](docs/assets/screenshots/configuration/10-app-versions.png)

Then add your keys in **Maps, SMS & Sign-in**, **Firebase Configuration** and **Payment Configuration** ([DEPLOYMENT.md](DEPLOYMENT.md#5-third-party-services), section 5).

## Demo credentials

| Account | Login | Secret |
|---|---|---|
| Super Admin | admin@ridex.test | `password` (set `ADMIN_EMAIL` / `ADMIN_PASSWORD` in `.env` before seeding) |
| Operations / Finance / Support admins | operations@ridex.test, finance@ridex.test, support@ridex.test | `password` |
| Rider (app) | +1 5550000001 | OTP `123456` when `RIDEX_DEMO_MODE=true` |
| Driver (app) | +1 5550000002 | OTP `123456`; approved, online in Manhattan, Economy vehicle |
| Driver (app) | +1 5550000003 | OTP `123456`; application **under review** with sample documents, for trying the admin KYC flow |

Demo numbers are listed in `RIDEX_DEMO_PHONES`. They accept `RIDEX_DEMO_OTP` without sending an SMS; always call `/auth/otp/send` before `/auth/otp/verify`. The apps show one box per code digit (`OTP_LENGTH`), so keep `RIDEX_DEMO_OTP` that long. With Firebase Phone Auth, the apps verify every number through Firebase, so add the demo numbers and code under **Phone numbers for testing** in the Firebase console (Authentication → Sign-in method → Phone).

With `APP_ENV=production` (the default), the demo riders and drivers are seeded only when `RIDEX_DEMO_MODE=true`, and the Operations / Finance / Support admins are never seeded.

## White-labeling

Configuration is resolved in this order: **Admin → Settings** (the `settings` table), then **`.env`**, then **`config/ridex.php`**.

- App name, colors, support contacts: `RIDEX_*` in `.env`, or edit them in the admin panel.
- Logo and favicon: replace `public/images/logo.png`, `favicon.png` and `public/favicon.ico`, or upload them in Admin → Settings → General. The vector original is `resources/images/brand/logo.svg`.
- Vehicle icons: the seeder copies `resources/images/vehicle-types/{slug}.png` to the uploads disk (next to their `.svg` originals), and each type's map marker from `resources/images/vehicle-types/map/{slug}.png`. Markers are seen from above with the front at the top, 72 × 144 px on a transparent background; the apps turn them with the driver. Replace either before installing, or upload new ones in Admin → Vehicle types.
- Currency: `RIDEX_CURRENCY`, `RIDEX_CURRENCY_SYMBOL`, `RIDEX_CURRENCY_POSITION`.
- Both apps call `GET /api/v1/config` on launch, so branding changes reach them **without a new app build**.

In code, read a value with `setting('branding.app_name')`, which is cached and falls back to config automatically.

### Adding a language

English, Arabic (right-to-left), Spanish, French and Bengali are translated everywhere: both apps, API messages, notifications and emails. To add another, for example German:

1. **Admin → Languages → Add language:** code `de` (or `pt_BR` for a regional variant), the English and native names, and the text direction.
2. **Backend texts** (API messages, pushes, emails): copy `lang/es.json` to `lang/de.json` and `lang/es/` to `lang/de/`, then translate the values. Keep every `:placeholder` unchanged. `php artisan test --filter=LanguageFilesTest` fails while a key or placeholder is missing.
3. **App texts:** add a `_de` map with the same keys as `_en` to `packages/ridex_core/lib/src/localization/core_translations.dart` (in both apps: the two copies stay identical), `ridex_rider/lib/localization/rider_translations.dart` and `ridex_driver/lib/localization/driver_translations.dart`, and register it next to the others (`'de': _de`). Keep every `@placeholder`. `flutter test` fails while one is missing. Country names in the phone number's country list stay in English until you add the language's code to `PhoneCountry.languages` and its name to every country in `packages/ridex_core/lib/src/localization/phone_countries.dart`. Then release new app builds.
4. Translate your pages, FAQs, quick messages and cancellation reasons in **Content (CMS)**.

Until new app builds are out, the apps show a new language with English app texts, while API messages and content already appear translated.

## Architecture

| Path | Purpose |
|---|---|
| `app/Enums` | Backed enums for every status/type. DB columns are strings; models cast to enums. `RideStatus` owns the ride state machine. |
| `app/Models` | 46 Eloquent models with relationships, scopes and domain helpers. |
| `app/Http/Controllers/Api/V1/{Auth,Common,Rider,Driver,Webhook}` | Mobile API controllers. |
| `app/Http/Middleware` | `user.type:{rider\|driver}`, `driver.approved`, API locale. |
| `app/Http/Traits/ApiResponse.php` | Uniform JSON envelope `{success, message, data, meta, errors, error_code}`. |
| `app/Services` | Dispatch, Pricing, Wallet, Notification services (steps 4–9). |
| `config/ridex.php` | Platform defaults (branding, dispatch, surge, wallet, OTP). |
| `routes/api.php` | The complete v1 API map (116 routes). |

### Key design decisions

- **One `users` table for riders and drivers** (`user_type`). A driver also has a `drivers` profile row. The same phone number can hold one rider and one driver account.
- **Admins are separate** (`admins` table, `admin` session guard) with role-based permissions. Permission slugs such as `withdrawals.approve` are Gate abilities.
- **Zones are JSON polygons** with indexed bounding-box columns: an SQL pre-filter, then an exact ray-casting test in PHP. This is portable across MySQL, MariaDB and SQLite. Airport zones win over city zones by `priority`.
- **Dispatch lookups**: the `Driver::available()`, `withinBoundingBox()` and `selectDistanceFrom()` scopes combine an indexed box query with a Haversine sort.
- **Fare snapshots**: `rides.fare_breakdown` (JSON) freezes the full calculation, so later tariff changes never alter past rides.
- **Wallet ledger**: `wallet_transactions` is append-only and stores `balance_before`/`balance_after` for every entry.
- **Secrets**: payment, SMS and map server keys in `settings` are encrypted at rest (`is_encrypted`).

## API

Base URL: `{APP_URL}/api/v1`. Authenticate with `Authorization: Bearer {sanctum-token}`, and set the language with `X-Locale: ar`.

**API reference:** import [`docs/api/RideX.postman_collection.json`](docs/api/RideX.postman_collection.json) into Postman. It lists every endpoint with its fields, rules and example bodies that work against the demo data. It's generated from the routes and their validation, so regenerate it after changing either:

```bash
php artisan ridex:api-collection
```

### Authentication (both apps)

Every login method returns the same payload:

```json
{ "success": true, "data": { "token": "1|…", "token_type": "Bearer", "is_new_user": true, "user": { "…": "…", "is_profile_complete": false } } }
```

| Method | Flow |
|---|---|
| **Server OTP** (`OTP_PROVIDER=twilio` or `log`) | `POST /auth/otp/send` `{country_code, phone}`, then `POST /auth/otp/verify` `{country_code, phone, code, user_type}` |
| **Firebase Phone Auth** (`OTP_PROVIDER=firebase`) | The app verifies the phone with Firebase, then calls `POST /auth/firebase` `{id_token, country_code, phone, user_type}` |
| **Google / Apple** | `POST /auth/social` `{provider, id_token, user_type, name?}` |

- `user_type` is `rider` or `driver`. The same phone number may hold one account of each type.
- Every login accepts optional device fields: `fcm_token`, `device_type`, `device_name`, `app_version`. It also accepts `referral_code`, which is only used on sign-up.
- The apps read `settings.auth.otp_provider` from `GET /config` to choose the phone flow, and `settings.auth.otp_length` (`OTP_LENGTH`, 6 by default) to show one box per digit of a texted code. Firebase codes always have 6 digits.
- Phone number fields start on `localization.default_country` (an ISO code such as `BD`, set in Admin → Settings → Localization & currency) with its calling code, `localization.default_country_code`. Users can pick any other country.
- Google and Apple sign-ups have no phone number, so `is_profile_complete` stays `false` until they call `POST /profile/phone` with an OTP (`purpose=change_phone`) or a Firebase token. The apps ask for the number right after such a sign-up.
- Google and Apple sign-in only work while switched on in Admin → Maps, SMS & Sign-in (`social_disabled` otherwise). `GET /config` returns the switches as `settings.auth.social_google_enabled` and `social_apple_enabled`, and the apps show only those buttons.
- With `OTP_PROVIDER=log`, `APP_DEBUG=true` and an `APP_ENV` other than `production`, `/auth/otp/send` returns `debug_code`, and the SMS text is written to `storage/logs/laravel.log`.
- Drivers are limited to one device (`DRIVER_SINGLE_DEVICE=true`): a new login revokes older tokens.
- `PUT /profile/language {language}` saves the app language, used for that user's pushes, emails and API messages.
- `DELETE /auth/account` deletes the account (required by the App Store), in the app under Settings → Delete account. It is refused during a ride (`active_ride`). The name, phone, email, photo, saved places, emergency contacts and saved cards are removed; trips and payments stay, without personal data, for the accounts.

OTP security:
- Codes are stored hashed and expire after `OTP_EXPIRY_MINUTES`.
- Each code allows `OTP_MAX_ATTEMPTS` wrong tries.
- Requesting a new code invalidates the old one.
- Rate limits: 3 sends per minute per phone and 20 per hour per IP; 10 verifies per minute per phone.

Social tokens are verified server-side against the issuer's public keys (signature, expiry, issuer, audience).
- Configure `FIREBASE_PROJECT_ID`, `GOOGLE_CLIENT_IDS` and `APPLE_CLIENT_IDS`.
- The Google and Apple values can list several client IDs (Android, iOS, web).

### Driver onboarding (KYC)

1. `GET /driver/onboarding` returns the live checklist: profile, documents and vehicle, each with a status.
2. `POST /driver/onboarding/profile` saves the name, date of birth (18+) and city.
3. `POST /driver/documents` uploads a file (multipart). `GET /driver/documents/requirements` describes every document type.
4. `POST /driver/vehicles`, then upload its documents with `vehicle_id`.
5. `POST /driver/onboarding/submit` moves the application to `under_review`.

Rejected or expiring documents are replaced with `POST /driver/documents/{id}/reupload`. The old file is soft-deleted, so admins keep the history.

KYC files are stored on the **private** disk. The API only returns signed URLs that expire after `RIDEX_PRIVATE_URL_TTL` minutes and are served under `/private-files/…`.

### Booking & dispatch

1. The rider calls `POST /rider/fare-estimate`, then `POST /rider/rides` with the chosen `quote_id`, `payment_method` and addresses. The quote fixes the price (upfront pricing).
2. `DispatchService` offers the ride to drivers. Search rounds widen the radius (`dispatch.*` settings).
   - **Sequential mode** offers the ride to one driver at a time; **broadcast mode** offers a batch, and the first to accept wins.
   - **Candidate order:** nearest first; among drivers about equally close, the longest idle goes first. With `dispatch.ranking` set to `scored`, the highest score goes first instead (see **Dispatch Settings** above); each offer keeps its `score` and `score_factors`.
   - **Excluded:** offline or busy drivers, stale GPS, an unapproved vehicle or wrong vehicle type, and drivers whose cash debt is below `wallet.driver_min_balance`.
   - **Destination mode:** a driver who set a destination (`PUT /driver/destination`, e.g. home) only gets rides that end closer to it than they are now; rentals, which have no drop-off, are skipped. It ends when they clear it, go offline or finish a trip within 1 km of it, and counts against `dispatch.destination_daily_limit`.
3. The driver app reads `GET /driver/ride-requests/current` (it includes a countdown), then calls `…/accept` or `…/reject`. Accepting is race-safe: only one driver can win.
   - **Double bookings:** a rider books one ride at a time (the booking locks the rider), and a quote books one ride. An app may send an `Idempotency-Key` header (up to 64 letters, digits, `_ - . :`); the RideX Rider app sends the quote ID. A retry with the same key answers `200` with the ride already booked instead of `201`.
   - Driver steps (arrived, start, cancel) lock the ride, so a double tap or a parallel cancel can't apply twice.
4. **Trip flow:** `trips/{uuid}/arrived` (the driver must be within `ride.arrival_radius_meters`) → `start` with the rider's PIN (`ride.otp_length` digits, 4 by default; the driver app reads it as `settings.ride.otp_length` from `GET /config` and shows one box per digit) → `stops/{id}/arrived` → `complete` with `distance_km` and optional `tolls` → `collect-cash`.
5. **Final fare:**
   - The upfront trip price is kept while the actual distance stays within `pricing.upfront_tolerance_percent` of the estimate. Waiting time and tolls are always added.
   - Outside that tolerance, the fare is recalculated from actual distance and time, using the surge multiplier locked at booking.
   - Reported distance is capped at the estimate × `pricing.max_reported_distance_factor`.
6. **Cancellation:**
   - **Rider:** free before a driver is assigned and during `free_cancellation_minutes`. After that, or once the driver has arrived, the plan's cancellation fee applies.
   - **Driver dropping out:** the ride is dispatched again. Drivers who were already offered it are never offered it again.
   - **Rider no-show:** the driver can report it after the wait (`no_show.rider_min_wait_minutes`, 0 = the plan's free waiting minutes) and, with `no_show.require_at_pickup` and a fresh GPS fix, only within the arrival radius. The fee is the plan's cancellation fee, a fixed amount or none (`no_show.rider_fee_mode`). The report keeps the evidence; the rider can dispute it from the ride (`POST /rider/rides/{uuid}/no-show-dispute`) and an admin upholds or reverses it.
   - **Driver no-show:** while `no_show.driver_reports` is on, a rider whose driver hasn't arrived `no_show.driver_wait_minutes` after accepting can report it (`POST /rider/rides/{uuid}/driver-no-show`; the ride shows `driver_no_show_available_at`). The ride goes to another driver, and an optional `no_show.driver_penalty` moves from the driver's wallet to the rider's.
   - **Waiting time** is billed in whole minutes rounded down, up or to the nearest (`ride.waiting_rounding`).
7. Rides that find no driver end as `no_driver_found`. Every status change is recorded in `ride_status_logs` and fires `RideStatusChanged`.

**Ride types** (`ride_type` on the estimate); each one can be switched off in Admin → Settings → Rides & pricing:

- `instant`: a ride now.
- `scheduled`: `scheduled_at` at least `ride.scheduled_min_minutes_ahead` minutes and at most `ride.scheduled_max_days_ahead` days ahead, and at most `ride.max_scheduled_per_rider` rides booked for later per rider (0 = no limit). A pickup time that has passed by the time the rider books is refused (`schedule_time_passed`). The ride waits as `scheduled` and is released to dispatch `dispatch.scheduled_lead_minutes` before pickup; one still not released `dispatch.scheduled_expire_minutes` after its pickup time is cancelled and the rider told. Until a driver accepts, the rider can cancel it for free.
- `rental`: `rental_hours` from `GET /rider/rental-packages?lat&lng` (the packages on the pickup zone's fare plans); the drop-off is optional. Kilometres and minutes beyond the package are billed at its extra rates.
- `outstation`: an intercity trip, one way or `is_round_trip` with `outstation_days`. Round trips bill both ways with a daily minimum distance, plus the plan's driver allowance per day and night charge.

Booking also accepts `passenger_count` and `luggage_count` while `features.passenger_details` is on (people can't exceed the vehicle type's seats, bags `ride.max_luggage`); the driver sees them on the offer and the trip, and the rider on the receipt. An empty or coordinate-only address is looked up on the server from the quote's point (with the Google Maps server key), never stored as coordinates; `php artisan ridex:backfill-addresses --limit=200` fills in addresses missing on past rides. Place search lists the nearest places first (`map.autocomplete_nearby_first`, with each suggestion's `distance_m`). Booking also accepts `pickup_note` (a gate or landmark, shown to the driver) and, while `features.book_for_others` is on, `passenger_name` and `passenger_phone` for someone else's ride: the driver sees the passenger and calls them. Airport pickups and drop-offs (`zone.is_airport` / `drop_zone.is_airport` in the estimate) include the zone's airport fee, and the rider app says so before booking.

Admin → **Rides** shows every ride's timeline and full **dispatch log** (each offer, the driver, the distance and the response time). Operations admins can also cancel rides there.

### Real-time tracking

- **Driver status:** `POST /driver/status {online}`. Going online re-checks every document for expiry, the vehicle's approval and the cash-debt limit, and each online session is recorded.
- **Driver location:** `POST /driver/location`, sent every `tracking.location_interval_seconds` during a ride and every `tracking.idle_interval_seconds` while online without one (it must stay below `dispatch.location_stale_seconds`).
  - Accepts one `{lat, lng, heading}` or an offline-buffered `points[]`.
  - Mock locations (`is_mock`) are rejected and counted on the driver (`gps_spoof_flags`). Simulators and emulators always report mocked GPS, so set `TRACKING_BLOCK_MOCK_LOCATIONS=false` only while testing on them.
  - Jumps faster than `tracking.max_speed_kmh` are dropped.
- **Trip distance:** during a trip the points form a GPS trail. At completion, the server-measured trail distance is billed. The driver-reported distance is used only when the trail has fewer than `tracking.min_trail_points` points.
- **Live updates (Firebase Realtime Database):** the server is the only writer.
  - Configure `FIREBASE_DATABASE_URL`, and upload the service-account key in **Admin → Firebase Configuration** (or place the JSON at `FIREBASE_CREDENTIALS`).
  - Deploy `firebase/database.rules.json` (the apps can only read their own nodes) with **Deploy rules** in Admin → Firebase Configuration, or the Firebase CLI. Until then Firebase refuses the apps' listeners and they poll.
  - The apps call `POST /realtime/token`, sign in with the custom token, and listen to `rides/{uuid}` and, for drivers, `drivers/{uid}/offers`.
  - Booking and accepting write `rides/{uuid}` before they respond, so the new participant's app can listen straight away. Every other change is published by the queue worker.
  - If Firebase is not configured, nothing is published, and the apps keep polling `GET /rider/rides/active` and `GET /driver/ride-requests/current`.
- **Weak connections:** the apps retry reads (and bookings, which carry an `Idempotency-Key`) twice after a dropped connection or a 502/503/504, then show the error; timeouts say the connection is slow. Each ride carries `updated_at`, and an app drops a reply older than the ride it shows. Coming back from the background, the tracking and trip screens re-read the ride at once, and the chat, heatmap and nearby-car refreshes pause while the app is hidden.
- **Live trip sharing:** `POST /rider/rides/{uuid}/share` returns a public `/trip/{token}` page, a live OpenStreetMap view. It stops working when the ride ends.
- **Admin → Live Map** shows available, on-trip and no-GPS drivers, plus active rides and those waiting for a driver. It refreshes every 10 seconds, with a countdown to the next update. If an update fails (for example, the admin session expired), the page says so and keeps retrying.

### Wallet & payments

- **Wallet:** `GET /wallet` (balance, dues) and `GET /wallet/transactions`. The ledger is append-only; a negative balance is money owed.
  - **Riders:** a negative balance (unpaid cancellation fees) blocks new bookings with `outstanding_dues`, and so does a completed card/online ride that was never paid (`unpaid_ride`, with `data.ride_uuid`).
  - **Drivers:** cash rides charge the platform's share to the wallet. Below `wallet.driver_min_balance`, dispatch skips the driver and going online is refused. `GET /driver/home` returns `wallet.balance` and `wallet.min_balance` so the app can warn early.
- **Payment methods:** `GET /payments/methods` returns only what is switched on in Admin → Payment Configuration, with the wallet balance, saved cards, online gateways, top-up gateways, top-up limits and tip settings. Booking validates the method against the same rules.
- **Hosted checkout** (every gateway works the same way):
  1. Start a payment: `POST /payments/wallet/top-up {amount, gateway}`, `POST /rider/payments/rides/{uuid}/pay {gateway}` or `POST /rider/rides/{uuid}/tip {amount, method, gateway}`.
  2. The app opens `checkout_url` in a web view and closes it when the page reaches `return_url`.
  3. `POST /payments/{uuid}/confirm` asks the gateway for the outcome. The gateway's answer is the only source of truth; webhooks trigger the same check. The app sends the query the gateway added to the return URL as `return_query` (bKash puts its `status` there), because its web view stops at that URL without loading it.
  4. Money moves exactly once (row lock + idempotent ledger entries). A second payment for an already paid ride becomes wallet credit.
- **Settlement:** cash rides charge commission to the driver; wallet rides are paid from the rider's wallet at completion; card rides are charged to the default saved card right after the trip (the rider pays on the hosted page if it is declined); online rides are paid by the rider after the trip.
- **Top-ups:** riders can top up while the wallet method is on. Drivers (settling commission) and anyone who owes money can always top up.
- **bKash** (Bangladesh): Tokenized Checkout, offered while the store currency is BDT. After the rider approves on bKash's page, `confirm` executes the payment (bKash takes the money only then); a cancel or failure on bKash's page fails it. Refunds go back through bKash. No webhook (see Payment gateways in [DEPLOYMENT.md](DEPLOYMENT.md)).
- **Card charges:** a saved card is charged with a Stripe idempotency key per ride and amount, so a retried charge is never taken twice.
- **Saved cards (Stripe):** `GET/POST/DELETE /rider/saved-cards`, `POST /rider/saved-cards/{id}/default`. Adding a card opens Stripe's page; only the brand, last digits and expiry are stored here.
- **Receipts:** `GET /rider/rides/{uuid}/receipt`. `PUT /rider/rides/{uuid}/payment-method` changes the method before the trip, or settles an unpaid card/online ride from the wallet after it.

### Earnings, payouts & incentives (driver)

- `GET /driver/earnings?period=today|week|month`: gross, commission, net, tips, bonuses, cash collected, online time and a per-day breakdown, all in the driver's local time zone. `GET /driver/earnings/trips` lists completed trips.
- `GET /driver/withdrawals`: balance, minimum withdrawal, masked payout details, the open request and recent history. `PUT /driver/payout-details` (bank transfer, mobile money or PayPal; stored encrypted). `POST /driver/withdrawals {amount}` holds the amount until an admin pays or rejects it.
- `GET /driver/incentives`: running targets with this period's progress. Progress is recomputed from the source data, and a reached target is paid once to the wallet.

### Referrals & promotions

- `GET /referrals` (riders and drivers): the code to share, both rewards, the total earned and who joined. Both sides are paid when the referred user completes their first ride or trip.
- `GET /rider/promo-codes?lat&lng` lists the offers this rider can use at a pickup point; `POST /rider/promo-codes/validate {code}` checks one before booking.

### Notifications

- Every notification is stored in the in-app inbox: `GET /notifications` (meta `unread_count`), `GET /notifications/unread-count`, `POST /notifications/{id}/read`, `POST /notifications/read-all`.
- **Push (FCM HTTP v1)** uses the service-account key from Admin → Firebase Configuration. The apps register their token with `POST /auth/fcm-token`. Pushes are queued, and a token that Firebase reports as unregistered is removed.
- `PUT /profile/notification-preferences {preferences: {ride_updates, chat, payments, promotions, news}}` mutes push categories. Safety and account alerts are always sent, and muted notifications still reach the inbox.
- iOS pushes also need an APNs key uploaded in the Firebase console (Project settings → Cloud Messaging).
- **Email:** users with an email address also get a short email for a completed trip (with the fare), payments, withdrawals, account status changes, driver application decisions and support replies. They can turn this off with **Emails** in the app's settings (the `email` preference). Emails are queued, sent in the user's language with the platform name from Admin → Settings, and use the `MAIL_*` settings in `.env` (see DEPLOYMENT.md). With `MAIL_MAILER=log`, they are only written to the log.
- **Force update:** `GET /config` returns each app's minimum version and store links (`settings.app.rider_min_version`, `rider_store_url_android`, `rider_store_url_ios`, and the same for `driver_`). An older build stops at launch and offers **Update now**.

### Safety, chat & ratings

- **SOS:** `POST /sos {ride_uuid?, lat?, lng?}` (riders and drivers) opens an alert in **Admin → SOS Alerts** and texts the user's emergency contacts a live trip link (or a map link). Pressing again within `SAFETY_SOS_REPEAT_MINUTES` updates the open alert instead of texting everyone again.
- **Emergency contacts:** `GET/POST/PUT/DELETE /rider/emergency-contacts`, up to `SAFETY_MAX_EMERGENCY_CONTACTS`. Contacts with `auto_share_trips` get the live trip link by SMS whenever a trip starts.
- **SMS** goes out from the queue through Twilio when `TWILIO_*` is set; otherwise the text is written to the log.
- **In-ride chat:** `GET /rides/{uuid}/chat?after_id=`, `POST /rides/{uuid}/chat {message, type}`, `POST /rides/{uuid}/chat/read`. It is open while the driver is on the way or driving. The receiver gets a push, and the ride's Firebase node is touched so the other app re-reads the ride (`unread_messages`). Quick replies come from `GET /content/quick-messages?app=`.
- **Ratings:** `POST /rider/rides/{uuid}/rate` and `POST /driver/trips/{uuid}/rate {rating, review?, tags[]}`, once per ride after completion. The rated user's average is recomputed from all their ratings. Compliment tags come from `GET /content/rating-tags?app=rider|driver` (`config/ridex.php` → `ratings.tags`). Rides include `my_rating`.

### Support & Lost and Found

- **Tickets:** `GET/POST /support-tickets`, `GET /support-tickets/{id}`, `POST /support-tickets/{id}/reply`. Fare disputes need `ride_uuid` (optional `disputed_amount`); safety reports are urgent. A support reply notifies the user; a user reply puts the ticket back in the queue; closed tickets take no replies.
- **Lost items:** `POST /rider/rides/{uuid}/lost-items {item_name, description?, contact_phone?}` within `LOST_ITEMS_REPORT_DAYS` of a completed trip, and `GET /rider/lost-items`. The driver sees them at `GET /driver/lost-items` and answers with `PUT /driver/lost-items/{id} {status: found|returned|not_found, response?}`. The rider is notified of every change.

## Tests

```bash
php artisan test
```

The suite runs on in-memory SQLite. It covers OTP login and its abuse cases, Firebase and social login, ID-token cryptography (forged, expired, wrong-audience and rotated keys), profile management, account deletion, the full driver KYC journey, pricing, dispatch, the trip flow, real-time tracking, the wallet ledger and ride settlement, every gateway's checkout/status/webhook handling, the demo payment flow end to end, withdrawals, incentives, referrals, the admin finance and payment configuration pages, push notifications, SOS and emergency contacts, trip sharing by SMS, chat, ratings, support tickets, lost items, the support admin pages, admins and roles (including privilege-escalation attempts), the activity log, reports and their CSV/Excel/PDF downloads, zones, promo codes, the CMS with its HTML cleaning, the settings pages, driver performance, push campaigns, emails, the Languages page and every translation file (no missing keys or placeholders).

## Credits

- Laravel, Laravel Sanctum and Laravel Tinker (MIT); firebase/php-jwt (BSD-3-Clause); Heroicons via blade-heroicons (MIT)
- Tailwind CSS, Alpine.js, Chart.js and the Trix editor (MIT); Leaflet (BSD-2-Clause)
- OpenSpout (MIT) for Excel exports; dompdf (LGPL-2.1, with php-font-lib LGPL-2.1 and php-svg-lib LGPL-3.0) via barryvdh/laravel-dompdf (MIT) for PDF exports
- Map data © [OpenStreetMap](https://www.openstreetmap.org/copyright) contributors (ODbL)
- Inter font (SIL Open Font License 1.1, served by Bunny Fonts)
- Flutter packages: GetX, Dio, get_storage, geolocator and sign_in_with_apple (MIT); google_maps_flutter, FlutterFire, google_sign_in, package_info_plus, webview_flutter, url_launcher and intl (BSD-3-Clause); image_picker (Apache-2.0); Material Icons (Apache-2.0)

Every package with its version and license, plus notes on the LGPL and dual-licensed ones, is listed in [Credits & licenses](docs/src/credits.md).
