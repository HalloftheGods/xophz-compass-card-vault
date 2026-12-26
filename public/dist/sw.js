/**
 * My Card Vault - Progressive Web App Service Worker
 *
 * Stores the whole app at install so it opens with no network (show floor and
 * convention use), and keeps recently viewed images and fonts.
 *
 * Strict Hygiene: Zero em dashes (hyphens or colons only).
 */

// 613b8cbcb658 is replaced with the build hash by the stampServiceWorker plugin
// in vite.config.ts, so every deploy changes this file, reinstalls the worker and
// lets activate delete the previous cache. Unstamped (dev) it stays a literal.
const CACHE_PREFIX = 'card-vault-pwa-';
const CACHE_NAME = 'card-vault-pwa-v4-613b8cbcb658';
// Images and fonts picked up while browsing. Kept apart from the app's own files so a
// logout can drop them without losing the offline app. Pictures from other sites that
// do not allow reading (no CORS) are not stored and need a connection.
const RUNTIME_CACHE = `${CACHE_NAME}-runtime`;

// WordPress serves this script next to the app page and fills in the path of the
// built files (Card_Vault_Public::prepare_service_worker). Served as a plain file
// (dev server, standalone host) the built files sit beside it.
const SERVED_BASE = '__DIST_BASE__';
const DIST_BASE = SERVED_BASE.startsWith('/') ? SERVED_BASE : './';
const SHELL_URL = `${DIST_BASE}index.html`;

