import { existsSync, readdirSync, readFileSync, statSync } from 'node:fs';
import { extname, join, relative } from 'node:path';

// Mirrors what the platform checks when it registers a version, so a bad page fails here and not after upload.
const KINDS = { '.png': 'image', '.jpg': 'image', '.jpeg': 'image', '.webp': 'image', '.mp4': 'video', '.webm': 'video' };
const LIMITS = { image: 5 << 20, video: 30 << 20 };
const DOCS = /^[a-z0-9][a-z0-9/_-]{0,200}(#[a-z0-9_-]{1,64})?$/;
const GAME = /^[a-z0-9][a-z0-9-]{0,31}$/;
const LOCALE = /^[a-z]{2}(-[A-Z]{2})?$/;
// Capture scenarios and the stand data they need stay in the folder for the next release; the build leaves them out.
const TOOLING = new Set(['capture.json', 'seed.sql', 'seed.php']);

const files = (dir) =>
  readdirSync(dir, { withFileTypes: true }).flatMap((e) =>
    e.isDirectory() ? files(join(dir, e.name)) : [join(dir, e.name)]);

const fits = (s, min, max) => typeof s === 'string' && [...s.trim()].length >= min && [...s.trim()].length <= max;

/** @returns {string[]} problems, empty when the folder would pass */
export function checkMarket(dir) {
  const problems = [];
  const names = files(dir).map((f) => relative(dir, f)).filter((n) => !TOOLING.has(n));
  if (!names.includes('market.json')) {
    return ['market.json is missing'];
  }
  if (names.length > 40) {
    problems.push(`${names.length} files, at most 40`);
  }
  for (const name of names.filter((n) => n !== 'market.json')) {
    const kind = KINDS[extname(name).toLowerCase()];
    if (!kind) {
      problems.push(`${name}: only png, jpg, webp, mp4 and webm may sit in market/`);
    } else if (statSync(join(dir, name)).size > LIMITS[kind]) {
      problems.push(`${name}: over the ${kind} size limit`);
    }
  }

  const market = JSON.parse(readFileSync(join(dir, 'market.json'), 'utf8'));
  for (const game of market.games ?? []) {
    if (!GAME.test(game)) problems.push(`game "${game}" is not a catalog tag`);
  }
  const locales = Object.entries(market.locales ?? {});
  if (locales.length === 0) problems.push('no locales');
  // A warning, not a problem: the platform accepts the page, Ukrainian visitors just read the English text.
  if (market.locales?.ru && market.locales?.en && !market.locales?.uk) console.warn('market: warning: ru and en but no uk');

  for (const [lang, copy] of locales) {
    const at = (what) => `${lang}: ${what}`;
    if (!LOCALE.test(lang)) problems.push(at('bad locale code'));
    if (copy.name !== undefined && (!fits(copy.name, 0, 60) || copy.name.includes('\n'))) problems.push(at('name must be one line, up to 60'));
    if (!fits(copy.summary, 1, 160) || copy.summary.includes('\n')) problems.push(at('summary must be one line, 1-160'));
    if ((copy.about ?? '').length > 1500) problems.push(at('about over 1500'));
    if (/—/.test(copy.summary + (copy.about ?? ''))) problems.push(at('long dash in summary or about'));
    if ((copy.features ?? []).length > 12) problems.push(at('more than 12 features'));
    for (const f of copy.features ?? []) {
      const where = (what) => at(`"${f.title}": ${what}`);
      if (!fits(f.title, 1, 80)) problems.push(where('title must be 1-80'));
      if (!fits(f.text, 1, 280) || /\n/.test(f.title + f.text)) problems.push(where('text must be one line, 1-280'));
      if (f.docs && !DOCS.test(f.docs)) problems.push(where(`docs "${f.docs}" is not a docs path`));
      if (/—/.test(f.title + f.text)) problems.push(where('long dash in the copy'));
      if (!f.media) {
        if (f.poster) problems.push(where('poster without media'));
        continue;
      }
      const kind = KINDS[extname(f.media).toLowerCase()];
      if (!kind || !existsSync(join(dir, f.media))) problems.push(where(`media ${f.media} is missing`));
      if (kind === 'image' && f.poster) problems.push(where('an image takes no poster'));
      if (kind === 'video' && (!f.poster || KINDS[extname(f.poster).toLowerCase()] !== 'image' || !existsSync(join(dir, f.poster)))) {
        problems.push(where('a video needs a poster image beside it'));
      }
    }
  }

  return problems;
}
