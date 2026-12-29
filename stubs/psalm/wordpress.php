<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

/*
 * For Psalm alone, over php-stubs/wordpress-stubs: that package gives these functions' exact types in PHPStan's
 * notation, which Psalm can't read and takes for unknown.
 */

/**
 * @template T of string|array<array-key, mixed>
 *
 * @param T $value
 *
 * @return (T is string ? string : array<array-key, mixed>)
 */
function wp_unslash($value) {}

/**
 * @param array<string, string|int> $file
 * @param array<string, mixed>|false $overrides
 * @param string|null $time
 *
 * @return array<string, mixed> `file`, `url` and `type`, or `error` alone when the file was refused
 */
function wp_handle_upload(&$file, $overrides = false, $time = null) {}
