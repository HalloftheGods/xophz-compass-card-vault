/**
 * Card Vault REST Contract Tests (#6677, #6614, #6693, #6530, #6691, #6659, #6467, #6650, #6690).
 *
 * Exercises real PHP plugin classes via local-php-runner.mjs covering connectors key precedence,
 * /scan-card validation and quota, /sync/delta delisting and skippedInventory, /grade-card macro
 * images, /settings/trade, #6614 route permissions and public rate-limiting/validation, and
 * #6690 referral summary metadata checks.
 * Strictly zero em dashes and zero synthetic personal data.
 */

import { describe, it } from '../../xophz-compass/tests/harness/test-framework.mjs';
import { runLocalPhp } from './local-php-runner.mjs';
import assert from 'node:assert';

describe('Card_Vault_Connectors::get_key precedence (#6677)', () => {
  it('resolves env var > PHP constant > WP option and returns empty when unregistered', () => {
    const withEnv = runLocalPhp(`
      $GLOBALS['connectors']['google'] = array(
        'authentication' => array(
          'env_var_name' => 'CV_TEST_GOOGLE_KEY',
          'constant_name' => 'CV_TEST_GOOGLE_CONST',
          'setting_name' => 'cv_test_google_opt',
        ),
      );
      define('CV_TEST_GOOGLE_CONST', 'const-val');
      $GLOBALS['opts']['cv_test_google_opt'] = 'opt-val';
      echo json_encode(array(
        'unregistered' => Card_Vault_Connectors::get_key('missing'),
        'env_wins' => Card_Vault_Connectors::get_key('google'),
      ));
    `, { env: { CV_TEST_GOOGLE_KEY: '  env-val  ' } });

    assert.strictEqual(withEnv.unregistered, '');
    assert.strictEqual(withEnv.env_wins, 'env-val');

    const constAndOpt = runLocalPhp(`
      $GLOBALS['connectors']['google'] = array(
        'authentication' => array(
          'env_var_name' => 'CV_TEST_GOOGLE_KEY_EMPTY',
          'constant_name' => 'CV_TEST_GOOGLE_CONST',
          'setting_name' => 'cv_test_google_opt',
        ),
      );
      $GLOBALS['opts']['cv_test_google_opt'] = '  opt-val  ';
      $from_opt = Card_Vault_Connectors::get_key('google');
      define('CV_TEST_GOOGLE_CONST', '  const-val  ');
      $from_const = Card_Vault_Connectors::get_key('google');
      echo json_encode(array('from_opt' => $from_opt, 'from_const' => $from_const));
    `, { env: { CV_TEST_GOOGLE_KEY_EMPTY: '   ' } });

    assert.strictEqual(constAndOpt.from_opt, 'opt-val');
    assert.strictEqual(constAndOpt.from_const, 'const-val');
  });
});

