import fs from 'node:fs';
import path from 'node:path';

const rawUrl = (process.argv[2] || '').trim().replace(/\/+$/, '');
if (!rawUrl || !/^https?:\/\/.+/i.test(rawUrl)) {
  console.error('Usage: npm run set-url -- https://votre-domaine.up.railway.app');
  process.exit(1);
}

const isHttps = rawUrl.startsWith('https://');
const targets = [
  { file: 'capacitor.config.json', pathSuffix: '/restaurants' },
  { file: 'capacitor.courier.config.json', pathSuffix: '/equipe/connexion' },
];

for (const { file, pathSuffix } of targets) {
  const fullPath = path.resolve(process.cwd(), file);
  const cfg = JSON.parse(fs.readFileSync(fullPath, 'utf8'));
  cfg.server = {
    ...(cfg.server || {}),
    url: `${rawUrl}${pathSuffix}`,
    cleartext: !isHttps,
    androidScheme: 'https',
  };
  fs.writeFileSync(fullPath, JSON.stringify(cfg, null, 2) + '\n', 'utf8');
  console.log(`Updated ${file} -> ${cfg.server.url}`);
}
