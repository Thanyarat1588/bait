/**
 * BAIT - Frontend entry point (ES modules, no build step, no jQuery).
 * Each feature module is self-guarding: it no-ops if its markup isn't
 * present on the current page, so this file is safe to load on every page.
 * Active nav-link highlighting stays server-side ($activePage in
 * layout/header.php) — do not duplicate it here; a path-prefix match broke
 * under the /bait/ subdirectory install previously.
 *
 * This file itself is cache-busted with ?v=filemtime() at the <script src>
 * in layout/footer.php, but a plain `import './x.js'` specifier can't carry
 * a query string, so the modules it imports were exempt from that busting —
 * the browser caches each by its bare URL forever, meaning an edit to say
 * staff-tree-scale.js alone could keep serving a stale cached copy
 * indefinitely (found the hard way: a logic fix kept silently not applying
 * in testing). Dynamic import() calls, unlike static imports, accept a
 * computed URL, so window.BAIT.jsVersion (assets/js/*.js's newest mtime,
 * see includes/asset-version.php) gets appended to each one instead.
 */
const v = window.BAIT?.jsVersion ? `?v=${window.BAIT.jsVersion}` : '';
// Each feature module is loaded on its own: if one file is missing or broken (a half-finished FTP upload, say) the
// others still start, and the failure is only logged, instead of Promise.all rejecting and killing the whole script.
const MODULES = [
  ['initNav', 'nav'], ['initHeroSlider', 'hero-slider'], ['initReveal', 'reveal'], ['initLazyImages', 'lazy'],
  ['initSearch', 'search'], ['initCampusTabs', 'campus-tabs'], ['initFilters', 'filters'], ['initCounters', 'counters'],
  ['initStaffTreeScale', 'staff-tree-scale'], ['initExecBoard', 'exec-board'], ['initExecScroll', 'exec-scroll'],
  ['initCampusMap', 'campus-map'], ['initHistoryTimeline', 'history-timeline'], ['initCardSlider', 'card-slider'], ['initThaiWrap', 'thai-wrap'], ['initMourning', 'mourning'],
  ['initImageViewer', 'image-viewer'], ['initLinkTiles', 'link-tiles'], ['initFilmstrip', 'filmstrip'], ['initMarquee', 'filmstrip'],
];
// (a promise, not a top-level await: Safari 14 and older load module scripts but do not know top-level await, and
// there the whole file failed to parse, so no menu, slider or search worked at all)
const INIT = {};
const loaded = Promise.allSettled(MODULES.map(([, file]) => import(`./${file}.js${v}`))).then((settled) => {
  settled.forEach((r, i) => {
    const [name, file] = MODULES[i];
    if (r.status === 'fulfilled' && typeof r.value[name] === 'function') INIT[name] = r.value[name];
    else console.error(`BAIT: could not load ${file}.js`, r.status === 'rejected' ? r.reason : 'missing export ' + name);
  });
});
const run = (name) => { try { if (INIT[name]) INIT[name](); } catch (err) { console.error(`BAIT: ${name} failed`, err); } };

document.documentElement.classList.remove('no-js');

/** Small message at the bottom of the screen (e.g. "link copied"). */
function showToast(message) {
  let el = document.querySelector('.toast-msg');
  if (!el) {
    el = document.createElement('div');
    el.className = 'toast-msg';
    el.setAttribute('role', 'status');
    el.setAttribute('aria-live', 'polite');
    document.body.appendChild(el);
  }
  el.textContent = message;
  el.classList.add('is-visible');
  clearTimeout(showToast.timer);
  showToast.timer = setTimeout(() => el.classList.remove('is-visible'), 2200);
}

/** Copies text. The Clipboard API only exists on https/localhost — the site may
 *  run on plain http, so fall back to a hidden textarea + execCommand. */
async function copyText(text) {
  if (navigator.clipboard && window.isSecureContext) {
    try { await navigator.clipboard.writeText(text); return true; } catch { /* fall through */ }
  }
  const ta = document.createElement('textarea');
  ta.value = text;
  ta.setAttribute('readonly', '');
  ta.style.cssText = 'position:fixed;top:0;left:0;opacity:0;';
  document.body.appendChild(ta);
  ta.select();
  ta.setSelectionRange(0, text.length);
  let ok = false;
  try { ok = document.execCommand('copy'); } catch { ok = false; }
  ta.remove();
  return ok;
}

function initCopyLink() {
  document.querySelectorAll('[data-copy-link]').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const url = btn.dataset.copyLink || window.location.href;
      const ok = await copyText(url);
      const en = window.BAIT?.lang === 'en';
      showToast(ok ? (btn.dataset.copied || (en ? 'Link copied' : 'คัดลอกลิงก์แล้ว')) : (en ? 'Could not copy — copy the address from the address bar' : 'คัดลอกไม่สำเร็จ กรุณาคัดลอกจากแถบที่อยู่'));
    });
  });
}

