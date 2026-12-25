// Make every picture of the logo from webpanel/App/Views/mark.svg (the aircraft above the station, the same left
// and right): node scripts/dev/make_logo.js   (needs Playwright). The footer and the menu include mark.svg itself.
const fs = require('fs'), path = require('path');
const { chromium } = require('playwright');
const root = path.join(__dirname, '../..'), web = path.join(root, 'webpanel/public/assets/web_img');
const mark = fs.readFileSync(path.join(root, 'webpanel/App/Views/mark.svg'), 'utf8').trim();
const plane = mark.slice(0, mark.indexOf('<g '));          // alone where the waves would be a smudge
const DARK = '#0b1220', LIGHT = '#e8eef7';

function icon(round, scale, what) {
  return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512" color="' + LIGHT + '"><rect width="512" height="512" rx="' + round + '" fill="' + DARK +
    '"/><g transform="translate(256 256) scale(' + scale + ')">' + (what || mark) + '</g></svg>\n';
}

const FONT = "font-family=\"-apple-system, 'Segoe UI', Roboto, Arial, sans-serif\"";
function banner(ink) {
  return '<svg xmlns="http://www.w3.org/2000/svg" width="630" height="114" viewBox="0 0 420 76" role="img" aria-label="Raspberry-AeroLink" color="' + ink + '">\n' +
    '  <g transform="translate(38 38)">' + mark + '</g>\n' +
    '  <text x="84" y="44" ' + FONT + ' font-size="27" font-weight="800" textLength="316" lengthAdjust="spacingAndGlyphs" fill="' + ink + '">RASPBERRY-<tspan fill="#5b9cf5">AEROLINK</tspan></text>\n' +
    '  <text x="85" y="63" ' + FONT + ' font-size="11.5" textLength="314" lengthAdjust="spacing" fill="' + ink + '" opacity="0.6">VDL2 · ACARS · AIRCRAFT MESSAGES</text>\n</svg>\n';
}

// an .ico that holds PNGs
function ico(pngs) {
  const head = Buffer.alloc(6 + 16 * pngs.length);
  head.writeUInt16LE(1, 2); head.writeUInt16LE(pngs.length, 4);
  let at = head.length;
  pngs.forEach(([size, png], i) => {
    const o = 6 + 16 * i;
    head[o] = size; head[o + 1] = size; head.writeUInt16LE(1, o + 4); head.writeUInt16LE(32, o + 6);
    head.writeUInt32LE(png.length, o + 8); head.writeUInt32LE(at, o + 12);
    at += png.length;
  });
  return Buffer.concat([head].concat(pngs.map((p) => p[1])));
}

(async () => {
  const b = await chromium.launch();
  async function png(svg, size) {
    const p = await b.newPage({ viewport: { width: size, height: size } });
    await p.setContent('<style>body{margin:0}svg{display:block;width:100vw;height:100vh}</style>' + svg);
    const out = await p.screenshot({ omitBackground: true });
    await p.close();
    return out;
  }
  const small = '<g transform="translate(0 11.9)">' + plane + '</g>';
  const save = (f, data) => fs.writeFileSync(path.join(web, f), data);
  save('icon.svg', icon(96, 6.3));
  for (const s of [192, 512]) { save('icon-' + s + '.png', await png(icon(96, 6.3), s)); }
  save('icon-maskable-512.png', await png(icon(0, 5), 512));      // Android cuts a circle of 80 % out of it
  save('apple-touch-icon.png', await png(icon(0, 5.9), 180));     // iOS rounds the corners itself
  save('favicon.ico', ico([[16, await png(icon(96, 9.6, small), 16)], [32, await png(icon(96, 6.6), 32)], [48, await png(icon(96, 6.6), 48)]]));
  fs.writeFileSync(path.join(root, 'assets/raspberry-aerolink-light.svg'), banner('#1d2733'));
  fs.writeFileSync(path.join(root, 'assets/raspberry-aerolink-dark.svg'), banner(LIGHT));
  await b.close();
})();
