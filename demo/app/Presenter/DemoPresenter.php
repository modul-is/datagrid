<?php

declare(strict_types = 1);

namespace ModulIS\Datagrid\Demo\Presenter;

use ModulIS\Datagrid\Column\Column;
use ModulIS\Datagrid\Datagrid;
use ModulIS\Datagrid\Demo\Model\DemoDatabase;
use Nette\Database\Explorer;
use Nette\Database\Table\ActiveRow;
use Nette\Database\Table\Selection;
use Nette\Utils\Html;

/**
 * Grid showing all features of the library over the demo database
 */
class DemoPresenter extends \Nette\Application\UI\Presenter
{
	public function __construct
	(
		private readonly Explorer $Explorer,
		private readonly DemoDatabase $DemoDatabase
	)
	{
		parent::__construct();
	}


	public function startup(): void
	{
		parent::startup();

		$this->DemoDatabase->create();
	}


	public function handleDelete(int $id): void
	{
		$this->flashMessage("Osoba $id by byla smazána (demo nic nemaže).", 'warning');
		$this->redrawControl('flashMessages');

		if(!$this->isAjax())
		{
			$this->redirect('this');
		}
	}


	/**
	 * Avatar with the initials - the demo has no images, a real application returns the URL of a photo or a logo
	 */
	private function createAvatar(ActiveRow $row): string
	{
		$colors = ['#0d6efd', '#198754', '#6f42c1', '#d63384', '#fd7e14'];
		$initials = mb_substr((string) $row->firstname, 0, 1) . mb_substr((string) $row->lastname, 0, 1);
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32"><rect width="32" height="32" fill="' . $colors[$row->id % count($colors)] . '"/>'
			. '<text x="16" y="21" font-family="sans-serif" font-size="13" fill="#fff" text-anchor="middle">' . htmlspecialchars($initials) . '</text></svg>';

		return 'data:image/svg+xml,' . rawurlencode($svg);
	}


	/**
	 * Tags picked by the id - the demo has no table of tags, a real application reads them from a related table
	 *
	 * @return array<string, string>
	 */
	private function createTags(ActiveRow $row): array
	{
		$tags = ['vip' => 'VIP', 'debtor' => 'Dlužník', 'company' => 'Firma', 'newsletter' => 'Newsletter', 'new' => 'Nový klient'];

		return array_filter($tags, fn(string $key): bool => crc32($row->id . $key) % 2 === 0, ARRAY_FILTER_USE_KEY);
	}


