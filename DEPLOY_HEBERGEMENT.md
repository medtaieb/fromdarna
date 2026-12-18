# Guide de mise en ligne 24h/24 · FromDarna (Accès partout dans le monde)

Pour ouvrir **FromDarna** (Web + App Android Client + App Android Livreur) depuis **n'importe quel Wi-Fi, 4G/5G et même lorsque votre PC est éteint**, déployez ce dépôt GitHub sur un hébergement Cloud :

---

## Option 1 — Déploiement rapide sur Railway (Recommandé : Laravel + MySQL inclus)
1. Créez un compte sur **railway.app** (connexion via GitHub).
2. Cliquez sur **New Project → Deploy from GitHub repo → `medtaieb/fromdarna`**.
3. Ajoutez une base de données : **+ New → Database → Add MySQL**.
4. Dans l'onglet **Variables** du service Web, configurez :
   - `APP_ENV=production`
   - `APP_DEBUG=false`
   - `APP_URL=https://VOTRE-SOUS-DOMAINE.up.railway.app`
   - `APP_KEY=` (copiez celle de votre `.env` ou générez-en une)
   - `DB_CONNECTION=mysql`
   - `DB_HOST=${{MySQL.MYSQLHOST}}`
   - `DB_PORT=${{MySQL.MYSQLPORT}}`
   - `DB_DATABASE=${{MySQL.MYSQLDATABASE}}`
   - `DB_USERNAME=${{MySQL.MYSQLUSER}}`
   - `DB_PASSWORD=${{MySQL.MYSQLPASSWORD}}`
   - `SEED_ON_BOOT=true` *(au premier démarrage pour remplir zones/produits de démo, puis passez à `false`)*
5. Railway détecte automatiquement le **`Dockerfile`** : il exécute `migrate`, crée le lien `storage`, met en cache et démarre sur HTTPS !

---

## Option 2 — Tout VPS / Hébergement PHP + MySQL (Hostinger, OVH, o2switch...)
1. Importez le dépôt Git sur le serveur et pointez le DocumentRoot sur `/public`.
2. Créez la base MySQL `fromdarna` et remplissez `.env` (`APP_ENV=production`, `APP_URL=https://votre-domaine.tn`).
3. Exécutez :
   ```bash
   composer install --no-dev --optimize-autoloader
   php artisan migrate --force
   php artisan storage:link
   php artisan optimize
   ```

---

## Étape finale : Brancher l'app Android
Une fois votre URL HTTPS en ligne (ex: `https://fromdarna.up.railway.app` ou `https://fromdarna.tn`) :
1. Mettez cette URL dans `mobile-android/capacitor.config.json` (`.../restaurants`) et `mobile-android/capacitor.courier.config.json` (`.../equipe/connexion`).
2. Lancez `npx cap sync android` puis `.\gradlew assembleDebug`.
3. Votre APK fonctionne **partout** (tous Wi-Fi, 4G, 5G) 24h/24 sur la même base de données !
