/**
 * Card Vault License Entitlement & Server-Side Quota Tests (#6467 / #6650)
 *
 * Exercises Card_Vault_License under real PHP against lightweight WordPress and
 * Gatekeeper stand-ins covering Gatekeeper lookup, user meta cache fallback,
 * expiry handling, server-side scan/grade quotas, and REST status handler.
 * Zero em dashes in code, comments, or copy.
 */

import { describe, it } from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const PLUGIN_ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const LICENSE_CLASS_PATH = path.join(PLUGIN_ROOT, 'includes', 'class-card-vault-license.php');

function runPhp(body, { preamble = '' } = {}) {
  const script = `<?php
define('WPINC', 'wp-includes');
define('ABSPATH', '/tmp/');
$GLOBALS['user_meta'] = array();
$GLOBALS['users'] = array();
$GLOBALS['filters'] = array();
$GLOBALS['current_user_id'] = 0;

function add_filter($tag, $fn) { $GLOBALS['filters'][$tag][] = $fn; }
function apply_filters($tag, $value, ...$args) {
  foreach ($GLOBALS['filters'][$tag] ?? array() as $fn) {
    $value = call_user_func($fn, $value, ...$args);
  }
  return $value;
}
function get_current_user_id() { return (int) $GLOBALS['current_user_id']; }
function get_user_meta($uid, $key, $single = false) {
  $val = $GLOBALS['user_meta'][$uid][$key] ?? '';
  return $single ? $val : array($val);
}
function update_user_meta($uid, $key, $val) {
  $GLOBALS['user_meta'][$uid][$key] = $val;
  return true;
}
function delete_user_meta($uid, $key) {
  unset($GLOBALS['user_meta'][$uid][$key]);
  return true;
}
function get_userdata($uid) { return $GLOBALS['users'][$uid] ?? false; }
class WP_Error {
  public $code;
  public $message;
  public function __construct($code = '', $message = '') { $this->code = $code; $this->message = $message; }
}
function is_wp_error($thing) { return $thing instanceof WP_Error; }
class WP_REST_Response {
  public $data;
  public $status;
  public $headers = array();
  public function __construct($data = null, $status = 200) { $this->data = $data; $this->status = $status; }
  public function header($k, $v) { $this->headers[$k] = $v; }
}
class WP_REST_Request {
  private $params;
  public function __construct($params = array()) { $this->params = $params; }
  public function get_param($k) { return $this->params[$k] ?? null; }
}
${preamble}
require_once ${JSON.stringify(LICENSE_CLASS_PATH)};
${body}
`;
  const stdout = execFileSync('php', ['-d', 'display_errors=stderr'], {
    input: script,
    encoding: 'utf8',
    timeout: 15000,
  });
  return JSON.parse(stdout.trim());
}

const FIXED_NOW = 1798300800; // 2026-12-26T16:00:00Z

