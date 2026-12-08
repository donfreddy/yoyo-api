# Troubleshooting & FAQ

Most problems come from a missing setting or a mismatched tool version, and the error message usually names it.

## Before anything else

- **Backend:** read the newest entry in `storage/logs/laravel.log`, and run `php artisan optimize` after every `.env` change. Keep the scheduler and the queue worker running ([Scheduler and queue worker](#deployment-4-scheduler-and-queue-worker)).
- **Apps:** run `flutter doctor` and fix what it reports, then start clean in the app's folder:

  ```bash
  flutter clean
  flutter pub get
  ```

## Where to find the fix

| Problem | Where to look |
|---|---|
| The installer, the admin panel or the API shows an error; rides, sign-in codes, emails or payments don't work | [Deployment → Troubleshooting](#deployment-7-troubleshooting) |
| `flutter doctor` reports a problem | [Mobile app setup → 15.1 flutter doctor](#mobile-setup-151-flutter-doctor) |
| `flutter pub get` fails, or the editor can't find a package | [15.2 flutter pub get](#mobile-setup-152-flutter-pub-get) |
| An Android build fails: SDK licences, downloads, a Firebase file, Java, Gradle or memory | [15.3 Android build](#mobile-setup-153-android-build) |
| An iOS build fails: CocoaPods, a missing module, a Firebase file or Xcode | [15.4 iOS build and CocoaPods](#mobile-setup-154-ios-build-and-cocoapods) |
| Xcode asks for a team or a signing certificate | [15.5 iOS signing](#mobile-setup-155-ios-signing) |
| Push notifications or live ride updates don't work | [15.6 Firebase](#mobile-setup-156-firebase) |
| Live updates stop, or Firebase sign-in codes fail, after you enforce App Check | [10.3 App Check](#mobile-setup-103-app-check) |
| App Check shows your release builds as unverified, or the app prints `App Check not started` | [15.6 Firebase](#mobile-setup-156-firebase) |
| An app can't reach the backend | [15.7 Backend connection](#mobile-setup-157-backend-connection) |
| The map has no streets, or the position doesn't show | [15.8 Maps and location](#mobile-setup-158-maps-and-location) |
| Places read **Address not available**, or search finds nothing | [Deployment → Troubleshooting](#deployment-7-troubleshooting) (the server Maps key) |
| No-show reports, fixed zone fares, phone bookings or scored dispatch don't behave as expected | [Admin panel](#backend-admin-panel), [Booking & dispatch](#backend-booking-dispatch) and [Deployment → Troubleshooting](#deployment-7-troubleshooting) |
| A release build isn't signed with your upload key | [13.5 Create key.properties](#mobile-setup-135-create-keyproperties) |

## FAQ

**Which phones do the apps run on?**\
Android 7.0 (API 24) or newer, and iPhones with iOS 15.0 or newer, in portrait. Building the iOS apps needs a Mac with Xcode.

**What does the server need?**\
PHP 8.4.1 or newer and MySQL 8+ or MariaDB 10.4+, plus a cron entry and a queue worker; installing also needs Composer 2 and Node.js 20.19+, on the server or on your computer ([Requirements](#backend-requirements)). A VPS and cPanel shared hosting both work; on shared hosting, you run Composer and npm on your computer, upload the folder, and the web installer at `/install` sets up the database and settings ([Shared hosting](#deployment-3-shared-hosting-cpanel)).

**Can I try everything before I have SMS or payment keys?**\
Yes. Demo mode adds demo riders and drivers, a fixed sign-in code and a Demo payment gateway ([Local testing and demo mode](#backend-local-testing-and-demo-mode), [Demo credentials](#backend-demo-credentials)). Switch it off before going live.

**Do the apps need Firebase?**\
No, they build and run without it, and ask the backend for ride updates every few seconds. Add your two Firebase files for push notifications and instant ride updates; Google sign-in and Firebase phone sign-in codes need them too ([10. Firebase Configuration](#mobile-setup-10-firebase-configuration)).

**What is App Check, and do I need it?**\
It's optional extra protection. The database rules already let each rider and driver read only their own rides and offers ([Firebase](#deployment-firebase-push-notifications-and-live-tracking)); App Check also makes Firebase refuse requests that don't come from your genuine apps, using Play Integrity on Android and App Attest on iOS. Both apps turn it on, but nothing is blocked until you enforce it in the Firebase console, once your store builds show up as verified ([10.3 App Check](#mobile-setup-103-app-check)).

**Will App Check block my debug builds?**\
Only after you enforce it. Then each debug build needs a debug token registered in the Firebase console and passed with `--dart-define=APP_CHECK_DEBUG_TOKEN=…`. A build App Check refuses still signs in to your backend and polls for ride updates; only Firebase phone sign-in codes stop working ([10.3 App Check](#mobile-setup-103-app-check)).

**How do the apps find my backend?**\
Pass its address to every run and build: `--dart-define=API_BASE_URL=https://your-domain.com`. Release builds need `https://` ([9. API Configuration](#mobile-setup-9-api-configuration)).

**Which payment methods are there?**\
Cash, wallet, card (through Stripe) and pay online (through Stripe, Razorpay, PayPal, Flutterwave or, with taka as the currency, bKash). You switch them on and enter the gateway keys in the admin panel ([Payment gateways](#deployment-payment-gateways)).

**Which maps does RideX use?**\
Google Maps. Each app needs a Maps SDK key, and the backend a server key for place search and routes ([Google Maps](#deployment-google-maps)).

**Can I rebrand without building the apps again?**\
The names, colours, logo, currency and languages inside the apps come from **Admin → Settings**, so they change without a new build ([White-labeling](#backend-white-labeling)). The name under the icon, the icon, the splash screen and the package name are built into the apps ([11. App Configuration](#mobile-setup-11-app-configuration)).

**Which languages are included?**\
English, Arabic (right-to-left), Spanish, French and Bengali, in both apps, API messages, notifications and emails ([Adding a language](#backend-adding-a-language)).

**Can both apps use the same upload keystore?**\
Yes. Each app's `android/key.properties` can point to the same keystore ([13.4 Create an upload keystore](#mobile-setup-134-create-an-upload-keystore)).

**How do I install an update?**\
Follow [Updating](#deployment-6-updating): it keeps your `.env` and `storage/`, then runs the new migrations. For 1.0.1, see [Upgrading from 1.0.0 to 1.0.1](#deployment-upgrading-from-100-to-101).

**Does 1.0.1 charge anything new by default?**\
No. The rider no-show fee stays the fare plan's cancellation fee as before, the driver no-show penalty is 0, there are no fixed zone fares until you add them, and dispatch keeps its nearest-first order ([Upgrading from 1.0.0 to 1.0.1](#deployment-upgrading-from-100-to-101)).

**Do my 1.0.0 apps still work with a 1.0.1 server?**\
Yes. The API only gained fields. Publish the 1.0.1 apps to give riders and drivers the new options (people and bags, no-show reports and disputes).

**Why does a driver on Android get no location after declining Google's "Location Accuracy" prompt?**\
Since 1.0.1 they do: the apps fall back to the phone's own GPS. On older builds, the driver had to accept the prompt or turn on Location Accuracy in the phone's location settings.
