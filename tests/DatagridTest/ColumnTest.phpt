<?php

declare(strict_types=1);

require __DIR__ . '/../bootstrap.php';

use ModulIS\Datagrid\Column\Column;
use ModulIS\Datagrid\Column\TagsColumn;
use ModulIS\Datagrid\Datagrid;
use Nette\Database\Table\ActiveRow;
use Nette\Utils\Html;
use Nette\Utils\Json;
use Tester\Assert;


test('truncate - own setting or fixed width', function(): void
{
	$grid = new Datagrid(createExplorer()->table('person'));

	Assert::false($grid->addText('lastname', 'Příjmení')->isTruncated());
	Assert::true($grid->addText('note', 'Poznámka')->setTruncate()->isTruncated());

	$email = $grid->addText('email', 'E-mail')->setWidth('8rem', fixed: true);

	Assert::true($email->isFixedWidth());
	Assert::true($email->isTruncated());
	Assert::same('8rem', $email->getWidth());
	Assert::same(['width' => '8rem', 'min-width' => '8rem'], $email->getHeaderStyle());

	$salary = $grid->addNumber('salary', 'Plat')->setWidth(10);

	Assert::false($salary->isFixedWidth());
	Assert::false($salary->isTruncated());
	Assert::same('10%', $salary->getWidth());
	Assert::same(['width' => '10%'], $salary->getHeaderStyle());
	Assert::null($grid->addText('firstname', 'Jméno')->getHeaderStyle());
});


test('truncate - never a status column, its menu would be cut', function(): void
{
	$grid = new Datagrid(createExplorer()->table('person'));
	$status = $grid->addStatus('status', 'Stav', ['A' => 'Aktivní'])
		->setWidth('6rem', fixed: true)
		->setTruncate();

	Assert::true($status->isFixedWidth());
	Assert::false($status->isTruncated());
});


test('image - path of the row or a callback, rows without the URL have none', function(): void
{
	$explorer = createExplorer();
	$grid = new Datagrid($explorer->table('person'));
	$name = $grid->addText('lastname', 'Příjmení')
		->setImage(fn(ActiveRow $row): ?string => $row->note === null ? null : '/flag/' . $row->id . '.svg', Column::ImageMedium, round: true);

	$withImage = $explorer->table('person')->get(1);
	$withoutImage = $explorer->table('person')->get(2);

	Assert::same('<span class="datagrid-media"><img src="/flag/1.svg" alt="" loading="lazy" class="datagrid-image datagrid-image-md rounded-circle"><span class="datagrid-media-text">Novák</span></span>', (string) $name->renderCell($withImage));
	Assert::same('Nováková', $name->renderCell($withoutImage));
	Assert::same('Novák', $name->renderText($withImage));

	$note = $grid->addText('note', 'Poznámka')->setImage('note');

	Assert::same('100% hotovo', $note->getImage($withImage));
	Assert::null($note->getImage($withoutImage));

	Assert::exception(fn() => $name->setImage('note', 'xl'), Nette\InvalidArgumentException::class);
});


test('progress - percent of the maximum, color by the thresholds, plain number in the export', function(): void
{
	$explorer = createExplorer();
	$grid = new Datagrid($explorer->table('person'));
	$progress = $grid->addProgress('share', 'Podíl', 'salary')
		->setMax(40000)
		->setFormat(1)
		->setColors([50 => 'warning', 0 => 'danger', 100 => 'success']);

	$over = $progress->render($explorer->table('person')->get(3));
	$part = $progress->render($explorer->table('person')->get(1));

	Assert::type(Html::class, $over);
	Assert::type(Html::class, $part);
	$overBar = $over[0][0];
	$partBar = $part[0][0];

	Assert::same('datagrid-progress', $over->getAttribute('class'));
	Assert::same('progressbar', $over[0]->getAttribute('role'));
	Assert::same(100.0, $over[0]->getAttribute('aria-valuenow'));
	Assert::same(['progress-bar', 'theme-success'], $overBar->getAttribute('class'));
	Assert::same(['width' => '100%'], Json::decode($overBar->getAttribute('data-datagrid-style'), forceArrays: true));
	Assert::null($overBar->getAttribute('style'));
	Assert::same('130,0' . "\u{a0}" . '%', $over->getText());
	Assert::same(['progress-bar', 'theme-warning'], $partBar->getAttribute('class'));
	Assert::same(['width' => '75%'], Json::decode($partBar->getAttribute('data-datagrid-style'), forceArrays: true));
	Assert::same('75,0' . "\u{a0}" . '%', $part->getText());
	Assert::same('danger', $progress->getColor(10.0));
	Assert::same('130,0', $progress->renderText($explorer->table('person')->get(3)));
	Assert::null($progress->render($explorer->table('person')->get(4)));
	Assert::same('', $progress->renderText($explorer->table('person')->get(4)));
	Assert::same('primary', $grid->addProgress('plain', 'Bez barev', 'salary')->getColor(50.0));

	Assert::exception(fn() => $progress->setMax(0), Nette\InvalidArgumentException::class);
});


test('tags - badges colored by the key, the ones over the limit under +N, text list in the export', function(): void
{
	$explorer = createExplorer();
	$grid = new Datagrid($explorer->table('person'));
	$row = $explorer->table('person')->get(1);
	$tags = $grid->addTags('tags', 'Štítky', fn(ActiveRow $row): array => ['vip' => 'VIP', 'debtor' => 'Dlužník', 'company' => 'Firma <s.r.o.>'])
		->setColors(['vip' => 'warning']);

	Assert::same(
		'<span class="datagrid-tags"><span class="badge badge-outline theme-warning">VIP</span><span class="badge badge-outline theme-secondary">Dlužník</span>'
		. '<span class="badge badge-outline theme-secondary">Firma &lt;s.r.o.&gt;</span></span>',
		(string) $tags->render($row)
	);
	Assert::same('VIP, Dlužník, Firma <s.r.o.>', $tags->renderText($row));

	$tags->setLimit(1)
		->setStyle(TagsColumn::StyleSolid)
		->setColors(fn(int|string $key, string $tag): ?string => $key === 'debtor' ? 'danger' : null);

	Assert::same(
		'<span class="datagrid-tags datagrid-tags-nowrap"><span class="badge theme-secondary">VIP</span><span class="d-inline-block">'
		. '<button class="badge theme-secondary datagrid-tags-more" type="button" title="Dlužník, Firma <s.r.o.>" aria-expanded="false" data-bs-toggle="menu">+2</button>'
		. '<div class="menu datagrid-tags-menu"><span class="datagrid-tags"><span class="badge theme-danger">Dlužník</span><span class="badge theme-secondary">Firma &lt;s.r.o.&gt;</span></span></div>'
		. '</span></span>',
		(string) $tags->render($row)
	);
	Assert::false($tags->setTruncate()->isTruncated());

	$empty = $grid->addTags('none', 'Žádné', fn(ActiveRow $row): array => []);

	Assert::null($empty->render($row));
	Assert::same('', $empty->renderText($row));

	Assert::exception(fn() => $tags->setLimit(0), Nette\InvalidArgumentException::class);
	Assert::exception(fn() => $tags->setStyle('pill'), Nette\InvalidArgumentException::class);
});
