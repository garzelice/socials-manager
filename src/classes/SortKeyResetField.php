<?php

namespace Kirby\Garzelice;

use Kirby\Form\Field\DisplayField;
use Kirby\Reflection\Attributes\Prop;

/**
 * A small reset link below the date settings, shown only when the
 * post carries a manual `sort_key` from drag & drop (see
 * `PostOrder`). Revoking the key puts the post back into the
 * date-derived order.
 *
 * The field has no value of its own; the props are computed from
 * the model on render (see index.js).
 */
class SortKeyResetField extends DisplayField
{
    /**
     * Whether the post currently has a manual sort key
     */
    #[Prop]
    protected bool $active = false;

    /**
     * The id of the post the key belongs to
     */
    #[Prop]
    protected string $page = '';

    public function active(): bool
    {
        return $this->model()->content()->get('sort_key')->isNotEmpty();
    }

    public function page(): string
    {
        return $this->model()->id();
    }
}