describe('POST /scan-card validation and quota (#6677, #6467)', () => {
  it('rejects missing image, unsupported MIME type, oversized payload, and exhausted quota', () => {
    const res = runLocalPhp(`
      $GLOBALS['current_user_id'] = 101;
      $GLOBALS['connectors']['google'] = array('authentication' => array('setting_name' => 'g_key'));
      $GLOBALS['opts']['g_key'] = 'live-gemini-key';
      $GLOBALS['http_response'] = array(
        'response' => array('code' => 200),
        'body' => json_encode(array('candidates' => array(array('content' => array('parts' => array(array('text' => json_encode(array('cardName' => 'Pikachu', 'cardNumber' => '25/102', 'setName' => 'Base')))))))))
      );
      add_filter('card_vault_free_quota_limit', function($limit, $kind) { return $kind === 'scan' ? 1 : $limit; });

      $api = new Card_Vault_API();
      $missing = $api->handle_scan_card(new WP_REST_Request(array()));
      $bad_type = $api->handle_scan_card(new WP_REST_Request(array('imageBase64' => array('bad'))));
      $bad_mime = $api->handle_scan_card(new WP_REST_Request(array('imageBase64' => 'abc', 'mimeType' => 'text/html')));

      add_filter('card_vault_ai_max_image_bytes', function() { return 5; });
      $too_big = $api->handle_scan_card(new WP_REST_Request(array('imageBase64' => '1234567890')));
      $GLOBALS['filters']['card_vault_ai_max_image_bytes'] = array();

      $ok = $api->handle_scan_card(new WP_REST_Request(array('imageBase64' => 'data:image/png;base64,QUJD', 'mimeType' => 'image/png')));
      $quota = $api->handle_scan_card(new WP_REST_Request(array('imageBase64' => 'QUJD', 'mimeType' => 'image/jpeg')));

      echo json_encode(array(
        'missing' => $missing->get_status(),
        'bad_type' => $bad_type->get_status(),
        'bad_mime' => array($bad_mime->get_status(), $bad_mime->get_data()['code'] ?? ''),
        'too_big' => array($too_big->get_status(), $too_big->get_data()['code'] ?? ''),
        'ok' => array($ok->get_status(), $ok->get_data()['cardName'] ?? ''),
        'quota' => array($quota->get_status(), $quota->get_data()['code'] ?? ''),
        'gemini_calls' => count($GLOBALS['http_posts']),
      ));
    `);

    assert.strictEqual(res.missing, 400);
    assert.strictEqual(res.bad_type, 400);
    assert.deepStrictEqual(res.bad_mime, [400, 'invalid_mime_type']);
    assert.deepStrictEqual(res.too_big, [413, 'payload_too_large']);
    assert.deepStrictEqual(res.ok, [200, 'Pikachu']);
    assert.deepStrictEqual(res.quota, [429, 'quota_exceeded']);
    assert.strictEqual(res.gemini_calls, 1);
  });
});

describe('POST /sync/delta skippedInventory and inventoryDeletes (#6693, #6530, #6677)', () => {
  it('counts auto-sync disabled updates in skippedInventory and delists matching WC products on inventoryDeletes', () => {
    const res = runLocalPhp(`
      $GLOBALS['opts']['xophz_compass_card_vault_auto_sync_wc'] = '0';
      $p1 = new Stub_WC_Product(401, 3);
      $p2 = new Stub_WC_Product(402, 1);
      $GLOBALS['wc_products'][401] = $p1;
      $GLOBALS['wc_products'][402] = $p2;
      $GLOBALS['wc_vault_index']['vault-del-1'] = 401;
      $GLOBALS['wc_vault_index']['vault-del-2'] = 402;

      $api = new Card_Vault_API();
      $resp = $api->handle_sync_delta(new WP_REST_Request(array(
        'inventoryUpdates' => array(
          array('id' => 'vault-upd-1', 'cardId' => 'sv1-1'),
          array('id' => 'vault-upd-2', 'cardId' => 'sv1-2'),
        ),
        'inventoryDeletes' => array('vault-del-1', 'vault-del-1', 'vault-del-2', 'vault-unknown'),
      )));

      echo json_encode(array(
        'status' => $resp->get_status(),
        'data' => $resp->get_data(),
        'p1' => array('stock' => $p1->stock, 'stock_status' => $p1->stock_status, 'status' => $p1->status, 'visibility' => $p1->visibility, 'saved' => $p1->saved),
        'p2' => array('stock' => $p2->stock, 'status' => $p2->status, 'saved' => $p2->saved),
      ));
    `);

    assert.strictEqual(res.status, 200);
    assert.strictEqual(res.data.success, true);
    assert.strictEqual(res.data.syncedInventory, 0);
    assert.strictEqual(res.data.skippedInventory, 2);
    assert.strictEqual(res.data.deletedInventory, 2);
    assert.deepStrictEqual(res.data.delistedProducts, [401, 402]);
    assert.deepStrictEqual(res.p1, { stock: 0, stock_status: 'outofstock', status: 'draft', visibility: 'hidden', saved: true });
    assert.deepStrictEqual(res.p2, { stock: 0, status: 'draft', saved: true });
  });
});