	protected function createComponentGrid(): Datagrid
	{
		$insurances = $this->Explorer->table('insurance')->fetchPairs('id', 'name');

		$grid = new Datagrid($this->Explorer->table('person'));
		$grid->setDefaultSort(['lastname' => 'ASC']);
		$grid->setDefaultFilter(['active' => 1]);
		$grid->setColumnMenu();

		$columns = $this->getSession('demo-columns');
		$grid->setColumnSettings($columns->get('settings'), fn(?array $settings) => $columns->set('settings', $settings));

		$grid->addNumber('id', 'ID')
			->setWidth(5)
			->setSortable()
			->setFilterRange();

		$grid->addText('name', 'Jméno', 'lastname')
			->setAlign('start')
			->setRenderer(fn(ActiveRow $row): Html => Html::el('strong')->setText($row->lastname . ' ' . $row->firstname))
			->setImage($this->createAvatar(...), Column::ImageMedium, round: true)
			->setSortable()
			->setFilterText(['lastname', 'firstname', 'email']);

		$grid->addText('email', 'E-mail')
			->setAlign('start')
			->setWidth('8rem', fixed: true)
			->setSortable();

		$grid->addDial('role', 'Role', DemoDatabase::Roles)
			->setSortable()
			->setFilterMultiSelect(DemoDatabase::Roles);

		$grid->addText('insurance.name', 'Pojišťovna')
			->setSortable()
			->setFilterSelect($insurances, 'insurance_id')
				->setSearch();

		/**
		 * Column over three tables (person -> insurance -> company) - the key is the path, sorting and filtering use it too
		 */
		$grid->addText('insurance.company.name', 'Skupina')
			->setSortable()
			->setFilterText();

		$status = $grid->addStatus('status', 'Stav', DemoDatabase::Statuses)
			->setColors(['A' => 'success', 'B' => 'danger', 'N' => 'info'])
			->setConfirm('Změnit stav na „%s“?')
			->setSortable();

		$status->setFilterSelect(DemoDatabase::Statuses);

		$status->onChange[] = function(int|string $id, string $value): void
		{
			$this->Explorer->table('person')->where('id', $id)->update(['status' => $value]);
		};

		$grid->addBool('active', 'Aktivní')
			->setSortable()
			->setFilterSelect([1 => 'Ano', 0 => 'Ne']);

		$grid->addNumber('salary', 'Plat')
			->setFormat(0)
			->setAlign('end')
			->setSortable()
			->setFilterRange();

		$grid->addTags('tags', 'Štítky', $this->createTags(...))
			->setColors(['vip' => 'warning', 'debtor' => 'danger', 'company' => 'primary'])
			->setLimit(2);

		$grid->addProgress('salaryShare', 'Plat z maxima', 'salary')
			->setMax(120000)
			->setFormat(1)
			->setColors([0 => 'danger', 30 => 'warning', 75 => 'success'])
			->setSortable();

		$grid->addDateTime('created_at', 'Vytvořeno')
			->setFormat('j. n. Y H:i')
			->setSortable()
			->setFilterDateRange();

		$grid->addText('note', 'Poznámka')
			->setWidth(15)
			->setTruncate()
			->setEditable(function(int|string $id, string $value): void
			{
				$this->Explorer->table('person')->where('id', $id)->update(['note' => $value === '' ? null : $value]);
			}, 'textarea');

		$grid->addAction('delete!')
			->setIcon('trash')
			->setTitle('Smazat')
			->setColor('danger')
			->setAjax()
			->setConfirm('Opravdu smazat osobu %s?', 'lastname')
			->setVisible(fn(ActiveRow $row): bool => $row->status !== 'A');

		$grid->addCallbackAction('activate')
			->setIcon(fn(ActiveRow $row): string => $row->active ? 'toggle-on' : 'toggle-off')
			->setTitle('Přepnout aktivitu')
			->setColor(fn(ActiveRow $row): string => $row->active ? 'success' : 'secondary')
			->setAjax()
			->onClick[] = function(int|string $id): void
			{
				$row = $this->Explorer->table('person')->get($id);
				$row?->update(['active' => $row->active ? 0 : 1]);
			};

		$grid->setDetail(fn(ActiveRow $row): Html => Html::el('div')
			->addHtml(Html::el('strong')->setText('Datum narození: '))
			->addText($row->birth_date ?? '–')
			->addHtml(Html::el('br'))
			->addHtml(Html::el('strong')->setText('Pojišťovna: '))
			->addText($row->insurance->name ?? '–'));

		$grid->addGroupAction('Aktivovat')
			->setColor('success')
			->onSelect[] = function(array $ids): void
			{
				$this->Explorer->table('person')->where('id', $ids)->update(['active' => 1]);
				$this->flashMessage('Aktivováno: ' . count($ids));
				$this->redrawControl('flashMessages');
			};

		$grid->addGroupAction('Nastavit roli', DemoDatabase::Roles)
			->setConfirm('Opravdu změnit roli vybraným osobám?')
			->onSelect[] = function(array $ids, int|string|null $role): void
			{
				$this->Explorer->table('person')->where('id', $ids)->update(['role' => $role]);
			};

		$grid->addToolbarButton('this', 'Obnovit')
			->setIcon('arrow-clockwise')
			->setVariant('outline');

		$grid->addExportCsv('CSV', 'osoby.csv', filtered: true);

		$grid->addExport('Počet (callback)', function(Selection $selection): void
		{
			$this->sendJson(['count' => $selection->count('*')]);
		}, filtered: true);

		$grid->setRowCallback(function(ActiveRow $row, Html $tr): void
		{
			if($row->status === 'B')
			{
				$tr->class('opacity-75');
			}
		});

		return $grid;
	}


	protected function createComponentOuterFilterGrid(): Datagrid
	{
		$grid = new Datagrid($this->Explorer->table('person'));
		$grid->setDefaultSort(['lastname' => 'ASC']);
		$grid->setPerPageList([5, 10, 25]);
		$grid->setOuterFilters();
		$grid->setOuterFilterColumns(3);
		$grid->setCollapsibleOuterFilters();
		$grid->setColumnMenu();

		$grid->addText('lastname', 'Příjmení')
			->setSortable()
			->setFilterText(['lastname', 'firstname', 'email']);

		$grid->addDial('role', 'Role', DemoDatabase::Roles)
			->setFilterMultiSelect(DemoDatabase::Roles);

		$grid->addText('insurance', 'Pojišťovna', 'insurance.name')
			->setFilterSelect($this->Explorer->table('insurance')->fetchPairs('id', 'name'), 'insurance_id');

		$grid->addNumber('salary', 'Plat')
			->setFormat(0)
			->setAlign('end')
			->setFilterRange();

		$grid->addDateTime('created_at', 'Vytvořeno')
			->setFormat('j. n. Y')
			->setFilterDateRange();

		return $grid;
	}
}
