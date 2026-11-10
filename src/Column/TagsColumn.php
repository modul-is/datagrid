<?php

declare(strict_types = 1);

namespace ModulIS\Datagrid\Column;

use ModulIS\Datagrid\Datagrid;
use Nette\Database\Table\ActiveRow;
use Nette\HtmlStringable;
use Nette\Utils\Html;

/**
 * Tags of the row as badges - usually from a related table
 *
 *     $grid->addTags('tags', 'Štítky', fn(ActiveRow $row): array => $row->related('client_tag')->fetchPairs('tag_id', 'tag.name'))
 *         ->setColors([1 => 'danger', 2 => 'success'])
 *         ->setLimit(2);
 *
 * With a limit the other tags are hidden under a +N badge opening a menu with them, without it all tags wrap to more lines.
 */
class TagsColumn extends Column
{
	public const string StyleOutline = 'outline';

	public const string StyleSubtle = 'subtle';

	public const string StyleSolid = 'solid';

	/** @var array<int|string, string>|(\Closure(int|string $key, string $tag): ?string) */
	private array|\Closure $colors = [];

	private string $style = self::StyleOutline;

	private ?int $limit = null;


	/**
	 * @param \Closure(ActiveRow): iterable<int|string, string> $tags key => text, the key is used for the colors
	 */
	public function __construct
	(
		Datagrid $grid,
		string $key,
		string $label,
		string $column,
		private readonly \Closure $tags
	)
	{
		parent::__construct($grid, $key, $label, $column);
	}


	/**
	 * Theme colors of the tags - key of the tag => primary, success, danger..., or a callback (default secondary)
	 *
	 * @param array<int|string, string>|(\Closure(int|string $key, string $tag): ?string) $colors
	 */
	public function setColors(array|\Closure $colors): static
	{
		$this->colors = $colors;

		return $this;
	}


	/**
	 * outline, subtle or solid
	 */
	public function setStyle(string $style): static
	{
		if(!in_array($style, [self::StyleOutline, self::StyleSubtle, self::StyleSolid], true))
		{
			throw new \Nette\InvalidArgumentException("Style of the tags has to be outline, subtle or solid, '$style' given.");
		}

		$this->style = $style;

		return $this;
	}


	/**
	 * Number of tags shown - the others are under a +N badge, all of them without the limit
	 */
	public function setLimit(?int $limit): static
	{
		if($limit !== null && $limit < 1)
		{
			throw new \Nette\InvalidArgumentException('Limit of the tags has to be at least 1.');
		}

		$this->limit = $limit;

		return $this;
	}


	/**
	 * @return array<int|string, string>
	 */
	public function getTags(ActiveRow $row): array
	{
		$tags = [];

		foreach(($this->tags)($row) as $key => $tag)
		{
			$tags[$key] = (string) $tag;
		}

		return $tags;
	}


	public function getColor(int|string $key, string $tag): string
	{
		$color = $this->colors instanceof \Closure ? ($this->colors)($key, $tag) : ($this->colors[$key] ?? null);

		return $color ?? 'secondary';
	}


	public function render(ActiveRow $row): string|HtmlStringable|null
	{
		if($this->renderer)
		{
			return parent::render($row);
		}

		$tags = $this->getTags($row);

		if(!$tags)
		{
			return null;
		}

		$shown = $this->limit === null ? $tags : array_slice($tags, 0, $this->limit, true);
		$hidden = array_diff_key($tags, $shown);
		$list = $this->createList($shown);

		if($this->limit !== null)
		{
			$list->appendAttribute('class', 'datagrid-tags-nowrap');
		}

		if($hidden)
		{
			$list->addHtml($this->createMore($hidden));
		}

		return $list;
	}


	public function renderText(ActiveRow $row): string
	{
		return $this->renderer ? parent::renderText($row) : implode(', ', $this->getTags($row));
	}


	/**
	 * The menu of the hidden tags is positioned absolutely - the cut cell would hide it
	 */
	public function isTruncated(): bool
	{
		return false;
	}


	/**
	 * @param array<int|string, string> $tags
	 */
	private function createList(array $tags): Html
	{
		$list = Html::el('span', ['class' => 'datagrid-tags']);

		foreach($tags as $key => $tag)
		{
			$list->addHtml($this->createBadge('span', $this->getColor($key, $tag))->setText($tag));
		}

		return $list;
	}


	/**
	 * @param array<int|string, string> $hidden
	 */
	private function createMore(array $hidden): Html
	{
		$button = $this->createBadge('button', 'secondary')
			->setAttribute('type', 'button')
			->setAttribute('title', implode(', ', $hidden))
			->setAttribute('aria-expanded', 'false')
			->setAttribute('data-bs-toggle', 'menu')
			->appendAttribute('class', 'datagrid-tags-more')
			->setText('+' . count($hidden));

		$menu = Html::el('div', ['class' => 'menu datagrid-tags-menu'])
			->addHtml($this->createList($hidden));

		return Html::el('span', ['class' => 'd-inline-block'])
			->addHtml($button)
			->addHtml($menu);
	}


	private function createBadge(string $element, string $color): Html
	{
		return Html::el($element, [
			'class' => ['badge', $this->style === self::StyleSolid ? null : 'badge-' . $this->style, 'theme-' . $color]
		]);
	}
}