describe('POST /grade-card macro images and quota (#6659, #6467, #6677)', () => {
  it('validates cornerImages/surfaceImages bounds and forwards valid macro images to Gemini', () => {
    const res = runLocalPhp(`
      $GLOBALS['current_user_id'] = 202;
      $GLOBALS['connectors']['google'] = array('authentication' => array('setting_name' => 'g_key'));
      $GLOBALS['opts']['g_key'] = 'live-gemini-key';
      $GLOBALS['http_response'] = array(
        'response' => array('code' => 200),
        'body' => json_encode(array('candidates' => array(array('content' => array('parts' => array(array('text' => json_encode(array('predictedGrade' => 9, 'gradeLabel' => 'Mint 9')))))))))
      );
      add_filter('card_vault_free_quota_limit', function($limit, $kind) { return $kind === 'grade' ? 1 : $limit; });

      $api = new Card_Vault_API();
      $bad_shape = $api->handle_grade_card(new WP_REST_Request(array(
        'frontImage' => 'front-b64',
        'cornerImages' => 'not-an-array',
      )));
      $too_many = $api->handle_grade_card(new WP_REST_Request(array(
        'frontImage' => 'front-b64',
        'cornerImages' => array('c1', 'c2', 'c3', 'c4', 'c5'),
      )));
      $too_large = $api->handle_grade_card(new WP_REST_Request(array(
        'frontImage' => 'front-b64',
        'surfaceImages' => array(str_repeat('A', 2000001)),
      )));
      $ok = $api->handle_grade_card(new WP_REST_Request(array(
        'frontImage' => 'data:image/jpeg;base64,RlJPTlQ=',
        'backImage' => 'data:image/png;base64,QkFDSw==',
        'cornerImages' => array('data:image/webp;base64,Q09STkVSMQ==', 'Q09STkVSMg=='),
        'surfaceImages' => array('U1VSRkFDRTE='),
        'cardName' => 'Charizard',
      )));
      $quota = $api->handle_grade_card(new WP_REST_Request(array('frontImage' => 'RlJPTlQ=')));

      $sent_body = json_decode($GLOBALS['http_posts'][0]['args']['body'], true);
      $parts = $sent_body['contents'][0]['parts'] ?? array();
      $inline_parts = array_values(array_filter($parts, function($p) { return isset($p['inlineData']); }));

      echo json_encode(array(
        'bad_shape' => $bad_shape->get_status(),
        'too_many' => array($too_many->get_status(), $too_many->get_data()['code'] ?? ''),
        'too_large' => array($too_large->get_status(), $too_large->get_data()['code'] ?? ''),
        'ok' => array($ok->get_status(), $ok->get_data()['predictedGrade'] ?? null),
        'quota' => array($quota->get_status(), $quota->get_data()['code'] ?? ''),
        'inline_count' => count($inline_parts),
        'inline_mimes' => array_map(function($p) { return $p['inlineData']['mimeType']; }, $inline_parts),
        'inline_data' => array_map(function($p) { return $p['inlineData']['data']; }, $inline_parts),
      ));
    `);

    assert.strictEqual(res.bad_shape, 400);
    assert.deepStrictEqual(res.too_many, [400, 'too_many_macro_images']);
    assert.deepStrictEqual(res.too_large, [413, 'macro_image_too_large']);
    assert.deepStrictEqual(res.ok, [200, 9]);
    assert.deepStrictEqual(res.quota, [429, 'quota_exceeded']);
    assert.strictEqual(res.inline_count, 5);
    assert.deepStrictEqual(res.inline_mimes, ['image/jpeg', 'image/png', 'image/webp', 'image/jpeg', 'image/jpeg']);
    assert.deepStrictEqual(res.inline_data, ['RlJPTlQ=', 'QkFDSw==', 'Q09STkVSMQ==', 'Q09STkVSMg==', 'U1VSRkFDRTE=']);
  });
});

