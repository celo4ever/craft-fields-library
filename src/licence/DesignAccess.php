<?php

namespace celo4ever\fieldslibrary\licence;

use Craft;
use craft\enums\LicenseKeyStatus;
use craft\helpers\Html;
use craft\helpers\UrlHelper;

/**
 * Whether design data (presets, page templates, the Brand, imports) may be written here: admin changes allowed, and
 * no licence lock. The lock is Craft's own licensing model applied to the design tools: a free trial on a development
 * domain, a licence in production. On a production domain, in the CP, a licence Craft reports as trial, invalid,
 * mismatched or astray makes the design tools read-only, with a notice and a link to buy. The public site, the content
 * and the console never lock, so a deploy, its migrations and Project Config's handlers always run; an unknown status,
 * what an offline check gives, never locks.
 *
 * @internal
 */
final class DesignAccess
{
    // The refusal code of a design write while the licence locks it
    public const E_UNLICENSED = 'unlicensed';

    // The statuses that lock the design tools on a production domain
    private const LOCKING = [LicenseKeyStatus::Trial, LicenseKeyStatus::Invalid, LicenseKeyStatus::Mismatched, LicenseKeyStatus::Astray];

    private static ?bool $locked = null;

    // Pre:  $status is the plugin's licence status as Craft keeps it; $testDomain whether Craft treats the request's
    //       domain as development (getCanTestEditions()); $web whether the request is a CP web request
    // Post: returns whether the design tools lock: a CP request on a production domain with a locking status
    public static function lockedFor(LicenseKeyStatus $status, bool $testDomain, bool $web): bool
    {
        return $web && !$testDomain && in_array($status, self::LOCKING, true);
    }

    // Pre:  $adminChanges is allowAdminChanges; $locked is lockedFor()'s answer
    // Post: returns whether design data may be written: admin changes allowed and no licence lock
    public static function allowedFor(bool $adminChanges, bool $locked): bool
    {
        return $adminChanges && !$locked;
    }

    // Pre:  Craft is bootstrapped
    // Post: returns lockedFor() for this request, read once per request from Craft: the plugin's licence status,
    //       whether its domain is a development one, and whether it is a CP web request
    public static function locked(): bool
    {
        if (self::$locked === null) {
            $request = Craft::$app->getRequest();
            // getPluginInfo() derives the status from the licence info Craft caches; getPluginLicenseKeyStatus() reads
            // the stored plugin row, which holds none, so it answers unknown.
            $status = LicenseKeyStatus::tryFrom((string) (Craft::$app->getPlugins()->getPluginInfo('fields-library')['licenseKeyStatus'] ?? '')) ?? LicenseKeyStatus::Unknown;
            self::$locked = self::lockedFor($status, Craft::$app->getCanTestEditions(), !$request->getIsConsoleRequest() && $request->getIsCpRequest());
        }

        return self::$locked;
    }

    // Pre:  Craft is bootstrapped
    // Post: returns whether design data may be written here (allowedFor() over allowAdminChanges and locked())
    public static function allowed(): bool
    {
        return self::allowedFor((bool) Craft::$app->getConfig()->getGeneral()->allowAdminChanges, self::locked());
    }

    // Pre:  Craft is bootstrapped
    // Post: returns the sentence that says why a design write is refused while the licence locks it
    public static function reason(): string
    {
        return Craft::t('fields-library', 'Fields Library isn’t licensed for this site, so its design tools are read-only here. Your site and its content keep working.');
    }

    // Pre:  Craft is bootstrapped
    // Post: returns the CP notice of the lock: reason() and a link to buy a licence in the Plugin Store
    public static function notice(): string
    {
        return Html::tag('p', Html::encode(self::reason()) . ' ' . Html::a(Html::encode(Craft::t('fields-library', 'Buy a licence')), UrlHelper::cpUrl('plugin-store/fields-library')), ['data-fl-licence-notice' => true]);
    }
}