describe('Card_Vault_License: Gatekeeper lookup', () => {
  it('resolves an active annual license from gatekeeper_license_record and refreshes user meta cache', () => {
    const res = runPhp(
      `
      Card_Vault_License::$now = ${FIXED_NOW};
      $status = Card_Vault_License::get_status(42);
      $cache = get_user_meta(42, Card_Vault_License::USER_META_KEY, true);
      echo json_encode(array('status' => $status, 'cache' => $cache));
      `,
      {
        preamble: `
        function gatekeeper_license_record(string $product, string $account): ?array {
          if ($product === 'card-vault' && $account === '42') {
            return array(
              'status' => 'active',
              'plan' => 'team-annual',
              'license_key' => 'CV-TEAM-ABCD-1234',
              'expires_at' => '2027-12-26T16:00:00Z',
            );
          }
          return null;
        }
        `,
      }
    );

    assert.equal(res.status.tier, 'team');
    assert.equal(res.status.status, 'active');
    assert.equal(res.status.billing, 'annual');
    assert.equal(res.status.licenseKey, 'CV-TEAM-ABCD-1234');
    assert.equal(res.status.expiresAt, '2027-12-26T16:00:00Z');
    assert.equal(res.status.source, 'gatekeeper');
    assert.ok(res.status.capabilities.includes('kiosk.display'));
    assert.ok(res.status.capabilities.includes('backup.cloud'));
    assert.equal(res.status.quotas.scan.unlimited, true);
    assert.equal(res.status.quotas.scan.limit, null);
    assert.equal(res.status.quotas.grade.unlimited, true);
    assert.equal(res.cache.tier, 'team');
    assert.equal(res.cache.expiresAt, '2027-12-26T16:00:00Z');
  });

  it('resolves a lifetime license with null expiresAt', () => {
    const res = runPhp(
      `
      Card_Vault_License::$now = ${FIXED_NOW};
      echo json_encode(Card_Vault_License::get_status(7));
      `,
      {
        preamble: `
        function gatekeeper_license_record(string $product, string $account): ?array {
          return array(
            'status' => 'active',
            'plan' => 'single-lifetime',
            'license_key' => 'CV-LIFE-9999',
            'expires_at' => null,
          );
        }
        `,
      }
    );

    assert.equal(res.tier, 'single');
    assert.equal(res.status, 'active');
    assert.equal(res.billing, 'lifetime');
    assert.equal(res.expiresAt, null);
    assert.equal(res.quotas.scan.unlimited, true);
  });

  it('resolves via Gatekeeper_License_Store::find_by_email when direct account id misses', () => {
    const res = runPhp(
      `
      Card_Vault_License::$now = ${FIXED_NOW};
      $GLOBALS['users'][99] = (object) array('ID' => 99, 'user_email' => 'account99@vault.local');
      echo json_encode(Card_Vault_License::get_status(99));
      `,
      {
        preamble: `
        class Gatekeeper_License_Store {
          public static function get(string $product, string $account): ?array { return null; }
          public static function find_by_key(string $product, string $key): ?array { return null; }
          public static function find_by_email(string $product, string $email): array {
            if ($product === 'card-vault' && $email === 'account99@vault.local') {
              return array(array(
                'status' => 'active',
                'plan' => 'single-annual',
                'license_key' => 'CV-MAIL-1111',
                'expires_at' => '2027-06-01T00:00:00Z',
              ));
            }
            return array();
          }
        }
        `,
      }
    );

    assert.equal(res.tier, 'single');
    assert.equal(res.status, 'active');
    assert.equal(res.licenseKey, 'CV-MAIL-1111');
  });

  it('revokes access and updates user meta cache when Gatekeeper reports a refunded or cancelled license', () => {
    const res = runPhp(
      `
      Card_Vault_License::$now = ${FIXED_NOW};
      Card_Vault_License::cache_user_license(15, array(
        'tier' => 'team',
        'status' => 'active',
        'billing' => 'annual',
        'licenseKey' => 'CV-OLD-KEY',
        'expiresAt' => '2027-12-26T16:00:00Z',
      ));
      $status = Card_Vault_License::get_status(15);
      $cache = get_user_meta(15, Card_Vault_License::USER_META_KEY, true);
      echo json_encode(array('status' => $status, 'cache' => $cache));
      `,
      {
        preamble: `
        function gatekeeper_license_record(string $product, string $account): ?array {
          return array(
            'status' => 'refunded',
            'plan' => 'team-annual',
            'license_key' => 'CV-OLD-KEY',
            'expires_at' => '2027-12-26T16:00:00Z',
          );
        }
        `,
      }
    );

    assert.equal(res.status.tier, 'free');
    assert.equal(res.status.status, 'inactive');
    assert.equal(res.status.licenseKey, null);
    assert.equal(res.status.capabilities.includes('kiosk.display'), false);
    assert.equal(res.status.quotas.scan.unlimited, false);
    assert.equal(res.status.quotas.scan.limit, 57);
    assert.equal(res.cache.status, 'inactive');
    assert.equal(res.cache.tier, 'free');
  });
});

