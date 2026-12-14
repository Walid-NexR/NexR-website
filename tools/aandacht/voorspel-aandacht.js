// Onderzoeksgebaseerde aandachtsvoorspelling (GEEN gemeten bezoekersdata).
// Model: NN/g scrolling & attention (2018), horizontal attention leans left (2010/2024), F- en layer-cake-patroon (2017).
const { chromium } = require('playwright-core');
const [,, url, out, mode, maxScreens] = process.argv;
const mobile = mode === 'mobile';

(async () => {
  const browser = await chromium.launch({ executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', headless: true });
  const ctx = await browser.newContext(mobile
    ? { viewport: { width: 390, height: 844 }, deviceScaleFactor: 1, isMobile: true, hasTouch: true }
    : { viewport: { width: 1440, height: 900 }, deviceScaleFactor: 1 });
  const page = await ctx.newPage();
  await page.goto(url, { waitUntil: 'networkidle' });
  // Lazy-load en reveal-animaties uitschakelen
  await page.addStyleTag({ content: '.nx-reveal{opacity:1!important;transform:none!important} *{animation:none!important;transition:none!important} .nx-cookie, #wpadminbar{display:none!important}' });
  await page.evaluate(async () => { for (let y = 0; y < document.body.scrollHeight; y += 600) { window.scrollTo(0, y); await new Promise(r => setTimeout(r, 60)); } window.scrollTo(0, 0); });
  await page.waitForTimeout(800);

  const info = await page.evaluate(({ maxScreens }) => {
    const vw = window.innerWidth, vh = window.innerHeight;
    const H = Math.min(document.documentElement.scrollHeight, vh * maxScreens);
    // Aandeel kijktijd per schermhoogte (NN/g 2018: 57 % eerste scherm, 74 % eerste twee, daarna dun verspreid).
    const screenW = [0.57, 0.17, 0.08, 0.05, 0.035, 0.025, 0.02, 0.015, 0.012, 0.01, 0.008, 0.006];
    const vert = (y) => {
      const s = Math.floor(y / vh), within = (y % vh) / vh;
      let w = (screenW[s] ?? 0.005) / 0.57;
      if (s === 0) w *= within < 0.5 ? 1.15 : 0.8; // >65 % van de tijd boven de vouw in de bovenste helft
      return w;
    };
    const horiz = (x) => 1 - 0.5 * Math.min(1, Math.max(0, x / vw)); // aandacht leunt links (~69/30)
    const spots = [];
    const add = (x, y, r, w) => { if (y < H) spots.push([x, y, r, w * vert(y) * horiz(x)]); };
    const visible = (el) => { const s = getComputedStyle(el); const b = el.getBoundingClientRect(); return s.visibility !== 'hidden' && s.display !== 'none' && b.width > 4 && b.height > 4; };
    const box = (el) => { const b = el.getBoundingClientRect(); return { x: b.left + scrollX, y: b.top + scrollY, w: b.width, h: b.height }; };
    const R = vw < 600 ? 0.6 : 1;
    // Koppen: layer-cake-patroon, begin van de regel krijgt de meeste aandacht
    document.querySelectorAll('h1,h2,h3,.nx-eyebrow').forEach(el => {
      if (!visible(el)) return; const b = box(el);
      const lvl = el.tagName === 'H1' ? 1.0 : el.tagName === 'H2' ? 0.75 : el.tagName === 'H3' ? 0.5 : 0.25;
      const lh = Math.max(20, parseFloat(getComputedStyle(el).lineHeight) || 30);
      for (let ly = b.y + lh / 2; ly < b.y + b.h; ly += lh) {
        const len = Math.min(b.w, 520 * R);
        for (let i = 0; i < 4; i++) add(b.x + len * (0.08 + i * 0.25), ly, 70 * R, lvl * (1 - i * 0.18));
      }
    });
    // Lopende tekst: F-patroon, vooral de eerste woorden van de eerste regels
    document.querySelectorAll('p, li').forEach(el => {
      if (!visible(el) || el.closest('nav, header, footer')) return; const b = box(el);
      const lh = Math.max(16, parseFloat(getComputedStyle(el).lineHeight) || 24);
      let n = 0;
      for (let ly = b.y + lh / 2; ly < b.y + b.h; ly += lh, n++) {
        const decay = Math.max(0.25, 1 - n * 0.2);
        add(b.x + 40 * R, ly, 45 * R, 0.22 * decay);
        if (n < 2) add(b.x + Math.min(b.w * 0.45, 260 * R), ly, 50 * R, 0.14 * decay);
      }
    });
    // Knoppen (contrastrijk, klikdoel)
    document.querySelectorAll('.nx-btn, .elementor-button, button[type=submit], .nx-ebtn').forEach(el => {
      if (!visible(el) || el.closest('header')) return; const b = box(el);
      add(b.x + b.w / 2, b.y + b.h / 2, Math.max(50, b.w * 0.55) * R, 0.55);
    });
    // Beeld: trekt een eerste blik, minder dan tekst bij taakgericht kijken
    document.querySelectorAll('main img, .elementor img, video, section img').forEach(el => {
      if (!visible(el) || el.closest('header, footer') || el.classList.contains('nx-logo-img')) return; const b = box(el);
      add(b.x + b.w / 2, b.y + b.h * 0.4, Math.max(b.w, b.h) * 0.38, 0.35);
    });
    // Navigatie en logo
    document.querySelectorAll('header a').forEach(el => { if (!visible(el)) return; const b = box(el); add(b.x + b.w / 2, b.y + b.h / 2, 40 * R, 0.25); });
    return { H, vw, vh, spots };
  }, { maxScreens: Number(maxScreens || 6) });

  const shares = await page.evaluate(({ H, vw, spots, mobile }) => {
    const CELL = 6, gw = Math.ceil(vw / CELL), gh = Math.ceil(H / CELL);
    const grid = new Float32Array(gw * gh);
    for (const [x, y, r, w] of spots) {
      const sg = r / 2 / CELL, cx = x / CELL, cy = y / CELL, R = Math.ceil(sg * 3);
      for (let j = Math.max(0, Math.floor(cy - R)); j < Math.min(gh, cy + R); j++)
        for (let i = Math.max(0, Math.floor(cx - R)); i < Math.min(gw, cx + R); i++) {
          const dx = i - cx, dy = j - cy; grid[j * gw + i] += w * Math.exp(-(dx * dx + dy * dy) / (2 * sg * sg));
        }
    }
    let max = 0; for (const v of grid) max = Math.max(max, v);
    const stops = [[0, [0, 0, 255, 0]], [0.06, [0, 80, 255, 60]], [0.2, [0, 190, 140, 110]], [0.4, [150, 225, 0, 140]], [0.6, [255, 200, 0, 160]], [0.8, [255, 90, 0, 175]], [1, [215, 0, 0, 190]]];
    const col = (t) => { for (let k = 1; k < stops.length; k++) if (t <= stops[k][0]) { const [t0, c0] = stops[k - 1], [t1, c1] = stops[k]; const f = (t - t0) / (t1 - t0); return c0.map((v, j) => v + (c1[j] - v) * f); } return stops[stops.length - 1][1]; };
    const small = document.createElement("canvas"); small.width = gw; small.height = gh;
    const sg2 = small.getContext("2d"), img = sg2.createImageData(gw, gh), d = img.data;
    for (let k = 0; k < grid.length; k++) { const c2 = col(Math.pow(grid[k] / max, 0.7)); d[k*4] = c2[0]; d[k*4+1] = c2[1]; d[k*4+2] = c2[2]; d[k*4+3] = c2[3]; }
    sg2.putImageData(img, 0, 0);
    let total = 0; for (const v of grid) total += v;
    const secs = [...document.querySelectorAll("[data-nx-section], .elementor > .e-con, .elementor > section, .nx-wf-section")].filter(e => e.getBoundingClientRect().height > 40);
    const res = secs.map(e => { const b = e.getBoundingClientRect(); const y0 = Math.floor((b.top + scrollY) / CELL), y1 = Math.min(gh, Math.ceil((b.bottom + scrollY) / CELL)); let sum = 0; for (let j = Math.max(0, y0); j < y1; j++) for (let i = 0; i < gw; i++) sum += grid[j * gw + i]; const h = e.querySelector("h1,h2"); return { kop: h ? h.textContent.trim().replace(/\s+/g, " ") : "(zonder kop)", top: Math.round(b.top + scrollY), aandeel: Math.round(sum / total * 1000) / 10 }; });
    const c = document.createElement("canvas"); c.width = vw; c.height = H;
    const g = c.getContext("2d"); g.imageSmoothingEnabled = true; g.imageSmoothingQuality = "high"; g.drawImage(small, 0, 0, vw, H);
    Object.assign(c.style, { position: 'absolute', left: 0, top: 0, width: vw + 'px', height: H + 'px', zIndex: 99998, pointerEvents: 'none', filter: 'blur(4px)' });
    document.body.appendChild(c);
    const lab = document.createElement('div');
    lab.textContent = 'VOORSPELDE AANDACHT · HYPOTHESE OP BASIS VAN EYE-TRACKINGONDERZOEK · GEEN GEMETEN BEZOEKERSDATA';
    Object.assign(lab.style, { position: 'absolute', left: '8px', top: '8px', zIndex: 99999, background: '#fff7ed', color: '#b45309', border: '2px solid #b45309', font: `700 ${mobile ? 10 : 13}px system-ui,Arial`, padding: '6px 10px', borderRadius: '6px', maxWidth: (vw - 16) + 'px' });
    document.body.appendChild(lab);
    // Vouwlijnen per schermhoogte
    for (let y = window.innerHeight, s = 2; y < H; y += window.innerHeight, s++) {
      const l = document.createElement('div');
      Object.assign(l.style, { position: 'absolute', left: 0, top: y + 'px', width: vw + 'px', borderTop: '2px dashed rgba(0,0,0,.55)', zIndex: 99999 });
      const t = document.createElement('span'); t.textContent = `scherm ${s}`;
      Object.assign(t.style, { position: 'absolute', right: '8px', top: '2px', background: 'rgba(0,0,0,.7)', color: '#fff', font: '600 11px system-ui', padding: '2px 6px', borderRadius: '3px' });
      l.appendChild(t); document.body.appendChild(l);
    }
    return res;
  }, { ...info, mobile });
  await page.screenshot({ path: out, clip: { x: 0, y: 0, width: info.vw, height: info.H }, fullPage: true });
  console.log(JSON.stringify(shares));
  console.log(out, info.vw + 'x' + info.H, 'spots', info.spots.length);
  await browser.close();
})();
