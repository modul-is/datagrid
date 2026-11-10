<?php

declare(strict_types = 1);

namespace ModulIS\Datagrid\Column;

use Nette\Database\Table\ActiveRow;
use Nette\HtmlStringable;
use Nette\Utils\Html;
use Nette\Utils\Json;

/**
 * Percent with a bar - the value is a part of the maximum (default 100, setMax(1) for a ratio 0..1)
 *
 *     $grid->addProgress('filled', 'Plnění')
 *         ->setFormat(2)
 *         ->setColors([0 => 'danger', 30 => 'warning', 90 => 'success']);
 *
 * The text is the percent, values over the maximum show the percent over 100 with a full bar. The width of the bar
 * is set by the client side (data-datagrid-style) - a style attribute is blocked by CSP without 'unsafe-inline'.
 */
class ProgressColumn extends NumberColumn
{
	private float $max = 100;

	/** @var array<int|string, string> */
	private array $colors = [];


	public function setMax(float $max): static
	{
		if($max <= 0)
		{
			throw new \Nette\InvalidArgumentException('Maximum of the progress has to be greater than zero.');
		}

		$this->max = $max;

		return $this;
	}


	/**
	 * Theme color of the bar by the percent - lowest percent of the color => primary, success, danger...
	 * (default primary)
	 *
	 * @param array<int|string, string> $colors
	 */
	public function setColors(array $colors): static
	{
		$this->colors = $colors;

		return $this;
	}


	public function getPercent(ActiveRow $row): ?float
	{
		$value = $this->getValue($row);

		return is_numeric($value) ? (float) $value / $this->max * 100 : null;
	}


	public function getColor(float $percent): string
	{
		$color = 'primary';
		$thresholds = $this->colors;
		uksort($thresholds, fn(int|string $a, int|string $b): int => (float) $a <=> (float) $b);

		foreach($thresholds as $threshold => $thresholdColor)
		{
			if($percent >= (float) $threshold)
			{
				$color = $thresholdColor;
			}
		}

		return $color;
	}


	public function render(ActiveRow $row): string|HtmlStringable|null
	{
		$percent = $this->renderer ? null : $this->getPercent($row);

		if($percent === null)
		{
			return parent::render($row);
		}

		$width = round(max(0, min(100, $percent)), 2);

		$text = $this->format($percent) . "\u{a0}%";

		$bar = Html::el('div', [
			'class' => ['progress-bar', 'theme-' . $this->getColor($percent)],
			'data-datagrid-style' => Json::encode(['width' => $width . '%'])
		]);

		$progress = Html::el('div', [
			'class' => 'progress',
			'role' => 'progressbar',
			'aria-valuenow' => $width,
			'aria-valuemin' => 0,
			'aria-valuemax' => 100,
			'aria-valuetext' => $text
		])->addHtml($bar);

		return Html::el('div', ['class' => 'datagrid-progress'])
			->addHtml($progress)
			->addHtml(Html::el('span', ['class' => 'datagrid-progress-value'])->setText($text));
	}


	/**
	 * Percent without the sign and the thousands separator in the CSV export - a spreadsheet reads it as a number
	 */
	public function renderText(ActiveRow $row): string
	{
		$percent = $this->renderer ? null : $this->getPercent($row);

		if($percent === null)
		{
			return parent::renderText($row);
		}

		return number_format($percent, $this->decimals, $this->decimalSeparator, '');
	}
}
