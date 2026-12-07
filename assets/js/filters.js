/**
 * BAIT - Auto-submitting filter selects (programs.php / staff.php, and the phone dropdowns that stand in for the
 * category pills on news.php / forms.php / it-news.php). Replaces the old inline onchange="applyFilter(...)" handler
 * with a reusable, CSP-friendly module. Preserves every other query param and always keeps ?lang= in sync.
 *
 * One listener on the document (change events bubble) instead of one per select: it-news.php swaps its archive,
 * dropdown included, for a fresh copy after a background feed read, and a listener bound to the old select would
 * have left the new one doing nothing.
 */
export function initFilters() {
  if (initFilters.bound) return;
  initFilters.bound = true;
  document.addEventListener('change', (e) => {
    const select = e.target instanceof Element ? e.target.closest('select[data-filter-select]') : null;
    if (!select) return;
    const url = new URL(window.location.href);
    const key = select.dataset.filterSelect;
    if (select.value) url.searchParams.set(key, select.value);
    else url.searchParams.delete(key);
    url.searchParams.delete('page');   // a new filter starts at its first page (page 3 of the old list may not exist)
    const lang = window.BAIT?.lang;
    if (lang) url.searchParams.set('lang', lang);
    window.location.href = url.toString();
  });

  // .tab-dropdown (tabDropdown() in includes/components.php, the phone stand-in for a row of pills): an open list
  // closes on a tap outside it or on Esc (focus back on its button), like any dropdown. Delegated for the same reason.
  const closeAll = (except) => document.querySelectorAll('details.tab-dropdown__menu[open]').forEach((d) => { if (d !== except) d.open = false; });
  document.addEventListener('click', (e) => {
    closeAll(e.target instanceof Element ? e.target.closest('details.tab-dropdown__menu') : null);
  });
  document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape') return;
    const open = document.querySelector('details.tab-dropdown__menu[open]');
    if (!open) return;
    open.open = false;
    open.querySelector('summary')?.focus();
  });
}
