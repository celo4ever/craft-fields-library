import { readFileSync } from 'node:fs';
import { join } from 'node:path';

// The one place the browser suite names the site it runs on: an E2E fixture site's own DDEV project (README, «Setting up
// fields-library-e2e once»), never the site whose plugins/fields-library holds this checkout, whose database a write
// spec and db.sh would rewrite. Both variables are required, with no fallback: a machine may keep its fixture anywhere.

/**
 * @pre  env is a process environment.
 * @post Returns the fixture site's checkout and URL, from FL_E2E_SITE_ROOT and FL_E2E_BASE_URL; throws when either is
 *       unset, when the checkout's DDEV project is not named <site>-e2e (reset-fixture-site.sh's rule), or when the URL
 *       is not that project's.
 */
export function fixtureSite(env: NodeJS.ProcessEnv): { root: string; url: string } {
  const root = env.FL_E2E_SITE_ROOT;
  const url = env.FL_E2E_BASE_URL;
  if (!root || !url) {
    throw new Error('The browser specs run only on an E2E fixture site: set FL_E2E_SITE_ROOT to its checkout and FL_E2E_BASE_URL to its URL (tests/e2e/README.md).');
  }
  let name = '';
  try {
    name = /^name:\s*(\S+)/m.exec(readFileSync(join(root, '.ddev/config.yaml'), 'utf8'))?.[1] ?? '';
  } catch {
    // No DDEV project there: the name stays empty and is refused below.
  }
  if (!name.endsWith('-e2e')) {
    throw new Error(`Refusing: ${root} is the DDEV project «${name}», not an E2E fixture site's own (<site>-e2e).`);
  }
  if (new URL(url).hostname !== `${name}.ddev.site`) {
    throw new Error(`Refusing: ${url} is not the URL of ${name} (https://${name}.ddev.site).`);
  }
  return { root, url };
}

export const { root: siteRoot, url: siteUrl } = fixtureSite(process.env);
