/**
 * Daily price refresh specs (#8186): the daily crawl revisits known sets, runs several sets per
 * cron tick, and price history stores only prices that moved.
 * Runs the real classes under /usr/bin/php against WordPress function stand-ins.
 * Strictly zero em dashes in code, copy, comments, and reports.
 */

import { describe, it } from '../../xophz-compass/tests/harness/test-framework.mjs';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import path from 'node:path';
import assert from 'node:assert';

const PLUGIN_ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');

function php(body) {
  const code = `<?php
define('ABSPATH', '/tmp/'); define('ARRAY_A', 'ARRAY_A'); define('HOUR_IN_SECONDS', 3600); define('DAY_IN_SECONDS', 86400);
$GLOBALS['opt'] = array(); $GLOBALS['cron'] = array();
function get_option($k, $d = false) { return $GLOBALS['opt'][$k] ?? $d; }
function update_option($k, $v) { $GLOBALS['opt'][$k] = $v; return true; }
function add_option($k, $v) { if (isset($GLOBALS['opt'][$k])) { return false; } $GLOBALS['opt'][$k] = $v; return true; }
function delete_option($k) { unset($GLOBALS['opt'][$k]); return true; }
function get_transient($k) { return false; }
function set_transient() { return true; }
function add_action() {}
function sanitize_text_field($s) { return $s; }
function wp_date($f, $t) { return gmdate($f, $t); }
function is_wp_error() { return false; }
function wp_remote_get() { return array(); }
function wp_remote_retrieve_response_code() { return 200; }
function wp_remote_retrieve_body() { return json_encode(array('results' => array(
  array('categoryId' => 1, 'name' => 'Magic'), array('categoryId' => 3, 'name' => 'Pokemon')))); }
function wp_next_scheduled($h) { return $GLOBALS['cron'][$h] ?? false; }
function wp_clear_scheduled_hook($h) { unset($GLOBALS['cron'][$h]); }
function wp_schedule_single_event($t, $h) { $GLOBALS['cron'][$h] = $t; }
function wp_schedule_event($t, $r, $h) { $GLOBALS['cron'][$h] = $t; }
class Card_Vault_Catalog_DB {
  public static $synced = array();
  public static function get_selected_categories() { return array(1, 3); }
  public static $scope = 'all';
  public static function get_sets_scope() { return self::$scope; }
  public static function get_sets_table_name() { return 'sets'; }
  public static function get_synced_groups() { return self::$synced; }
}
class Card_Vault_Catalog_Importer {
  public static $done = array(); public static $fail = array();
  public static function get_available_groups($cid) {
    return 3 === $cid ? array(array('groupId' => 30, 'name' => 'P1'), array('groupId' => 31, 'name' => 'P2'))
                      : array(array('groupId' => 10, 'name' => 'M1'));
  }
  public static function import_group_csv($cid, $gid) {
    self::$done[] = $gid;
    return in_array($gid, self::$fail, true) ? array('success' => false, 'error' => 'HTTP 500') : array('success' => true, 'imported_count' => 5);
  }
}
class Fake_Wpdb {
  public $prefix = 'wp_'; public $log = array(); public $rows = array();
  public function prepare($q, ...$a) {
    if (isset($a[0]) && is_array($a[0])) { $a = $a[0]; }
    $i = 0;
    return preg_replace_callback('/%[dsf]/', function ($m) use (&$i, $a) { return "'" . $a[$i++] . "'"; }, $q);
  }
  public function get_var() { return null; }
  public function get_results($q) { $this->log[] = $q; return array_shift($this->rows) ?? array(); }
  public function query($q) { $this->log[] = $q; return 1; }
}
global $wpdb; $wpdb = new Fake_Wpdb();
require_once '${PLUGIN_ROOT}/includes/class-card-vault-catalog-crawler.php';
require_once '${PLUGIN_ROOT}/includes/class-card-vault-price-history.php';
${body}`;
  return JSON.parse(execFileSync('/usr/bin/php', ['-d', 'display_errors=stderr'], { input: code, encoding: 'utf8' }));
}

const SYNCED = (age) => `Card_Vault_Catalog_DB::$synced = array(
  array('category_id' => 1, 'group_id' => 10, 'last_synced' => ${age}),
  array('category_id' => 3, 'group_id' => 30, 'last_synced' => ${age}),
  array('category_id' => 3, 'group_id' => 31, 'last_synced' => ${age}));`;

