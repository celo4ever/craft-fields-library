<?php

use craft\helpers\App;

// The Vite dev server in development, while VITE_DEV_SERVER is true: a preset, the Brand or a page template saved in the
// CP then shows on the next reload, with no build. DDEV starts it with the project and sets the variable
// (.ddev/config.vite.yaml); elsewhere, set it in .env while `npm run dev` runs, since a page that tries a server that
// is not there logs an error. checkDevServer falls back to the build while the server is down.
// Under DDEV its URL is the site's host, on the port of the page's scheme (http 3000, https 3001), so an https page
// never loads http assets; elsewhere it is Vite's own, on localhost.
$host = parse_url((string) App::env('DDEV_PRIMARY_URL'), PHP_URL_HOST);
$https = ($_SERVER['HTTPS'] ?? 'off') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';

return [
    'useDevServer' => App::env('CRAFT_ENVIRONMENT') === 'dev' && App::parseBooleanEnv('$VITE_DEV_SERVER') === true,
    'manifestPath' => '@webroot/dist/manifest.json',
    'devServerPublic' => $host ? ($https ? "https://{$host}:3001" : "http://{$host}:3000") : 'http://localhost:3000',
    'serverPublic' => '@web/dist',
    'devServerInternal' => 'http://localhost:3000',
    'checkDevServer' => true,
];
