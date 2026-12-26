/**
 * Web App Manifest route and head rewriting (#8207).
 * The live host answers missing static extensions before WordPress runs, so the manifest
 * is served from an extensionless <mount>web-manifest route with real public/dist icons.
 */

import { describe, it } from '../../xophz-compass/tests/harness/test-framework.mjs';
import { runPhpJson } from '../../xophz-compass/tests/harness/php-executor.mjs';
import assert from 'node:assert';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const DIST_DIR = path.resolve(__dirname, '../public/dist');
const CONTAINER_PLUGIN_DIR = '/var/www/html/wp-content/plugins/xophz-compass-card-vault';
const load = `require_once '${CONTAINER_PLUGIN_DIR}/public/class-card-vault-public.php';`;

describe('Card Vault PWA manifest route', () => {
  it('matches only the manifest path of the active mount', () => {
    const res = runPhpJson(`${load}
      $m = array( 'Card_Vault_Public', 'match_manifest_mount' );
      echo json_encode( array(
        'slug'     => $m( '/card-vault/web-manifest', array( '/card-vault/' ) ),
        'custom'   => $m( '/shop/web-manifest', array( '/shop/' ) ),
        'homepage' => $m( '/web-manifest', array( '/card-vault/', '/' ) ),
        'notHome'  => $m( '/web-manifest', array( '/card-vault/' ) ),
        'app'      => $m( '/card-vault/', array( '/card-vault/' ) ),
        'nested'   => $m( '/card-vault/x/web-manifest', array( '/card-vault/' ) ),
      ) );
    `);
    assert.deepStrictEqual(res, {
      slug: '/card-vault/',
      custom: '/shop/',
      homepage: '/',
      notHome: null,
      app: null,
      nested: null,
    });
  });

  it('builds a mount-aligned manifest with real dist icons and hash-router shortcuts', () => {
    const distPath = '/wp-content/plugins/xophz-compass-card-vault/public/dist/';
    const manifest = runPhpJson(`${load}
      echo json_encode( Card_Vault_Public::build_web_manifest( '/card-vault/', '${distPath}', 'Starlight Card Vault' ) );
    `);

    assert.strictEqual(manifest.id, '/card-vault/');
    assert.strictEqual(manifest.start_url, '/card-vault/');
    assert.strictEqual(manifest.scope, '/card-vault/');
    assert.strictEqual(manifest.name, 'Starlight Card Vault');
    assert.strictEqual(manifest.short_name, 'Card Vault');
    assert.strictEqual(manifest.display, 'standalone');
    assert.strictEqual(manifest.theme_color, '#04070e');
    assert.strictEqual(manifest.background_color, '#04070e');

    assert.ok(Array.isArray(manifest.icons) && manifest.icons.length === 5);
    for (const icon of manifest.icons) {
      assert.ok(icon.src.startsWith(distPath), `icon must be rooted at dist path: ${icon.src}`);
      const localPath = path.join(DIST_DIR, icon.src.slice(distPath.length));
      assert.ok(fs.existsSync(localPath), `icon file must exist in public/dist: ${localPath}`);
    }

    assert.ok(Array.isArray(manifest.shortcuts) && manifest.shortcuts.length === 4);
    for (const shortcut of manifest.shortcuts) {
      assert.ok(shortcut.url.startsWith('/card-vault/#/'), `shortcut must use hash router: ${shortcut.url}`);
      assert.strictEqual(shortcut.icons[0].type, 'image/png');
      assert.ok(shortcut.icons[0].src.startsWith(distPath));
    }
  });

  it('rewrites single-line and multi-line manifest/icon links and injects capture script once', () => {
    const distPath = '/wp-content/plugins/xophz-compass-card-vault/public/dist/';
    const res = runPhpJson(`${load}
      $single = '<html><head><link rel="manifest" href="manifest.webmanifest" /><link rel="icon" href="favicon.svg" /><link rel="apple-touch-icon" href="./icons/apple-touch-icon.png" /></head></html>';
      $multi  = "<html><head>\\n  <link\\n    rel=\\"manifest\\"\\n    href=\\"./manifest.webmanifest\\"\\n  />\\n  <link\\n    rel=\\"alternate icon\\"\\n    href=\\"favicon.ico\\"\\n  />\\n</head></html>";
      $outSingle = Card_Vault_Public::rewrite_pwa_head( $single, '/card-vault/web-manifest?v=1', '${distPath}' );
      $outMulti  = Card_Vault_Public::rewrite_pwa_head( $multi, '/card-vault/web-manifest?v=1', '${distPath}' );
      $outTwice  = Card_Vault_Public::rewrite_pwa_head( $outSingle, '/card-vault/web-manifest?v=1', '${distPath}' );
      echo json_encode( array(
        'single' => $outSingle,
        'multi'  => $outMulti,
        'count'  => substr_count( $outTwice, '__cardVaultInstallPrompt' ),
      ) );
    `);

    assert.ok(res.single.includes('href="/card-vault/web-manifest?v=1"'));
    assert.ok(res.single.includes(`href="${distPath}favicon.svg"`));
    assert.ok(res.single.includes(`href="${distPath}icons/apple-touch-icon.png"`));
    assert.ok(res.multi.includes('href="/card-vault/web-manifest?v=1"'));
    assert.ok(res.multi.includes(`href="${distPath}favicon.ico"`));
    assert.strictEqual(res.count, 3, 'capture script should appear once (3 references in snippet)');
  });
});