// Every built script, style and font, filled in by stampServiceWorker. All of them
// are needed: a page the user has not opened yet must still open offline.
const BUILD_ASSETS = ["assets/AIGradingModal-BZzrfpmO.js","assets/AppSettingsSection-B2hJMWso.js","assets/AppSettingsSection-CcIye2rU.css","assets/AppSplashPage-C1Ii4r3-.js","assets/AppSplashPage-ClaorrHt.css","assets/BackupExportModal-CZ5-Yki_.js","assets/BuyerPortalSection-B0oxmMcW.js","assets/CameraScannerView-1_UV6tR9.css","assets/CameraScannerView-oEDTjOIa.js","assets/CardDatabaseLinkPickerModal-BuTk_zxL.js","assets/CardDetailModal-BhRjWfXx.css","assets/CardDetailModal-vC7PCt8O.js","assets/CardDetailNotes-Cb_E7wck.js","assets/CardShowBidBoard-YHpPzrmP.js","assets/CardShowPosModal-CmR_pf3p.js","assets/CardVaultLicenseModal-LuobFIJA.js","assets/CardsDatabaseSection-BHlNS-F1.js","assets/CardsDatabaseSection-DLNUhRlM.css","assets/CatalogLayoutTemplate-BuOU7DP2.js","assets/CatalogLayoutTemplate-C3SOTlIz.css","assets/ConditionPill-Bb8QUuuU.js","assets/ConsignmentHub-C1X0c6Et.css","assets/ConsignmentHub-DasX_I_C.js","assets/ConsignmentIntakeModal-DNhpjn_R.js","assets/ConsignorProfileModal-B2BiYGUs.js","assets/FullCollectionOfferModal-BaqV2z94.js","assets/GradingAnalyzingState-Bwb5oqL6.js","assets/ImportCsvModal-DDppJbtQ.js","assets/IntakeAppraisalDesk-CHwJ_CoA.js","assets/InterestDeskSection-BLU_5_RI.css","assets/InterestDeskSection-SLB37nw9.js","assets/InventoryCatalogSection-7drrMU2b.css","assets/InventoryCatalogSection-Ceyvv07m.js","assets/KioskPinModal-Bk3mzVh-.js","assets/LabelPrintModal-DhuEPHSb.js","assets/LabelStudioSection-aOE84rdH.js","assets/LicenseSuccessModal-a_l26Tf7.js","assets/LotBuyoutModal--XMNvLg8.js","assets/LotBuyoutSection-BWvz4Nbt.js","assets/MarketAnalyticsModal-C-UvYPtS.js","assets/MarketAnalyticsSection-cGR-35s4.js","assets/MarketRepricerTab-DVLh6fdg.js","assets/NavigationControlsSettings-FopqlL9r.js","assets/PaginationControls-8w6rzrQV.css","assets/PaginationControls-Br2uvRDH.js","assets/PortfolioPage-CIvPOZy7.js","assets/PortfolioQRCodeModal-D2IAWYo9.css","assets/PortfolioQRCodeModal-DL3-Ae8E.js","assets/PortfolioQrPage-9RoOKZh7.js","assets/PriceAge-DLd3w2ex.js","assets/PwaInstallModal-CrWgGsou.js","assets/QrPrintSign-BaJh0RyU.js","assets/QrPrintSign-DmDUnuht.css","assets/QuickAddModal-DngEpDak.js","assets/SalesPayoutLedger-CfxXMaDv.js","assets/ScanHistoryDrawer-B5JgmLF9.js","assets/ScanHistorySection-B-rr61VV.js","assets/SetSelectorModal-ghAagmL7.js","assets/ShopSettingsModal-DJ3tWh7r.js","assets/ShowModeKiosk-BrTS2lEo.css","assets/ShowModeKiosk-WcjnHneS.js","assets/StandardMarketingConditionsModal-h_8Fm_5d.js","assets/SyncBackupSection-Dd7LmGeK.js","assets/TurnkeySiteModal-svyQsUBo.js","assets/UserLoginModal-BAh7O0gM.css","assets/UserLoginModal-BHdlLfJ6.js","assets/UserProfileSection-CcZeC8h7.css","assets/UserProfileSection-D26SVSc6.js","assets/UserRegisterModal-CHuzEltX.js","assets/UserRegisterModal-DIKFlWic.css","assets/VAvatar-C-SI0TYT.css","assets/VAvatar-DJqdVjuC.js","assets/VBtn-CFa_g3Ib.css","assets/VBtn-Cj_3mLzG.js","assets/VCard-9vGaQ9Vu.js","assets/VCard-CSJpUMri.css","assets/VCardText-C2xuYAdl.js","assets/VCheckboxBtn-C07Qu3jt.js","assets/VChip-B78cdjfX.js","assets/VChip-Di9u98-t.css","assets/VDefaultsProvider-CYNE6xVh.js","assets/VDivider-BFFsaRlw.js","assets/VDivider-BeM1gRhl.css","assets/VIcon-BB85omPK.js","assets/VIcon-CH4lNufO.css","assets/VImg-BWluqFyb.css","assets/VImg-HhEq7vTY.js","assets/VInput-DjY6q18d.js","assets/VInput-r2VCPtYV.css","assets/VOverlay-CKBxglwy.css","assets/VOverlay-D2nSebi-.js","assets/VProgressCircular-C5H8pvuE.js","assets/VProgressCircular-D4B5vCxb.css","assets/VRow-Beb-pDwa.js","assets/VRow-Dd63ltWq.css","assets/VSelect-C_hAwJUI.js","assets/VSelect-Xb6NhU4l.css","assets/VSelectionControl-CgKG0efP.css","assets/VSelectionControl-prg8m7bK.js","assets/VSheet-B7Vm5FyN.css","assets/VSheet-CYvmg0uF.js","assets/VSlideGroup-Besgakg5.js","assets/VSlideGroup-hNb4GLXw.css","assets/VTextField-ABCCtrTQ.js","assets/_plugin-vue_export-helper-BDNMzG2s.js","assets/api-w5zMGGS0.js","assets/arrow-down-up-C8igkuJ7.js","assets/arrow-up-right-tRmlSpMf.js","assets/autofocus-B_mCXygr.css","assets/autofocus-D0jBa3gT.js","assets/award-DRGEzzWB.js","assets/barcode-card-resolver-BcclREFu.js","assets/calculations-DKumOygm.js","assets/camera-off-CPZTBBRl.js","assets/card-accent-O82xzeNG.js","assets/card-tile-helpers-CxYvZhDT.js","assets/catalog-CGVAaAQp.js","assets/catalog-sets-Cid2yUni.js","assets/chart-no-axes-column-D8RlWxBN.js","assets/check-DUd5rpE4.js","assets/chevron-right-dyGLPiCB.js","assets/circle-check-D1dj_Ota.js","assets/community-BWNUcn-X.js","assets/consignors-CzuueFZh.js","assets/createSimpleFunctional-B7MjhIGE.js","assets/csv-cell-CGPdc2Zc.js","assets/debug-Ducb4MM9.js","assets/deepEqual-DJl-nxEp.js","assets/delimited-rows-D9HJGLfP.js","assets/display-U6JQmIyx.js","assets/droplets-CyhsRKXS.js","assets/easing-DwbZkzeH.js","assets/echarts-B9UZz6rY.js","assets/external-link-D5UBsJxm.js","assets/eye-2ueHV9bL.js","assets/eye-off-CtFYBmFc.js","assets/flame-CIAH78vE.js","assets/focusTrap-DzskGNlZ.js","assets/funnel-Cyi58ZyZ.js","assets/globe-0-RIqKce.js","assets/group-BequPd1_.js","assets/http-client-C230BLpG.js","assets/image-D7UvEJJh.js","assets/index-DMs4zE1g.js","assets/index-DjXHEwAZ.css","assets/info-Dn0p1hVp.js","assets/intersect-C4QqEg0N.js","assets/inventory-Dq0jk3jI.js","assets/label-helpers-Cyy4xlh9.js","assets/label-print-B--PWlka.js","assets/label-print-BghvWKKC.css","assets/layout-BDRxD0f7.js","assets/layout-grid-D8Qhfodl.js","assets/lazy-DvBVwMi2.js","assets/leaf-Du4jRwPF.js","assets/license-DkemFnZG.js","assets/list-DyG7dIR-.js","assets/loader-BftaTGDS.js","assets/loader-KetB1dC_.css","assets/loader-circle-BPOSj6l5.js","assets/lock-B9IgwViO.js","assets/log-out-DeaLrf_P.js","assets/lot-buyout-BPRbR38K.js","assets/mail-BchRJP4j.js","assets/map-pin-GkD9U0-j.js","assets/market-links-Bo3aIdqp.js","assets/minimize-2-B9gqDAgW.js","assets/minus-W9dWzqqL.js","assets/o-card-detail-page-Bo_QhzZO.js","assets/o-card-detail-page-DvgPOH12.css","assets/o-pokedex-section-BQLP_BhW.css","assets/o-pokedex-section-DdTT17oo.js","assets/offlineQueue-DCXXBzzA.js","assets/package-plus-BalZU2Y8.js","assets/palette-Bik55tcu.js","assets/percent-Blky7oVP.js","assets/phone-DMf5gRKa.js","assets/pinia-0ZHHKWvT.js","assets/plus-Iwa6BACP.js","assets/portfolio-qr.controller-BtrmolTJ.js","assets/resizeObserver-MgSt2hdk.js","assets/ripple-CJI50hIQ.css","assets/ripple-DbnP0jnh.js","assets/rolldown-runtime-BLXQ4ufn.js","assets/rotate-ccw-BNTxRQZa.js","assets/router-DCYW3SoW.js","assets/runtime-core.esm-bundler-BOGA45cM.js","assets/runtime-dom.esm-bundler-BvwBzOTj.js","assets/salesLedger-3E_48LBN.js","assets/scopeId-0JeUooes.js","assets/share-2-BC7oEnay.js","assets/shield-check-BmT7H1Fg.js","assets/shield-exclamation-point-CAQT65_M.js","assets/sliders-horizontal-zp8UikVF.js","assets/square-check-big-B_T7g1v7.js","assets/ssrBoot-DR16p-BK.js","assets/star-Btawf0H8.js","assets/storage-Bn2E4T_c.js","assets/tag-DCEZKOIO.js","assets/transition-C364Xk2V.js","assets/transitions-ewwpV_wy.js","assets/trending-down-Dn_UPS2Z.js","assets/trending-up-pFqqzADL.js","assets/triangle-exclamation-point-9f7w67Uc.js","assets/useAppEdition-kIGqbDUT.js","assets/usePredicateFilter-Y2U59noA.js","assets/useSharedController-DJI3WjeY.js","assets/useSubpageBottomNav-BY6aDuxM.js","assets/useTimeoutFn-C7sslP3t.js","assets/useToast-9Yyf_zl2.js","assets/useTurnstile-rUNS3R7w.js","assets/useVaultModals-BswnGbDG.js","assets/v-trade-desk-AZsuPRfu.js","assets/v-trade-desk-CR4u8vE4.css","assets/variant-D1RMHngh.js","assets/vue-router-ClDKww6Y.js","assets/wallet-D_y_7KP9.js","assets/wifi-off-CL3lhO4u.js","assets/zoom-in-BCmR_SAe.js"];

