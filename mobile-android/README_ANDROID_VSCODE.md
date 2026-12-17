# Guide Android WebView (Capacitor) · FromDarna

Ce dossier (`mobile-android/`) contient la configuration prête à l'emploi pour compiler l'application Android **FromDarna** en **WebView (Capacitor)** connectée directement au backend Laravel et à la **même base de données MySQL (`fromdarna`)** que la version Web.

---

## 1. Prérequis sur le PC du développeur Android (VS Code)
1. **Node.js (v18+)** et `npm`
2. **Java JDK 17** (`JAVA_HOME` configuré)
3. **Android SDK** (installé via Android Studio ou Android Command Line Tools, avec `ANDROID_HOME` et `platform-tools` / `adb` dans le `PATH`)
4. **Extensions recommandées dans VS Code :**
   - *Ionic* (officielle — intègre Capacitor, lancement émulateur/device et build)
   - *Gradle for Java*

---

## 2. Démarrer le serveur Web Laravel (même base de données MySQL)

Le téléphone Android (ou l'émulateur) **ne peut pas** utiliser `http://localhost` (qui pointe vers le téléphone lui-même). Choisissez une de ces 3 options :

### Option A — Test sur le même réseau Wi-Fi (Rapide)
1. Vérifiez l'IP locale du PC Laragon (`ipconfig`, ex: `192.168.1.25`).
2. Lancez Laravel accessible sur le réseau local :
   ```bash
   php artisan serve --host=0.0.0.0 --port=8000
   ```
3. Dans `mobile-android/capacitor.config.json`, remplacez `server.url` par :
   ```json
   "url": "http://192.168.1.25:8000/restaurants"
   ```

### Option B — Tunnel HTTPS (Recommandé pour tester GPS & Caméra sur téléphone réel)
Android bloque le GPS et la caméra sur `http://` non sécurisé en production. Utilisez **ngrok** ou **Cloudflare Tunnel** :
```bash
ngrok http 8000
```
Copiez l'URL HTTPS générée (ex: `https://abc123.ngrok-free.app`) dans `capacitor.config.json` :
```json
"url": "https://abc123.ngrok-free.app/restaurants",
"cleartext": false
```
*(Le middleware `TrustProxies` de Laravel est déjà configuré sur `*` pour supporter ngrok/Cloudflare HTTPS.)*

### Option C — Serveur de production (Final)
```json
"url": "https://votre-domaine.tn/restaurants",
"cleartext": false
```

---

## 3. Générer et ouvrir le projet Android dans VS Code

Ouvrez le dossier `mobile-android/` dans le terminal intégré de VS Code :

```bash
cd mobile-android

# 1. Installer Capacitor et les plugins Android
npm install

# 2. Générer le projet natif android/
npx cap add android

# 3. Synchroniser la configuration
npx cap sync android
```

---

## 4. Permissions obligatoires dans `android/app/src/main/AndroidManifest.xml`

Après `npx cap add android`, ajoutez ces permissions juste avant `<application ...>` :

```xml
<uses-permission android:name="android.permission.INTERNET" />
<uses-permission android:name="android.permission.ACCESS_FINE_LOCATION" />
<uses-permission android:name="android.permission.ACCESS_COARSE_LOCATION" />
<uses-permission android:name="android.permission.CAMERA" />
<uses-permission android:name="android.permission.READ_MEDIA_IMAGES" />
<uses-permission android:name="android.permission.POST_NOTIFICATIONS" />
```

Et dans la balise `<application ...>`, si vous testez en HTTP local (`192.168.x.x` ou `10.0.2.2` sur émulateur), gardez :
```xml
android:usesCleartextTraffic="true"
```
*(À passer à `false` dès que vous passez sur un domaine `https://` en production.)*

Pour éviter que les liens internes (`fromdarna`) ouvrent Chrome au lieu de rester dans l'application, vérifiez que `server.allowNavigation` ou `server.url` pointe bien vers votre domaine.

---

## 5. Compiler et tester l'APK depuis VS Code

Branchez un téléphone Android (avec **Débogage USB** activé) ou démarrez un émulateur, puis dans VS Code :

```bash
# Synchroniser après toute modification de capacitor.config.json
npx cap sync android

# Compiler l'APK Debug directement
cd android
.\gradlew assembleDebug
```

L'APK prêt à installer sur n'importe quel téléphone Android se trouvera ici :
`mobile-android/android/app/build/outputs/apk/debug/app-debug.apk`

Pour l'installer directement via USB :
```bash
adb install -r app/build/outputs/apk/debug/app-debug.apk
```

---

## 6. Générer les 2 applications séparées (Client + Livreur)

Deux configurations sont déjà prêtes :
- **App Client (`FromDarna`)** : `capacitor.config.json` (`appId: tn.fromdarna.app`, URL `/restaurants`)
- **App Livreur (`FromDarna Livreur`)** : `capacitor.courier.config.json` (`appId: tn.fromdarna.courier`, URL `/equipe/connexion`)

Pour générer la version Livreur :
1. Copiez `capacitor.courier.config.json` vers `capacitor.config.json` (ou un second dossier).
2. Mettez votre URL serveur dans `server.url`.
3. Exécutez `npx cap sync android` puis `.\gradlew assembleDebug`.
4. Logo source disponible dans `../public/images/logo.jpg` (à convertir en icône `1024x1024` PNG via `@capacitor/assets` ou Android Studio Image Asset).
