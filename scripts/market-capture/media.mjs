import { execFileSync } from 'node:child_process';
import { linkSync, mkdtempSync, rmSync, statSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

export const OUT_WIDTH = 1600;
export const OUT_HEIGHT = 1000;
const FPS = 30;
const MIN_SECONDS = 5;
const MAX_SECONDS = 12;
const MAX_IMAGE = 5 << 20;
const MAX_VIDEO = 30 << 20;

const run = (bin, args) => execFileSync(bin, args, { stdio: ['ignore', 'ignore', 'pipe'] });

// `crop` holds fractions of the source frame, so stills and screencast frames of any pixel density crop alike;
// the result is always exactly 1600x1000.
const frameFilter = (crop) =>
  `crop=iw*${crop.width}:ih*${crop.height}:iw*${crop.x}:ih*${crop.y},scale=${OUT_WIDTH}:${OUT_HEIGHT}:flags=lanczos`;

function ensureSize(file, limit) {
  const size = statSync(file).size;
  if (size > limit) {
    throw new Error(`${file} is ${(size / 1048576).toFixed(1)} MB, over the market limit`);
  }
}

export function writeWebp(png, out, crop) {
  const dir = mkdtempSync(join(tmpdir(), 'market-still-'));
  try {
    const scaled = join(dir, 'scaled.png');
    run('ffmpeg', ['-y', '-loglevel', 'error', '-i', png, '-vf', frameFilter(crop), scaled]);
    run('cwebp', ['-quiet', '-q', '88', '-m', '6', scaled, '-o', out]);
    ensureSize(out, MAX_IMAGE);
  } finally {
    rmSync(dir, { recursive: true, force: true });
  }
}

/**
 * Turns screencast frames (each shown from its own timestamp until the next one) into an mp4, a webm and a webp
 * poster of the first frame, all silent.
 * @param {{data: Buffer, t: number}[]} frames
 * @returns {number} the clip length in seconds
 */
export function writeClip(frames, endTime, base, crop) {
  frames.sort((a, b) => a.t - b.t);
  const seconds = endTime - frames[0].t;
  if (seconds < MIN_SECONDS || seconds > MAX_SECONDS) {
    throw new Error(`${base}: the clip runs ${seconds.toFixed(1)} s, keep it within ${MIN_SECONDS}-${MAX_SECONDS} s`);
  }

  const dir = mkdtempSync(join(tmpdir(), 'market-clip-'));
  try {
    frames.forEach((frame, i) => writeFileSync(join(dir, `f${i}.jpg`), frame.data));
    // A steady 30 fps sequence of hard links to whichever frame is on screen at each tick: the concat demuxer
    // stretches frames shorter than its 25 fps default, which made a clip run seconds longer than it was filmed.
    for (let tick = 0, shown = 0; tick < Math.round(seconds * FPS); tick += 1) {
      while (shown + 1 < frames.length && frames[shown + 1].t <= frames[0].t + tick / FPS) shown += 1;
      linkSync(join(dir, `f${shown}.jpg`), join(dir, `${String(tick).padStart(5, '0')}.jpg`));
    }

    const input = ['-y', '-loglevel', 'error', '-framerate', String(FPS), '-i', join(dir, '%05d.jpg')];
    const vf = `${frameFilter(crop)}:out_range=tv,format=yuv420p`;
    run('ffmpeg', [...input, '-vf', vf, '-an', '-c:v', 'libx264', '-preset', 'slow', '-crf', '20',
      '-movflags', '+faststart', `${base}.mp4`]);
    run('ffmpeg', [...input, '-vf', vf, '-an', '-c:v', 'libvpx-vp9', '-crf', '32', '-b:v', '0', '-row-mt', '1',
      `${base}.webm`]);
    ensureSize(`${base}.mp4`, MAX_VIDEO);
    ensureSize(`${base}.webm`, MAX_VIDEO);

    writeWebp(join(dir, 'f0.jpg'), `${base}-poster.webp`, crop);

    return seconds;
  } finally {
    rmSync(dir, { recursive: true, force: true });
  }
}