/** Facebook: on phones hand the link to the system share sheet (Facebook's web
 *  sharer often drops the link and lands on the feed there); on desktop open
 *  the sharer in a small window. Without JS the plain <a href> still works. */
// alumni.php ทำเนียบปีที่ผ่านมา ([data-year-switch]): the year buttons show one year at a time instead of
// jumping down a long page. Starts on the year in the address (#y2567, so a shared link opens that year), else the newest.
function initAlumniYears() {
  const gallery = document.querySelector("[data-year-switch]");
  if (!gallery) return;
  const links = [...gallery.querySelectorAll('.alumni-years a[href^="#y"]')];
  const years = [...gallery.querySelectorAll(".alumni-gyear")];
  if (links.length < 2) return;
  const show = (id) => {
    years.forEach((y) => { y.hidden = y.id !== id; });
    links.forEach((a) => {
      const on = a.getAttribute("href") === "#" + id;
      a.classList.toggle("is-active", on);
      if (on) a.setAttribute("aria-current", "true"); else a.removeAttribute("aria-current");
    });
  };
  const fromHash = years.find((y) => "#" + y.id === location.hash);
  show((fromHash || years[0]).id);
  links.forEach((a) => a.addEventListener("click", (e) => {
    e.preventDefault();
    const id = a.getAttribute("href").slice(1);
    show(id);
    history.replaceState(null, "", "#" + id);
  }));
}

// alumni-detail.php section bar (.alumni-tabs): sticks under the site header (whose real height goes into
// --al-top, so the bar sits right below it at every width) and underlines the section being read.
function initAlumniTabs() {
  const bar = document.querySelector(".alumni-tabs");
  if (!bar) return;
  const header = document.querySelector(".site-header");
  const links = [...bar.querySelectorAll('a[href^="#"]')];
  const items = links.map((a) => [a, document.getElementById(a.getAttribute("href").slice(1))]).filter(([, s]) => s);
  const setTop = () => { if (header) document.documentElement.style.setProperty("--al-top", header.getBoundingClientRect().height + "px"); };
  let current = null;
  const update = () => {
    const rect = bar.getBoundingClientRect();
    const stuck = rect.top <= (header ? header.getBoundingClientRect().bottom : 0) + 1;
    const line = rect.bottom + 24;
    let active = null;
    if (stuck) for (const [a, sec] of items) if (sec.getBoundingClientRect().top <= line) active = a;
    // at the very bottom the last section may be too short to reach the line: count it as read
    if (stuck && items.length && window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 4) active = items[items.length - 1][0];
    if (active === current) return;
    if (current) { current.classList.remove("is-active"); current.removeAttribute("aria-current"); }
    current = active;
    if (active) {
      active.classList.add("is-active");
      active.setAttribute("aria-current", "true");
      const box = active.parentElement; // keep the active link visible when the bar scrolls sideways on a phone
      box.scrollTo({ left: active.offsetLeft - (box.clientWidth - active.offsetWidth) / 2, behavior: "auto" });
    }
  };
  setTop();
  update();
  // the header can change height after load (web font, wrapping): follow it
  if (header && "ResizeObserver" in window) new ResizeObserver(setTop).observe(header);
  window.addEventListener("scroll", update, { passive: true });
  window.addEventListener("resize", () => { setTop(); update(); });
}

function initShareFacebook() {
  document.querySelectorAll('[data-share-facebook]').forEach((a) => {
    a.addEventListener('click', (e) => {
      const url = a.dataset.shareUrl;
      const title = a.dataset.shareTitle || document.title;
      const isPhone = window.matchMedia('(pointer: coarse)').matches && window.innerWidth < 900;
      if (isPhone && navigator.share) {
        e.preventDefault();
        navigator.share({ title, text: title, url }).catch(() => { /* cancelled */ });
        return;
      }
      e.preventDefault();
      // no 'noopener' feature here: it makes window.open() return null, which looked like a blocked popup and sent this page to Facebook as well
      const w = window.open(a.href, 'fbshare', 'width=640,height=520');
      if (w) { try { w.opener = null; } catch (err) { /* cross-origin already */ } }
      else window.location.href = a.href; // really blocked
    });
  });
}

function boot() {
  run('initMourning');
  run('initThaiWrap');   // before the hero slider / reveal so they see the final markup
  run('initNav');
  run('initHeroSlider');
  run('initReveal');
  run('initLazyImages');
  run('initSearch');
  run('initCampusTabs');
  run('initFilters');
  run('initCounters');
  run('initStaffTreeScale');
  run('initExecBoard');
  run('initExecScroll');
  run('initCampusMap');
  run('initHistoryTimeline');
  run('initCardSlider');
  run('initImageViewer');
  run('initLinkTiles');
  run('initFilmstrip');
  run('initMarquee');
  initCopyLink();
  initShareFacebook();
  // [data-print]: the browser print dialog (where "Save as PDF" is one of the printers)
  document.querySelectorAll("[data-print]").forEach((b) => b.addEventListener("click", () => window.print()));
  initAlumniTabs();
  initAlumniYears();
}

loaded.then(() => {
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
});
