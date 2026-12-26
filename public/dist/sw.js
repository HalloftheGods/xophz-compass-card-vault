/**
 * My Card Vault - Progressive Web App Service Worker
 *
 * Stores the whole app at install so it opens with no network (show floor and
 * convention use), and keeps recently viewed images and fonts.
 *
 * Strict Hygiene: Zero em dashes (hyphens or colons only).
 */

// 15a48e8e898c is replaced with the build hash by the stampServiceWorker plugin
// in vite.config.ts, so every deploy changes this file, reinstalls the worker and
// lets activate delete the previous cache. Unstamped (dev) it stays a literal.
const CACHE_PREFIX = 'card-vault-pwa-';
const CACHE_NAME = 'card-vault-pwa-v4-15a48e8e898c';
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
const BUILD_ASSETS = ["assets/AIGradingModal-EnGuQACR.js","assets/AppSettingsSection-BL4JTDRz.css","assets/AppSettingsSection-VfGSp6Lx.js","assets/AppSplashPage-1Jz4haUs.js","assets/AppSplashPage-ClaorrHt.css","assets/BackupExportModal-B2sJOAs7.js","assets/BuyerPortalSection-3EyfsspQ.js","assets/CameraScannerView-1_UV6tR9.css","assets/CameraScannerView-CPudsEVz.js","assets/CardDatabaseLinkPickerModal-DBUIaQpr.js","assets/CardDetailModal-5oFmCvC_.css","assets/CardDetailModal-CY5-wtnK.js","assets/CardDetailNotes-BsJoCeW8.js","assets/CardShowBidBoard-DgzIfgFk.js","assets/CardShowPosModal-DVhQS5Be.js","assets/CardVaultLicenseModal-C8HyOI5L.js","assets/CardsDatabaseSection-BAO7RuQ1.js","assets/CardsDatabaseSection-BSMbWk2-.css","assets/CatalogLayoutTemplate-C3SOTlIz.css","assets/CatalogLayoutTemplate-DVdGSGbj.js","assets/ConditionPill-ByGcqsl7.js","assets/ConsignmentHub-Bq-z-Le5.js","assets/ConsignmentHub-C1X0c6Et.css","assets/ConsignmentIntakeModal-CU-MbEHM.js","assets/ConsignorProfileModal-yyNjXGxB.js","assets/FullCollectionOfferModal-CGJnETcQ.js","assets/GradingAnalyzingState-CtVzpUMr.js","assets/ImportCsvModal-CNI4BtI5.js","assets/IntakeAppraisalDesk-BkVgy7aF.js","assets/InterestDeskSection-BXhT25Ht.js","assets/InventoryCatalogSection-7drrMU2b.css","assets/InventoryCatalogSection-AGYDh89h.js","assets/LabelPrintModal-DRVVbnTh.js","assets/LabelStudioSection-B_sOCEFk.js","assets/LicenseSuccessModal-DyW2x2yz.js","assets/LotBuyoutModal-CFdU0uHm.js","assets/LotBuyoutSection-D0HB3hxL.js","assets/MarketAnalyticsModal-CAkG3Qe_.js","assets/MarketAnalyticsSection-l5b5Faqk.js","assets/MarketRepricerTab-D8hjoaZP.js","assets/NavigationControlsSettings-BSHXEYTZ.js","assets/PaginationControls-BJ4p8iw6.css","assets/PaginationControls-DWGj1WMY.js","assets/PortfolioPage-DVk9gfBJ.js","assets/PortfolioQRCodeModal-CZqwvb64.css","assets/PortfolioQRCodeModal-CzFJDIdt.js","assets/PortfolioQrPage-B8teGtcw.js","assets/PwaInstallModal-BAGQFLok.js","assets/QrPrintSign-C64iPBqQ.js","assets/QrPrintSign-DmDUnuht.css","assets/QuickAddModal-CnBSzhVi.js","assets/SalesPayoutLedger-BM6tS4tZ.js","assets/ScanHistoryDrawer-CbmVcPbf.js","assets/ScanHistorySection-BfN-BswU.js","assets/SetSelectorModal-Cfs_FTMD.js","assets/ShopSettingsModal-DUr4KPqX.js","assets/ShowModeKiosk-BT4437HC.js","assets/ShowModeKiosk-DtqzaT0Y.css","assets/StandardMarketingConditionsModal-BsA84csc.js","assets/SyncBackupSection-CWE8x8ny.js","assets/TurnkeySiteModal-BBvEes-A.js","assets/UserLoginModal-BAh7O0gM.css","assets/UserLoginModal-BQ5AiTXq.js","assets/UserProfileSection-CcZeC8h7.css","assets/UserProfileSection-DDnoko6b.js","assets/UserRegisterModal-DIKFlWic.css","assets/UserRegisterModal-DZbejBAY.js","assets/VAvatar-C-SI0TYT.css","assets/VAvatar-DxwzoiE_.js","assets/VBtn-CFa_g3Ib.css","assets/VBtn-DSPQWyqn.js","assets/VCheckboxBtn-CLwLRJr9.js","assets/VChip-CsttFkG0.js","assets/VChip-Di9u98-t.css","assets/VDefaultsProvider-Dsb-6CrI.js","assets/VDivider-B-1g0EAa.js","assets/VDivider-BeM1gRhl.css","assets/VIcon-CH4lNufO.css","assets/VIcon-DQJdDGMj.js","assets/VImg-BWluqFyb.css","assets/VImg-RBkmMW_0.js","assets/VOverlay-CKBxglwy.css","assets/VOverlay-CtszHh-k.js","assets/VProgressCircular-Cg1AN1Pe.js","assets/VProgressCircular-D4B5vCxb.css","assets/VRow-BD0Cty8I.js","assets/VRow-Dd63ltWq.css","assets/VSelect-BSchYAzu.js","assets/VSelect-BtorSc42.css","assets/VSelectionControl-B0tHhXeu.js","assets/VSelectionControl-CgKG0efP.css","assets/VSheet-B7Vm5FyN.css","assets/VSheet-Cr5liByH.js","assets/VSlideGroup-DaWJ4eu0.js","assets/VSlideGroup-hNb4GLXw.css","assets/VTextField-DebeFakL.js","assets/_plugin-vue_export-helper-BDNMzG2s.js","assets/api-Dl1Va_fR.js","assets/arrow-down-up-7WmvwVTm.js","assets/arrow-up-down-B6PaoQGq.js","assets/arrow-up-right-CaEj8g9C.js","assets/autofocus-B_mCXygr.css","assets/autofocus-C2BmW6UK.js","assets/award-C7xB-cE5.js","assets/barcode-card-resolver-BND1XirA.js","assets/calculations-ClVhJIQ7.js","assets/camera-off-CQ7PEm6n.js","assets/catalog-5kPdaSCn.js","assets/catalog-sets-DPs5A2nV.js","assets/chart-no-axes-column-DFjRfMlB.js","assets/check-B5SEuWik.js","assets/chevron-right-Cops-QuH.js","assets/circle-check-Ay9giBhT.js","assets/circle-x-Bgfyfij1.js","assets/community-Pg_vWA4V.js","assets/consignors-BBKZKqjV.js","assets/createSimpleFunctional-BNMC7KN3.js","assets/debug-Ducb4MM9.js","assets/deepEqual-G9hMHUz7.js","assets/delimited-rows-D9HJGLfP.js","assets/display-DlS6cHDf.js","assets/droplets-CjdxbIDY.js","assets/easing-BmLXyLe7.js","assets/echarts-B9UZz6rY.js","assets/external-link-BwV4wkFx.js","assets/eye-BIva7pLd.js","assets/eye-off-Du3LH-tU.js","assets/flame-Dn5aTTKy.js","assets/focusTrap-KAfYOx5-.js","assets/forwardRefs-hDU92CBu.js","assets/forwardRefs-r2VCPtYV.css","assets/funnel-vnBfmiaC.js","assets/globe-AFxeozW0.js","assets/group-C9TxCgih.js","assets/http-client-C230BLpG.js","assets/index-BqizM2pG.js","assets/index-DgjpKtwW.css","assets/info-C_TQ9Sm7.js","assets/intersect-STHdgRx6.js","assets/inventory-BxhxkATt.js","assets/label-print-56K4X-2i.js","assets/label-print-Dm51irfR.css","assets/layers-BSsCXVio.js","assets/layout-BAX8fd9N.js","assets/layout-grid-fy9-4YHg.js","assets/lazy-CoO3IkwH.js","assets/leaf-B-Wq_c5R.js","assets/license-3koyrPtJ.js","assets/list-B2U-X-Mf.js","assets/loader-CLetwFKy.js","assets/loader-KetB1dC_.css","assets/loader-circle-BQADV7BJ.js","assets/lot-buyout-DbcuSikK.js","assets/mail-DUypx8Am.js","assets/map-pin-bBw0bbp1.js","assets/market-links-vypU74PJ.js","assets/minimize-2-CA-x3dvX.js","assets/minus-BHX78mQ3.js","assets/o-card-detail-page-B-NbwqgL.js","assets/o-card-detail-page-DvgPOH12.css","assets/o-pokedex-section-BPvj5B4n.js","assets/o-pokedex-section-BQLP_BhW.css","assets/offlineQueue-nOL0CvUZ.js","assets/package-plus-CtoA1Ufb.js","assets/palette-CuGHwfWa.js","assets/pencil-CyqmnuVl.js","assets/percent-DKqb82YQ.js","assets/phone-DamMSu0j.js","assets/pinia-BrS09uEM.js","assets/plus-CAleg3UV.js","assets/resizeObserver-NIfk9SWI.js","assets/ripple-CJI50hIQ.css","assets/ripple-VIQoZm8w.js","assets/rolldown-runtime-BLXQ4ufn.js","assets/rotate-ccw-BIJArsl5.js","assets/router-BMNTK7jw.js","assets/runtime-core.esm-bundler-BPa6C7Ip.js","assets/runtime-dom.esm-bundler-CkH_LeWn.js","assets/salesLedger-DgouteC0.js","assets/scopeId-Cto_jYhE.js","assets/share-2-eSm1khtS.js","assets/shield-check-C4Q9eByM.js","assets/shield-exclamation-point-YpfgVq18.js","assets/sliders-horizontal-C3Ln8_ZF.js","assets/sqlite-card-mapper-X6pNVTP2.js","assets/square-check-big-DaYq9FJK.js","assets/ssrBoot-C3cU-tL1.js","assets/star-OGwXSh1E.js","assets/storage-D6ppYnyl.js","assets/tag-DImTo9wj.js","assets/transition-4rB3TbwX.js","assets/transitions-CcNNbabp.js","assets/trending-down-44V-53bL.js","assets/trending-up-CPAICeh3.js","assets/triangle-exclamation-point-BwMRvnkB.js","assets/useAppEdition-CiN1I_z1.js","assets/usePredicateFilter-Y2U59noA.js","assets/useSharedController-DJI3WjeY.js","assets/useSubpageBottomNav-CEo6vcre.js","assets/useTimeoutFn-BssqPnct.js","assets/useToast-B6lukif9.js","assets/useTurnstile-yKvXJyM7.js","assets/useVaultModals-CYaKCG7G.js","assets/v-trade-desk-B1Pft5_p.js","assets/v-trade-desk-CR4u8vE4.css","assets/variant-ZWP_fs1m.js","assets/vue-router-BACuP-55.js","assets/wallet-C6r_ANN1.js","assets/wifi-off-CDiEuEeu.js"];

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