// The app page itself is deliberately not precached: the server renders it per user
// (nonce, email, role), so a shared device must never replay it offline.
const CORE_ASSETS = [
  'manifest.webmanifest',
  'manifest.json',
  'favicon.ico',
  'favicon.svg',
  'assets/icon.svg',
  'icons/favicon-32x32.png',
  'icons/favicon-16x16.png',
  'icons/icon-192x192.png',
  'icons/icon-512x512.png',
  'icons/icon-maskable-192x192.png',
  'icons/icon-maskable-512x512.png',
  'icons/apple-touch-icon.png'
];

// All listeners below are bound to this controller's signal so they can be
// removed together via lifecycle.abort(). The worker never calls abort() itself:
// the browser discards listeners when it terminates the worker.
const lifecycle = new AbortController();

async function precacheFile(cache, url, options) {
  const response = await fetch(url, options);
  if (!response.ok) throw new Error(`Precache failed (${response.status}): ${url}`);
  await cache.put(url, response);
}

// The shell's relative links would resolve against the page it stands in for, so
// they are pointed at the built files. The mark tells the app this is not a page the
// site sent, so it uses the remembered role (src/lib/remembered-role.ts).
async function precacheShell(cache) {
  const response = await fetch(SHELL_URL, { cache: 'no-cache' });
  if (!response.ok) throw new Error(`Precache failed (${response.status}): ${SHELL_URL}`);
  const html = (await response.text())
    .replace('<html', '<html data-offline-shell')
    .replace(/\b(src|href)="(?![a-z]+:|\/|#)(?:\.\/)?([^"]+)"/gi, `$1="${DIST_BASE}$2"`);
  await cache.put(SHELL_URL, new Response(html, {
    status: 200,
    headers: { 'Content-Type': 'text/html; charset=UTF-8' }
  }));
}

