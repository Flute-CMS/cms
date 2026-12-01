// Raises a dev server when none is running (always with E2E_FRESH_SERVER=1) and remembers it for teardown.
import { spawn, spawnSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

export const HERE = path.dirname(fileURLToPath(import.meta.url));
export const ROOT = path.resolve(HERE, '..', '..', '..');
export const E2E_DIR = path.resolve(HERE, '..');
export const BASE = process.env.FLUTE_URL || 'http://localhost:8088';
const { hostname: HOST, port: URL_PORT } = new URL(BASE);
const PORT = Number(URL_PORT) || 80;
const WINDOWS = process.platform === 'win32';
const STATE_FILE = path.join(E2E_DIR, '.runtime', 'server.json');
const SERVE_LOG = path.join(ROOT, 'storage', 'logs', 'serve.stdout.log');

const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

async function healthOk() {
  try {
    const r = await fetch(BASE + '/health', { signal: AbortSignal.timeout(4000) });
    return r.status === 200;
  } catch {
    return false;
  }
}

function portListeners() {
  try {
    if (!WINDOWS) {
      const out = spawnSync('lsof', ['-nP', '-t', `-iTCP:${PORT}`, '-sTCP:LISTEN'], { encoding: 'utf8' }).stdout || '';
      return [...new Set(out.split(/\s+/).filter(Boolean))];
    }
    const out = spawnSync('netstat', ['-ano', '-p', 'tcp'], { encoding: 'utf8' }).stdout || '';
    const pids = out.split(/\r?\n/)
      .filter((l) => l.includes(`:${PORT}`) && l.includes('LISTENING'))
      .map((l) => l.trim().split(/\s+/).pop())
      .filter(Boolean);
    return [...new Set(pids)];
  } catch {
    return [];
  }
}

function killTree(pid) {
  if (WINDOWS) {
    spawnSync('taskkill', ['/PID', String(pid), '/T', '/F'], { stdio: 'ignore' });
    return;
  }
  for (const target of [-Number(pid), Number(pid)]) {
    try {
      process.kill(target, 'SIGTERM');
      return;
    } catch {
    }
  }
}

// Returns { owned, pid }: owned=true when this run started the server and must
// stop it in teardown. Reuses an already-healthy stack unless E2E_FRESH_SERVER=1.
export async function ensureServer() {
  const fresh = process.env.E2E_FRESH_SERVER === '1';

  if (!fresh && (await healthOk())) {
    return { owned: false, pid: null };
  }

  for (const pid of portListeners()) killTree(pid);
  await sleep(800);

  fs.mkdirSync(path.dirname(SERVE_LOG), { recursive: true });
  fs.mkdirSync(path.dirname(STATE_FILE), { recursive: true });
  const out = fs.openSync(SERVE_LOG, 'a');
  const child = spawn('php', ['flute', 'serve', '--host', HOST, '--port', String(PORT)], {
    cwd: ROOT,
    detached: true,
    stdio: ['ignore', out, out],
    windowsHide: true,
  });
  child.unref();
  fs.closeSync(out);

  const pid = child.pid;
  let up = false;
  for (let i = 0; i < 90; i += 1) {
    if (await healthOk()) {
      up = true;
      break;
    }
    await sleep(1000);
  }
  if (!up) {
    throw new Error(`dev server did not become healthy on ${BASE}; see ${SERVE_LOG}`);
  }

  const state = { owned: true, pid };
  fs.writeFileSync(STATE_FILE, JSON.stringify(state));
  return state;
}

// Stop the server this run started (no-op when reusing an external one).
export function stopOwnedServer() {
  if (!fs.existsSync(STATE_FILE)) return;
  try {
    const { owned, pid } = JSON.parse(fs.readFileSync(STATE_FILE, 'utf8'));
    if (owned && pid) killTree(pid);
  } catch {
  }
  fs.rmSync(STATE_FILE, { force: true });
}
