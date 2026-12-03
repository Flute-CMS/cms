import { spawnSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const HERE = path.dirname(fileURLToPath(import.meta.url));
const E2E_DIR = path.resolve(HERE, '..');
const ROOT = path.resolve(E2E_DIR, '..', '..');

function run(cmd, args, cwd) {
  const r = spawnSync(cmd, args, { cwd, stdio: 'inherit', shell: process.platform === 'win32' });
  if (r.status !== 0) process.exit(r.status ?? 1);
}

if (!fs.existsSync(path.join(E2E_DIR, 'node_modules'))) {
  console.log('[e2e] installing Node deps…');
  run('npm', ['install'], E2E_DIR);
}

if (!fs.existsSync(path.join(ROOT, 'vendor', 'autoload.php'))) {
  console.log('[e2e] installing Composer deps…');
  run('composer', ['install', '--no-interaction'], ROOT);
}

console.log('[e2e] dependencies ready');