// Other apps on this origin have their own caches, so only this app's are touched.
async function deleteOwnCaches(keep) {
  const names = await caches.keys();
  await Promise.all(
    names
      .filter((name) => name.startsWith(CACHE_PREFIX) && !keep.includes(name))
      .map((name) => caches.delete(name))
  );
}

function storeRuntimeCopy(request, response) {
  if (!response || response.status !== 200) return;
  const clone = response.clone();
  caches.open(RUNTIME_CACHE).then((cache) => cache.put(request, clone)).catch(() => {});
}

// 1. Install Event: store the whole app. A missing app file fails the install, so the
// previous worker and its complete cache stay in use. Icons are optional.
self.addEventListener('install', (event) => {
  event.waitUntil((async () => {
    try {
      const cache = await caches.open(CACHE_NAME);
      await Promise.all([
        precacheShell(cache),
        ...BUILD_ASSETS.map((file) => precacheFile(cache, `${DIST_BASE}${file}`))
      ]);
      await Promise.allSettled(
        CORE_ASSETS.map((file) => precacheFile(cache, `${DIST_BASE}${file}`, { cache: 'no-cache' }))
      );
    } catch (err) {
      await caches.delete(CACHE_NAME);
      throw err;
    }
    await self.skipWaiting();
  })());
}, { signal: lifecycle.signal });

