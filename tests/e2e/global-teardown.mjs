// Stops only a dev server this run started; an externally-provided stack is left alone.
import { spawnSync } from 'node:child_process';
import path from 'node:path';

import { ROOT, E2E_DIR, stopOwnedServer } from './helpers/server.mjs';

export default function globalTeardown() {
  spawnSync('php', [path.join(E2E_DIR, 'run-cleanup.php')], { cwd: ROOT, stdio: 'ignore' });
  stopOwnedServer();
}
