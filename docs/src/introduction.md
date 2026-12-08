# Introduction

RideX is a white-label ride-hailing platform: a Laravel backend with an admin panel, a Flutter **Rider** app and a Flutter **Driver** app. Riders book and pay for trips; drivers go online, accept offers and earn; you run the platform from the admin panel.

This documentation is also online, always in its latest version, at [shamimcse1.github.io/ridex-docs](https://shamimcse1.github.io/ridex-docs/).

**Version 1.0.1** adds people and bags, no-show handling, fixed zone fares, phone bookings, smarter dispatch, bKash payments and steadier apps on weak connections. If you run 1.0.0, follow [Upgrading from 1.0.0 to 1.0.1](#deployment-upgrading-from-100-to-101).

## What's in the package

| Folder | What it is |
|---|---|
| `ridex_backend/` | REST API, admin panel and web installer (Laravel 12, PHP 8.4.1+) |
| `ridex_rider/` | Rider app (Flutter, Android and iOS) |
| `ridex_driver/` | Driver app (Flutter, Android and iOS) |
| `packages/ridex_core/` in each app | Code shared by both apps: an identical copy inside each app ([Shared app code](#core)) |
| `Documentation/` | This documentation, its screenshots (`assets/`) and the Postman collection of the API (`api/`) |

The backend comes without the folders Composer and npm create (`vendor/` and `public/build/`). The first setup step adds them.

## Setup order

1. **Backend.** In `ridex_backend/`, run `composer install --no-dev --optimize-autoloader` and `npm ci && npm run build` (on your computer if your host has no terminal). Then upload it, point the web server at its `public/` folder and open `/install`, or use the terminal steps. See [Backend](#backend) and [Deployment](#deployment).
2. **Admin panel.** Sign in, then set your branding, zones, vehicle types and fares ([First-time setup](#backend-first-time-setup)).
3. **Keys.** Add your Google Maps, Firebase, Twilio and payment gateway keys ([Third-party services](#deployment-5-third-party-services)).
4. **Apps.** Set the backend URL, Maps keys and Firebase files, then build both apps ([Mobile app setup](#mobile-setup)).
5. **Go live.** Work through the [going live checklist](#backend-going-live-checklist). Once your apps are in the stores, enforce Firebase App Check so only your genuine apps can use the live-tracking database and Firebase sign-in ([Firebase App Check](#deployment-firebase-app-check-optional)).

## Requirements

- **Server:** PHP 8.4.1+, MySQL 8+ or MariaDB 10.4+, a cron job and a queue worker. To install, Composer 2 and Node.js 20.19+ or 22.12+ (with npm), on the server or on your computer: they add the PHP packages and build the admin panel's CSS and JS.
- **Apps:** Flutter 3.44+ (Dart 3.12+), with Android Studio for Android and Xcode for iOS. They run on Android 7.0 (API 24) or newer, built for API 36, and on iOS 15.0 or newer ([details](#mobile-setup-2-requirements)).
- **Accounts:** Google Cloud (Maps), Twilio for sign-in codes (or Firebase Phone Auth), and a payment gateway for card or online payments (cash and wallet payments need no gateway). Firebase is optional: it adds push notifications and instant ride updates. To publish the apps: Google Play Console and a paid Apple Developer account, which Firebase App Check also uses for Play Integrity and App Attest.
