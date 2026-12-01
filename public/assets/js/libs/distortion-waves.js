/*! distortion-waves 0.1.0 (MIT, Jakub Antalik) | https://github.com/Jakubantalik/Libraries.dev — FORK: model.ts + renderer.ts only (controller, capture and React wrapper dropped), bundled as a classic script exposing window.DistortionWaves */
var DistortionWaves = (() => {
  var __defProp = Object.defineProperty;
  var __getOwnPropDesc = Object.getOwnPropertyDescriptor;
  var __getOwnPropNames = Object.getOwnPropertyNames;
  var __hasOwnProp = Object.prototype.hasOwnProperty;
  var __defNormalProp = (obj, key, value) => key in obj ? __defProp(obj, key, { enumerable: true, configurable: true, writable: true, value }) : obj[key] = value;
  var __export = (target, all) => {
    for (var name in all)
      __defProp(target, name, { get: all[name], enumerable: true });
  };
  var __copyProps = (to, from, except, desc) => {
    if (from && typeof from === "object" || typeof from === "function") {
      for (let key of __getOwnPropNames(from))
        if (!__hasOwnProp.call(to, key) && key !== except)
          __defProp(to, key, { get: () => from[key], enumerable: !(desc = __getOwnPropDesc(from, key)) || desc.enumerable });
    }
    return to;
  };
  var __toCommonJS = (mod) => __copyProps(__defProp({}, "__esModule", { value: true }), mod);
  var __publicField = (obj, key, value) => __defNormalProp(obj, typeof key !== "symbol" ? key + "" : key, value);

  // entry.ts
  var entry_exports = {};
  __export(entry_exports, {
    PALETTES: () => PALETTES,
    WaveRenderer: () => WaveRenderer,
    defaultStyle: () => defaultStyle,
    duration: () => duration,
    hexToRgb: () => hexToRgb,
    makeParticles: () => makeParticles,
    newFront: () => newFront,
    particleAt: () => particleAt,
    rimLumps: () => rimLumps,
    singlePalette: () => singlePalette,
    smooth: () => smooth,
    waveFront: () => waveFront
  });

  // src/model.ts
  var PALETTES = {
    colorful: {
      colors: [[255, 201, 21], [126, 196, 255], [180, 40, 230], [235, 100, 160], [255, 176, 122], [154, 160, 255], [127, 217, 238]],
      ahead: [255, 122, 182],
      behind: [90, 190, 255]
    },
    green: {
      colors: [[53, 186, 0], [140, 235, 90], [0, 196, 110], [190, 250, 130], [40, 160, 60], [110, 225, 160], [90, 210, 40]],
      ahead: [196, 255, 120],
      behind: [0, 150, 70]
    },
    ocean: {
      colors: [[40, 120, 255], [90, 200, 255], [20, 80, 200], [120, 230, 240], [60, 150, 255], [150, 180, 255], [0, 180, 220]],
      ahead: [150, 230, 255],
      behind: [30, 70, 220]
    },
    sunset: {
      colors: [[255, 140, 60], [255, 90, 120], [255, 200, 80], [240, 70, 90], [255, 170, 120], [220, 90, 200], [255, 120, 80]],
      ahead: [255, 220, 120],
      behind: [200, 60, 160]
    },
    mono: {
      colors: [[240, 240, 245], [200, 205, 215], [255, 255, 255], [170, 175, 190], [225, 228, 235], [190, 195, 205], [245, 245, 250]],
      ahead: [255, 255, 255],
      behind: [160, 165, 180]
    }
  };
  var mix = (a, b, t) => [a[0] + (b[0] - a[0]) * t, a[1] + (b[1] - a[1]) * t, a[2] + (b[2] - a[2]) * t];
  function singlePalette(c) {
    return {
      colors: [c, mix(c, [255, 255, 255], 0.25), c, mix(c, [0, 0, 0], 0.15)],
      ahead: mix(c, [255, 255, 255], 0.45),
      behind: mix(c, [0, 0, 0], 0.3)
    };
  }
  function hexToRgb(hex) {
    const v = parseInt(hex.replace("#", ""), 16);
    return [v >> 16 & 255, v >> 8 & 255, v & 255];
  }
  function defaultStyle(type) {
    const base = {
      type,
      anticipation: 0.5,
      travel: 2.28,
      launchGap: 0,
      linger: -0.35,
      rimFade: 3.03,
      returnSpeed: 1.45,
      pull: 24,
      inhale: 56,
      gatherGlow: 0.33,
      gatherDots: 1,
      amplitude: 34,
      lensWidth: 150,
      aberration: 0.78,
      swell: 22,
      blur: 18,
      blurAhead: 90,
      blurBehind: 240,
      lead: 130,
      tail: 300,
      strength: 0.92,
      rimWidth: 14,
      rimUnevenness: 1,
      rimStrength: 0.82,
      rimSoftness: 343,
      cornerRadius: 62,
      rimPulse: 0.6,
      hairlineWidth: 1.5,
      hairlineOpacity: 0.9,
      hairlineWhite: 0.95,
      hairlineLinger: 0.47,
      hairlineFade: 3,
      orientation: 0.5,
      particleCount: 64,
      particleSize: 1.8,
      particleReach: 150,
      particleFlight: 30,
      particleGap: 24,
      particleLife: 2.19,
      particleSpread: 1,
      palette: PALETTES.colorful
    };
    if (type !== "center") return base;
    return {
      ...base,
      anticipation: 0.25,
      travel: 3.43,
      rimFade: 2.51,
      hairlineLinger: 0.96,
      strength: 0.6,
      rimStrength: 0.6,
      aberration: 0,
      gatherGlow: 0,
      gatherDots: 0,
      particleCount: 89,
      particleLife: 3.93,
      particleSpread: 0.64,
      palette: PALETTES.green,
      cornerRadius: 48,
      pull: 14.4,
      inhale: 33.6,
      amplitude: 20.4,
      lensWidth: 90,
      swell: 13.2,
      blur: 10.8,
      blurAhead: 54,
      blurBehind: 144,
      lead: 78,
      tail: 180,
      rimSoftness: 205.8,
      particleReach: 90,
      particleFlight: 18,
      particleGap: 11
    };
  }
  function duration(s) {
    return s.anticipation + Math.max(s.travel * 0.6, s.linger + s.rimFade, s.linger + s.hairlineLinger + s.hairlineFade, s.particleLife);
  }
  function bezierEase(x1, y1, x2, y2) {
    const b = (s, a, c) => {
      const r = 1 - s;
      return 3 * r * r * s * a + 3 * r * s * s * c + s * s * s;
    };
    return (x) => {
      if (x <= 0) return 0;
      if (x >= 1) return 1;
      let lo = 0;
      let hi = 1;
      for (let i = 0; i < 24; i++) {
        const s = (lo + hi) / 2;
        if (b(s, x1, x2) < x) lo = s;
        else hi = s;
      }
      return b((lo + hi) / 2, y1, y2);
    };
  }
  var EASING = bezierEase(0.22, 1, 0.36, 1);
  var curve = [0.22, 1, 0.36, 1];
  var curveFn = EASING;
  function frontEasing(s) {
    var _a, _b, _c, _d;
    const a = (_a = s.easeX1) != null ? _a : 0.22;
    const b = (_b = s.easeY1) != null ? _b : 1;
    const c = (_c = s.easeX2) != null ? _c : 0.36;
    const d = (_d = s.easeY2) != null ? _d : 1;
    if (a === 0.22 && b === 1 && c === 0.36 && d === 1) return EASING;
    if (a !== curve[0] || b !== curve[1] || c !== curve[2] || d !== curve[3]) {
      curve = [a, b, c, d];
      curveFn = bezierEase(Math.min(Math.max(a, 0), 1), b, Math.min(Math.max(c, 0), 1), d);
    }
    return curveFn;
  }
  var RIM_EASING = bezierEase(0.42, 0, 0.58, 1);
  var smooth = (a, b, x) => {
    const t = Math.min(Math.max((x - a) / (b - a), 0), 1);
    return t * t * (3 - 2 * t);
  };
  function newFront() {
    return {
      ox: 0,
      oy: 0,
      tilt: 0,
      spine: 0,
      radius: 0,
      moved: 0,
      squash: 1,
      time: 0,
      energy: 0,
      swell: 0,
      width: 0,
      height: 0,
      gravity: 0,
      glow: 0,
      clearRadius: 0,
      hairClearRadius: 0,
      rim: 0,
      sparkle: 0,
      flying: 0,
      launched: false,
      hasCleared: false,
      ring: false,
      sideways: false,
      hold: 0
    };
  }
  var COVER_ZONE = 60;
  var ARC_SQUASH = 1.4;
  var RELEASE = 0.22;
  var GATHERED_GLOW = 0.5;
  var OVERSHOOT = 100;
  var MAX_TILT = 0.45;
  var SETTLE_START = 0.2;
  var SETTLE_END = 0.55;
  function waveFront(progress, source, width, height, style, focus, out) {
    const dur = duration(style);
    const t = Math.min(Math.max(progress, 0), 1) * dur;
    const sinceLaunch = t - style.anticipation;
    const gathered = smooth(0, Math.max(style.anticipation, 1e-3), t);
    const x = Math.min(Math.max(sinceLaunch / style.travel, 0), 1);
    const moved = frontEasing(style)(x);
    const ring = style.type === "center";
    const sideways = style.type === "horizontal";
    const fullSquash = ring ? 1 : ARC_SQUASH;
    const midX = source.x + source.w / 2;
    const midY = source.y + source.h / 2;
    const startRadius = Math.min(source.w, source.h) / 2;
    const length = sideways ? source.h : source.w;
    const startSpine = ring ? 0 : Math.max(0, length / 2 - startRadius);
    const turned = sideways ? Math.PI / 2 : 0;
    const ax = Math.cos(turned);
    const ay = Math.sin(turned);
    let lean = 0;
    if (!ring && focus) {
      const off = sideways ? focus.y - midY : focus.x - midX;
      lean = Math.min(Math.max(off / Math.max(length / 2, 1), -1), 1);
    }
    const fullShift = lean * length / 2 * style.orientation;
    const fullLean = lean * style.orientation * MAX_TILT;
    const fullTilt = turned + fullLean;
    const opening = smooth(0, 0.45, moved);
    const cs = Math.cos(fullTilt);
    const sn = Math.sin(fullTilt);
    let reach = 0;
    for (let i = 0; i < 4; i++) {
      const dx = (i & 1 ? width : 0) - midX - fullShift * ax;
      const dy = (i & 2 ? height : 0) - midY - fullShift * ay;
      reach = Math.max(reach, Math.hypot((cs * dx + sn * dy) * fullSquash, -sn * dx + cs * dy));
    }
    const crossed = reach + (style.swell + COVER_ZONE) * fullSquash;
    const settling = 1 - smooth(SETTLE_START, SETTLE_END, x);
    const launchRadius = startRadius + Math.max(style.launchGap, 0);
    const radius = sinceLaunch < 0 ? launchRadius + style.inhale * (1 - gathered) : launchRadius + (crossed + OVERSHOOT - launchRadius) * moved;
    const gatheredGlow = Math.min(GATHERED_GLOW * Math.max(style.gatherGlow, 0), 1);
    const clearStart = startRadius - style.rimSoftness;
    const clearEnd = reach + (style.rimSoftness + style.swell) * fullSquash;
    const f = out != null ? out : newFront();
    const facing = smooth(0, 0.1, moved);
    f.ox = midX + fullShift * facing * ax;
    f.oy = midY + fullShift * facing * ay;
    f.tilt = turned + fullLean * facing;
    f.spine = startSpine * (1 - opening);
    f.radius = radius;
    f.moved = moved;
    f.squash = 1 + (fullSquash - 1) * smooth(0, 0.5, moved);
    f.time = t;
    f.energy = smooth(0, 0.05, x) * settling;
    f.swell = style.swell * smooth(0, 0.3, moved);
    f.width = width;
    f.height = height;
    f.gravity = style.pull * gathered * (1 - smooth(0, RELEASE, sinceLaunch));
    f.glow = sinceLaunch < 0 ? gatheredGlow * gathered : (gatheredGlow + (1 - gatheredGlow) * smooth(0, 0.07, x)) * settling;
    f.clearRadius = clearStart + (clearEnd - clearStart) * RIM_EASING((sinceLaunch - style.linger) / Math.max(style.rimFade, 0.01));
    f.hairClearRadius = clearStart + (clearEnd - clearStart) * RIM_EASING((sinceLaunch - style.linger - style.hairlineLinger) / Math.max(style.hairlineFade, 0.01));
    f.rim = style.rimStrength * smooth(0, 0.1, x) * (1 - smooth(0.9, 1, t / dur));
    f.sparkle = smooth(0, Math.max(style.anticipation, 1e-3) * 0.35, t);
    f.flying = Math.max(sinceLaunch, 0);
    f.launched = sinceLaunch > 0;
    f.hasCleared = radius > crossed;
    f.ring = ring;
    f.sideways = sideways;
    f.hold = ring ? startRadius : 0;
    return f;
  }
  var LUMPS = 7;
  var LUMP_BUFFER = new Float32Array(LUMPS * 3);
  var lumpHash = (i, a, b) => {
    const v = Math.sin(i * a + b) * 43758.5453;
    return v - Math.floor(v);
  };
  function rimLumps(time, width, height, cornerRadius, pulse) {
    const ex = Math.max(width / 2 - cornerRadius, 0);
    const ey = Math.max(height / 2 - cornerRadius, 0);
    const perimeter = 4 * (ex + ey + 0.5 * Math.PI * cornerRadius);
    const out = LUMP_BUFFER;
    for (let i = 0; i < LUMPS; i++) {
      const a = lumpHash(i, 12.9898, 1.3);
      const b = lumpHash(i, 78.233, 4.1);
      const c = lumpHash(i, 39.425, 2.7);
      const centre = perimeter * (i + 0.35 * a) / LUMPS + time * (-22 + 44 * b) * (1 + 2 * pulse);
      const length = perimeter / LUMPS * (0.2 + 0.25 * c);
      const breath = (0.25 + 0.3 * pulse) * Math.sin(time * (1.1 + 1.2 * a) * (1 + pulse) + i * 2.4);
      out[i * 3] = centre;
      out[i * 3 + 1] = length;
      out[i * 3 + 2] = (0.2 + 2.6 * b) * (1 + breath);
    }
    return out;
  }
  var FAN = 0.22;
  var BOW = 0.3;
  var pHash = (i, n, salt) => {
    const v = Math.sin(i * 12.9898 + n * 78.233 + salt * 37.719) * 43758.5453;
    return v - Math.floor(v);
  };
  function makeParticles(style) {
    const out = [];
    for (let k = 0; k < Math.round(style.particleCount); k++) {
      const i = k + 1;
      const scatter = (step) => i * step % 1;
      const small = scatter(0.5497004779);
      out.push({
        index: i,
        column: (scatter(0.7548776662) * 2 - 1) * 0.92,
        heading: scatter(0.7548776662) * 2 * Math.PI,
        pace: 0.35 + 0.72 * Math.sqrt(scatter(0.8191725134)),
        drift: 15 + 50 * scatter(0.6710436067),
        sway: 3 + 11 * scatter(0.4142135624),
        swayRate: 2.5 + 3.5 * scatter(0.7320508076),
        twinkleRate: 8 + 12 * scatter(0.2360679775),
        phase: scatter(0.6180339887) * 2 * Math.PI,
        life: style.particleLife * (0.4 + 0.6 * scatter(0.6457513111)),
        size: style.particleSize * (0.55 + 0.45 * small * small),
        brightness: 0.3 + 0.7 * scatter(0.6055512755),
        hop: 0.16 + 0.14 * scatter(0.1231056256),
        hopOffset: scatter(0.472135955)
      });
    }
    return out;
  }
  function particleAt(p, front, source, style, out = { x: 0, y: 0, a: 0 }) {
    const twinkle = 0.5 + 0.5 * Math.sin(front.time * p.twinkleRate + p.phase);
    const glint = p.brightness * (0.7 + 0.3 * twinkle);
    const spread = Math.min(Math.max(style.particleSpread, 0), 1);
    const midX = source.x + source.w / 2;
    const midY = source.y + source.h / 2;
    if (!front.launched) {
      const hops = front.time / p.hop + p.hopOffset;
      const count = Math.floor(hops);
      const along = hops - count;
      const hopping = smooth(0, 0.25, along) * (1 - smooth(0.55, 1, along));
      const ending = 1 - smooth(style.anticipation * 0.75, style.anticipation, front.time);
      const a2 = front.sparkle * hopping * ending * glint * style.gatherDots;
      if (front.ring) {
        const angle = pHash(p.index, count, 1) * 2 * Math.PI;
        const nearest2 = Math.min(source.w, source.h) / 2 + style.particleGap + style.particleFlight;
        const away2 = nearest2 + Math.max(style.particleReach - nearest2, 0) * pHash(p.index, count, 2);
        const d = away2 - style.particleFlight * along * along;
        out.x = midX + Math.cos(angle) * d;
        out.y = midY + Math.sin(angle) * d;
        out.a = a2;
        return out;
      }
      const half = (front.sideways ? source.h : source.w) / 2;
      const face = (front.sideways ? source.w : source.h) / 2;
      const x = (pHash(p.index, count, 1) * 2 - 1) * (half + 24);
      const nearest = style.particleGap + style.particleFlight;
      const away = nearest + Math.max(style.particleReach - nearest, 0) * pHash(p.index, count, 2);
      const corner = Math.min(source.w, source.h) / 2;
      const far = face + away;
      const landing = Math.min(Math.max(x, -half + corner), half - corner);
      const startX = front.sideways ? midX + far : midX + x;
      const startY = front.sideways ? midY + x : midY - far;
      const dx = (front.sideways ? midX + face : midX + landing) - startX;
      const dy = (front.sideways ? midY + landing : midY - face) - startY;
      const len = Math.max(Math.hypot(dx, dy), 1);
      const travelled = style.particleFlight * along * along;
      out.x = startX + dx / len * travelled;
      out.y = startY + dy / len * travelled;
      out.a = a2;
      return out;
    }
    const burning = 1 - smooth(p.life * 0.55, p.life, front.flying);
    const a = burning * glint;
    const swaying = p.sway * Math.sin(p.swayRate * front.flying + p.phase) * Math.min(front.flying / 0.25, 1);
    if (front.ring) {
      const edge = Math.min(source.w, source.h) / 2;
      const d = edge + ((front.radius - edge) * p.pace + p.drift * front.flying) * spread;
      const dx = Math.cos(p.heading);
      const dy = Math.sin(p.heading);
      out.x = front.ox + dx * d - dy * swaying;
      out.y = front.oy + dy * d + dx * swaying;
      out.a = a;
      return out;
    }
    const start = Math.min(source.w, source.h) / 2;
    const widening = 1 + FAN * front.moved * p.pace * spread;
    const xx = p.column * (front.sideways ? source.h : source.w) / 2 * widening + swaying;
    const h = (start + (front.radius - start) * p.pace * spread) * (1 - BOW * p.column * p.column) + p.drift * front.flying * spread;
    const cs = Math.cos(front.tilt);
    const sn = Math.sin(front.tilt);
    out.x = front.ox + cs * xx + sn * h;
    out.y = front.oy + sn * xx - cs * h;
    out.a = a;
    return out;
  }
  function oklab(c) {
    const lin = (v) => {
      const x = v / 255;
      return x <= 0.04045 ? x / 12.92 : Math.pow((x + 0.055) / 1.055, 2.4);
    };
    const [r, g, b] = [lin(c[0]), lin(c[1]), lin(c[2])];
    const l = Math.cbrt(0.4122214708 * r + 0.5363325363 * g + 0.0514459929 * b);
    const m = Math.cbrt(0.2119034982 * r + 0.6806995451 * g + 0.1073969566 * b);
    const s = Math.cbrt(0.0883024619 * r + 0.2817188376 * g + 0.6299787005 * b);
    return [
      0.2104542553 * l + 0.793617785 * m - 0.0040720468 * s,
      1.9779984951 * l - 2.428592205 * m + 0.4505937099 * s,
      0.0259040371 * l + 0.7827717662 * m - 0.808675766 * s
    ];
  }

  // src/renderer.ts
  var VERT = `#version 300 es
in vec2 aPos;
out vec2 vUv;
void main() {
  vUv = aPos * 0.5 + 0.5;
  gl_Position = vec4(aPos, 0.0, 1.0);
}`;
  var BLUR_FRAG = `#version 300 es
precision highp float;
in vec2 vUv;
uniform sampler2D uTex;
uniform vec2 uStep;
uniform float uSigma;
out vec4 outColor;
void main() {
  float r = ceil(uSigma * 3.0);
  vec4 acc = vec4(0.0);
  float wsum = 0.0;
  for (float i = -48.0; i <= 48.0; i += 1.0) {
    if (abs(i) > r) continue;
    float w = exp(-0.5 * i * i / (uSigma * uSigma));
    acc += texture(uTex, vUv + uStep * i) * w;
    wsum += w;
  }
  outColor = acc / wsum;
}`;
  var COPY_FRAG = `#version 300 es
precision highp float;
in vec2 vUv;
uniform sampler2D uTex;
uniform float uLod;
out vec4 outColor;
void main() { outColor = textureLod(uTex, vUv, uLod); }`;
  var MAIN_FRAG = `#version 300 es
precision highp float;
uniform vec2 uSize;
uniform vec2 uPx;
uniform float uF[19];
uniform sampler2D uC0;
uniform sampler2D uC1;
uniform sampler2D uC2;
uniform sampler2D uR0;
uniform sampler2D uR1;
uniform sampler2D uR2;
uniform int uContent;
uniform int uRevealed;
uniform int uLens;
uniform int uLive;
uniform int uSame;
uniform int uRound;
uniform float uFloor;
uniform float uAmplitude;
uniform float uLensWidth;
uniform float uAberration;
uniform float uBlur;
uniform float uBlurAhead;
uniform float uBlurBehind;
uniform float uNear;
uniform vec3 uPal[9];
uniform int uPalCount;
uniform vec3 uAhead;
uniform vec3 uBehind;
uniform float uLead;
uniform float uTail;
uniform float uStrength;
uniform float uRimWidth;
uniform float uRimSoftness;
uniform float uCorner;
uniform float uUneven;
uniform float uPulse;
uniform float uHairW;
uniform float uHairO;
uniform float uHairWhite;
uniform vec3 uLumps[${LUMPS}];
out vec4 outColor;

const float coverZone = ${COVER_ZONE.toFixed(1)};
const float PI = 3.14159265;

struct Field { float d; vec2 n; vec2 q; vec2 raw; float g; };

float heldAt(vec2 p) {
  if (uF[16] <= 0.0) return 1.0;
  return smoothstep(uF[16] * 0.9, uF[16] * 1.8, length(p - vec2(uF[0], uF[1])));
}

Field fieldAt(vec2 p) {
  vec2 raw = p - vec2(uF[0], uF[1]);
  float cs = cos(uF[14]), sn = sin(uF[14]);
  vec2 q = vec2(cs * raw.x + sn * raw.y, -sn * raw.x + cs * raw.y);
  float spine = uF[2], radius = uF[3], squash = uF[4], time = uF[5], swell = uF[7];
  float mx = q.x * squash;
  vec2 v = vec2(max(abs(mx) - spine, 0.0), q.y);
  float l = max(length(v), 1e-3);
  vec2 grad = vec2(v.x * sign(q.x) * squash, v.y) / l;
  float g = max(length(grad), 1e-3);
  float bend;
  if (uF[15] > 0.5) {
    float a = atan(q.y, q.x);
    bend = 0.62 * sin(2.0 * a + time * 1.1) + 0.38 * sin(3.0 * a - time * 1.5 + 1.7);
  } else {
    float s = mx * 0.0058;
    bend = 0.62 * sin(s + time * 1.1) + 0.38 * sin(s * 2.1 - time * 1.5 + 1.7);
  }
  vec2 n = grad / g;
  Field o;
  o.d = (l - radius) / g + swell * bend;
  o.n = vec2(cs * n.x - sn * n.y, sn * n.x + cs * n.y);
  o.q = q;
  o.raw = raw;
  o.g = g;
  return o;
}

/* The progressive blur, as the stacked blurred copies: near over sharp, far
   over that, each taking over where the last ends.

   Every read names its level. These calls sit inside branches that differ
   from one pixel to the next, where the derivatives a plain texture() picks
   its mip level from are undefined: along each branch's boundary it would
   read a far smaller level, and draw the boundary as a thin dotted line. */
vec3 side(sampler2D a, sampler2D b, sampler2D c, vec2 s, float tn, float tf) {
  vec2 uv = clamp(s, vec2(0.5), uSize - 0.5) / uSize;
  vec3 col = textureLod(a, uv, 0.0).rgb;
  if (tn > 0.0) col = mix(col, textureLod(b, uv, 0.0).rgb, tn);
  if (tf > 0.0) col = mix(col, textureLod(c, uv, 0.0).rgb, tf);
  return col;
}

const vec3 spectrum[5] = vec3[5](
  vec3(0.571, 0.0, 0.0), vec3(0.343, 0.206, 0.0), vec3(0.086, 0.588, 0.086), vec3(0.0, 0.206, 0.343), vec3(0.0, 0.0, 0.571)
);

vec3 lensed(int which, vec2 s, vec2 split, float tn, float tf) {
  if (dot(split, split) < 0.0625) {
    return which == 0 ? side(uC0, uC1, uC2, s, tn, tf) : side(uR0, uR1, uR2, s, tn, tf);
  }
  vec3 o = vec3(0.0);
  for (int i = 0; i < 5; i++) {
    float along = float(i) / 4.0 * 2.0 - 1.0;
    vec3 c = which == 0 ? side(uC0, uC1, uC2, s + split * along, tn, tf) : side(uR0, uR1, uR2, s + split * along, tn, tf);
    o += c * spectrum[i];
  }
  return o;
}

float continuousRectSDF(vec2 p, vec2 halfSize, float radius) {
  float a = min(radius * 1.528665, min(halfSize.x, halfSize.y));
  vec2 q = abs(p) - (halfSize - a);
  if (q.x <= 0.0 || q.y <= 0.0) return max(abs(p.x) - halfSize.x, abs(p.y) - halfSize.y);
  const float n = 3.26;
  vec2 u = q / a;
  float norm = pow(pow(u.x, n) + pow(u.y, n), 1.0 / n);
  vec2 gg = pow(u / max(norm, 1e-4), vec2(n - 1.0));
  return (norm - 1.0) * a / max(length(gg), 1e-3);
}

/* The area's edge: the continuous corners of an iOS screen, or the circular
   ones CSS draws. */
float edgeSDF(vec2 p, vec2 halfSize, float radius) {
  if (uRound == 0) return continuousRectSDF(p, halfSize, radius);
  float r = min(radius, min(halfSize.x, halfSize.y));
  vec2 q = abs(p) - (halfSize - r);
  return length(max(q, 0.0)) + min(max(q.x, q.y), 0.0) - r;
}

vec2 perimeterAt(vec2 p, vec2 halfSize, float r) {
  float ex = max(halfSize.x - r, 0.0);
  float ey = max(halfSize.y - r, 0.0);
  float arc = 0.5 * PI * r;
  float P = 4.0 * (ex + ey + arc);
  float ax = abs(p.x), ay = abs(p.y);
  if (ax > ex && ay > ey) {
    vec2 v = p - vec2(sign(p.x) * ex, sign(p.y) * ey);
    float a, base;
    if (p.x >= 0.0 && p.y < 0.0) { a = atan(v.x, -v.y); base = ex; }
    else if (p.x >= 0.0) { a = atan(v.y, v.x); base = ex + arc + 2.0 * ey; }
    else if (p.y >= 0.0) { a = atan(-v.x, v.y); base = 3.0 * ex + 2.0 * arc + 2.0 * ey; }
    else { a = atan(-v.y, -v.x); base = 3.0 * ex + 3.0 * arc + 4.0 * ey; }
    return vec2(base + r * clamp(a, 0.0, 0.5 * PI), P);
  }
  bool sideHit = ax > ex ? true : (ay > ey ? false : (halfSize.x - ax) < (halfSize.y - ay));
  if (sideHit) return vec2(p.x >= 0.0 ? ex + arc + (p.y + ey) : 3.0 * ex + 3.0 * arc + 2.0 * ey + (ey - p.y), P);
  return vec2(p.y < 0.0 ? (p.x >= 0.0 ? p.x : P + p.x) : ex + 2.0 * arc + 2.0 * ey + (ex - p.x), P);
}

float rimThickness(float s, float P) {
  float t = 0.08;
  for (int i = 0; i < ${LUMPS}; i++) {
    float ds = s - uLumps[i].x;
    ds -= P * floor(ds / P + 0.5);
    float k = ds / uLumps[i].y;
    t += uLumps[i].z * exp(-k * k);
  }
  return t / 1.0498;
}

float dither(vec2 p) { return fract(52.9829189 * fract(dot(p, vec2(0.06711056, 0.00583715)))) - 0.5; }

vec3 paletteAt(float u) {
  float x = fract(u) * float(uPalCount);
  int i = min(int(x), uPalCount - 1);
  int j = i + 1 == uPalCount ? 0 : i + 1;
  float m = fract(x);
  m = m * m * (3.0 - 2.0 * m);
  return mix(uPal[i], uPal[j], m);
}

vec3 oklabToSRGB(vec3 c) {
  float l = c.x + 0.3963377774 * c.y + 0.2158037573 * c.z;
  float m = c.x - 0.1055613458 * c.y - 0.0638541728 * c.z;
  float s = c.x - 0.0894841775 * c.y - 1.2914855480 * c.z;
  l = l * l * l; m = m * m * m; s = s * s * s;
  vec3 lin = clamp(vec3(
    4.0767416621 * l - 3.3077115913 * m + 0.2309699292 * s,
    -1.2684380046 * l + 2.6097574011 * m - 0.3413193965 * s,
    -0.0041960863 * l - 0.7034186147 * m + 1.7076147010 * s
  ), 0.0, 1.0);
  return mix(12.92 * lin, 1.055 * pow(lin, vec3(1.0 / 2.4)) - 0.055, step(vec3(0.0031308), lin));
}

void main() {
  vec2 p = vec2(gl_FragCoord.x, uPx.y - gl_FragCoord.y) * (uSize.x / uPx.x);

  if (uLive == 0) {
    outColor = vec4(uRevealed == 1 ? textureLod(uR0, p / uSize, 0.0).rgb : textureLod(uC0, p / uSize, 0.0).rgb, 1.0);
    return;
  }

  Field w = fieldAt(p);
  float energy = uF[6], gravity = uF[10];
  float held = heldAt(p);

  // \u2500\u2500\u2500 The two screens, through the swell (waveLens) \u2500\u2500\u2500
  vec2 s = p;
  vec2 split = vec2(0.0);
  if (uLens == 1) {
    float u = w.d / (uLensWidth * (w.d > 0.0 ? 0.85 : 1.5));
    float lift = exp(-u * u);
    float r = max(length(w.raw), 1.0);
    vec2 swollen = w.n * energy * uAmplitude * lift * held;
    vec2 inward = w.raw / r;
    s = p - swollen + inward * gravity * exp(-r / 900.0) * held;
    split = (swollen - inward * gravity * exp(-r / 240.0) * held) * uAberration;
  }
  // The progressive blur, read where the pixel is (waveBlurMask).
  float bu = w.d / (w.d > 0.0 ? uBlurAhead : uBlurBehind);
  float radius = energy * uBlur * exp(-bu * bu) * held;
  float tn = clamp(radius / max(uNear, 1e-3), 0.0, 1.0);
  tn = tn * tn * (3.0 - 2.0 * tn);
  float tf = clamp((radius - uNear) / max(uBlur - uNear, 1e-3), 0.0, 1.0);
  tf = tf * tf * (3.0 - 2.0 * tf);

  float cover = 1.0;
  if (uContent == 1 && uF[17] > 0.5) cover = smoothstep(-coverZone, coverZone, w.d);
  if (uContent == 0) cover = 0.0;

  // How much of this pixel the canvas owns. All of it when opaque; over a
  // page, only what the wave changes: where the lens moves, splits or blurs
  // the screen, and where the revealed screen has taken over from the
  // content the page is still showing. Each reaches 1 well before its
  // effect can be seen, so the hand-over to the page has no seam.
  float own = uFloor;
  if (own < 1.0) {
    float moved = max(smoothstep(0.03, 0.4, length(s - p)), smoothstep(0.03, 0.4, length(split)));
    own = max(own, max(moved, smoothstep(0.0, 0.6, radius)));
    if (uSame == 0 && uContent == 1) own = max(own, 1.0 - smoothstep(0.9, 1.0, cover));
  }

  vec3 col = vec3(0.0);
  if (own > 0.0) {
    if (uSame == 1) {
      col = lensed(0, s, split, tn, tf);
    } else {
      bool showRevealed = uRevealed == 1 && w.d <= coverZone + 6.0 && cover < 1.0;
      if (showRevealed) col = lensed(1, s, split, tn, tf);
      if (cover > 0.0) col = mix(col, lensed(0, s, split, tn, tf), cover);
    }
  }

  // \u2500\u2500\u2500 The colour (waveBand) \u2500\u2500\u2500
  float d = w.d, time = uF[5], glow = uF[11], rim = uF[13];
  vec2 c = p - uSize * 0.5;
  float inset = max(-edgeSDF(c, uSize * 0.5, uCorner), 0.0);
  bool nearEdge = rim > 0.0 && inset < max(uRimWidth * 2.2 * (1.0 + 1.9 * uUneven), uHairW * 0.5 + 0.75);
  if (glow <= 0.0 && !nearEdge) {
    outColor = vec4((col + dither(gl_FragCoord.xy) / 255.0) * own, own);
    return;
  }
  bool ring = uF[15] > 0.5;
  float turn = atan(w.q.y, w.q.x);
  float along = w.q.x * 0.0068;
  float lobes = ring
    ? 0.5 + 0.5 * sin(2.0 * turn + time * 1.4) * cos(turn - time * 0.7 + 1.2)
    : 0.5 + 0.5 * sin(along * 1.3 + time * 1.4) * cos(along * 0.6 - time * 0.7 + 1.2);
  float bandA = 0.0;
  if (glow > 0.0 && d < uLead) {
    if (d >= 0.0) {
      float k = 1.0 - d / uLead;
      bandA = k * k * k * (k * (k * 6.0 - 15.0) + 10.0);
    } else {
      bandA = pow(1.0 - clamp(-d / (uTail * mix(0.6, 1.3, lobes)), 0.0, 1.0), 2.3);
    }
    bandA *= glow * uStrength * mix(0.6, 1.0, exp(-inset / 140.0)) * held;
  }
  float aroundA = atan(c.y / uSize.y, c.x / uSize.x);
  float rimA = 0.0;
  float hairA = 0.0;
  float shimmer = 0.5;
  if (nearEdge) {
    vec2 edge = perimeterAt(c, uSize * 0.5, uCorner);
    float thickness = 1.0;
    if (uUneven > 0.0) thickness = max(1.0 + (rimThickness(edge.x, edge.y) - 1.0) * uUneven, 0.04);
    float hk = inset / (uRimWidth * thickness);
    float hug = exp(-hk * hk);
    float reached = 1.0 - smoothstep(-uLead * 0.7, uLead * 0.5, d);
    float kept = smoothstep(-uRimSoftness, uRimSoftness, d + (uF[3] - uF[12]) / w.g);
    shimmer = 0.5 + 0.5 * sin(time * 3.4 - edge.x / edge.y * 4.0 * PI);
    rimA = hug * reached * kept * rim * mix(1.0, 0.7 + 0.3 * shimmer, uPulse);
    if (uHairW > 0.0) {
      float line = 1.0 - smoothstep(uHairW * 0.5, uHairW * 0.5 + 0.75, inset);
      float hairKept = smoothstep(-uRimSoftness, uRimSoftness, d + (uF[3] - uF[18]) / w.g);
      hairA = line * reached * hairKept * rim * uHairO
        * mix(0.5, 1.0, smoothstep(0.1, 1.5, thickness))
        * mix(1.0, 0.55 + 0.45 * shimmer, uPulse);
    }
  }
  float a = 1.0 - (1.0 - bandA) * (1.0 - rimA);
  float total = 1.0 - (1.0 - a) * (1.0 - hairA);
  if (total <= 0.0005) {
    outColor = vec4((col + dither(gl_FragCoord.xy) / 255.0) * own, own);
    return;
  }
  float flow = 0.62 + (ring ? turn / (2.0 * PI) : along * 0.2) + time * 0.13 + d * 0.0015 + (ring ? 0.0 : 0.05 * sin(w.q.y * 0.009 + time));
  vec3 lab = paletteAt(flow);
  lab = mix(lab, uAhead, 0.5 * exp(-pow((d - 30.0) / 50.0, 2.0)));
  lab = mix(lab, uBehind, 0.5 * exp(-pow((d + 84.0) / 72.0, 2.0)));
  lab.yz *= 1.22;
  lab = mix(lab, vec3(0.99, 0.0, 0.0), 0.7 * exp(-pow((d + 8.0) / 26.0, 2.0)));
  vec3 rimLab = paletteAt(aroundA / (2.0 * PI) + time * (0.12 + 0.25 * uPulse) + inset * 0.0012);
  rimLab.yz *= 1.1;
  lab = mix(lab, rimLab, rimA / (rimA + bandA + 1e-4));
  vec3 rgb = oklabToSRGB(lab);
  if (hairA > 0.0) {
    vec3 hair = mix(oklabToSRGB(rimLab), vec3(1.0), uHairWhite * (0.5 + 0.5 * shimmer));
    rgb = (rgb * a * (1.0 - hairA) + hair * hairA) / total;
  }
  float noise = dither(gl_FragCoord.xy) * 2.0 / 255.0;
  // The colour over the screens, as the band view over the transition \u2014
  // premultiplied, so it lies as well over the page where the canvas is clear.
  float over = clamp(total + noise, 0.0, 1.0);
  outColor = vec4(col * own * (1.0 - over) + clamp(rgb + noise, 0.0, 1.0) * over, 1.0 - (1.0 - own) * (1.0 - over));
}`;
  var DOT_VERT = `#version 300 es
in vec3 aDot;
uniform vec2 uSize;
uniform float uPoint;
out float vA;
void main() {
  vec2 clip = vec2(aDot.x / uSize.x * 2.0 - 1.0, 1.0 - aDot.y / uSize.y * 2.0);
  gl_Position = vec4(clip, 0.0, 1.0);
  gl_PointSize = uPoint;
  vA = aDot.z;
}`;
  var DOT_FRAG = `#version 300 es
precision highp float;
in float vA;
uniform float uScale;
uniform float uPoint;
out vec4 outColor;
void main() {
  float a = fract(vA);
  float size = floor(vA) / 10.0;
  float r = length(gl_PointCoord - 0.5) * uPoint;
  float edge = size * uScale * 0.5;
  float cov = clamp(edge - r + 0.5, 0.0, 1.0);
  outColor = vec4(vec3(1.0) * a * cov, a * cov);
}`;
  function compile(gl, type, src) {
    const sh = gl.createShader(type);
    gl.shaderSource(sh, src);
    gl.compileShader(sh);
    if (!gl.getShaderParameter(sh, gl.COMPILE_STATUS)) {
      throw new Error(`${type === gl.VERTEX_SHADER ? "vertex" : "fragment"} shader: ${gl.isContextLost() ? "context lost" : gl.getShaderInfoLog(sh)}`);
    }
    return sh;
  }
  function program(gl, vs, fs) {
    const p = gl.createProgram();
    gl.attachShader(p, compile(gl, gl.VERTEX_SHADER, vs));
    gl.attachShader(p, compile(gl, gl.FRAGMENT_SHADER, fs));
    gl.bindAttribLocation(p, 0, "aPos");
    gl.bindAttribLocation(p, 0, "aDot");
    gl.linkProgram(p);
    if (!gl.getProgramParameter(p, gl.LINK_STATUS)) throw new Error(gl.getProgramInfoLog(p) || "link");
    const cache = /* @__PURE__ */ new Map();
    const loc = (name) => {
      if (!cache.has(name)) cache.set(name, gl.getUniformLocation(p, name));
      return cache.get(name);
    };
    return { p, loc };
  }
  var SCREEN_UNIFORMS = ["uC0", "uC1", "uC2", "uR0", "uR1", "uR2"];
  var NEAR = 7;
  function pixelSize(source) {
    const s = source;
    return {
      w: s.naturalWidth || s.videoWidth || s.displayWidth || s.width || 1,
      h: s.naturalHeight || s.videoHeight || s.displayHeight || s.height || 1
    };
  }
  var WaveRenderer = class {
    constructor(canvas, options = {}) {
      this.canvas = canvas;
      __publicField(this, "gl");
      __publicField(this, "quad");
      __publicField(this, "dots");
      __publicField(this, "main");
      __publicField(this, "blur");
      __publicField(this, "copy");
      __publicField(this, "dot");
      __publicField(this, "screens", { content: null, revealed: null });
      __publicField(this, "blank", null);
      __publicField(this, "sizePt", { w: 1, h: 1 });
      __publicField(this, "farBlur", -1);
      /* Reused every frame, so a wave allocates nothing as it plays. */
      __publicField(this, "field", new Float32Array(19));
      __publicField(this, "dotsSize", 0);
      __publicField(this, "pal", new Float32Array(27));
      __publicField(this, "palKey", null);
      __publicField(this, "ahead", new Float32Array(3));
      __publicField(this, "behind", new Float32Array(3));
      __publicField(this, "alpha");
      __publicField(this, "ok");
      /** A scratch target per size, kept for the next blur. */
      __publicField(this, "scratches", /* @__PURE__ */ new Map());
      this.alpha = !!options.alpha;
      const gl = canvas.getContext("webgl2", {
        antialias: false,
        premultipliedAlpha: true,
        alpha: this.alpha,
        depth: false,
        stencil: false,
        preserveDrawingBuffer: false
      });
      this.ok = !!gl;
      this.gl = gl;
      if (!gl) {
        this.quad = this.dots = null;
        this.main = this.blur = this.copy = this.dot = null;
        return;
      }
      this.main = program(gl, VERT, MAIN_FRAG);
      this.blur = program(gl, VERT, BLUR_FRAG);
      this.copy = program(gl, VERT, COPY_FRAG);
      this.dot = program(gl, DOT_VERT, DOT_FRAG);
      this.quad = gl.createBuffer();
      gl.bindBuffer(gl.ARRAY_BUFFER, this.quad);
      gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([-1, -1, 1, -1, -1, 1, 1, 1]), gl.STATIC_DRAW);
      this.dots = gl.createBuffer();
    }
    /** True once the browser has taken the context away; make a new renderer
        on the canvas when `webglcontextrestored` fires. */
    get lost() {
      return !this.ok || this.gl.isContextLost();
    }
    /** The largest picture a screen can hold, per side, in pixels. */
    get maxTextureSize() {
      return this.ok ? this.gl.getParameter(this.gl.MAX_TEXTURE_SIZE) : 0;
    }
    /** Whether a screen has been given for this slot. */
    has(which) {
      return !!this.screens[which];
    }
    texture(w, h, source, mip = false) {
      const gl = this.gl;
      const tex = gl.createTexture();
      gl.bindTexture(gl.TEXTURE_2D, tex);
      gl.pixelStorei(gl.UNPACK_PREMULTIPLY_ALPHA_WEBGL, false);
      if (source) gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, source);
      else gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, w, h, 0, gl.RGBA, gl.UNSIGNED_BYTE, null);
      gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, mip ? gl.LINEAR_MIPMAP_LINEAR : gl.LINEAR);
      gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.LINEAR);
      gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE);
      gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE);
      if (mip) gl.generateMipmap(gl.TEXTURE_2D);
      return tex;
    }
    target(w, h) {
      const gl = this.gl;
      const tex = this.texture(w, h);
      const fb = gl.createFramebuffer();
      gl.bindFramebuffer(gl.FRAMEBUFFER, fb);
      gl.framebufferTexture2D(gl.FRAMEBUFFER, gl.COLOR_ATTACHMENT0, gl.TEXTURE_2D, tex, 0);
      return { tex, fb, w, h };
    }
    drop(t) {
      if (!t) return;
      this.gl.deleteTexture(t.tex);
      this.gl.deleteFramebuffer(t.fb);
    }
    quadDraw(prog) {
      const gl = this.gl;
      gl.useProgram(prog.p);
      gl.bindBuffer(gl.ARRAY_BUFFER, this.quad);
      gl.enableVertexAttribArray(0);
      gl.vertexAttribPointer(0, 2, gl.FLOAT, false, 0, 0);
      gl.drawArrays(gl.TRIANGLE_STRIP, 0, 4);
    }
    /** A blurred copy of `sharp` into `into` (made, or remade at a new size):
        downsampled so the kernel stays short, then blurred along x and y.
        `sigmaPt` is the blur radius in points. */
    blurred(sharp, w, h, sigmaPt, into) {
      const gl = this.gl;
      const pxPerPt = w / this.sizePt.w;
      const sigmaPx = sigmaPt * pxPerPt;
      const f = Math.max(1, Math.round(sigmaPx / 5));
      const dw = Math.max(1, Math.round(w / f));
      const dh = Math.max(1, Math.round(h / f));
      let small = into;
      if (!small || small.w !== dw || small.h !== dh) {
        this.drop(small);
        small = this.target(dw, dh);
      }
      const tmp = this.scratch(dw, dh);
      gl.viewport(0, 0, dw, dh);
      gl.bindFramebuffer(gl.FRAMEBUFFER, small.fb);
      gl.activeTexture(gl.TEXTURE0);
      gl.bindTexture(gl.TEXTURE_2D, sharp);
      gl.useProgram(this.copy.p);
      gl.uniform1i(this.copy.loc("uTex"), 0);
      gl.uniform1f(this.copy.loc("uLod"), Math.log2(f));
      this.quadDraw(this.copy);
      const sigma = sigmaPx / f;
      gl.useProgram(this.blur.p);
      gl.uniform1i(this.blur.loc("uTex"), 0);
      gl.uniform1f(this.blur.loc("uSigma"), Math.max(sigma, 0.01));
      gl.bindFramebuffer(gl.FRAMEBUFFER, tmp.fb);
      gl.bindTexture(gl.TEXTURE_2D, small.tex);
      gl.uniform2f(this.blur.loc("uStep"), 1 / dw, 0);
      this.quadDraw(this.blur);
      gl.bindFramebuffer(gl.FRAMEBUFFER, small.fb);
      gl.bindTexture(gl.TEXTURE_2D, tmp.tex);
      gl.uniform2f(this.blur.loc("uStep"), 0, 1 / dh);
      this.quadDraw(this.blur);
      gl.bindFramebuffer(gl.FRAMEBUFFER, null);
      return small;
    }
    scratch(w, h) {
      const key = `${w}x${h}`;
      let t = this.scratches.get(key);
      if (!t) {
        t = this.target(w, h);
        this.scratches.set(key, t);
      }
      return t;
    }
    /** A screen — any picture WebGL can read, drawn at the backing resolution —
          with its blurred copies. `widthPt` × `heightPt` is the wave's area.
    
          With only the content given, both sides of the wave show it, as both
          sides of the app's wave show the same morphing view; give the revealed
          screen too and the wave carries one into the other. Called again while
          a screen changes: the textures are refilled in place. */
    setScreen(source, widthPt, heightPt, blurPt, which = "content") {
      if (!this.ok) return;
      const gl = this.gl;
      const { w, h } = pixelSize(source);
      this.sizePt.w = widthPt;
      this.sizePt.h = heightPt;
      let s = this.screens[which];
      if (s && (s.w !== w || s.h !== h)) {
        this.dropScreen(s);
        s = null;
      }
      if (!s) {
        s = { sharp: this.texture(w, h, source, true), near: null, far: null, w, h };
      } else {
        gl.bindTexture(gl.TEXTURE_2D, s.sharp);
        gl.pixelStorei(gl.UNPACK_PREMULTIPLY_ALPHA_WEBGL, false);
        gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, gl.RGBA, gl.UNSIGNED_BYTE, source);
        gl.generateMipmap(gl.TEXTURE_2D);
      }
      s.near = this.blurred(s.sharp, s.w, s.h, NEAR, s.near);
      s.far = this.blurred(s.sharp, s.w, s.h, Math.max(blurPt, NEAR), s.far);
      this.screens[which] = s;
      this.farBlur = blurPt;
    }
    /** The wave's area in points, where no screen has said it: a renderer
        over a page can draw the colour alone. */
    setSize(widthPt, heightPt) {
      this.sizePt.w = Math.max(widthPt, 1);
      this.sizePt.h = Math.max(heightPt, 1);
    }
    /** Lets a screen go: the revealed one, to go back to one screen on both
        sides, or the content, to draw the colour alone. */
    clearScreen(which) {
      if (!this.ok) return;
      this.dropScreen(this.screens[which]);
      this.screens[which] = null;
    }
    dropScreen(s) {
      if (!s) return;
      this.gl.deleteTexture(s.sharp);
      this.drop(s.near);
      this.drop(s.far);
    }
    /** Writes `source` over part of a screen, its top left corner at pixel
        (x, y): a part of the element that changes while the wave is out, such
        as a canvas animating under it. Call `reblur` once the frame's patches
        are in, so the blurred copies carry them too. */
    patchScreen(which, source, x, y) {
      if (!this.ok) return;
      const s = this.screens[which];
      if (!s) return;
      const { w, h } = pixelSize(source);
      if (x < 0 || y < 0 || x + w > s.w || y + h > s.h) return;
      const gl = this.gl;
      gl.bindTexture(gl.TEXTURE_2D, s.sharp);
      gl.pixelStorei(gl.UNPACK_PREMULTIPLY_ALPHA_WEBGL, false);
      gl.texSubImage2D(gl.TEXTURE_2D, 0, x, y, gl.RGBA, gl.UNSIGNED_BYTE, source);
      gl.generateMipmap(gl.TEXTURE_2D);
    }
    /** Remakes a screen's blurred copies from its sharp one, after patches. */
    reblur(which) {
      if (!this.ok) return;
      const s = this.screens[which];
      if (!s) return;
      s.near = this.blurred(s.sharp, s.w, s.h, NEAR, s.near);
      s.far = this.blurred(s.sharp, s.w, s.h, Math.max(this.farBlur, NEAR), s.far);
    }
    /** Remake the far copies when the style's blur radius moves. */
    setBlur(blurPt) {
      if (!this.ok || blurPt === this.farBlur) return;
      this.farBlur = blurPt;
      for (const s of [this.screens.content, this.screens.revealed]) {
        if (s) s.far = this.blurred(s.sharp, s.w, s.h, Math.max(blurPt, NEAR), s.far);
      }
    }
    /** Empties the canvas: over a page, the page alone shows. */
    clear() {
      if (!this.ok) return;
      const gl = this.gl;
      gl.bindFramebuffer(gl.FRAMEBUFFER, null);
      gl.viewport(0, 0, this.canvas.width, this.canvas.height);
      gl.clearColor(0, 0, 0, 0);
      gl.clear(gl.COLOR_BUFFER_BIT);
    }
    /** A single clear texel, bound where a screen is missing. */
    blankTexture() {
      if (!this.blank) {
        const gl = this.gl;
        this.blank = gl.createTexture();
        gl.bindTexture(gl.TEXTURE_2D, this.blank);
        gl.texImage2D(gl.TEXTURE_2D, 0, gl.RGBA, 1, 1, 0, gl.RGBA, gl.UNSIGNED_BYTE, new Uint8Array(4));
        gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.NEAREST);
        gl.texParameteri(gl.TEXTURE_2D, gl.TEXTURE_MAG_FILTER, gl.NEAREST);
      }
      return this.blank;
    }
    /** One frame. `front` null draws the content at rest — or, over a page,
          nothing: the page is the picture.
    
          Without a content screen an opaque renderer has nothing to draw; one
          over a page draws the colour, the rim and the dots alone. */
    render(front, style, lumps, dots, options = {}) {
      var _a, _b, _c;
      if (!this.ok) return;
      const content = this.screens.content;
      if (!content && !this.alpha) return;
      if (!front && this.alpha) {
        this.clear();
        return;
      }
      const revealed = options.same ? content : (_a = this.screens.revealed) != null ? _a : content;
      const gl = this.gl;
      const pw = this.canvas.width;
      const ph = this.canvas.height;
      gl.bindFramebuffer(gl.FRAMEBUFFER, null);
      gl.viewport(0, 0, pw, ph);
      gl.disable(gl.BLEND);
      const m = this.main;
      gl.useProgram(m.p);
      const blank = content ? null : this.blankTexture();
      for (let i = 0; i < 6; i++) {
        const s = i < 3 ? content : revealed;
        const t = !s ? blank : i % 3 === 0 ? s.sharp : i % 3 === 1 ? s.near.tex : s.far.tex;
        gl.activeTexture(gl.TEXTURE0 + i);
        gl.bindTexture(gl.TEXTURE_2D, t);
        gl.uniform1i(m.loc(SCREEN_UNIFORMS[i]), i);
      }
      gl.uniform2f(m.loc("uSize"), this.sizePt.w, this.sizePt.h);
      gl.uniform2f(m.loc("uPx"), pw, ph);
      const live = !!front;
      gl.uniform1i(m.loc("uLive"), live ? 1 : 0);
      if (!front) {
        gl.uniform1i(m.loc("uRevealed"), 0);
        this.quadDraw(m);
        return;
      }
      const gain = content ? Math.min(Math.max((_b = options.gain) != null ? _b : 1, 0), 1) : 0;
      const energy = front.energy * gain;
      const gravity = front.gravity * gain;
      const f = this.field;
      f[0] = front.ox;
      f[1] = front.oy;
      f[2] = front.spine;
      f[3] = front.radius;
      f[4] = front.squash;
      f[5] = front.time;
      f[6] = energy;
      f[7] = front.swell;
      f[8] = front.width;
      f[9] = front.height;
      f[10] = gravity;
      f[11] = front.glow;
      f[12] = front.clearRadius;
      f[13] = front.rim;
      f[14] = front.tilt;
      f[15] = front.ring ? 1 : 0;
      f[16] = front.hold;
      f[17] = front.launched ? 1 : 0;
      f[18] = front.hairClearRadius;
      gl.uniform1fv(m.loc("uF"), f);
      const acting = energy > 0;
      gl.uniform1i(m.loc("uContent"), front.hasCleared ? 0 : 1);
      gl.uniform1i(m.loc("uRevealed"), front.launched ? 1 : 0);
      gl.uniform1i(m.loc("uLens"), acting || gravity > 0 ? 1 : 0);
      gl.uniform1i(m.loc("uSame"), options.same || revealed === content ? 1 : 0);
      gl.uniform1i(m.loc("uRound"), options.round ? 1 : 0);
      gl.uniform1f(m.loc("uFloor"), Math.min(Math.max((_c = options.floor) != null ? _c : this.alpha ? 0 : 1, 0), 1));
      gl.uniform1f(m.loc("uAmplitude"), style.amplitude);
      gl.uniform1f(m.loc("uLensWidth"), style.lensWidth);
      gl.uniform1f(m.loc("uAberration"), style.aberration);
      gl.uniform1f(m.loc("uBlur"), acting ? Math.max(style.blur, NEAR) : 0);
      gl.uniform1f(m.loc("uBlurAhead"), style.blurAhead);
      gl.uniform1f(m.loc("uBlurBehind"), style.blurBehind);
      gl.uniform1f(m.loc("uNear"), NEAR);
      const colors = Math.min(style.palette.colors.length, 9);
      if (this.palKey !== style.palette) {
        this.palKey = style.palette;
        for (let i = 0; i < colors; i++) this.pal.set(oklab(style.palette.colors[i]), i * 3);
        this.ahead.set(oklab(style.palette.ahead));
        this.behind.set(oklab(style.palette.behind));
      }
      gl.uniform3fv(m.loc("uPal"), this.pal);
      gl.uniform1i(m.loc("uPalCount"), Math.max(colors, 1));
      gl.uniform3fv(m.loc("uAhead"), this.ahead);
      gl.uniform3fv(m.loc("uBehind"), this.behind);
      gl.uniform1f(m.loc("uLead"), style.lead);
      gl.uniform1f(m.loc("uTail"), style.tail);
      gl.uniform1f(m.loc("uStrength"), style.strength);
      gl.uniform1f(m.loc("uRimWidth"), style.rimWidth);
      gl.uniform1f(m.loc("uRimSoftness"), style.rimSoftness);
      gl.uniform1f(m.loc("uCorner"), style.cornerRadius);
      gl.uniform1f(m.loc("uUneven"), style.rimUnevenness);
      gl.uniform1f(m.loc("uPulse"), style.rimPulse);
      gl.uniform1f(m.loc("uHairW"), style.hairlineWidth);
      gl.uniform1f(m.loc("uHairO"), style.hairlineOpacity);
      gl.uniform1f(m.loc("uHairWhite"), style.hairlineWhite);
      gl.uniform3fv(m.loc("uLumps"), lumps);
      this.quadDraw(m);
      if (dots && dots.count > 0) {
        const d = this.dot;
        gl.enable(gl.BLEND);
        gl.blendFunc(gl.ONE, gl.ONE_MINUS_SRC_ALPHA);
        gl.useProgram(d.p);
        gl.uniform2f(d.loc("uSize"), this.sizePt.w, this.sizePt.h);
        const scale = pw / this.sizePt.w;
        gl.uniform1f(d.loc("uScale"), scale);
        gl.uniform1f(d.loc("uPoint"), Math.ceil((style.particleSize + 1) * scale) + 2);
        gl.bindBuffer(gl.ARRAY_BUFFER, this.dots);
        if (this.dotsSize < dots.data.length) {
          gl.bufferData(gl.ARRAY_BUFFER, dots.data.byteLength, gl.DYNAMIC_DRAW);
          this.dotsSize = dots.data.length;
        }
        gl.bufferSubData(gl.ARRAY_BUFFER, 0, dots.data, 0, dots.count * 3);
        gl.enableVertexAttribArray(0);
        gl.vertexAttribPointer(0, 3, gl.FLOAT, false, 0, 0);
        gl.drawArrays(gl.POINTS, 0, dots.count);
        gl.disable(gl.BLEND);
      }
    }
    /** Draws a frame nobody sees. A driver puts off the last of the work on a
        program until it first draws with it, and that would otherwise land in
        the first frame of the first wave. Call it with the screens in, at
        rest: the canvas is left clear. */
    prime(front, style, lumps, dots, options = {}) {
      if (!this.ok) return;
      const gl = this.gl;
      gl.enable(gl.SCISSOR_TEST);
      gl.scissor(0, 0, 1, 1);
      this.render(front, style, lumps, dots, options);
      gl.disable(gl.SCISSOR_TEST);
      this.clear();
    }
    /* Frees the textures and programs, but keeps the context: React's strict
       mode mounts the same canvas again straight after, and a lost context
       would not come back. The canvas going away frees it. */
    dispose() {
      if (!this.ok) return;
      const gl = this.gl;
      this.dropScreen(this.screens.content);
      this.dropScreen(this.screens.revealed);
      this.screens = { content: null, revealed: null };
      if (this.blank) gl.deleteTexture(this.blank);
      this.blank = null;
      for (const t of this.scratches.values()) this.drop(t);
      this.scratches.clear();
      for (const p of [this.main, this.blur, this.copy, this.dot]) gl.deleteProgram(p.p);
      gl.deleteBuffer(this.quad);
      gl.deleteBuffer(this.dots);
    }
  };
  return __toCommonJS(entry_exports);
})();
