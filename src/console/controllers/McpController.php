<?php

namespace celo4ever\fieldslibrary\console\controllers;

use Craft;
use craft\console\Controller;
use celo4ever\fieldslibrary\BaseFields;
use celo4ever\fieldslibrary\mcp\McpServer;
use celo4ever\fieldslibrary\mcp\Stdio;
use celo4ever\fieldslibrary\mcp\Tools;
use yii\console\ExitCode;

/**
 * `craft fields-library/mcp`: the CMS connector (docs/figma/ASSEMBLY-LINE.md §12), an MCP server on the standard
 * streams that Claude Code starts in the developer's project. It has the console's rights and no network: its tools
 * read the import line and the presets and fix them as the CP does, and what they record names the client
 * («the console via claude-code»).
 *
 * @internal
 */
class McpController extends Controller
{
    // Pre:  started by an MCP client, which writes JSON-RPC lines to the standard input
    // Post: answers them on the standard output until the input ends, the database connection checked before each
    //       one (reconnect()); returns 0
    public function actionIndex(): int
    {
        $version = BaseFields::instance()->getVersion();
        $site = (string) Craft::$app->getSites()->getPrimarySite()->getName();
        Stdio::serve(STDIN, STDOUT, static fn (?string $client): McpServer => new McpServer(Tools::craft($client), $version, $site), self::reconnect(...));

        return ExitCode::OK;
    }

    // Pre:  Craft is bootstrapped
    // Post: the database connection answers: a connection the database dropped (a snapshot restore restarts it, and
    //       every query then failed with «MySQL server has gone away») is closed and opened again
    private static function reconnect(): void
    {
        $db = Craft::$app->getDb();
        try {
            $db->createCommand('SELECT 1')->queryScalar();
        } catch (\yii\db\Exception) {
            $db->close();
            $db->open();
        }
    }
}
