<?php

namespace celo4ever\fieldslibrary\console;

use craft\helpers\Console;

/**
 * The console output of the plugin's commands (every controller but McpController, whose stdio frames are JSON-RPC):
 * the text is made inert first (TerminalText::inert()), and the colours and Markdown formatting a command asks for are
 * applied after, so they stay.
 *
 * @internal
 */
trait InertOutput
{
    // Pre:  as craft\console\Controller::stdout()
    // Post: prints TerminalText::inert($string) in the format given
    public function stdout($string)
    {
        $args = func_get_args();
        $args[0] = TerminalText::inert((string) $string);

        return parent::stdout(...$args);
    }

    // Pre:  as yii\console\Controller::stderr()
    // Post: prints TerminalText::inert($string) to STDERR in the format given
    public function stderr($string)
    {
        $args = func_get_args();
        $args[0] = TerminalText::inert((string) $string);

        return parent::stderr(...$args);
    }

    // Pre:  as yii\console\Controller::confirm()
    // Post: asks TerminalText::inert($message)
    public function confirm($message, $default = false)
    {
        return parent::confirm(TerminalText::inert((string) $message), $default);
    }

    // Pre:  as craft\console\ControllerTrait::note(), which warning(), success(), failure() and tip() call
    // Post: prints the note of TerminalText::inert($message) with its Markdown formatting; the codes that formatting
    //       adds are the command's own, so they are written as they are
    public function note(string $message, string $icon = 'ℹ️ '): void
    {
        parent::stdout("\n$icon ", Console::FG_YELLOW, Console::BOLD);
        parent::stdout(trim((string) preg_replace('/^/m', '   ', $this->markdownToAnsi(TerminalText::inert($message)))) . "\n\n");
    }
}
