<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WooProductOptions;

/** What the buyer gives for an option. */
enum OptionType: string
{
    /** One line of text. */
    case Text = 'text';
    /** Several lines of text. */
    case Textarea = 'textarea';
    /** One of the option's choices. */
    case Choice = 'choice';
    /** Any number of the option's choices. */
    case Checkboxes = 'checkboxes';
    /** A date (YYYY-MM-DD). */
    case Date = 'date';
    /** An uploaded file. */
    case File = 'file';

    public function hasChoices(): bool
    {
        return $this === self::Choice || $this === self::Checkboxes;
    }
}
