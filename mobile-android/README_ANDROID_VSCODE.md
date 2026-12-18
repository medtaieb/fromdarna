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

## 2. Configurer le serveur pour fonctionner sur N'IMPORTE QUEL Wi-Fi ou 4G/5G

> ⚠️ **Important :** Une adresse locale (`192.168.x.x`) dépend toujours d'un seul routeur Wi-Fi. Si vous changez de café ou passez en 4G, l'IP change.  
> Pour que l'APK fonctionne **sur tous les Wi-Fi et en 4G/5G partout dans le monde**, l'URL dans `capacitor.config.json` doit être une **adresse publique fixe (HTTPS)** pointant vers votre Laravel + MySQL hébergé en ligne.

### Option A — Production / Hébergement en ligne (Recommandé — fonctionne sur tous les Wi-Fi et 4G/5G)
Déployez Laravel + la base de données MySQL sur un hébergement ou VPS avec nom de domaine HTTPS, puis mettez dans `mobile-android/capacitor.config.json` :
```json
"url": "https://votre-domaine.tn/restaurants",
"cleartext": false
```
*(Pour l'app Livreur dans `capacitor.courier.config.json` : `"https://votre-domaine.tn/equipe/connexion"`).*

### Option B — Tunnel HTTPS temporaire (Test depuis n'importe quel Wi-Fi vers votre PC Laragon)
```bash
php artisan serve --host=0.0.0.0 --port=8000
# Dans un autre terminal :
cloudflared tunnel --url http://localhost:8000
# ou : ngrok http 8000
```
Copiez l'URL `https://...` générée dans `server.url`. *(Le middleware `TrustProxies` de Laravel est déjà configuré sur `*`.)*

### Option C — Test sur le même Wi-Fi local (sans hébergement)
1. Vérifiez l'IP actuelle du PC Laragon (`ipconfig`, ex: `192.168.1.25`).
2. Lancez Laravel : `php artisan serve --host=0.0.0.0 --port=8000`.
3. Si l'IP change sur un autre Wi-Fi, l'écran de secours (`www/index.html`) vous permet aussi de saisir la nouvelle URL directement sur le téléphone sans recompiler l'APK.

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