describe('Card_Vault_License: WP user meta cache fallback', () => {
  it('uses WP user meta cache when Gatekeeper is inactive', () => {
    const res = runPhp(`
      Card_Vault_License::$now = ${FIXED_NOW};
      Card_Vault_License::cache_user_license(21, array(
        'tier' => 'single',
        'status' => 'active',
        'billing' => 'annual',
        'licenseKey' => 'CV-CACHE-7777',
        'expiresAt' => '2027-03-01T00:00:00Z',
      ));
      echo json_encode(Card_Vault_License::get_status(21));
    `);

    assert.equal(res.tier, 'single');
    assert.equal(res.status, 'active');
    assert.equal(res.source, 'user_meta_cache');
    assert.equal(res.expiresAt, '2027-03-01T00:00:00Z');
    assert.ok(res.capabilities.includes('label.print'));
    assert.equal(res.quotas.scan.unlimited, true);
  });

  it('falls back to WP user meta cache when Gatekeeper throws or returns WP_Error (offline)', () => {
    const res = runPhp(
      `
      Card_Vault_License::$now = ${FIXED_NOW};
      Card_Vault_License::cache_user_license(22, array(
        'tier' => 'node',
        'status' => 'active',
        'billing' => 'annual',
        'licenseKey' => 'CV-NODE-2222',
        'expiresAt' => '2027-05-01T00:00:00Z',
      ));
      echo json_encode(Card_Vault_License::get_status(22));
      `,
      {
        preamble: `
        function gatekeeper_license_record(string $product, string $account): ?array {
          throw new RuntimeException('Gatekeeper database unreachable');
        }
        `,
      }
    );

    assert.equal(res.tier, 'node');
    assert.equal(res.status, 'active');
    assert.equal(res.source, 'user_meta_cache');
    assert.equal(res.expiresAt, '2027-05-01T00:00:00Z');
  });

  it('returns free baseline when Gatekeeper is inactive and no user meta cache exists', () => {
    const res = runPhp(`
      Card_Vault_License::$now = ${FIXED_NOW};
      echo json_encode(Card_Vault_License::get_status(23));
    `);

    assert.equal(res.tier, 'free');
    assert.equal(res.status, 'inactive');
    assert.equal(res.expiresAt, null);
    assert.equal(res.capabilities.includes('vault.manage'), true);
    assert.equal(res.capabilities.includes('kiosk.display'), false);
    assert.equal(res.quotas.scan.limit, 57);
    assert.equal(res.quotas.grade.limit, 5);
  });
});

describe('Card_Vault_License: expiry handling', () => {
  it('marks an expired Gatekeeper record as expired and downgrades tier to free', () => {
    const res = runPhp(
      `
      Card_Vault_License::$now = ${FIXED_NOW};
      echo json_encode(Card_Vault_License::get_status(31));
      `,
      {
        preamble: `
        function gatekeeper_license_record(string $product, string $account): ?array {
          return array(
            'status' => 'active',
            'plan' => 'single-annual',
            'license_key' => 'CV-EXP-0001',
            'expires_at' => '2026-12-20T00:00:00Z',
          );
        }
        `,
      }
    );

    assert.equal(res.tier, 'free');
    assert.equal(res.status, 'expired');
    assert.equal(res.expiresAt, '2026-12-20T00:00:00Z');
    assert.equal(res.licenseKey, null);
    assert.equal(res.quotas.scan.unlimited, false);
    assert.equal(res.quotas.grade.unlimited, false);
  });

  it('rejects expired or unparseable expiresAt in WP user meta cache', () => {
    const res = runPhp(`
      Card_Vault_License::$now = ${FIXED_NOW};
      Card_Vault_License::cache_user_license(32, array(
        'tier' => 'team',
        'status' => 'active',
        'licenseKey' => 'CV-EXP-META',
        'expiresAt' => '2026-12-01T00:00:00Z',
      ));
      update_user_meta(33, Card_Vault_License::USER_META_KEY, array(
        'tier' => 'team',
        'status' => 'active',
        'licenseKey' => 'CV-BAD-DATE',
        'expiresAt' => 'not-a-valid-date',
      ));
      echo json_encode(array(
        'past' => Card_Vault_License::get_status(32),
        'invalid' => Card_Vault_License::get_status(33),
      ));
    `);

    assert.equal(res.past.tier, 'free');
    assert.equal(res.past.status, 'expired');
    assert.equal(res.invalid.tier, 'free');
    assert.equal(res.invalid.status, 'expired');
  });
});

