<?php

declare(strict_types=1);

namespace Yepr\Plugin\Workflow\Revision\Tests\Unit\Policy;

use PHPUnit\Framework\TestCase;
use Yepr\Plugin\Workflow\Revision\Policy\LanguagePolicy;

/**
 * In which language a revision may be started.
 */
final class LanguagePolicyTest extends TestCase
{
    public function testByDefaultAnyLanguage(): void
    {
        foreach ([null, '', '*', ' ', []] as $setting) {
            $policy = LanguagePolicy::fromSetting($setting, 'en-GB');

            self::assertNull($policy->language());
            self::assertTrue($policy->allows('nl-NL'));
            self::assertTrue($policy->allows('en-GB'));
        }
    }

    public function testOneLanguage(): void
    {
        $policy = LanguagePolicy::fromSetting('en-GB', 'de-DE');

        self::assertSame('en-GB', $policy->language(), 'Translator Feedback only counts when chosen');
        self::assertTrue($policy->allows('en-GB'));
        self::assertTrue($policy->allows('en-gb'));
        self::assertFalse($policy->allows('nl-NL'));
        self::assertFalse($policy->allows('en-US'));
    }

    public function testItemsForAllLanguagesAreNoTranslation(): void
    {
        $policy = LanguagePolicy::fromSetting('en-GB', null);

        self::assertTrue($policy->allows('*'));
        self::assertTrue($policy->allows(''));
    }

    public function testTheSourceLanguageOfTranslatorFeedback(): void
    {
        $policy = LanguagePolicy::fromSetting(LanguagePolicy::TRANSLATIONS, 'de-DE');

        self::assertSame('de-DE', $policy->language());
        self::assertTrue($policy->allows('de-DE'));
        self::assertFalse($policy->allows('en-GB'));
    }

    public function testAnyLanguageWhenTranslatorFeedbackIsNotEnabled(): void
    {
        foreach ([null, ''] as $source) {
            $policy = LanguagePolicy::fromSetting(LanguagePolicy::TRANSLATIONS, $source);

            self::assertNull($policy->language());
            self::assertTrue($policy->allows('nl-NL'));
        }
    }
}
