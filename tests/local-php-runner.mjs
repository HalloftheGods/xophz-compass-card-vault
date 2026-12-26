/**
 * Lightweight local PHP CLI runner for Card Vault REST contract tests.
 * Provides minimal WordPress and WooCommerce stand-ins without requiring Docker.
 * Strictly zero em dashes and zero synthetic personal data.
 */

import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import path from 'node:path';

const PLUGIN_ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const INCLUDES = path.join(PLUGIN_ROOT, 'includes');

export function runLocalPhp(body, { env = {} } = {}) {
  const script = `<?php
define('WPINC', 'wp-includes');
define('ABSPATH', '/tmp/');
define('MB_IN_BYTES', 1048576);
define('HOUR_IN_SECONDS', 3600);
define('XOPHZ_COMPASS_CARD_VAULT_PATH', ${JSON.stringify(PLUGIN_ROOT + '/')});
define('XOPHZ_COMPASS_CARD_VAULT_VERSION', '26.12.26-test');

$GLOBALS['opts'] = array();
$GLOBALS['transients'] = array();
$GLOBALS['filters'] = array();
$GLOBALS['actions'] = array();
$GLOBALS['user_meta'] = array();
$GLOBALS['users'] = array();
$GLOBALS['current_user_id'] = 0;
$GLOBALS['registered_routes'] = array();
$GLOBALS['connectors'] = array();
$GLOBALS['http_posts'] = array();
$GLOBALS['http_response'] = null;
$GLOBALS['wc_products'] = array();
$GLOBALS['wc_vault_index'] = array();
$GLOBALS['wc_stock_calls'] = array();
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

class WP_Error {
  public $code;
  public $message;
  public $data;
  public function __construct($code = '', $message = '', $data = '') {
    $this->code = $code;
    $this->message = $message;
    $this->data = $data;
  }
  public function get_error_code() { return $this->code; }
  public function get_error_message() { return $this->message; }
  public function get_error_data() { return $this->data; }
}
function is_wp_error($v) { return $v instanceof WP_Error; }

class WP_REST_Server {
  const READABLE = 'GET';
  const CREATABLE = 'POST';
  const EDITABLE = 'PUT';
}

class WP_REST_Request {
  private $json;
  private $params;
  public function __construct($json = array(), $params = array()) {
    $this->json = $json;
    $this->params = $params;
  }
  public function get_json_params() { return $this->json; }
  public function get_param($key) { return $this->params[$key] ?? null; }
  public function get_params() { return $this->params; }
}

class WP_REST_Response {
  public $data;
  public $status;
  public $headers = array();
  public function __construct($data = null, $status = 200) {
    $this->data = $data;
    $this->status = $status;
  }
  public function get_data() { return $this->data; }
  public function get_status() { return $this->status; }
  public function header($k, $v) { $this->headers[$k] = $v; }
}

function register_rest_route($ns, $route, $args) {
  $GLOBALS['registered_routes'][] = array('namespace' => $ns, 'route' => $route, 'args' => $args);
}
function add_filter($tag, $fn, $priority = 10, $args = 1) { $GLOBALS['filters'][$tag][] = $fn; }
function apply_filters($tag, $value, ...$args) {
  foreach ($GLOBALS['filters'][$tag] ?? array() as $fn) {
    $value = call_user_func($fn, $value, ...$args);
  }
  return $value;
}
function add_action($tag, $fn, $priority = 10, $args = 1) { $GLOBALS['actions'][$tag][] = $fn; }
function do_action($tag, ...$args) {}
function __( $s, $d = '' ) { return $s; }
function wp_json_encode($v) { return json_encode($v); }
function wp_unslash($v) { return is_string($v) ? stripslashes($v) : $v; }
function sanitize_text_field($v) { return trim(strip_tags((string) $v)); }
function sanitize_key($v) { return strtolower(preg_replace('/[^a-z0-9_\\-]/', '', (string) $v)); }
function sanitize_title($v) { return strtolower(trim(preg_replace('/[^a-zA-Z0-9\\-_]+/', '-', (string) $v), '-')); }
function sanitize_email($v) { return trim((string) $v); }
function is_email($v) { return false !== filter_var((string) $v, FILTER_VALIDATE_EMAIL); }
function esc_url_raw($u, $protocols = null) {
  $u = trim((string) $u);
  if (is_array($protocols)) {
    $scheme = strtolower((string) parse_url($u, PHP_URL_SCHEME));
    if (!in_array($scheme, $protocols, true)) { return ''; }
  }
  return filter_var($u, FILTER_VALIDATE_URL) ? $u : '';
}
function home_url($path = '') { return 'https://vault.local' . $path; }
function add_query_arg($args, $url = '') {
  if (is_string($args)) {
    $args = array($args => $url);
    $url = func_get_arg(2);
  }
  $sep = strpos($url, '?') === false ? '?' : '&';
  return $url . $sep . http_build_query($args);
}
function get_option($k, $d = false) { return array_key_exists($k, $GLOBALS['opts']) ? $GLOBALS['opts'][$k] : $d; }
function update_option($k, $v) { $GLOBALS['opts'][$k] = $v; return true; }
function get_transient($k) { return array_key_exists($k, $GLOBALS['transients']) ? $GLOBALS['transients'][$k] : false; }
function set_transient($k, $v, $ttl = 0) { $GLOBALS['transients'][$k] = $v; return true; }
function get_current_user_id() { return (int) $GLOBALS['current_user_id']; }
function is_user_logged_in() { return (int) $GLOBALS['current_user_id'] > 0; }
function wp_get_current_user() {
  $uid = (int) $GLOBALS['current_user_id'];
  return $GLOBALS['users'][$uid] ?? (object) array('ID' => 0, 'user_login' => '', 'user_email' => '', 'roles' => array());
}
function get_userdata($uid) { return $GLOBALS['users'][$uid] ?? false; }
function get_user_by($field, $value) {
  foreach ($GLOBALS['users'] as $u) {
    if ($field === 'id' && (int) $u->ID === (int) $value) return $u;
    if ($field === 'login' && strtolower((string) $u->user_login) === strtolower((string) $value)) return $u;
    if ($field === 'slug' && strtolower((string) $u->user_login) === strtolower((string) $value)) return $u;
  }
  return false;
}
function get_user_meta($uid, $key, $single = false) {
  $val = $GLOBALS['user_meta'][$uid][$key] ?? '';
  return $single ? $val : array($val);
}
function update_user_meta($uid, $key, $val) { $GLOBALS['user_meta'][$uid][$key] = $val; return true; }
function delete_user_meta($uid, $key) { unset($GLOBALS['user_meta'][$uid][$key]); return true; }
function wp_is_connector_registered($id) { return array_key_exists($id, $GLOBALS['connectors']); }
function wp_get_connector($id) { return $GLOBALS['connectors'][$id] ?? null; }
function wp_remote_post($url, $args = array()) {
  $GLOBALS['http_posts'][] = array('url' => $url, 'args' => $args);
  if (is_callable($GLOBALS['http_response'])) {
    return call_user_func($GLOBALS['http_response'], $url, $args);
  }
  return $GLOBALS['http_response'] ?? new WP_Error('no_stub', 'No HTTP response stubbed');
}
function wp_remote_retrieve_response_code($r) { return is_array($r) ? ($r['response']['code'] ?? 0) : 0; }
function wp_remote_retrieve_body($r) { return is_array($r) ? ($r['body'] ?? '') : ''; }

class WooCommerce {}
class Stub_WC_Product {
  public $id;
  public $stock = 1;
  public $stock_status = 'instock';
  public $status = 'publish';
  public $visibility = 'visible';
  public $saved = false;
  public function __construct($id, $stock = 1) { $this->id = $id; $this->stock = $stock; }
  public function set_stock_quantity($q) { $this->stock = $q; }
  public function set_stock_status($s) { $this->stock_status = $s; }
  public function set_status($s) { $this->status = $s; }
  public function set_catalog_visibility($v) { $this->visibility = $v; }
  public function save() { $this->saved = true; return $this->id; }
}
function get_posts($args) {
  $mq = $args['meta_query'][0] ?? array();
  if (($mq['key'] ?? '') === '_card_vault_id') {
    $vid = (string) ($mq['value'] ?? '');
    if (isset($GLOBALS['wc_vault_index'][$vid])) {
      return array($GLOBALS['wc_vault_index'][$vid]);
    }
  }
  return array();
}
function wc_get_product($id) { return $GLOBALS['wc_products'][$id] ?? null; }
function wc_update_product_stock($product, $qty, $op = 'set') {
  $GLOBALS['wc_stock_calls'][] = array('id' => $product->id, 'qty' => $qty, 'op' => $op);
  if ($op === 'set') {
    $product->stock = (int) $qty;
  } elseif ($op === 'decrease') {
    $product->stock = (int) $product->stock - (int) $qty;
  }
  return $product->stock;
}

require_once ${JSON.stringify(path.join(INCLUDES, 'class-card-vault-connectors.php'))};
require_once ${JSON.stringify(path.join(INCLUDES, 'class-card-vault-gemini.php'))};
require_once ${JSON.stringify(path.join(INCLUDES, 'class-card-vault-wc-sync.php'))};
require_once ${JSON.stringify(path.join(INCLUDES, 'class-card-vault-consignments.php'))};
require_once ${JSON.stringify(path.join(INCLUDES, 'class-card-vault-license.php'))};
require_once ${JSON.stringify(path.join(INCLUDES, 'class-card-vault-api.php'))};
${body}
`;
  const stdout = execFileSync('php', ['-d', 'display_errors=stderr'], {
    input: script,
    encoding: 'utf8',
    timeout: 15000,
    env: { ...process.env, ...env },
  });
  return JSON.parse(stdout.trim());
}
