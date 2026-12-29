/**
 * My Card Vault - Progressive Web App Service Worker
 *
 * Stores the whole app at install so it opens with no network (show floor and
 * convention use), and keeps recently viewed images and fonts.
 *
 * Strict Hygiene: Zero em dashes (hyphens or colons only).
 */

// 687bbaf975a1 is replaced with the build hash by the stampServiceWorker plugin
// in vite.config.ts, so every deploy changes this file, reinstalls the worker and
// lets activate delete the previous cache. Unstamped (dev) it stays a literal.
const CACHE_PREFIX = 'card-vault-pwa-';
const CACHE_NAME = 'card-vault-pwa-v4-687bbaf975a1';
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
const BUILD_ASSETS = ["assets/AIGradingModal-B6wIhObT.js","assets/AppSettingsSection-BCEJE5TX.js","assets/AppSettingsSection-CcIye2rU.css","assets/AppSplashPage-BGn8fVPV.js","assets/AppSplashPage-My3Le3sU.css","assets/BackupExportModal-C9mSZRTO.js","assets/BuyerPortalSection-a6_AZ0CP.js","assets/CameraScannerView-1_UV6tR9.css","assets/CameraScannerView-W7lXbDxb.js","assets/CardDatabaseLinkPickerModal-CDZuA7WL.js","assets/CardDetailHeader-DNvEqVkp.js","assets/CardDetailModal-B3vvAMFR.js","assets/CardDetailModal-CbxDk3Sw.css","assets/CardDetailNotes-DYOwSVYB.js","assets/CardDetailPanel-LQ9Xqc4n.js","assets/CardListItem-CUHpClJt.css","assets/CardListItem-DZqEgA7Q.js","assets/CardShowBidBoard-B025dXlh.js","assets/CardShowBidBoard-CaoO9rTT.css","assets/CardShowPosModal-NFLUOuq5.js","assets/CardVaultLicenseModal-BL3o5srz.js","assets/CardsDatabaseSection-B-VbZl57.js","assets/CardsDatabaseSection-BstDd6i3.css","assets/ConsignmentHub-C1X0c6Et.css","assets/ConsignmentHub-DOG0QVPJ.js","assets/ConsignmentIntakeModal-uXDSCM0U.js","assets/ConsignorProfileModal-DKnYLbc4.js","assets/DeskCardFocus-Jerq-_iI.js","assets/DeskRoom-BhO-3_MP.css","assets/DeskRoom-ULN-agTG.js","assets/FullCollectionOfferModal-Dx7vBdKZ.js","assets/GradingAnalyzingState-DMPlvqZ3.js","assets/ImportCsvModal-DAHBEEA1.js","assets/IntakeAppraisalDesk-B9srvedK.js","assets/InterestDeskSection-D6Et0QRi.css","assets/InterestDeskSection-wC6MuoiE.js","assets/InventoryCatalogSection-BOsja8kx.css","assets/InventoryCatalogSection-CdQ21OyJ.js","assets/KioskLight-DIoxH1Cb.js","assets/KioskLight-DvMkqM5F.css","assets/KioskPinModal-D3H1eATI.js","assets/LabelPrintModal-DmFCvc09.js","assets/LabelStudioSection-BCpvYqIw.js","assets/LicenseSuccessModal-RSPASqxS.js","assets/LotBuyoutModal-B2JrpsO0.css","assets/LotBuyoutModal-BFQcpFWq.js","assets/LotBuyoutSection-Co4k0VmL.js","assets/MarketAnalyticsModal-DgZV1Ms-.js","assets/MarketAnalyticsSection-NIHKqq-D.js","assets/MarketRepricerTab-BKfLqRqv.js","assets/NavigationControlsSettings-B6W2nAG8.js","assets/PaginationControls-CN3bXkAH.css","assets/PaginationControls-DVPuwbmV.js","assets/PortfolioPage-5VyNPbw5.css","assets/PortfolioPage-Um0KLYH-.js","assets/PortfolioQRCodeModal-D2IAWYo9.css","assets/PortfolioQRCodeModal-qeUaAW9o.js","assets/PortfolioQrPage-Dtsu1Edp.js","assets/PriceRepairModal-BKSAKIqd.js","assets/PriceRepairModal-C_REuZsK.css","assets/PwaInstallModal-BXT-IVKa.js","assets/QrPrintSign-BVMjWT9l.js","assets/QrPrintSign-DmDUnuht.css","assets/QuickAddModal-d08ozK8_.js","assets/SalesPayoutLedger-r608R3jR.js","assets/ScanHistoryDrawer-cS9eEh94.js","assets/ScanHistorySection-cx8JB4hx.js","assets/SetSelectorModal-BOqNKsM_.js","assets/ShopSettingsModal-kc8LAhrN.js","assets/ShowModeKiosk-_lJ8aZ4j.css","assets/ShowModeKiosk-dm6v-k0O.js","assets/ShowcaseSection-MxM_Cxys.css","assets/ShowcaseSection-aoaGFSP4.js","assets/StandardMarketingConditionsModal-3J6ppcou.js","assets/SyncBackupSection-BFI_A8YC.js","assets/TurnkeySiteModal-LscW-Fsz.js","assets/UserLoginModal-BAh7O0gM.css","assets/UserLoginModal-ckDeq9ls.js","assets/UserProfileSection-9-mgdRG4.css","assets/UserProfileSection-DD_XBMic.js","assets/UserRegisterModal-DIKFlWic.css","assets/UserRegisterModal-DVahQCqd.js","assets/VAvatar-C-SI0TYT.css","assets/VAvatar-Ce9JK-UD.js","assets/VBtn-CFa_g3Ib.css","assets/VBtn-CVJAuilF.js","assets/VDefaultsProvider-Da1uNYwc.js","assets/VIcon-CH4lNufO.css","assets/VIcon-D3ZxFgOU.js","assets/VImg-BWluqFyb.css","assets/VImg-Bru-6d15.js","assets/VInput-DOn3GKDS.js","assets/VInput-r2VCPtYV.css","assets/VOverlay-B5wa2r1s.js","assets/VOverlay-CKBxglwy.css","assets/VProgressCircular-BSQ022L2.js","assets/VProgressCircular-D4B5vCxb.css","assets/VProgressLinear-DPinSqZ5.js","assets/VProgressLinear-KetB1dC_.css","assets/VSelectionControl-B6n6CqI2.js","assets/VSelectionControl-CgKG0efP.css","assets/VSheet-3aXmaBY-.js","assets/VSheet-B7Vm5FyN.css","assets/VSlideGroup-YysbYL52.js","assets/VSlideGroup-hNb4GLXw.css","assets/_kiosk-dialogs-CS6XnEYY.css","assets/_kiosk-dialogs.scss_vue_type_style_index_0_src_true_lang-YI_avyVs.js","assets/api-D4oKGVE_.js","assets/autofocus-B_mCXygr.css","assets/autofocus-CaLYm6QB.js","assets/award-D6AdNJwr.js","assets/barcode-card-resolver-6Xt0xp6e.js","assets/calculations-BBRbqXR-.js","assets/calendar-DYRW7ZbA.js","assets/camera-off-fY8JaLd8.js","assets/card-accent-Db15AzXH.js","assets/card-tile-helpers-DkIgllzc.js","assets/card-tile-variant-DCGuAW2E.js","assets/card-tile-variant-DDsfH1tX.css","assets/catalog-QpTBOSU1.js","assets/catalog-sets-Cid2yUni.js","assets/chart-no-axes-column-3fQ6XPiU.js","assets/circle-check-big-uJW_749-.js","assets/circle-check-ifWf9a5M.js","assets/clock-AWTl35mQ.js","assets/community-DaOyG81c.js","assets/consignors-Cmz3T_bu.js","assets/createSimpleFunctional-Cb6g9a6T.js","assets/csv-cell-CGPdc2Zc.js","assets/debug-Ducb4MM9.js","assets/deepEqual-BHkcnuhn.js","assets/delimited-rows-D9HJGLfP.js","assets/display-BY1R0gzw.js","assets/droplets-_PfIhAn3.js","assets/easing-D1TPGy0t.js","assets/echarts-B9UZz6rY.js","assets/elevation-koemwsGK.js","assets/entity-card-matcher-DgVD9XjT.js","assets/entity-data-Bm_YpbN2.js","assets/eye-CopYeOnR.js","assets/eye-off-CJ7rVL9t.js","assets/flame-DJ1kDX3g.js","assets/focusTrap-D23DMlmt.js","assets/funnel-DeOlIWqi.js","assets/globe-Dx8ltYaP.js","assets/group-3T5-FN7r.js","assets/http-client-r8Jkh1pe.js","assets/image-CSMAlXwl.js","assets/index-DbXmPDdO.js","assets/index-Llbtmn2e.css","assets/intersect-yd_42JTL.js","assets/intersectionObserver-4iMO0cPP.js","assets/inventory-BoDIAywK.js","assets/inventory-paging-BLA9aVTT.js","assets/label-helpers-Cyy4xlh9.js","assets/label-print-B05-zEfY.js","assets/label-print-BghvWKKC.css","assets/layout-DIpvWNJH.js","assets/lazy-B76tgG9d.js","assets/leaf-BHqqbzfk.js","assets/license-DkemFnZG.js","assets/list-UNYZQbVV.js","assets/loader-CVXQv4rE.js","assets/loader-circle-Bubfklns.js","assets/location-DDv4Gwq0.js","assets/lock-owA4DA7u.js","assets/log-out-DEanNJsL.js","assets/lot-buyout-BodfpNWe.css","assets/lot-buyout-D0A3b_Hk.js","assets/lot-table-Di-EJe_s.js","assets/m-card-tile-B-3plOeY.js","assets/m-card-tile-D9I35CLN.css","assets/m-pokedex-species-detail-CnvBWsiL.css","assets/m-pokedex-species-detail-M33QTGhs.js","assets/mail-CCzLR9Px.js","assets/map-pin-DzXsxAtk.js","assets/market-links-Bo3aIdqp.js","assets/minimize-2-DlITV5O4.js","assets/minus-BqVqMi58.js","assets/o-card-detail-page-BWonict6.css","assets/o-card-detail-page-k7DDJeBJ.js","assets/o-pokedex-section-1g37yuCO.js","assets/o-pokedex-section-DvvPoags.css","assets/offlineQueue-jwCXQe4C.js","assets/package-plus-ZxM86Xbj.js","assets/palette-hg0xBX5l.js","assets/pencil-B3OIR5dA.js","assets/percent-MFmhCV26.js","assets/phone-DZpaVJkk.js","assets/pinia-_xJJFUnA.js","assets/plus-CknidBxs.js","assets/portfolio-qr.controller-DDaR-I06.js","assets/price-repair-D4f8smk9.js","assets/price-resync-Jr8Wkwl0.js","assets/resizeObserver-CVO9qWbl.js","assets/ripple-CJI50hIQ.css","assets/ripple-Cu8TK9GR.js","assets/rolldown-runtime-BLXQ4ufn.js","assets/rotate-ccw-CH-RmMN5.js","assets/router-C1SFB4ZR.js","assets/runtime-core.esm-bundler-CzJDwRQE.js","assets/runtime-dom.esm-bundler-BFQ8hURG.js","assets/salesLedger-BuvtsR6g.js","assets/scopeId-DMiHAvKu.js","assets/shield-exclamation-point-hTXy242E.js","assets/size-NZoDCKNn.js","assets/sliders-horizontal-DwIdmefz.js","assets/square-check-big-QUO2Kj1g.js","assets/ssrBoot-CcHFkQFJ.js","assets/star-MAzjcQdf.js","assets/storage-Bn2E4T_c.js","assets/tag-Bxmafsj5.js","assets/transition-DJ6EFvUi.js","assets/transitions-BNeRDF90.js","assets/triangle-exclamation-point-C-Vjs7B5.js","assets/type-colors-7eeFNZtZ.js","assets/use-glide-D1YVXgL0.js","assets/use-pokedex-ownership-BxJckTyb.js","assets/use-species-selection-Byyk2KAA.js","assets/useAppEdition-kJeztA9t.js","assets/usePortfolioSummary-CrnjJeEU.js","assets/usePredicateFilter-w2yMla_U.js","assets/useSharedController-DJI3WjeY.js","assets/useSubpageBottomNav-Bf1Kxnnu.js","assets/useTimeoutFn-tTVj5Ycm.js","assets/useToast-Dw9z44fV.js","assets/useTurnstile-BhU9NosF.js","assets/useVaultModals--VVQXtCs.js","assets/v-trade-desk-CPCZLQH9.js","assets/v-trade-desk-EnUFEgtm.css","assets/variant-XdKI283F.js","assets/vue-router-DjuB0GSL.js","assets/wallet-BmOd2MyU.js","assets/wifi-off-ipK811Vy.js","assets/zoom-in-BtEMQ6T-.js"];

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
