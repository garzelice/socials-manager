<?php

namespace Kirby\Garzelice;

use Kirby\Form\Field\DisplayField;
use Kirby\Reflection\Attributes\Prop;

/**
 * Live Instagram preview of a social media post.
 *
 * The field has no value of its own, it only carries the account
 * the preview is rendered for. The content itself the component
 * reads live from the Panel's changes version (see index.js), so
 * unsaved edits show up in the preview right away.
 */
class InstagramPreviewField extends DisplayField
{
    /**
     * The account the preview is rendered for
     * (`account: { handle: …, avatar: … }`)
     */
    #[Prop]
    protected array $account = [];
}
