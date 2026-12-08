# Mobile app setup

This guide takes you from a fresh computer to store-ready builds of both RideX apps: **RideX Rider** (`ridex_rider/`) and **RideX Driver** (`ridex_driver/`). Both apps are set up the same way. Where they differ, the guide says so. Do every step once for each app.

> Set up the backend first ([Backend & admin panel](#backend), [Deployment](#deployment)). The apps load their branding, languages and settings from it, so they stop at the splash screen until they can reach it.

## 1. Introduction

### 1.1 What you will do

1. Install Flutter, Android Studio and, on a Mac, Xcode (sections 2, 3, 5 and 7).
2. Open the apps, install their packages and add your configuration files (sections 4, 6 and 8).
3. Point the apps at your backend and connect them to Firebase (sections 9 and 10).
4. Put your own name, package name, icon and colours on them (section 11).
5. Run them on emulators, simulators and phones (section 12).
6. Build signed releases for Google Play and the App Store (sections 13 and 14).
7. Once the store builds are out, enforce Firebase App Check, set up in section 10.3, so only your genuine apps can use Firebase.

### 1.2 The two apps

| | RideX Rider | RideX Driver |
|---|---|---|
| Folder | `ridex_rider/` | `ridex_driver/` |
| Android package name and iOS bundle ID | `com.codercampapp.ridex.rider` | `com.codercampapp.ridex.driver` |
| Name under the icon | RideX | RideX Driver |
| Icon and splash colour | `#0F9D58` (green) | `#111827` (dark grey) |
| Location | While the app is open | Also while the app is in the background, as long as the driver is online |

Each app contains an identical copy of the code they share, in `packages/ridex_core/` ([Shared app code](#core)).

> **Choose your own package name and bundle ID before you register the apps in Firebase** ([11.2](#mobile-setup-112-package-name-and-bundle-id)). Firebase's configuration files belong to one package name and bundle ID, so changing them later means downloading new files.

### 1.3 Conventions

- Run commands from the app's folder (`ridex_rider/` or `ridex_driver/`) unless a step says otherwise.
- Commands are for macOS and Linux. Windows versions follow where they differ. Everything iOS needs a Mac.
- Replace the placeholders, such as `https://your-domain.com`, `YOUR_ANDROID_MAPS_KEY` and `com.yourcompany.taxi`, with your own values.
- "Tested" means the version this guide was checked with.
- Steps that change a file show it in both apps: the Rider app first, then the Driver app.

## 2. Requirements

### 2.1 Software

| Tool | Version | Notes |
|---|---|---|
| Flutter SDK | 3.44 or newer, stable channel (tested: 3.44.4) | The apps need Dart 3.12.2 or newer (`sdk: ^3.12.2` in `pubspec.yaml`), which comes with Flutter 3.44.4. |
| Dart | 3.12.2 or newer | Included with Flutter. |
| Android Studio | Current stable (tested: 2026.1) | With the Flutter and Dart plugins. |
| JDK | 17 or newer (tested: 17.0.18) | The JDK bundled with Android Studio works. The apps compile for Java 17. |
| Android SDK | Android 16 (API 36) platform, Platform-Tools, Command-line Tools, Emulator | The apps compile against and target API 36. Gradle downloads the build tools and NDK 28.2.13676358 by itself once the SDK licences are accepted. |
| Gradle, Android Gradle Plugin, Kotlin | Included (Gradle 9.1.0, AGP 9.0.1, Kotlin 2.3.20) | Nothing to install: the Gradle wrapper downloads them. |
| Xcode (Mac only) | Current release (tested: 27.0) | Apple only accepts App Store uploads built with a recent Xcode. |
| CocoaPods (Mac only) | 1.16 or newer (tested: 1.16.2) | Installs the iOS parts of the Flutter plugins. |
| VS Code (optional) | Any recent version | With the Flutter extension, if you prefer it to Android Studio. |

### 2.2 Supported phones

| | Minimum | Built for |
|---|---|---|
| Android | Android 7.0 (API 24) | Android 16 (API 36) |
| iOS | iOS 15.0 | iPhone only, portrait |

Once you enforce App Check (10.3), Android phones need Google Play for its Play Integrity check. Phones without it still work, but poll for ride updates and can't use Firebase phone sign-in codes. Every supported iPhone can use App Attest.

### 2.3 Accounts

| Account | What for |
|---|---|
| Firebase | Push notifications, instant ride updates and offers, Google sign-in and Firebase phone sign-in codes. Optional: without it, the apps still build and run, and ask the backend for updates every few seconds. |
| Google Cloud, with billing | The Maps SDK keys the apps show maps with (and the backend's server key). |
| Apple Developer Program (paid) | Push notifications, Sign in with Apple, App Attest for App Check, and App Store releases. A free Apple ID can run the app on your own iPhone. |
| Google Play Console | Publishing the Android apps, and Play Integrity for App Check. |

### 2.4 Computer and backend

- A Mac for iOS. Android works on macOS, Windows and Linux.
- 16 GB of RAM is recommended: the Android build may use up to 8 GB (`org.gradle.jvmargs=-Xmx8G` in `android/gradle.properties`).
- A RideX backend the phone or emulator can reach (section 9). For testing on your computer, the backend's `php artisan serve` on port 8000 is enough.

## 3. Flutter Installation

### 3.1 Install the Flutter SDK

1. Open the Flutter install page, <https://docs.flutter.dev/install>, choose your operating system, and follow its steps to download the SDK from the **stable** channel.
2. Unpack it to a folder whose path has no spaces and needs no administrator rights, for example `~/development/flutter` (macOS, Linux) or `C:\src\flutter` (Windows).
3. Add Flutter's `bin` folder to your `PATH`:

   - **macOS (zsh):**

     ```bash
     echo 'export PATH="$HOME/development/flutter/bin:$PATH"' >> ~/.zshrc
     source ~/.zshrc
     ```

   - **Linux (bash):**

     ```bash
     echo 'export PATH="$HOME/development/flutter/bin:$PATH"' >> ~/.bashrc
     source ~/.bashrc
     ```

   - **Windows:** open Start, search for **environment variables**, choose **Edit environment variables for your account**, select **Path**, click **Edit → New**, enter `C:\src\flutter\bin` and click **OK**. Then open a new terminal.

4. Check that the terminal finds Flutter:

   ```bash
   flutter --version
   ```

   On the tested computer this prints:

   ```text
   Flutter 3.44.4 • channel stable • https://github.com/flutter/flutter.git
   Framework • revision ad70ec4617 (3 months ago) • 2026-06-24 11:07:06 -0700
   Engine • hash 700aebeca4c0e610f109a3979ee3e71b69d666bc (revision a10d8ac38d) (3 months ago) • 2026-06-23 23:09:55.000Z
   Tools • Dart 3.12.2 • DevTools 2.57.0
   ```

### 3.2 Use the tested Flutter version (optional)

A newer stable Flutter usually works, but 3.44.4 is the version the apps were built and tested with. The Flutter SDK is a Git repository, so you can switch to that release:

```bash
cd ~/development/flutter
git fetch --tags
git checkout 3.44.4
flutter --version
```

To go back to the newest stable release later, run `git checkout stable` and then `flutter upgrade`.

### 3.3 Check your setup with flutter doctor

```bash
flutter doctor
```

`flutter doctor` checks Flutter, the Android tools, Xcode and the connected devices. Real output from a Mac where the Android SDK licences haven't been accepted yet:

```text
Doctor summary (to see all details, run flutter doctor -v):
[✓] Flutter (Channel stable, 3.44.4, on macOS 27.0.1 26A434 darwin-arm64, locale en-US)
[!] Android toolchain - develop for Android devices (Android SDK version 37.0.0)
    ✗ Android license status unknown.
      Run `flutter doctor --android-licenses` to accept the SDK licenses.
      See https://flutter.dev/to/macos-android-setup for more details.
[✓] Xcode - develop for iOS and macOS (Xcode 27.0)
[✓] Chrome - develop for the web
[✓] Connected device (7 available)
[✓] Network resources

! Doctor found issues in 1 category.
```

What each line needs:

| Line | When it's not ✓ |
|---|---|
| Flutter | Fix your `PATH` (3.1). |
| Android toolchain | Install the SDK packages and accept the licences (5.3). `Android license status unknown` means the Command-line Tools are missing or the licences haven't been accepted. |
| Xcode (Mac only) | Install Xcode and CocoaPods (7.1, 7.2). |
| Connected device | Start an emulator or simulator, or connect a phone (12.1, 12.2). |
| Chrome, Network resources | Chrome doesn't matter: the apps are for Android and iOS only. Network resources needs internet access. |

Run `flutter doctor -v` for the details of every line, such as where the Android SDK and the JDK are.

## 4. Project Setup

### 4.1 Unpack the package

Unpack the ZIP file you downloaded from CodeCanyon:

```text
RideX/
├── ridex_backend/     REST API, admin panel and web installer (Laravel)
├── ridex_rider/       Rider app (Flutter)
├── ridex_driver/      Driver app (Flutter)
├── Documentation/     This documentation
└── README.txt
```

Each app folder is a complete Flutter project:

```text
ridex_rider/
├── lib/                 The app's own code: main.dart, config/, features/, localization/
├── packages/ridex_core/ Code shared with the other app (an identical copy in both apps)
├── assets/branding/     App icon and splash screen images
├── android/             Android project (Gradle)
├── ios/                 iOS project (Xcode and CocoaPods)
├── test/                Tests
├── pubspec.yaml         Packages, version number, icon and splash screen settings
└── pubspec.lock         The exact package versions the app was tested with
```

### 4.2 Open the project

- **Android Studio:** **File → Open**, select the `ridex_rider` folder itself (not `RideX/` and not `android/`) and click **Open**. When asked, click **Trust Project**. Open `ridex_driver` the same way, in a second window.
- **VS Code:** **File → Open Folder** and select `ridex_rider`.

### 4.3 Tell the IDE where Flutter is

In Android Studio, open **Settings** (on macOS: **Android Studio → Settings**), then **Languages & Frameworks → Flutter**, and set **Flutter SDK path** to your Flutter folder, for example `~/development/flutter`. The Dart SDK is found from it.

![Android Studio → Settings → Languages & Frameworks → Flutter: the Flutter SDK path](docs/assets/screenshots/mobile/03-android-studio-flutter-sdk.png)

VS Code finds Flutter on your `PATH`. If it doesn't, open the Command Palette and run **Flutter: Change SDK**.

### 4.4 Install the packages

```bash
flutter pub get
```

Real output (shortened):

```text
Resolving dependencies...
Downloading packages...
  cli_util 0.4.2 (0.6.0 available)
  clock 1.1.2 (1.1.3 available)
  …
Got dependencies!
30 packages have newer versions incompatible with dependency constraints.
Try `flutter pub outdated` for more information.
```

The "newer versions" lines are normal: `pubspec.lock` keeps the versions the apps were tested with. Don't run `flutter pub upgrade --major-versions`; it replaces them with untested ones.

`flutter pub get` also writes two files that belong to your computer and aren't shipped: `android/local.properties` (where Flutter is) and `ios/Flutter/Generated.xcconfig`. Android Studio runs it for you when it shows a **Pub get** banner.

### 4.5 Add your configuration files

| File | Create it from | What goes in it | Section | Without it |
|---|---|---|---|---|
| `android/app/google-services.json` | The Firebase console | Android Firebase configuration | [10.1](#mobile-setup-101-android-firebase-setup) | No push notifications, and ride updates come every few seconds instead of instantly |
| `ios/Runner/GoogleService-Info.plist` | The Firebase console | iOS Firebase configuration | [10.2](#mobile-setup-102-ios-firebase-setup) | No push notifications, and ride updates come every few seconds instead of instantly |
| `android/secrets.properties` | `android/secrets.properties.example` | `MAPS_API_KEY` for Android | [6.2](#mobile-setup-62-google-maps-key-for-android) | The map shows no streets |
| `ios/Flutter/Secrets.xcconfig` | `ios/Flutter/Secrets.xcconfig.example` | `MAPS_API_KEY` for iOS, plus optional sign-in values | [8.2](#mobile-setup-82-google-maps-key-for-ios) | The map shows no streets |
| `android/key.properties` | `android/key.properties.example` | Your upload keystore | [13.5](#mobile-setup-135-create-keyproperties) | Release builds use the debug key, which Google Play rejects |

Copy the two example files now:

```bash
cp android/secrets.properties.example android/secrets.properties
cp ios/Flutter/Secrets.xcconfig.example ios/Flutter/Secrets.xcconfig
```

Windows (PowerShell):

```powershell
Copy-Item android\secrets.properties.example android\secrets.properties
Copy-Item ios\Flutter\Secrets.xcconfig.example ios\Flutter\Secrets.xcconfig
```

These files are listed in `.gitignore`, so your keys never end up in Git. The backend address isn't kept in a file: you pass it to every run and build (section 9).

> The package doesn't include Firebase files, because they belong to your Firebase project. The apps build and run without them, so you can add Firebase later (section 10). Until then, the debug console prints `RideX: Firebase not configured (…); push and live updates are off.`, and the apps ask the backend for ride updates every few seconds.

### 4.6 Run the app

Once the backend is running and the Firebase files are in place, go to section 12.

## 5. Android Studio Setup

### 5.1 Install Android Studio

1. Download Android Studio from <https://developer.android.com/studio> and install it.
2. On the first launch, the setup wizard asks for the install type. Choose **Standard**, accept the licences and click **Finish**. The wizard installs the Android SDK, Platform-Tools, the Emulator and a system image.

### 5.2 Install the Flutter and Dart plugins

1. Open **Settings → Plugins → Marketplace**.
2. Search for **Flutter** and click **Install**. Android Studio installs the **Dart** plugin with it.
3. Click **Restart IDE**.

![Android Studio → Settings → Plugins: the Flutter plugin, which installs Dart too](docs/assets/screenshots/mobile/03-android-studio-flutter-plugin.png)

### 5.3 Install the Android SDK packages

Open **Settings → Languages & Frameworks → Android SDK** (or **Tools → SDK Manager**):

1. On the **SDK Platforms** tab, tick **Android 16.0 ("Baklava")**, which is API level 36, and click **Apply**.

   ![SDK Manager → SDK Platforms: Android 16.0 (API 36) installed](docs/assets/screenshots/mobile/04-android-sdk-platforms.png)

2. On the **SDK Tools** tab, tick these and click **Apply**:
   - **Android SDK Build-Tools**
   - **Android SDK Command-line Tools (latest)**, which `flutter doctor --android-licenses` needs
   - **Android Emulator**
   - **Android SDK Platform-Tools**
   - Optional: tick **Show Package Details** and choose **NDK (Side by side) → 28.2.13676358**. Otherwise Gradle downloads it during the first build.

   ![SDK Manager → SDK Tools: Build-Tools, Command-line Tools, Emulator and Platform-Tools](docs/assets/screenshots/mobile/04-android-sdk-tools.png)

3. Accept the SDK licences in a terminal, answering `y` to each:

   ```bash
   flutter doctor --android-licenses
   ```

### 5.4 Check the Android SDK location

The SDK Manager shows the SDK's folder at the top (**Android SDK Location**). The defaults are `~/Library/Android/sdk` on macOS, `%LOCALAPPDATA%\Android\Sdk` on Windows and `~/Android/Sdk` on Linux. Flutter finds the default folder by itself. If yours is elsewhere, tell Flutter:

```bash
flutter config --android-sdk /path/to/Android/sdk
```

`flutter doctor -v` shows the folder, the JDK and the licence status. Real output (home folder shortened to `~`):

```text
[!] Android toolchain - develop for Android devices (Android SDK version 37.0.0)
    • Android SDK at ~/Library/Android/sdk
    • Emulator version 37.1.11.0 (build_id 15917651) (CL:N/A)
    • Platform android-37.0, build-tools 37.0.0
    • Java binary at: ~/Library/Java/JavaVirtualMachines/corretto-17.0.18/Contents/Home/bin/java
      This JDK is specified in your Flutter configuration.
      To change the current JDK, run: `flutter config --jdk-dir="path/to/jdk"`.
    • Java version OpenJDK Runtime Environment Corretto-17.0.18.9.1 (build 17.0.18+9-LTS)
    ✗ Android license status unknown.
      Run `flutter doctor --android-licenses` to accept the SDK licenses.
      See https://flutter.dev/to/macos-android-setup for more details.
```

The `Platform` line names the newest platform installed; the apps need API 36 to be installed too. Flutter uses Android Studio's JDK unless you choose another with `flutter config --jdk-dir`.

### 5.5 Open the project

1. **File → Open**, select `ridex_rider` and click **Open**.
2. Wait until indexing finishes. If a banner asks to run **Pub get**, click it.
3. The **main.dart** run configuration appears in the toolbar.

Open the app folder, not its `android/` folder: Android Studio then treats it as a Flutter project.

### 5.6 Create an Android emulator

1. Open **View → Tool Windows → Device Manager** and click **+ → Create Virtual Device**.
2. Choose a phone, for example **Pixel 8** or **Medium Phone**, and click **Next**.
3. Choose a system image for **API 36** that includes **Google Play** or **Google APIs** (Google Maps and push notifications need Google Play services). Use `arm64-v8a` on an Apple silicon Mac and `x86_64` on Intel or AMD computers. Download it, then click **Next** and **Finish**.
4. Click ▶ next to the new device to start it.

![Android Studio → Device Manager: an emulator (Virtual) and a phone connected over USB (Physical)](docs/assets/screenshots/mobile/05-android-device-manager.png)

### 5.7 Connect an Android phone

1. On the phone, open **Settings → About phone** and tap **Build number** seven times. **Developer options** appears (under **Settings → System** on many phones).
2. In **Developer options**, turn on **USB debugging**.
3. Connect the phone by USB, unlock it and accept **Allow USB debugging?**.
4. Check that Flutter sees it: `flutter devices`.

A phone can't reach your computer's `localhost`. Section 9.3 explains how it reaches a backend on your computer.

### 5.8 Run the app from Android Studio

1. Choose the emulator or phone in the device menu of the toolbar.
2. Make sure **main.dart** is the selected run configuration.
3. Click **Run** ▶ (or **Debug**). The first build takes a few minutes.

![Android Studio toolbar: the device menu, the main.dart configuration and the Run button](docs/assets/screenshots/mobile/05-android-studio-run.png)

![RideX Rider on an Android emulator (Pixel 8, Android 16) right after installing: the sign-in screen has loaded its settings from the backend](docs/assets/screenshots/mobile/05-android-emulator.png)

## 6. Android Configuration

### 6.1 Where things are

| Setting | File | Default |
|---|---|---|
| Package name | `android/app/build.gradle.kts` → `namespace` and `applicationId` | `com.codercampapp.ridex.rider`, `com.codercampapp.ridex.driver` |
| Minimum, target and compile SDK | `android/app/build.gradle.kts` → `flutter.minSdkVersion`, `flutter.targetSdkVersion`, `flutter.compileSdkVersion` | 24, 36, 36 (Flutter's defaults) |
| NDK | `android/app/build.gradle.kts` → `flutter.ndkVersion` | 28.2.13676358 |
| Java | `android/app/build.gradle.kts` → `JavaVersion.VERSION_17` | Java 17 |
| Version name and code | `pubspec.yaml` → `version` | `1.0.1+2` (version name 1.0.1, version code 2) |
| Name under the icon | `android/app/src/main/AndroidManifest.xml` → `android:label` | RideX, RideX Driver |
| Maps key | `android/secrets.properties` → `MAPS_API_KEY` | Empty |
| Firebase | `android/app/google-services.json` | Not included |
| Release signing | `android/key.properties` | Not included (section 13) |
| Gradle memory | `android/gradle.properties` → `org.gradle.jvmargs` | `-Xmx8G …` |

### 6.2 Google Maps key for Android

1. In the [Google Cloud console](https://console.cloud.google.com), open your project (billing must be on), go to **APIs & Services → Library**, open **Maps SDK for Android** and click **Enable**.
2. Go to **APIs & Services → Credentials → Create credentials → API key**.
3. Restrict the key. Under **Application restrictions**, choose **Android apps** and add each app's package name with the SHA-1 fingerprints of your debug key, your upload key and Google Play's app signing key (section 13.8 shows how to get them). Under **API restrictions**, allow only **Maps SDK for Android**.
4. Paste the key into `android/secrets.properties` of each app:

   ```properties
   MAPS_API_KEY=YOUR_ANDROID_MAPS_KEY
   ```

   ![Rider app: your Maps key goes after MAPS_API_KEY= in android/secrets.properties, copied from the .example file in section 4.5](docs/assets/figures/mobile/rider/android-maps-key.png)

   ![Driver app: your Maps key goes after MAPS_API_KEY= in android/secrets.properties, copied from the .example file in section 4.5](docs/assets/figures/mobile/driver/android-maps-key.png)

The build copies the key into the app's manifest (`com.google.android.geo.API_KEY`), so no code changes are needed. Without a key the app still works, but the map has no streets. Place search and routes don't use this key: they go through the backend's server key ([Google Maps](#deployment-google-maps)).

### 6.3 Permissions

The manifests ask for:

- **Both apps:** `INTERNET`, `ACCESS_FINE_LOCATION`, `ACCESS_COARSE_LOCATION`.
- **Driver app, as well:** `FOREGROUND_SERVICE`, `FOREGROUND_SERVICE_LOCATION` and `POST_NOTIFICATIONS`. While a driver is online, a location foreground service keeps sending their position, with a "you are online" notification, so the app doesn't need the background location permission.

Flutter plugins add a few more when the app is built, such as notifications and network state. For the Google Play declaration the driver app needs, see section 13.10.

### 6.4 HTTP and HTTPS

- `android/app/src/main/res/xml/network_security_config.xml` applies to release builds: HTTPS only, trusting the phone's built-in certificate authorities only.
- `android/app/src/debug/res/xml/network_security_config.xml` lets debug builds use `http://`, for a backend on your computer.

So `http://10.0.2.2:8000` works while you develop, and release builds need `https://`.

## 7. Xcode Setup

Everything in this section needs a Mac.

### 7.1 Install Xcode

1. Install **Xcode** from the Mac App Store and open it once. Agree to the licence and, when asked, install the **iOS** platform. You can also add it later in **Xcode → Settings → Components**.
2. In a terminal, point the command-line tools at it and let it finish its setup:

   ```bash
   sudo xcode-select --switch /Applications/Xcode.app/Contents/Developer
   sudo xcodebuild -runFirstLaunch
   ```

3. `flutter doctor` should now show `[✓] Xcode - develop for iOS and macOS (Xcode 27.0)` (with your version).

### 7.2 Install CocoaPods

```bash
brew install cocoapods
```

If you don't use Homebrew, run `sudo gem install cocoapods` instead. Then check it:

```bash
pod --version
```

The tested computer prints `1.16.2`. If CocoaPods warns that your terminal must use UTF-8, add `export LANG=en_US.UTF-8` to `~/.zshrc` and open a new terminal.

### 7.3 Prepare the iOS project

`flutter run` and `flutter build` install the iOS plugins by themselves. Before you open the project in Xcode for the first time, install them yourself:

```bash
flutter pub get
cd ios
pod install
cd ..
```

Real output (end):

```text
Integrating client project
Pod installation complete! There are 18 dependencies from the Podfile and 45 total pods installed.
```

`pod install` also prints two warnings, about the Profile build configuration and about Firebase moving away from CocoaPods. Neither affects building or running the apps (section 15.4).

### 7.4 Open the workspace

```bash
open ios/Runner.xcworkspace
```

Always open `Runner.xcworkspace`, not `Runner.xcodeproj`: only the workspace includes the plugins.

In the project navigator, select **Runner** (the blue icon), then **TARGETS → Runner**. The **General** tab shows the display name, bundle identifier, version and minimum iOS version.

![Xcode: TARGETS → Runner → General, with the display name, bundle identifier, version and minimum deployment (iOS 15.0)](docs/assets/screenshots/mobile/06-xcode-project.png)

### 7.5 Add your Apple account

Open **Xcode → Settings → Accounts**, click **+** and sign in with your Apple ID. A free account can run the app on your own iPhone. Push notifications, Sign in with Apple and App Store releases need a paid Apple Developer Program membership.

### 7.6 Set the team and bundle identifier

1. Select **TARGETS → Runner** and open **Signing & Capabilities**.
2. Tick **Automatically manage signing**.
3. Choose your **Team**. The project comes with its author's team, which your account can't use, so this step is required.
4. Set **Bundle Identifier** to your own ID, for example `com.yourcompany.taxi` for the rider app and `com.yourcompany.taxi.driver` for the driver app.
5. Select **TARGETS → RunnerTests** and do the same, with your ID followed by `.RunnerTests`.

Xcode creates the signing certificate and the provisioning profile for you.

![Xcode → Signing & Capabilities: Automatically manage signing, the Team menu and the bundle identifier; until you pick a team, Xcode warns that signing needs one](docs/assets/screenshots/mobile/07-xcode-signing.png)

### 7.7 Add the capabilities

With a paid team, click **+ Capability** on the **Signing & Capabilities** tab and add:

- **Push Notifications**, for notifications sent through Firebase. Xcode creates `Runner/Runner.entitlements` for it.
- **Sign in with Apple**, only if you switch it on in the admin panel ([Sign in with Google and Apple](#deployment-sign-in-with-google-and-apple)).
- **App Attest**, for App Check (10.3). Then open `Runner/Runner.entitlements` and set **App Attest Environment** (`com.apple.developer.devicecheck.appattest-environment`) to `production`, because App Check doesn't accept tokens from Apple's development environment.

The background modes are already set in `Info.plist`: Remote notifications in both apps, plus Location updates in the driver app.

![Xcode: Push Notifications and Sign in with Apple added to the Runner target](docs/assets/screenshots/mobile/07-xcode-capabilities.png)

### 7.8 Deployment target

**General → Minimum Deployments** is **iOS 15.0**. The Podfile uses the same version (`platform :ios, '15.0'`) and raises the plugins to it after `pod install`. Don't lower it.

### 7.9 Run from Xcode

Choose a simulator in the run destination menu of the toolbar, then click **Run** (⌘R). Xcode builds with the settings of your last `flutter run` or `flutter build`, including the backend address. For everyday work, use `flutter run` (section 12.2) and keep Xcode for signing and archiving.

## 8. iOS Configuration

### 8.1 Where things are

| Setting | Where | Default |
|---|---|---|
| Bundle ID | Xcode → Runner → **Signing & Capabilities** (and RunnerTests) | `com.codercampapp.ridex.rider`, `com.codercampapp.ridex.driver` |
| Team | Same tab | The author's team: replace it |
| Name under the icon | `ios/Runner/Info.plist` → `CFBundleDisplayName` and `CFBundleName` | RideX, RideX Driver |
| Version and build number | `pubspec.yaml` → `version` (`Info.plist` reads `$(FLUTTER_BUILD_NAME)` and `$(FLUTTER_BUILD_NUMBER)`) | 1.0.1 (2) |
| Minimum iOS version | Xcode → **General**, and `ios/Podfile` | 15.0 |
| Maps key | `ios/Flutter/Secrets.xcconfig` → `MAPS_API_KEY` | Empty |
| Firebase | `ios/Runner/GoogleService-Info.plist` | Not included |
| Google Sign-In, Firebase phone sign-in | `ios/Flutter/Secrets.xcconfig` | Placeholders |
| Permission texts | `ios/Runner/Info.plist` → `NS…UsageDescription` | See 8.4 |
| Devices and orientation | Xcode → **General** | iPhone only, portrait |

### 8.2 Google Maps key for iOS

1. In the Google Cloud console, enable **Maps SDK for iOS** (**APIs & Services → Library**).
2. Create an API key (**APIs & Services → Credentials**). Under **Application restrictions**, choose **iOS apps** and add both bundle IDs. Under **API restrictions**, allow only **Maps SDK for iOS**.
3. Paste it into `ios/Flutter/Secrets.xcconfig` of each app:

   ```text
   MAPS_API_KEY=YOUR_IOS_MAPS_KEY
   ```

   ![Rider app: your Maps key goes after MAPS_API_KEY= in ios/Flutter/Secrets.xcconfig, copied from the .example file in section 4.5](docs/assets/figures/mobile/rider/ios-maps-key.png)

   ![Driver app: your Maps key goes after MAPS_API_KEY= in ios/Flutter/Secrets.xcconfig, copied from the .example file in section 4.5](docs/assets/figures/mobile/driver/ios-maps-key.png)

4. Stop the app and run it again. The key is built into `Info.plist` (as `GMSApiKey`), so a hot reload doesn't pick it up.

Without a key, the map has no streets and Xcode's console shows `RideX: MAPS_API_KEY missing - set it in ios/Flutter/Secrets.xcconfig; maps will not load.`

### 8.3 Sign-in values (optional)

Google Sign-In and Firebase phone sign-in need a few values in `ios/Flutter/Secrets.xcconfig`. Remove the `//` in front of the lines you use:

```text
GOOGLE_IOS_CLIENT_ID=YOUR_CLIENT_ID
GOOGLE_REVERSED_CLIENT_ID=YOUR_REVERSED_CLIENT_ID
FIREBASE_ENCODED_APP_ID=YOUR_ENCODED_APP_ID
```

![Rider app: the sign-in lines in ios/Flutter/Secrets.xcconfig; remove the // in front and add your value after =](docs/assets/figures/mobile/rider/ios-sign-in-values.png)

![Driver app: the sign-in lines in ios/Flutter/Secrets.xcconfig; remove the // in front and add your value after =](docs/assets/figures/mobile/driver/ios-sign-in-values.png)

| Value | Where to find it |
|---|---|
| `GOOGLE_IOS_CLIENT_ID` | `CLIENT_ID` in this app's `GoogleService-Info.plist`, after Google sign-in is enabled in Firebase |
| `GOOGLE_REVERSED_CLIENT_ID` | `REVERSED_CLIENT_ID` in the same file |
| `FIREBASE_ENCODED_APP_ID` | Firebase console → **Project settings** → your iOS app → **Encoded App ID**. Needed for Firebase phone sign-in without push notifications. |

`Info.plist` turns these values into URL schemes and `GIDClientID` by itself. Until you set them, `Debug.xcconfig` and `Release.xcconfig` supply harmless placeholders. The backend and Firebase steps for both sign-in methods are in [Sign-in codes with Firebase Phone Auth](#deployment-sign-in-codes-with-firebase-phone-auth-optional) and [Sign in with Google and Apple](#deployment-sign-in-with-google-and-apple).

### 8.4 Permissions and background modes

iOS shows these texts when the app asks for a permission. Rewrite them in `ios/Runner/Info.plist` to fit your service: App Review rejects texts that don't say why the app needs the permission.

| Key | RideX Rider | RideX Driver |
|---|---|---|
| `NSLocationWhenInUseUsageDescription` | Your location is used to set your pickup point and show nearby drivers. | Your location is shared with riders and dispatch while you are online. |
| `NSLocationAlwaysAndWhenInUseUsageDescription` | Not used | Keep sharing your location during trips even when the app is in the background. |
| `NSCameraUsageDescription` | Take a profile photo. | Take your profile photo and photos of your documents and vehicle. |
| `NSPhotoLibraryUsageDescription` | Choose a profile photo. | Choose your profile photo and photos of your documents and vehicle. |
| `UIBackgroundModes` | `remote-notification` | `location`, `remote-notification` |

![Rider app: the permission texts iOS shows, in ios/Runner/Info.plist](docs/assets/figures/mobile/rider/ios-permission-texts.png)

![Driver app: the permission texts iOS shows, in ios/Runner/Info.plist](docs/assets/figures/mobile/driver/ios-permission-texts.png)

### 8.5 HTTP and HTTPS

`Info.plist` sets `NSAppTransportSecurity → NSAllowsLocalNetworking` to `YES`, so debug builds on the simulator can reach a backend on your Mac over `http://`. Release builds only accept an `https://` address (section 9.5).

## 9. API Configuration

### 9.1 How the apps find the backend

The backend address is a build setting called `API_BASE_URL`, passed with `--dart-define` to every `flutter run` and `flutter build`. It isn't kept in a file. Both apps read it in `packages/ridex_core/lib/src/config/core_config.dart`:

```dart
static const String _definedBaseUrl = String.fromEnvironment('API_BASE_URL');

/// Local dev defaults: the iOS simulator shares the host network, the Android emulator reaches it via 10.0.2.2.
static String get apiBaseUrl {
  if (kReleaseMode && !Uri.parse(_definedBaseUrl).isScheme('https')) {
    throw StateError('API_BASE_URL must be an https:// address in release builds, e.g. --dart-define=API_BASE_URL=https://your-domain.com');
  }
  if (_definedBaseUrl.isNotEmpty) return _definedBaseUrl;
  return Platform.isAndroid ? 'http://10.0.2.2:8000' : 'http://127.0.0.1:8000';
}
```

Use your backend's address **without** `/api` at the end: the apps add `/api/v1` themselves.

```bash
flutter run --dart-define=API_BASE_URL=https://your-domain.com
```

### 9.2 Development defaults

When you don't pass `API_BASE_URL`, debug builds use a backend on the same computer:

| Where the app runs | Address used | The backend must run as |
|---|---|---|
| iOS simulator | `http://127.0.0.1:8000` | `php artisan serve --host=127.0.0.1 --port=8000` |
| Android emulator | `http://10.0.2.2:8000` (the emulator's name for your computer) | The same |

### 9.3 Phones

- **Android phone over USB:** forward the phone's port 8000 to your computer, then run with the address set to the phone's own `localhost`. Repeat `adb reverse` every time you reconnect the phone:

  ```bash
  adb reverse tcp:8000 tcp:8000
  flutter run --dart-define=API_BASE_URL=http://127.0.0.1:8000
  ```

- **iPhone:** point the app at a backend it can reach over the internet, such as your staging or production server: `--dart-define=API_BASE_URL=https://your-domain.com`.

### 9.4 Add the address to your IDE

- **Android Studio:** **Run → Edit Configurations…**, select **main.dart**, and enter `--dart-define=API_BASE_URL=https://your-domain.com` in **Additional run args**.

  ![Android Studio → Run → Edit Configurations → main.dart: the backend address in Additional run args (here the local address a phone on USB uses, 9.3)](docs/assets/screenshots/mobile/09-android-studio-run-args.png)

- **VS Code:** add the argument to `.vscode/launch.json`:

  ```json
  {
    "version": "0.2.0",
    "configurations": [
      {
        "name": "ridex_rider",
        "request": "launch",
        "type": "dart",
        "args": ["--dart-define=API_BASE_URL=https://your-domain.com"]
      }
    ]
  }
  ```

### 9.5 Release builds

Release builds must get an `https://` address. Without one, the app stops at launch with:

```text
API_BASE_URL must be an https:// address in release builds, e.g. --dart-define=API_BASE_URL=https://your-domain.com
```

Sections 13 and 14 include the address in every build command.

### 9.6 Check that the backend answers

Open `https://your-domain.com/api/v1/config` in a browser, on your computer or on the phone. The apps load this page on every launch. A working backend answers with JSON that starts like this (shortened):

```json
{
  "success": true,
  "data": {
    "branding": {
      "app_name": "RideX",
      "primary_color": "#0F9D58",
      "rider_app_name": "RideX",
      "driver_app_name": "RideX Driver"
    },
    "currency": { "code": "USD", "symbol": "$", "position": "left", "decimals": 2 },
    "localization": { … },
    "vehicle_types": [ … ],
    "settings": { … }
  }
}
```

When the app gets past the splash screen and shows the sign-in screen, like the Android screenshot in 5.8, it is talking to the backend.

### 9.7 Keys and sign-in

- **No API keys in the app** besides the Maps SDK keys (sections 6.2 and 8.2). Place search, routes, payments and texts go through the backend, which keeps its keys on the server.
- **Sign-in:** users sign in with their phone number and a code (or Google and Apple, if you switch them on). The backend then gives the app a token, so there's nothing to configure in the app.
- **For local testing,** switch on the backend's demo mode ([Local testing and demo mode](#backend-local-testing-and-demo-mode)) and use the [demo accounts](#backend-demo-credentials): rider `+1 5550000001` and driver `+1 5550000002`, both with code `123456`.
- **Optional build settings:** `API_CERT_PINS` ([Certificate pinning](#deployment-certificate-pinning-optional)), `APP_CHECK_DEBUG_TOKEN` for debug runs ([10.3 App Check](#mobile-setup-103-app-check)) and `RASP_WATCHER_EMAIL`, `RASP_ANDROID_SIGNING_HASHES`, `RASP_IOS_TEAM_ID` ([Device security checks](#deployment-device-security-checks-optional)) are passed with `--dart-define` too.

## 10. Firebase Configuration

The apps use these Firebase services:

| Service | What for |
|---|---|
| Cloud Messaging (FCM) | Push notifications |
| Realtime Database | Live ride updates, driver positions and instant ride offers. Without it, the apps ask the backend for updates every few seconds instead. |
| Authentication | Signs the apps in to the Realtime Database with tokens from the backend. Optionally sends sign-in codes (Firebase Phone Auth) and runs Google sign-in. |
| App Check (optional) | Lets the Realtime Database and Authentication accept requests only from your genuine apps, once you enforce it ([10.3](#mobile-setup-103-app-check)). |

One Firebase project serves everything: four app registrations (Rider and Driver, each on Android and iOS) and the backend.

Firebase is optional. Without its files, the apps still build and run: they ask the backend for ride updates every few seconds, notifications appear only in the in-app inbox, and Google sign-in and Firebase phone sign-in codes are unavailable. Adding the files later needs no code changes.

### Create the Firebase project

1. Open the [Firebase console](https://console.firebase.google.com), click **Create a project** and give it a name. Google Analytics isn't used by RideX, so you can leave it off.

   ![Firebase console: creating the project](docs/assets/screenshots/mobile/10-firebase-create-project.png)

2. Set up the parts the backend needs: the Realtime Database, Authentication, and the service account key you upload in the admin panel, after which you press **Deploy rules**. Follow [Firebase (push notifications and live tracking)](#deployment-firebase-push-notifications-and-live-tracking) in the deployment guide.

### 10.1 Android Firebase Setup

Do this once for the Rider app and once for the Driver app.

1. In the project overview, click **Add app** and choose **Android**.
2. Enter the **Android package name** exactly as `applicationId` in `android/app/build.gradle.kts`: `com.codercampapp.ridex.rider`, `com.codercampapp.ridex.driver`, or your own (section 11.2).
3. Enter an **App nickname**, such as *Rider Android*. The **Debug signing certificate SHA-1** is only needed for Google sign-in and Firebase phone sign-in, and you can add it later (section 13.8).
4. Click **Register app**.

   ![Firebase console → Add app → Android: type your package name exactly as applicationId; the one in this picture is only an example](docs/assets/screenshots/mobile/10-firebase-android-app.png)

5. Click **Download google-services.json**.

   ![Firebase console → Project settings → Your apps: google-services.json, which you can download here again at any time](docs/assets/screenshots/mobile/10-firebase-google-services-json.png)

6. Put the file in the app's `android/app/` folder: `ridex_rider/android/app/google-services.json` for the rider app, and the driver's file in `ridex_driver/android/app/`.

   ![Rider app: google-services.json goes in android/app/](docs/assets/figures/mobile/rider/android-firebase-file.png)

   ![Driver app: google-services.json goes in android/app/](docs/assets/figures/mobile/driver/android-firebase-file.png)

7. Skip the console's remaining steps, which add the Firebase SDK and plugin: the project already has them. `android/settings.gradle.kts` declares the Google services plugin (`com.google.gms.google-services` 4.4.4) and `android/app/build.gradle.kts` applies it. The `googleServices` block at the end of that file turns a missing file into a warning, which is how the app builds without Firebase.
8. Build and run the app (section 12.1). If the package name in the file doesn't match, the build stops with:

   ```text
   No matching client found for package name 'com.codercampapp.ridex.rider' in …/android/app/google-services.json
   ```

### 10.2 iOS Firebase Setup

Do this once for the Rider app and once for the Driver app.

1. In the project overview, click **Add app** and choose **iOS+** (Apple).
2. Enter the **Apple bundle ID** exactly as in Xcode: `com.codercampapp.ridex.rider`, `com.codercampapp.ridex.driver`, or your own. The **App nickname** and **App Store ID** are optional.
3. Click **Register app**, then **Download GoogleService-Info.plist**.

   ![Firebase console → Add app → Apple: type your bundle ID exactly as in Xcode; the one in this picture is only an example](docs/assets/screenshots/mobile/11-firebase-ios-app.png)

4. Copy the file to `ios/Runner/GoogleService-Info.plist` of the app, in Finder or with `cp`. You don't add it in Xcode: the **Copy Firebase Config** build phase (Runner target → **Build Phases**) copies it into the app when it's there, and the app builds without Firebase when it isn't.

   ![Rider app: GoogleService-Info.plist goes in ios/Runner/](docs/assets/figures/mobile/rider/ios-firebase-file.png)

   ![Driver app: GoogleService-Info.plist goes in ios/Runner/](docs/assets/figures/mobile/driver/ios-firebase-file.png)

5. Skip the console's remaining steps, which add the SDK and initialization code: the project already has them. CocoaPods installs the Firebase SDK, and the app starts Firebase itself.
6. For push notifications (a paid Apple team):
   1. In your [Apple Developer account](https://developer.apple.com/account), open **Certificates, Identifiers & Profiles → Keys**, click **+**, tick **Apple Push Notifications service (APNs)**, then **Continue** and **Register**. Download the `.p8` file (Apple lets you download it only once) and note the **Key ID**.
   2. In the Firebase console, open **Project settings → Cloud Messaging → Apple app configuration**, and under **APNs Authentication Key** click **Upload**. Choose the `.p8` file and enter the Key ID and your Team ID. One key covers both apps.
   3. In Xcode, add the **Push Notifications** capability (section 7.7).

   ![Firebase console → Project settings → Cloud Messaging: the APNs authentication key](docs/assets/screenshots/mobile/11-firebase-apns-key.png)

7. Build and run the app (section 12.2).

### 10.3 App Check

App Check lets Firebase accept requests only from your own apps, so the database address in the app files is no use to anyone else. Both apps turn it on at start-up:

| Build | Android | iOS |
|---|---|---|
| Release | Play Integrity | App Attest (DeviceCheck before iOS 14) |
| Debug and profile | A debug token | A debug token |

Until you enforce it, App Check only counts requests and blocks nothing. Set it up before your release, and enforce it once your store builds show up as verified.

1. **Android:** in the [Google Play Console](https://play.google.com/console), open your app, go to **Release → App integrity → Play Integrity API**, click **Link Cloud project** and choose your Firebase project (you must be an Owner of it). In the Firebase console, add the SHA-256 fingerprint of Google Play's app signing key to each Android app (**Project settings → Your apps**; section 13.8 shows where to find it). Then open **Security → App Check → Apps** and register each Android app with **Play Integrity**.
2. **iOS:** add the **App Attest** capability in Xcode (7.7). In your [Apple Developer account](https://developer.apple.com/account), open **Certificates, Identifiers & Profiles → Keys**, click **+**, tick **DeviceCheck** and download the `.p8` file. In the Firebase console, enter your **Team ID** in each iOS app's settings (**Project settings → Your apps**), then register each iOS app under **Security → App Check → Apps** with **App Attest** and with **DeviceCheck**, using the `.p8` key and its Key ID.
3. **Debug builds** prove themselves with a debug token. Make one with `uuidgen` (macOS and Linux) or `[guid]::NewGuid()` (PowerShell). Add it to each app under **Security → App Check → Apps → ⋮ → Manage debug tokens**, then pass it to your debug runs, next to the backend address (9.4):

   ```bash
   flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8000 --dart-define=APP_CHECK_DEBUG_TOKEN=YOUR_DEBUG_TOKEN
   ```

   Without it, the Firebase SDK makes a token for each device and prints it: Android in Logcat as `Firebase App Check debug token: …`, iOS in Xcode's console when the scheme passes the `-FIRDebugEnabled` launch argument. You can also register a token with the Firebase CLI: `firebase appcheck:debugtokens:create YOUR_DEBUG_TOKEN --project YOUR_PROJECT_ID --app YOUR_APP_ID`. Keep debug tokens private, delete the ones you no longer use, and never pass `APP_CHECK_DEBUG_TOKEN` to a release build.
4. **Enforce:** open **Security → App Check → APIs**. When the metrics for **Realtime Database** and **Authentication** show your release builds' requests as verified, click **Enforce** for each. It takes up to 15 minutes to apply. Then book a test ride and check that the trip screen still updates instantly. Enforcing **Authentication** also covers Firebase phone sign-in codes, so if you use them, sign in on a phone as well.

An app that App Check doesn't verify still signs in to your backend and polls for ride updates instead of streaming them. Only Firebase phone sign-in codes need App Check once **Authentication** is enforced.

### Check that Firebase works

- **Debug console:** if a Firebase file is missing or wrong at run time, the app prints `RideX: Firebase not configured (…); push and live updates are off.`
- **Admin → Firebase Configuration → Connected apps** counts the phones that registered for push notifications. Sign in on a real phone and check that the number goes up.
- **Admin → Push Notifications:** send a test notification to yourself. Tapping it opens the screen it is about.

## 11. App Configuration

Everything you may want to change, in one table:

| Setting | File or place | What to change | Example |
|---|---|---|---|
| App name, Android | `android/app/src/main/AndroidManifest.xml` | `android:label` | `android:label="MyTaxi"` |
| App name, iOS | `ios/Runner/Info.plist` | `CFBundleDisplayName` and `CFBundleName` | `MyTaxi` |
| Names inside the app | Admin → Settings → General | Platform and app names | Shown after the next app launch, no new build |
| Package name, Android | `android/app/build.gradle.kts`, `MainActivity.kt` | `namespace`, `applicationId`, and the Kotlin package (11.2) | `com.yourcompany.taxi` |
| Bundle ID, iOS | Xcode → Runner and RunnerTests → **Signing & Capabilities** | **Bundle Identifier** | `com.yourcompany.taxi` |
| Version | `pubspec.yaml` | `version: <name>+<build number>` | `version: 1.2.0+5` |
| Backend address | Every run and build command | `--dart-define=API_BASE_URL=…` | `https://your-domain.com` |
| Maps keys | `android/secrets.properties`, `ios/Flutter/Secrets.xcconfig` | `MAPS_API_KEY` | `MAPS_API_KEY=YOUR_ANDROID_MAPS_KEY` |
| Firebase | `android/app/google-services.json`, `ios/Runner/GoogleService-Info.plist` | Add your project's files (optional) | Section 10 |
| Google Sign-In, Firebase phone sign-in (iOS) | `ios/Flutter/Secrets.xcconfig` | `GOOGLE_IOS_CLIENT_ID`, `GOOGLE_REVERSED_CLIENT_ID`, `FIREBASE_ENCODED_APP_ID` | Section 8.3 |
| App icon | `assets/branding/icon.png`, `icon_foreground.png`; `pubspec.yaml` → `flutter_launcher_icons` | The images and `adaptive_icon_background` | `adaptive_icon_background: "#1E40AF"` |
| Splash screen | `assets/branding/splash.png`; `pubspec.yaml` → `flutter_native_splash` | The image and `color` | `color: "#1E40AF"` |
| Brand colours and logo inside the app | Admin → Settings → General | Primary and secondary colour, logo | No new build |
| Notifications | Firebase (section 10) and the Push Notifications capability (iOS) | Your Firebase project, your APNs key | Section 10 |
| Languages | Admin → Languages; the apps' strings in `lib/localization/` and `packages/ridex_core/lib/src/localization/` | Default language, enabled languages, texts | [Adding a language](#backend-adding-a-language) |
| Permission texts (iOS) | `ios/Runner/Info.plist` | `NS…UsageDescription` | Section 8.4 |
| Release signing (Android) | `android/key.properties` | Your upload keystore | Section 13.5 |
| Certificate pinning, device checks | Build command | `--dart-define=API_CERT_PINS=…`, `RASP_…` | Section 9.7 |

### 11.1 App name

**Android:** change `android:label` in `android/app/src/main/AndroidManifest.xml`.

![Rider app: the name under the icon is android:label in android/app/src/main/AndroidManifest.xml](docs/assets/figures/mobile/rider/android-app-name.png)

![Driver app: the name under the icon is android:label in android/app/src/main/AndroidManifest.xml](docs/assets/figures/mobile/driver/android-app-name.png)

**iOS:** change `CFBundleDisplayName` (the name under the icon) and `CFBundleName` in `ios/Runner/Info.plist`.

![Rider app: the app name is CFBundleDisplayName (under the icon) and CFBundleName in ios/Runner/Info.plist](docs/assets/figures/mobile/rider/ios-app-name.png)

![Driver app: the app name is CFBundleDisplayName (under the icon) and CFBundleName in ios/Runner/Info.plist](docs/assets/figures/mobile/driver/ios-app-name.png)

The names shown inside the app, its colours and its logo come from the backend (**Admin → Settings → General**), so they change without a new build.

### 11.2 Package name and bundle ID

Every store app needs its own ID, and Google Play and the App Store don't let you change it after the first release. Use a reverse domain you own, such as `com.yourcompany.taxi` for the rider app and `com.yourcompany.taxi.driver` for the driver app.

**Android** (rider app shown; for the driver, replace `rider` with `driver`):

1. In `android/app/build.gradle.kts`, change both `namespace` and `applicationId`:

   ```kotlin
   namespace = "com.yourcompany.taxi"
   // …
   applicationId = "com.yourcompany.taxi"
   ```

   ![Rider app: the package name is namespace and applicationId in android/app/build.gradle.kts](docs/assets/figures/mobile/rider/android-package-name.png)

   ![Driver app: the package name is namespace and applicationId in android/app/build.gradle.kts](docs/assets/figures/mobile/driver/android-package-name.png)

2. Move `android/app/src/main/kotlin/com/codercampapp/ridex/rider/MainActivity.kt` to a folder that matches the new name, for example `android/app/src/main/kotlin/com/yourcompany/taxi/MainActivity.kt`, and delete the old empty folders.
3. Change the first line of `MainActivity.kt` to the new package:

   ```kotlin
   package com.yourcompany.taxi
   ```

   ![Rider app: the folders of MainActivity.kt and its first line follow the package name](docs/assets/figures/mobile/rider/android-main-activity.png)

   ![Driver app: the folders of MainActivity.kt and its first line follow the package name](docs/assets/figures/mobile/driver/android-main-activity.png)

**iOS:** in Xcode, set the **Bundle Identifier** of **Runner** and **RunnerTests** (section 7.6).

**After renaming:**

1. Register the new IDs in Firebase and replace both Firebase files (section 10).
2. Update the restrictions of your Maps keys: package names and SHA-1 fingerprints on Android, bundle IDs on iOS (sections 6.2 and 8.2).
3. If Google or Apple sign-in is on, add the new IDs to `GOOGLE_CLIENT_IDS` and `APPLE_CLIENT_IDS` in the backend's `.env` ([Sign in with Google and Apple](#deployment-sign-in-with-google-and-apple)).
4. Rebuild from scratch:

   ```bash
   flutter clean
   flutter pub get
   flutter run
   ```

### 11.3 Version

`version: 1.0.1+2` in `pubspec.yaml` sets both platforms: `1.0.1` is the version users see (Android `versionName`, iOS `CFBundleShortVersionString`), and `2` is the build number (Android `versionCode`, iOS `CFBundleVersion`). Raise the build number for every upload to the stores. You can also set them per build with `--build-name=1.2.0 --build-number=5`.

![Rider app: the version and build number in pubspec.yaml](docs/assets/figures/mobile/rider/version.png)

![Driver app: the version and build number in pubspec.yaml](docs/assets/figures/mobile/driver/version.png)

### 11.4 App icon and splash screen

Replace the images in `assets/branding/` and keep their sizes:

| File | Size | Used for |
|---|---|---|
| `icon.png` | 1024 × 1024, no transparency | The iOS icon and the older Android icon |
| `icon_foreground.png` | 1024 × 1024, transparent, artwork in the middle two-thirds | The Android adaptive and themed icon |
| `splash.png` | 1152 × 1152, transparent, artwork inside the central 768 px circle | The logo on the launch screen |

The `.svg` files next to them are the editable originals. Set the background colours in `pubspec.yaml`: `adaptive_icon_background` under `flutter_launcher_icons`, and `color` (twice, including under `android_12`) under `flutter_native_splash`.

![Rider app: the images to replace in assets/branding/, and their background colour (#0F9D58) in pubspec.yaml](docs/assets/figures/mobile/rider/app-icon-and-splash.png)

![Driver app: the images to replace in assets/branding/, and their background colour (#111827) in pubspec.yaml](docs/assets/figures/mobile/driver/app-icon-and-splash.png)

Then generate every Android and iOS size:

```bash
dart run flutter_launcher_icons
dart run flutter_native_splash:create
```

The tools end with `✓ Successfully generated launcher icons` and `✅ Native splash complete.` Stop the app and run it again to see the new icon.

### 11.5 Theme and branding

The brand colours, logo, app names, currency and languages inside the apps come from **Admin → Settings** and are cached on the phone, so they change without a new app release ([White-labeling](#backend-white-labeling)). Only what the phone shows before the app starts is built in: the app name under the icon, the icon and the splash screen.

## 12. Running the Application

Before the first run, check that:

- the backend is running and reachable (section 9.6);
- `google-services.json` and `GoogleService-Info.plist` are in place, if you use Firebase (section 10);
- the Maps keys are set (sections 6.2 and 8.2).

For local testing, turn on the backend's demo mode and sign in with a [demo account](#backend-demo-credentials). The demo driver is online in Manhattan, so give the emulator or simulator a location there (for example 40.7590, -73.9845). Simulators report their location as mocked, which the backend refuses unless you set `TRACKING_BLOCK_MOCK_LOCATIONS=false` in its `.env` (on your test server only).

### 12.1 Android

1. Start an emulator (5.6) or connect a phone (5.7).
2. List the devices Flutter can use:

   ```bash
   flutter devices
   ```

   Real output (shortened):

   ```text
   Found 6 connected devices:
     sdk gphone64 arm64 (mobile)  • emulator-5560                        • android-arm64  • Android 16 (API 36) (emulator)
     iPhone 17 Pro (mobile)       • A384609F-FF3E-4390-85E5-2AD38A563691 • ios            • com.apple.CoreSimulator.SimRuntime.iOS-26-5 (simulator)
     …
   ```

3. Install the packages and run the app on the device:

   ```bash
   flutter pub get
   flutter run -d emulator-5560
   ```

   Use your own device ID from `flutter devices`. With a single device connected, `flutter run` is enough. On a phone over USB, add the backend address as described in 9.3.

4. Give the emulator a location: click **⋯** (Extended controls) on the emulator's side bar, open **Location**, pick a point and click **Set location**. Without a location, the home map shows the whole world, and after 20 seconds the pickup line says the location isn't available.

While `flutter run` is running, press `r` to hot reload, `R` to hot restart and `q` to quit. In Android Studio, choose the device in the toolbar and click **Run** (5.8).

### 12.2 iOS

1. Open the simulator and choose an iPhone model (**File → Open Simulator**):

   ```bash
   open -a Simulator
   ```

2. Run the app on it. `flutter run` installs the iOS plugins by itself, so you don't need `pod install` here:

   ```bash
   flutter pub get
   flutter run -d "iPhone 17 Pro"
   ```

3. Give the simulator a location: **Features → Location → Custom Location…**, enter a latitude and longitude, and click **OK**.

![RideX Rider on the iPhone 17 Pro simulator after signing in, with a custom location: the map and the pickup address from the backend](docs/assets/screenshots/mobile/08-ios-simulator.png)

**On an iPhone:**

1. Connect it with a cable, unlock it and tap **Trust** on the phone.
2. On iOS 16 and newer, turn on **Settings → Privacy & Security → Developer Mode** (the option appears once the iPhone has been connected to Xcode) and restart the phone when asked.
3. Set your team in Xcode (7.6), then run `flutter run -d <your iPhone's ID>` with an address the phone can reach (9.3).
4. If iOS says the developer isn't trusted, open **Settings → General → VPN & Device Management** and trust your developer account.

> With Xcode 27, `flutter build ios --simulator` fails, because Xcode 27's `lipo` accepts only one architecture. Use `flutter run -d <simulator>` to run on a simulator; device builds aren't affected.

## 13. Android Release Build

### 13.1 Check the application ID

Make sure `applicationId` is your own (11.2). Google Play never lets you change it after the first upload.

### 13.2 Set the version

Raise `version` in `pubspec.yaml` (11.3). Every upload needs a higher build number (`versionCode`) than the last one.

### 13.3 Check the launcher icon

Generate your icon and splash screen (11.4) before building.

### 13.4 Create an upload keystore

Create it once and keep it safe: you sign every update with it. `keytool` comes with the JDK.

```bash
keytool -genkey -v -keystore ~/upload-keystore.jks -keyalg RSA -keysize 2048 -validity 10000 -alias upload
```

`keytool` asks for a password twice (nothing appears while you type it), then for your name, organisation and country, and saves the keystore. Both apps can use the same upload keystore. Store the keystore and its password somewhere safe, outside the project. With Google Play App Signing, Google keeps the key that signs the app on users' phones, and this upload key only proves that an upload comes from you.

![Creating the upload keystore with keytool: what you type is shown in blue](docs/assets/figures/mobile/keytool-upload-keystore.png)

### 13.5 Create key.properties

Do this in each app's folder:

```bash
cp android/key.properties.example android/key.properties
```

Fill it in:

```properties
storeFile=/absolute/path/to/upload-keystore.jks
storePassword=YOUR_KEYSTORE_PASSWORD
keyAlias=upload
keyPassword=YOUR_KEYSTORE_PASSWORD
```

`keytool` gives the keystore and its key one password, so `keyPassword` is the same as `storePassword`. On Windows, write the path with forward slashes, for example `storeFile=C:/Users/you/upload-keystore.jks`. `key.properties`, `*.jks` and `*.keystore` are listed in `android/.gitignore`. Never commit or share them.

![Rider app: a filled-in android/key.properties, next to key.properties.example](docs/assets/figures/mobile/rider/android-key-properties.png)

![Driver app: a filled-in android/key.properties, next to key.properties.example](docs/assets/figures/mobile/driver/android-key-properties.png)

Check that Gradle reads it. In the app's `android` folder, run:

```bash
./gradlew signingReport
```

On Windows, run `gradlew signingReport`. If `android/gradlew` is missing, run `flutter build apk --config-only` once in the app's folder: it creates it. Under `> Task :app:signingReport`, the `release` variant must show `Config: release`, your keystore and the `upload` alias:

- `Config: debug` means Gradle didn't find `key.properties`.
- An `Error:` line, such as `keystore password was incorrect`, means a wrong password or path. The report still ends with `BUILD SUCCESSFUL`, so read the `release` block.

![Rider app: the signing report shows the release variant signed with your upload key](docs/assets/figures/mobile/rider/android-signing-report.png)

![Driver app: the signing report shows the release variant signed with your upload key](docs/assets/figures/mobile/driver/android-signing-report.png)

### 13.6 Gradle signing

Nothing to edit: `android/app/build.gradle.kts` already reads `key.properties` and signs release builds with it.

```kotlin
val keystore = rootProperties("key.properties")
// …
buildTypes {
    release {
        // Without android/key.properties this falls back to the debug key: fine for testing, but Play rejects it.
        signingConfig = signingConfigs.findByName("release") ?: signingConfigs.getByName("debug")
    }
}
```

### 13.7 Build the App Bundle and the APK

```bash
flutter clean
flutter pub get
flutter build appbundle --release --dart-define=API_BASE_URL=https://your-domain.com
flutter build apk --release --dart-define=API_BASE_URL=https://your-domain.com
```

Real output (the rider app, shortened):

```text
Running Gradle task 'bundleRelease'...
✓ Built build/app/outputs/bundle/release/app-release.aab (100.8MB)

Running Gradle task 'assembleRelease'...                          101.9s
✓ Built build/app/outputs/flutter-apk/app-release.apk (126.1MB)
```

The driver app's files come out about the same size: 100.2MB and 125.4MB.

| File | Where | What for |
|---|---|---|
| `app-release.aab` | `build/app/outputs/bundle/release/` | Upload to Google Play. Play sends each phone only the parts it needs. |
| `app-release.apk` | `build/app/outputs/flutter-apk/` | Installing directly, for testing or other stores. |

![Rider app: the release builds are written to build/app/outputs/bundle/release/ and build/app/outputs/flutter-apk/](docs/assets/figures/mobile/rider/android-release-files.png)

![Driver app: the release builds are written to build/app/outputs/bundle/release/ and build/app/outputs/flutter-apk/](docs/assets/figures/mobile/driver/android-release-files.png)

The APK contains every processor type. For smaller files, build one APK per type with `flutter build apk --release --split-per-abi --dart-define=API_BASE_URL=https://your-domain.com`.

Optional extras for release builds:

- `--obfuscate --split-debug-info=build/symbols` makes the code harder to read. Keep `build/symbols` for every version you publish, because you need it to read crash reports (`flutter symbolize`), and never ship it. Obfuscation doesn't hide text such as your API address, so never put secrets in the app.
- `--dart-define=API_CERT_PINS=…` and the `RASP_…` values (section 9.7).

Messages about "Built-in Kotlin" and the "Kotlin Gradle Plugin" during the build are notices for the plugins' authors. The build still succeeds.

### 13.8 Get the SHA-1 fingerprints

Firebase (Google sign-in, phone sign-in) and your Maps key restrictions need the SHA-1 fingerprints of the keys that sign the app:

```bash
cd android
./gradlew signingReport
```

On Windows, run `gradlew signingReport`. The report lists every build variant: `debug` shows your debug key, and `release` shows your upload key once `key.properties` exists (section 13.5). Copy the `SHA1` lines. For the key Google Play signs the app with, open your app's **App integrity** page in the Play Console: its **App signing** tab shows that key's SHA-1. Add all of them to the Firebase Android apps and to the Maps key.

### 13.9 Test the release build

1. Run the project's checks. They should end with `No issues found!` and `All tests passed!`:

   ```bash
   flutter analyze
   flutter test
   ```

2. Release builds only talk to an `https://` backend, so use a server with a certificate.
3. Install the APK on a phone:

   ```bash
   adb install -r build/app/outputs/flutter-apk/app-release.apk
   ```

4. Sign in, book or accept a ride, and check the map, notifications and payments.
5. For Google Play, upload the `.aab` to an internal testing track first.

### 13.10 Google Play notes

- **Driver app:** under **App content → Foreground service permissions**, declare the **Location** foreground service and attach a short video of a driver going online.
- Fill in the data safety form for location, photos and phone numbers, and link your privacy policy.

## 14. iOS Release Build

### 14.1 Check the bundle ID and team

**TARGETS → Runner → Signing & Capabilities** shows your team and bundle ID (7.6). In App Store Connect, open **Apps → + → New App** and create the app with the same bundle ID.

### 14.2 Certificates and provisioning profiles

With **Automatically manage signing**, Xcode creates and renews the distribution certificate and the App Store provisioning profile when you archive.

If your company uses manual signing, untick **Automatically manage signing**, then in your Apple Developer account:

1. Create an **Apple Distribution** certificate (**Certificates → +**) and install it in your Keychain.
2. Register the bundle ID (**Identifiers → +**) with the capabilities you use: Push Notifications and Sign in with Apple.
3. Create an **App Store Connect** provisioning profile for it (**Profiles → +**), download it and choose it in Xcode under **Provisioning Profile** (Release).

### 14.3 Capabilities

Push Notifications, plus Sign in with Apple if you use it and App Attest for App Check (section 7.7). With automatic signing, Xcode switches them on for the App ID too.

### 14.4 Version and build number

Raise `version` in `pubspec.yaml` (11.3). App Store Connect refuses a build number it has seen before for the same version.

### 14.5 Build the archive

```bash
flutter clean
flutter pub get
flutter build ipa --release --dart-define=API_BASE_URL=https://your-domain.com
```

`flutter build ipa` builds with the **Release** configuration and creates:

- `build/ios/archive/Runner.xcarchive`, the archive Xcode's Organizer opens;
- `build/ios/ipa/`, the `.ipa` file for App Store Connect.

The optional `--obfuscate --split-debug-info=build/symbols`, `API_CERT_PINS` and `RASP_…` settings work the same way as on Android (13.7).

**Archiving in Xcode instead:** first save the build settings, including the backend address, into the Xcode project:

```bash
flutter build ios --release --config-only --dart-define=API_BASE_URL=https://your-domain.com
```

Then, in Xcode, choose **Any iOS Device (arm64)** as the run destination and click **Product → Archive**. Archives use the **Release** configuration (**Product → Scheme → Edit Scheme → Archive**).

### 14.6 Validate and upload

1. Open the archive in Xcode's Organizer:

   ```bash
   open build/ios/archive/Runner.xcarchive
   ```

2. Click **Validate App** and follow the steps. Validation catches signing and capability problems before Apple's review does.
3. Click **Distribute App**, choose **App Store Connect** and upload.
4. When the build has been processed in App Store Connect, test it with **TestFlight**, then add it to an App Store version and submit it for review.

App Store Connect asks about encryption for each build. RideX only uses standard HTTPS.

### 14.7 App Review notes

- Give the reviewer a test account that works with your sign-in method. With Firebase phone sign-in, add the number under **Phone numbers for testing** in Firebase ([Demo credentials](#backend-demo-credentials)).
- If the app offers Google sign-in, Apple asks for Sign in with Apple too ([Sign in with Google and Apple](#deployment-sign-in-with-google-and-apple)).
- Make sure the permission texts say why the app needs each permission (8.4).

## 15. Troubleshooting

### 15.1 flutter doctor

| Message | Fix |
|---|---|
| `Android license status unknown` | Install **Android SDK Command-line Tools (latest)** (5.3), then run `flutter doctor --android-licenses` and answer `y`. |
| `Unable to locate Android SDK` | Install the SDK with Android Studio (5.1), or run `flutter config --android-sdk /path/to/sdk` (5.4). |
| Xcode is missing or incomplete | Install Xcode, then run `sudo xcode-select --switch /Applications/Xcode.app/Contents/Developer` and `sudo xcodebuild -runFirstLaunch` (7.1). |
| CocoaPods is missing | `brew install cocoapods` (7.2). |

### 15.2 flutter pub get

- **The Dart SDK is too old** ("Because ridex_rider requires SDK version ^3.12.2, version solving failed"): install Flutter 3.44 or newer (3.1, 3.2).
- **"N packages have newer versions incompatible with dependency constraints"** isn't an error: `pubspec.lock` keeps the tested versions.
- **`packages/ridex_core` is missing** (`could not find package ridex_core at "packages/ridex_core"`): keep that folder inside the app folder, where `pubspec.yaml` points.
- **The editor can't find a package** (`Target of URI doesn't exist: 'package:…'`): run `flutter pub get` in the app's folder, the one with `pubspec.yaml`.

### 15.3 Android build

| Message | Cause and fix |
|---|---|
| `File google-services.json is missing. The Google Services Plugin cannot function without it.` | Only a warning: the build goes on without Firebase. Add the file to `android/app/` (10.1) for push notifications and instant ride updates. |
| `No matching client found for package name '…'` | The file was made for another package name. Download the file of the Android app whose package name equals `applicationId` (10.1). |
| `flutter.sdk not set in local.properties` | Run `flutter pub get` in the app folder; it writes `android/local.properties`. |
| `Failed to install the following Android SDK packages as some licences have not been accepted` | Run `flutter doctor --android-licenses`, answer `y` to each licence, and build again (5.3). |
| `Could not resolve all files for configuration …` or `Could not GET 'https://…'` | Gradle couldn't download a dependency. Check the internet connection, VPN or proxy, then build again. |
| A Java version error from Gradle | Use JDK 17 or newer: `flutter config --jdk-dir="/path/to/jdk"`, then `flutter doctor -v` to check. |
| The build runs out of memory | Close other programs, or lower `-Xmx8G` in `android/gradle.properties`, for example to `-Xmx4G`. |
| Any other Gradle failure | Start clean: `flutter clean`, `flutter pub get`, and build again. Run `./gradlew --stop` in `android/` to stop old Gradle processes. |

Warnings about "Built-in Kotlin" or "plugins that apply Kotlin Gradle Plugin (KGP)" are notices for the plugins' authors; the build still succeeds.

### 15.4 iOS build and CocoaPods

| Message | Cause and fix |
|---|---|
| `warning: ios/Runner/GoogleService-Info.plist not found, so Firebase (push and live updates) is off.` | Only a warning: the app builds without Firebase. Add the file to `ios/Runner/` (10.2) for push notifications and instant ride updates. |
| `Build input file cannot be found: '…/GoogleService-Info.plist'` | The file was added to the Runner target in Xcode and then moved or deleted. Put it back in `ios/Runner/`, or remove it from Runner → **Build Phases → Copy Bundle Resources**: the **Copy Firebase Config** phase copies it without that entry (10.2). |
| `Generated.xcconfig must exist. If you're running pod install manually, make sure flutter pub get is executed first` | Run `flutter pub get`, then `pod install` again. |
| `The sandbox is not in sync with the Podfile.lock. Run 'pod install' or update your CocoaPods installation.` | Run `flutter pub get`, then `pod install` in `ios/`, and build again. |
| `No such module 'Flutter'` or `Module '…' not found` in Xcode | Xcode opened `Runner.xcodeproj`. Open `ios/Runner.xcworkspace` instead (7.4), after `flutter pub get` and `pod install`. |
| CocoaPods can't find a pod version | Update the pod index: `cd ios`, `pod install --repo-update`. |
| `CocoaPods requires your terminal to be using UTF-8 encoding` | Add `export LANG=en_US.UTF-8` to `~/.zshrc` and open a new terminal. |
| `CocoaPods did not set the base configuration of your project because your project already has a custom config set` | Expected in this project, for the Profile configuration. Debug and release builds aren't affected. |
| `FirebaseCore has been deprecated in favor of the Firebase Apple SDK via Swift Package Manager` | A notice from Firebase: the installed versions keep working. |
| `The following plugins do not support Swift Package Manager` | A notice from Flutter; the apps use CocoaPods. |
| `flutter build ios --simulator` fails with Xcode 27 | Xcode 27's `lipo` accepts only one architecture. Run on simulators with `flutter run -d <simulator>`. |

### 15.5 iOS signing

- **"Signing for "Runner" requires a development team"** or Xcode can't find the project's team: choose your own team in **Signing & Capabilities**, for Runner and RunnerTests (7.6).
- **Xcode can't register the bundle identifier:** another developer account uses that ID. Choose a unique one (11.2).
- **Push Notifications or Sign in with Apple can't be added:** they need a paid Apple Developer Program team.
- **Manual signing:** the profile must match the bundle ID, include your certificate, and allow the capabilities you added (14.2).

### 15.6 Firebase

- Check each file's IDs: `package_name` in `google-services.json` must equal `applicationId`, and `BUNDLE_ID` in `GoogleService-Info.plist` must equal the Xcode bundle identifier.
- The debug console prints `RideX: Firebase not configured (…); push and live updates are off.`: the build has no Firebase files, or a file belongs to another app. After adding or replacing one, stop the app and run it again; a hot restart doesn't pick it up.
- **Sign-in shows "We could not verify your number"** and the debug console prints `RideX: Firebase phone sign-in is selected in the admin panel, but this app has no Firebase configuration files.`: add the Firebase files to both apps (10.1, 10.2), or set **Send sign-in codes with** back to Twilio ([Sign-in codes with Firebase Phone Auth](#deployment-sign-in-codes-with-firebase-phone-auth-optional)).
- **No push on iOS:** the console shows `no valid "aps-environment" entitlement string found for application` until you add the Push Notifications capability. Also check that the APNs key is uploaded to Firebase (10.2). Without a push token, notifications still appear in the app's inbox.
- **Live updates stop, or Firebase sign-in codes fail, after you enforce App Check:** that build isn't verified. Debug builds need a registered debug token, and release builds need Play Integrity or App Attest set up (10.3). **Security → App Check → APIs** shows how many requests were refused.
- The debug console prints `RideX: App Check not started (…); Firebase requests go without its token.`: the App Check plugin isn't in the running build. Stop the app and run it again, because a hot restart doesn't load new plugins (on iOS, run `pod install` first). Until App Check is enforced, the app works the same either way.
- **App Check shows your release builds as unverified:** on Android, check that the Play Integrity API is linked to your Firebase project and that the SHA-256 of Google Play's app signing key is added, and test with a build installed from Google Play, such as an internal testing track. On iOS, check the App Attest capability, its `production` environment, and that the DeviceCheck key and your Team ID are in Firebase (10.3). Don't enforce App Check until your release builds show up as verified.
- **No push at all:** check that the server's Firebase key is uploaded and the rules are deployed ([Firebase](#deployment-firebase-push-notifications-and-live-tracking)), and that the backend's queue worker is running ([Scheduler and queue worker](#deployment-4-scheduler-and-queue-worker)).

### 15.7 Backend connection

The app shows a "no connection" or "Something went wrong" message:

1. Open `<API_BASE_URL>/api/v1/config` in the phone's browser (9.6). If it doesn't load, the problem is the network or the server, not the app.
2. Check the address: the site root without `/api`, and `https://` for release builds.
3. Android emulator: the backend must run on the same computer, which the emulator calls `10.0.2.2`.
4. Android phone over USB: run `adb reverse tcp:8000 tcp:8000` again after reconnecting, and pass `--dart-define=API_BASE_URL=http://127.0.0.1:8000` (9.3).
5. With `API_CERT_PINS`, a server certificate with another key is refused ([Certificate pinning](#deployment-certificate-pinning-optional)).
6. If the release app stops at launch with `API_BASE_URL must be an https:// address in release builds`, add the address to the build command (9.5).

### 15.8 Maps and location

- **The map has no streets:** the Maps key is missing, its API isn't enabled, or its restrictions don't match the package name with SHA-1 (Android) or the bundle ID (iOS). On iOS, Xcode's console shows `RideX: MAPS_API_KEY missing - set it in ios/Flutter/Secrets.xcconfig; maps will not load.` Fully stop and rerun the app after changing a key.
- **"Location isn't available" on an emulator or simulator:** give it a location (12.1, 12.2).
- **The demo driver can't go online on a simulator:** set `TRACKING_BLOCK_MOCK_LOCATIONS=false` in the test backend's `.env` (section 12).
- **The address or route is missing:** those come from the backend's server key ([Google Maps](#deployment-google-maps)). A place the server can't name reads **Current location**, **Pinned spot** or **Address not available**, never coordinates.
- **No location on Android after "No thanks" on Google's Location Accuracy prompt:** 1.0.1 builds fall back to the phone's own GPS. An emulator only reports a position when it changes, so send it a new one (12.1) after the app starts.

## 16. Important Security Notes

Never share these, commit them to a public repository, or show them in screenshots:

| File or value | Where it belongs |
|---|---|
| `android/key.properties`, your `.jks` keystore and their passwords | Only on the computer that builds releases, with a backup kept safely |
| Firebase service account key (`.json` with a private key) | Only in **Admin → Firebase Configuration**. Never in the apps |
| APNs and DeviceCheck keys (`.p8`) | Only in the Firebase console |
| App Check debug tokens | The Firebase console and your own debug runs. Never in a release build or a repository |
| `android/secrets.properties`, `ios/Flutter/Secrets.xcconfig` | Your build computer. They hold your Maps keys |
| `google-services.json`, `GoogleService-Info.plist` | Your build computer. Not secret, but they connect the apps to your Firebase project |
| Payment, SMS and server Maps keys | Only on the backend |
| `build/symbols` (obfuscation symbols) | Private storage, to read crash reports |

Also:

- Anyone can read keys inside an app, so restrict the Maps keys to your package names, SHA-1 fingerprints and bundle IDs (6.2, 8.2).
- Use `https://` for the backend. Release builds refuse anything else.
- Enforce Firebase App Check once your store builds are verified, so only your genuine apps can use the database and Firebase sign-in (10.3).
- Switch off the backend's demo mode before going live ([Going live checklist](#backend-going-live-checklist)).
- Cover account names, team IDs and keys before you share screenshots of the Firebase console, Google Cloud, Xcode or Play Console.

## 17. Support Information

- **Contact:** WhatsApp, email and what to tell us are in [Support & Contact](#support). For the apps, also send the output of `flutter doctor -v`.
- **Third-party licences:** see [Credits & licenses](#credits).
