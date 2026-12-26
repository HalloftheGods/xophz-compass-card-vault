/**
 * Service worker route: the host answers missing .js URLs itself, so the worker is
 * served from an extensionless path next to the app (#8183).
 */

import { describe, it } from '../../xophz-compass/tests/harness/test-framework.mjs';
import { runPhpJson } from '../../xophz-compass/tests/harness/php-executor.mjs';
import assert from 'node:assert';

const CONTAINER_PLUGIN_DIR = '/var/www/html/wp-content/plugins/xophz-compass-card-vault';

const load = `require_once '${CONTAINER_PLUGIN_DIR}/public/class-card-vault-public.php';`;

describe('Card Vault service worker route', () => {
  it('matches only the worker path of the active mount', () => {
    const res = runPhpJson(`${load}
      $m = array( 'Card_Vault_Public', 'is_service_worker_path' );
      echo json_encode( array(
        'slug'     => $m( '/card-vault/service-worker', array( '/card-vault/' ) ),
        'custom'   => $m( '/shop/service-worker', array( '/shop/' ) ),
        'homepage' => $m( '/service-worker', array( '/card-vault/', '/' ) ),
        'notHome'  => $m( '/service-worker', array( '/card-vault/' ) ),
        'app'      => $m( '/card-vault/', array( '/card-vault/' ) ),
        'nested'   => $m( '/card-vault/x/service-worker', array( '/card-vault/' ) ),
      ) );
    `);
    assert.deepStrictEqual(res, { slug: true, custom: true, homepage: true, notHome: false, app: false, nested: false });
  });

  it('points the worker at the bundle folder and leaves no placeholder', () => {
    const res = runPhpJson(`${load}
      $src = file_get_contents( '${CONTAINER_PLUGIN_DIR}/public/dist/sw.js' );
      $out = Card_Vault_Public::prepare_service_worker( "const DIST_BASE = '__DIST_BASE__';", '/wp-content/plugins/x/public/dist/' );
      echo json_encode( array( 'out' => $out, 'hasSource' => false !== $src ) );
    `);
    assert.strictEqual(res.out, "const DIST_BASE = '/wp-content/plugins/x/public/dist/';");
    assert.strictEqual(res.hasSource, true);
  });
});
