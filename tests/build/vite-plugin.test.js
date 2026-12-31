import { describe, expect, it } from 'vitest';
import { fieldsLibrary, fieldsLibraryServer } from '../../resources/build/vite-plugin.js';

describe('fieldsLibrary Vite helper', () => {
  it('bundles the publishedAssets guard and fieldsLibraryDev exporter as one plugin list', () => {
    const plugins = fieldsLibrary();
    expect(plugins).toHaveLength(2);
    expect(plugins.map((p) => p.name)).toEqual([
      'fields-library:published-assets',
      'fields-library:dev-presets',
    ]);
  });

  it('builds the default server config for plain local and DDEV HTTPS/HTTP environments', () => {
    expect(fieldsLibraryServer({ site: '' })).toEqual({ port: 3000, strictPort: true });
    expect(fieldsLibraryServer({ site: 'https://example.ddev.site' })).toEqual({
      port: 3000,
      strictPort: true,
      host: '0.0.0.0',
      origin: 'https://example.ddev.site:3001',
      cors: { origin: ['https://example.ddev.site'] },
    });
    expect(fieldsLibraryServer({ site: 'http://example.ddev.site' })).toEqual({
      port: 3000,
      strictPort: true,
      host: '0.0.0.0',
      origin: 'http://example.ddev.site:3000',
      cors: { origin: ['http://example.ddev.site'] },
    });
  });
});
