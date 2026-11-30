import { describe, expect, it } from 'vitest';
import { craftCommand, nodeSupported, playwrightDir, siteRoot, workspaceOf } from '../../resources/figma/verify-env.mjs';

// Where Verify runs in any project (docs/internal/figma/PLAN.md, F4): the site from the folder it is run in, the command Craft
// runs with, the workspace and the Playwright that measures, over a file system given as a set of paths.

const fs = (paths) => (path) => paths.includes(path);

describe('verify-env', () => {
  it('finds the project from any folder inside it, and none outside one', () => {
    const exists = fs(['/p/craft', '/p/composer.json']);

    expect(siteRoot('/p', exists)).toBe('/p');
    expect(siteRoot('/p/templates/_fl', exists)).toBe('/p');
    expect(siteRoot('/elsewhere', exists)).toBeNull();
  });

  it('runs Craft as declared, else through DDEV in a DDEV project where ddev runs, else with PHP', () => {
    const ddev = fs(['/p/.ddev/config.yaml']);

    expect(craftCommand('/p', { FL_CRAFT: 'docker compose exec php craft' }, ddev, () => true)).toEqual(['docker', 'compose', 'exec', 'php', 'craft']);
    expect(craftCommand('/p', {}, ddev, (command) => command === 'ddev')).toEqual(['ddev', 'craft']);
    expect(craftCommand('/p', {}, ddev, () => false)).toEqual(['php', 'craft']);
    expect(craftCommand('/p', {}, fs([]), () => true)).toEqual(['php', 'craft']);
  });

  it('takes the workspace from FL_WORKSPACE, else Craft\'s default storage', () => {
    expect(workspaceOf('/p', 'area-cta', {})).toBe('/p/storage/fields-library/figma/area-cta');
    expect(workspaceOf('/p', 'area-cta', { FL_WORKSPACE: 'var/figma/area-cta' })).toBe('/p/var/figma/area-cta');
    expect(workspaceOf('/p', 'area-cta', { FL_WORKSPACE: '/tmp/ws' })).toBe('/tmp/ws');
  });

  it('measures with the project\'s Playwright, else the plugin checkout\'s, and says when there is none', () => {
    expect(playwrightDir('/p', '/p/vendor/x/plugin', (dir) => dir === '/p')).toBe('/p');
    expect(playwrightDir('/p', '/plugin', (dir) => dir === '/plugin/tests/e2e')).toBe('/plugin/tests/e2e');
    expect(playwrightDir('/p', '/plugin', () => false)).toBeNull();
  });

  it('needs Node 20 or later', () => {
    expect(nodeSupported('v26.12.1')).toBe(true);
    expect(nodeSupported('v20.0.0')).toBe(true);
    expect(nodeSupported('v18.20.4')).toBe(false);
  });
});
