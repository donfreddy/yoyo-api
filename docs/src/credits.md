# Third-party notices

RideX uses the open-source packages, fonts, icons and services listed below. RideX's own code, artwork and documentation are licensed to you under your Envato Market license; these notices don't change that.

Each package's full license text ships with the package:
- **Backend:** `ridex_backend/vendor/<package>/`, after `composer install`
- **Admin panel scripts:** `ridex_backend/node_modules/<package>/`, after `npm ci`
- **Apps:** your Flutter pub cache, after `flutter pub get`

The tables were generated from `composer.lock`, `package-lock.json` and both apps' `pubspec.lock`. If you update the packages, the versions will differ.

## Licenses that need attention

- **LGPL (PDF reports).** `barryvdh/laravel-dompdf` creates the report PDFs with three LGPL libraries:
  - `dompdf/dompdf` (LGPL-2.1)
  - `dompdf/php-font-lib` (LGPL-2.1 or later)
  - `dompdf/php-svg-lib` (LGPL-3.0 or later)

  Composer installs them unmodified, as PHP source, in `vendor/dompdf/`, so you can replace or update them with Composer. That is what the LGPL asks for. Keep their license files (`LICENSE.LGPL`, `LICENSE`) when you redistribute them.
- **Nette.** `nette/schema` and `nette/utils` are offered under BSD-3-Clause, GPL-2.0 or GPL-3.0. RideX uses them under **BSD-3-Clause**.
- **DOMPurify.** It comes with the Trix editor in the admin panel's scripts, which `npm run build` bundles into `public/build/`. It is offered under MPL-2.0 or Apache-2.0. RideX uses it under **Apache-2.0**.
- **MPL-2.0 (Linux desktop only).** `dbus`, `geoclue` and `gsettings` come in through the `geolocator` plugin's Linux support. The Android and iOS builds don't contain them.
- **Notices in the apps.** Your Android and iOS builds contain compiled code from the Flutter packages below. Their BSD, MIT and Apache licenses ask you to pass their notices on with the app. Flutter collects all of them at build time; to show them, open `showLicensePage(context: context)` from a menu entry, for example in Settings.

## Fonts, icons, images and map data

| Item | Used in | License |
|---|---|---|
| Inter font | Admin panel. Loaded from Bunny Fonts (`fonts.bunny.net`), not shipped | SIL Open Font License 1.1 |
| DejaVu fonts | PDF reports. Come with dompdf, in `vendor/dompdf/dompdf/lib/fonts/` after `composer install` | Bitstream Vera and DejaVu font license (free to redistribute) |
| Heroicons | Admin panel icons, through `blade-ui-kit/blade-heroicons` | MIT, © Tailwind Labs |
| Material Icons | App icons; bundled with Flutter | Apache-2.0, © Google |
| Leaflet images (markers, layer switcher) | Admin maps and the trip-share page, bundled into `public/build/` by `npm run build` | BSD-2-Clause, © Volodymyr Agafonkin |
| RideX logo, favicon, app icons, splash screens, vehicle icons | Backend, admin panel and both apps | Original artwork made for RideX; covered by your Envato license |
| OpenStreetMap tiles | Admin maps, the trip-share page (the default `MAPS_TILE_URL`) and the zone editor screenshot in this documentation | Map data © OpenStreetMap contributors, ODbL 1.0 |
| Country names in English, Arabic, Spanish, French and Bengali | The apps' country code list (`ridex_core/lib/src/localization/phone_countries.dart`) and the admin's Default phone country list (`app/Support/PhoneCountries.php`), taken from Unicode CLDR 48 | Unicode License v3, © Unicode, Inc. |
| Currency names and symbols | The admin's currency and currency symbol lists (`app/Support/Currencies.php`), taken from Unicode CLDR 48 | Unicode License v3, © Unicode, Inc. |