describe('GET and POST /settings/trade (#6691, #6677)', () => {
  it('reads defaults, persists clamped values, rejects invalid types, and matches Compass admin UI contract', () => {
    const res = runLocalPhp(`
      $api = new Card_Vault_API();
      $initial = $api->handle_get_trade_settings(new WP_REST_Request())->get_data();

      $bad_num = $api->handle_update_trade_settings(new WP_REST_Request(array('cashBuyoutRate' => 'abc')));
      $bad_bool = $api->handle_update_trade_settings(new WP_REST_Request(array('autoDelistSync' => 'maybe')));

      $saved = $api->handle_update_trade_settings(new WP_REST_Request(array(
        'cashBuyoutRate' => 62,
        'tradeBuyoutRate' => 115,
        'autoDelistSync' => false,
        'defaultSplitRate' => 77.5,
      )))->get_data();

      $after = $api->handle_get_trade_settings(new WP_REST_Request())->get_data();

      echo json_encode(array(
        'initial' => $initial,
        'bad_num' => $bad_num->get_status(),
        'bad_bool' => $bad_bool->get_status(),
        'saved' => $saved,
        'after' => $after,
        'opts' => $GLOBALS['opts'],
      ));
    `);

    assert.strictEqual(res.initial.cashBuyoutRate, 70);
    assert.strictEqual(res.initial.tradeBuyoutRate, 80);
    assert.strictEqual(res.initial.autoDelistSync, true);
    assert.strictEqual(res.initial.defaultSplitRate, 85);
    assert.strictEqual(res.bad_num, 400);
    assert.strictEqual(res.bad_bool, 400);
    assert.strictEqual(res.saved.cashBuyoutRate, 62);
    assert.strictEqual(res.saved.tradeBuyoutRate, 100);
    assert.strictEqual(res.saved.autoDelistSync, false);
    assert.strictEqual(res.saved.defaultSplitRate, 77.5);
    assert.strictEqual(res.after.data.cashBuyoutRate, 62);
    assert.strictEqual(res.after.data.autoDelistSync, false);
    assert.strictEqual(res.opts.xophz_compass_card_vault_auto_sync_wc, '0');
  });

  it('Compass CardVaultAdmin component loads and saves live /settings/trade', async () => {
    const realWindow = globalThis.window;
    const realFetch = globalThis.fetch;
    globalThis.window = {
      Compass: {
        Vue: {
          defineComponent: (def) => def,
          ref: (value) => ({ value }),
          computed: (fn) => ({ get value() { return fn(); } }),
          watch: () => {},
          onMounted: () => {},
        },
      },
    };

    const calls = [];
    const buildJsonResponse = (body) => ({ ok: true, status: 200, json: async () => body });
    const mockFetch = async (url, init) => {
      calls.push({ url, method: init.method, body: init.body ? JSON.parse(init.body) : null });
      const isTradeSettingsUrl = url.endsWith('/settings/trade');
      const isGet = init.method === 'GET';
      const isPost = init.method === 'POST';
      const isGetTrade = isTradeSettingsUrl && isGet;
      if (isGetTrade) {
        const data = { cashBuyoutRate: 64, tradeBuyoutRate: 82, autoDelistSync: false, defaultSplitRate: 85 };
        return buildJsonResponse({ success: true, ...data, data });
      }
      const isPostTrade = isTradeSettingsUrl && isPost;
      if (isPostTrade) {
        const sent = JSON.parse(init.body);
        return buildJsonResponse({ success: true, ...sent, data: sent });
      }
      return buildJsonResponse({ success: true, data: [] });
    };
    globalThis.fetch = mockFetch;

    try {
      const { CardVaultAdmin } = await import('../admin/js/card-vault-admin/card-vault-admin.component.js');
      const vm = CardVaultAdmin.setup({ context: { restUrl: '/wp-json/', nonce: 'n-1', subPath: 'settings' } });
      await vm.loadTradeSettings();
      assert.strictEqual(vm.tradeSettings.value.cashBuyoutRate, 64);
      assert.strictEqual(vm.tradeSettings.value.tradeBuyoutRate, 82);
      assert.strictEqual(vm.tradeSettings.value.autoDelistSync, false);

      vm.tradeSettings.value.cashBuyoutRate = 68;
      vm.tradeSettings.value.autoDelistSync = true;
      await vm.saveTradeSettings();
      const postCall = calls.find((c) => c.method === 'POST' && c.url.endsWith('/settings/trade'));
      assert.ok(postCall, 'expected POST /settings/trade call');
      assert.strictEqual(postCall.body.cashBuyoutRate, 68);
      assert.strictEqual(postCall.body.autoDelistSync, true);
    } finally {
      globalThis.fetch = realFetch;
      globalThis.window = realWindow;
    }
  });
});