describe('Card_Vault_License: server-side scan and grade quota enforcement', () => {
  it('enforces free grade quota (5 per UTC month) and resets on period rollover', () => {
    const res = runPhp(`
      $dec = ${FIXED_NOW};
      $jan = strtotime('2027-01-02T12:00:00Z');
      $attempts = array();
      for ($i = 0; $i < 6; $i++) {
        $attempts[] = Card_Vault_License::check_and_consume_quota(50, 'grade', $dec);
      }
      $after_dec = Card_Vault_License::get_status(50, $dec);
      $first_jan = Card_Vault_License::check_and_consume_quota(50, 'grade', $jan);
      echo json_encode(array(
        'attempts' => $attempts,
        'after_dec' => $after_dec['quotas']['grade'],
        'first_jan' => $first_jan,
      ));
    `);

    for (let i = 0; i < 5; i += 1) {
      assert.equal(res.attempts[i].allowed, true);
      assert.equal(res.attempts[i].used, i + 1);
      assert.equal(res.attempts[i].remaining, 5 - (i + 1));
    }
    assert.equal(res.attempts[5].allowed, false);
    assert.equal(res.attempts[5].code, 'quota_exceeded');
    assert.equal(res.attempts[5].used, 5);
    assert.equal(res.attempts[5].remaining, 0);
    assert.equal(res.after_dec.used, 5);
    assert.equal(res.after_dec.remaining, 0);
    assert.equal(res.first_jan.allowed, true);
    assert.equal(res.first_jan.used, 1);
    assert.equal(res.first_jan.period, '2027-01');
  });

  it('uses Gatekeeper atomic counter bump and rolls back when limit is exceeded', () => {
    const res = runPhp(
      `
      add_filter('card_vault_free_quota_limit', function($limit, $kind) {
        return $kind === 'scan' ? 2 : $limit;
      });
      $r1 = Card_Vault_License::check_and_consume_quota(60, 'scan', ${FIXED_NOW});
      $r2 = Card_Vault_License::check_and_consume_quota(60, 'scan', ${FIXED_NOW});
      $r3 = Card_Vault_License::check_and_consume_quota(60, 'scan', ${FIXED_NOW});
      echo json_encode(array(
        'r1' => $r1,
        'r2' => $r2,
        'r3' => $r3,
        'counters' => $GLOBALS['gk_counters'],
        'deltas' => $GLOBALS['gk_deltas'],
      ));
      `,
      {
        preamble: `
        $GLOBALS['gk_counters'] = array();
        $GLOBALS['gk_deltas'] = array();
        function gatekeeper_counter_bump(string $name, int $ttl, int $delta = 1): int {
          $GLOBALS['gk_deltas'][] = $delta;
          $current = $GLOBALS['gk_counters'][$name] ?? 0;
          $next = max(0, $current + $delta);
          $GLOBALS['gk_counters'][$name] = $next;
          return $next;
        }
        `,
      }
    );

    assert.equal(res.r1.allowed, true);
    assert.equal(res.r2.allowed, true);
    assert.equal(res.r3.allowed, false);
    assert.equal(res.r3.code, 'quota_exceeded');
    assert.equal(res.r3.used, 2);
    assert.deepEqual(res.deltas, [1, 1, 1, -1]);
    assert.equal(res.counters['card_vault_scan_u60_2026-12'], 2);
  });

  it('grants unlimited scans and grades to an active licensed user', () => {
    const res = runPhp(
      `
      $scan = Card_Vault_License::check_and_consume_quota(70, 'scan', ${FIXED_NOW});
      $grade = Card_Vault_License::check_and_consume_quota(70, 'grade', ${FIXED_NOW});
      echo json_encode(array('scan' => $scan, 'grade' => $grade));
      `,
      {
        preamble: `
        function gatekeeper_license_record(string $product, string $account): ?array {
          return array(
            'status' => 'active',
            'plan' => 'single-annual',
            'license_key' => 'CV-PRO-70',
            'expires_at' => '2027-12-26T16:00:00Z',
          );
        }
        `,
      }
    );

    assert.equal(res.scan.allowed, true);
    assert.equal(res.scan.unlimited, true);
    assert.equal(res.scan.remaining, null);
    assert.equal(res.grade.allowed, true);
    assert.equal(res.grade.unlimited, true);
  });

  it('rejects invalid quota kinds and unauthenticated users', () => {
    const res = runPhp(`
      echo json_encode(array(
        'bad_kind' => Card_Vault_License::check_and_consume_quota(10, 'export', ${FIXED_NOW}),
        'anon' => Card_Vault_License::check_and_consume_quota(0, 'scan', ${FIXED_NOW}),
      ));
    `);

    assert.equal(res.bad_kind.allowed, false);
    assert.equal(res.bad_kind.code, 'invalid_kind');
    assert.equal(res.anon.allowed, false);
    assert.equal(res.anon.code, 'unauthenticated');
  });
});

describe('Card_Vault_License: REST handle_license_status', () => {
  it('returns status 200 with no-store header and ignores untrusted URL query params', () => {
    const res = runPhp(`
      Card_Vault_License::$now = ${FIXED_NOW};
      $GLOBALS['current_user_id'] = 88;
      $req = new WP_REST_Request(array('tier' => 'team', 'billing' => 'lifetime'));
      $resp = Card_Vault_License::handle_license_status($req);
      echo json_encode(array(
        'http' => $resp->status,
        'headers' => $resp->headers,
        'data' => $resp->data,
      ));
    `);

    assert.equal(res.http, 200);
    assert.equal(res.headers['Cache-Control'], 'no-store, private');
    assert.equal(res.data.tier, 'free');
    assert.equal(res.data.status, 'inactive');
    assert.equal(res.data.quotas.scan.limit, 57);
    assert.equal(res.data.quotas.grade.limit, 5);
  });
});
