<?php

declare(strict_types=1);

require __DIR__ . '/../bootstrap.php';

use ModulIS\Datagrid\Datagrid;
use Tester\Assert;


function createMenuGrid(?array &$stored = null): Datagrid
{
	$grid = new Datagrid(createExplorer()->table('person'));
	$grid->setDefaultSort(['id' => 'ASC']);
	$grid->setColumnMenu();
	$grid->addText('firstname', 'Jméno')->setSortable()->setFilterText();
	$grid->addText('lastname', 'Příjmení')->setSortable();
	$grid->addNumber('salary', 'Plat')->setFilterRange();
	$grid->setColumnSettings(null, function(?array $settings) use (&$stored): void
	{
		$stored = $settings;
	});

	return $grid;
}


test('sort by - direction of the menu, switched without it, not sortable columns ignored', function(): void
{
	$grid = createMenuGrid();

	$grid->sortBy('lastname', 'DESC');
	Assert::same(['lastname' => 'DESC'], $grid->getSort());

	$grid->sortBy('lastname', 'DESC');
	Assert::same(['lastname' => 'DESC'], $grid->getSort());

	$grid->sortBy('lastname');
	Assert::same(['lastname' => 'ASC'], $grid->getSort());

	$grid->sortBy('lastname', 'RANDOM()');
	Assert::same(['lastname' => 'DESC'], $grid->getSort());

	$grid->sortBy('salary', 'ASC');
	Assert::same(['lastname' => 'DESC'], $grid->getSort());
});


test('hide column - stored by the callback of the settings, the last visible column stays', function(): void
{
	$grid = createMenuGrid($stored);

	$grid->hideColumn('lastname');

	Assert::same(['order' => ['firstname', 'lastname', 'salary'], 'hidden' => ['lastname']], $stored);
	Assert::same(['firstname', 'salary'], array_keys($grid->getVisibleColumns()));

	$grid->hideColumn('salary');
	$stored = null;
	$grid->hideColumn('firstname');

	Assert::null($stored);
	Assert::same(['firstname'], array_keys($grid->getVisibleColumns()));

	$grid->hideColumn('unknown');

	Assert::null($stored);
});


test('hide column - nothing without the settings of the columns', function(): void
{
	$grid = new Datagrid(createExplorer()->table('person'));
	$grid->addText('firstname', 'Jméno');
	$grid->addText('lastname', 'Příjmení');

	$grid->hideColumn('lastname');

	Assert::same(['firstname', 'lastname'], array_keys($grid->getVisibleColumns()));
});