describe('Route permissions (#6614), public rate limiting, and referral metadata check (#6690)', () => {
  it('registers expected permission_callback levels for tightened and new routes', () => {
    const res = runLocalPhp(`
      $api = new Card_Vault_API();
      $api->register_routes();
      $map = array();
      foreach ($GLOBALS['registered_routes'] as $entry) {
        $args = $entry['args'];
        $handlers = isset($args['methods']) ? array($args) : $args;
        foreach ($handlers as $h) {
          $perm = is_array($h['permission_callback']) ? $h['permission_callback'][1] : $h['permission_callback'];
          $map[$h['methods'] . ' ' . $entry['route']] = $perm;
        }
      }
      echo json_encode($map);
    `);

    assert.strictEqual(res['POST /auth/logout'], 'check_authenticated_permission');
    assert.strictEqual(res['GET /referrals/summary'], 'check_authenticated_permission');
    assert.strictEqual(res['POST /pos/verify-payment'], 'check_authenticated_permission');
    assert.strictEqual(res['GET /license/status'], 'check_authenticated_permission');
    assert.strictEqual(res['GET /settings/trade'], 'check_authenticated_permission');
    assert.strictEqual(res['POST /settings/trade'], 'check_dealer_permission');
    assert.strictEqual(res['POST /license/checkout'], '__return_true');
    assert.strictEqual(res['POST /showcase/(?P<slug>[^/]+)/bid'], '__return_true');
  });

  it('enforces validation and rate limiting on public POST /license/checkout', () => {
    const res = runLocalPhp(`
      add_filter('card_vault_license_checkout_rate_limit', function() { return 2; });
      $api = new Card_Vault_API();

      $bad_tier = $api->handle_license_checkout(new WP_REST_Request(array('tier' => 'ultra', 'billing' => 'annual')));
      $bad_url = $api->handle_license_checkout(new WP_REST_Request(array('tier' => 'single', 'billing' => 'annual', 'return_url' => 'javascript:alert(1)')));
      $throttled = $api->handle_license_checkout(new WP_REST_Request(array('tier' => 'single', 'billing' => 'annual')));

      echo json_encode(array(
        'bad_tier' => array($bad_tier->get_status(), $bad_tier->get_data()['code'] ?? ''),
        'bad_url' => $bad_url->get_status(),
        'throttled' => array($throttled->get_status(), $throttled->get_data()['code'] ?? '', $throttled->headers['Retry-After'] ?? ''),
      ));
    `);

    assert.deepStrictEqual(res.bad_tier, [400, 'invalid_tier']);
    assert.strictEqual(res.bad_url, 400);
    assert.deepStrictEqual(res.throttled, [429, 'rate_limited', '3600']);
  });

  it('excludes self-referral ledger entries by user_id or customer_email in GET /referrals/summary (#6690)', () => {
    const res = runLocalPhp(`
      $GLOBALS['current_user_id'] = 55;
      $GLOBALS['users'][55] = (object) array(
        'ID' => 55,
        'user_login' => 'partner55',
        'user_email' => 'partner55@vault.local',
        'roles' => array('subscriber'),
      );
      $GLOBALS['opts']['_xophz_bazaar_adhoc_ledger'] = array(
        array(
          'status' => 'paid',
          'amount' => 100.0,
          'user_id' => 55,
          'metadata' => array('referrer_id' => 55, 'referral_code' => 'partner55', 'commission_rate' => 20),
        ),
        array(
          'status' => 'paid',
          'amount' => 100.0,
          'customer_email' => 'PARTNER55@VAULT.LOCAL',
          'metadata' => array('referrer_id' => 55, 'referral_code' => 'partner55', 'commission_rate' => 20),
        ),
        array(
          'status' => 'paid',
          'amount' => 100.0,
          'user_id' => 88,
          'customer_email' => 'buyer88@vault.local',
          'metadata' => array('referrer_id' => 55, 'referral_code' => 'partner55', 'commission_rate' => 20),
        ),
      );
      $api = new Card_Vault_API();
      $resp = $api->handle_referral_summary(new WP_REST_Request());
      echo json_encode($resp->get_data()['data']);
    `);

    assert.strictEqual(res.conversionsCount, 1);
    assert.strictEqual(res.netCommissionEarned, 20);
  });
});
