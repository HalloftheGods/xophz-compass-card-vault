/**
 * My Card Vault - Progressive Web App Service Worker
 *
 * Stores the whole app at install so it opens with no network (show floor and
 * convention use), and keeps recently viewed images and fonts.
 *
 * Strict Hygiene: Zero em dashes (hyphens or colons only).
 */

// e75409ec1784 is replaced with the build hash by the stampServiceWorker plugin
// in vite.config.ts, so every deploy changes this file, reinstalls the worker and
// lets activate delete the previous cache. Unstamped (dev) it stays a literal.
const CACHE_PREFIX = 'card-vault-pwa-';
const CACHE_NAME = 'card-vault-pwa-v4-e75409ec1784';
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
const BUILD_ASSETS = ["assets/AIGradingModal-CEqUVO6X.js","assets/AppSettingsSection-CcIye2rU.css","assets/AppSettingsSection-Cm4x-eoj.js","assets/AppSplashPage-DT1jC6jf.js","assets/AppSplashPage-My3Le3sU.css","assets/BackupExportModal-BUNB7xG3.js","assets/BuyerPortalSection-BN8E5LN6.js","assets/CameraScannerView-1_UV6tR9.css","assets/CameraScannerView-Boi5kaJt.js","assets/CardDatabaseLinkPickerModal-BIfABXOH.js","assets/CardDetailHeader-CCnAH0u0.js","assets/CardDetailModal-BJOAVhR7.js","assets/CardDetailModal-CbxDk3Sw.css","assets/CardDetailNotes-dUYyY1Wb.js","assets/CardDetailPanel-u_mB90Oe.js","assets/CardShowBidBoard-CaoO9rTT.css","assets/CardShowBidBoard-kVrMoeYp.js","assets/CardShowPosModal-BKC_B-ks.js","assets/CardVaultLicenseModal-C9AtNG-w.js","assets/CardsDatabaseSection-BstDd6i3.css","assets/CardsDatabaseSection-DNpILYZf.js","assets/CatalogLayoutTemplate-47MPw8GD.js","assets/CatalogLayoutTemplate-_2Yu05FC.css","assets/ConditionPill-Bb8QUuuU.js","assets/ConsignmentHub-C0_bTjco.js","assets/ConsignmentHub-C1X0c6Et.css","assets/ConsignmentIntakeModal-CNNnW47J.js","assets/ConsignorProfileModal-CJy6MZPL.js","assets/DeskCardFocus-CszwNT4M.js","assets/DeskRoom-BPO2nKGh.js","assets/DeskRoom-BhO-3_MP.css","assets/FullCollectionOfferModal-DiXAsUco.js","assets/GradingAnalyzingState-BDuYHQh0.js","assets/ImportCsvModal-D5PPYvJ4.js","assets/IntakeAppraisalDesk-r-drituy.js","assets/InterestDeskSection-B7IMN6or.js","assets/InterestDeskSection-D6Et0QRi.css","assets/InventoryCatalogSection-BOsja8kx.css","assets/InventoryCatalogSection-CvDn3uIy.js","assets/KioskLight-CsJ9tepc.js","assets/KioskLight-DvMkqM5F.css","assets/KioskPinModal-BmDCsB2P.js","assets/LabelPrintModal-BsvRgcoU.js","assets/LabelStudioSection-CR_m5s15.js","assets/LicenseSuccessModal-TNls_Eve.js","assets/LotBuyoutModal-B2JrpsO0.css","assets/LotBuyoutModal-BYXJdIh5.js","assets/LotBuyoutSection-CixHS2AY.js","assets/MarketAnalyticsModal-BG4cNELV.js","assets/MarketAnalyticsSection-CdcB_1mS.js","assets/MarketRepricerTab-DWzGWe9l.js","assets/NavigationControlsSettings-BeYb2Gdi.js","assets/PaginationControls-CMkNsnAA.js","assets/PaginationControls-CN3bXkAH.css","assets/PortfolioPage-5VyNPbw5.css","assets/PortfolioPage-DsdF0zu9.js","assets/PortfolioQRCodeModal-D2IAWYo9.css","assets/PortfolioQRCodeModal-Di1aqsAm.js","assets/PortfolioQrPage-DvsgrzCl.js","assets/PriceAge-gLz_5oIp.js","assets/PriceRepairModal-C_REuZsK.css","assets/PriceRepairModal-DfN7u6Te.js","assets/PwaInstallModal-De3zOlBC.js","assets/QrPrintSign-BTj20q8z.js","assets/QrPrintSign-DmDUnuht.css","assets/QuickAddModal-B_BIagru.js","assets/SalesPayoutLedger-DI8n1j9x.js","assets/ScanHistoryDrawer-DrennQMo.js","assets/ScanHistorySection-zefCdwIR.js","assets/SetSelectorModal-wz3i8VGb.js","assets/ShopSettingsModal-B0l48iDv.js","assets/ShowModeKiosk-CoINrrqW.js","assets/ShowModeKiosk-DrGN_F2h.css","assets/StandardMarketingConditionsModal-C_HkRm2t.js","assets/SyncBackupSection-sdFcqwRo.js","assets/TurnkeySiteModal-Bq-HFpu8.js","assets/UserLoginModal-BAh7O0gM.css","assets/UserLoginModal-BveD_5rx.js","assets/UserProfileSection-9-mgdRG4.css","assets/UserProfileSection-DsFEtdth.js","assets/UserRegisterModal-CXBlFsPr.js","assets/UserRegisterModal-DIKFlWic.css","assets/VAvatar-C-SI0TYT.css","assets/VAvatar-SrO72OMz.js","assets/VBtn-CFa_g3Ib.css","assets/VBtn-D1m6vurz.js","assets/VCheckboxBtn-C881bvRk.js","assets/VChip-C3g0SHeG.js","assets/VChip-Di9u98-t.css","assets/VDefaultsProvider-DP0kUY2S.js","assets/VDivider-BeM1gRhl.css","assets/VDivider-BexomKU7.js","assets/VIcon-4DIhHWKt.js","assets/VIcon-CH4lNufO.css","assets/VImg-BWluqFyb.css","assets/VImg-DqNv1pUk.js","assets/VInput-CMVTuXFK.js","assets/VInput-r2VCPtYV.css","assets/VOverlay-CKBxglwy.css","assets/VOverlay-DZZh61y3.js","assets/VProgressCircular-CrH2YAMg.js","assets/VProgressCircular-D4B5vCxb.css","assets/VProgressLinear-HWzq8wuK.js","assets/VProgressLinear-KetB1dC_.css","assets/VSelect-OR0VD71m.js","assets/VSelect-Xb6NhU4l.css","assets/VSelectionControl-CgKG0efP.css","assets/VSelectionControl-D80XY5jq.js","assets/VSheet-B7Vm5FyN.css","assets/VSheet-BqFErmGu.js","assets/VSlideGroup-atuUhTCk.js","assets/VSlideGroup-hNb4GLXw.css","assets/VTextField-DrBr10uE.js","assets/_plugin-vue_export-helper-BDNMzG2s.js","assets/api-DTMEYbyV.js","assets/autofocus-00lzEmWe.js","assets/autofocus-B_mCXygr.css","assets/award-DNNS-aYi.js","assets/barcode-card-resolver-LlUOFRqz.js","assets/calculations-BBRbqXR-.js","assets/camera-off-CyyogrPT.js","assets/card-accent-Db15AzXH.js","assets/card-tile-helpers-BvQ4ZQHA.js","assets/catalog-DfeAxOgu.js","assets/catalog-sets-Cid2yUni.js","assets/chart-no-axes-column-xcrvaqCH.js","assets/check-CYBGTBGG.js","assets/chevron-right-CTet6Ath.js","assets/circle-check-BjwYa3Lm.js","assets/clock-Bx7rjCsM.js","assets/community-wz4qIHJs.js","assets/consignors-CiaB8BGx.js","assets/createSimpleFunctional-CDtp5JAB.js","assets/csv-cell-CGPdc2Zc.js","assets/debug-Ducb4MM9.js","assets/deepEqual-DDPji0qZ.js","assets/delimited-rows-D9HJGLfP.js","assets/display-BNrX1fQA.js","assets/droplets-CiMM5SMZ.js","assets/easing-DiBOfnKx.js","assets/echarts-B9UZz6rY.js","assets/elevation-C-hw9vUk.js","assets/entity-card-matcher-DgVD9XjT.js","assets/entity-data-Bm_YpbN2.js","assets/external-link-DH9_0Ai5.js","assets/eye-PUr4BSkO.js","assets/eye-off-DzI4Tkwo.js","assets/flame-BzrTH0lN.js","assets/focusTrap-BxssfkKo.js","assets/funnel-D4bGvdDB.js","assets/globe-DuI-RwFk.js","assets/group-CNqxAX6y.js","assets/http-client-C230BLpG.js","assets/image-uVb0dZje.js","assets/index-BiOk-WKf.css","assets/index-ZTV1NaNu.js","assets/intersect-2VSoTWPG.js","assets/intersectionObserver-B2OqZPOm.js","assets/inventory-C2sUD9R_.js","assets/kiosk-display-v_lpDMMr.js","assets/label-helpers-Cyy4xlh9.js","assets/label-print-BghvWKKC.css","assets/label-print-CYUqJGJw.js","assets/layout-DKdT2vBH.js","assets/layout-grid-59U9ncFO.js","assets/lazy-D3gIlAkN.js","assets/leaf-C_1KeJKf.js","assets/license-DkemFnZG.js","assets/list-dMHzLlgW.js","assets/loader-Dr6AG0xy.js","assets/loader-circle-uCx2aL_2.js","assets/location-KYkn5A3m.js","assets/lock-CPW0zHUS.js","assets/log-out-t7tzBLwQ.js","assets/lot-buyout-BodfpNWe.css","assets/lot-buyout-D2YXVrM9.js","assets/lot-table-Di-EJe_s.js","assets/m-pokedex-species-detail-C_6UN7MM.js","assets/m-pokedex-species-detail-CnvBWsiL.css","assets/mail-DTA4f0jj.js","assets/map-pin-BGVkGM3J.js","assets/market-links-Bo3aIdqp.js","assets/minimize-2-DIj2Txiy.js","assets/minus-D3ktjf1H.js","assets/o-card-detail-page-A6cIYTyS.js","assets/o-card-detail-page-BWonict6.css","assets/o-pokedex-section-DAlglhyb.js","assets/o-pokedex-section-DvvPoags.css","assets/offlineQueue-BGhndP3v.js","assets/package-plus-vKO0iVpO.js","assets/palette-CD-1tn45.js","assets/percent-BPvFXDHO.js","assets/phone-De6PiXVW.js","assets/pinia-0ZHHKWvT.js","assets/plus-CKdZ3DLn.js","assets/portfolio-qr.controller-HO3LVECY.js","assets/price-repair-CVwfMLOL.js","assets/price-resync-B_xEdjQ7.js","assets/resizeObserver-BWEIIzid.js","assets/ripple-CJI50hIQ.css","assets/ripple-ws9DaOn8.js","assets/rolldown-runtime-BLXQ4ufn.js","assets/rotate-ccw-DCv2P8V5.js","assets/router-Bn1Xg7th.js","assets/runtime-core.esm-bundler-BOGA45cM.js","assets/runtime-dom.esm-bundler-BvwBzOTj.js","assets/salesLedger-BWfDO7Xk.js","assets/scopeId-CFaebyJ6.js","assets/share-2-DNUhlk8D.js","assets/shield-check-DkwFENb6.js","assets/shield-exclamation-point-CmkyBdRB.js","assets/size-Cma8hRG4.js","assets/sliders-horizontal-DkFuTfn8.js","assets/square-check-big-oDmiUZzC.js","assets/ssrBoot-DR16p-BK.js","assets/star-CJ0EZjOE.js","assets/storage-Bn2E4T_c.js","assets/tag-DfAnKDSd.js","assets/transition-BTuZHmx8.js","assets/transitions-Dbwaro24.js","assets/trending-down-DtyEiadD.js","assets/trending-up-CZJ7r1gF.js","assets/triangle-exclamation-point-zFAPrpLS.js","assets/type-colors-7eeFNZtZ.js","assets/use-pokedex-ownership-CLeOwjrg.js","assets/use-species-selection-Bly8nJJd.js","assets/useAppEdition-kIGqbDUT.js","assets/usePortfolioSummary-r4v_brSE.js","assets/usePredicateFilter-Y2U59noA.js","assets/useSharedController-DJI3WjeY.js","assets/useSubpageBottomNav-BY6aDuxM.js","assets/useTimeoutFn-C7sslP3t.js","assets/useToast-9Yyf_zl2.js","assets/useTurnstile-DcGh23_n.js","assets/useVaultModals-BswnGbDG.js","assets/v-trade-desk-EnUFEgtm.css","assets/v-trade-desk-nOfyUS_e.js","assets/variant-CDO2d-QL.js","assets/vue-router-ClDKww6Y.js","assets/wallet-DF1J1bly.js","assets/wifi-off-DhNHthGE.js","assets/zoom-in-C_SW4Rcu.js"];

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
