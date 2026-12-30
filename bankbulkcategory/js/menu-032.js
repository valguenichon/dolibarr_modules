/* BankBulkCategory 0.4.0
 * Dolibarr 22 / standard Eldy menu: the Bank / Cash section is assembled by PHP,
 * so the module's submenu entry can be absent depending on the menu handler.
 * This script relocates an existing link, or inserts the missing submenu link
 * immediately after the native "List transactions by category" item.
 * The destination page ALWAYS validates Dolibarr permissions on the server.
 */
(function () {
  'use strict';

  function isPath(link, suffix) {
    try {
      return new URL(link.href, window.location.href).pathname.endsWith(suffix);
    } catch (_e) {
      return false;
    }
  }

  function modulePageUrl() {
    // Derive the real custom-directory URL from Dolibarr's loaded script.
    // Unlike a guessed /bankbulkcategory path, this also works under /custom
    // and under installations hosted in an arbitrary subdirectory.
    let script = document.currentScript;
    if (!script || !/\/bankbulkcategory\/js\/menu-032\.js(?:\?|$)/.test(script.src)) {
      script = Array.from(document.scripts).find(function (s) {
        return /\/bankbulkcategory\/js\/menu-032\.js(?:\?|$)/.test(s.src);
      });
    }
    if (!script || !script.src) return null;
    const url = new URL(script.src, window.location.href);
    url.pathname = url.pathname.replace(/\/js\/menu-032\.js$/, '/uncategorized.php');
    url.search = '';
    url.searchParams.set('mainmenu', 'bank');
    url.searchParams.set('leftmenu', 'bcb_uncategorized');
    url.hash = '';
    return url;
  }

  function alignModuleRow(moduleItem, moduleLink) {
    // Dolibarr renders the menu depth as literal NBSP text before the anchor.
    // Depending on which bank menu entry was chosen as parent, the module item
    // may be rendered at depth 2 rather than the native entries' depth 1.
    // Strip ONLY that leading indentation; preserve the link and its behavior.
    let node = moduleItem.firstChild;
    while (node && node !== moduleLink) {
      const next = node.nextSibling;
      if (node.nodeType === 3 && /^[\s\u00a0]*$/.test(node.nodeValue)) {
        node.remove();
      }
      node = next;
    }
  }

  function fixBankMenu() {
    const anchors = document.querySelectorAll('a[href]');
    let nativeLink = null;
    let moduleLink = null;
    for (const link of anchors) {
      // Only act on menu items, never on links in page content.
      if (!link.closest('div.menu_contenu')) continue;
      if (!nativeLink && isPath(link, '/compta/bank/budget.php')) nativeLink = link;
      if (!moduleLink && isPath(link, '/bankbulkcategory/uncategorized.php')) moduleLink = link;
      if (nativeLink && moduleLink) break;
    }
    if (!nativeLink) return; // Not the Bank / Cash submenu.
    const nativeItem = nativeLink.closest('div.menu_contenu');
    if (!nativeItem || !nativeItem.parentElement) return;

    if (moduleLink) {
      moduleLink.textContent = 'Catégories à vérifier';
      moduleLink.title = moduleLink.textContent;
      const moduleItem = moduleLink.closest('div.menu_contenu');
      if (moduleItem && moduleItem !== nativeItem) {
        // Relocate the module's menu row into the bank block if necessary,
        // and normalize the visual depth to match its native siblings.
        alignModuleRow(moduleItem, moduleLink);
        nativeItem.insertAdjacentElement('afterend', moduleItem);
        return;
      }
    }

    // No usable submenu item was registered by Dolibarr: create only the link.
    const url = modulePageUrl();
    if (!url) return;  // Avoid inserting a potentially broken guessed link.

    const item = document.createElement('div');
    item.className = 'menu_contenu menu_contenubankbulkcategory_uncategorized';
    const a = document.createElement('a');
    a.className = 'vsmenu';
    a.href = url.href;
    a.textContent = 'Catégories à vérifier';
    a.title = 'Catégories à vérifier';
    item.appendChild(a);
    item.appendChild(document.createElement('br'));
    nativeItem.insertAdjacentElement('afterend', item);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', fixBankMenu);
  } else {
    fixBankMenu();
  }
})();
