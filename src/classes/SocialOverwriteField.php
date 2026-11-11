<?php

namespace Kirby\Garzelice;

use Kirby\Form\Field\ToggleField;
use Kirby\Reflection\Attributes\Prop;

/**
 * A toggle that copies content from the changed blocks when it
 * is switched on (see index.js).
 *
 * Kirby 6 only accepts field classes, so the props are declared
 * as `#[Prop]` properties instead of the old array definition
 * with `extends => 'toggle'`.
 */
class SocialOverwriteField extends ToggleField
{
	/**
	 * Map of what to copy where: the source part (`text`, `files`)
	 * as key, the name of the field to write the copied content to
	 * as value.
	 */
	#[Prop]
	protected array $copy = [];

	/**
	 * The content version whose changed blocks are the copy source.
	 */
	#[Prop]
	protected string $source = 'blocks';
}
