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

Le projet `android/` contient **2 product flavors Gradle** (`client` et `courier`) : les deux applications ont chacune leur `applicationId` et leur nom, et peuvent être installées côte à côte sur le même téléphone. Il n'est **pas** nécessaire de copier les fichiers de configuration (cela ne changerait pas l'`applicationId`).

1. Mettez votre URL serveur dans `server.url` de **chacun** des deux fichiers JSON.
2. Synchronisez (copie aussi la config Livreur dans `android/app/src/courier/assets/`) :
   ```bash
   npm run cap:sync
   ```
3. Compilez :
   ```bash
   cd android
   .\gradlew assembleClientDebug    # -> app/build/outputs/apk/client/debug/app-client-debug.apk
   .\gradlew assembleCourierDebug   # -> app/build/outputs/apk/courier/debug/app-courier-debug.apk
   .\gradlew assembleDebug          # les deux
   ```
4. **Icônes et splash** : générés depuis `../public/images/logo.jpg` par `D:\gradle-home\tools\make-icons.ps1` (System.Drawing, aucun téléchargement) :
   - App Client : logo sur fond crème (`#F5E9D3`) → `android/app/src/main/res/`
   - App Livreur : logo sur fond olive (`#363C14`) → `android/app/src/courier/res/`

   Après un changement de logo :
   ```powershell
   powershell -ExecutionPolicy Bypass -File D:\gradle-home\tools\make-icons.ps1
   ```
   puis recompiler les APK.

---

## 7. Notes de configuration (PC de développement)

- **JDK** : Gradle 8.2.1 (Capacitor 6) ne fonctionne pas avec JDK 21+. Utilisez JDK 17 ou 18 pour la compilation, par exemple :
  `$env:JAVA_HOME="D:\jdks\corretto-18.0.2"`
- **compileSdk** est réglé sur `36` dans `android/variables.gradle` (plateforme déjà installée) ; `targetSdk` reste `34`.
- **Tout est sur D:** (le disque C: est presque plein). Variables utilisateur Windows déjà réglées :
  - `ANDROID_HOME=D:\Android\Sdk`
  - `ANDROID_USER_HOME=D:\Android\user` (clé debug + émulateur)
  - `JAVA_HOME=D:\jdks\corretto-18.0.2`
  - `GRADLE_USER_HOME=D:\gradle-home`
  - `TEMP` / `TMP=D:\Temp`
  - `npm_config_cache=D:\npm-cache`

  `android/local.properties` contient `sdk.dir=D:/Android/Sdk`.
- L'import automatique du dossier `android/` par l'extension Java/Gradle de VS Code est désactivé dans `.vscode/settings.json` (il retéléchargeait Gradle sur C:).
- **Base de données** : Laragon MySQL doit écouter sur le port 3306. Le service Windows `MySQL80` doit rester arrêté (démarrage manuel), sinon Laravel s'y connecte et renvoie `Access denied for user 'root'`.
- **Base vide / neuve** : `php artisan migrate:fresh` charge `database/schema/mysql-schema.sql` (le client `mysql` de Laragon doit être dans le `PATH`), puis `php artisan db:seed --class=UserSeeder` crée les comptes de démo.
