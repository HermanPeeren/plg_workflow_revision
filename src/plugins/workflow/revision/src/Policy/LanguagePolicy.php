<?php

/**
 * @package     Yepr.Plugin
 * @subpackage  Workflow.revision
 *
 * @copyright   Copyright (C) 2026 Yepr, Herman Peeren. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE.txt
 */

namespace Yepr\Plugin\Workflow\Revision\Policy;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * In which language a revision may be started.
 *
 * Plugin parameter "revise_language":
 *
 * - empty: any language;
 * - "translations": the source language of Translator Feedback (com_translations), where the
 *   other languages are translations of; any language when that component is not enabled;
 * - a language code (en-GB): only that language.
 *
 * Items for all languages ('*') are no translation of anything: they may always be revised.
 *
 * Plain PHP, no Joomla: unit-tested on its own.
 */
final class LanguagePolicy
{
	/** The parameter value for the source language of Translator Feedback. */
	public const TRANSLATIONS = 'translations';

	/** The language code of items for all languages. */
	private const ALL = '*';

	/**
	 * @param   string|null  $language  The only language that may be revised; null for any
	 */
	public function __construct(private readonly ?string $language)
	{
	}

	/**
	 * @param   mixed        $setting             Parameter "revise_language"
	 * @param   string|null  $translationsSource  Translator Feedback's source language; null when it is not enabled
	 */
	public static function fromSetting(mixed $setting, ?string $translationsSource): self
	{
		$setting = \is_string($setting) ? trim($setting) : '';

		if ($setting === self::TRANSLATIONS) {
			$setting = trim((string) $translationsSource);
		}

		return new self($setting === '' || $setting === self::ALL ? null : $setting);
	}

	/**
	 * The only language that may be revised; null for any.
	 */
	public function language(): ?string
	{
		return $this->language;
	}

	/**
	 * May an item in this language be revised?
	 *
	 * @param   string  $itemLanguage  The item's language code; '*' or '' for all languages
	 */
	public function allows(string $itemLanguage): bool
	{
		if ($this->language === null || $itemLanguage === '' || $itemLanguage === self::ALL) {
			return true;
		}

		return strcasecmp($itemLanguage, $this->language) === 0;
	}
}