// 2. Activate Event: Clean up outdated caches and claim clients
self.addEventListener('activate', (event) => {
  event.waitUntil(
    deleteOwnCaches([CACHE_NAME, RUNTIME_CACHE]).catch(() => {}).then(() => self.clients.claim())
  );
}, { signal: lifecycle.signal });

// 3. Fetch Event: network for pages, stored copies for static files
self.addEventListener('fetch', (event) => {
  const { request } = event;

  // Only intercept GET requests with http/https schemes
  if (request.method !== 'GET') return;
  if (!request.url.startsWith('http')) return;

  const url = new URL(request.url);

  // Bypass Vite dev server internal paths, HMR, and unbundled modules
  const isViteInternal = url.pathname.startsWith('/@') ||
    url.pathname.includes('/node_modules/.vite/') ||
    url.pathname.includes('/src/') ||
    url.searchParams.has('t') ||
    url.searchParams.has('v');
  if (isViteInternal) return;

  // The API is left to the browser: an offline request then fails as a network error,
  // which is what the app and its offline queue already handle.
  const isApiRequest = url.pathname.includes('/wp-json/') ||
    url.pathname.includes('/api/') ||
    url.searchParams.has('rest_route');
  if (isApiRequest) return;

  // When the app is the site's homepage the scope covers all of WordPress.
  const isWordPressScreen = /\/wp-(admin\/|login\.php)/.test(url.pathname);
  if (isWordPressScreen) return;

  // HTML Navigation Requests: network only. The response is per-user HTML, so it
  // is never written to the cache. Offline falls back to the user-neutral
  // precached index.html shell.
  if (request.mode === 'navigate') {
    if (request.destination !== 'document') return;
    event.respondWith(
      fetch(request)
        .catch(async () => {
          const shell = await caches.match(SHELL_URL).catch(() => null);
          if (shell) return shell;

          return new Response('Offline: Please connect to the internet to load Card Vault.', {
            status: 503,
            headers: { 'Content-Type': 'text/plain' }
          });
        })
    );
    return;
  }

  // Static files only. Anything else (for example third-party search results) is left
  // to the browser and never cached.
  const isStaticAsset = request.destination === 'script' ||
    request.destination === 'style' ||
    request.destination === 'image' ||
    request.destination === 'font' ||
    url.pathname.match(/\.(js|css|png|jpg|jpeg|svg|webp|woff|woff2|ttf|ico)$/i);
  if (!isStaticAsset) return;

  event.respondWith((async () => {
    const stored = await caches.match(request, { ignoreVary: true }).catch(() => undefined);
    // Built files carry a content hash in their name, so a stored one is current
    const isBuiltFile = url.pathname.startsWith(`${DIST_BASE}assets/`);
    if (stored && isBuiltFile) return stored;

    const fromNetwork = fetch(request).then((response) => {
      storeRuntimeCopy(request, response);
      return response;
    });
    const canAnswerNow = Boolean(stored);
    if (canAnswerNow) {
      // Stale-while-revalidate: answer now, refresh in the background
      fromNetwork.catch(() => {});
      return stored;
    }
    return fromNetwork.catch(() => new Response('', { status: 504, statusText: 'Gateway Timeout' }));
  })());
}, { signal: lifecycle.signal });

// 4. Message Handler: Skip waiting trigger
self.addEventListener('message', (event) => {
  if (event.data && event.data.type === 'SKIP_WAITING') {
    self.skipWaiting();
  }
  // Sent on logout so a shared device keeps no browsed content for the next user. The
  // app's own files are the same for everyone and stay, so it still opens offline.
  if (event.data && event.data.type === 'CLEAR_CACHES') {
    event.waitUntil(deleteOwnCaches([CACHE_NAME]).catch(() => {}));
  }
}, { signal: lifecycle.signal });