**OpenStreetMap attribution.** Keep the attribution visible on every map. Its text is set in Admin → Maps, SMS & Sign-in. The public tile server is for light use only, under the [OpenStreetMap tile usage policy](https://operations.osmfoundation.org/policies/tiles/). For a busy platform, set `MAPS_TILE_URL` to a commercial tile provider, and change the attribution to match.

## External services

These are not shipped with RideX. You sign up for each one, use your own keys, and accept the provider's terms:
- **Google Maps Platform:** the maps in the apps, routes and place search.
- **Firebase:** push notifications, live updates, phone codes and App Check.
- **Google Play Integrity and Apple App Attest / DeviceCheck:** the device checks behind Firebase App Check (optional).
- **Twilio:** SMS.
- **Google Sign-In and Sign in with Apple.**
- **Payment gateways:** Stripe, PayPal, Razorpay, Flutterwave and bKash.

## Backend (Composer, runtime packages)

| Package | Version | License |
|---|---|---|
| barryvdh/laravel-dompdf | 3.1.2 | MIT |
| blade-ui-kit/blade-heroicons | 2.7.0 | MIT |
| blade-ui-kit/blade-icons | 1.10.1 | MIT |
| brick/math | 0.14.8 | MIT |
| carbonphp/carbon-doctrine-types | 3.2.1 | MIT |
| dflydev/dot-access-data | 3.0.3 | MIT |
| doctrine/inflector | 2.1.0 | MIT |
| doctrine/lexer | 3.0.2 | MIT |
| dompdf/dompdf | 3.1.6 | LGPL-2.1 |
| dompdf/php-font-lib | 1.0.2 | LGPL-2.1-or-later |
| dompdf/php-svg-lib | 1.0.2 | LGPL-3.0-or-later |
| dragonmantank/cron-expression | 3.6.0 | MIT |
| egulias/email-validator | 4.0.4 | MIT |
| firebase/php-jwt | 7.2.0 | BSD-3-Clause |
| fruitcake/php-cors | 1.4.0 | MIT |
| graham-campbell/result-type | 1.2.0 | MIT |
| guzzlehttp/guzzle | 7.15.5 | MIT |
| guzzlehttp/promises | 2.5.3 | MIT |
| guzzlehttp/psr7 | 2.13.1 | MIT |
| guzzlehttp/uri-template | 1.0.11 | MIT |
| laravel/framework | 12.69.2 | MIT |
| laravel/prompts | 0.3.24 | MIT |
| laravel/sanctum | 4.3.3 | MIT |
| laravel/serializable-closure | 2.1.0 | MIT |
| laravel/tinker | 2.11.1 | MIT |
| league/commonmark | 2.10.3 | BSD-3-Clause |
| league/config | 1.2.0 | BSD-3-Clause |
| league/flysystem | 3.36.0 | MIT |
| league/flysystem-local | 3.35.3 | MIT |
| league/mime-type-detection | 1.17.0 | MIT |
| league/uri | 7.8.1 | MIT |
| league/uri-interfaces | 7.8.1 | MIT |
| masterminds/html5 | 2.11.0 | MIT |
| monolog/monolog | 3.12.0 | MIT |
| nesbot/carbon | 3.14.0 | MIT |
| nette/schema | 1.3.6 | BSD-3-Clause OR GPL-2.0-only OR GPL-3.0-only (used under BSD-3-Clause) |
| nette/utils | 4.1.5 | BSD-3-Clause OR GPL-2.0-only OR GPL-3.0-only (used under BSD-3-Clause) |
| nikic/php-parser | 5.9.0 | BSD-3-Clause |
| nunomaduro/termwind | 2.4.0 | MIT |
| openspout/openspout | 5.11.3 | MIT |
| phpoption/phpoption | 1.10.0 | Apache-2.0 |
| psr/clock | 1.0.0 | MIT |
| psr/container | 2.0.2 | MIT |
| psr/event-dispatcher | 1.0.0 | MIT |
| psr/http-client | 1.0.3 | MIT |
| psr/http-factory | 1.1.0 | MIT |
| psr/http-message | 2.0 | MIT |
| psr/log | 3.0.2 | MIT |
| psr/simple-cache | 3.0.0 | MIT |
| psy/psysh | 0.12.24 | MIT |
| ralouphie/getallheaders | 3.0.3 | MIT |
| ramsey/collection | 2.1.1 | MIT |
| ramsey/uuid | 4.9.4 | MIT |
| sabberworm/php-css-parser | 9.5.0 | MIT |
| symfony/clock | 8.1.0 | MIT |
| symfony/console | 7.4.19 | MIT |
| symfony/css-selector | 8.1.6 | MIT |
| symfony/deprecation-contracts | 3.7.1 | MIT |
| symfony/error-handler | 7.4.17 | MIT |
| symfony/event-dispatcher | 8.1.5 | MIT |
| symfony/event-dispatcher-contracts | 3.7.1 | MIT |
| symfony/finder | 7.4.19 | MIT |
| symfony/http-foundation | 7.4.19 | MIT |
| symfony/http-kernel | 7.4.19 | MIT |
| symfony/mailer | 7.4.19 | MIT |
| symfony/mime | 7.4.19 | MIT |
| symfony/polyfill-ctype | 1.37.0 | MIT |
| symfony/polyfill-intl-grapheme | 1.41.0 | MIT |
| symfony/polyfill-intl-idn | 1.42.0 | MIT |
| symfony/polyfill-intl-normalizer | 1.42.0 | MIT |
| symfony/polyfill-mbstring | 1.38.2 | MIT |
| symfony/polyfill-php80 | 1.37.0 | MIT |
| symfony/polyfill-php83 | 1.41.0 | MIT |
| symfony/polyfill-php84 | 1.38.1 | MIT |
| symfony/polyfill-php85 | 1.41.0 | MIT |
| symfony/polyfill-uuid | 1.37.0 | MIT |
| symfony/process | 7.4.19 | MIT |
| symfony/routing | 7.4.18 | MIT |
| symfony/service-contracts | 3.7.3 | MIT |
| symfony/string | 8.1.7 | MIT |
| symfony/translation | 8.1.5 | MIT |
| symfony/translation-contracts | 3.7.1 | MIT |
| symfony/uid | 7.4.17 | MIT |
| symfony/var-dumper | 7.4.18 | MIT |
| tijsverkoyen/css-to-inline-styles | 2.4.0 | BSD-3-Clause |
| vlucas/phpdotenv | 5.7.0 | BSD-3-Clause |
| voku/portable-ascii | 2.1.1 | MIT |

## Admin panel scripts (npm, bundled into `public/build/`)

| Package | Version | License |
|---|---|---|
| @kurkle/color | 0.3.4 | MIT |
| @types/trusted-types | 2.0.7 | MIT |
| @vue/reactivity | 3.5.43 | MIT |
| @vue/shared | 3.5.43 | MIT |
| alpinejs | 3.17.4 | MIT |
| chart.js | 4.5.1 | MIT |
| dompurify | 3.4.16 | MPL-2.0 OR Apache-2.0 (used under Apache-2.0) |
| leaflet | 1.9.4 | BSD-2-Clause |
| trix | 2.1.19 | MIT |

## Rider and Driver apps (Flutter, runtime packages of both apps)

| Package | Version | License |
|---|---|---|
| Flutter SDK (flutter, flutter_localizations, flutter_web_plugins, sky_engine) | 3.44.4 | BSD-3-Clause |
| _flutterfire_internals | 1.3.77 | BSD-3-Clause |
| args | 2.7.0 | BSD-3-Clause |
| async | 2.13.1 | BSD-3-Clause |
| characters | 1.4.1 | BSD-3-Clause |
| clock | 1.1.2 | Apache-2.0 |
| code_assets | 1.2.1 | BSD-3-Clause |
| collection | 1.19.1 | BSD-3-Clause |
| convert | 3.1.2 | BSD-3-Clause |
| cross_file | 0.3.5+5 | BSD-3-Clause |
| crypto | 3.0.7 | BSD-3-Clause |
| csslib | 1.0.2 | BSD-3-Clause |
| dbus | 0.7.15 | MPL-2.0 |
| dio | 5.11.1 | MIT |
| dio_web_adapter | 2.2.2 | MIT |
| ffi | 2.2.0 | BSD-3-Clause |
| ffi_leak_tracker | 0.1.2 | BSD-3-Clause |
| file_selector_linux | 0.9.4+1 | BSD-3-Clause |
| file_selector_macos | 0.9.5+1 | BSD-3-Clause |
| file_selector_platform_interface | 2.7.0 | BSD-3-Clause |
| file_selector_windows | 0.9.3+6 | BSD-3-Clause |
| firebase_app_check | 0.4.8 | BSD-3-Clause |
| firebase_app_check_platform_interface | 0.4.2+1 | BSD-3-Clause |
| firebase_app_check_web | 0.2.6+1 | BSD-3-Clause |
| firebase_auth | 6.7.0 | BSD-3-Clause |
| firebase_auth_platform_interface | 9.1.0 | BSD-3-Clause |
| firebase_auth_web | 6.3.0 | BSD-3-Clause |
| firebase_core | 4.15.0 | BSD-3-Clause |
| firebase_core_platform_interface | 8.1.1 | BSD-3-Clause |
| firebase_core_web | 3.12.0 | BSD-3-Clause |
| firebase_database | 12.6.0 | BSD-3-Clause |
| firebase_database_platform_interface | 0.4.0+7 | BSD-3-Clause |
| firebase_database_web | 0.2.7+14 | BSD-3-Clause |
| firebase_messaging | 16.7.0 | BSD-3-Clause |
| firebase_messaging_platform_interface | 4.10.0 | BSD-3-Clause |
| firebase_messaging_web | 4.2.5 | BSD-3-Clause |
| fixnum | 1.1.1 | BSD-3-Clause |
| flutter_jailbreak_detection | 1.10.0 | BSD-3-Clause |
| flutter_local_notifications | 22.3.1 | BSD-3-Clause |
| flutter_local_notifications_linux | 8.0.1 | BSD-3-Clause |
| flutter_local_notifications_platform_interface | 12.2.0 | BSD-3-Clause |
| flutter_local_notifications_web | 1.0.0 | BSD-3-Clause |
| flutter_local_notifications_windows | 3.1.1 | BSD-3-Clause |
| flutter_plugin_android_lifecycle | 2.0.35 | BSD-3-Clause |
| flutter_secure_storage | 11.2.0 | BSD-3-Clause |
| flutter_secure_storage_darwin | 0.4.3 | BSD-3-Clause |
| flutter_secure_storage_linux | 3.0.3 | BSD-3-Clause |
| flutter_secure_storage_platform_interface | 2.1.1 | BSD-3-Clause |
| flutter_secure_storage_web | 2.1.1 | BSD-3-Clause |
| flutter_secure_storage_windows | 4.2.2 | BSD-3-Clause |
| freerasp | 8.2.2 | MIT |
| geoclue | 0.1.1 | MPL-2.0 |
| geolocator | 14.0.3 | MIT |
| geolocator_android | 5.0.3 | MIT |
| geolocator_apple | 2.3.14 | MIT |
| geolocator_linux | 0.2.6 | MIT |
| geolocator_platform_interface | 4.3.0 | MIT |
| geolocator_web | 4.1.4 | MIT |
| geolocator_windows | 0.2.5 | MIT |
| get | 4.7.3 | MIT |
| get_storage | 2.1.1 | MIT |
| google_identity_services_web | 0.3.3+1 | BSD-3-Clause |
| google_maps | 8.3.0 | Apache-2.0 |
| google_maps_flutter | 2.18.1 | BSD-3-Clause |
| google_maps_flutter_android | 2.19.13 | BSD-3-Clause |
| google_maps_flutter_ios | 2.18.6 | BSD-3-Clause |
| google_maps_flutter_platform_interface | 2.17.0 | BSD-3-Clause |
| google_maps_flutter_web | 0.6.3+1 | BSD-3-Clause and MIT |
| google_sign_in | 7.2.0 | BSD-3-Clause |
| google_sign_in_android | 7.2.17 | BSD-3-Clause |
| google_sign_in_ios | 6.3.5 | BSD-3-Clause |
| google_sign_in_platform_interface | 3.1.0 | BSD-3-Clause |
| google_sign_in_web | 1.1.3 | BSD-3-Clause |
| gsettings | 0.2.8 | MPL-2.0 |
| hooks | 2.0.2 | BSD-3-Clause |
| html | 0.15.7 | MIT |
| http | 1.6.0 | BSD-3-Clause |
| http_parser | 4.1.2 | BSD-3-Clause |
| image_picker | 1.2.3 | BSD-3-Clause and Apache-2.0 |
| image_picker_android | 0.8.13+23 | BSD-3-Clause and Apache-2.0 |
| image_picker_for_web | 3.1.1 | BSD-3-Clause |
| image_picker_ios | 0.8.13+7 | BSD-3-Clause and Apache-2.0 |
| image_picker_linux | 0.2.2 | BSD-3-Clause |
| image_picker_macos | 0.2.2+1 | BSD-3-Clause |
| image_picker_platform_interface | 2.11.1 | BSD-3-Clause |
| image_picker_windows | 0.2.2 | BSD-3-Clause |
| intl | 0.20.2 | BSD-3-Clause |
| jni | 1.0.3 | BSD-3-Clause |
| jni_flutter | 1.0.3 | BSD-3-Clause |
| jni_util | 1.0.0 | BSD-3-Clause |
| json_annotation | 4.12.0 | BSD-3-Clause |
| logging | 1.3.0 | BSD-3-Clause |
| material_color_utilities | 0.13.0 | Apache-2.0 |
| meta | 1.18.0 | BSD-3-Clause |
| mime | 2.1.0 | BSD-3-Clause |
| objective_c | 9.5.0 | BSD-3-Clause |
| package_config | 3.0.0 | BSD-3-Clause |
| package_info_plus | 10.2.1 | BSD-3-Clause |
| package_info_plus_platform_interface | 4.1.0 | BSD-3-Clause |
| path | 1.9.1 | BSD-3-Clause |
| path_provider | 2.1.6 | BSD-3-Clause |
| path_provider_android | 2.3.1 | BSD-3-Clause |
| path_provider_foundation | 2.6.0 | BSD-3-Clause |
| path_provider_linux | 2.2.2 | BSD-3-Clause |
| path_provider_platform_interface | 2.1.3 | BSD-3-Clause |
| path_provider_windows | 2.3.0 | BSD-3-Clause |
| petitparser | 7.0.2 | MIT |
| platform | 3.2.0 | BSD-3-Clause |
| plugin_platform_interface | 2.1.8 | BSD-3-Clause |
| pub_semver | 2.2.1 | BSD-3-Clause |
| record_use | 0.6.0 | BSD-3-Clause |
| sanitize_html | 2.2.0 | Apache-2.0 |
| sign_in_with_apple | 8.2.0 | MIT |
| sign_in_with_apple_platform_interface | 2.0.0 | MIT |
| sign_in_with_apple_web | 3.0.0 | MIT |
| source_span | 1.10.2 | BSD-3-Clause |
| stream_transform | 2.1.2 | BSD-3-Clause |
| string_scanner | 1.4.1 | BSD-3-Clause |
| term_glyph | 1.2.2 | BSD-3-Clause |
| timezone | 0.11.1 | BSD-2-Clause |
| typed_data | 1.4.0 | BSD-3-Clause |
| url_launcher | 6.3.2 | BSD-3-Clause |
| url_launcher_android | 6.3.33 | BSD-3-Clause |
| url_launcher_ios | 6.4.2 | BSD-3-Clause |
| url_launcher_linux | 3.2.3 | BSD-3-Clause |
| url_launcher_macos | 3.2.6 | BSD-3-Clause |
| url_launcher_platform_interface | 2.3.2 | BSD-3-Clause |
| url_launcher_web | 2.4.3 | BSD-3-Clause |
| url_launcher_windows | 3.1.6 | BSD-3-Clause |
| uuid | 4.6.0 | MIT |
| vector_math | 2.2.0 | BSD-3-Clause |
| web | 1.1.1 | BSD-3-Clause |
| webview_flutter | 4.14.1 | BSD-3-Clause |
| webview_flutter_android | 4.14.1 | BSD-3-Clause |
| webview_flutter_platform_interface | 2.15.1 | BSD-3-Clause |
| webview_flutter_wkwebview | 3.26.1 | BSD-3-Clause |
| win32 | 6.4.0 | BSD-3-Clause |
| xdg_directories | 1.1.0 | BSD-3-Clause |
| xml | 7.0.1 | MIT |
| yaml | 3.1.4 | MIT |
