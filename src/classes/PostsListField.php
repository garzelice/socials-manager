<?php

namespace Kirby\Garzelice;

use Kirby\Cms\ModelWithContent;
use Kirby\Form\Field\PageListField;

/**
 * Pagelist field for the posts table on the Posts page
 *
 * The built-in `flag` column (web publish status icon) is dropped
 * entirely, and the workflow status chip from the blueprint is
 * moved to the very front, in front of the built-in columns.
 *
 * This cannot be done from the blueprint alone: the built-in flag
 * column is added after the blueprint columns are merged, so a
 * blueprint column with the same key gets overwritten.
 */
class PostsListField extends PageListField
{
	protected function defineColumns(): array
	{
		$columns = parent::defineColumns();

		if ($this->layout() !== 'table') {
			return $columns;
		}

		// keep the blueprint definition of the workflow chip, then
		// drop it and the built-in web status flag from the list
		$workflow = $columns['workflow'] ?? null;

		unset($columns['flag'], $columns['workflow']);

		return $workflow === null
			? $columns
			: ['workflow' => $workflow, ...$columns];
	}

	/**
	 * Adds the review person to every row so the "Zuständig" cell
	 * can show the responsible and the review person together,
	 * without a column of its own.
	 */
	protected function row(ModelWithContent $model): array
	{
		$row = parent::row($model);

		if (
			array_key_exists('assignee', $row) === true &&
			method_exists($model, 'reviewer') === true
		) {
			$row['reviewer'] = $model->reviewer()->value();
		}

		return $row;
	}
}
