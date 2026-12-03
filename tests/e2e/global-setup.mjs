import { spawnSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { request } from '@playwright/test';

import { wireLogin } from './helpers/auth.mjs';
import { ensureServer, ROOT, E2E_DIR } from './helpers/server.mjs';

const AUTH_FILE = path.join(E2E_DIR, '.auth', 'admin.json');

function php(args, { fatal = true } = {}) {
  const r = spawnSync('php', args, { cwd: ROOT, encoding: 'utf8' });
  if (fatal && r.status !== 0) {
    throw new Error(`php ${args.join(' ')} failed (${r.status}): ${r.stderr || r.stdout}`);
  }
  return r;
}

export default async function globalSetup() {
  if (process.env.E2E_INSTALLER_FULL === '1') {
    await ensureServer();
    return;
  }

  // Self-heals an existing dev DB; an unreachable MySQL is not the suite's to fix.
  php(['flute', 'migrate'], { fatal: true });

  await ensureServer();

  // Stale compiled admin routes drop pages.
  php(['flute', 'cache:clear'], { fatal: false });
  php([path.join(E2E_DIR, 'ensure-admin.php')], { fatal: true });

  const ctx = await request.newContext({ baseURL: process.env.FLUTE_URL || 'http://localhost:8088' });
  try {
    await wireLogin(ctx);
    await ctx.storageState({ path: AUTH_FILE });
  } finally {
    await ctx.dispose();
  }

  fs.accessSync(AUTH_FILE, fs.constants.R_OK);
}
