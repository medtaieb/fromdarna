// Copie la config Capacitor de l'app Livreur dans le flavor "courier" Android.
// Lancé automatiquement par `npm run cap:sync` après `npx cap sync android`.
const fs = require('fs');
const path = require('path');

const src = path.join(__dirname, 'capacitor.courier.config.json');
const destDir = path.join(__dirname, 'android', 'app', 'src', 'courier', 'assets');
const dest = path.join(destDir, 'capacitor.config.json');

const config = JSON.parse(fs.readFileSync(src, 'utf8'));
fs.mkdirSync(destDir, { recursive: true });
fs.writeFileSync(dest, JSON.stringify(config, null, '\t') + '\n');
console.log(`[courier] ${path.relative(__dirname, src)} -> ${path.relative(__dirname, dest)} (${config.server && config.server.url})`);