describe('Daily price refresh (#8186)', () => {
  it('queues sets that were already imported before the last daily slot, Pokemon first', () => {
    const res = php(`${SYNCED('time() - 5 * DAY_IN_SECONDS')}
      Card_Vault_Catalog_Crawler::handle_daily_crawler_cron();
      $s = get_option('card_vault_catalog_crawler_state');
      echo json_encode(array('ids' => array_column($s['queue'], 'group_id'), 'status' => $s['status'], 'done' => $s['completed_groups']));`);
    assert.deepStrictEqual(res, { ids: [30, 31, 10], status: 'running', done: 0 });
  });

  it('refreshes a stored set that is outside the newest-sets limit (#8235)', () => {
    const res = php(`Card_Vault_Catalog_DB::$scope = '1';
      Card_Vault_Catalog_DB::$synced = array(array('category_id' => 3, 'group_id' => 31, 'last_synced' => time() - 90 * DAY_IN_SECONDS));
      Card_Vault_Catalog_Crawler::handle_daily_crawler_cron();
      echo json_encode(array_column(get_option('card_vault_catalog_crawler_state')['queue'], 'group_id'));`);
    assert.deepStrictEqual(res, [30, 31, 10]);
  });

  it('a manual run keeps to the newest-sets limit', () => {
    const res = php(`Card_Vault_Catalog_DB::$scope = '1';
      Card_Vault_Catalog_DB::$synced = array(array('category_id' => 3, 'group_id' => 31, 'last_synced' => time() - 90 * DAY_IN_SECONDS));
      Card_Vault_Catalog_Crawler::start_crawler(array('force' => true));
      echo json_encode(array_column(get_option('card_vault_catalog_crawler_state')['queue'], 'group_id'));`);
    assert.deepStrictEqual(res, [30, 10]);
  });

  it('does not requeue sets refreshed since the last daily slot', () => {
    const res = php(`${SYNCED('time()')}
      Card_Vault_Catalog_Crawler::handle_daily_crawler_cron();
      echo json_encode(get_option('card_vault_catalog_crawler_state')['status']);`);
    assert.strictEqual(res, 'completed');
  });

  it('a manual start without force still skips known sets', () => {
    const res = php(`${SYNCED('time() - 5 * DAY_IN_SECONDS')}
      echo json_encode(Card_Vault_Catalog_Crawler::start_crawler(array())['remaining_groups']);`);
    assert.strictEqual(res, 0);
  });

  it('one cron tick refreshes several sets', () => {
    const res = php(`${SYNCED('time() - 5 * DAY_IN_SECONDS')}
      Card_Vault_Catalog_Crawler::handle_daily_crawler_cron();
      Card_Vault_Catalog_Crawler::run_cron_batch();
      echo json_encode(array(Card_Vault_Catalog_Importer::$done, get_option('card_vault_catalog_crawler_state')['status']));`);
    assert.deepStrictEqual(res, [[30, 31, 10], 'completed']);
  });

  it('a failed set ends the tick and the next tick is scheduled', () => {
    const res = php(`${SYNCED('time() - 5 * DAY_IN_SECONDS')}
      Card_Vault_Catalog_Importer::$fail = array(30);
      Card_Vault_Catalog_Crawler::handle_daily_crawler_cron();
      Card_Vault_Catalog_Crawler::run_cron_batch();
      echo json_encode(array(Card_Vault_Catalog_Importer::$done, isset($GLOBALS['cron']['card_vault_catalog_crawler_step'])));`);
    assert.deepStrictEqual(res, [[30], true]);
  });

  it('a run whose next tick was lost is picked up again by the daily job', () => {
    const res = php(`${SYNCED('time() - 5 * DAY_IN_SECONDS')}
      Card_Vault_Catalog_Crawler::handle_daily_crawler_cron();
      $GLOBALS['cron'] = array();
      Card_Vault_Catalog_Crawler::handle_daily_crawler_cron();
      echo json_encode(isset($GLOBALS['cron']['card_vault_catalog_crawler_step']));`);
    assert.strictEqual(res, true);
  });

  it('moves an existing 20:00 UTC schedule to 21:00, after the source publishes', () => {
    const res = php(`$GLOBALS['cron']['card_vault_catalog_daily_crawler_cron'] = strtotime('tomorrow 20:00:00 UTC');
      Card_Vault_Catalog_Crawler::init();
      echo json_encode(gmdate('H:i', $GLOBALS['cron']['card_vault_catalog_daily_crawler_cron']));`);
    assert.strictEqual(res, '21:00');
  });

  it('history keeps first prices and real moves, and drops noise and unpriced cards', () => {
    const res = php(`$wpdb->rows = array(array(
        array('card_id' => 'same', 'raw_market' => '10.00'), array('card_id' => 'noise', 'raw_market' => '10.00'),
        array('card_id' => 'penny', 'raw_market' => '0.10'), array('card_id' => 'moved', 'raw_market' => '10.00')));
      $kept = Card_Vault_Price_History::only_changed(array(
        array('card_id' => 'same', 'raw_market' => 10.0), array('card_id' => 'noise', 'raw_market' => 10.06),
        array('card_id' => 'penny', 'raw_market' => 0.12), array('card_id' => 'moved', 'raw_market' => 9.80),
        array('card_id' => 'new', 'raw_market' => 1.0), array('card_id' => 'unpriced', 'raw_market' => 0.0)));
      echo json_encode(array_column($kept, 'card_id'));`);
    assert.deepStrictEqual(res, ['moved', 'new']);
  });

  it('portfolio history counts a card whose last recorded change is older than the window', () => {
    const res = php(`$wpdb->rows = array(
        array(array('card_id' => 'a', 'raw_market' => '100', 'psa_10' => '0')),
        array(array('card_id' => 'b', 'recorded_date' => gmdate('Y-m-d'), 'raw_market' => '5', 'psa_10' => '0')));
      $p = Card_Vault_Price_History::get_portfolio_history(array(array('card_id' => 'a'), array('card_id' => 'b')), 30);
      echo json_encode(array_column($p, 'marketValue'));`);
    assert.deepStrictEqual(res, [105]);
  });
});
