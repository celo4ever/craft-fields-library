<?php

// A child process for InertOutputTest: a console controller that uses InertOutput prints the dummy text it is given
// on STDIN through stdout(), stderr(), confirm() and note(), so the test reads the bytes a terminal would get.

error_reporting(E_ALL & ~E_DEPRECATED);
require dirname(__DIR__, 3) . '/vendor/autoload.php';
require_once dirname(__DIR__, 3) . '/vendor/yiisoft/yii2/Yii.php';

use craft\console\Controller;
use celo4ever\fieldslibrary\console\InertOutput;
use yii\base\Module;
use yii\helpers\Console;

final class InertChildController extends Controller
{
    use InertOutput;


    // Pre:  none
    // Post: colour as the test asks, whatever the stream
    public function isColorEnabled($stream = \STDOUT): bool
    {
        return getenv('FL_COLOR') === '1';
    }
}

$text = (string) stream_get_contents(STDIN);
$controller = new InertChildController('inert', new Module('test'), ['request' => new yii\console\Request(), 'response' => new yii\console\Response()]);
// Craft turns a controller non-interactive outside a TTY; the test reads confirm()'s question all the same.
$controller->interactive = true;
$controller->stdout("out: {$text}\n", Console::FG_GREEN);
$controller->stderr("err: {$text}\n");
$controller->confirm("ask: {$text}");
$controller->note("note: {$text}");
